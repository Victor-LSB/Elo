<?php

namespace App\Console\Commands;

use App\Enums\StatusDemanda;
use App\Enums\StatusMilestone;
use App\Models\Auditoria;
use App\Models\Configuracao;
use App\Models\Demanda;
use App\Models\Milestone;
use App\Models\User;
use App\Notifications\DemandaParada;
use App\Notifications\MilestoneEmRisco;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Notification;

class VerificarPrazosDemandas extends Command
{
    protected $signature = 'conectaextensao:verificar-prazos';

    protected $description = 'RF-04.3/04.4 e RNF-04: marca milestones vencidos como "em risco", '
        .'notifica orientador/admin após o período adicional, e sinaliza demandas '
        .'sem candidatura como "paradas". Cada alerta é enviado uma única vez.';

    public function handle(): int
    {
        $this->marcarMilestonesEmRisco();
        $this->notificarRiscoProlongado();
        $this->sinalizarDemandasParadas();

        return self::SUCCESS;
    }

    /**
     * RF-04.3: milestones com prazo vencido há mais de "dias_ate_em_risco"
     * dias sem entrega viram "em risco"; grupo e orientador são avisados.
     */
    private function marcarMilestonesEmRisco(): void
    {
        $tolerancia = (int) Configuracao::get('dias_ate_em_risco');

        Milestone::where('status', StatusMilestone::EmAndamento->value)
            ->whereDate('prazo', '<', now()->subDays($tolerancia)->toDateString())
            ->with('demanda.professor')
            ->get()
            ->each(function (Milestone $m) use ($tolerancia) {
                if (! $m->marcarEmRiscoSeVencido($tolerancia)) {
                    return;
                }

                Auditoria::registrar($m, StatusMilestone::EmAndamento->value, StatusMilestone::EmRisco->value);

                $notificacao = new MilestoneEmRisco($m);
                $m->demanda->grupoAtivo()?->notificarMembros($notificacao);
                $m->demanda->professor?->notify($notificacao);

                $this->info("Milestone #{$m->id} marcado como em risco; grupo e orientador notificados.");
            });
    }

    /**
     * RF-04.4: após "dias_ate_habilitar_reabertura" dias em risco sem
     * resposta, avisa orientador e admin (uma vez). A decisão de reabrir
     * continua manual, no painel do admin (Admin\ExcecaoController).
     */
    private function notificarRiscoProlongado(): void
    {
        $diasLimite = (int) Configuracao::get('dias_ate_habilitar_reabertura');
        $admins = User::where('papel', 'admin')->get();

        Milestone::where('status', StatusMilestone::EmRisco->value)
            ->whereNull('alerta_risco_prolongado_em')
            ->where(fn ($q) => $q
                ->where('em_risco_desde', '<=', now()->subDays($diasLimite))
                // milestones que entraram em risco antes desta coluna existir
                ->orWhere(fn ($q2) => $q2->whereNull('em_risco_desde')->where('updated_at', '<=', now()->subDays($diasLimite))))
            ->with('demanda.professor')
            ->get()
            ->each(function (Milestone $m) use ($admins) {
                $m->update([
                    'em_risco_desde' => $m->em_risco_desde ?? $m->updated_at,
                    'alerta_risco_prolongado_em' => now(),
                ]);

                $notificacao = new MilestoneEmRisco($m, riscoProlongado: true);
                $m->demanda->professor?->notify($notificacao);
                Notification::send($admins, $notificacao);

                $this->warn("Milestone #{$m->id} em risco prolongado: orientador e admin notificados.");
            });
    }

    /**
     * RF-03.4: demanda sem candidatura há "dias_ate_marcar_parada" dias
     * fica com o indicador de "parada" na listagem; aqui avisamos a
     * coordenação e a instituição, uma vez por abertura.
     */
    private function sinalizarDemandasParadas(): void
    {
        $coordenacao = User::where('papel', 'coordenacao')->get();

        Demanda::whereIn('status', StatusDemanda::aceitamCandidatura())
            ->whereNull('alerta_parada_em')
            ->with('instituicao.usuario')
            ->get()
            ->filter(fn (Demanda $d) => $d->estaParada())
            ->each(function (Demanda $d) use ($coordenacao) {
                $d->update(['alerta_parada_em' => now()]);

                $notificacao = new DemandaParada($d);
                $d->instituicao->usuario?->notify($notificacao);
                Notification::send($coordenacao, $notificacao);

                $this->info("Demanda #{$d->id} está parada sem candidaturas; coordenação notificada.");
            });
    }
}

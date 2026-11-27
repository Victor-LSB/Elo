<?php

namespace App\Http\Controllers\Admin;

use App\Enums\StatusCandidatura;
use App\Enums\StatusDemanda;
use App\Enums\StatusMilestone;
use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Configuracao;
use App\Models\Demanda;
use App\Models\Milestone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class ExcecaoController extends Controller
{
    public function index()
    {
        return view('admin.excecoes.index', [
            'milestonesEmRisco' => Milestone::where('status', StatusMilestone::EmRisco->value)
                ->with('demanda.instituicao')
                ->get(),
        ]);
    }

    public function show(Milestone $milestone)
    {
        $milestone->load('demanda.instituicao', 'demanda.milestones');
        $diasParaReabrir = (int) Configuracao::get('dias_ate_habilitar_reabertura');

        return view('admin.excecoes.show', [
            'milestone' => $milestone,
            'grupo' => $milestone->demanda->grupoAtivo()?->load('membros'),
            'diasParaReabrir' => $diasParaReabrir,
            'podeReabrir' => $this->podeReabrir($milestone, $diasParaReabrir),
        ]);
    }

    /**
     * RF-04.4: se o milestone ficar "em risco" por período adicional sem
     * resposta, o admin pode:
     *  - reabrir o trabalho remanescente para outro grupo, preservando as
     *    horas já creditadas ao grupo original (que recebe o certificado
     *    correspondente na hora);
     *  - dar mais prazo ao grupo atual;
     *  - marcar a demanda como abandonada (as horas já creditadas também
     *    viram certificado).
     */
    public function resolver(Milestone $milestone, Request $request)
    {
        $dados = $request->validate([
            'decisao' => ['required', 'in:reabrir,mais_prazo,abandonar'],
            'dias_extras' => ['nullable', 'integer', 'min:1', 'max:90'],
            'observacao' => ['nullable', 'string', 'max:2000'],
        ]);

        abort_unless($milestone->status === StatusMilestone::EmRisco->value, 422, 'Este milestone não está mais em risco.');

        $diasParaReabrir = (int) Configuracao::get('dias_ate_habilitar_reabertura');
        if ($dados['decisao'] === 'reabrir' && ! $this->podeReabrir($milestone, $diasParaReabrir)) {
            return back()->withErrors([
                'decisao' => "A reabertura só fica disponível depois de {$diasParaReabrir} dias em risco.",
            ]);
        }

        $demanda = $milestone->demanda;
        $statusAnterior = $demanda->status;

        DB::transaction(function () use ($dados, $milestone, $demanda) {
            match ($dados['decisao']) {
                'reabrir' => $this->reabrirParaOutroGrupo($milestone, $demanda),
                'mais_prazo' => $this->darMaisPrazo($milestone, (int) ($dados['dias_extras'] ?? 7)),
                'abandonar' => $this->abandonar($demanda),
            };
        });

        Auditoria::registrar($demanda->refresh(), $statusAnterior, $demanda->status, $request->user(), $dados['observacao'] ?? null);

        return redirect()->route('admin.excecoes.index')->with('status', 'Decisão registrada.');
    }

    private function podeReabrir(Milestone $milestone, int $diasParaReabrir): bool
    {
        return $milestone->status === StatusMilestone::EmRisco->value
            && $milestone->diasEmRisco() >= $diasParaReabrir;
    }

    private function darMaisPrazo(Milestone $milestone, int $dias): void
    {
        $milestone->update([
            'status' => StatusMilestone::EmAndamento->value,
            'prazo' => now()->addDays($dias),
            'em_risco_desde' => null,
            'alerta_risco_prolongado_em' => null,
        ]);

        Auditoria::registrar($milestone, StatusMilestone::EmRisco->value, StatusMilestone::EmAndamento->value, request()->user(), "Prazo estendido em {$dias} dias.");
    }

    private function reabrirParaOutroGrupo(Milestone $milestone, Demanda $demanda): void
    {
        $grupoOriginal = $demanda->grupoAtivo();

        // As horas dos milestones já concluídos continuam creditadas ao
        // grupo original — ele recebe agora o certificado dessas horas.
        $demanda->emitirCertificados($grupoOriginal?->membros->pluck('id')->all() ?? []);

        // O milestone em risco e os seguintes voltam ao estado inicial; o
        // novo grupo assume a partir dele quando for aprovado.
        $demanda->milestones()
            ->where('ordem', '>=', $milestone->ordem)
            ->where('status', '!=', StatusMilestone::Concluido->value)
            ->get()
            ->each->reiniciar();

        // A candidatura aprovada anterior deixa de valer; a demanda volta a
        // aceitar novas candidaturas para o trabalho remanescente.
        $demanda->candidaturaAprovada?->update(['status' => StatusCandidatura::Rejeitada->value]);
        $demanda->update([
            'status' => StatusDemanda::Reaberta->value,
            'data_abertura_candidatura' => now(),
            'alerta_parada_em' => null,
        ]);
    }

    private function abandonar(Demanda $demanda): void
    {
        $demanda->milestones()
            ->where('status', '!=', StatusMilestone::Concluido->value)
            ->update(['status' => StatusMilestone::Abandonado->value]);

        $demanda->emitirCertificados();
        $demanda->update(['status' => StatusDemanda::Abandonada->value]);
    }
}

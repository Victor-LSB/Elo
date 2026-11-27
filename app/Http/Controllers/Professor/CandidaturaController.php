<?php

namespace App\Http\Controllers\Professor;

use App\Enums\StatusCandidatura;
use App\Enums\StatusDemanda;
use App\Enums\StatusMilestone;
use App\Http\Controllers\Controller;
use App\Models\Auditoria;
use App\Models\Candidatura;
use App\Models\Demanda;
use App\Models\Milestone;
use App\Notifications\CandidaturaRespondida;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

class CandidaturaController extends Controller
{
    /** Prazo padrão do milestone único das demandas de nível 1/2. */
    private const PRAZO_PADRAO_DIAS = 30;

    public function index(Request $request)
    {
        $demandas = $request->user()->demandasComoProfessor()
            ->with('candidaturas.grupo.membros', 'instituicao')
            ->get();

        return view('professor.demandas.index', ['demandas' => $demandas]);
    }

    /** Página central de candidaturas: todas as pendentes do professor, de todas as demandas. */
    public function candidaturas(Request $request)
    {
        $demandas = $request->user()->demandasComoProfessor()
            ->with(['candidaturas' => function ($q) {
                $q->with('grupo.membros')->latest();
            }, 'instituicao'])
            ->get();

        $pendentes = $demandas->flatMap(fn ($d) => $d->candidaturas->where('status', StatusCandidatura::Pendente->value)->map(function ($c) use ($d) {
            $c->setRelation('demanda', $d);

            return $c;
        }));

        $recentes = $demandas->flatMap(fn ($d) => $d->candidaturas->whereIn('status', StatusCandidatura::respondidas())->map(function ($c) use ($d) {
            $c->setRelation('demanda', $d);

            return $c;
        }))->sortByDesc('data_resposta')->take(10);

        return view('professor.candidaturas.index', [
            'pendentes' => $pendentes,
            'recentes' => $recentes,
        ]);
    }

    public function show(Demanda $demanda)
    {
        Gate::authorize('orientar', $demanda);

        return view('professor.candidaturas.show', [
            'demanda' => $demanda->load('candidaturas.grupo.membros', 'milestones'),
        ]);
    }

    /**
     * RF-03.3: professor aprova uma candidatura. As demais pendentes para a
     * mesma demanda são rejeitadas automaticamente e a demanda passa a
     * "em_execucao".
     *
     * - Demanda nova, nível 3: os milestones são definidos aqui (RF-04.1) e
     *   a soma das horas precisa caber na faixa da triagem.
     * - Demanda nova, nível 1/2: um milestone único cobrindo a demanda.
     * - Demanda reaberta: os milestones já existem; o novo grupo assume a
     *   partir do primeiro que não foi concluído.
     */
    public function aprovar(Candidatura $candidatura, Request $request)
    {
        $demanda = $candidatura->demanda;
        Gate::authorize('orientar', $demanda);

        $reaberta = $demanda->milestones()->exists();
        $this->validarMilestones($request, $demanda, $reaberta);

        $rejeitadas = DB::transaction(function () use ($candidatura, $request) {
            // Trava as linhas para que duas aprovações simultâneas não
            // coloquem dois grupos na mesma demanda.
            $demanda = Demanda::whereKey($candidatura->demanda_id)->lockForUpdate()->firstOrFail();
            $candidatura = Candidatura::whereKey($candidatura->id)->lockForUpdate()->firstOrFail();

            abort_unless($candidatura->status === StatusCandidatura::Pendente->value, 422, 'Esta candidatura já foi respondida.');
            abort_unless($demanda->aceitaCandidatura(), 422, 'Esta demanda não está aberta para candidatura.');

            $candidatura->update(['status' => StatusCandidatura::Aprovada->value, 'data_resposta' => now()]);

            $rejeitadas = $demanda->candidaturas()
                ->where('id', '!=', $candidatura->id)
                ->where('status', StatusCandidatura::Pendente->value)
                ->get();

            $demanda->candidaturas()
                ->whereIn('id', $rejeitadas->pluck('id'))
                ->update(['status' => StatusCandidatura::RejeitadaAutomatica->value, 'data_resposta' => now()]);

            $statusAnterior = $demanda->status;
            $demanda->update(['status' => StatusDemanda::EmExecucao->value, 'alerta_parada_em' => null]);
            Auditoria::registrar($demanda, $statusAnterior, StatusDemanda::EmExecucao->value, $request->user());

            if ($demanda->milestones()->exists()) {
                $this->retomarMilestones($demanda, $request->date('prazo'));
            } elseif ($demanda->isNivel3()) {
                foreach (array_values($request->milestones) as $i => $m) {
                    Milestone::create([
                        'demanda_id' => $demanda->id,
                        'ordem' => $i + 1,
                        'titulo' => $m['titulo'],
                        'descricao' => $m['descricao'] ?? null,
                        'horas_creditadas' => $m['horas_creditadas'],
                        'prazo' => $m['prazo'],
                        'status' => $i === 0 ? StatusMilestone::EmAndamento->value : StatusMilestone::NaoIniciado->value,
                    ]);
                }
            } else {
                // Nível 1/2: um único "milestone" implícito cobrindo a demanda toda.
                Milestone::create([
                    'demanda_id' => $demanda->id,
                    'ordem' => 1,
                    'titulo' => $demanda->titulo,
                    'horas_creditadas' => $demanda->horas_max,
                    'prazo' => $request->date('prazo') ?? now()->addDays(self::PRAZO_PADRAO_DIAS),
                    'status' => StatusMilestone::EmAndamento->value,
                ]);
            }

            return $rejeitadas;
        });

        // RF-07.1: avisa o grupo aprovado e os que foram preteridos —
        // estes últimos ficam liberados para novas candidaturas.
        $candidatura->refresh();
        $candidatura->grupo->notificarMembros(new CandidaturaRespondida($candidatura));
        foreach ($rejeitadas as $rejeitada) {
            $rejeitada->grupo->notificarMembros(new CandidaturaRespondida($rejeitada->refresh()));
        }

        return back()->with('status', 'Candidatura aprovada. As demais foram rejeitadas automaticamente.');
    }

    public function rejeitar(Candidatura $candidatura, Request $request)
    {
        Gate::authorize('orientar', $candidatura->demanda);

        $atualizada = Candidatura::whereKey($candidatura->id)
            ->where('status', StatusCandidatura::Pendente->value)
            ->update(['status' => StatusCandidatura::Rejeitada->value, 'data_resposta' => now()]);

        abort_unless($atualizada === 1, 422, 'Esta candidatura já foi respondida.');

        // RF-07.1: o grupo fica liberado para novas candidaturas.
        $candidatura->refresh();
        $candidatura->grupo->notificarMembros(new CandidaturaRespondida($candidatura));

        return back()->with('status', 'Candidatura rejeitada.');
    }

    private function validarMilestones(Request $request, Demanda $demanda, bool $reaberta): void
    {
        $request->validate([
            'prazo' => ['nullable', 'date', 'after:today'],
        ]);

        if ($reaberta || ! $demanda->isNivel3()) {
            return;
        }

        // O formulário tem várias linhas; as que ficaram totalmente em branco são ignoradas.
        if (is_array($request->milestones)) {
            $request->merge(['milestones' => array_values(array_filter(
                $request->milestones,
                fn ($m) => is_array($m) && array_filter($m, fn ($v) => $v !== null && $v !== ''),
            ))]);
        }

        $request->validate([
            'milestones' => ['required', 'array', 'min:1', 'max:20'],
            'milestones.*.titulo' => ['required', 'string', 'max:255'],
            'milestones.*.descricao' => ['nullable', 'string'],
            'milestones.*.horas_creditadas' => ['required', 'integer', 'min:1'],
            'milestones.*.prazo' => ['required', 'date', 'after:today'],
        ]);

        // As horas dos milestones precisam caber na faixa definida na triagem (RF-02.2).
        $total = collect($request->milestones)->sum('horas_creditadas');
        if ($demanda->horas_min && $total < $demanda->horas_min || $demanda->horas_max && $total > $demanda->horas_max) {
            throw ValidationException::withMessages([
                'milestones' => "A soma das horas dos milestones ({$total}h) precisa ficar entre "
                    ."{$demanda->horas_min}h e {$demanda->horas_max}h, a faixa definida na triagem.",
            ]);
        }
    }

    /**
     * Demanda reaberta: o primeiro milestone não concluído volta a andar
     * com o novo grupo. Se o prazo dele já passou, ganha um prazo novo.
     */
    private function retomarMilestones(Demanda $demanda, $prazo): void
    {
        $proximo = $demanda->milestones()
            ->whereNotIn('status', [StatusMilestone::Concluido->value, StatusMilestone::Abandonado->value])
            ->first();

        if (! $proximo) {
            return;
        }

        $novoPrazo = $prazo ?? ($proximo->prazo->isPast() ? now()->addDays(self::PRAZO_PADRAO_DIAS) : $proximo->prazo);

        $proximo->update([
            'status' => StatusMilestone::EmAndamento->value,
            'prazo' => $novoPrazo,
        ]);
    }
}

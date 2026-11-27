<?php

namespace App\Http\Controllers\Professor;

use App\Enums\StatusMilestone;
use App\Http\Controllers\Controller;
use App\Models\Milestone;
use App\Models\Validacao;
use App\Notifications\AjustesSolicitados;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class MilestoneController extends Controller
{
    public function index(Request $request)
    {
        $milestones = Milestone::whereHas('demanda', fn ($q) => $q->where('professor_id', $request->user()->id))
            ->with('demanda.instituicao', 'validacao')
            ->orderBy('ordem')
            ->get();

        // Agrupa por demanda; as que têm milestone esperando o professor aparecem primeiro.
        $grupos = $milestones->groupBy('demanda_id')
            ->map(fn ($itens) => [
                'demanda' => $itens->first()->demanda,
                'milestones' => $itens->values(),
                'concluidos' => $itens->where('status', StatusMilestone::Concluido->value)->count(),
                'aguardando' => $itens->filter(fn ($m) => $m->aguardandoValidacao() && ! $m->validacao?->professor_aprovou)->count(),
                'em_risco' => $itens->where('status', StatusMilestone::EmRisco->value)->count(),
            ])
            ->sortBy([
                fn ($a, $b) => $b['aguardando'] <=> $a['aguardando'],
                fn ($a, $b) => strcmp($a['demanda']->titulo, $b['demanda']->titulo),
            ])
            ->values();

        return view('professor.milestones.index', ['grupos' => $grupos]);
    }

    /** Professor aprova a entrega de um milestone (lado da dupla validação — RF-05.3). */
    public function validar(Milestone $milestone, Request $request)
    {
        Gate::authorize('validarComoProfessor', $milestone);

        $concluido = DB::transaction(function () use ($milestone, $request) {
            $milestone = Milestone::whereKey($milestone->id)->lockForUpdate()->firstOrFail();
            abort_unless($milestone->aguardandoValidacao(), 422, 'Este milestone não está aguardando validação.');

            $validacao = $milestone->validacao ?? Validacao::create(['milestone_id' => $milestone->id]);
            abort_if($validacao->professor_aprovou, 422, 'Você já aprovou esta entrega.');

            $validacao->aprovarComoProfessor($request->user());

            return $milestone->refresh()->status === StatusMilestone::Concluido->value;
        });

        return back()->with('status', $concluido
            ? 'Milestone aprovado e horas creditadas ao grupo.'
            : 'Milestone aprovado. Aguardando a instituição para creditar as horas.');
    }

    /**
     * Professor pede ajustes ao grupo em vez de aprovar. A entrega volta
     * para o grupo e as aprovações já dadas são zeradas.
     */
    public function pedirAjustes(Milestone $milestone, Request $request)
    {
        Gate::authorize('validarComoProfessor', $milestone);
        $request->validate(['comentario' => ['required', 'string', 'max:5000']]);

        DB::transaction(function () use ($milestone, $request) {
            $milestone = Milestone::whereKey($milestone->id)->lockForUpdate()->firstOrFail();
            abort_unless($milestone->aguardandoValidacao(), 422, 'Só é possível pedir ajustes em uma entrega aguardando validação.');

            $milestone->devolverParaAjustes($request->comentario);
        });

        $milestone->refresh();
        $milestone->demanda->grupoAtivo()?->notificarMembros(new AjustesSolicitados($milestone));

        return back()->with('status', 'Pedido de ajustes enviado ao grupo.');
    }
}

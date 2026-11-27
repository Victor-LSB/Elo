<?php

namespace App\Http\Controllers\Estudante;

use App\Enums\StatusCandidatura;
use App\Enums\StatusDemanda;
use App\Http\Controllers\Controller;
use App\Models\Candidatura;
use App\Models\Configuracao;
use App\Models\Demanda;
use App\Models\Grupo;
use App\Notifications\NovaCandidatura;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DemandaController extends Controller
{
    /** RF-03.1: grupos visualizam demandas abertas (ou reabertas), filtráveis por área/nível. */
    public function index(Request $request)
    {
        $demandas = Demanda::whereIn('status', StatusDemanda::aceitamCandidatura())
            ->when($request->area, fn ($q, $area) => $q->where('area_sugerida', $area))
            ->when($request->nivel, fn ($q, $nivel) => $q->where('nivel_complexidade', $nivel))
            ->with('instituicao')
            ->withCount('candidaturas')
            ->latest()
            ->get();

        $grupo = $request->user()->grupoAtual();

        return view('estudante.demandas.index', [
            'demandas' => $demandas,
            'grupoBloqueado' => $grupo?->temEngajamentoAtivo() ?? false,
            'demandaAtiva' => $grupo?->demandaAtiva(),
            'diasParaParada' => (int) Configuracao::get('dias_ate_marcar_parada'),
        ]);
    }

    public function show(Demanda $demanda, Request $request)
    {
        abort_unless($demanda->aceitaCandidatura(), 404);

        $grupo = $request->user()->grupoAtual();

        return view('estudante.demandas.show', [
            'demanda' => $demanda->load('instituicao'),
            'grupo' => $grupo,
            'bloqueado' => $grupo?->temEngajamentoAtivo() ?? true,
        ]);
    }

    /**
     * RF-03.2: grupo envia candidatura com mensagem/proposta.
     * Regra de negócio: um grupo só pode ter uma candidatura ou demanda
     * ativa por vez. A checagem e a criação rodam com o grupo travado para
     * que dois envios simultâneos não passem os dois pela regra.
     */
    public function candidatar(Demanda $demanda, Request $request)
    {
        $request->validate(['mensagem' => ['required', 'string', 'min:20', 'max:5000']]);

        $grupo = $request->user()->grupoAtual();
        abort_unless($grupo, 422, 'Você precisa estar em um grupo para se candidatar.');

        $resultado = DB::transaction(function () use ($demanda, $grupo, $request) {
            Grupo::whereKey($grupo->id)->lockForUpdate()->first();
            $demanda = Demanda::whereKey($demanda->id)->lockForUpdate()->firstOrFail();

            if ($grupo->temEngajamentoAtivo()) {
                return ['grupo' => 'Seu grupo já tem uma candidatura pendente ou demanda em execução. Finalize-a antes de se candidatar a outra.'];
            }

            if (! $demanda->aceitaCandidatura()) {
                return ['grupo' => 'Esta demanda não está mais aberta para candidatura.'];
            }

            if ($demanda->candidaturas()->where('grupo_id', $grupo->id)->exists()) {
                return ['grupo' => 'Seu grupo já se candidatou a esta demanda.'];
            }

            return Candidatura::create([
                'demanda_id' => $demanda->id,
                'grupo_id' => $grupo->id,
                'mensagem' => $request->mensagem,
                'status' => StatusCandidatura::Pendente->value,
            ]);
        });

        if (is_array($resultado)) {
            return back()->withErrors($resultado)->withInput();
        }

        // RF-07.1: avisa o professor responsável que há candidatura a analisar.
        $demanda->professor?->notify(new NovaCandidatura($resultado));

        return redirect()->route('estudante.demandas.index')
            ->with('status', 'Candidatura enviada! Você será notificado quando o professor responder.');
    }
}

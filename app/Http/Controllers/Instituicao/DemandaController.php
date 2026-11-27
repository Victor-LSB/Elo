<?php

namespace App\Http\Controllers\Instituicao;

use App\Enums\StatusDemanda;
use App\Http\Controllers\Controller;
use App\Http\Requests\Instituicao\StoreDemandaRequest;
use App\Models\Auditoria;
use App\Models\Demanda;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class DemandaController extends Controller
{
    public function index(Request $request)
    {
        $demandas = $request->user()->instituicao->demandas()->latest()->get();

        return view('instituicao.demandas.index', ['demandas' => $demandas]);
    }

    public function create()
    {
        return view('instituicao.demandas.create');
    }

    /** RF-02.1: instituição cadastra demanda com título, descrição, área e nível estimado. */
    public function store(StoreDemandaRequest $request)
    {
        $demanda = Demanda::create([
            ...$request->validated(),
            'instituicao_id' => $request->user()->instituicao_id,
            'status' => StatusDemanda::PendenteTriagem->value,
        ]);

        Auditoria::registrar($demanda, null, StatusDemanda::PendenteTriagem->value, $request->user());

        return redirect()->route('instituicao.demandas.index')
            ->with('status', 'Demanda enviada para triagem da coordenação.');
    }

    public function show(Demanda $demanda)
    {
        Gate::authorize('verComoInstituicao', $demanda);

        return view('instituicao.demandas.show', [
            'demanda' => $demanda->load(['milestones.validacao', 'candidaturaAprovada.grupo.membros', 'checklistEtico']),
        ]);
    }
}

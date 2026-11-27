<?php

namespace App\Http\Controllers\Instituicao;

use App\Enums\StatusMilestone;
use App\Http\Controllers\Controller;
use App\Models\Milestone;
use App\Models\Validacao;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class MilestoneController extends Controller
{
    /** Instituição aprova a entrega de um milestone (lado da dupla validação — RF-05.3). */
    public function validar(Milestone $milestone)
    {
        Gate::authorize('validarComoInstituicao', $milestone);

        $concluido = DB::transaction(function () use ($milestone) {
            $milestone = Milestone::whereKey($milestone->id)->lockForUpdate()->firstOrFail();
            abort_unless($milestone->aguardandoValidacao(), 422, 'Este milestone não está aguardando validação.');

            $validacao = $milestone->validacao ?? Validacao::create(['milestone_id' => $milestone->id]);
            abort_if($validacao->instituicao_aprovou, 422, 'A instituição já validou esta entrega.');

            $validacao->aprovarComoInstituicao();

            return $milestone->refresh()->status === StatusMilestone::Concluido->value;
        });

        return back()->with('status', $concluido
            ? 'Entrega validada e horas creditadas ao grupo.'
            : 'Entrega validada pela instituição. Aguardando o professor.');
    }
}

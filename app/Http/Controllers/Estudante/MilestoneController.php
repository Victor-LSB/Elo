<?php

namespace App\Http\Controllers\Estudante;

use App\Http\Controllers\Controller;
use App\Models\Milestone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class MilestoneController extends Controller
{
    /** Tipos de arquivo aceitos como entrega de milestone. */
    public const EXTENSOES_ENTREGA = 'pdf,doc,docx,odt,ppt,pptx,odp,xls,xlsx,ods,csv,txt,md,png,jpg,jpeg,gif,zip';

    public function index(Request $request)
    {
        $grupo = $request->user()->grupoAtual();
        $demanda = $grupo?->demandaAtiva();

        $candidaturaAtiva = ($grupo && $demanda)
            ? $demanda->candidaturas()->where('grupo_id', $grupo->id)->latest()->first()
            : null;

        return view('estudante.horas.index', [
            'demanda' => $demanda?->load('milestones.validacao'),
            'candidaturaAtiva' => $candidaturaAtiva,
            'certificados' => $request->user()->certificados()->with('demanda')->get(),
        ]);
    }

    /** RF-04.2: grupo anexa a entrega de um milestone em andamento (ou em risco). */
    public function registrarEntrega(Milestone $milestone, Request $request)
    {
        Gate::authorize('enviarEntrega', $milestone);

        if (! $milestone->aceitaEntrega()) {
            return back()->withErrors([
                'entrega' => 'Este milestone não está aberto para entrega (ele ainda não começou, já foi enviado ou já foi concluído).',
            ]);
        }

        $request->validate([
            'entrega' => ['required', 'file', 'max:10240', 'mimes:'.self::EXTENSOES_ENTREGA],
        ], [
            'entrega.mimes' => 'Envie um documento, planilha, apresentação, imagem ou .zip.',
        ]);

        $path = $request->file('entrega')->store('entregas/milestones');
        $milestone->registrarEntrega($path);

        return back()->with('status', 'Entrega enviada. Aguardando validação do professor e da instituição.');
    }
}

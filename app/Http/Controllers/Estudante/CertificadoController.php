<?php

namespace App\Http\Controllers\Estudante;

use App\Http\Controllers\Controller;
use App\Models\Certificado;
use App\Models\CreditoHora;
use Dompdf\Dompdf;
use Dompdf\Options;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class CertificadoController extends Controller
{
    /** Gera o PDF na hora, a partir dos dados atuais — nada é salvo em disco. */
    public function pdf(Certificado $certificado, Request $request)
    {
        Gate::authorize('baixar', $certificado);

        // Dependência declarada no composer.json; se o vendor estiver
        // desatualizado, falha com uma mensagem clara em vez de erro 500.
        abort_unless(class_exists(Dompdf::class), 503, 'Geração de PDF indisponível: execute "composer install".');

        $certificado->load([
            'estudante',
            'demanda.instituicao',
            'demanda.departamento',
            'demanda.professor',
            'demanda.candidaturaAprovada',
            'demanda.milestones',
        ]);

        // A data de início é a da candidatura aprovada do grupo do estudante
        // (pode não ser a atual, se a demanda foi reaberta para outro grupo).
        $grupoIds = CreditoHora::where('estudante_id', $certificado->estudante_id)
            ->whereIn('milestone_id', $certificado->demanda->milestones->pluck('id'))
            ->pluck('grupo_id');
        $inicio = $certificado->demanda->candidaturas()
            ->whereIn('grupo_id', $grupoIds)
            ->whereNotNull('data_resposta')
            ->oldest('data_resposta')
            ->value('data_resposta');

        $demanda = $certificado->demanda;

        $html = view('certificados.pdf', [
            'certificado' => $certificado,
            'estudante' => $certificado->estudante,
            'demanda' => $demanda,
            'inicio' => $inicio ? Carbon::parse($inicio) : $demanda->candidaturaAprovada?->data_resposta,
            'fim' => $demanda->milestones->max('data_conclusao') ?? $certificado->data_emissao,
            'urlVerificacao' => route('certificados.verificar', $certificado->codigo),
        ])->render();

        $options = new Options;
        $options->set('defaultFont', 'Times');
        $options->set('isRemoteEnabled', false);

        $dompdf = new Dompdf($options);
        $dompdf->loadHtml($html, 'UTF-8');
        $dompdf->setPaper('A4', 'landscape');
        $dompdf->render();

        $arquivo = 'certificado-'.Str::slug($demanda->titulo).'-'.$certificado->codigo.'.pdf';

        return response($dompdf->output(), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$arquivo.'"',
        ]);
    }
}

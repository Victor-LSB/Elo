<?php

namespace App\Http\Controllers;

use App\Models\Milestone;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

/**
 * Serve o arquivo de entrega de um milestone só para quem tem relação direta
 * com a demanda: o professor responsável, a instituição dona da demanda ou
 * um membro do grupo que fez o upload. O arquivo fica no disco "local"
 * (privado) de propósito — não é servido via URL pública.
 */
class EntregaController extends Controller
{
    public function show(Milestone $milestone)
    {
        Gate::authorize('verEntrega', $milestone);

        abort_unless($milestone->entrega_path, 404);
        abort_unless(Storage::exists($milestone->entrega_path), 404);

        return Storage::download(
            $milestone->entrega_path,
            'entrega-milestone-'.$milestone->id.'.'.pathinfo($milestone->entrega_path, PATHINFO_EXTENSION),
        );
    }
}

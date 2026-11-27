<?php

namespace App\View\Composers;

use App\Enums\StatusCandidatura;
use App\Enums\StatusDemanda;
use App\Enums\StatusMilestone;
use App\Models\Candidatura;
use App\Models\Demanda;
use App\Models\Instituicao;
use App\Models\Milestone;
use App\Models\User;
use Illuminate\View\View;

/**
 * Alimenta o layout de dashboard com os contadores da barra lateral e as
 * notificações não lidas.
 *
 * Fica num composer, e não em cada controller, porque toda tela do papel
 * mostra a mesma barra lateral — se dependesse do controller, qualquer tela
 * nova nasceria com os badges zerados sem ninguém perceber.
 *
 * O composer é registrado em '*', então roda para cada view e partial da
 * página (e o Laravel cria uma instância nova a cada vez). Por isso os
 * dados ficam guardados nos atributos da requisição e são calculados uma
 * única vez.
 */
class SidebarComposer
{
    public function compose(View $view): void
    {
        $user = auth()->user();

        if (! $user) {
            return;
        }

        $atributos = request()->attributes;
        if (! $atributos->has('sidebar')) {
            $atributos->set('sidebar', $this->dados($user));
        }

        $view->with($atributos->get('sidebar'));
    }

    private function dados(User $user): array
    {
        return [
            'notificacoes' => $user->unreadNotifications()->latest()->take(8)->get(),
            'totalNaoLidas' => $user->unreadNotifications()->count(),
            ...match ($user->papel) {
                'professor' => $this->professor($user),
                'coordenacao' => $this->coordenacao(),
                'admin' => $this->admin(),
                default => [],
            },
        ];
    }

    private function professor(User $user): array
    {
        return [
            'candidaturasPendentes' => Candidatura::where('status', StatusCandidatura::Pendente->value)
                ->whereHas('demanda', fn ($q) => $q->where('professor_id', $user->id))
                ->count(),
        ];
    }

    private function coordenacao(): array
    {
        return [
            'filaPendente' => Demanda::whereIn('status', StatusDemanda::emTriagem())->count(),
            'instituicoesPendentes' => Instituicao::where('status', 'pendente')->count(),
        ];
    }

    private function admin(): array
    {
        return [
            'excecoesPendentes' => Milestone::where('status', StatusMilestone::EmRisco->value)->count(),
        ];
    }
}

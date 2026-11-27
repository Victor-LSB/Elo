<?php

namespace App\Providers;

use App\View\Composers\SidebarComposer;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        //
    }

    public function boot(): void
    {
        // Todas as telas autenticadas estendem este layout, então os
        // contadores da barra lateral e as notificações chegam sozinhos.
        // Registrado em '*' (e não só em 'layouts.dashboard') porque as telas
        // usam @extends('layouts.dashboard'): o composer roda quando a view
        // FILHA é montada, e os dados que ele injeta ali não "sobem" para a
        // view de topo. Isso também é o que faz assertViewHas() enxergar os
        // contadores nos testes.
        View::composer('*', SidebarComposer::class);

        // Paginação com o visual do próprio painel (o projeto não carrega Tailwind).
        Paginator::defaultView('partials.paginacao');

        $this->configurarRateLimits();
    }

    /** Limites contra força bruta e abuso nos formulários públicos. */
    private function configurarRateLimits(): void
    {
        RateLimiter::for('login', fn (Request $request) => [
            Limit::perMinute(5)->by(Str::lower((string) $request->input('email')).'|'.$request->ip()),
            Limit::perMinute(20)->by($request->ip()),
        ]);

        RateLimiter::for('senha', fn (Request $request) => Limit::perMinute(3)->by($request->ip()));

        RateLimiter::for('cadastro', fn (Request $request) => Limit::perMinute(10)->by($request->ip()));

        RateLimiter::for('verificacao', fn (Request $request) => Limit::perMinute(30)->by($request->ip()));
    }
}

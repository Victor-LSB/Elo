<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
    public function store(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (! Auth::attempt($credentials, $request->boolean('lembrar'))) {
            return back()->withErrors(['email' => 'E-mail ou senha incorretos.'])->onlyInput('email');
        }

        $request->session()->regenerate();

        $user = Auth::user();

        // Instituição sem cadastro ativo não acessa o painel.
        if ($user->isInstituicao() && ! $user->instituicao?->isAtiva()) {
            $mensagem = $user->instituicao?->isRecusada()
                ? 'O cadastro da sua instituição foi recusado pela coordenação. Entre em contato com a coordenação de extensão.'
                : 'Seu cadastro ainda está pendente de validação pela coordenação.';

            $this->encerrarSessao($request);

            return back()->withErrors(['email' => $mensagem])->onlyInput('email');
        }

        $destino = match ($user->papel) {
            'estudante' => route('estudante.demandas.index'),
            'instituicao' => route('instituicao.demandas.index'),
            'professor' => route('professor.demandas.index'),
            'coordenacao' => route('coordenacao.demandas.index'),
            'admin' => route('admin.excecoes.index'),
            default => null,
        };

        if (! $destino) {
            $this->encerrarSessao($request);

            return back()->withErrors(['email' => 'Sua conta não tem um papel válido. Procure o administrador.']);
        }

        return redirect()->intended($destino);
    }

    public function destroy(Request $request)
    {
        $this->encerrarSessao($request);

        return redirect()->route('login');
    }

    private function encerrarSessao(Request $request): void
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
    }
}

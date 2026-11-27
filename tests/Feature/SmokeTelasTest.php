<?php

namespace Tests\Feature;

use App\Models\Demanda;
use App\Models\Milestone;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Teste de fumaça: com os dados do seeder, toda tela de todo papel abre
 * sem erro e o job agendado roda.
 */
class SmokeTelasTest extends TestCase
{
    use RefreshDatabase;

    public function test_todas_as_telas_abrem_com_os_dados_do_seeder(): void
    {
        $this->seed();
        $out = [];
        $rotas = [
            'estudante' => ['/estudante/demandas', '/estudante/grupo', '/estudante/horas'],
            'instituicao' => ['/instituicao/demandas', '/instituicao/demandas/nova', '/instituicao/perfil'],
            'professor' => ['/professor/demandas', '/professor/candidaturas', '/professor/milestones'],
            'coordenacao' => ['/coordenacao/triagem', '/coordenacao/instituicoes', '/coordenacao/professores'],
            'admin' => ['/admin/excecoes', '/admin/configuracoes', '/admin/usuarios', '/admin/demandas'],
        ];
        foreach ($rotas as $papel => $urls) {
            foreach (User::where('papel', $papel)->get() as $u) {
                foreach ($urls as $url) {
                    $s = $this->actingAs($u)->get($url)->status();
                    if ($s !== 200) {
                        $out[] = "$s $papel {$u->email} $url";
                    }
                }
            }
        }
        foreach (Demanda::all() as $d) {
            if ($d->professor) {
                $s = $this->actingAs($d->professor)->get("/professor/demandas/{$d->id}/candidaturas")->status();
                if ($s !== 200) {
                    $out[] = "$s prof {$d->id}";
                }
            }
            $s = $this->actingAs($d->instituicao->usuario)->get("/instituicao/demandas/{$d->id}")->status();
            if ($s !== 200) {
                $out[] = "$s inst {$d->id}";
            }
            if ($d->aceitaCandidatura()) {
                $s = $this->actingAs(User::where('papel', 'estudante')->first())->get("/estudante/demandas/{$d->id}")->status();
                if ($s !== 200) {
                    $out[] = "$s est {$d->id}";
                }
            }
            if ($d->emTriagem()) {
                $s = $this->actingAs(User::where('papel', 'coordenacao')->first())->get("/coordenacao/triagem/{$d->id}")->status();
                if ($s !== 200) {
                    $out[] = "$s triagem {$d->id}";
                }
            }
        }
        foreach (Milestone::all() as $m) {
            $s = $this->actingAs(User::where('papel', 'admin')->first())->get("/admin/excecoes/{$m->id}")->status();
            if ($s !== 200) {
                $out[] = "$s exc {$m->id} {$m->status}";
            }
        }
        foreach (['/', '/termos', '/login', '/cadastro', '/cadastro/estudante', '/cadastro/instituicao', '/esqueci-senha'] as $url) {
            auth()->logout();
            $s = $this->get($url)->status();
            if ($s !== 200) {
                $out[] = "$s publico $url";
            }
        }
        $this->artisan('conectaextensao:verificar-prazos')->assertSuccessful();
        $this->assertSame([], $out, 'Telas com erro');
    }
}

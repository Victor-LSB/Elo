<?php

namespace Tests\Feature;

use App\Models\Certificado;
use App\Models\Configuracao;
use App\Models\CreditoHora;
use App\Models\Demanda;
use App\Models\Grupo;
use App\Models\Milestone;
use App\Models\User;
use App\Models\Validacao;
use App\Notifications\AjustesSolicitados;
use App\Notifications\DemandaParada;
use App\Notifications\MilestoneEmRisco;
use Dompdf\Dompdf;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\MontaCenario;
use Tests\TestCase;

/**
 * Regressões dos problemas encontrados na análise do projeto
 * (novembro/2026). Cada teste falhava antes da correção correspondente.
 */
class CorrecoesAnaliseTest extends TestCase
{
    use MontaCenario, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Notification::fake();
        Storage::fake();
    }

    private function criarUsuario(string $papel): User
    {
        return User::create([
            'nome' => ucfirst($papel).' Teste',
            'email' => $papel.uniqid().'@conectaextensao.test',
            'password' => 'password',
            'papel' => $papel,
        ]);
    }

    /** Demanda em execução com grupo aprovado e professor responsável. */
    private function demandaEmExecucao(array $membros, array $atributos = []): array
    {
        $professor = $this->criarProfessor();
        $grupo = $this->criarGrupo($membros);
        $demanda = $this->criarDemanda(array_merge([
            'status' => 'em_execucao',
            'professor_id' => $professor->id,
        ], $atributos));
        $this->criarCandidatura($demanda, $grupo, 'aprovada');

        return [$demanda, $grupo, $professor];
    }

    // ---------- Bugs confirmados ----------

    public function test_prazo_de_candidatura_vencido_conta_dias_uteis_no_passado(): void
    {
        $demanda = $this->criarDemanda([
            'prazo_candidatura_dias' => 5,
            'data_abertura_candidatura' => now()->subDays(30),
        ]);
        $this->assertTrue($demanda->prazoCandidaturaVencido());

        $recente = $this->criarDemanda(['prazo_candidatura_dias' => 5, 'data_abertura_candidatura' => now()]);
        $this->assertFalse($recente->prazoCandidaturaVencido());
    }

    public function test_tela_de_excecao_do_admin_abre(): void
    {
        [$demanda] = $this->demandaEmExecucao([$this->criarEstudante()]);
        $milestone = $this->criarMilestone($demanda, ['status' => 'em_risco', 'em_risco_desde' => now()->subDays(2)]);

        $this->actingAs($this->criarUsuario('admin'))
            ->get(route('admin.excecoes.show', $milestone))
            ->assertOk()
            ->assertSee('Milestone em risco');
    }

    public function test_tela_de_excecao_abre_com_historico_de_auditoria(): void
    {
        [$demanda] = $this->demandaEmExecucao([$this->criarEstudante()]);
        $milestone = $this->criarMilestone($demanda, ['status' => 'em_andamento', 'prazo' => now()->subDays(10)]);

        // O job registra a auditoria ao marcar o milestone em risco.
        $this->artisan('conectaextensao:verificar-prazos')->assertSuccessful();
        $this->assertSame('em_risco', $milestone->refresh()->status);

        $this->actingAs($this->criarUsuario('admin'))
            ->get(route('admin.excecoes.show', $milestone))
            ->assertOk();
    }

    public function test_pdf_do_certificado_so_para_o_dono(): void
    {
        $dono = $this->criarEstudante();
        $demanda = $this->criarDemanda(['status' => 'concluida']);
        $certificado = Certificado::create([
            'estudante_id' => $dono->id, 'demanda_id' => $demanda->id,
            'horas_totais' => 10, 'data_emissao' => now(),
        ]);

        $this->actingAs($this->criarEstudante('Outro'))
            ->get(route('estudante.certificados.pdf', $certificado))
            ->assertForbidden();

        $resposta = $this->actingAs($dono)->get(route('estudante.certificados.pdf', $certificado));

        if (class_exists(Dompdf::class)) {
            $resposta->assertOk()->assertHeader('Content-Type', 'application/pdf');
        } else {
            // vendor sem o Dompdf: erro claro em vez de 500
            $resposta->assertStatus(503);
        }
    }

    public function test_nao_aceita_entrega_em_milestone_concluido(): void
    {
        $estudante = $this->criarEstudante();
        [$demanda] = $this->demandaEmExecucao([$estudante]);
        $milestone = $this->criarMilestone($demanda, ['status' => 'concluido']);

        $this->actingAs($estudante)
            ->post(route('estudante.milestones.entrega', $milestone), [
                'entrega' => UploadedFile::fake()->create('entrega.pdf', 10),
            ])
            ->assertSessionHasErrors('entrega');

        $this->assertSame('concluido', $milestone->refresh()->status);
    }

    public function test_entrega_rejeita_executavel_e_aceita_pdf(): void
    {
        $estudante = $this->criarEstudante();
        [$demanda] = $this->demandaEmExecucao([$estudante]);
        $milestone = $this->criarMilestone($demanda, ['status' => 'em_andamento']);

        $this->actingAs($estudante)
            ->post(route('estudante.milestones.entrega', $milestone), [
                'entrega' => UploadedFile::fake()->create('virus.exe', 10),
            ])
            ->assertSessionHasErrors('entrega');
        $this->assertSame('em_andamento', $milestone->refresh()->status);

        $this->actingAs($estudante)
            ->post(route('estudante.milestones.entrega', $milestone), [
                'entrega' => UploadedFile::fake()->create('relatorio.pdf', 10, 'application/pdf'),
            ])
            ->assertSessionHasNoErrors();
        $this->assertSame('aguardando_validacao', $milestone->refresh()->status);
    }

    public function test_coordenacao_nao_retria_demanda_em_execucao(): void
    {
        [$demanda] = $this->demandaEmExecucao([$this->criarEstudante()]);

        $this->actingAs($this->criarUsuario('coordenacao'))
            ->post(route('coordenacao.triagem.store', $demanda), [
                'nivel_complexidade' => 1,
                'departamento_id' => $this->criarDepartamento('Outro')->id,
                'professor_id' => $this->criarProfessor()->id,
                'horas_min' => 1, 'horas_max' => 2,
                'substitui_servico_profissional' => 0,
            ])
            ->assertStatus(422);

        $this->assertSame('em_execucao', $demanda->refresh()->status);
    }

    public function test_triagem_exige_professor_de_verdade(): void
    {
        $coordenacao = $this->criarUsuario('coordenacao');
        $demanda = $this->criarDemanda(['status' => 'pendente_triagem']);

        $this->actingAs($coordenacao)
            ->post(route('coordenacao.triagem.store', $demanda), [
                'nivel_complexidade' => 1,
                'departamento_id' => $this->criarDepartamento()->id,
                'professor_id' => $coordenacao->id,
                'horas_min' => 1, 'horas_max' => 2,
                'substitui_servico_profissional' => 0,
            ])
            ->assertSessionHasErrors('professor_id');

        $this->assertSame('pendente_triagem', $demanda->refresh()->status);
    }

    public function test_login_tem_limite_de_tentativas(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.store'), ['email' => 'x@x.test', 'password' => 'errada'])->assertRedirect();
        }

        $this->post(route('login.store'), ['email' => 'x@x.test', 'password' => 'errada'])->assertStatus(429);
    }

    // ---------- Regras de negócio ----------

    public function test_instituicao_recusada_ve_mensagem_de_recusa(): void
    {
        $instituicao = $this->criarInstituicao('recusada');

        $this->post(route('login.store'), ['email' => $instituicao->usuario->email, 'password' => 'password'])
            ->assertSessionHasErrors(['email' => 'O cadastro da sua instituição foi recusado pela coordenação. Entre em contato com a coordenação de extensão.']);

        $this->assertGuest();
    }

    public function test_pedido_de_ajustes_zera_aprovacoes_e_avisa_o_grupo(): void
    {
        $estudante = $this->criarEstudante();
        [$demanda, $grupo, $professor] = $this->demandaEmExecucao([$estudante], ['nivel_complexidade' => 3]);
        $milestone = $this->criarMilestone($demanda);
        Validacao::create(['milestone_id' => $milestone->id, 'instituicao_aprovou' => true, 'instituicao_data' => now()]);

        $this->actingAs($professor)
            ->post(route('professor.milestones.ajustes', $milestone), ['comentario' => 'Faltou a seção de resultados.'])
            ->assertSessionHasNoErrors();

        $milestone->refresh();
        $this->assertSame('em_andamento', $milestone->status);
        $this->assertFalse($milestone->validacao->instituicao_aprovou);
        Notification::assertSentTo($estudante, AjustesSolicitados::class);

        // Nova entrega + só o professor aprova: no nível 3 ainda falta a instituição.
        $this->actingAs($estudante)->post(route('estudante.milestones.entrega', $milestone), [
            'entrega' => UploadedFile::fake()->create('v2.pdf', 10, 'application/pdf'),
        ]);
        $this->actingAs($professor)->post(route('professor.milestones.validar', $milestone));

        $this->assertSame('aguardando_validacao', $milestone->refresh()->status);
    }

    public function test_nao_pede_ajustes_em_milestone_concluido(): void
    {
        [$demanda, , $professor] = $this->demandaEmExecucao([$this->criarEstudante()]);
        $milestone = $this->criarMilestone($demanda, ['status' => 'concluido']);

        $this->actingAs($professor)
            ->post(route('professor.milestones.ajustes', $milestone), ['comentario' => 'Refazer.'])
            ->assertStatus(422);

        $this->assertSame('concluido', $milestone->refresh()->status);
    }

    public function test_professor_nao_aprova_duas_vezes(): void
    {
        [$demanda, , $professor] = $this->demandaEmExecucao([$this->criarEstudante()], ['nivel_complexidade' => 3]);
        $milestone = $this->criarMilestone($demanda);

        $this->actingAs($professor)->post(route('professor.milestones.validar', $milestone))->assertRedirect();
        $this->actingAs($professor)->post(route('professor.milestones.validar', $milestone))->assertStatus(422);
    }

    public function test_horas_ficam_com_quem_participou_de_cada_milestone(): void
    {
        $quemSai = $this->criarEstudante('Sai no meio');
        $quemFica = $this->criarEstudante('Fica até o fim');
        [$demanda, $grupo, $professor] = $this->demandaEmExecucao([$quemSai, $quemFica], ['nivel_complexidade' => 2]);
        $m1 = $this->criarMilestone($demanda, ['ordem' => 1, 'horas_creditadas' => 10]);
        $m2 = $this->criarMilestone($demanda, ['ordem' => 2, 'horas_creditadas' => 20, 'status' => 'nao_iniciado']);

        $this->actingAs($professor)->post(route('professor.milestones.validar', $m1));

        // Um sai, outro entra depois do primeiro milestone.
        $this->actingAs($quemSai)->delete(route('estudante.grupo.sair'));
        $quemEntra = $this->criarEstudante('Entra depois');
        $grupo->membros()->attach($quemEntra->id);

        $m2->refresh()->update(['status' => 'aguardando_validacao']);
        $this->actingAs($professor)->post(route('professor.milestones.validar', $m2));

        $this->assertSame('concluida', $demanda->refresh()->status);
        $horas = Certificado::where('demanda_id', $demanda->id)->pluck('horas_totais', 'estudante_id');
        $this->assertSame(10, $horas[$quemSai->id]);
        $this->assertSame(30, $horas[$quemFica->id]);
        $this->assertSame(20, $horas[$quemEntra->id]);
    }

    public function test_ultimo_membro_nao_abandona_grupo_com_demanda_em_execucao(): void
    {
        $estudante = $this->criarEstudante();
        [, $grupo] = $this->demandaEmExecucao([$estudante]);

        $this->actingAs($estudante)->delete(route('estudante.grupo.sair'))->assertSessionHasErrors('grupo');
        $this->assertTrue($grupo->membros()->whereKey($estudante->id)->exists());
    }

    public function test_banco_garante_um_grupo_por_estudante(): void
    {
        $estudante = $this->criarEstudante();
        $this->criarGrupo([$estudante]);

        $this->expectException(UniqueConstraintViolationException::class);
        Grupo::create(['nome' => 'Outro', 'criado_por' => $estudante->id])->membros()->attach($estudante->id);
    }

    public function test_aprovacao_nivel_3_ignora_linhas_em_branco_e_valida_faixa_de_horas(): void
    {
        $professor = $this->criarProfessor();
        $demanda = $this->criarDemanda(['nivel_complexidade' => 3, 'horas_min' => 20, 'horas_max' => 40, 'professor_id' => $professor->id]);
        $candidatura = $this->criarCandidatura($demanda, $this->criarGrupo());
        $prazo = now()->addDays(10)->toDateString();
        $vazia = ['titulo' => '', 'horas_creditadas' => '', 'prazo' => ''];

        $this->actingAs($professor)
            ->post(route('professor.candidaturas.aprovar', $candidatura), [
                'milestones' => [['titulo' => 'Único', 'horas_creditadas' => 50, 'prazo' => $prazo], $vazia, $vazia],
            ])
            ->assertSessionHasErrors('milestones');
        $this->assertSame('pendente', $candidatura->refresh()->status);

        $this->actingAs($professor)
            ->post(route('professor.candidaturas.aprovar', $candidatura), [
                'milestones' => [
                    ['titulo' => 'Diagnóstico', 'horas_creditadas' => 10, 'prazo' => $prazo],
                    ['titulo' => 'Entrega', 'horas_creditadas' => 20, 'prazo' => $prazo],
                    $vazia,
                ],
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('aprovada', $candidatura->refresh()->status);
        $this->assertSame(2, $demanda->milestones()->count());
    }

    public function test_reabertura_completa_para_outro_grupo(): void
    {
        Configuracao::set('dias_ate_habilitar_reabertura', '7');

        $original = $this->criarEstudante('Grupo original');
        [$demanda, $grupoOriginal, $professor] = $this->demandaEmExecucao([$original], ['nivel_complexidade' => 2]);
        $m1 = $this->criarMilestone($demanda, ['ordem' => 1, 'horas_creditadas' => 10]);
        $m2 = $this->criarMilestone($demanda, ['ordem' => 2, 'horas_creditadas' => 15, 'status' => 'nao_iniciado']);
        $this->actingAs($professor)->post(route('professor.milestones.validar', $m1));

        $m2->refresh()->update(['status' => 'em_risco', 'em_risco_desde' => now()->subDays(2)]);
        $admin = $this->criarUsuario('admin');

        // Antes do prazo configurado, a reabertura não está liberada.
        $this->actingAs($admin)
            ->post(route('admin.excecoes.resolver', $m2), ['decisao' => 'reabrir'])
            ->assertSessionHasErrors('decisao');

        $m2->update(['em_risco_desde' => now()->subDays(8)]);
        $this->actingAs($admin)->post(route('admin.excecoes.resolver', $m2), ['decisao' => 'reabrir'])->assertRedirect();

        $this->assertSame('reaberta', $demanda->refresh()->status);
        $this->assertSame('nao_iniciado', $m2->refresh()->status);
        $this->assertSame(10, Certificado::where('estudante_id', $original->id)->value('horas_totais'));

        // A demanda reaberta aparece e aceita candidatura de outro grupo.
        $novo = $this->criarEstudante('Grupo novo');
        $this->criarGrupo([$novo]);
        $this->actingAs($novo)->get(route('estudante.demandas.index'))->assertSee($demanda->titulo);
        $this->actingAs($novo)
            ->post(route('estudante.demandas.candidatar', $demanda), ['mensagem' => 'Queremos continuar o trabalho desta demanda.'])
            ->assertSessionHasNoErrors();

        $candidatura = $demanda->candidaturas()->where('status', 'pendente')->firstOrFail();
        $this->actingAs($professor)->post(route('professor.candidaturas.aprovar', $candidatura))->assertSessionHasNoErrors();

        $this->assertSame('em_execucao', $demanda->refresh()->status);
        $this->assertSame(2, $demanda->milestones()->count(), 'não pode duplicar milestones');
        $this->assertSame('em_andamento', $m2->refresh()->status);

        $m2->update(['status' => 'aguardando_validacao']);
        $this->actingAs($professor)->post(route('professor.milestones.validar', $m2));

        $this->assertSame('concluida', $demanda->refresh()->status);
        $this->assertSame(15, Certificado::where('estudante_id', $novo->id)->value('horas_totais'));
        $this->assertSame(10, Certificado::where('estudante_id', $original->id)->value('horas_totais'));
    }

    // ---------- Job agendado ----------

    public function test_job_respeita_tolerancia_e_nao_repete_alertas(): void
    {
        Configuracao::set('dias_ate_em_risco', '3');
        Configuracao::set('dias_ate_habilitar_reabertura', '7');
        $admin = $this->criarUsuario('admin');

        [$demanda] = $this->demandaEmExecucao([$this->criarEstudante()]);
        $dentroDaTolerancia = $this->criarMilestone($demanda, ['status' => 'em_andamento', 'prazo' => now()->subDays(2)]);
        $vencido = $this->criarMilestone($demanda, ['ordem' => 2, 'status' => 'em_andamento', 'prazo' => now()->subDays(5)]);
        $prolongado = $this->criarMilestone($demanda, ['ordem' => 3, 'status' => 'em_risco', 'em_risco_desde' => now()->subDays(10)]);

        $this->artisan('conectaextensao:verificar-prazos')->assertSuccessful();
        $this->artisan('conectaextensao:verificar-prazos')->assertSuccessful();

        $this->assertSame('em_andamento', $dentroDaTolerancia->refresh()->status);
        $this->assertSame('em_risco', $vencido->refresh()->status);
        $this->assertNotNull($prolongado->refresh()->alerta_risco_prolongado_em);

        Notification::assertSentToTimes($admin, MilestoneEmRisco::class, 1);
    }

    public function test_demanda_parada_avisada_uma_vez(): void
    {
        Configuracao::set('dias_ate_marcar_parada', '5');
        $coordenacao = $this->criarUsuario('coordenacao');
        $this->criarDemanda(['data_abertura_candidatura' => now()->subDays(6)]);
        $this->criarDemanda(['titulo' => 'Recente', 'data_abertura_candidatura' => now()->subDays(1)]);

        $this->artisan('conectaextensao:verificar-prazos')->assertSuccessful();
        $this->artisan('conectaextensao:verificar-prazos')->assertSuccessful();

        Notification::assertSentToTimes($coordenacao, DemandaParada::class, 1);
    }

    // ---------- Qualidade ----------

    public function test_listagens_do_admin_paginam(): void
    {
        $admin = $this->criarUsuario('admin');
        for ($i = 0; $i < 30; $i++) {
            $this->criarEstudante("Estudante {$i}");
        }

        $this->actingAs($admin)->get(route('admin.usuarios.index'))
            ->assertOk()
            ->assertSee('Página 1 de 2');

        $this->actingAs($admin)->get(route('admin.demandas.index'))->assertOk();
    }

    public function test_creditos_ficam_registrados_por_milestone(): void
    {
        $estudante = $this->criarEstudante();
        [$demanda, , $professor] = $this->demandaEmExecucao([$estudante]);
        $milestone = $this->criarMilestone($demanda, ['horas_creditadas' => 12]);

        $this->actingAs($professor)->post(route('professor.milestones.validar', $milestone));

        $this->assertSame(12, CreditoHora::where('estudante_id', $estudante->id)->value('horas'));
    }
}

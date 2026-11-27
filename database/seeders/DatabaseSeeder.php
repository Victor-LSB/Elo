<?php

namespace Database\Seeders;

use App\Models\Auditoria;
use App\Models\Candidatura;
use App\Models\Certificado;
use App\Models\ChecklistEtico;
use App\Models\Configuracao;
use App\Models\CreditoHora;
use App\Models\Demanda;
use App\Models\Departamento;
use App\Models\Grupo;
use App\Models\Instituicao;
use App\Models\Milestone;
use App\Models\User;
use App\Models\Validacao;
use App\Notifications\CandidaturaRespondida;
use App\Notifications\NovaCandidatura;
use App\Notifications\ValidacaoConcluida;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Seeder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Cenário de demonstração: o piloto simulado do 2º semestre de 2026, com
 * os mesmos números da apresentação.
 *
 *  - 3 instituições fictícias: ONG Girassol, Banco de Alimentos Solidário
 *    e EMEF Recanto Verde
 *  - 6 demandas: 3 concluídas, 1 em execução, 1 aberta para candidatura e
 *    1 retida pelo checklist ético
 *  - 13 estudantes em 4 grupos, 7 candidaturas
 *  - 10 certificados, 285 horas certificadas (180 + 45 + 60)
 *
 * Todas as pessoas e instituições são fictícias. A senha de todas as
 * contas vem de SEED_PASSWORD (padrão: "password"):
 *   SEED_PASSWORD='uma-senha-forte' php artisan db:seed --force
 */
class DatabaseSeeder extends Seeder
{
    private string $senha;

    private User $coordenacao;

    private User $admin;

    public function run(): void
    {
        $this->senha = (string) env('SEED_PASSWORD', 'password');

        Model::unguarded(function () {
            $this->configuracoes();
            $dep = $this->departamentos();
            $prof = $this->equipe($dep);
            $inst = $this->instituicoes();
            $grupos = $this->estudantesEGrupos();

            $this->demandaCadastroBeneficiarios($inst['girassol'], $dep['computacao'], $prof['marcos'], $grupos);
            $this->demandaPlanilhaDoacoes($inst['banco'], $dep['administracao'], $prof['ricardo'], $grupos);
            $this->demandaLetramentoDigital($inst['escola'], $dep['pedagogia'], $prof['helena'], $grupos);
            $this->demandaSiteInstitucional($inst['girassol'], $dep['design'], $prof['ana'], $grupos);
            $this->demandaContabilidade($inst['banco'], $dep['administracao'], $prof['ricardo']);
            $this->demandaJogosMatematica($inst['escola'], $dep['computacao'], $prof['marcos'], $grupos);
        });

        $this->command?->info('Cenário de demonstração criado: 3 instituições, 6 demandas, 13 estudantes, 10 certificados (285 h).');
        $this->command?->info('Logins: qualquer e-mail @conectaextensao.test listado no README, senha definida em SEED_PASSWORD.');
    }

    // ------------------------------------------------------------------
    // Base
    // ------------------------------------------------------------------

    private function dia(string $data, string $hora = '10:00'): Carbon
    {
        return Carbon::parse("{$data} {$hora}", config('app.timezone'));
    }

    private function usuario(array $dados, string $criadoEm = '2026-08-01'): User
    {
        return User::create([
            ...$dados,
            'password' => $this->senha,
            'created_at' => $this->dia($criadoEm),
            'updated_at' => $this->dia($criadoEm),
        ]);
    }

    private function configuracoes(): void
    {
        foreach (['prazo_candidatura_dias' => '10', 'dias_ate_em_risco' => '3', 'dias_ate_habilitar_reabertura' => '7', 'dias_ate_marcar_parada' => '10'] as $chave => $valor) {
            Configuracao::set($chave, $valor);
        }
    }

    private function departamentos(): array
    {
        return [
            'computacao' => Departamento::create(['nome' => 'Computação', 'area' => 'Tecnologia']),
            'design' => Departamento::create(['nome' => 'Design', 'area' => 'Design']),
            'administracao' => Departamento::create(['nome' => 'Administração', 'area' => 'Gestão']),
            'pedagogia' => Departamento::create(['nome' => 'Pedagogia', 'area' => 'Educação']),
        ];
    }

    private function equipe(array $dep): array
    {
        $this->admin = $this->usuario(['nome' => 'Administração do Sistema', 'email' => 'admin@conectaextensao.test', 'papel' => 'admin'], '2026-07-20');
        $this->coordenacao = $this->usuario(['nome' => 'Coordenação de Extensão', 'email' => 'coordenacao@conectaextensao.test', 'papel' => 'coordenacao'], '2026-07-20');

        return [
            'marcos' => $this->usuario(['nome' => 'Prof. Marcos Vinícius', 'email' => 'marcos@conectaextensao.test', 'papel' => 'professor', 'departamento_id' => $dep['computacao']->id], '2026-07-22'),
            'ana' => $this->usuario(['nome' => 'Profa. Ana Tereza Lopes', 'email' => 'ana.tereza@conectaextensao.test', 'papel' => 'professor', 'departamento_id' => $dep['design']->id], '2026-07-22'),
            'ricardo' => $this->usuario(['nome' => 'Prof. Ricardo Alves', 'email' => 'ricardo@conectaextensao.test', 'papel' => 'professor', 'departamento_id' => $dep['administracao']->id], '2026-07-22'),
            'helena' => $this->usuario(['nome' => 'Profa. Helena Martins', 'email' => 'helena@conectaextensao.test', 'papel' => 'professor', 'departamento_id' => $dep['pedagogia']->id], '2026-07-22'),
        ];
    }

    private function instituicoes(): array
    {
        $criar = function (array $dados, string $responsavelEmail, string $cadastro, string $validacao) {
            $instituicao = Instituicao::create([
                ...$dados,
                'contato_email' => $responsavelEmail,
                'status' => 'ativa',
                'created_at' => $this->dia($cadastro),
                'updated_at' => $this->dia($validacao),
            ]);
            $this->usuario([
                'nome' => $dados['responsavel'],
                'email' => $responsavelEmail,
                'papel' => 'instituicao',
                'instituicao_id' => $instituicao->id,
            ], $cadastro);

            return $instituicao;
        };

        return [
            'girassol' => $criar([
                'nome' => 'ONG Girassol', 'tipo' => 'ong', 'responsavel' => 'Marina Duarte',
                'contato_telefone' => '(47) 99999-0001',
                'sobre' => 'Atendimento socioassistencial a famílias em situação de vulnerabilidade: cestas básicas, oficinas e encaminhamentos.',
            ], 'girassol@conectaextensao.test', '2026-08-04', '2026-08-05'),
            'banco' => $criar([
                'nome' => 'Banco de Alimentos Solidário', 'tipo' => 'ong', 'responsavel' => 'Fernanda Rocha',
                'contato_telefone' => '(47) 98888-2211',
                'sobre' => 'Arrecada alimentos de mercados e produtores da região e distribui para entidades cadastradas.',
            ], 'bancosolidario@conectaextensao.test', '2026-08-06', '2026-08-07'),
            'escola' => $criar([
                'nome' => 'EMEF Recanto Verde', 'tipo' => 'escola_publica', 'responsavel' => 'Sônia Ribeiro',
                'contato_telefone' => '(47) 3333-4040',
                'sobre' => 'Escola municipal de ensino fundamental com cerca de 600 alunos, do 1º ao 9º ano.',
            ], 'recantoverde@conectaextensao.test', '2026-08-11', '2026-08-12'),
        ];
    }

    /** 13 estudantes em 4 grupos. */
    private function estudantesEGrupos(): array
    {
        $estudante = fn (string $nome, string $email, string $curso, string $matricula) => $this->usuario([
            'nome' => $nome, 'email' => "{$email}@conectaextensao.test", 'papel' => 'estudante',
            'curso' => $curso, 'matricula' => $matricula,
        ], '2026-08-15');

        $grupo = function (string $nome, string $criadoEm, array $membros) {
            $g = Grupo::create([
                'nome' => $nome, 'criado_por' => $membros[0]->id,
                'created_at' => $this->dia($criadoEm), 'updated_at' => $this->dia($criadoEm),
            ]);
            $g->membros()->attach(collect($membros)->mapWithKeys(fn ($m) => [$m->id => [
                'created_at' => $this->dia($criadoEm), 'updated_at' => $this->dia($criadoEm),
            ]])->all());

            return $g;
        };

        return [
            'vetor4' => $grupo('Vetor4', '2026-08-20', [
                $estudante('Larissa Costa', 'larissa', 'Sistemas para Internet', '2023001'),
                $estudante('Bruno Ferreira', 'bruno', 'Ciência da Computação', '2023002'),
                $estudante('Julia Andrade', 'julia', 'Design', '2023003'),
                $estudante('Rafael Pinto', 'rafael', 'Sistemas para Internet', '2023004'),
            ]),
            'maosDadas' => $grupo('Mãos Dadas', '2026-08-21', [
                $estudante('Camila Souza', 'camila', 'Administração', '2023010'),
                $estudante('Diego Martins', 'diego', 'Ciência da Computação', '2023011'),
                $estudante('Patrícia Lima', 'patricia', 'Administração', '2023012'),
            ]),
            'trilha' => $grupo('Trilha', '2026-08-22', [
                $estudante('Beatriz Nunes', 'beatriz', 'Pedagogia', '2023020'),
                $estudante('Lucas Oliveira', 'lucas', 'Pedagogia', '2023021'),
                $estudante('Mariana Teixeira', 'mariana', 'Design', '2023022'),
            ]),
            'pixel' => $grupo('Pixel Social', '2026-08-25', [
                $estudante('Gabriel Rocha', 'gabriel', 'Design', '2023030'),
                $estudante('Isabela Moura', 'isabela', 'Sistemas para Internet', '2023031'),
                $estudante('Thiago Ramos', 'thiago', 'Ciência da Computação', '2023032'),
            ]),
        ];
    }

    // ------------------------------------------------------------------
    // Helpers de cada etapa do fluxo
    // ------------------------------------------------------------------

    private function demanda(Instituicao $inst, array $dados, string $cadastro): Demanda
    {
        $demanda = Demanda::create([
            ...$dados,
            'instituicao_id' => $inst->id,
            'status' => 'pendente_triagem',
            'created_at' => $this->dia($cadastro, '09:30'),
            'updated_at' => $this->dia($cadastro, '09:30'),
        ]);
        $this->auditar($demanda, null, 'pendente_triagem', $inst->usuario, $cadastro, '09:30');

        return $demanda;
    }

    private function triar(Demanda $demanda, array $classificacao, string $data, ?string $justificativa = null): void
    {
        ChecklistEtico::create([
            'demanda_id' => $demanda->id,
            'substitui_servico_profissional' => $justificativa !== null,
            'justificativa' => $justificativa,
            'respondido_por' => $this->coordenacao->id,
            'created_at' => $this->dia($data, '14:00'),
            'updated_at' => $this->dia($data, '14:00'),
        ]);

        $status = $justificativa ? 'em_revisao_adicional' : 'aberta_candidatura';
        $demanda->update([
            ...$classificacao,
            'status' => $status,
            'prazo_candidatura_dias' => 10,
            'data_abertura_candidatura' => $justificativa ? null : $this->dia($data, '14:00'),
            'updated_at' => $this->dia($data, '14:00'),
        ]);
        $this->auditar($demanda, 'pendente_triagem', $status, $this->coordenacao, $data, '14:00');
    }

    private function candidatar(Demanda $demanda, Grupo $grupo, string $data, string $mensagem, bool $avisoLido = true): Candidatura
    {
        $c = Candidatura::create([
            'demanda_id' => $demanda->id, 'grupo_id' => $grupo->id, 'mensagem' => $mensagem,
            'status' => 'pendente',
            'created_at' => $this->dia($data, '16:20'), 'updated_at' => $this->dia($data, '16:20'),
        ]);
        $this->notificar($demanda->professor, NovaCandidatura::class, 'Nova candidatura recebida',
            "O grupo \"{$grupo->nome}\" se candidatou à demanda \"{$demanda->titulo}\".",
            route('professor.candidaturas.show', $demanda, absolute: false), $data, '16:20', lida: $avisoLido);

        return $c;
    }

    /** Aprova uma candidatura e rejeita automaticamente as demais pendentes. */
    private function aprovar(Candidatura $aprovada, string $data): void
    {
        $quando = $this->dia($data, '11:00');
        $demanda = $aprovada->demanda;

        $aprovada->update(['status' => 'aprovada', 'data_resposta' => $quando, 'updated_at' => $quando]);
        $demanda->candidaturas()->where('id', '!=', $aprovada->id)->where('status', 'pendente')
            ->update(['status' => 'rejeitada_automatica', 'data_resposta' => $quando, 'updated_at' => $quando]);

        $demanda->update(['status' => 'em_execucao', 'updated_at' => $quando]);
        $this->auditar($demanda, 'aberta_candidatura', 'em_execucao', $demanda->professor, $data, '11:00');

        foreach ($demanda->candidaturas()->with('grupo.membros')->get() as $c) {
            foreach ($c->grupo->membros as $membro) {
                $aprovadaEsta = $c->id === $aprovada->id;
                $this->notificar($membro, CandidaturaRespondida::class,
                    $aprovadaEsta ? 'Candidatura aprovada' : 'Demanda preenchida por outro grupo',
                    $aprovadaEsta
                        ? "Seu grupo foi aprovado para a demanda \"{$demanda->titulo}\". A execução já pode começar."
                        : "A demanda \"{$demanda->titulo}\" foi atribuída a outro grupo. Seu grupo está liberado para novas candidaturas.",
                    route('estudante.horas.index', absolute: false), $data, '11:00', lida: true);
            }
        }
    }

    private function milestone(Demanda $demanda, int $ordem, string $titulo, int $horas, string $prazo, string $status): Milestone
    {
        return Milestone::create([
            'demanda_id' => $demanda->id, 'ordem' => $ordem, 'titulo' => $titulo,
            'horas_creditadas' => $horas, 'prazo' => $prazo, 'status' => $status,
            'created_at' => $demanda->updated_at, 'updated_at' => $demanda->updated_at,
        ]);
    }

    /** Grava um PDF de demonstração como arquivo de entrega. */
    private function entregar(Milestone $m, string $data, string $nomeArquivo): void
    {
        $path = 'entregas/milestones/demo-'.$m->id.'-'.Str::slug($nomeArquivo).'.pdf';
        Storage::put($path, $this->pdfDemo("Entrega: {$m->titulo}"));

        $m->update([
            'entrega_path' => $path, 'data_entrega' => $this->dia($data, '18:40'),
            'status' => 'aguardando_validacao', 'updated_at' => $this->dia($data, '18:40'),
        ]);
    }

    /**
     * Valida e conclui um milestone: cria a validação, credita as horas a
     * cada membro do grupo e libera o próximo milestone.
     */
    private function concluir(Milestone $m, Grupo $grupo, User $professor, string $dataProfessor, ?string $dataInstituicao = null): void
    {
        $conclusao = $this->dia($dataInstituicao ?? $dataProfessor, $dataInstituicao ? '15:10' : '10:30');

        Validacao::updateOrCreate(['milestone_id' => $m->id], [
            'professor_id' => $professor->id, 'professor_aprovou' => true, 'professor_data' => $this->dia($dataProfessor, '10:30'),
            'instituicao_aprovou' => $dataInstituicao !== null, 'instituicao_data' => $dataInstituicao ? $conclusao : null,
            'updated_at' => $conclusao,
        ]);

        $m->update(['status' => 'concluido', 'data_conclusao' => $conclusao, 'updated_at' => $conclusao]);
        $this->auditar($m, 'aguardando_validacao', 'concluido', $professor, $conclusao->toDateString(), $conclusao->format('H:i'));

        foreach ($grupo->membros as $membro) {
            CreditoHora::create([
                'milestone_id' => $m->id, 'estudante_id' => $membro->id, 'grupo_id' => $grupo->id,
                'horas' => $m->horas_creditadas, 'created_at' => $conclusao, 'updated_at' => $conclusao,
            ]);
            $this->notificar($membro, ValidacaoConcluida::class, 'Horas creditadas',
                "O milestone \"{$m->titulo}\" foi validado e {$m->horas_creditadas}h foram creditadas ao seu grupo.",
                route('estudante.horas.index', absolute: false), $conclusao->toDateString(), $conclusao->format('H:i'),
                lida: $conclusao->lt(now()->subDays(3)));
        }

        $m->demanda->milestones()->where('ordem', $m->ordem + 1)->where('status', 'nao_iniciado')
            ->update(['status' => 'em_andamento', 'updated_at' => $conclusao]);
    }

    private function concluirDemanda(Demanda $demanda, string $data): void
    {
        $quando = $this->dia($data, '15:30');
        $demanda->update(['status' => 'concluida', 'updated_at' => $quando]);
        $this->auditar($demanda, 'em_execucao', 'concluida', null, $data, '15:30');

        $horas = CreditoHora::whereIn('milestone_id', $demanda->milestones()->select('id'))
            ->selectRaw('estudante_id, SUM(horas) as total')->groupBy('estudante_id')->pluck('total', 'estudante_id');

        foreach ($horas as $estudanteId => $total) {
            Certificado::create([
                'estudante_id' => $estudanteId, 'demanda_id' => $demanda->id,
                'horas_totais' => (int) $total, 'data_emissao' => $quando,
                'created_at' => $quando, 'updated_at' => $quando,
            ]);
        }
    }

    private function auditar(Model $entidade, ?string $de, string $para, ?User $usuario, string $data, string $hora = '10:00', ?string $obs = null): void
    {
        Auditoria::create([
            'auditavel_type' => get_class($entidade), 'auditavel_id' => $entidade->id,
            'usuario_id' => $usuario?->id, 'status_anterior' => $de, 'status_novo' => $para,
            'observacao' => $obs, 'created_at' => $this->dia($data, $hora),
        ]);
    }

    /** Grava uma notificação no painel (sem disparar e-mail). */
    private function notificar(?User $usuario, string $tipo, string $titulo, string $mensagem, string $url, string $data, string $hora, bool $lida): void
    {
        if (! $usuario) {
            return;
        }

        $quando = $this->dia($data, $hora);
        DB::table('notifications')->insert([
            'id' => (string) Str::uuid(),
            'type' => $tipo,
            'notifiable_type' => User::class,
            'notifiable_id' => $usuario->id,
            'data' => json_encode(['titulo' => $titulo, 'mensagem' => $mensagem, 'url' => $url], JSON_UNESCAPED_UNICODE),
            'read_at' => $lida ? $quando->copy()->addHours(2) : null,
            'created_at' => $quando,
            'updated_at' => $quando,
        ]);
    }

    private function pdfDemo(string $texto): string
    {
        $texto = str_replace(['\\', '(', ')'], ['\\\\', '\\(', '\\)'], Str::ascii($texto));
        $conteudo = "BT /F1 18 Tf 72 760 Td ({$texto}) Tj 0 -30 Td /F1 12 Tf (Arquivo de demonstracao - ConectaExtensao) Tj ET";
        $objs = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length '.strlen($conteudo)." >>\nstream\n{$conteudo}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objs as $i => $obj) {
            $offsets[] = strlen($pdf);
            $pdf .= ($i + 1)." 0 obj\n{$obj}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= "xref\n0 ".(count($objs) + 1)."\n0000000000 65535 f \n";
        foreach ($offsets as $o) {
            $pdf .= sprintf("%010d 00000 n \n", $o);
        }

        return $pdf.'trailer << /Size '.(count($objs) + 1)." /Root 1 0 R >>\nstartxref\n{$xref}\n%EOF\n";
    }

    // ------------------------------------------------------------------
    // As 6 demandas do piloto
    // ------------------------------------------------------------------

    /** Caso do slide: nível 3, Vetor4, 15 + 20 + 10 h, um pedido de ajustes. */
    private function demandaCadastroBeneficiarios(Instituicao $inst, Departamento $dep, User $prof, array $g): void
    {
        $d = $this->demanda($inst, [
            'titulo' => 'Sistema de cadastro de beneficiários',
            'descricao' => 'Hoje o cadastro das famílias atendidas é feito em fichas de papel. Precisamos de um sistema simples para cadastrar, buscar e acompanhar os atendimentos, com um relatório mensal para prestação de contas.',
            'area_sugerida' => 'Tecnologia', 'nivel_estimado' => 3,
        ], '2026-08-18');

        $this->triar($d, ['nivel_complexidade' => 3, 'departamento_id' => $dep->id, 'professor_id' => $prof->id, 'horas_min' => 40, 'horas_max' => 60], '2026-08-25');

        $c = $this->candidatar($d->refresh(), $g['vetor4'], '2026-08-27', 'Já desenvolvemos um sistema de cadastro parecido no Projeto Integrador e temos uma integrante de Design para cuidar da usabilidade.');
        $this->candidatar($d, $g['trilha'], '2026-08-29', 'Temos experiência com atendimento a famílias no estágio de Pedagogia e queremos apoiar a parte de levantamento com a equipe da ONG.');
        $this->aprovar($c, '2026-09-08');

        $m1 = $this->milestone($d, 1, 'Levantamento de requisitos e prototipação', 15, '2026-09-30', 'em_andamento');
        $m2 = $this->milestone($d, 2, 'Cadastro e busca de beneficiários (CRUD)', 20, '2026-11-05', 'nao_iniciado');
        $m3 = $this->milestone($d, 3, 'Relatório mensal e exportação', 10, '2026-11-28', 'nao_iniciado');

        $this->entregar($m1, '2026-09-26', 'requisitos-e-prototipo');
        $this->concluir($m1, $g['vetor4'], $prof, '2026-09-28', '2026-09-29');

        // Primeira entrega do CRUD volta com pedido de ajustes.
        $this->entregar($m2->refresh(), '2026-10-24', 'cadastro-v1');
        Validacao::create(['milestone_id' => $m2->id, 'comentario' => 'Falta a busca por CPF e o campo de composição familiar. O restante está ótimo.', 'created_at' => $this->dia('2026-10-27'), 'updated_at' => $this->dia('2026-10-27')]);
        $m2->update(['status' => 'em_andamento', 'updated_at' => $this->dia('2026-10-27')]);
        $this->auditar($m2, 'aguardando_validacao', 'em_andamento', $prof, '2026-10-27', '10:00', 'Ajustes solicitados pelo professor.');
        $this->entregar($m2, '2026-10-31', 'cadastro-v2');
        $this->concluir($m2, $g['vetor4'], $prof, '2026-11-02', '2026-11-03');

        $this->entregar($m3->refresh(), '2026-11-21', 'relatorio-mensal');
        $this->concluir($m3, $g['vetor4'], $prof, '2026-11-23', '2026-11-24');

        $this->concluirDemanda($d, '2026-11-24');
        $this->notificar($inst->usuario, ValidacaoConcluida::class, 'Demanda concluída',
            "Todos os milestones de \"{$d->titulo}\" foram validados. Os certificados do grupo foram emitidos.",
            route('instituicao.demandas.show', $d, absolute: false), '2026-11-24', '15:30', lida: false);
    }

    /** Nível 1, Mãos Dadas, 15 h. */
    private function demandaPlanilhaDoacoes(Instituicao $inst, Departamento $dep, User $prof, array $g): void
    {
        $d = $this->demanda($inst, [
            'titulo' => 'Planilha de controle de doações',
            'descricao' => 'Controlar as doações que entram e saem do estoque e gerar um resumo mensal para os parceiros.',
            'area_sugerida' => 'Gestão', 'nivel_estimado' => 1,
        ], '2026-08-20');

        $this->triar($d, ['nivel_complexidade' => 1, 'departamento_id' => $dep->id, 'professor_id' => $prof->id, 'horas_min' => 10, 'horas_max' => 15], '2026-08-27');

        $c = $this->candidatar($d->refresh(), $g['maosDadas'], '2026-08-28', 'Somos dois estudantes de Administração e um de Computação. Podemos montar a planilha e treinar a equipe para usá-la.');
        $this->aprovar($c, '2026-09-01');

        $m = $this->milestone($d, 1, $d->titulo, 15, '2026-10-01', 'em_andamento');
        $this->entregar($m, '2026-09-26', 'planilha-doacoes');
        $this->concluir($m, $g['maosDadas'], $prof, '2026-09-30');
        $this->concluirDemanda($d, '2026-09-30');
    }

    /** Nível 2, Trilha (depois de perder o cadastro de beneficiários), 20 h. */
    private function demandaLetramentoDigital(Instituicao $inst, Departamento $dep, User $prof, array $g): void
    {
        $d = $this->demanda($inst, [
            'titulo' => 'Oficinas de letramento digital para famílias',
            'descricao' => 'Muitas famílias não conseguem acessar o boletim e os avisos online da escola. Queremos oficinas aos sábados ensinando o básico de celular, e-mail e o aplicativo da prefeitura.',
            'area_sugerida' => 'Educação', 'nivel_estimado' => 2,
        ], '2026-08-25');

        $this->triar($d, ['nivel_complexidade' => 2, 'departamento_id' => $dep->id, 'professor_id' => $prof->id, 'horas_min' => 15, 'horas_max' => 20], '2026-09-01');

        $this->candidatar($d->refresh(), $g['pixel'], '2026-09-03', 'Podemos preparar materiais visuais simples e conduzir as oficinas com a equipe da escola.');
        $c = $this->candidatar($d, $g['trilha'], '2026-09-09', 'Duas integrantes são de Pedagogia e já conduziram oficinas para adultos. Propomos quatro encontros com material impresso.');
        $this->aprovar($c, '2026-09-12');

        $m = $this->milestone($d, 1, $d->titulo, 20, '2026-11-14', 'em_andamento');
        $this->entregar($m, '2026-11-10', 'relatorio-oficinas');
        $this->concluir($m, $g['trilha'], $prof, '2026-11-12');
        $this->concluirDemanda($d, '2026-11-12');
    }

    /** Nível 2 em execução, Pixel Social; passou por "em risco" e ganhou prazo. */
    private function demandaSiteInstitucional(Instituicao $inst, Departamento $dep, User $prof, array $g): void
    {
        $d = $this->demanda($inst, [
            'titulo' => 'Site institucional para divulgação de eventos',
            'descricao' => 'Um site simples para divulgar campanhas e eventos da ONG, com formulário de inscrição de voluntários.',
            'area_sugerida' => 'Tecnologia', 'nivel_estimado' => 2,
        ], '2026-09-10');

        $this->triar($d, ['nivel_complexidade' => 2, 'departamento_id' => $dep->id, 'professor_id' => $prof->id, 'horas_min' => 15, 'horas_max' => 25], '2026-09-15');

        $c = $this->candidatar($d->refresh(), $g['pixel'], '2026-09-16', 'Somos de Design e Sistemas para Internet. Entregamos o site publicado e um guia para a ONG atualizar os eventos sozinha.');
        $this->aprovar($c, '2026-09-22');

        $m = $this->milestone($d, 1, $d->titulo, 25, '2026-11-06', 'em_andamento');

        // Atrasou, ficou em risco e o admin deu mais prazo.
        $m->update(['status' => 'em_risco', 'em_risco_desde' => $this->dia('2026-11-10', '00:05'), 'updated_at' => $this->dia('2026-11-10', '00:05')]);
        $this->auditar($m, 'em_andamento', 'em_risco', null, '2026-11-10', '00:05');
        $m->update(['status' => 'em_andamento', 'prazo' => '2026-12-12', 'em_risco_desde' => null, 'updated_at' => $this->dia('2026-11-12', '09:15')]);
        $this->auditar($m, 'em_risco', 'em_andamento', $this->admin, '2026-11-12', '09:15', 'Prazo estendido: o grupo explicou o atraso (provas) e já tem o layout aprovado.');
    }

    /** Retida pelo checklist ético: substituiria o trabalho de um contador. */
    private function demandaContabilidade(Instituicao $inst, Departamento $dep, User $prof): void
    {
        $d = $this->demanda($inst, [
            'titulo' => 'Contabilidade mensal da associação',
            'descricao' => 'Fazer a escrituração contábil mensal e as obrigações fiscais da associação, que hoje são feitas por um voluntário.',
            'area_sugerida' => 'Gestão', 'nivel_estimado' => 2,
        ], '2026-10-06');

        $this->triar($d, ['nivel_complexidade' => 2, 'departamento_id' => $dep->id, 'professor_id' => $prof->id, 'horas_min' => 20, 'horas_max' => 30], '2026-10-08',
            justificativa: 'A escrituração contábil e as obrigações fiscais são atribuições de contador habilitado. A demanda substituiria um serviço profissional; sugerir à instituição uma capacitação em controle financeiro no lugar.');
    }

    /** Aberta para candidatura, com uma candidatura pendente da Mãos Dadas. */
    private function demandaJogosMatematica(Instituicao $inst, Departamento $dep, User $prof, array $g): void
    {
        $d = $this->demanda($inst, [
            'titulo' => 'Jogos educativos de matemática',
            'descricao' => 'Jogos simples, que rodem nos computadores do laboratório, para reforçar frações e operações com os alunos do 5º e 6º ano.',
            'area_sugerida' => 'Tecnologia', 'nivel_estimado' => 2,
        ], '2026-11-03');

        $this->triar($d, ['nivel_complexidade' => 2, 'departamento_id' => $dep->id, 'professor_id' => $prof->id, 'horas_min' => 15, 'horas_max' => 30], '2026-11-10');

        $this->candidatar($d->refresh(), $g['maosDadas'], '2026-11-20', 'Depois da planilha do Banco de Alimentos, queremos um projeto com a escola. O Diego já fez jogos em HTML5 na disciplina de Programação Web.', avisoLido: false);
    }
}

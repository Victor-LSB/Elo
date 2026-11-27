# ConectaExtensão

Plataforma integradora de projetos de extensão: instituições da comunidade cadastram demandas, a coordenação faz a triagem, grupos de estudantes se candidatam e executam o trabalho em milestones validados por professor e instituição. Ao final, as horas viram certificado com verificação pública.

Feito em Laravel 13 (PHP 8.3+), Blade e SQLite no desenvolvimento (MySQL em produção, RNF-01).

## Como rodar

```bash
composer install
cp .env.example .env
php artisan key:generate
touch database/database.sqlite
php artisan migrate --seed
php artisan serve
```

Para as notificações saírem, rode também um worker de fila (elas são enviadas pela fila depois do commit):

```bash
php artisan queue:work
```

O job de prazos roda uma vez por dia pelo agendador. Em produção, configure o cron do Laravel (`* * * * * php artisan schedule:run`). Para rodar manualmente:

```bash
php artisan conectaextensao:verificar-prazos
```

Os e-mails vão para o log (`MAIL_MAILER=log`) até que um SMTP seja configurado.

### Logins de teste (seeder)

A senha de todos é `password`.

| Papel | E-mail |
|---|---|
| Admin | admin@conectaextensao.test |
| Coordenação | coordenacao@conectaextensao.test |
| Professor | marcos@conectaextensao.test, ana.tereza@conectaextensao.test |
| Instituição | girassol@conectaextensao.test, bancosolidario@conectaextensao.test |
| Estudante | larissa@, bruno@, julia@, rafael@conectaextensao.test |

## Papéis

- **Estudante**: forma grupo (por convite aceito), se candidata a demandas, envia entregas e baixa os certificados.
- **Instituição**: se cadastra (fica pendente até a coordenação validar), cadastra demandas e valida entregas.
- **Professor**: aprova ou rejeita candidaturas, define os milestones do nível 3, valida entregas ou pede ajustes.
- **Coordenação**: valida instituições e faz a triagem das demandas (nível, horas, departamento, professor e checklist ético).
- **Admin**: cria contas de professor e coordenação, ajusta parâmetros e resolve milestones em risco.

## Fluxo de uma demanda

```
pendente_triagem ──triagem──▶ aberta_candidatura ──aprovação──▶ em_execucao ──último milestone──▶ concluida
        │                            ▲                               │
        └─checklist ético──▶ em_revisao_adicional                    ├─admin: reabrir──▶ reaberta ──aprovação──▶ em_execucao
                                                                     └─admin: abandonar──▶ abandonada
```

- **Nível 1/2**: um milestone único. Basta a aprovação do professor **ou** da instituição.
- **Nível 3**: o professor define os milestones ao aprovar o grupo, e a soma das horas precisa caber na faixa da triagem. Cada entrega precisa da aprovação do professor **e** da instituição.
- Uma entrega nova ou um pedido de ajustes **zera** as aprovações já dadas.
- **Horas**: ao concluir um milestone, as horas são creditadas a cada membro do grupo naquele momento (`creditos_horas`). Quem sai do grupo mantém o que já fez, e quem entra depois recebe só os milestones seguintes.
- **Reabertura**: o admin só pode reabrir depois de `dias_ate_habilitar_reabertura` dias em risco. O grupo original recebe na hora o certificado das horas já creditadas. O novo grupo assume a partir do milestone em risco.

## Parâmetros (Admin → Configurações)

| Chave | Efeito |
|---|---|
| `prazo_candidatura_dias` | Prazo padrão (dias úteis) sugerido na triagem |
| `dias_ate_em_risco` | Tolerância após o prazo do milestone antes de marcá-lo "em risco" |
| `dias_ate_habilitar_reabertura` | Dias em risco até avisar o admin e liberar a reabertura |
| `dias_ate_marcar_parada` | Dias sem candidatura até a demanda aparecer como "parada" e a coordenação ser avisada |

Cada alerta do job é enviado uma única vez.

## Estrutura

- `app/Enums`: status de demanda, milestone e candidatura. Use os enums no código, nunca strings soltas.
- `app/Policies`: quem pode o quê (dono da demanda, professor orientador, membro do grupo…).
- `app/Models`: as regras de negócio (triagem, dupla validação, créditos, certificados).
- `app/Console/Commands/VerificarPrazosDemandas.php`: o job diário de prazos.
- `lang/pt_BR`: mensagens de validação em português.

## Testes

```bash
php artisan test
vendor/bin/pint --test   # estilo de código
```

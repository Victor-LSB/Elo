# Guia para agentes de código — ConectaExtensão

Leia o `README.md` primeiro: ele descreve os papéis, o fluxo de status e os parâmetros.

## Convenções

- Laravel 13, PHP 8.3, Blade sem framework de CSS. Os estilos compartilhados ficam em `resources/views/partials/dashboard-styles.blade.php`, e os específicos de cada tela vão em `@push('estilos')`.
- O código, os nomes e as mensagens são em **português**.
- Status: use `App\Enums\StatusDemanda`, `StatusMilestone` e `StatusCandidatura` (`->value` ao gravar/consultar). As views ainda comparam com as strings, que são os mesmos valores do banco.
- Autorização: use Policies em `app/Policies` com `Gate::authorize()`. O middleware `role:` só restringe o papel da rota.
- Operações que conferem uma regra e depois gravam (candidatar, aprovar, validar, aceitar convite) rodam em `DB::transaction` com `lockForUpdate()`.
- As notificações estendem `NotificacaoConectaExtensao`, que vai para a fila depois do commit.
- As horas são creditadas em `creditos_horas` quando cada milestone é concluído. O certificado é a soma desses créditos (`Demanda::emitirCertificados()`).

## Antes de terminar uma mudança

```bash
php artisan test
vendor/bin/pint --dirty
```

Todo bug corrigido ganha um teste em `tests/Feature`. O helper `Tests\MontaCenario` monta os cenários sem factories.

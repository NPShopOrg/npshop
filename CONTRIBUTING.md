# Contributing / Contribuicao

## PT-BR

### Fluxo esperado

1. Crie uma branch curta e focada.
2. Evite misturar refactor, migracao e mudanca funcional no mesmo PR.
3. Rode as validacoes locais antes de abrir o PR.
4. Explique impacto, risco e plano de teste.

### Regras do export comunitario

- Nao commite `.env`, tokens, cookies, dumps, backups, chaves, certificados ou dados reais de usuarios.
- Nao reintroduza dominios privados, IPs internos ou credenciais hardcoded.
- Prefira configuracao por `.env`, `config/*.php` e exemplos documentados.
- Se um recurso depender de infraestrutura privada removida no export de 29 de agosto de 2026, mantenha placeholder seguro ou documente o gap.

### Checklist minimo

- `composer validate`
- `composer install`
- `php artisan test` quando o ambiente local suportar
- `php -l` nos arquivos PHP alterados

## EN

### Expected flow

1. Create a short, focused branch.
2. Do not mix refactors, migrations, and behavior changes in the same PR.
3. Run local validation before opening the PR.
4. Explain impact, risk, and test plan.

### Community export rules

- Do not commit `.env`, tokens, cookies, dumps, backups, keys, certificates, or real user data.
- Do not reintroduce private domains, internal IPs, or hardcoded credentials.
- Prefer configuration through `.env`, `config/*.php`, and documented examples.
- If a feature depended on private infrastructure removed from the August 29, 2026 export, keep a safe placeholder or document the gap.

### Minimum checklist

- `composer validate`
- `composer install`
- `php artisan test` when the local environment supports it
- `php -l` on changed PHP files

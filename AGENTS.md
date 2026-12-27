## Agent skills

### Issue tracker

Issues and specifications for this repository live in GitHub Issues. Use the `gh` CLI for issue operations. See `docs/agents/issue-tracker.md`.

### Triage labels

Use the repository's five default triage labels: `needs-triage`, `needs-info`, `ready-for-agent`, `ready-for-human`, and `wontfix`. See `docs/agents/triage-labels.md`.

### Domain docs

This is a single-context repository. Use the root `GLOSSARY.md` and `docs/adr/` for domain vocabulary and architecture decisions when they exist. See `docs/agents/domain.md`.

### Mobile app and Ubuntu Server

Before planning mobile access, synchronization, Tailscale setup, or deployment to the Ubuntu Server, read `docs/mobile-app.md`. The mobile app already exists in this repository and is deployed; verify its current state before proposing a new app or data migration.

### Git workflow

Keep `main` as the latest approved version of the application. Never commit or implement code changes directly on `main`.

For every implementation, create a dedicated branch from the current `main`, using the `codex/` prefix and preferably including the issue number and a short description (for example, `codex/issue-24-invoice-due-dates`). Keep each branch scoped to one issue or one explicitly approved change.

Before merging an approved branch, preserve the exact pre-change `main` commit with an immutable annotated tag named `backup/main-before-<issue-or-change>-<date>`. After approval, merge the branch into `main` only after the relevant tests and review pass. Use the backup tag or the corresponding merge commit to restore the previous version; do not keep `main` artificially behind the approved implementation.

When a change needs to be reverted, create a new revert branch and revert the specific merge commit or restore from the identified backup tag. Do not rewrite shared history or reset `main` destructively.

## Runtime synchronization after changes

Every implementation change must end with the local application synchronized to the latest code before the work is considered ready for manual evaluation. Treat this as a required delivery step, not as an optional convenience:

1. Run the relevant database migrations when the change includes migrations or schema-dependent behavior.
2. Rebuild frontend assets with `pnpm run build` whenever PHP, React, Inertia, CSS, routes, or other browser-served runtime code changes can affect the UI.
3. Restart or relaunch the local Laravel/NativePHP application so it loads the new PHP code and generated assets.
4. Verify the running application, not only the source tree: confirm its served asset manifest/hash or runtime version corresponds to the current commit and check the changed route or screen.
5. Generate the Windows NativePHP executable with `php artisan native:build win x64 --no-interaction` for every implementation change, even when the change is frontend-only. Confirm that a new `.exe` artifact exists under `nativephp/electron/dist/` and corresponds to the current build.
6. Use `php artisan native:publish win x64 --no-interaction` only when the user explicitly requests publishing or distribution; building the executable is always mandatory, publishing is not.
7. Do not finish by saying that manual testing is ready until the application and executable are demonstrably updated. If the agent cannot restart the user-facing process or build the executable, it must state that clearly and provide the exact remaining action instead of claiming delivery is complete.

## Laravel e verificações obrigatórias

- Siga os padrões existentes e as versões de composer.lock e pnpm-lock.yaml. Consulte Laravel Boost ou a documentação oficial quando a alteração depender de APIs específicas de versão.
- Para mudanças de comportamento, crie ou atualize testes automatizados relevantes e execute-os. Cubra sucesso, validação, autorização e erros quando aplicáveis.
- Execute testes em ambiente testing com banco isolado. Confirme a configuração efetiva antes de rodar testes. Nunca execute testes destrutivos em produção.
- Ao alterar PHP, execute Pint nos arquivos PHP alterados, preservando mudanças preexistentes do usuário.
- Execute a suíte completa quando houver impacto amplo em autenticação, cálculos, dados ou componentes compartilhados.
- Para mudanças no frontend, execute os testes pertinentes. Quando a mudança afetar os assets, execute pnpm run build e verifique o fluxo afetado quando viável.
- Corrija falhas relacionadas e repita as verificações afetadas. Registre os comandos, resultados e impedimentos. Nunca declare uma verificação aprovada sem executá-la.
- Use os comandos disponíveis no projeto. Exemplos para PHP são php artisan test --compact e vendor/bin/pint com os caminhos alterados. Para frontend, use pnpm run test:frontend quando aplicável.

## Convenções de implementação

- Reutilize componentes existentes e mantenha as convenções do projeto. Use tipos explícitos em parâmetros e retornos PHP quando aplicáveis.
- Prefira testes com factories em banco isolado. Evite tinker ou scripts ad hoc quando os testes existentes cobrirem o comportamento.
- Preserve dados, segurança e alterações do usuário. Mudanças de dependências e novas pastas-base exigem aprovação.
- Crie documentação adicional quando solicitada ou necessária para cumprir uma instrução específica do projeto.

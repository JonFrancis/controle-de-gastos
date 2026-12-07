# Aplicativo móvel e servidor Ubuntu

Estado confirmado em 07/12/2026. Verifique o serviço e os caminhos antes de qualquer manutenção: este documento descreve a implantação existente, não um projeto a criar do zero.

## Onde está o app

- **Código-fonte:** neste mesmo repositório `JonFrancis/controle-de-gastos`. Não há um segundo repositório móvel. As páginas estão em `resources/js/Pages/Mobile/`, os controladores em `app/Http/Controllers/Mobile*`, as rotas em `routes/web.php` e `routes/api.php`, e a configuração em `config/mobile.php`.
- **Instalação no servidor:** `/home/jonfrancis/projects/gastos-mobile`, no SSD do Ubuntu. O serviço Docker Compose está definido em `docker-compose.mobile.yaml` e usa o contêiner `gastos-mobile`, com reinício `unless-stopped`.
- **Endereço:** `https://jonfrancisserver.tail74b2f3.ts.net:10000/mobile/login`, acessível pela rede Tailscale. O Tailscale Serve encaminha HTTPS na porta 10000 para `http://127.0.0.1:8088`; o Compose publica essa porta apenas no loopback do servidor. Não configure Tailscale Funnel para esse serviço.
- **Instalação no celular:** é um PWA, com `public/manifest.webmanifest`, `public/mobile-sw.js` e ícones em `public/icons/`. Não há APK nem publicação na Play Store. O botão **Instalar app** aparece na página de login e no app; no Android, o menu do Chrome também oferece **Instalar app** ou **Adicionar à tela inicial**.

## Dados e sincronização

O banco de produção fica no volume `gastos_mobile_data` do Ubuntu Server. O aplicativo Windows instalado abre a interface do servidor em `/desktop/login` pela rede Tailscale. O titular faz alterações financeiras nessa interface; o celular consulta o mesmo banco e continua sem permissão de escrita. O SQLite antigo em `%APPDATA%\controle-de-gastos\database\database.sqlite` foi preservado como cópia histórica e não recebe mais alterações do aplicativo instalado.

As alterações feitas no Windows ficam disponíveis no celular imediatamente após a gravação no servidor. O antigo endpoint `POST /api/mobile/snapshot` retorna HTTP 410 depois da migração, impedindo que uma versão antiga do Windows substitua o banco principal por uma cópia local.

No servidor, o SQLite ativo fica no volume `gastos_mobile_data`, montado em `/var/lib/gastos-mobile/mobile.sqlite` dentro do contêiner, no SSD. O volume `gastos_mobile_storage` guarda dados de runtime do Laravel. O contêiner cria backups SQLite consistentes diariamente em `/srv/storage/gastos/backups/`, no HDD montado em `/srv/storage`; a cópia de pré-migração também permanece no Windows. Dados importantes ainda precisam de uma segunda cópia atualizada fora do servidor. Preserve os volumes, o banco, os backups e os arquivos de ambiente durante implantações.

## Telas e contas

- **Titular:** login próprio, acesso à Visão geral completa e à aba Compras.
- **Suzy:** login `Suzy`, vinculado ao cadastro de pessoa **Irmã**. Vê apenas as compras atribuídas a ela. Na Visão geral, a parte dela na fatura usa o mês de **vencimento**, e **Falta pagar** subtrai os recebimentos aplicados àquela fatura. Um valor que o titular deve à Suzy não vira dívida negativa dela.
- **Compras:** somente a visão de faturas, agrupada pelo mês de vencimento; é possível navegar entre meses. O celular é de consulta nesta etapa.

Os logins e as senhas do app são configurados no Windows em **Configurações → Acesso pelo celular** (`/settings/mobile-access`). Não registre senhas ou tokens neste documento nem em chats. A Suzy também precisa do Tailscale conectado em seu próprio celular: o titular pode compartilhar somente a máquina `jonfrancisserver` com a conta Tailscale dela. O login Tailscale e o login `Suzy` do app são credenciais distintas.

### Primeiro acesso da Suzy no Android

1. O titular abre **Machines** no painel do Tailscale, encontra `jonfrancisserver` e usa **Share** para enviar um convite à conta Tailscale da Suzy. Compartilhar só essa máquina dá acesso ao servidor, não aos demais dispositivos da rede.
2. A Suzy aceita o convite, instala o Tailscale no Android, entra com a conta dela e ativa a conexão.
3. No Chrome do celular, abre `https://jonfrancisserver.tail74b2f3.ts.net:10000/mobile/login` e entra com `Suzy` e a senha do app comunicada pelo titular por um meio privado.
4. Toca em **Instalar app** e confirma. Se o navegador não oferecer a instalação pelo botão, usa o menu **⋮ → Instalar app** ou **Adicionar à tela inicial**. Depois abre o ícone **Controle de Gastos**. O Tailscale precisa permanecer conectado para consultar os dados.

## Acesso administrativo e implantação

O usuário SSH `jonfrancis` **já está no grupo `sudo`**. O acesso por chave SSH funciona; `sudo -n` falha porque o Ubuntu exige a senha em um terminal interativo. Isso não indica falta de privilégio administrativo e não justifica alterar `sudoers`. Nunca peça senha, chave privada ou token no chat. Descubra o endereço atual do servidor pela rede/Tailscale antes de conectar; não dependa de um IP fixo nem do alias `eduterino-server`.

Para uma alteração de código no servidor, use o fluxo SSH do projeto e a cópia de trabalho em `/home/jonfrancis/projects/gastos-mobile`. Transfira apenas os arquivos modificados; preserve `.env.mobile`, volumes e `/srv/storage/gastos/backups/`. Recrie o serviço com `sudo docker compose -f /home/jonfrancis/projects/gastos-mobile/docker-compose.mobile.yaml up -d --build`. Use um prompt seguro para o `sudo`. Antes de alterar o volume principal, crie um backup consistente com `VACUUM INTO`; `docker/mobile/deploy-primary.sh` faz esse backup antes da reconstrução. Não restaure o antigo banco do Windows sobre o banco principal do servidor.

Após implantar, confira `docker compose ps`/healthcheck, `tailscale serve status`, HTTP 200 em `/mobile/login`, os assets novos e uma tela autenticada. Em 07/12/2026, o login retornava HTTP 200, o Serve apontava `:10000` para `127.0.0.1:8088`, e as telas novas estavam publicadas. Revalide esses sinais em cada mudança; não trate esta data como prova de saúde futura.

## Arquivos sensíveis e limites

- `.env.mobile` fica somente no servidor, com permissões restritas. O token antigo de sincronização não concede mais acesso de gravação ao banco. Esses segredos não entram no Git nem em mensagens.
- O servidor exige a conta do titular para as rotas do aplicativo Windows. Contas de participantes acessam apenas as telas móveis. O Tailscale restringe a conexão à rede privada.
- A disponibilidade fora de casa depende de o Ubuntu Server estar ligado, o serviço estar saudável e o Tailscale estar conectado no celular.
- A auditoria Electron no CI tem uma exceção específica, autorizada em 07/12/2026, para `GHSA-c6wh-w8c3-cv3g` em dependências de empacotamento. `nativephp/electron/audit-allowlist.mjs` continua rejeitando outros alertas. Reavalie e remova a exceção quando houver atualização compatível do empacotador.

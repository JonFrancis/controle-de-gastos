# Aplicativo móvel e servidor Ubuntu

Estado confirmado em 07/12/2026. Este documento descreve a implantação existente; confira os serviços e os caminhos atuais antes de qualquer manutenção.

## Onde está o app

- **Código-fonte:** neste repositório. As páginas móveis ficam em `resources/js/Pages/Mobile/`, os controladores em `app/Http/Controllers/Mobile*`, as rotas em `routes/web.php` e `routes/api.php`, e a configuração em `config/mobile.php`.
- **Servidor:** o projeto está em `~/projects/gastos-mobile` no Ubuntu Server e usa `docker-compose.mobile.yaml`. Confira o Compose para identificar os nomes atuais dos serviços e volumes.
- **Acesso:** o app só deve ser acessível pela rede Tailscale. Use `https://<hostname-do-tailscale>:10000/mobile/login` no celular e `/desktop/login` para o acesso desktop. Obtenha o hostname atual na tela **Configurações → Acesso pelo celular**; não o grave em documentação pública.
- **Instalação no celular:** é um PWA, com `public/manifest.webmanifest`, `public/mobile-sw.js` e ícones em `public/icons/`. Não há APK nem publicação na Play Store. No Android, use **Instalar app** ou a opção equivalente do navegador.

## Banco e acesso

O banco SQLite ativo no Ubuntu Server é a fonte oficial. O aplicativo Windows acessa o servidor pela rede Tailscale e grava nele; o app móvel é de consulta. Não trate o banco de um checkout local como a base de produção.

No servidor, o banco fica em um volume Docker no SSD. Preserve os volumes, o arquivo de ambiente e as cópias de segurança durante implantações. Guarde arquivos de usuário e backups em `/srv/storage/<projeto>/`, conforme as instruções do repositório; mantenha uma segunda cópia importante fora do servidor.

As contas e senhas do app são configuradas no Windows em **Configurações → Acesso pelo celular**. O titular tem acesso às telas completas; contas de participantes veem somente os dados permitidos para o papel configurado. Não registre nomes de usuário, senhas ou tokens neste documento, no Git ou em chats.

### Primeiro acesso no Android

1. Conecte o celular à mesma rede Tailscale autorizada para o servidor.
2. Abra o endereço privado de `/mobile/login` mostrado nas configurações do aplicativo.
3. Entre com a conta do app recebida por um meio privado.
4. Use **Instalar app** ou a opção de instalação do navegador. O Tailscale precisa permanecer conectado para consultar os dados.

Compartilhe somente a máquina do servidor com cada pessoa que precisa acessar o app. O acesso à rede Tailscale e o login do aplicativo são credenciais distintas.

## Implantação e verificação

Antes de conectar, descubra o endereço atual do servidor pela rede/Tailscale; não dependa de um IP fixo. Use a chave SSH configurada localmente e um prompt local seguro para autenticação administrativa. Nunca peça senha, chave privada ou token no chat, e não altere `sudoers` para contornar um prompt.

Para atualizar o serviço, transfira somente os arquivos modificados e preserve `.env.mobile`, os volumes e as cópias de segurança:

```bash
cd ~/projects/gastos-mobile
sudo docker compose -f docker-compose.mobile.yaml up -d --build
```

Depois, confira `docker compose ps`, `tailscale serve status`, HTTP 200 em `/mobile/login`, o bundle de assets atual e a tela afetada. Verifique também o modo servidor e a configuração de banco antes de qualquer alteração de dados. Não migre nem substitua o banco oficial sem um plano de preservação.

## Arquivos sensíveis e limites

- `.env.mobile`, tokens e chaves permanecem fora do Git. No servidor, mantenha os arquivos de ambiente com permissões restritas.
- A pasta `outputs/` pode conter relatórios financeiros gerados localmente; ela fica fora do Git.
- O empacotamento NativePHP deve limpar valores de ambiente que não sejam necessários no aplicativo distribuído. Confirme essa configuração antes de gerar ou distribuir um executável.
- A lista de exceções de auditoria de dependências deve permanecer específica e ser reavaliada quando os pacotes relacionados forem atualizados.
- A disponibilidade fora de casa depende do servidor estar ligado, o serviço estar saudável e o Tailscale estar conectado no celular.

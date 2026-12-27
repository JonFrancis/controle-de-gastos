# Contas independentes no servidor compartilhado

## Status

Aceito

## Contexto

O servidor principal atende ao usuário e a participantes que compartilham os mesmos dados. Uma nova pessoa precisa usar o aplicativo no computador e no celular sem compartilhar compras, categorias, participantes, viagens, relatórios ou backups.

## Decisão

Manter as credenciais de autenticação no banco central e vincular cada conta independente a um Espaço de trabalho armazenado em um banco SQLite separado. Após autenticar, o servidor seleciona o banco associado à conta antes de processar as páginas privadas. O banco principal existente permanece como o Espaço de trabalho principal.

## Consequências

- Os dados operacionais ficam fisicamente separados entre os bancos SQLite.
- A mesma aplicação e os mesmos endereços de login atendem computador e celular.
- Migrações são aplicadas ao banco central e a cada banco de espaço de trabalho.
- Backups automáticos e de implantação incluem o banco principal e os bancos independentes.
- A autenticação permanece centralizada, então nomes de usuário precisam ser únicos em todo o servidor.
- A separação exige que todos os caminhos privados usem o banco selecionado pela conta autenticada.

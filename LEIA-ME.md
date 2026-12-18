# Rangô Burger’s

Adaptação do sistema PHP enviado. Inclui cardápio, carrinho, checkout para entrega, confirmação com link do WhatsApp e painel de pedidos, catálogo e relatórios digitais.

## Instalação

1. Use PHP 8.1 ou superior com `mysqli` (mysqlnd), `mbstring`, `fileinfo` e sessões habilitadas, e um banco MySQL ou MariaDB vazio em UTF-8 (`utf8mb4`).
2. Crie um banco chamado `rango_burgers` ou use o nome definido pela hospedagem. Se estiver no phpMyAdmin, selecione o banco criado e importe `sql/cardapio.sql` pela aba Importar. No terminal, use `mysql -u SEU_USUARIO -p NOME_DO_BANCO < sql/cardapio.sql`. O arquivo contém a estrutura e o catálogo inicial. Ele foi preparado para instalação nova e não migra pedidos ou usuários do Brabo Açaí.
3. Configure as variáveis `RANGO_DB_HOST`, `RANGO_DB_PORT`, `RANGO_DB_NAME`, `RANGO_DB_USER` e `RANGO_DB_PASSWORD` no PHP da hospedagem. Use `RANGO_DB_SOCKET` somente se precisar indicar o caminho do socket local. Use o mesmo ambiente para os comandos de terminal.
4. Crie o acesso administrativo. Em Bash, execute:

   ```bash
   read -rsp 'Senha do administrador: ' senha_rango
   printf '\n'
   printf '%s' "$senha_rango" | php tools/criar-admin.php admin@exemplo.com 'Administrador'
   unset senha_rango
   ```

5. Retire `sql/`, `tools/` e este guia da pasta pública após a instalação, ou bloqueie o acesso HTTP a esses caminhos na hospedagem. Abra `/admin/login.php` para administrar o catálogo e o painel.

## Cardápio e operação

- Os preços e as descrições do cardápio online tiveram prioridade. O PDF complementou o catálogo com bebidas e opções de montagem. As fotos disponíveis no site foram incluídas localmente.
- O pedido mínimo é R$ 12,00 em produtos. O checkout oferece dinheiro e cartão e soma a taxa do bairro, conforme o cardápio online.
- Os preços dos produtos e a disponibilidade são editáveis no painel. As opções de montagem e os adicionais ficam em `config/opcoes.json`, indexados pelo ID do produto. Os valores no campo `cents` estão em centavos.
- O WhatsApp abre a mensagem do pedido para envio manual. O pedido já fica registrado no painel quando o cliente confirma no checkout.
- O PDV legado e o relatório unificado com o Brabo Açaí dependem de um banco externo cuja estrutura de vendas não foi fornecida. Esta versão inclui o relatório digital e pode ser instalada de forma independente.

Fonte online [Rangô Burger’s](https://multicardapio.app.br/rangoburgers).

## Atualizar uma instalação existente

1. Faça backup do banco e dos arquivos PHP da instalação.
2. No phpMyAdmin, selecione o banco em uso e importe somente `sql/atualizar-opcoes-produto.sql` uma vez. Essa alteração acrescenta uma coluna à tabela de produtos. O catálogo, os adicionais existentes e os pedidos continuam disponíveis.
3. Envie por cima da instalação somente `admin/addproduto.php`, `admin/edit.php`, `admin/inc/editor-opcoes.php`, `admin/inc/imagem-produto.php`, `class/Admin.php`, `class/OpcoesProduto.php`, `js/editor-opcoes.js`, `index.php` e `save.php`. A pasta `images/` precisa permitir gravação pelo PHP para receber novas fotos.
4. No painel, use **Imagem do Produto** para trocar a foto ou **Opções do cardápio** para adicionar, editar ou remover grupos e preços extras.

Se um produto já estiver sem foto porque o cadastro antigo gravou `brabo_bg.png`, abra a edição e envie a foto do produto. Para deixar o logo como imagem desse produto, envie uma cópia de `images/rango-logo.jpeg`.

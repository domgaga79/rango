# Rango

[![PHP - sintaxe](https://github.com/domgaga79/rango/actions/workflows/php-lint.yml/badge.svg)](https://github.com/domgaga79/rango/actions/workflows/php-lint.yml)


Sistema web de cardápio digital e gestão de pedidos da Bacuri Digital.

**Site:** [rango.bacuridigital.com](https://rango.bacuridigital.com) · [Catálogo Bacuri Digital](https://github.com/domgaga79/bacuri-sistemas)

## Estrutura identificada

O esquema SQL selecionado contempla categorias, produtos, formas de pagamento, pedidos, status, numeração e administração.

## Tecnologias

PHP, MySQL/MariaDB, HTML, CSS e JavaScript.

## Telas do sistema

Capturas reais das interfaces executadas em homologação, com produtos de exemplo e pedidos de clientes fictícios. A galeria não comprova a implantação completa em produção.

### Cardápio digital

![Cardápio digital](docs/screenshots/cardapio.jpg)

### Personalização de produtos e adicionais

![Personalização de produtos e adicionais](docs/screenshots/personalizacao.jpg)

### Carrinho e resumo do pedido

![Carrinho e resumo do pedido](docs/screenshots/carrinho.jpg)

### Administração de produtos

![Administração de produtos](docs/screenshots/produtos.jpg)

### Pedidos em tempo real

![Pedidos em tempo real](docs/screenshots/pedidos.jpg)

## Ambiente de teste

1. Revise `database/schema.sql` e importe a estrutura em banco vazio de teste.
2. Configure localmente as variáveis de ambiente utilizadas por `config/Database.php`.
3. Valide o fluxo de autenticação, cardápio e pedidos antes de qualquer implantação.

## Escopo

Importação parcial. Credenciais reais, dados de produção, dados iniciais e recursos adicionais não estão incluídos. A instalação completa ainda não foi validada.

Veja também [MIGRACAO.md](MIGRACAO.md).

## Validação automatizada

O workflow [PHP lint](.github/workflows/php-lint.yml) verifica a sintaxe dos arquivos PHP versionados com PHP 8.4. Não executa o sistema, não acessa bancos e não faz deploy. A validação funcional e a compatibilidade com o ambiente de hospedagem são etapas separadas.


<!-- BACURI-COPYRIGHT-BEGIN -->

## Direitos autorais e licenciamento

**Copyright (c) 2026 Bacuri Digital - Iuri Abreu Garcia.**

Todos os direitos reservados sobre o codigo
proprietario de titularidade de seus autores.

O uso comercial do codigo proprietario depende
de autorizacao expressa ou licenciamento.

Consulte [Direitos autorais](COPYRIGHT.md).

Licencas de terceiros e direitos anteriormente
concedidos permanecem respeitados.

**Contratacao e demonstracoes:**
https://bacuridigital.com

<!-- BACURI-COPYRIGHT-END -->

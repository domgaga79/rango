<?php
require_once __DIR__ . '/config/Database.php';
require_once __DIR__ . '/class/OpcoesProduto.php';
require_once __DIR__ . '/config/loja.php';
require_once __DIR__ . '/inc/cart-state.php';

$db = (new Database())->getConexao();
$categories = $db->query('SELECT id, nome FROM categorias WHERE status = 1 ORDER BY FIELD(id,91,92,93,94,95,96,97,98,102,101,99,100) = 0, FIELD(id,91,92,93,94,95,96,97,98,102,101,99,100), id')->fetch_all(MYSQLI_ASSOC);
$products = $db->query('SELECT p.* FROM produtos p JOIN categorias c ON c.id = p.id_categoria WHERE p.status = 1 AND c.status = 1 ORDER BY p.id')->fetch_all(MYSQLI_ASSOC);

$_SESSION['catalog_token'] ??= bin2hex(random_bytes(32));
$notice = $_SESSION['catalog_notice'] ?? '';
unset($_SESSION['catalog_notice']);

$cart = catalogCartState($_SESSION['cart'] ?? []);
$selectedId = filter_input(INPUT_GET, 'produto', FILTER_VALIDATE_INT);
$byCategory = [];
$selectedProduct = null;
foreach ($products as &$product) {
    $photo = basename(trim((string) ($product['images'] ?? '')));
    $product['default_photo'] = $photo === '' || in_array($photo, ['rango-logo.jpeg', 'brabo_bg.png'], true)
        || !is_file(__DIR__ . '/images/' . $photo);
    $product['photo'] = $product['default_photo'] ? 'rango-logo.jpeg' : $photo;
    $byCategory[(int) $product['id_categoria']][] = $product;
    if ((int) $product['id'] === $selectedId) {
        $selectedProduct = $product;
    }
}
unset($product);
$categories = array_values(array_filter($categories, static fn (array $category): bool => isset($byCategory[(int) $category['id']])));

function escape(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function catalogRemoveForm(string $token, ?array $line = null): void
{
    ?>
    <form action="save.php" method="post" class="catalog-line-remove">
        <input type="hidden" name="type" value="8">
        <input type="hidden" name="action" value="delete">
        <input type="hidden" name="source" value="catalog">
        <input type="hidden" name="cart_key" value="<?= $line['key'] ?? '' ?>">
        <input type="hidden" name="line_signature" value="<?= $line['signature'] ?? '' ?>">
        <input type="hidden" name="token" value="<?= escape($token) ?>">
        <button type="submit" aria-label="<?= escape('Remover ' . ($line['name'] ?? 'item do carrinho')) ?>" title="Remover item">
            <svg viewBox="0 0 24 24" width="18" height="18" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true" focusable="false">
                <path d="M4 7h16M9 7V4h6v3M6 7l1 13h10l1-13M10 11v5m4-5v5"/>
            </svg>
        </button>
    </form>
    <?php
}

function reais(float $amount): string
{
    return 'R$ ' . number_format($amount, 2, ',', '.');
}

function catalogPhoto(array $product, string $class): void
{
    ?>
    <img class="<?= escape($class) ?><?= $product['default_photo'] ? ' foto-padrao' : '' ?>"
         src="images/<?= rawurlencode($product['photo']) ?>" loading="lazy" alt="">
    <?php
}

function catalogProductForm(array $product, string $token): void
{
    $groups = opcoesProduto($product);
    ?>
    <form class="catalog-product-form" method="post" action="save.php" data-price="<?= (int) round((float) $product['price'] * 100) ?>">
        <input type="hidden" name="type" value="6">
        <input type="hidden" name="item_id" value="<?= (int) $product['id'] ?>">
        <input type="hidden" name="token" value="<?= escape($token) ?>">
        <input type="hidden" name="option_revision" value="<?= hash('sha256', json_encode($groups)) ?>">
        <?php foreach ($groups as $key => $group):
            $minimum = (int) $group['min'];
            $maximum = (int) $group['max'];
            $singleRequired = $minimum === 1 && $maximum === 1;
            $hint = $minimum === 0 ? 'Opcional · até ' . $maximum : 'Obrigatório · ' . ($minimum === $maximum
                ? 'escolha ' . $minimum : 'escolha de ' . $minimum . ' a ' . $maximum);
            ?>
            <?php $included = $group['title'] === 'Adicionais incluídos' && !array_sum(array_column($group['options'], 'cents')); ?>
            <fieldset class="catalog-option-group" data-min="<?= $minimum ?>" data-max="<?= $maximum ?>">
                <legend><?= escape($group['title']) ?> <small><?= escape($hint) ?></small></legend>
                <?php if ($included): ?><p class="catalog-price-note">Esses adicionais já estão no preço.</p><?php endif; ?>
                <?php if (!$singleRequired && $maximum < count($group['options'])): ?>
                    <p class="catalog-limit" role="status" data-limit-message></p>
                <?php endif; ?>
                <div class="catalog-option-list">
                    <?php foreach ($group['options'] as $index => $option): ?>
                        <label class="catalog-option">
                            <input type="<?= $singleRequired ? 'radio' : 'checkbox' ?>" name="options[<?= (int) $key ?>][]"
                                   value="<?= (int) $index ?>" data-cents="<?= (int) $option['cents'] ?>" <?= $singleRequired ? 'required' : '' ?>>
                            <span><?= escape($option['name']) ?></span>
                            <?php if ($option['cents'] > 0): ?>
                                <span class="catalog-option-price">+<?= reais($option['cents'] / 100) ?></span>
                            <?php endif; ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </fieldset>
        <?php endforeach; ?>
        <p class="catalog-error form-error" role="alert" hidden></p>
        <div class="catalog-dialog-footer">
            <p class="catalog-price-note catalog-paid-extras" data-paid-extras role="status" hidden></p>
            <div class="catalog-quantity">
                <button type="button" data-step="-1" aria-label="Diminuir quantidade" hidden>−</button>
                <input type="number" name="quantity" aria-label="Quantidade" min="1" max="99" value="1" required>
                <button type="button" data-step="1" aria-label="Aumentar quantidade" hidden>+</button>
            </div>
            <button class="button catalog-submit" type="submit">
                <span>Adicionar ao carrinho</span>
                <output aria-live="polite"><?= reais((float) $product['price']) ?></output>
            </button>
        </div>
    </form>
    <?php
}
?>
<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Cardápio | Rangô Burger’s</title>
    <link rel="icon" href="images/rango-logo.jpeg">
    <link rel="stylesheet" href="css/rango.css?v=delivery">
    <link rel="stylesheet" href="css/catalog.css?v=cart-remove">
    <link rel="stylesheet" href="css/close-button.css?v=1">
    <script defer src="js/cardapio.js?v=cart-remove"></script>
</head>
<body class="catalog-page">
<header class="catalog-hero">
    <div class="wrap catalog-hero-inner">
        <img class="catalog-mark" src="images/rango-logo.jpeg" alt="" width="84" height="84">
        <div class="catalog-brand">
            <h1>Rangô Burger’s</h1>
            <p class="catalog-address">Av. Jequitibá, 94 · Centro · Amargosa, BA</p>
            <p class="catalog-hours">Seg–qua, 18h–22h · Qui–dom, 18h–23h</p>
        </div>
        <div class="catalog-metrics">
            <div class="catalog-metric"><span>Entrega estimada</span><strong>45 min</strong></div>
            <div class="catalog-metric"><span>Mínimo na entrega</span><strong><?= reais(LOJA_MINIMO) ?></strong></div>
        </div>
    </div>
</header>
<div class="catalog-tools">
    <div class="wrap catalog-tools-inner">
        <label class="catalog-search" for="pesquisa" hidden>
            <span>Buscar no cardápio</span>
            <input type="search" id="pesquisa" placeholder="Buscar produto ou ingrediente">
        </label>
        <nav class="catalog-nav" aria-label="Categorias do cardápio">
            <?php foreach ($categories as $index => $category): ?>
                <a href="#categoria-<?= (int) $category['id'] ?>"<?= $index === 0 ? ' aria-current="true"' : '' ?>><?= escape($category['nome']) ?></a>
            <?php endforeach; ?>
        </nav>
    </div>
</div>
<main class="wrap catalog-layout">
    <div class="catalog-main">
        <p class="notice catalog-notice" role="status" data-catalog-notice<?= $notice === '' ? ' hidden' : '' ?>><?= escape($notice) ?></p>
        <?php if ($selectedProduct): ?>
            <section class="catalog-inline" id="personalizar">
                <a href="index.php#categoria-<?= (int) $selectedProduct['id_categoria'] ?>">Voltar ao cardápio</a>
                <h2><?= escape($selectedProduct['name']) ?></h2>
                <?php catalogPhoto($selectedProduct, 'catalog-dialog-photo'); ?>
                <?php if ($selectedProduct['description'] !== ''): ?><p><?= escape($selectedProduct['description']) ?></p><?php endif; ?>
                <?php catalogProductForm($selectedProduct, $_SESSION['catalog_token']); ?>
            </section>
        <?php elseif ($selectedId): ?>
            <p class="notice" id="personalizar">Esse produto está indisponível.</p>
        <?php endif; ?>
        <p class="catalog-empty" id="sem-resultados" role="status"<?= $products ? ' hidden' : '' ?>><?= $products ? 'Nenhum produto encontrado.' : 'O cardápio está indisponível no momento.' ?></p>
        <?php foreach ($categories as $category): ?>
            <section class="categoria" id="categoria-<?= (int) $category['id'] ?>">
                <h2><?= escape($category['nome']) ?></h2>
                <div class="grade">
                    <?php foreach ($byCategory[(int) $category['id']] as $product): ?>
                        <article class="produto" data-search="<?= escape($product['name'] . ' ' . $product['description']) ?>">
                            <?php catalogPhoto($product, 'foto'); ?>
                            <div class="produto-info">
                                <h3><?= escape($product['name']) ?></h3>
                                <?php if ($product['description'] !== ''): ?>
                                    <p class="produto-descricao"><?= escape($product['description']) ?></p>
                                <?php endif; ?>
                                <div class="produto-footer">
                                    <strong class="produto-preco"><?= reais((float) $product['price']) ?></strong>
                                    <a class="button produto-escolher" href="?produto=<?= (int) $product['id'] ?>#personalizar"
                                       data-product="<?= (int) $product['id'] ?>" aria-label="Escolher <?= escape($product['name']) ?>">Escolher</a>
                                </div>
                            </div>
                        </article>
                    <?php endforeach; ?>
                </div>
            </section>
        <?php endforeach; ?>
        <?php include __DIR__ . '/inc/footer.php'; ?>
        <p class="rango-footer catalog-credits"><small><a href="creditos-imagens.html">Créditos das imagens</a></small></p>
    </div>
    <aside class="catalog-cart" id="carrinho-cardapio" aria-label="Resumo do carrinho">
        <div class="catalog-cart-head"><h2 tabindex="-1">Seu carrinho</h2><span data-cart-count><?= $cart['count'] ?></span></div>
        <p data-cart-empty<?= $cart['count'] ? ' hidden' : '' ?>>Seu carrinho está vazio.</p>
        <p class="catalog-cart-notice" data-cart-notice role="status"></p>
        <ul class="catalog-cart-lines" data-cart-lines<?= $cart['count'] ? '' : ' hidden' ?>>
            <?php foreach ($cart['lines'] as $line): ?>
                <li>
                    <span class="catalog-line-name"><?= $line['quantity'] ?> × <?= escape($line['name']) ?></span>
                    <strong class="catalog-line-price"><?= reais($line['totalCents'] / 100) ?></strong>
                    <?php catalogRemoveForm($_SESSION['catalog_token'], $line); ?>
                </li>
            <?php endforeach; ?>
        </ul>
        <p class="catalog-cart-total"><span>Subtotal</span><strong data-cart-subtotal><?= reais($cart['subtotalCents'] / 100) ?></strong></p>
        <a class="button catalog-cart-open" href="cart.php">Abrir carrinho completo</a>
        <p class="catalog-cart-note">Frete por bairro ou retirada grátis.</p>
    </aside>
</main>
<template id="catalog-remove-template"><?php catalogRemoveForm($_SESSION['catalog_token']); ?></template>
<a class="catalog-mobile-cart<?= $cart['count'] ? '' : ' catalog-cart-empty' ?>" href="cart.php"<?= $selectedProduct ? ' hidden' : '' ?>>
    <span>Ver carrinho <span data-cart-count><?= $cart['count'] ?></span></span>
    <strong data-cart-subtotal><?= reais($cart['subtotalCents'] / 100) ?></strong>
</a>
<dialog class="catalog-dialog" aria-labelledby="titulo-produto">
    <header class="catalog-dialog-header">
        <h2 id="titulo-produto"></h2>
        <button type="button" class="catalog-close rango-close" aria-label="Fechar produto"></button>
    </header>
    <div class="catalog-dialog-body"></div>
</dialog>
<?php foreach ($products as $product): ?>
    <template id="produto-form-<?= (int) $product['id'] ?>">
        <div class="catalog-dialog-intro">
            <?php catalogPhoto($product, 'catalog-dialog-photo'); ?>
            <div>
                <?php if ($product['description'] !== ''): ?><p><?= escape($product['description']) ?></p><?php endif; ?>
            </div>
        </div>
        <?php catalogProductForm($product, $_SESSION['catalog_token']); ?>
    </template>
<?php endforeach; ?>
</body>
</html>

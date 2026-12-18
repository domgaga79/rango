<?php
require_once __DIR__ . '/config/Database.php';
require_once __DIR__ . '/config/loja.php';
require_once __DIR__ . '/inc/cart-state.php';

$_SESSION['catalog_token'] ??= bin2hex(random_bytes(32));
$cart = $_SESSION['cart'] ?? [];
$summary = catalogCartState($cart);
$remaining = max(0, (int)round(LOJA_MINIMO * 100) - $summary['subtotalCents']);

function cartEscape(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function cartMoney(int $cents): string
{
    return 'R$ ' . number_format($cents / 100, 2, ',', '.');
}
?>
<!doctype html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Meu carrinho | Rangô Burger’s</title>
    <link rel="icon" type="image/jpeg" href="images/rango-logo.jpeg">
    <link rel="stylesheet" href="css/rango.css?v=<?= filemtime(__DIR__ . '/css/rango.css') ?>">
    <link rel="stylesheet" href="css/cart.css?v=<?= filemtime(__DIR__ . '/css/cart.css') ?>">
</head>
<body class="pagina-carrinho">
<header class="loja cart-header">
    <div class="wrap loja-inner">
        <a href="index.php" class="cart-brand">
            <img src="images/rango-logo.jpeg" class="marca" width="44" height="44" alt="">
            <span>Rangô Burger’s</span>
        </a>
    </div>
</header>
<main class="wrap cart-main">
    <a href="index.php" class="cart-back"><span aria-hidden="true">←</span> Voltar ao cardápio</a>
    <h1>Meu carrinho</h1>
    <?php if (!$cart): ?>
        <section class="cart-empty" aria-labelledby="cart-empty-heading">
            <h2 id="cart-empty-heading">Seu carrinho está vazio</h2>
            <p>Escolha o que você quer pedir no cardápio.</p>
            <a href="index.php" class="button">Ver cardápio</a>
        </section>
    <?php else: ?>
        <div class="cart-layout">
            <section class="cart-items" aria-label="Produtos no carrinho">
                <p class="cart-count"><?= $summary['count'] ?> <?= $summary['count'] === 1 ? 'item' : 'itens' ?></p>
                <ul class="cart-list">
                    <?php foreach ($cart as $key => $line):
                        $quantity = (int)$line['item_quantity'];
                        $price = (int)round((float)$line['item_price'] * 100);
                        $extras = (int)($line['item_addons_cents'] ?? 0);
                        $title = (string)($line['item_title'] ?? $line['item_name']);
                        $options = $line['item_options'] ?? [];
                        $image = basename((string)($line['item_image'] ?? ''));
                        $placeholder = in_array($image, ['', 'rango-logo.jpeg', 'brabo_bg.png'], true)
                            || !is_file(__DIR__ . '/images/' . $image);
                        if ($placeholder) {
                            $image = 'rango-logo.jpeg';
                        }
                    ?>
                    <li class="cart-line" id="item-carrinho-<?= (int)$key ?>">
                        <img class="cart-photo<?= $placeholder ? ' cart-photo-placeholder' : '' ?>"
                             src="images/<?= rawurlencode($image) ?>" width="72" height="72" alt="">
                        <div class="cart-line-info">
                            <h2><?= cartEscape($title) ?></h2>
                            <?php if ($options): ?><p><?= cartEscape(implode(', ', $options)) ?></p><?php endif; ?>
                            <p><?= cartMoney($price) ?> por unidade</p>
                            <?php if ($extras > 0): ?><p>Inclui <?= cartMoney($extras) ?> de adicionais por unidade</p><?php endif; ?>
                        </div>
                        <strong class="cart-line-total"><?= cartMoney(cartLineTotalCents($line)) ?></strong>
                        <form action="save.php" method="post" class="cart-line-controls">
                            <input type="hidden" name="type" value="8">
                            <input type="hidden" name="cart_key" value="<?= (int)$key ?>">
                            <input type="hidden" name="line_signature" value="<?= cartLineSignature($line) ?>">
                            <input type="hidden" name="token" value="<?= cartEscape($_SESSION['catalog_token']) ?>">
                            <div class="cart-stepper" role="group" aria-label="Quantidade de <?= cartEscape($title) ?>">
                                <button type="submit" name="action" value="decrease" aria-label="Diminuir quantidade de <?= cartEscape($title) ?>" <?= $quantity <= 1 ? 'disabled' : '' ?>>−</button>
                                <span><?= $quantity ?></span>
                                <button type="submit" name="action" value="increase" aria-label="Aumentar quantidade de <?= cartEscape($title) ?>" <?= $quantity >= 99 ? 'disabled' : '' ?>>+</button>
                            </div>
                            <button class="cart-remove" type="submit" name="action" value="delete" aria-label="Remover <?= cartEscape($title) ?>">Remover</button>
                        </form>
                    </li>
                    <?php endforeach; ?>
                </ul>
                <form action="save.php" method="post" class="cart-clear">
                    <input type="hidden" name="type" value="7">
                    <input type="hidden" name="action" value="empty">
                    <input type="hidden" name="token" value="<?= cartEscape($_SESSION['catalog_token']) ?>">
                    <button type="submit" class="cart-remove">Limpar carrinho</button>
                </form>
            </section>
            <aside class="cart-summary" aria-labelledby="cart-summary-heading">
                <h2 id="cart-summary-heading">Resumo do pedido</h2>
                <dl>
                    <div><dt>Subtotal</dt><dd><?= cartMoney($summary['subtotalCents']) ?></dd></div>
                    <div><dt>Entrega ou retirada</dt><dd>Frete por bairro · Retirada grátis</dd></div>
                </dl>
                <?php if ($remaining > 0): ?>
                    <p class="cart-minimum">Para entrega, faltam <strong><?= cartMoney($remaining) ?></strong> para atingir o mínimo. A retirada está disponível.</p>
                <?php endif; ?>
                <a href="checkout.php" class="button">Ir para finalização <span aria-hidden="true">→</span></a>
            </aside>
        </div>
    <?php endif; ?>
    <?php require __DIR__ . '/inc/footer.php'; ?>
</main>
</body>
</html>

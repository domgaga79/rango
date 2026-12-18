<?php
require_once __DIR__ . '/config/Database.php';
require_once __DIR__ . '/config/loja.php';
require_once __DIR__ . '/config/retirada.php';
require_once __DIR__ . '/inc/cart-state.php';

if (empty($_SESSION['cart'])) {
    header('Location: index.php');
    exit;
}

$cart = $_SESSION['cart'];
$subtotalCents = catalogCartState($cart)['subtotalCents'];
$belowDeliveryMinimum = $subtotalCents < (int) round(LOJA_MINIMO * 100);
$error = $_SESSION['checkout_error'] ?? '';
$fields = $_SESSION['checkout_fields'] ?? [];
unset($_SESSION['checkout_error'], $_SESSION['checkout_fields']);
$_SESSION['checkout_token'] ??= bin2hex(random_bytes(32));

function e(string $text): string
{
    return htmlspecialchars($text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function formatPrice(float $price): string
{
    return 'R$ ' . number_format($price, 2, ',', '.');
}

$neighborhood = $fields['bairro'] ?? '';
$pickup = ($fields['recebimento'] ?? '') === 'retirada';
$fee = $pickup ? 0.0 : (LOJA_ENTREGAS[$neighborhood] ?? null);
$payment = $fields['forma_pagamento'] ?? '';
$orderPageTitle = 'Finalizar pedido';
$orderCheckout = true;
require __DIR__ . '/inc/pedido-header.php';
?>
<main class="wrap order-main">
    <a href="cart.php" class="order-back">← Voltar ao carrinho</a>
    <h1>Finalizar pedido</h1>

    <?php if ($error !== ''): ?>
        <p class="order-notice order-notice-error" role="alert"><?= e($error) ?></p>
    <?php endif; ?>

    <form method="post" action="process_order.php" class="order-grid" id="checkout" data-subtotal-cents="<?= $subtotalCents ?>">
        <input type="hidden" name="token" value="<?= e($_SESSION['checkout_token']) ?>">
        <div class="order-sections">
            <section class="order-panel" aria-labelledby="seus-dados">
                <h2 id="seus-dados">Seus dados</h2>
                <div class="order-fields">
                    <label>Nome
                        <input name="nome" autocomplete="name" maxlength="200" value="<?= e($fields['nome'] ?? '') ?>" required>
                    </label>
                    <label>WhatsApp com DDD
                        <input type="tel" name="celular" autocomplete="tel" maxlength="25" value="<?= e($fields['celular'] ?? '') ?>" placeholder="(75) 99999-9999" required>
                    </label>
                </div>
            </section>

            <section class="order-panel" aria-labelledby="recebimento-titulo">
                <h2 id="recebimento-titulo">Como você quer receber?</h2>
                <div class="order-methods" role="group" aria-labelledby="recebimento-titulo">
                    <label><input type="radio" name="recebimento" value="entrega" <?= !$pickup ? 'checked' : '' ?>> Entrega</label>
                    <label><input type="radio" name="recebimento" value="retirada" <?= $pickup ? 'checked' : '' ?>> Retirada grátis</label>
                </div>
                <p id="local-retirada" class="order-pickup">Local da retirada: <?= e(LOJA_ENDERECO) ?></p>
                <noscript><p>Preencha os campos de endereço somente se escolher entrega.</p></noscript>
                <div class="order-fields" id="endereco-entrega">
                    <label class="order-field-wide">Bairro
                        <select name="bairro" id="bairro" data-delivery-required>
                            <option value="">Selecione o bairro</option>
                            <?php foreach (LOJA_ENTREGAS as $area => $areaFee): ?>
                                <option value="<?= e($area) ?>" data-fee-cents="<?= (int) round($areaFee * 100) ?>" <?= $area === $neighborhood ? 'selected' : '' ?>><?= e($area) ?> · <?= formatPrice($areaFee) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </label>
                    <label>Rua
                        <input name="rua" autocomplete="address-line1" maxlength="200" value="<?= e($fields['rua'] ?? '') ?>" data-delivery-required>
                    </label>
                    <label>Número
                        <input name="numero" maxlength="20" value="<?= e($fields['numero'] ?? '') ?>" data-delivery-required>
                    </label>
                    <label class="order-field-wide"><span>Complemento <span class="order-optional">opcional</span></span>
                        <input name="complemento" autocomplete="address-line2" maxlength="200" value="<?= e($fields['complemento'] ?? '') ?>">
                    </label>
                </div>
            </section>

            <section class="order-panel" aria-labelledby="forma-pagamento">
                <h2 id="forma-pagamento">Pagamento</h2>
                <div class="order-fields">
                    <label>Forma de pagamento
                        <select name="forma_pagamento" id="pagamento" required>
                            <option value="">Selecione a forma de pagamento</option>
                            <option value="3" <?= $payment === '3' ? 'selected' : '' ?>>Dinheiro</option>
                            <option value="2" <?= $payment === '2' ? 'selected' : '' ?>>Cartão</option>
                        </select>
                    </label>
                    <label id="campo-troco"><span>Troco para <span class="order-optional">opcional</span></span>
                        <input name="troco" id="troco" inputmode="decimal" placeholder="0,00" value="<?= e($fields['troco'] ?? '') ?>">
                    </label>
                    <label class="order-field-wide"><span>Observações <span class="order-optional">opcional</span></span>
                        <textarea name="obs" rows="2" maxlength="500"><?= e($fields['obs'] ?? '') ?></textarea>
                    </label>
                </div>
            </section>
        </div>

        <section class="order-panel order-summary" aria-labelledby="resumo">
            <h2 id="resumo">Resumo do pedido</h2>
            <ul class="order-lines">
                <?php foreach ($cart as $line): ?>
                    <?php $extras = (int)($line['item_addons_cents'] ?? 0); ?>
                    <li>
                        <span>
                            <b><?= (int) $line['item_quantity'] ?>×</b> <?= e($line['item_title'] ?? $line['item_name']) ?>
                            <?php if (!empty($line['item_options'])): ?>
                                <small class="order-line-options"><?= e(implode(', ', $line['item_options'])) ?></small>
                            <?php endif; ?>
                            <?php if ($extras > 0): ?>
                                <small class="order-line-options">Inclui <?= formatPrice($extras / 100) ?> de adicionais por unidade</small>
                            <?php endif; ?>
                        </span>
                        <strong><?= formatPrice(cartLineTotalCents($line) / 100) ?></strong>
                    </li>
                <?php endforeach; ?>
            </ul>
            <dl class="order-totals" aria-live="polite" aria-atomic="true">
                <div><dt>Subtotal</dt><dd><?= formatPrice($subtotalCents / 100) ?></dd></div>
                <div><dt id="custo-titulo"><?= $pickup ? 'Retirada' : 'Frete' ?></dt><dd id="entrega"><?= $pickup ? 'Grátis' : ($fee === null ? 'A calcular' : formatPrice($fee)) ?></dd></div>
                <div class="order-total"><dt>Total</dt><dd id="total"><?= $fee === null ? 'Selecione o bairro' : formatPrice(($subtotalCents + (int) round($fee * 100)) / 100) ?></dd></div>
            </dl>
            <noscript><p>A retirada é grátis. Para entrega, o frete consta ao lado do bairro. Confira o total na confirmação.</p></noscript>
            <?php if ($belowDeliveryMinimum): ?>
                <p class="order-notice" id="minimo-entrega" <?= $pickup ? 'hidden' : '' ?>>
                    Para entrega, o valor mínimo em produtos é <?= formatPrice(LOJA_MINIMO) ?>. Escolha retirada grátis ou <a href="index.php">adicione produtos</a>.
                </p>
            <?php endif; ?>
            <button name="enviar" class="button order-action" type="submit">Registrar pedido</button>
            <p class="order-help">Na próxima tela, você poderá enviar seu pedido pelo WhatsApp.</p>
        </section>
    </form>

    <?php require __DIR__ . '/inc/footer.php'; ?>
</main>
</body>
</html>

<?php
include_once 'config/Database.php';
include_once 'class/Pedido.php';
require_once 'config/loja.php';
require_once __DIR__ . '/config/retirada.php';
require_once __DIR__ . '/inc/cart-state.php';

if (session_status() === PHP_SESSION_NONE) {
    session_start();
}

date_default_timezone_set('America/Sao_Paulo');

// Funções auxiliares
function e($v): string {
    return htmlspecialchars((string)($v ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
function money_br($v): string {
    return number_format((float)($v ?? 0), 2, ',', '.');
}

$database = new Database();
$db = $database->getConexao();

if (!$db || $db->connect_error) {
    die("Falha na conexão: " . ($db ? $db->connect_error : 'sem conexão'));
}

$order = new Pedido($db);



/**
 * Extrai valor monetário do extra, se existir (ex: "Recheio X (R$ 6,99)")
 */
function parseExtraValue(string $extraRaw): float {
    $extraRaw = trim($extraRaw);
    if ($extraRaw === '') return 0.0;

    // procura um número com 2 casas: 6,99 ou 6.99
    if (preg_match('/(\d+[.,]\d{2})/', $extraRaw, $m)) {
        return (float)str_replace(',', '.', $m[1]);
    }
    return 0.0;
}

/**
 * Busca pedido no banco (Cabeçalho + Itens)
 * OBS: total_pedido é soma dos itens antes da taxa de entrega.
 */
function fetchOrderData(mysqli $db, string $orderId): ?array {
    $orderIdSafe = mysqli_real_escape_string($db, $orderId);

    $sqlHead = "
        SELECT 
            p.order_id,
            MAX(p.cliente_nome) AS cliente_nome,
            MAX(p.cliente_endereco) AS cliente_endereco,
            MAX(p.cliente_contato) AS cliente_contato,
            MAX(p.observacao) AS observacao,
            MIN(p.order_date) AS order_date,
            MAX(fp.opcao) AS forma_pagamento,
            SUM(p.price * p.quantity) AS total_pedido,
            MAX(p.order_extra) AS order_extra,
            MAX(p.delivery_fee) AS delivery_fee,
            COALESCE(MAX(ps.status), 0) AS status
        FROM pedidosvendas p
        LEFT JOIN forma_pgto fp ON p.cliente_opc_pgt = fp.id
        LEFT JOIN pedidos_status ps ON ps.order_id = p.order_id
        WHERE p.order_id = '{$orderIdSafe}'
        GROUP BY p.order_id
        LIMIT 1
    ";

    $resHead = mysqli_query($db, $sqlHead);
    if (!$resHead || mysqli_num_rows($resHead) === 0) return null;
    $head = mysqli_fetch_assoc($resHead);

    $sqlItens = "
        SELECT name, quantity, price, observacao
        FROM pedidosvendas
        WHERE order_id = '{$orderIdSafe}'
        ORDER BY id ASC
    ";
    $resItens = mysqli_query($db, $sqlItens);

    $items = [];
    $subtotalItens = 0.0;

    if ($resItens) {
        while ($it = mysqli_fetch_assoc($resItens)) {
            $q = (float)($it['quantity'] ?? 0);
            $p = (float)($it['price'] ?? 0);
            $sub = $q * $p;
            $subtotalItens += $sub;

            $items[] = [
                'qtd'  => $q,
                'nome' => (string)($it['name'] ?? ''),
                'unit' => $p,
                'sub'  => $sub,
                'obs'  => (string)($it['observacao'] ?? '')
            ];
        }
    }

    $extraRaw = (string)($head['order_extra'] ?? '');
    $extraValue = parseExtraValue($extraRaw);

    // subtotal final (itens + extra)
    $subtotalFinal = $subtotalItens + $extraValue;
    $deliveryFee = (float)$head['delivery_fee'];
    $totalFinal = $subtotalFinal + $deliveryFee;

    return [
        'head' => $head,
        'items' => $items,
        'subtotal_itens' => $subtotalItens,
        'extra_value' => $extraValue,
        'subtotal_final' => $subtotalFinal,
        'delivery' => $deliveryFee,
        'total_final' => $totalFinal,
    ];
}

/**
 * Monta a mensagem para o WhatsApp
 * (detalhando Subtotal + Delivery + Total)
 */
function buildWhatsNote(string $orderId, array $head, array $items, float $subtotalFinal, float $delivery, float $totalFinal): string {
    $cliente = (string)($head['cliente_nome'] ?? '');
    $endereco = (string)($head['cliente_endereco'] ?? '');
    $pickup = $endereco === LOJA_RETIRADA;
    $pagamento = (string)($head['forma_pagamento'] ?? 'Não informado');
    $obsPedido = trim((string)($head['observacao'] ?? ''));
    if ($obsPedido === '') $obsPedido = '---';

    $texto  = "*PEDIDO - RANG\u{00D4} BURGER\u{2019}S*\n";
    $texto .= "Olá! Gostaria de confirmar o meu pedido.\n\n";
    $texto .= "*Cliente:* {$cliente}\n";
    $texto .= "*Pedido:* #{$orderId}\n";
    $texto .= "----------------------------------\n";
    $texto .= $pickup ? '*Retirada:* ' . LOJA_ENDERECO . "\n" : "*Endereço:* {$endereco}\n";
    $texto .= "*Pagamento:* {$pagamento}\n";
    $texto .= "*Obs.:* {$obsPedido}\n";
    $texto .= "----------------------------------\n";
    $texto .= "*ITENS:*\n";

    foreach ($items as $it) {
        $nome = (string)$it['nome'];
        $sub = (float)$it['sub'];
        // qtd normalmente inteira; vamos imprimir sem casas se possível:
        $qtdShow = ((int)$it['qtd'] == $it['qtd']) ? (string)((int)$it['qtd']) : (string)$it['qtd'];
        $texto .= "\u{2022} {$qtdShow}x {$nome} (R$ " . money_br($sub) . ")\n";
    }

    $texto .= "----------------------------------\n";
    $texto .= "*Subtotal:* R$ " . money_br($subtotalFinal) . "\n";
    $texto .= $pickup ? "*Retirada:* grátis\n" : "*Frete:* R$ " . money_br($delivery) . "\n";
    $texto .= "*TOTAL:* R$ " . money_br($totalFinal) . "\n\n";
    if (!$pickup) $texto .= "\u{23F3} *Tempo estimado:* 45 min.\n";
    $texto .= "Aguardo a confirmação.";

    return $texto;
}

$orderId = (string)($_SESSION['confirmed_order'] ?? '');
$ok = isset($_GET['ok']) && $orderId !== '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['enviar'])) {
    if (empty($_SESSION['cart'])) {
        header('Location: ' . ($orderId ? 'process_order.php?ok=1' : 'index.php'), true, 303);
        exit;
    }
    $input = static fn (string $key): string => is_string($_POST[$key] ?? null) ? trim($_POST[$key]) : '';
    $subtotalCents = catalogCartState($_SESSION['cart'])['subtotalCents'];
    $method = array_key_exists('recebimento', $_POST) ? $input('recebimento') : 'entrega';
    $pickup = $method === 'retirada';
    $neighborhood = $input('bairro');
    $payment = (int)$input('forma_pagamento');
    $validToken = isset($_SESSION['checkout_token']) && hash_equals($_SESSION['checkout_token'], $input('token'));
    if ($validToken) {
        $limits = ['nome' => 200, 'celular' => 25, 'rua' => 200, 'numero' => 20, 'bairro' => 100,
            'complemento' => 200, 'forma_pagamento' => 1, 'troco' => 24, 'obs' => 500];
        foreach ($limits as $name => $limit) {
            $_SESSION['checkout_fields'][$name] = substr($input($name), 0, $limit);
        }
        $_SESSION['checkout_fields']['recebimento'] = $method === 'retirada' ? 'retirada' : 'entrega';
    }
    $phone = $input('celular');
    $phoneDigits = preg_replace('/\D/', '', $phone);
    $validPhone = strlen($phone) <= 25 && preg_match('/^\+?[0-9 ()-]+$/D', $phone)
        && preg_match('/^(?:[0-9]{10,11}|55[0-9]{10,11})$/D', $phoneDigits);
    $error = match (true) {
        !$validToken => 'A sessão da finalização expirou. Confira seu pedido e tente novamente.',
        $input('nome') === '' || strlen($input('nome')) > 200 => 'Informe seu nome (até 200 caracteres).',
        !$validPhone => 'Informe um WhatsApp válido com DDD, por exemplo (75) 99999-9999.',
        !$pickup && $method !== 'entrega' => 'Escolha entrega ou retirada.',
        !$pickup && $subtotalCents < (int) round(LOJA_MINIMO * 100)
            => 'Para entrega, o mínimo em produtos é R$ ' . money_br(LOJA_MINIMO) . '. Você pode escolher retirada grátis.',
        !$pickup && (!isset(LOJA_ENTREGAS[$neighborhood]) || $input('rua') === '' || $input('numero') === '')
            => 'Para entrega, informe o bairro, a rua e o número.',
        !in_array($payment, [2, 3], true) => 'Escolha a forma de pagamento.',
        default => null,
    };
    if ($error !== null) {
        $_SESSION['checkout_error'] = $error;
        header('Location: checkout.php', true, 303);
        exit;
    }
    $orderId = random_int(100000000, 999999999);
    $address = LOJA_RETIRADA;
    if (!$pickup) {
        $address = $input('rua') . ', ' . $input('numero') . ' - ' . $neighborhood;
        if ($input('complemento') !== '') $address .= ' · ' . $input('complemento');
    }
    try {
        $order->insert([
            'id' => $orderId,
            'name' => $input('nome'),
            'address' => $address,
            'phone' => $phone,
            'payment' => $payment,
            'delivery' => $pickup ? 0.0 : LOJA_ENTREGAS[$neighborhood],
            'note' => $input('obs'),
            'change' => $payment === 3 ? (float)str_replace(',', '.', $input('troco')) : 0,
        ], $_SESSION['cart']);
    } catch (Throwable $failure) {
        error_log($failure->getMessage());
        $_SESSION['checkout_error'] = 'Não foi possível salvar o pedido. Tente novamente.';
        header('Location: checkout.php', true, 303);
        exit;
    }
    $_SESSION['confirmed_order'] = $orderId;
    unset($_SESSION['cart'], $_SESSION['checkout_token'], $_SESSION['checkout_fields'], $_SESSION['checkout_error']);
    header('Location: process_order.php?ok=1', true, 303);
    exit;
}

$data = $ok ? fetchOrderData($db, $orderId) : null;
$cancelled = $data && (int) $data['head']['status'] === 2;
if ($data && !$cancelled) {
    $paymentSummary = (string) ($data['head']['forma_pagamento'] ?? 'Não informado');
    $addressSummary = (string) ($data['head']['cliente_endereco'] ?? '');
    $pickup = $addressSummary === LOJA_RETIRADA;
    $whatsMessage = buildWhatsNote($orderId, $data['head'], $data['items'], $data['subtotal_final'], $data['delivery'], $data['total_final']);
    $whatsUrl = 'https://wa.me/' . LOJA_WHATSAPP . '?text=' . rawurlencode($whatsMessage);
}
$orderPageTitle = $cancelled ? 'Pedido cancelado' : ($data ? 'Pedido registrado' : 'Seu pedido');
require __DIR__ . '/inc/pedido-header.php';
?>
<main class="wrap order-main">
    <?php if ($cancelled): ?>
        <section class="order-panel order-receipt" aria-labelledby="pedido-titulo">
            <h1 id="pedido-titulo">Pedido cancelado</h1>
            <p class="order-receipt-number">Pedido #<?= e($orderId) ?></p>
            <a class="button order-action" href="index.php">Voltar ao cardápio</a>
        </section>
    <?php elseif ($data): ?>
        <div class="order-grid">
            <section class="order-panel order-receipt" aria-labelledby="pedido-titulo">
                <span class="order-check" aria-hidden="true">✓</span>
                <h1 id="pedido-titulo">Pedido registrado</h1>
                <p class="order-receipt-number">Pedido #<?= e($orderId) ?></p>
                <p class="order-receipt-help">Abra o WhatsApp e toque em <strong>Enviar</strong> para encaminhar o pedido à loja.</p>
                <div class="order-receipt-actions">
                    <a href="<?= e($whatsUrl) ?>" target="_blank" rel="noopener noreferrer" class="button order-action">Enviar pedido pelo WhatsApp</a>
                    <a href="index.php" class="order-back">Voltar ao cardápio</a>
                </div>
                <dl class="order-delivery">
                    <div><dt><?= $pickup ? 'Retirada no balcão' : 'Entrega' ?></dt><dd><?= e($pickup ? LOJA_ENDERECO : $addressSummary) ?></dd></div>
                    <div><dt>Pagamento</dt><dd><?= e($paymentSummary) ?></dd></div>
                </dl>
            </section>

            <section class="order-panel order-summary" aria-labelledby="resumo">
                <h2 id="resumo">Resumo do pedido</h2>
                <ul class="order-lines">
                    <?php foreach ($data['items'] as $line): ?>
                        <li><span><b><?= e($line['qtd']) ?>×</b> <?= e($line['nome']) ?></span><strong>R$ <?= money_br($line['sub']) ?></strong></li>
                    <?php endforeach; ?>
                </ul>
                <dl class="order-totals">
                    <div><dt>Subtotal</dt><dd>R$ <?= money_br($data['subtotal_itens']) ?></dd></div>
                    <?php if ($data['extra_value'] > 0): ?>
                        <div><dt>Extra</dt><dd>R$ <?= money_br($data['extra_value']) ?></dd></div>
                    <?php endif; ?>
                    <div><dt><?= $pickup ? 'Retirada' : 'Frete' ?></dt><dd><?= $pickup ? 'Grátis' : 'R$ ' . money_br($data['delivery']) ?></dd></div>
                    <div class="order-total"><dt>Total</dt><dd>R$ <?= money_br($data['total_final']) ?></dd></div>
                </dl>
            </section>
        </div>
    <?php else: ?>
        <section class="order-panel order-receipt" aria-labelledby="pedido-titulo">
            <h1 id="pedido-titulo"><?= $ok ? 'Pedido indisponível' : 'Nenhum pedido nesta sessão' ?></h1>
            <a class="button order-action" href="index.php">Voltar ao cardápio</a>
        </section>
    <?php endif; ?>
    <?php require __DIR__ . '/inc/footer.php'; ?>
</main>
</body>
</html>

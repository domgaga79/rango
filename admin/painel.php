<?php
require_once __DIR__ . '/inc/session.php';
include_once '../config/Database.php';
include_once '../class/Admin.php';
require_once __DIR__ . '/../config/retirada.php';

date_default_timezone_set('America/Sao_Paulo');

// Conexão
$database = new Database();
$db = $database->getConexao();

// Segurança
$admin = new Admin($db);
if (!$admin->loggedIn()) {
    header("Location: login.php");
    exit;
}
$_SESSION['kitchen_token'] ??= bin2hex(random_bytes(32));


// ---------------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------------
function e($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function money_br($v): string {
    return number_format((float)$v, 2, ',', '.');
}

// Busca pedido (head + itens) para imprimir/whats
function fetchOrderData(mysqli $db, int $orderId): ?array {
    $sqlHead = "
        SELECT 
            p.order_id,
            MAX(p.cliente_nome) AS cliente_nome,
            MAX(p.cliente_endereco) AS cliente_endereco,
            MAX(p.cliente_contato) AS cliente_contato,
            MAX(p.observacao) AS observacao,
            MIN(p.order_date) AS order_date,
            MAX(fp.opcao) AS forma_pagamento,
            SUM(p.price * p.quantity) + MAX(p.delivery_fee) AS total_pedido,
            MAX(p.order_extra) AS order_extra,
            COALESCE(MAX(ps.status), 0) AS status
        FROM pedidosvendas p
        LEFT JOIN forma_pgto fp ON p.cliente_opc_pgt = fp.id
        LEFT JOIN pedidos_status ps ON ps.order_id = p.order_id
        WHERE p.order_id = ?
        GROUP BY p.order_id
        LIMIT 1
    ";
    $stmt = $db->prepare($sqlHead);
    if (!$stmt) {
        return null;
    }

    $stmt->bind_param("i", $orderId);
    $stmt->execute();
    $res = $stmt->get_result();

    if (!$res || $res->num_rows === 0) {
        $stmt->close();
        return null;
    }

    $head = $res->fetch_assoc();
    $head['retirada'] = $head['cliente_endereco'] === LOJA_RETIRADA;
    $stmt->close();

    $sqlItens = "
        SELECT name, quantity, price, observacao
        FROM pedidosvendas
        WHERE order_id = ?
        ORDER BY id ASC
    ";
    $stmt2 = $db->prepare($sqlItens);

    $items = [];
    $subtotal = 0.0;

    if ($stmt2) {
        $stmt2->bind_param("i", $orderId);
        $stmt2->execute();
        $res2 = $stmt2->get_result();

        while ($it = $res2->fetch_assoc()) {
            $q = (float)($it['quantity'] ?? 0);
            $p = (float)($it['price'] ?? 0);
            $sub = $q * $p;
            $subtotal += $sub;

            $items[] = [
                'qtd'  => $q,
                'nome' => (string)($it['name'] ?? ''),
                'unit' => $p,
                'sub'  => $sub,
                'obs'  => (string)($it['observacao'] ?? '')
            ];
        }

        $stmt2->close();
    }

    return [
        'head' => $head,
        'items' => $items,
        'subtotal_calc' => $subtotal
    ];
}

// ---------------------------------------------------------------------------------
// AJAX endpoints
// ---------------------------------------------------------------------------------
if (isset($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');

    $action = (string)$_POST['action'];

    if ($action === 'check_orders') {
        $filter = $_POST['filter'] ?? 'pendentes';
        $filterStatus = match ($filter) {
            'pendentes' => 0,
            'finalizados' => 1,
            'cancelados' => 2,
            default => null,
        };
        $dayCondition = 'p.order_date >= CURDATE() AND p.order_date < CURDATE() + INTERVAL 1 DAY';
        $visibleDates = $filter === 'cancelados' ? "({$dayCondition}) OR ps.status = 2" : $dayCondition;

        $sql = "
            SELECT 
                p.order_id,
                MAX(p.cliente_nome) AS cliente_nome,
                MAX(p.cliente_endereco) AS cliente_endereco,
                MAX(p.cliente_contato) AS cliente_contato,
                MAX(p.observacao) AS observacao,
                MIN(p.order_date) AS order_date,
                MAX({$dayCondition}) AS is_today,
                MAX(fp.opcao) AS forma_pagamento,
                SUM(p.price * p.quantity) + MAX(p.delivery_fee) AS total_pedido,
                COALESCE(MAX(ps.status), 0) AS status
            FROM pedidosvendas p
            LEFT JOIN forma_pgto fp ON p.cliente_opc_pgt = fp.id
            LEFT JOIN pedidos_status ps ON ps.order_id = p.order_id
            WHERE {$visibleDates}
            GROUP BY p.order_id
            ORDER BY MAX(p.id) DESC
        ";

        $result = $db->query($sql);

        $idsAtuaisTodos = [];
        $itemsCache = [];
        $hasVisibleOrders = false;

        ob_start();

        if ($result && $result->num_rows > 0) {
            echo '<table class="table table-hover text-center align-middle mb-0 table-admin">';
            echo '<thead><tr>
                    <th style="width:74px">ID</th>
                    <th>Cliente</th>
                    <th>Entrega / retirada</th>
                    <th style="width:150px">Pagamento</th>
                    <th style="width:120px">Total</th>
                    <th style="width:210px">Ações</th>
                  </tr></thead><tbody>';

            while ($row = $result->fetch_assoc()) {
                $orderId = (int)($row['order_id'] ?? 0);
                if ($orderId <= 0) {
                    continue;
                }

                $status = (int)($row['status'] ?? 0);
                if ($status !== 2 && (int) $row['is_today'] === 1) {
                    $idsAtuaisTodos[] = $orderId;
                }
                if ($filterStatus !== null && $status !== $filterStatus) {
                    continue;
                }
                $hasVisibleOrders = true;

                $totalPedido = (float)($row['total_pedido'] ?? 0);
                $dateFormat = $status === 2 ? 'd/m/Y H:i' : 'H:i';
                $hora = $row['order_date'] ? date($dateFormat, strtotime($row['order_date'])) : '';

                $badge = match ($status) {
                    2 => "<span class='badge text-bg-danger'>Cancelado</span>",
                    1 => "<span class='badge text-bg-success'>Finalizado</span>",
                    default => "<span class='badge text-bg-warning badge-pendente'>Pendente</span>",
                };

                echo "<tr class='pedido-row'>
                        <td>#{$orderId}<br><small class='hora'>{$hora}</small></td>
                        <td>
                            " . e($row['cliente_nome']) . "
                            <br><small>" . e($row['cliente_contato']) . "</small>
                            <div class='pedido-mini'>Pedido #{$orderId}</div>
                            <div class='mt-1'>{$badge}</div>
                        </td>
                        <td>" . e($row['cliente_endereco']) . "</td>
                        <td>" . e($row['forma_pagamento']) . "</td>
                        <td style='white-space:nowrap;'>R$ " . money_br($totalPedido) . "</td>
                        <td>";
                if ($status !== 2) {
                    echo "<div class='kitchen-actions'>
                            <button class='btn btn-sm btn-outline-primary js-print' data-order-id='{$orderId}' title='Imprimir'>
                                <i class='bi bi-printer'></i>
                            </button>
                            <button class='btn btn-sm btn-success js-whats' data-order-id='{$orderId}' title='WhatsApp'>
                                <i class='bi bi-whatsapp'></i>
                            </button>
                            <button class='btn btn-sm " . ($status === 1 ? 'btn-secondary' : 'btn-warning') . " js-toggle'
                                    data-order-id='{$orderId}' data-next='" . ($status === 1 ? 0 : 1) . "' title='Alternar status'>
                                " . ($status === 1 ? 'Reabrir' : 'Finalizar') . "
                            </button>
                            <button type='button' class='btn btn-sm btn-outline-danger js-cancel-order'
                                    data-order-id='{$orderId}' aria-label='Cancelar pedido #{$orderId}'>Cancelar</button>
                        </div>";
                } else {
                    echo '—';
                }
                echo '</td></tr>';

                if (!isset($itemsCache[$orderId])) {
                    $itemsCache[$orderId] = [];

                    $stmtIt = $db->prepare("
                        SELECT name, quantity, price, observacao
                        FROM pedidosvendas
                        WHERE order_id = ?
                        ORDER BY id ASC
                    ");

                    if ($stmtIt) {
                        $stmtIt->bind_param("i", $orderId);
                        $stmtIt->execute();
                        $resIt = $stmtIt->get_result();

                        while ($it = $resIt->fetch_assoc()) {
                            $itemsCache[$orderId][] = $it;
                        }

                        $stmtIt->close();
                    }
                }

                foreach ($itemsCache[$orderId] as $it) {
                    $q = (float)($it['quantity'] ?? 0);
                    $p = (float)($it['price'] ?? 0);
                    $sub = $q * $p;

                    $obsItem = trim((string)($it['observacao'] ?? ''));
                    $obsHtml = $obsItem !== ''
                        ? "<br><small class='obs-item'>Obs: " . e($obsItem) . "</small>"
                        : "";

                    echo "<tr class='item-row'>
                            <td class='item-time'>item</td>
                            <td class='item-desc text-start' colspan='3'>
                                " . e($q) . "x <strong>" . e($it['name'] ?? '') . "</strong>
                                {$obsHtml}
                            </td>
                            <td class='item-sub' style='white-space:nowrap;'>R$ " . money_br($sub) . "</td>
                            <td class='item-empty'></td>
                          </tr>";
                }
            }

            echo '</tbody></table>';
        }

        $htmlTabela = ob_get_clean();
        if (!$hasVisibleOrders) {
            $htmlTabela = '<div class="p-5 text-center text-muted"><h5 class="m-0">'
                . ($filter === 'cancelados' ? 'Nenhum pedido cancelado.' : 'Nenhum pedido neste filtro hoje.')
                . '</h5></div>';
        }

        echo json_encode([
            'html' => $htmlTabela,
            'ids_atuais' => implode(',', $idsAtuaisTodos)
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'get_order') {
        $orderId = (int)($_POST['order_id'] ?? 0);

        if ($orderId <= 0) {
            echo json_encode(['ok' => false, 'error' => 'order_id inválido']);
            exit;
        }

        $data = fetchOrderData($db, $orderId);
        if (!$data) {
            echo json_encode(['ok' => false, 'error' => 'Pedido não encontrado']);
            exit;
        }
        if ((int) $data['head']['status'] === 2) {
            echo json_encode(['ok' => false, 'error' => 'Este pedido já foi cancelado.']);
            exit;
        }

        echo json_encode([
            'ok' => true,
            'head' => $data['head'],
            'items' => $data['items']
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'set_status' || $action === 'cancel_order') {
        $token = $_POST['token'] ?? null;
        if (!is_string($token) || !hash_equals($_SESSION['kitchen_token'], $token)) {
            http_response_code(403);
            echo json_encode(['ok' => false, 'error' => 'Recarregue o painel e tente novamente.']);
            exit;
        }

        $orderId = filter_input(INPUT_POST, 'order_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $status = filter_input(INPUT_POST, 'status', FILTER_VALIDATE_INT);
        $cancel = $action === 'cancel_order';
        if (!$orderId || (!$cancel && !in_array($status, [0, 1], true))) {
            http_response_code(400);
            echo json_encode(['ok' => false, 'error' => 'Parâmetros inválidos.']);
            exit;
        }

        $db->begin_transaction();
        try {
            $lock = $db->prepare('SELECT id FROM pedidosvendas WHERE order_id = ? ORDER BY id LIMIT 1 FOR UPDATE');
            $lock->bind_param('i', $orderId);
            $lock->execute();
            $exists = (bool) $lock->get_result()->fetch_assoc();
            $lock->close();
            if (!$exists) {
                $db->rollback();
                http_response_code(404);
                echo json_encode(['ok' => false, 'error' => 'Pedido não encontrado.']);
                exit;
            }

            if (!$cancel) {
                $current = $db->prepare('SELECT status FROM pedidos_status WHERE order_id = ? FOR UPDATE');
                $current->bind_param('i', $orderId);
                $current->execute();
                $cancelled = (int) ($current->get_result()->fetch_assoc()['status'] ?? 0) === 2;
                $current->close();
                if ($cancelled) {
                    $db->rollback();
                    http_response_code(409);
                    echo json_encode(['ok' => false, 'error' => 'Este pedido já foi cancelado.']);
                    exit;
                }
            }
            $status = $cancel ? 2 : $status;
            $change = $db->prepare('INSERT INTO pedidos_status (order_id, status) VALUES (?, ?)
                ON DUPLICATE KEY UPDATE status = VALUES(status)');
            $change->bind_param('ii', $orderId, $status);
            $change->execute();
            $change->close();
            $db->commit();
            echo json_encode(['ok' => true]);
        } catch (Throwable $failure) {
            $db->rollback();
            error_log($failure->getMessage());
            http_response_code(500);
            echo json_encode(['ok' => false, 'error' => 'Não foi possível atualizar o pedido.']);
        }
        exit;
    }

    echo json_encode(['ok' => false, 'error' => 'Ação inválida']);
    exit;
}

// ---------------------------------------------------------------------------------
// PAGE (admin UI)
// ---------------------------------------------------------------------------------
$adminTitle = 'Pedidos em tempo real';
require __DIR__ . '/_header.php';
include('./inc/nav-rango.php');
?>
<style>

    .kitchen-wrap{
        width: min(1200px, 100% - 2rem);
        margin: 20px auto;
        background: var(--admin-surface);
        border: 1px solid var(--admin-border);
        border-radius: var(--admin-radius);
        box-shadow: var(--admin-shadow);
        padding: clamp(.75rem, 3vw, 1.4rem);
        min-height: 75vh;
    }
    .kitchen-head{
        display:flex;
        justify-content:space-between;
        align-items:center;
        gap:12px;
        flex-wrap:wrap;
        margin-bottom: 10px;
    }
    .kitchen-title{
        display:flex;
        align-items:center;
        gap:10px;
        margin: 0;
        color:var(--admin-ink);
        font-weight:800;
        letter-spacing: .3px;
    }
    #status-conexao{
        text-align:center;
        font-size:0.85rem;
        color:#777;
        margin: 6px 0 12px;
    }

    .kitchen-actions { display: flex; flex-wrap: wrap; justify-content: center; gap: .3rem; }
    #kitchen-action-feedback { text-align: center; font-weight: 650; color: #255d3a; }
    #kitchen-action-feedback:empty { margin: 0; }

    .table-admin { background:#fff; color:#333; }
    .table-admin thead th{
        background:var(--admin-dark) !important;
        color:#fff !important;
        border-color: rgba(255,255,255,.15) !important;
        font-size:.82rem;
    }
    .table-admin tbody td{
        background:#fff !important;
        color:#333 !important;
        border-color:#ddd !important;
        font-size:.92rem;
        word-wrap: break-word;
    }
    .table-admin tbody tr.pedido-row td{
        background: #fae7d9 !important;
        color:#000 !important;
        font-weight:700 !important;
    }
    .table-admin td, .table-admin th { border: 1px solid #ddd; }

    .hora { font-weight:600; color:#333; }

    .pedido-mini{
        font-size:.80rem;
        font-weight:800;
        color:#111;
        margin-top:2px;
    }

    .badge-pendente{ color:#111 !important; }

    .table-admin tbody tr.item-row td{
        background:#fff !important;
        color:#333 !important;
        font-weight:400 !important;
        font-size:.88rem;
    }
    .item-time{
        font-size:.78rem !important;
        color:#666 !important;
        font-weight:700 !important;
        text-transform: uppercase;
    }
    .item-desc{ padding-left:16px !important; }
    .obs-item{ color:#b00020; font-weight:700; font-size:.78rem; }

    .filters{
        display:flex;
        gap:8px;
        align-items:center;
        flex-wrap:wrap;
    }
    .filters .btn{ font-weight:700; }

    .sound-toggle{
        display:flex;
        align-items:center;
        gap:8px;
        background:#f6f6f6;
        border:1px solid #ddd;
        border-radius:10px;
        padding:8px 10px;
    }
    .sound-toggle small{ color:#666; }

    #cupom-termico { display:none; }

    @media print {
        @page { margin: 0; size: auto; }
        body * { visibility: hidden; height: 0; overflow: hidden; background: transparent; }
        #cupom-termico, #cupom-termico * { visibility: visible; height: auto; display: block; }
        #cupom-termico {
            position: absolute;
            left: 0;
            top: 0;
            width: 100%;
            max-width: 80mm;
            padding: 5px 0;
            font-family: 'Courier New', Courier, monospace;
            font-size: 12px;
            line-height: 1.2;
            color: #000;
        }
        .termica-header {
            text-align: center;
            border-bottom: 1px dashed #000;
            padding-bottom: 5px;
            margin-bottom: 5px;
        }
        .termica-header h2 {
            font-size: 16px;
            margin: 0;
        }
        .termica-dados {
            font-size: 12px;
            margin-bottom: 10px;
            border-bottom: 1px dashed #000;
            padding-bottom: 5px;
        }
        .termica-item { display: flex; margin-bottom: 5px; }
        .termica-qtd { width: 12%; font-weight: bold; }
        .termica-nome { width: 88%; }
        .termica-obs { font-size: 10px; margin-left: 12%; font-weight: bold; }
        .termica-total {
            text-align: right;
            font-size: 16px;
            font-weight: bold;
            border-top: 1px dashed #000;
            margin-top: 10px;
            padding-top: 5px;
        }
    }
</style>

<main class="kitchen-wrap">
    <div class="kitchen-head">
        <h1 class="kitchen-title">Pedidos em tempo real</h1>

        <div class="filters">
            <div class="admin-order-filter" role="group" aria-label="Filtrar pedidos">
                <button type="button" class="btn btn-outline-dark js-filter active" data-filter="pendentes" aria-pressed="true">Pendentes</button>
                <button type="button" class="btn btn-outline-dark js-filter" data-filter="finalizados" aria-pressed="false">Finalizados</button>
                <button type="button" class="btn btn-outline-dark js-filter" data-filter="cancelados" aria-pressed="false">Cancelados</button>
                <button type="button" class="btn btn-outline-dark js-filter" data-filter="todos" aria-pressed="false">Todos</button>
            </div>

            <div class="sound-toggle">
                <button type="button" class="btn btn-sm btn-dark" id="btn-sound" aria-describedby="sound-status">Ativar som</button>
                <small id="sound-status" role="status">Aguardando ativação</small>
            </div>
        </div>
    </div>

    <div id="status-conexao">Aguardando atualização...</div>
    <p id="kitchen-action-feedback" role="status"></p>

    <div id="tabela-conteudo" class="admin-order-table rounded" role="region" aria-label="Lista de pedidos" tabindex="0">
        <p class="p-4 text-center text-muted">Carregando pedidos…</p>
    </div>
</main>

<div id="cupom-termico">
    <div class="termica-header">
        <h2>RANGÔ BURGER’S</h2>
        <p>PEDIDO: #<span id="print-id">000</span></p>
        <p id="print-data">00/00/0000 00:00</p>
    </div>

    <div class="termica-dados">
        CLIENTE: <span id="print-cliente">---</span><br>
        <span id="print-recebimento">END:</span> <span id="print-endereco">---</span><br>
        OBS PEDIDO: <span id="print-obs-geral">---</span>
    </div>

    <div style="font-weight:bold; margin-bottom:5px;">ITENS:</div>
    <div id="print-itens-lista"></div>

    <div class="termica-total">
        TOTAL: R$ <span id="print-total">0,00</span>
    </div>
    <br>.
</div>

<script src="https://code.jquery.com/jquery-3.7.1.js"></script>

<script>
    const kitchenToken = <?= json_encode($_SESSION['kitchen_token']) ?>;
    let known_ids = "";
    let currentFilter = "pendentes";
    let soundEnabled = true;
    let __knownInit = false;
    let ordersRequest = 0;
    let latestOrdersResponse = 0;

    const SOUND_KEY = "brabo_admin_sound";

    try {
        const sv = localStorage.getItem(SOUND_KEY);
        if (sv !== null) soundEnabled = (sv === "1");
    } catch(e) {}

    // -----------------------------
    // Auto print (Chrome kiosk)
    // -----------------------------
    const AUTO_PRINT_KEY = "brabo_admin_autoprint";
    const PRINTED_KEY = "brabo_admin_printed_ids";
    let autoPrintEnabled = true;
    let printedIds = new Set();

    try {
        const ap = localStorage.getItem(AUTO_PRINT_KEY);
        if (ap === "0") autoPrintEnabled = false;

        const raw = localStorage.getItem(PRINTED_KEY) || "";
        raw.split(",").map(s => s.trim()).filter(Boolean).forEach(id => printedIds.add(String(id)));
    } catch(e) {}

    function rememberPrinted(orderId) {
        if (!orderId) return;
        const id = String(orderId);
        if (printedIds.has(id)) return;

        printedIds.add(id);

        try {
            localStorage.setItem(PRINTED_KEY, Array.from(printedIds).slice(-200).join(","));
        } catch(e) {}
    }

    function alreadyPrinted(orderId) {
        if (!orderId) return false;
        return printedIds.has(String(orderId));
    }

    function autoPrintOrder(orderId) {
        if (!autoPrintEnabled || !orderId) return;

        const id = String(orderId);
        if (alreadyPrinted(id)) return;
        if (printQueue.includes(id)) return;

        printQueue.push(id);
        processPrintQueue();
    }

    let printQueue = [];
    let __printingNow = false;
    let __afterPrintHooked = false;

    function hookAfterPrintOnce() {
        if (__afterPrintHooked) return;
        __afterPrintHooked = true;

        window.addEventListener('afterprint', () => {
            __printingNow = false;
            processPrintQueue();
        });
    }

    function processPrintQueue() {
        hookAfterPrintOnce();

        if (__printingNow || !printQueue.length) return;

        const nextId = printQueue.shift();
        if (!nextId) return;

        if (alreadyPrinted(nextId)) {
            processPrintQueue();
            return;
        }

        __printingNow = true;

        fetchOrder(parseInt(nextId, 10), function(err, resp) {
            if (err) {
                __printingNow = false;
                processPrintQueue();
                return;
            }

            prepararImpressaoFromResponse(resp);
            rememberPrinted(nextId);

            setTimeout(() => {
                try { window.print(); } catch(e) {}

                setTimeout(() => {
                    if (__printingNow) {
                        __printingNow = false;
                        processPrintQueue();
                    }
                }, 2500);
            }, 250);
        });
    }

    const AlertAudioContext = window.AudioContext || window.webkitAudioContext;
    const soundButton = document.getElementById("btn-sound");
    const soundStatus = document.getElementById("sound-status");
    let alertAudio = null;
    let soundError = false;
    let pendingSound = false;
    let alertTitleTimer = null;
    const kitchenTitle = document.title;

    function updateSoundControl() {
        const ready = soundEnabled && alertAudio?.state === "running";
        soundButton.disabled = !AlertAudioContext;
        soundButton.textContent = ready ? "Desativar som" : "Ativar som";
        soundButton.classList.toggle("btn-success", ready);
        soundButton.classList.toggle("btn-dark", !ready);

        if (!AlertAudioContext) {
            soundStatus.textContent = "Som indisponível neste navegador";
        } else if (ready) {
            soundStatus.textContent = "Som ligado";
        } else if (soundError) {
            soundStatus.textContent = "Não foi possível ativar. Tente de novo.";
        } else if (soundEnabled && pendingSound) {
            soundStatus.textContent = "Pedido novo. Ative o som para ouvir.";
        } else {
            soundStatus.textContent = soundEnabled ? "Aguardando ativação" : "Som desligado";
        }
    }

    function playOrderSound() {
        if (!soundEnabled || alertAudio?.state !== "running") return;

        const start = alertAudio.currentTime + 0.025;
        for (const [frequency, delay] of [[660, 0], [880, 0.24], [1100, 0.48]]) {
            const at = start + delay;
            const oscillator = alertAudio.createOscillator();
            const gain = alertAudio.createGain();
            oscillator.frequency.value = frequency;
            gain.gain.setValueAtTime(0.001, at);
            gain.gain.linearRampToValueAtTime(0.32, at + 0.025);
            gain.gain.exponentialRampToValueAtTime(0.001, at + 0.23);
            oscillator.connect(gain);
            gain.connect(alertAudio.destination);
            oscillator.onended = () => {
                oscillator.disconnect();
                gain.disconnect();
            };
            oscillator.start(at);
            oscillator.stop(at + 0.24);
        }
        pendingSound = false;
    }

    function tocarAlerta() {
        document.title = "🔔 NOVO PEDIDO! - RANGÔ BURGER’S";
        clearTimeout(alertTitleTimer);
        alertTitleTimer = setTimeout(() => {
            document.title = kitchenTitle;
        }, 5000);

        if (soundEnabled) {
            pendingSound = true;
            playOrderSound();
            updateSoundControl();
        }
    }

    soundButton.addEventListener("click", async () => {
        if (soundEnabled && alertAudio?.state === "running") {
            soundEnabled = false;
            pendingSound = false;
        } else {
            soundEnabled = true;
        }
        soundError = false;
        try {
            localStorage.setItem(SOUND_KEY, soundEnabled ? "1" : "0");
        } catch (error) {}
        updateSoundControl();
        if (!soundEnabled) return;

        try {
            if (!alertAudio || alertAudio.state === "closed") {
                alertAudio = new AlertAudioContext();
                alertAudio.addEventListener("statechange", updateSoundControl);
            }
            // A chamada precisa começar no clique para respeitar a política do navegador.
            await alertAudio.resume();
            if (alertAudio.state !== "running") throw new Error("Áudio suspenso");
            playOrderSound();
        } catch (error) {
            soundError = true;
        }
        updateSoundControl();
    });

    updateSoundControl();

    function prepararImpressaoFromResponse(resp) {
        const head = resp.head || {};
        const items = resp.items || [];

        $("#print-id").text(head.order_id || '');
        $("#print-cliente").text(head.cliente_nome || '');
        $("#print-recebimento").text(head.retirada ? 'RETIRADA:' : 'END:');
        $("#print-endereco").text(head.retirada ? 'No balcão' : (head.cliente_endereco || ''));
        $("#print-obs-geral").text(head.observacao || '---');
        $("#print-data").text(head.order_date || '');

        const total = parseFloat(head.total_pedido || 0);
        $("#print-total").text(total.toFixed(2).replace('.', ','));

        const list = $("#print-itens-lista").empty();
        items.forEach(function(item) {
            const row = $("<div>").addClass("termica-item");
            $("<div>").addClass("termica-qtd").text((item.qtd || "") + "x").appendTo(row);
            const name = $("<div>").addClass("termica-nome").text(item.nome || "").appendTo(row);
            if (item.obs) $("<div>").addClass("termica-obs").text("(" + item.obs + ")").appendTo(name);
            list.append(row);
        });
    }

    function fetchOrder(orderId, cb) {
        $.ajax({
            url: 'painel.php',
            type: 'POST',
            dataType: 'json',
            data: { action: 'get_order', order_id: orderId },
            success: function(resp) {
                if (resp && resp.ok) cb(null, resp);
                else cb(resp?.error || "Erro ao buscar pedido");
            },
            error: function() {
                cb("Erro de conexão");
            }
        });
    }

    function atualizarPedidos() {
        const requestNumber = ++ordersRequest;
        $.ajax({
            url: 'painel.php',
            type: 'POST',
            dataType: 'json',
            data: { action: 'check_orders', filter: currentFilter },
            success: function(response) {
                if (requestNumber < latestOrdersResponse) return;
                latestOrdersResponse = requestNumber;
                const d = new Date();
                $("#status-conexao").text("Última verificação: " + d.toLocaleTimeString());
                $("#tabela-conteudo").html(response.html || '');

                const prevKnown = String(known_ids || "");
                const prevSet = new Set(prevKnown.split(",").map(s => s.trim()).filter(Boolean));

                const idsNowStr = (response.ids_atuais !== undefined)
                    ? String(response.ids_atuais || "")
                    : prevKnown;

                const nowSet = new Set(idsNowStr.split(",").map(s => s.trim()).filter(Boolean));

                if (!__knownInit) {
                    __knownInit = true;
                    known_ids = idsNowStr;
                    return;
                }

                known_ids = idsNowStr;

                const novos = [];
                nowSet.forEach(id => {
                    if (!prevSet.has(id)) novos.push(id);
                });

                if (novos.length) {
                    novos.sort((a, b) => parseInt(a, 10) - parseInt(b, 10));

                    tocarAlerta();

                    for (const id of novos) {
                        autoPrintOrder(parseInt(id, 10));
                    }
                }
            },
            error: function() {
                if (requestNumber >= latestOrdersResponse) {
                    $("#status-conexao").text("Erro de conexão. Tentando novamente...");
                }
            }
        });
    }

    $(document).on("click", ".js-filter", function() {
        $(".js-filter").removeClass("active").attr("aria-pressed", "false");
        $(this).addClass("active").attr("aria-pressed", "true");
        currentFilter = $(this).data("filter") || "pendentes";
        atualizarPedidos();
    });

    $(document).on("click", ".js-print", function() {
        const orderId = parseInt($(this).data("order-id"), 10) || 0;
        if (!orderId) return;

        fetchOrder(orderId, function(err, resp) {
            if (err) return alert(err);
            prepararImpressaoFromResponse(resp);
            window.print();
        });
    });

    $(document).on("click", ".js-whats", function() {
        const orderId = parseInt($(this).data("order-id"), 10) || 0;
        if (!orderId) return;

        fetchOrder(orderId, function(err, resp) {
            if (err) return alert(err);

            const head = resp.head || {};
            const items = resp.items || [];

            const itensLinha = [];
            for (let i = 0; i < items.length; i++) {
                const qtdRaw = items[i].qtd ?? items[i].quantity ?? 0;
                const qtd = Math.round(parseFloat(qtdRaw) || 0);
                const nome = String(items[i].nome ?? items[i].name ?? "").trim();

                if (!nome || qtd <= 0) continue;

                itensLinha.push(`${qtd}x ${nome}`);
                if (itensLinha.length >= 8) break;
            }

            const itensTxt = itensLinha.length ? itensLinha.join("; ") : "---";
            const nomeCliente = String(head.cliente_nome || "").trim();

            let msg =
                "*RANGÔ BURGER’S*\n" +
                "PEDIDO RECEBIDO COM SUCESSO!\n" +
                (nomeCliente ? `Cliente: ${nomeCliente}\n` : "") +
                `*Pedido:* #${orderId}\n` +
                `*Itens:* ${itensTxt}\n\n` +
                (head.retirada ? "Retirada no balcão. Avisaremos quando estiver pronto." : "Tempo estimado: 45 min.");

            try { msg = msg.normalize("NFC"); } catch (e) {}

            let phone = String(head.cliente_contato || "");
            phone = phone.replace(/\D/g, "");

            if ((phone.length === 10 || phone.length === 11) && !phone.startsWith("55")) {
                phone = "55" + phone;
            }

            if (!phone || phone.length < 12) {
                return alert("Telefone do cliente invalido ou nao informado no pedido.");
            }

            const url = "https://wa.me/" + phone + "?text=" + encodeURIComponent(msg);
            window.open(url, "_blank");
        });
    });

    function updateOrder(action, orderId, fields = {}) {
        $("#kitchen-action-feedback").empty();
        $.ajax({
            url: 'painel.php',
            type: 'POST',
            dataType: 'json',
            data: { action, order_id: orderId, token: kitchenToken, ...fields },
            success: function(resp) {
                if (!resp || !resp.ok) {
                    alert(resp?.error || "Não foi possível atualizar o pedido.");
                    return;
                }
                if (action === 'cancel_order') {
                    $("#kitchen-action-feedback").text(`Pedido #${orderId} cancelado. Consulte-o na aba Cancelados.`);
                }
                atualizarPedidos();
            },
            error: function(xhr) {
                alert(xhr.responseJSON?.error || "Erro de conexão ao atualizar o pedido.");
                atualizarPedidos();
            }
        });
    }

    $(document).on("click", ".js-toggle", function() {
        const orderId = Number(this.dataset.orderId);
        const next = Number(this.dataset.next);
        if (orderId > 0 && (next === 0 || next === 1)) updateOrder('set_status', orderId, {status: next});
    });

    $(document).on("click", ".js-cancel-order", function() {
        const orderId = Number(this.dataset.orderId);
        if (orderId > 0 && window.confirm(`Cancelar o pedido #${orderId}? Ele ficará no histórico como Cancelado e seu valor sairá do faturamento.`)) {
            this.disabled = true;
            updateOrder('cancel_order', orderId);
        }
    });

    $(document).ready(function() {
        atualizarPedidos();
        setInterval(atualizarPedidos, 5000);
    });
</script>

</body>
</html>

<?php include('../inc/footer.php'); ?>

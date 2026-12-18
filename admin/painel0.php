<?php
require_once __DIR__ . '/inc/session.php';
include_once '../config/Database.php';
include_once '../class/Admin.php';

date_default_timezone_set('America/Sao_Paulo');

// Conexão via sua classe padrão
$database = new Database();
$db = $database->getConexao();

// Segurança: só admin logado
$admin = new Admin($db);
if (!$admin->loggedIn()) {
    header("Location: login.php");
    exit;
}

// ---------------------------------------------------------------------------------
// (Opcional, mas recomendado) Tabela de status por pedido
// 0 = pendente | 1 = finalizado | 2 = cancelado
// ---------------------------------------------------------------------------------
@mysqli_query($db, "
    CREATE TABLE IF NOT EXISTS pedidos_status (
        order_id INT NOT NULL PRIMARY KEY,
        status TINYINT(1) NOT NULL DEFAULT 0,
        updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
    ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4
");

// ---------------------------------------------------------------------------------
// Helpers
// ---------------------------------------------------------------------------------
function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function money_br($v): string { return number_format((float)$v, 2, ',', '.'); }

// Busca pedido (head + itens) para imprimir/whats
function fetchOrderData(mysqli $db, int $orderId): ?array {
    $sqlHead = "
        SELECT 
            p.order_id,
            p.cliente_nome,
            p.cliente_endereco,
            p.cliente_contato,
            p.observacao,
            MIN(p.order_date) AS order_date,
            fp.opcao AS forma_pagamento,
            SUM(p.price * p.quantity) AS total_pedido,
            MAX(p.order_extra) AS order_extra,
            COALESCE(ps.status, 0) AS status
        FROM pedidosvendas p
        LEFT JOIN forma_pgto fp ON p.cliente_opc_pgt = fp.id
        LEFT JOIN pedidos_status ps ON ps.order_id = p.order_id
        WHERE p.order_id = ? AND COALESCE(ps.status, 0) <> 2
        GROUP BY p.order_id
        LIMIT 1
    ";
    $stmt = $db->prepare($sqlHead);
    if (!$stmt) return null;
    $stmt->bind_param("i", $orderId);
    $stmt->execute();
    $res = $stmt->get_result();
    if (!$res || $res->num_rows === 0) { $stmt->close(); return null; }
    $head = $res->fetch_assoc();
    $stmt->close();

    $sqlItens = "SELECT name, quantity, price, observacao FROM pedidosvendas WHERE order_id = ? ORDER BY id ASC";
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
                'qtd' => $q,
                'nome' => (string)($it['name'] ?? ''),
                'unit' => $p,
                'sub' => $sub,
                'obs' => (string)($it['observacao'] ?? '')
            ];
        }
        $stmt2->close();
    }

    return ['head' => $head, 'items' => $items, 'subtotal_calc' => $subtotal];
}

function buildWhatsNote(int $orderId, array $head, array $items): string {
    $delivery = 6.00;

    $orderDateRaw = (string)($head['order_date'] ?? '');
    $dt = $orderDateRaw ? new DateTime($orderDateRaw) : new DateTime();
    $dataBR = $dt->format('d/m/Y');
    $horaBR = $dt->format('H:i');

    $forma = trim((string)($head['forma_pagamento'] ?? 'Não informado'));
    $cliente  = (string)($head['cliente_nome'] ?? '');
    $contato  = (string)($head['cliente_contato'] ?? '');
    $endereco = (string)($head['cliente_endereco'] ?? '');
    $obs = trim((string)($head['observacao'] ?? ''));
    if ($obs === '') $obs = '---';

    $extra = trim((string)($head['order_extra'] ?? ''));
    $extraValor = 0.0;
    if ($extra !== '' && preg_match('/(\d+[.,]\d{2})/', $extra, $m)) {
        $extraValor = (float)str_replace(',', '.', $m[1]);
    }

    $subtotal = 0.0;
    foreach ($items as $it) $subtotal += (float)($it['sub'] ?? 0);
    if ($extraValor > 0) $subtotal += $extraValor;

    $total = $subtotal + $delivery;

    $texto  = "BRABO AÇAÍ\n";
    $texto .= "NOTA / PEDIDO\n";
    $texto .= "Pedido: #{$orderId}\n";
    $texto .= "Data: {$dataBR} {$horaBR}\n";
    $texto .= "Pagamento: {$forma}\n";
    $texto .= "----------------------------------------\n";
    $texto .= "CLIENTE: {$cliente}\n";
    $texto .= "CONTATO: {$contato}\n";
    $texto .= "ENDEREÇO: {$endereco}\n";
    $texto .= "OBS.: {$obs}\n";
    $texto .= "----------------------------------------\n";
    $texto .= "ITENS:\n";
    $texto .= "Qtd  Item\n";
    $texto .= "     Unit        Subtotal\n";
    $texto .= "----------------------------------------\n";

    foreach ($items as $it) {
        $q = (float)$it['qtd'];
        $nm = (string)$it['nome'];
        $unit = (float)$it['unit'];
        $sub = (float)$it['sub'];
        $obsItem = trim((string)($it['obs'] ?? ''));

        $texto .= str_pad((string)$q, 4, ' ', STR_PAD_RIGHT) . " " . $nm . "\n";
        $texto .= "     R$ " . money_br($unit) . "    R$ " . money_br($sub) . "\n";
        if ($obsItem !== '') $texto .= "     Obs: {$obsItem}\n";
    }

    if ($extra !== '') {
        $texto .= "----------------------------------------\n";
        $texto .= "EXTRA: {$extra}\n";
    }

    $texto .= "----------------------------------------\n";
    $texto .= "RESUMO:\n";
    $texto .= "Subtotal: R$ " . money_br($subtotal) . "\n";
    $texto .= "Delivery: R$ " . money_br($delivery) . "\n";
    $texto .= "TOTAL:    R$ " . money_br($total) . "\n";
    $texto .= "----------------------------------------\n";
    $texto .= "Tempo estimado: aprox. 45 min\n\n";
    $texto .= "👆 Por favor, envie-nos esta mensagem agora. Assim que recebermos estaremos atendendo você.";

    return $texto;
}

// ---------------------------------------------------------------------------------
// AJAX endpoints
// ---------------------------------------------------------------------------------
if (isset($_POST['action'])) {
    header('Content-Type: application/json; charset=utf-8');

    $action = (string)$_POST['action'];

    if ($action === 'check_orders') {
        $knownStr = trim((string)($_POST['known_ids'] ?? ''));
        $knownIds = array_values(array_filter(
            array_map('intval', preg_split('/[,\s]+/', $knownStr, -1, PREG_SPLIT_NO_EMPTY)),
            fn($v) => $v > 0
        ));
        $knownSet = array_fill_keys($knownIds, true);

        $filter = trim((string)($_POST['filter'] ?? 'pendentes')); // pendentes | finalizados | todos

        $sql = "
            SELECT 
                p.order_id,
                p.cliente_nome,
                p.cliente_endereco,
                p.cliente_contato,
                p.observacao,
                MIN(p.order_date) AS order_date,
                fp.opcao AS forma_pagamento,
                SUM(p.price * p.quantity) as total_pedido,
                COALESCE(ps.status, 0) AS status
            FROM pedidosvendas p
            LEFT JOIN forma_pgto fp ON p.cliente_opc_pgt = fp.id
            LEFT JOIN pedidos_status ps ON ps.order_id = p.order_id
            WHERE DATE(p.order_date) = CURDATE() AND COALESCE(ps.status, 0) <> 2
            GROUP BY p.order_id
            ORDER BY MAX(p.id) DESC
        ";

        $result = $db->query($sql);

        $idsAtuaisTodos = [];
        $novoPedidoDetectado = false;
        $dadosNovo = null;

        // cache de itens por pedido
        $itemsCache = [];

        ob_start();

        if ($result && $result->num_rows > 0) {
            echo '<table class="table table-hover text-center align-middle mb-0 table-admin">';
            echo '<thead><tr>
                    <th style="width:74px">ID</th>
                    <th>Cliente</th>
                    <th>Endereço</th>
                    <th style="width:150px">Pagamento</th>
                    <th style="width:120px">Total</th>
                    <th style="width:210px">Ações</th>
                  </tr></thead><tbody>';

            while ($row = $result->fetch_assoc()) {
                $orderId = (int)($row['order_id'] ?? 0);
                if ($orderId <= 0) continue;

                $status = (int)($row['status'] ?? 0);
                $idsAtuaisTodos[] = $orderId;

                if (!$novoPedidoDetectado && $knownStr !== '' && empty($knownSet[$orderId])) {
                    $novoPedidoDetectado = true;
                    $dadosNovo = $row;
                    $dadosNovo['order_id'] = $orderId;
                }

                if ($filter === 'pendentes' && $status === 1) continue;
                if ($filter === 'finalizados' && $status === 0) continue;

                $totalPedido = (float)($row['total_pedido'] ?? 0);
                $hora = $row['order_date'] ? date('H:i', strtotime($row['order_date'])) : '';

                $badge = $status === 1
                    ? "<span class='badge text-bg-success'>Finalizado</span>"
                    : "<span class='badge text-bg-warning badge-pendente'>Pendente</span>";

                // Linha cabeçalho do pedido
                echo "<tr class='pedido-row'>
                        <td>#{$orderId}<br><small class='hora'>{$hora}</small></td>
                        <td>
                            ".e($row['cliente_nome'])."
                            <br><small>".e($row['cliente_contato'])."</small>
                            <div class='pedido-mini'>Pedido #{$orderId}</div>
                            <div class='mt-1'>{$badge}</div>
                        </td>
                        <td>".e($row['cliente_endereco'])."</td>
                        <td>".e($row['forma_pagamento'])."</td>
                        <td style='white-space:nowrap;'>R$ ".number_format($totalPedido, 2, ',', '.')."</td>
                        <td style='white-space:nowrap;'>
                            <button class='btn btn-sm btn-outline-primary js-print' data-order-id='{$orderId}' title='Imprimir'>
                                <i class='bi bi-printer'></i>
                            </button>
                            <button class='btn btn-sm btn-success js-whats' data-order-id='{$orderId}' title='WhatsApp'>
                                <i class='bi bi-whatsapp'></i>
                            </button>
                            <button class='btn btn-sm ".($status===1?'btn-secondary':'btn-warning')." js-toggle'
                                    data-order-id='{$orderId}' data-next='".($status===1?0:1)."' title='Alternar status'>
                                ".($status===1?'Reabrir':'Finalizar')."
                            </button>
                        </td>
                      </tr>";

                // ✅ Buscar e renderizar os itens do pedido (abaixo)
                if (!isset($itemsCache[$orderId])) {
                    $itemsCache[$orderId] = [];
                    $stmtIt = $db->prepare("SELECT name, quantity, price, observacao FROM pedidosvendas WHERE order_id = ? ORDER BY id ASC");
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
                    $obsHtml = $obsItem !== '' ? "<br><small class='obs-item'>Obs: ".e($obsItem)."</small>" : "";

                    // Estrutura: ID | (Cliente+Endereço+Pagamento) | Total | Ações
                    echo "<tr class='item-row'>
                            <td class='item-time'>item</td>
                            <td class='item-desc text-start' colspan='3'>
                                ".e($q)."x <strong>".e($it['name'] ?? '')."</strong>
                                {$obsHtml}
                            </td>
                            <td class='item-sub' style='white-space:nowrap;'>R$ ".number_format($sub, 2, ',', '.')."</td>
                            <td class='item-empty'></td>
                          </tr>";
                }
            }

            echo '</tbody></table>';
        } else {
            echo '<div class="p-5 text-center text-muted"><h5 class="m-0">Nenhum pedido hoje (ainda).</h5></div>';
        }

        $htmlTabela = ob_get_clean();

        echo json_encode([
            'html' => $htmlTabela,
            'ids_atuais' => implode(',', $idsAtuaisTodos),
            'tem_novo' => $novoPedidoDetectado,
            'dados_novo' => $dadosNovo
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'get_order') {
        $orderId = (int)($_POST['order_id'] ?? 0);
        if ($orderId <= 0) {
            echo json_encode(['ok' => false, 'error' => 'order_id inválido']); exit;
        }

        $data = fetchOrderData($db, $orderId);
        if (!$data) {
            echo json_encode(['ok' => false, 'error' => 'Pedido não encontrado']); exit;
        }

        $head = $data['head'];
        $items = $data['items'];
        $whatsText = buildWhatsNote($orderId, $head, $items);

        echo json_encode([
            'ok' => true,
            'head' => $head,
            'items' => $items,
            'whats_text' => $whatsText
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    if ($action === 'set_status') {
        $orderId = (int)($_POST['order_id'] ?? 0);
        $status = (int)($_POST['status'] ?? 0);
        if ($orderId <= 0 || ($status !== 0 && $status !== 1)) {
            echo json_encode(['ok' => false, 'error' => 'Parâmetros inválidos']); exit;
        }

        $stmt = $db->prepare("INSERT INTO pedidos_status(order_id, status) VALUES(?, ?) ON DUPLICATE KEY UPDATE status=IF(status = 2, status, VALUES(status))");
        if (!$stmt) {
            echo json_encode(['ok' => false, 'error' => 'Sem permissão/erro ao preparar statement']); exit;
        }
        $stmt->bind_param("ii", $orderId, $status);
        $ok = $stmt->execute();
        $stmt->close();

        echo json_encode(['ok' => (bool)$ok]);
        exit;
    }

    echo json_encode(['ok' => false, 'error' => 'Ação inválida']);
    exit;
}

// ---------------------------------------------------------------------------------
// PAGE (admin UI)
// ---------------------------------------------------------------------------------
include('../inc/header.php');
include('./inc/nav.php');
?>
<style>
    body {
        background-image: url(../../images/bg_acai.png);
        background-repeat: repeat-y;
        background-size: 100%;
        background-color: #000;
    }
    div#offcanvasDarkNavbar { background-color: #2e0635 !important; }
    a.nav-link { font-weight: 700; }
    a.nav-link:hover { color: #fff; }


    .kitchen-wrap{
        width: 95%;
        margin: 20px auto;
        background: #fff;
        border-radius: 12px;
        box-shadow: 0 0 20px rgba(0,0,0,0.45);
        padding: 18px;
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
        color:#444;
        font-weight:800;
        letter-spacing: .3px;
    }
    .pulsar{
        width: 12px; height: 12px;
        background-color: #1ee800;
        border-radius: 50%;
        display: inline-block;
        box-shadow: 0 0 0 0 rgba(30, 232, 0, 0.7);
        animation: pulse-green 2s infinite;
    }
    @keyframes pulse-green {
        0% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(30, 232, 0, 0.7); }
        70% { transform: scale(1); box-shadow: 0 0 0 10px rgba(0, 0, 0, 0); }
        100% { transform: scale(0.95); box-shadow: 0 0 0 0 rgba(0, 0, 0, 0); }
    }

    #status-conexao{
        text-align:center;
        font-size:0.85rem;
        color:#777;
        margin: 6px 0 12px;
    }

    /* ✅ PADRÃO CLARO + THEAD ROXO VISÍVEL */
    .table-admin { background:#fff; color:#333; }
    .table-admin thead th{
        background:#2e0635 !important;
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
        background:#CCA9DD !important;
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

    /* ✅ linhas de itens */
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

    /* impressão térmica */
    #cupom-termico { display:none; }
    @media print {
        @page { margin: 0; size: auto; }
        body * { visibility: hidden; height: 0; overflow: hidden; background: transparent; }
        #cupom-termico, #cupom-termico * { visibility: visible; height: auto; display: block; }
        #cupom-termico {
            position: absolute; left: 0; top: 0;
            width: 100%;
            max-width: 80mm;
            padding: 5px 0;
            font-family: 'Courier New', Courier, monospace;
            font-size: 12px;
            line-height: 1.2;
            color: #000;
        }
        .termica-header { text-align: center; border-bottom: 1px dashed #000; padding-bottom: 5px; margin-bottom: 5px; }
        .termica-header h2 { font-size: 16px; margin: 0; }
        .termica-dados { font-size: 12px; margin-bottom: 10px; border-bottom: 1px dashed #000; padding-bottom: 5px;}
        .termica-item { display: flex; margin-bottom: 5px; }
        .termica-qtd { width: 12%; font-weight: bold; }
        .termica-nome { width: 88%; }
        .termica-obs { font-size: 10px; margin-left: 12%; font-weight: bold; }
        .termica-total {
            text-align: right; font-size: 16px; font-weight: bold;
            border-top: 1px dashed #000; margin-top: 10px; padding-top: 5px;
        }
    }
</style>

<div class="kitchen-wrap">
    <div class="kitchen-head">
        <h4 class="kitchen-title"><span class="pulsar"></span>Pedidos em tempo real</h4>

        <div class="filters">
            <div class="btn-group" role="group" aria-label="Filtro">
                <button type="button" class="btn btn-outline-dark js-filter active" data-filter="pendentes">Pendentes</button>
                <button type="button" class="btn btn-outline-dark js-filter" data-filter="finalizados">Finalizados</button>
                <button type="button" class="btn btn-outline-dark js-filter" data-filter="todos">Todos</button>
            </div>

            <div class="sound-toggle">
                <button type="button" class="btn btn-sm btn-dark" id="btn-sound">Ativar som</button>
                <small id="sound-status">desligado</small>
            </div>
        </div>
    </div>

    <div id="status-conexao">Aguardando atualização...</div>

    <div id="tabela-conteudo" class="rounded" style="overflow:hidden;">
        <div class="p-4 text-center text-muted">
            <img src="https://i.gifer.com/ZKZg.gif" width="42" alt="Carregando">
        </div>
    </div>
</div>

<!-- Cupom térmico oculto -->
<div id="cupom-termico">
    <div class="termica-header">
        <h2>BRABO AÇAÍ</h2>
        <p>PEDIDO: #<span id="print-id">000</span></p>
        <p id="print-data">00/00/0000 00:00</p>
    </div>

    <div class="termica-dados">
        CLIENTE: <span id="print-cliente">---</span><br>
        END: <span id="print-endereco">---</span><br>
        OBS PEDIDO: <span id="print-obs-geral">---</span>
    </div>

    <div style="font-weight:bold; margin-bottom:5px;">ITENS:</div>
    <div id="print-itens-lista"></div>

    <div class="termica-total">
        TOTAL: R$ <span id="print-total">0,00</span>
    </div>
    <br>.
</div>

<!-- MP3 do alerta (coloque o arquivo em admin/assets/alert.mp3) -->
<audio id="alert-audio" preload="auto">
    <source src="assets/alert.mp3" type="audio/mpeg">
</audio>

<link rel="stylesheet" href="https://code.jquery.com/ui/1.14.1/themes/base/jquery-ui.css">
<script src="https://code.jquery.com/jquery-3.7.1.js"></script>
<script src="https://code.jquery.com/ui/1.14.1/jquery-ui.js"></script>

<script>
    let known_ids = "";
    let currentFilter = "pendentes";
    let soundEnabled = false;

    const SOUND_KEY = "brabo_admin_sound";
    try { soundEnabled = (localStorage.getItem(SOUND_KEY) === "1"); } catch(e) {}

    function setSoundUI() {
        const btn = $("#btn-sound");
        const label = $("#sound-status");
        if (soundEnabled) {
            btn.text("Som ligado");
            label.text("ligado");
            btn.removeClass("btn-dark").addClass("btn-success");
        } else {
            btn.text("Ativar som");
            label.text("desligado");
            btn.removeClass("btn-success").addClass("btn-dark");
        }
    }
    setSoundUI();

    function beepFallback() {
        try {
            const AudioContext = window.AudioContext || window.webkitAudioContext;
            if (!AudioContext) return;

            const ctx = new AudioContext();
            const o = ctx.createOscillator();
            const g = ctx.createGain();

            o.type = "sine";
            o.frequency.value = 880;
            g.gain.value = 0.08;

            o.connect(g);
            g.connect(ctx.destination);

            o.start();
            setTimeout(() => {
                o.stop();
                ctx.close();
            }, 180);
        } catch (e) {}
    }

    async function tocarAlerta() {
        document.title = "🔔 NOVO PEDIDO! - BRABO AÇAÍ";
        setTimeout(() => { document.title = "Admin - Brabo Açaí"; }, 5000);

        if (!soundEnabled) return;

        const audio = document.getElementById("alert-audio");
        if (!audio) { beepFallback(); return; }

        try {
            audio.currentTime = 0;
            await audio.play();
        } catch (e) {
            beepFallback();
        }
    }

    $("#btn-sound").on("click", async function() {
        soundEnabled = !soundEnabled;
        try { localStorage.setItem(SOUND_KEY, soundEnabled ? "1" : "0"); } catch(e) {}
        setSoundUI();

        if (soundEnabled) {
            const audio = document.getElementById("alert-audio");
            if (audio) {
                try {
                    audio.volume = 0.01;
                    await audio.play();
                    audio.pause();
                    audio.currentTime = 0;
                    audio.volume = 1;
                } catch(e) {}
            }
        }
    });

    function prepararImpressaoFromResponse(resp) {
        const head = resp.head || {};
        const items = resp.items || [];

        $("#print-id").text(head.order_id || '');
        $("#print-cliente").text(head.cliente_nome || '');
        $("#print-endereco").text(head.cliente_endereco || '');
        $("#print-obs-geral").text(head.observacao || '---');
        $("#print-data").text(head.order_date || '');

        const total = parseFloat(head.total_pedido || 0);
        $("#print-total").text(total.toFixed(2).replace('.', ','));

        let itensHtml = "";
        items.forEach(function(item) {
            const obs = item.obs ? '<div class="termica-obs">(' + item.obs + ')</div>' : '';
            itensHtml += '<div class="termica-item">' +
                            '<div class="termica-qtd">' + (item.qtd || '') + 'x</div>' +
                            '<div class="termica-nome">' + (item.nome || '') + obs + '</div>' +
                         '</div>';
        });
        $("#print-itens-lista").html(itensHtml);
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
            error: function() { cb("Erro de conexão"); }
        });
    }

    function atualizarPedidos() {
        $.ajax({
            url: 'painel.php',
            type: 'POST',
            dataType: 'json',
            data: { action: 'check_orders', known_ids: known_ids, filter: currentFilter },
            success: function(response) {
                const d = new Date();
                $("#status-conexao").text("Última verificação: " + d.toLocaleTimeString());
                $("#tabela-conteudo").html(response.html || '');

                if (response.ids_atuais !== undefined) known_ids = response.ids_atuais || known_ids;

                if (response.tem_novo && response.dados_novo) tocarAlerta();
            },
            error: function() {
                $("#status-conexao").text("Erro de conexão. Tentando novamente...");
            }
        });
    }

    $(document).on("click", ".js-filter", function() {
        $(".js-filter").removeClass("active");
        $(this).addClass("active");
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
    
            const head  = resp.head || {};
            const items = resp.items || [];
    
            // 1) Lista curta de produtos: "2x Acai 500ml; 1x Nutella"
            const itensLinha = [];
            for (let i = 0; i < items.length; i++) {
                const qtdRaw = items[i].qtd ?? items[i].quantity ?? 0;
                const qtd = Math.round(parseFloat(qtdRaw) || 0);
                const nome = String(items[i].nome ?? items[i].name ?? "").trim();
                if (!nome || qtd <= 0) continue;
    
                itensLinha.push(`${qtd}x ${nome}`);
                if (itensLinha.length >= 8) break; // evita mensagem enorme
            }
            const itensTxt = itensLinha.length ? itensLinha.join("; ") : "---";
    
            // 2) Mensagem curta (sem emoji pra não dar caracteres inválidos)
            const nomeCliente = String(head.cliente_nome || "").trim();
    
            let msg =
                "BRABO ACAI\n" +
                "PEDIDO RECEBIDO COM SUCESSO!\n" +
                (nomeCliente ? `Cliente: ${nomeCliente}\n` : "") +
                `Pedido: #${orderId}\n` +
                `Itens: ${itensTxt}\n\n` +
                "Previsao: ~45 min.";
    
            // Normaliza acentos compostos (ajuda em alguns casos)
            try { msg = msg.normalize("NFC"); } catch (e) {}
    
            // 3) Telefone do cliente
            let phone = String(head.cliente_contato || "");
            phone = phone.replace(/\D/g, "");
    
            // adiciona 55 se vier só com DDD+numero (10/11 dígitos)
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




    $(document).on("click", ".js-toggle", function() {
        const orderId = parseInt($(this).data("order-id"), 10) || 0;
        const next = parseInt($(this).data("next"), 10);
        if (!orderId || (next !== 0 && next !== 1)) return;

        $.ajax({
            url: 'painel.php',
            type: 'POST',
            dataType: 'json',
            data: { action: 'set_status', order_id: orderId, status: next },
            success: function(resp) {
                if (!resp || !resp.ok) {
                    alert(resp?.error || "Não foi possível alterar o status. Verifique permissões do banco.");
                    return;
                }
                atualizarPedidos();
            },
            error: function() { alert("Erro de conexão ao alterar status."); }
        });
    });

    $(document).ready(function() {
        atualizarPedidos();
        setInterval(atualizarPedidos, 5000);
    });
</script>

</body>
</html>

<?php include('../inc/footer.php'); ?>

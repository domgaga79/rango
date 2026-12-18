<?php
require_once __DIR__ . '/inc/session.php';
include_once '../config/Database.php';
include_once '../class/Admin.php';

date_default_timezone_set('America/Sao_Paulo');

$database = new Database();
$db = $database->getConexao();

/** * MODIFICAÇÃO SOLICITADA: Sincronização de Fuso Horário 
 * Isso garante que o banco de dados entenda as datas exatamente como o PHP.
 */
$now = new DateTime();
$mins = $now->getOffset() / 60;
$sgn = ($mins < 0 ? -1 : 1);
$mins = abs($mins);
$hrs = floor($mins / 60);
$mins -= $hrs * 60;
$offset = sprintf('%+03d:%02d', $hrs*$sgn, $mins);
$db->query("SET time_zone='$offset'");

$admin = new Admin($db);
if (!$admin->loggedIn()) {
    header("Location: login.php");
    exit;
}

function e($v): string { return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8'); }
function money_br($v): string { return number_format((float)$v, 2, ',', '.'); }

// Período (default: últimos 7 dias)
$today = new DateTime('today');
$defaultStart = (clone $today)->modify('-6 days')->format('Y-m-d');
$defaultEnd   = $today->format('Y-m-d');

$start = isset($_GET['start']) ? trim((string)$_GET['start']) : $defaultStart;
$end   = isset($_GET['end']) ? trim((string)$_GET['end']) : $defaultEnd;

if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $start)) $start = $defaultStart;
if (!preg_match('/^\d{4}-\d{2}-\d{2}$/', $end))   $end = $defaultEnd;

if (isset($_GET['filtrar'])) {
    $includeDelivery = (($_GET['delivery'] ?? '') === '1') ? 1 : 0;
} else {
    $includeDelivery = 1; 
}



// Limites datetime para as consultas SQL (Ajustado para cobrir até o último segundo)
$startDT = $start . " 00:00:00";
$endDT   = $end   . " 23:59:59";
$activeOrders = 'COALESCE(ps.status, 0) <> 2';

// 1) Série diária
$labels = [];
$ordersDay = [];
$revenueItemsDay = [];
$revenueTotalDay = [];

$stmt = $db->prepare("
    SELECT 
        dia, COUNT(*) AS pedidos, SUM(faturamento_itens) AS faturamento_itens,
        SUM(frete) AS frete
    FROM (
        SELECT DATE(MIN(order_date)) AS dia, SUM(price * quantity) AS faturamento_itens,
               MAX(delivery_fee) AS frete
        FROM pedidosvendas p
        LEFT JOIN pedidos_status ps ON ps.order_id = p.order_id
        WHERE p.order_date BETWEEN ? AND ? AND {$activeOrders}
        GROUP BY p.order_id
    ) por_pedido
    GROUP BY dia
    ORDER BY dia ASC
");
$stmt->bind_param("ss", $startDT, $endDT);
$stmt->execute();
$res = $stmt->get_result();
$byDay = [];
while ($r = $res->fetch_assoc()) {
    $byDay[$r['dia']] = [
        'pedidos' => (int)$r['pedidos'],
        'fat_itens' => (float)$r['faturamento_itens'],
        'frete' => (float)$r['frete'],
    ];
}
$stmt->close();

$cursor = new DateTime($start);
$endObj = new DateTime($end);
while ($cursor <= $endObj) {
    $d = $cursor->format('Y-m-d');
    $labels[] = $cursor->format('d/m');
    $peds = $byDay[$d]['pedidos'] ?? 0;
    $fatItens = $byDay[$d]['fat_itens'] ?? 0.0;

    $ordersDay[] = $peds;
    $revenueItemsDay[] = round($fatItens, 2);
    $revenueTotalDay[] = round($fatItens + ($includeDelivery ? ($byDay[$d]['frete'] ?? 0.0) : 0), 2);

    $cursor->modify('+1 day');
}

// 2) KPIs do período
$stmt = $db->prepare("
    SELECT 
        COUNT(DISTINCT CASE WHEN {$activeOrders} THEN p.order_id END) AS total_pedidos,
        COUNT(DISTINCT CASE WHEN ps.status = 2 THEN p.order_id END) AS pedidos_cancelados,
        COALESCE(SUM(CASE WHEN {$activeOrders} THEN price * quantity END), 0) AS faturamento_itens,
        COALESCE(SUM(CASE WHEN {$activeOrders} THEN quantity END), 0) AS itens_vendidos
    FROM pedidosvendas p
    LEFT JOIN pedidos_status ps ON ps.order_id = p.order_id
    WHERE p.order_date BETWEEN ? AND ?
");
$stmt->bind_param("ss", $startDT, $endDT);
$stmt->execute();
$kpi = $stmt->get_result()->fetch_assoc();
$stmt->close();

$totalPedidos = (int)$kpi['total_pedidos'];
$pedidosCancelados = (int)$kpi['pedidos_cancelados'];
$faturamentoItens = (float)$kpi['faturamento_itens'];
$itensVendidos = (float)$kpi['itens_vendidos'];

$deliveryTotal = $includeDelivery ? array_sum(array_column($byDay, 'frete')) : 0.0;
$faturamentoTotal = $faturamentoItens + $deliveryTotal;

$ticketMedio = ($totalPedidos > 0) ? ($faturamentoTotal / $totalPedidos) : 0.0;
$itensPorPedido = ($totalPedidos > 0) ? ($itensVendidos / $totalPedidos) : 0.0;

// 3) Top produtos
$topProdutos = [];
$stmt = $db->prepare("
    SELECT 
        name,
        COALESCE(SUM(quantity),0) AS qtd,
        COALESCE(SUM(quantity * price),0) AS total
    FROM pedidosvendas p
    LEFT JOIN pedidos_status ps ON ps.order_id = p.order_id
    WHERE p.order_date BETWEEN ? AND ? AND {$activeOrders}
    GROUP BY name
    ORDER BY total DESC
    LIMIT 10
");
$stmt->bind_param("ss", $startDT, $endDT);
$stmt->execute();
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) $topProdutos[] = $r;
$stmt->close();

// 4) Mix de pagamento
$mixPagamento = [];
$stmt = $db->prepare("
    SELECT 
        COALESCE(fp.opcao, CONCAT('ID ', p.cliente_opc_pgt)) AS pagamento,
        COUNT(DISTINCT p.order_id) AS pedidos,
        COALESCE(SUM(p.price * p.quantity),0) AS total_itens
    FROM pedidosvendas p
    LEFT JOIN forma_pgto fp ON p.cliente_opc_pgt = fp.id
    LEFT JOIN pedidos_status ps ON ps.order_id = p.order_id
    WHERE p.order_date BETWEEN ? AND ? AND {$activeOrders}
    GROUP BY pagamento
    ORDER BY pedidos DESC
");
$stmt->bind_param("ss", $startDT, $endDT);
$stmt->execute();
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) $mixPagamento[] = $r;
$stmt->close();

// 5) Pico por hora
$porHora = array_fill(0, 24, 0);
$stmt = $db->prepare("
    SELECT 
        HOUR(order_date) AS h,
        COUNT(DISTINCT p.order_id) AS pedidos
    FROM pedidosvendas p
    LEFT JOIN pedidos_status ps ON ps.order_id = p.order_id
    WHERE p.order_date BETWEEN ? AND ? AND {$activeOrders}
    GROUP BY HOUR(order_date)
    ORDER BY h ASC
");
$stmt->bind_param("ss", $startDT, $endDT);
$stmt->execute();
$res = $stmt->get_result();
while ($r = $res->fetch_assoc()) {
    $h = (int)$r['h'];
    $porHora[$h] = (int)$r['pedidos'];
}
$stmt->close();

$horaPico = 0; $picoVal = 0;
for ($h=0; $h<24; $h++){
    if ($porHora[$h] > $picoVal) { $picoVal = $porHora[$h]; $horaPico = $h; }
}

$adminTitle = 'Relatórios';
require __DIR__ . '/_header.php';
include('./inc/nav-rango.php');

$isPrint = isset($_GET['print']) ? (int)$_GET['print'] : 0;

$js_labels = json_encode($labels, JSON_UNESCAPED_UNICODE);
$js_orders = json_encode($ordersDay, JSON_UNESCAPED_UNICODE);
$js_rev_items = json_encode($revenueItemsDay, JSON_UNESCAPED_UNICODE);
$js_rev_total = json_encode($revenueTotalDay, JSON_UNESCAPED_UNICODE);
$js_byhour = json_encode($porHora, JSON_UNESCAPED_UNICODE);
?>

<style>
  /* ===========================
     BASE / LAYOUT
     =========================== */



  .dash-wrap{
    width: min(1200px, 100% - 2rem);
    margin: 20px auto;
    background: var(--admin-surface);
    border: 1px solid var(--admin-border);
    border-radius: var(--admin-radius);
    box-shadow: var(--admin-shadow);
    padding: clamp(.75rem, 3vw, 1.4rem);
    min-height: 75vh;
  }

  .dash-head{
    display:flex;
    justify-content:space-between;
    align-items:center;
    flex-wrap:wrap;
    gap: 12px;
    margin-bottom: 14px;
  }

  .dash-title{
    margin: 0;
    font-weight: 900;
    color:var(--admin-dark);
    letter-spacing: .2px;
    display:flex;
    align-items:center;
    gap:10px;
  }

  .dash-actions{
    display:flex;
    gap:10px;
    flex-wrap:wrap;
    align-items:center;
    justify-content:flex-end;
  }

  .dash-actions .btn { white-space: nowrap; }

/* Botões médios (menores sem ficar pequenos demais) */
.btn-acao{
  font-size: .95rem;   /* ~15px */
  padding: 8px 12px;   /* altura e largura equilibradas */
  border-radius: 9px;
  line-height: 1.15;
}

.filters .btn{
  font-size: .95rem;
  padding: 8px 12px;
  border-radius: 9px;
  line-height: 1.15;
}



  /* ===========================
     FILTROS
     =========================== */
  .filters{
    display:flex;
    gap:10px;
    flex-wrap:wrap;
    align-items:end;
    margin: 12px 0 16px;
    padding: 12px;
    border: 1px solid var(--admin-border);
    border-radius: 12px;
    background: #faf2e9;
  }

  .filters label{
    font-size: .85rem;
    font-weight: 600;
    color:#444;
    margin-bottom: 6px;
  }

  .filters .fitem{
    display:flex;
    flex-direction:column;
    min-width: 160px;
  }

  .filters input[type="date"]{
    border-radius: 10px;
    padding: 10px;
    border: 1px solid #ddd;
    font-weight: 500;
  }

  .filters .check{
    display:flex;
    align-items:center;
    gap:8px;
    padding: 10px 0;
    font-weight: 600;
    color:#444;
    user-select:none;
  }

  /* ===========================
     KPIs
     =========================== */
  .kpis{
    display:grid;
    grid-template-columns: repeat(4, 1fr);
    gap: 12px;
    margin-bottom: 14px;
  }

  .kpi{
    border: 1px solid var(--admin-border);
    border-radius: 14px;
    padding: 14px;
    background: #fff;
    box-shadow: 0 6px 14px rgba(0,0,0,.06);
  }

  .kpi .label{
    font-size: .82rem;
    font-weight: 900;
    color:#666;
    text-transform: uppercase;
    letter-spacing:.3px;
  }

  .kpi .value{
    font-size: 1.35rem;
    font-weight: 1000;
    color:var(--admin-dark);
    margin-top: 4px;
    line-height: 1.1;
  }

  .kpi .sub{
    font-size:.85rem;
    color:#777;
    margin-top: 6px;
    font-weight: 600;
  }

  /* ===========================
     GRID / CARDS
     =========================== */
  .grid{
    display:grid;
    grid-template-columns: minmax(0, 2fr) minmax(0, 1fr);
    gap: 12px;
  }

  .card{
    border: 1px solid var(--admin-border);
    border-radius: 14px;
    padding: 14px;
    background: #fff;
    box-shadow: 0 6px 14px rgba(0,0,0,.06);
  }

  .card h6{
    margin: 0 0 10px;
    font-weight: 1000;
    color:var(--admin-dark);
  }

  .dash-wrap canvas { max-width: 100%; }

  /* ===========================
     TABELAS
     =========================== */
  table{
    width:100%;
    border-collapse: collapse;
    table-layout: fixed;
  }

  th, td{
    border:1px solid #eee;
    padding:8px;
    word-wrap: break-word;
  }

  th{
    background:var(--admin-dark);
    color:#fff;
    font-size: .85rem;
    font-weight: 900;
  }

  td{
    font-size: .92rem;
    color:#333;
  }

  .payment-table { table-layout: auto; }
  .payment-table th { white-space: nowrap; }
  .payment-table tr > :nth-child(2) { text-align: center; }
  .payment-table tr > :nth-child(3) { text-align: right; }

  .muted{
    color:#777;
    font-weight:600;
    font-size:.9rem;
  }

  /* ===========================
     RESPONSIVO
     =========================== */
  @media (max-width: 1100px){
    .kpis{ grid-template-columns: repeat(2,1fr); }
    .grid{ grid-template-columns: minmax(0, 1fr); }
  }

  @media (max-width: 520px){
    .kpis{ grid-template-columns: 1fr; }
    .filters .fitem{ min-width: 100%; }
    .dash-actions{ justify-content: flex-start; }
    .dash-wrap th, .dash-wrap td{ padding-inline: 6px; }
    .top-products-table th:nth-child(2){ width: 15%; }
    .top-products-table th:nth-child(3){ width: 30%; }
  }

  @media (min-width: 521px){
    .top-products-table th:nth-child(2){ width: 120px; }
    .top-products-table th:nth-child(3){ width: 160px; }
  }

  /* ===========================
     PRINT
     =========================== */
  @media print{
    body{ background:#fff !important; }

    /* Esconde navegação e controles */
    #offcanvasDarkNavbar,
    .navbar,
    .offcanvas,
    .dash-actions,
    .filters,
    .filters .btn,
    .no-print{
      display:none !important;
    }

    .dash-wrap{
      width: 100% !important;
      margin:0 !important;
      box-shadow:none !important;
      border-radius:0 !important;
      padding: 0 !important;
      min-height: auto !important;
    }

    .card{ box-shadow:none !important; }

    /* Evita imprimir URLs */
    a[href]:after{ content:""; }
  }
</style>


<main class="dash-wrap">
    <div class="dash-head">
        <h1 class="dash-title">Relatórios de pedidos</h1>

        <div class="dash-actions no-print">
            <a class="btn btn-outline-secondary btn-acao" href="index.php">
                <i class="bi bi-arrow-left" aria-hidden="true"></i> Voltar
            </a>

            <a class="btn btn-primary btn-acao"
               href="<?php echo e(basename($_SERVER['PHP_SELF'])); ?>?start=<?php echo e($start); ?>&end=<?php echo e($end); ?>&delivery=<?php echo (int)$includeDelivery; ?>&filtrar=1&print=1"
               target="_blank" rel="noopener">
                <i class="bi bi-file-earmark-pdf" aria-hidden="true"></i> Exportar PDF
            </a>

            <button class="btn btn-success btn-acao" onclick="window.print()">
                <i class="bi bi-printer" aria-hidden="true"></i> Imprimir
            </button>
        </div>
    </div>

    <form class="filters no-print" method="get" action="<?php echo e(basename($_SERVER['PHP_SELF'])); ?>">
        <input type="hidden" name="filtrar" value="1">
        <div class="fitem">
            <label>Data inicial</label>
            <input type="date" name="start" value="<?php echo e($start); ?>" required>
        </div>

        <div class="fitem">
            <label>Data final</label>
            <input type="date" name="end" value="<?php echo e($end); ?>" required>
        </div>

        <div class="fitem" style="min-width:220px;">
            <label>&nbsp;</label>
            <div class="check">
                <input id="delivery" type="checkbox" name="delivery" value="1" <?php echo $includeDelivery ? 'checked' : ''; ?>>
                <label for="delivery" style="margin:0; cursor:pointer;">Incluir delivery no faturamento</label>
            </div>
        </div>

        <div class="fitem" style="min-width:160px;">
            <label>&nbsp;</label>
            <button class="btn btn-warning btn-acao" type="submit">
                <i class="bi bi-funnel" aria-hidden="true"></i> Aplicar
            </button>
        </div>
    </form>

    <div class="muted" style="margin-bottom:10px;">
        Período: <b><?php echo e((new DateTime($start))->format('d/m/Y')); ?></b> até <b><?php echo e((new DateTime($end))->format('d/m/Y')); ?></b>
        <?php if ($includeDelivery): ?> — incluindo taxas de entrega<?php endif; ?>
    </div>

    <div class="kpis">
        <div class="kpi">
            <div class="label">Pedidos</div>
            <div class="value"><?php echo e($totalPedidos); ?></div>
            <div class="sub">Cancelados no período: <?php echo e($pedidosCancelados); ?></div>
            <div class="sub">Total no período</div>
        </div>
        <div class="kpi">
            <div class="label">Faturamento</div>
            <div class="value">R$ <?php echo e(money_br($faturamentoTotal)); ?></div>
            <div class="sub">Itens <?php echo e(money_br($faturamentoItens)); ?><?php if ($includeDelivery): ?> + Delivery <?php echo e(money_br($deliveryTotal)); ?><?php endif; ?></div>
        </div>
        <div class="kpi">
            <div class="label">Ticket médio</div>
            <div class="value">R$ <?php echo e(money_br($ticketMedio)); ?></div>
            <div class="sub">Faturamento / pedidos</div>
        </div>
        <div class="kpi">
            <div class="label">Itens / pedido</div>
            <div class="value"><?php echo e(number_format($itensPorPedido, 2, ',', '.')); ?></div>
            <div class="sub">Total itens: <?php echo e((int)$itensVendidos); ?></div>
        </div>
    </div>

    <div class="grid">
        <div class="card">
            <h6>Pedidos por dia</h6>
            <canvas id="chartPedidos" height="110"></canvas>
        </div>

        <div class="card">
            <h6>Faturamento por dia (R$)</h6>
            <canvas id="chartFaturamento" height="110"></canvas>
        </div>

        <div class="card">
            <h6>Pico de pedidos por hora</h6>
            <div class="muted" style="margin-bottom:8px;">Hora pico: <b><?php echo e(str_pad((string)$horaPico, 2, '0', STR_PAD_LEFT)); ?>:00</b> (<?php echo e($picoVal); ?> pedidos)</div>
            <canvas id="chartHora" height="110"></canvas>
        </div>

        <div class="card">
            <h6>Mix de pagamento (por pedidos)</h6>
            <table class="payment-table">
                <thead>
                    <tr>
                        <th scope="col">Pagamento</th>
                        <th scope="col">Pedidos</th>
                        <th scope="col">Itens (R$)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($mixPagamento)): ?>
                        <tr><td colspan="3">Sem dados no período.</td></tr>
                    <?php else: foreach ($mixPagamento as $m): ?>
                        <tr>
                            <td><?php echo e($m['pagamento']); ?></td>
                            <td><?php echo e($m['pedidos']); ?></td>
                            <td>R$ <?php echo e(money_br($m['total_itens'])); ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>

        <div class="card" style="grid-column:1/-1;">
            <h6>Top 10 produtos (por faturamento)</h6>
            <table class="top-products-table">
                <thead>
                    <tr>
                        <th>Produto</th>
                        <th>Qtd</th>
                        <th>Total (R$)</th>
                    </tr>
                </thead>
                <tbody>
                    <?php if (empty($topProdutos)): ?>
                        <tr><td colspan="3">Sem dados no período.</td></tr>
                    <?php else: foreach ($topProdutos as $p): ?>
                        <tr>
                            <td><?php echo e($p['name']); ?></td>
                            <td style="text-align:center;"><?php echo e((int)$p['qtd']); ?></td>
                            <td style="text-align:right;">R$ <?php echo e(money_br($p['total'])); ?></td>
                        </tr>
                    <?php endforeach; endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</main>

<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>

<script>
    const labels = <?php echo $js_labels; ?>;
    const pedidos = <?php echo $js_orders; ?>;
    const faturItens = <?php echo $js_rev_items; ?>;
    const faturTotal = <?php echo $js_rev_total; ?>;
    const porHora = <?php echo $js_byhour; ?>;

    new Chart(document.getElementById('chartPedidos'), {
        type: 'bar',
        data: {
            labels,
            datasets: [{
                label: 'Pedidos',
                data: pedidos,
                backgroundColor: 'var(--admin-dark)'
            }]
        },
        options: {
            responsive: true,
            scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
        }
    });

    new Chart(document.getElementById('chartFaturamento'), {
        type: 'line',
        data: {
            labels,
            datasets: [
                { label: 'Itens (R$)', data: faturItens, borderColor: '#ffc107', tension: 0.25 },
                { label: 'Total (R$)', data: faturTotal, borderColor: 'var(--admin-dark)', tension: 0.25 }
            ]
        },
        options: {
            responsive: true,
            scales: { y: { beginAtZero: true } }
        }
    });

    const hourLabels = Array.from({length: 24}, (_, i) => String(i).padStart(2,'0') + ':00');
    new Chart(document.getElementById('chartHora'), {
        type: 'bar',
        data: {
            labels: hourLabels,
            datasets: [{ label: 'Pedidos', data: porHora, backgroundColor: '#6c757d' }]
        },
        options: {
            responsive: true,
            scales: { y: { beginAtZero: true, ticks: { precision: 0 } } }
        }
    });

    <?php if ($isPrint): ?>
    window.addEventListener('load', () => {
        setTimeout(() => window.print(), 300);
    });
    <?php endif; ?>
</script>

</body>
</html>

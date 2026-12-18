<?php
$adminPage = basename($_SERVER['SCRIPT_NAME'] ?? 'index.php');
$adminLinks = [
    ['Produtos', 'index.php', ['index.php', 'edit.php', 'addproduto.php']],
    ['Categorias', 'addcategoria.php', ['addcategoria.php']],
    ['Pedidos', 'painel.php', ['painel.php']],
    ['Relatórios', 'relatorios.php', ['relatorios.php', 'relatorio_unificado.php']],
];
?>
<header class="admin-top no-print">
    <div class="admin-shell admin-top-inner">
        <a class="admin-brand" href="index.php">
            <img src="../images/rango-logo.jpeg" width="42" height="42" alt="">
            <span>Rangô Burger’s <small>Administração</small></span>
        </a>
        <div class="admin-account">
            <a href="../index.php" target="_blank" rel="noopener">Ver cardápio</a>
            <a href="desloga.php">Sair</a>
        </div>
        <nav class="admin-nav" aria-label="Administração">
            <?php foreach ($adminLinks as [$label, $url, $pages]): ?>
                <a href="<?= $url ?>"<?= in_array($adminPage, $pages, true) ? ' aria-current="location"' : '' ?>><?= $label ?></a>
            <?php endforeach; ?>
        </nav>
    </div>
</header>

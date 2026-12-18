<?php
// Página atual (arquivo) e path atual (rota)
$pg   = basename(parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '');
$path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?? '';

// Helper para classe active
function is_active(bool $cond): string {
  return $cond ? 'active' : '';
}
?>
<style>
  .navbar .nav-link { font-weight: 500; }
</style>

<nav class="navbar navbar-dark bg-dark">
  <div class="container-fluid">
    <a class="navbar-brand" href="index.php"><i class="bi bi-house-fill"></i> Início</a>

    <button class="navbar-toggler" type="button" data-bs-toggle="offcanvas" data-bs-target="#offcanvasDarkNavbar" aria-controls="offcanvasDarkNavbar">
      <span class="navbar-toggler-icon"></span>
    </button>

    <div class="offcanvas offcanvas-end text-bg-dark" tabindex="-1" id="offcanvasDarkNavbar" aria-labelledby="offcanvasDarkNavbarLabel">
      <div class="offcanvas-header">
        <h5 class="offcanvas-title" id="offcanvasDarkNavbarLabel">Menu</h5>
        <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" aria-label="Close"></button>
      </div>

      <div class="offcanvas-body">
        <ul class="navbar-nav justify-content-end flex-grow-1 pe-3">

          <li class="nav-item">
            <a class="nav-link <?= is_active($pg === 'index.php') ?>" aria-current="page" href="index.php">
              <i class="bi bi-house-fill me-1"></i> Início
            </a>
          </li>

          <li class="nav-item">
            <a class="nav-link <?= is_active($pg === 'addproduto.php') ?>" href="addproduto.php">
              <i class="bi bi-plus-circle me-1"></i> Cadastrar Produto
            </a>
          </li>

          <li class="nav-item">
            <a class="nav-link <?= is_active($pg === 'addcategoria.php') ?>" href="addcategoria.php">
              <i class="bi bi-tags-fill me-1"></i> Cadastrar Categoria
            </a>
          </li>

          <li class="nav-item">
            <a class="nav-link <?= is_active($pg === 'relatorios.php') ?>" href="relatorios.php">
              <i class="bi bi-graph-up-arrow me-1"></i> Relatório Pedidos
            </a>
          </li>

          <li class="nav-item">
            <a class="nav-link <?= is_active($pg === 'painel.php') ?>" href="painel.php" target="_blank">
              <i class="bi bi-receipt-cutoff me-1"></i> Painel Pedidos
            </a>
          </li>

          <li class="nav-item">
            <a class="nav-link" href="../index.php" target="_blank">
              <i class="bi bi-eye-fill me-1"></i> Visualizar Cardápio
            </a>
          </li>

          <li class="nav-item">
            <a class="nav-link" href="desloga.php">
              <i class="bi bi-box-arrow-right me-1"></i> Logout
            </a>
          </li>

        </ul>
      </div>
    </div>
  </div>
</nav>
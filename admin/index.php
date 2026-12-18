<?php
require_once __DIR__ . '/inc/session.php';
require_once __DIR__ . '/../config/Database.php';
require_once __DIR__ . '/../class/Admin.php';
require_once __DIR__ . '/inc/imagem-produto.php';

$db = (new Database())->getConexao();
$admin = new Admin($db);
if (!$admin->loggedIn()) {
    header('Location: login.php');
    exit;
}

$products = $admin->allProdutos()->fetch_all(MYSQLI_ASSOC);
$categories = array_column(
    $db->query('SELECT id, nome FROM categorias ORDER BY nome')->fetch_all(MYSQLI_ASSOC),
    'nome', 'id'
);
$query = is_string($_GET['q'] ?? null) ? mb_substr(trim($_GET['q']), 0, 120) : '';
$category = filter_input(INPUT_GET, 'categoria', FILTER_VALIDATE_INT) ?: 0;
$status = $_GET['status'] ?? '';
$status = in_array($status, ['1', '0'], true) ? $status : '';
$message = is_string($_GET['msg'] ?? null) ? $_GET['msg'] : '';
$normalize = static function (string $value): string {
    return strtr(mb_strtolower($value), [
        'á' => 'a', 'à' => 'a', 'ã' => 'a', 'â' => 'a', 'é' => 'e', 'ê' => 'e',
        'í' => 'i', 'ó' => 'o', 'ô' => 'o', 'õ' => 'o', 'ú' => 'u', 'ç' => 'c',
    ]);
};
$term = $normalize($query);
$matched = [];
$active = 0;
foreach ($products as $product) {
    $isActive = (int)$product['status'] === 1;
    $active += (int)$isActive;
    if (($category && (int)$product['id_categoria'] !== $category)
        || ($status !== '' && (int)$isActive !== (int)$status)
        || ($term !== '' && !str_contains($normalize($product['name'] . ' ' . $product['description']), $term))) {
        continue;
    }
    $matched[] = $product;
}
function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
$adminTitle = 'Produtos';
require __DIR__ . '/_header.php';
require __DIR__ . '/inc/nav-rango.php';
?>
<main class="admin-shell admin-main">
    <div class="admin-heading">
        <div><h1>Produtos</h1><p>Gerencie os itens, as fotos e os adicionais do cardápio.</p></div>
        <a class="btn btn-primary" href="addproduto.php">Novo produto</a>
    </div>
    <?php if ($message !== ''): ?>
        <p class="alert alert-success" role="status"><?= e($message) ?></p>
    <?php endif; ?>
    <dl class="admin-metrics">
        <div><dt>Produtos</dt><dd><?= count($products) ?></dd></div>
        <div><dt>Ativos</dt><dd><?= $active ?></dd></div>
        <div><dt>Inativos</dt><dd><?= count($products) - $active ?></dd></div>
    </dl>
    <section class="admin-surface" aria-label="Lista de produtos">
        <form class="admin-filters" method="get" action="index.php">
            <div>
                <label for="busca-produto">Buscar produto</label>
                <input type="search" class="form-control" id="busca-produto" name="q" maxlength="120" value="<?= e($query) ?>" placeholder="Nome ou ingrediente">
            </div>
            <div>
                <label for="filtro-categoria">Categoria</label>
                <select id="filtro-categoria" name="categoria" class="form-select">
                    <option value="">Todas</option>
                    <?php foreach ($categories as $id => $name): ?>
                        <option value="<?= (int)$id ?>"<?= $category === (int)$id ? ' selected' : '' ?>><?= e($name) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div>
                <label for="filtro-status">Status</label>
                <select id="filtro-status" name="status" class="form-select">
                    <option value="">Todos</option>
                    <option value="1"<?= $status === '1' ? ' selected' : '' ?>>Ativos</option>
                    <option value="0"<?= $status === '0' ? ' selected' : '' ?>>Inativos</option>
                </select>
            </div>
            <div class="admin-filter-actions">
                <button class="btn btn-primary" type="submit">Filtrar</button>
                <?php if ($query !== '' || $category || $status !== ''): ?>
                    <a href="index.php" class="btn btn-outline-secondary">Limpar</a>
                <?php endif; ?>
            </div>
        </form>
        <p class="admin-result"><?= count($matched) ?> de <?= count($products) ?> produtos</p>
        <?php if (!$matched): ?>
            <p class="admin-empty">Nenhum produto encontrado.</p>
        <?php else: ?>
            <ul class="admin-products">
                <?php foreach ($matched as $product): ?>
                    <?php $isActive = (int)$product['status'] === 1;
                          $photo = fotoProdutoAdmin($product['images']); ?>
                    <li class="admin-product">
                        <img src="../images/<?= rawurlencode($photo) ?>" alt="" width="58" height="58"
                             loading="lazy"<?= $photo === 'rango-logo.jpeg' ? ' class="admin-placeholder"' : '' ?>>
                        <div class="admin-product-name">
                            <strong><?= e($product['name']) ?></strong>
                            <span><?= e($product['description']) ?></span>
                            <small><?= e($categories[$product['id_categoria']] ?? 'Sem categoria') ?></small>
                        </div>
                        <strong class="admin-price">R$ <?= number_format($product['price'], 2, ',', '.') ?></strong>
                        <span class="admin-state<?= $isActive ? ' is-active' : '' ?>"><?= $isActive ? 'Ativo' : 'Inativo' ?></span>
                        <a class="btn btn-outline-secondary" href="edit.php?id=<?= (int)$product['id'] ?>"
                           aria-label="Editar <?= e($product['name']) ?>">Editar</a>
                    </li>
                <?php endforeach; ?>
            </ul>
        <?php endif; ?>
    </section>
</main>
</body>
</html>

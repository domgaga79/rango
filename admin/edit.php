<?php
require_once __DIR__ . '/inc/session.php';

// ATIVE PARA DEPURAR (depois você pode remover)
//ini_set('display_errors', '1');
//ini_set('display_startup_errors', '1');
//error_reporting(E_ALL);

include_once '../config/Database.php';
include_once '../class/Produto.php';
include_once '../class/Categoria.php';
include_once '../class/Admin.php';
require_once __DIR__ . '/../class/OpcoesProduto.php';
require_once __DIR__ . '/inc/imagem-produto.php';

/**
 * Escape seguro para saída em HTML
 */
function e($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES, 'UTF-8');
}

/**
 * CSRF token (simples e eficaz)
 */
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_validate($token): bool {
    return !empty($token) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], (string)$token);
}

// Conexão
$database = new Database();
$db = $database->getConexao();

$categoria = new Categoria($db);
$admin = new Admin($db);

// Verifica login
if (!$admin->loggedIn()) {
    header("Location: login.php");
    exit;
}

// Pega o ID do produto
$id_produto = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT);
$id_produto = $id_produto ? (int)$id_produto : 0;

if ($id_produto <= 0) {
    header("Location: index.php");
    exit;
}

// Busca os dados atuais do produto
$item = $admin->buscarProduto($id_produto);
if (!$item) {
    header("Location: index.php?msg=Produto%20não%20encontrado");
    exit;
}

$groups = opcoesProduto($item);
$mensagemErro = $_SESSION['produto_edit_error'] ?? '';
unset($_SESSION['produto_edit_error']);

// --- PROCESSAMENTO DO FORMULÁRIO ---
if (isset($_POST['btn_salvar'])) {

    // CSRF
    if (!csrf_validate($_POST['csrf'] ?? null)) {
        die("CSRF inválido.");
    }

    // Sanitização básica / coerção
    $nome   = trim($_POST['nome'] ?? '');
    $desc   = trim($_POST['desc'] ?? '');
    $preco  = (float) ($_POST['preco'] ?? 0);
    $cat    = (int) ($_POST['categoria'] ?? 0);
    $status = (int) ($_POST['status'] ?? 0);

    $uploaded = null;
    try {
        $groups = lerOpcoesProduto($_POST['option_groups'] ?? null);
        $admin->item_options = json_encode($groups, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $uploaded = salvarImagemProduto($_FILES['image'] ?? null);
        $admin->item_name = $nome;
        $admin->item_idcategory = $cat;
        $admin->item_price = $preco;
        $admin->item_description = $desc;
        $admin->item_image = $uploaded ?? $item['images'];
        $admin->item_status = $status;
        if (!$admin->updateProduto($id_produto)) {
            throw new RuntimeException('Não foi possível atualizar o produto.');
        }
        header('Location: index.php?msg=Alterado%20com%20sucesso');
        exit;
    } catch (Throwable $error) {
        descartarImagemProduto($uploaded);
        error_log($error->getMessage());
        $_SESSION['produto_edit_error'] = $error instanceof InvalidArgumentException || $error instanceof RuntimeException && !$error instanceof mysqli_sql_exception
            ? $error->getMessage() : 'Não foi possível salvar. Confira se a atualização do banco foi aplicada.';
        header('Location: edit.php?id=' . $id_produto);
        exit;
    }
}

// Include dos headers (Somente após o processamento PHP)
$adminTitle = 'Editar produto';
require __DIR__ . '/_header.php';
include('./inc/nav-rango.php');
?>



<main class="admin-shell admin-main admin-form">
    <div class="admin-heading"><h1>Editar produto</h1><a href="index.php">Voltar aos produtos</a></div>
    <div class="admin-surface">

        <?php if ($mensagemErro !== ''): ?>
            <p class="alert alert-danger" role="alert"><?= e($mensagemErro) ?></p>
        <?php endif; ?>
        <form action="" method="POST" enctype="multipart/form-data">
            <input type="hidden" name="csrf" value="<?php echo e(csrf_token()); ?>">

            <div class="row">
                <div class="col-md-6">
                    <label class="form-label" for="nome">Nome do Produto</label>
                    <input type="text" class="form-control" id="nome" name="nome" value="<?php echo e($item['name'] ?? ''); ?>" required>

                    <label class="form-label" for="preco">Preço (R$)</label>
                    <input type="number" id="preco" name="preco" class="form-control" step="0.01"
                           value="<?php echo e(number_format((float)($item['price'] ?? 0), 2, '.', '')); ?>" required>
                </div>

                <div class="col-md-6">
                    <label class="form-label" for="categoria">Categoria</label>
                    <select id="categoria" name="categoria" class="form-control" required>
                        <?php
                        $res_cat = $categoria->categoriasList();
                        if ($res_cat) {
                            while ($c = $res_cat->fetch_assoc()) {
                                $sel = ((int)($item['id_categoria'] ?? 0) === (int)$c['id']) ? "selected" : "";
                                echo "<option value='".e($c['id'])."' {$sel}>".e($c['nome'])."</option>";
                            }
                        }
                        ?>
                    </select>

                    <label class="form-label" for="status">Status</label>
                    <select id="status" name="status" class="form-control">
                        <option value="1" <?php echo ((int)($item['status'] ?? 0) === 1) ? "selected" : ""; ?>>Ativo</option>
                        <option value="0" <?php echo ((int)($item['status'] ?? 0) === 0) ? "selected" : ""; ?>>Inativo</option>
                    </select>
                </div>
            </div>

            <div class="row mt-3">
                <div class="col-md-12">
                    <label class="form-label" for="desc">Descrição curta</label>
                    <input type="text" class="form-control" id="desc" name="desc" value="<?php echo e($item['description'] ?? ''); ?>">
                </div>
            </div>

            <div class="row mt-3">
                <div class="col-md-12">
                    <?php $productPhoto = fotoProdutoAdmin($item['images'] ?? null); ?>
                    <?php require __DIR__ . '/inc/campo-foto.php'; ?>
                </div>
            </div>

            <?php require __DIR__ . '/inc/editor-opcoes.php'; ?>

            <div class="text-center mt-5">
                <a href="index.php" class="btn btn-secondary btn me-2">Cancelar</a>
                <button type="submit" name="btn_salvar" class="btn btn-success btn">
                    <i class="bi bi-save" aria-hidden="true"></i> Salvar Alterações
                </button>
            </div>
        </form>
    </div>
</main>
</body>
</html>

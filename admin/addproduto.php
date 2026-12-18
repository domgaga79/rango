<?php
require_once __DIR__ . '/inc/session.php';
include_once '../config/Database.php';
include_once '../class/Produto.php';
include_once '../class/Categoria.php';
include_once '../class/Admin.php';
require_once __DIR__ . '/../class/OpcoesProduto.php';
require_once __DIR__ . '/inc/imagem-produto.php';

/** Escape HTML */
function e($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

/** CSRF */
function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}
function csrf_validate($token): bool {
    return !empty($token) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], (string)$token);
}

/** Normalização simples */
function normalizeText(string $s): string {
    $s = trim($s);
    $s = preg_replace('/\s+/u', ' ', $s) ?? $s;
    return $s;
}

/** Validação de produto */
function validateProduto(string $nome, float $preco, int $categoriaId, string $desc, ?string &$erro = null): bool {
    if ($nome === '') { $erro = 'Informe o nome do produto.'; return false; }
    if (mb_strlen($nome, 'UTF-8') < 2) { $erro = 'Nome muito curto.'; return false; }
    if (mb_strlen($nome, 'UTF-8') > 80) { $erro = 'Nome muito longo (máx 80 caracteres).'; return false; }

    if ($preco < 0) { $erro = 'Preço inválido.'; return false; }
    if ($categoriaId <= 0) { $erro = 'Selecione uma categoria.'; return false; }

    // desc opcional, mas limita tamanho
    if (mb_strlen($desc, 'UTF-8') > 140) { $erro = 'Descrição muito longa (máx 140 caracteres).'; return false; }

    return true;
}

// Conexão / classes
$database = new Database();
$db = $database->getConexao();

if (method_exists($db, 'set_charset')) {
    @$db->set_charset('utf8mb4');
}

$categoria = new Categoria($db);
$produto   = new Produto($db);
$admin     = new Admin($db);

// Login
if (!$admin->loggedIn()) {
    header("Location: login.php");
    exit;
}

// Imagem padrão (salvar só o nome do arquivo)
$DEFAULT_IMAGE_FILENAME = 'rango-logo.jpeg';
// (A URL completa que você passou seria)

// Flash message (PRG)
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// POST (antes do HTML)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_validate($_POST['csrf'] ?? null)) {
        $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'CSRF inválido. Recarregue a página e tente novamente.'];
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    }

    $nome = normalizeText((string)($_POST['nome'] ?? ''));
    $desc = normalizeText((string)($_POST['desc'] ?? ''));

    $preco = (float)($_POST['preco'] ?? 0);
    $categoriaId = (int)($_POST['categoria'] ?? 0);

    $erro = null;
    if (!validateProduto($nome, $preco, $categoriaId, $desc, $erro)) {
        $_SESSION['flash'] = ['type' => 'warning', 'msg' => $erro];
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    }

    // Anti-duplo post simples (nome+preço+categoria+desc)
    $hash = md5($nome . '|' . $preco . '|' . $categoriaId . '|' . $desc);
    if (!empty($_SESSION['hash_prod']) && $_SESSION['hash_prod'] === $hash) {
        $_SESSION['flash'] = ['type' => 'warning', 'msg' => 'Produto já foi cadastrado (envio duplicado).'];
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    }

    // Alimenta Admin
    $admin->item_name        = $nome;
    $admin->item_idcategory  = $categoriaId;
    $admin->item_price       = $preco;
    $admin->item_description = $desc;

    $admin->item_status = 1;
    $uploaded = null;
    try {
        $groups = lerOpcoesProduto($_POST['option_groups'] ?? null);
        $admin->item_options = json_encode($groups, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
        $uploaded = salvarImagemProduto($_FILES['image'] ?? null);
        $admin->item_image = $uploaded ?? $DEFAULT_IMAGE_FILENAME;
        if (!$admin->insertProduto()) {
            throw new RuntimeException('Não foi possível cadastrar o produto.');
        }
    } catch (Throwable $error) {
        descartarImagemProduto($uploaded);
        error_log($error->getMessage());
        $message = $error instanceof InvalidArgumentException || $error instanceof RuntimeException && !$error instanceof mysqli_sql_exception
            ? $error->getMessage() : 'Não foi possível salvar. Confira se a atualização do banco foi aplicada.';
        $_SESSION['flash'] = ['type' => 'danger', 'msg' => $message];
        header('Location: addproduto.php');
        exit;
    }

    $_SESSION['hash_prod'] = $hash;
    $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Produto cadastrado com sucesso!'];
    header("Location: " . $_SERVER['PHP_SELF']);
    exit;
}

$groups = [];
$adminTitle = 'Novo produto';
require __DIR__ . '/_header.php';
include('./inc/nav-rango.php');
?>



<main class="admin-shell admin-main admin-form">
    <div class="admin-heading"><h1>Novo produto</h1><a href="index.php">Voltar aos produtos</a></div>
    <?php if (!empty($flash)): ?>
        <div class="row justify-content-center">
            <div class="col-12">
                <div class="alert alert-<?php echo e($flash['type']); ?> alert-dismissible fade show" role="alert">
                    <?php echo e($flash['msg']); ?>
                    <button type="button" class="rango-close" data-bs-dismiss="alert" aria-label="Fechar aviso"></button>
                </div>
            </div>
        </div>
    <?php endif; ?>

    <div class="row justify-content-center">
        <div class="col-12">
            <div class="admin-surface">
                <form action="" method="post" enctype="multipart/form-data">
                    <input type="hidden" name="csrf" value="<?php echo e(csrf_token()); ?>">

                    <div class="row g-3">
                        <div class="col-md-6">
                            <label class="form-label" for="nome">Nome</label>
                            <input type="text" class="form-control" id="nome" name="nome" required autocomplete="off">

                            <label class="form-label mt-2" for="preco">Preço</label>
                            <input type="number" name="preco" id="preco" class="form-control" step="0.01" min="0" required>
                        </div>

                        <div class="col-md-6">
                            <label class="form-label" for="categoria">Categoria</label>
                            <select name="categoria" class="form-control" id="categoria" required>
                                <option value="">Selecione</option>
                                <?php
                                $result = $categoria->categoriasList();
                                while ($it = $result->fetch_assoc()) { ?>
                                    <option value="<?php echo e($it['id']); ?>"><?php echo e($it['nome']); ?></option>
                                <?php } ?>
                            </select>


                        </div>
                    </div>

                    <div class="mb-3 mt-3 descricao">
                        <label class="form-label" for="desc">Descrição</label>
                        <input type="text" class="form-control" id="desc" name="desc" maxlength="140">
                    </div>

                    <?php $productPhoto = fotoProdutoAdmin($DEFAULT_IMAGE_FILENAME); ?>
                    <?php require __DIR__ . '/inc/campo-foto.php'; ?>
                    <?php require __DIR__ . '/inc/editor-opcoes.php'; ?>

                    <div class="d-flex justify-content-center gap-2 mt-4">
                        <a href="index.php" class="btn btn-secondary">Cancelar</a>
                        <button type="submit" class="btn btn-success" name="submit"><i class="bi bi-save" aria-hidden="true"></i>
                        Cadastrar</button>
                    </div>

                </form>
            </div>
        </div>
    </div>
</main>
</body>
</html>

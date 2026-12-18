<?php
require_once __DIR__ . '/inc/session.php';
include_once '../config/Database.php';
include_once '../class/Produto.php';
include_once '../class/Categoria.php';
include_once '../class/Admin.php';

function e($v): string {
    return htmlspecialchars((string)$v, ENT_QUOTES, 'UTF-8');
}

function csrf_token(): string {
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_validate($token): bool {
    return !empty($token) && !empty($_SESSION['csrf_token']) && hash_equals($_SESSION['csrf_token'], (string)$token);
}

/**
 * Normaliza nome de categoria:
 * - trim
 * - remove espaços duplicados
 * - Title Case (mantendo + e - como separadores de palavra)
 */
function normalizeCategoriaName(string $s): string {
    $s = trim($s);
    $s = preg_replace('/\s+/u', ' ', $s) ?? $s;

    // Title Case por palavras, preservando + e -
    // Ex.: "burger+refri" -> "Burger+Refri"
    $parts = preg_split('/(\+|\-)/u', $s, -1, PREG_SPLIT_DELIM_CAPTURE);
    if (!$parts) return $s;

    $out = '';
    foreach ($parts as $p) {
        if ($p === '+' || $p === '-') {
            $out .= $p;
        } else {
            $p = trim($p);
            if ($p === '') continue;
            $out .= mb_convert_case($p, MB_CASE_TITLE, 'UTF-8');
        }
    }
    return $out;
}

/**
 * Valida nome de categoria (regras básicas e seguras)
 */
function validateCategoriaName(string $nome, &$erroMsg = null): bool {
    if ($nome === '') {
        $erroMsg = 'Informe o nome da categoria.';
        return false;
    }

    // tamanho (ajuste se quiser)
    if (mb_strlen($nome, 'UTF-8') < 2) {
        $erroMsg = 'Nome muito curto.';
        return false;
    }
    if (mb_strlen($nome, 'UTF-8') > 60) {
        $erroMsg = 'Nome muito longo (máx 60 caracteres).';
        return false;
    }

    // caracteres permitidos: letras/números/espaço e alguns símbolos comuns
    // Ajuste se você usa outros símbolos.
    if (!preg_match('/^[\p{L}\p{N}\s\+\-\&\(\)\/\.\,]+$/u', $nome)) {
        $erroMsg = 'Nome contém caracteres inválidos.';
        return false;
    }

    return true;
}

$database = new Database();
$db = $database->getConexao();

// (Opcional, mas recomendado) garantir charset
if (method_exists($db, 'set_charset')) {
    @$db->set_charset('utf8mb4');
}

$categoria = new Categoria($db);
$produto   = new Produto($db);
$admin     = new Admin($db);

if (!$admin->loggedIn()) {
    header("Location: login.php");
    exit;
}

// Mensagens via sessão (PRG)
$flash = $_SESSION['flash'] ?? null;
unset($_SESSION['flash']);

// Processamento POST (antes do HTML)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {

    if (!csrf_validate($_POST['csrf'] ?? null)) {
        $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'CSRF inválido. Recarregue a página e tente novamente.'];
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    }

    $nomeRaw = (string)($_POST['nome'] ?? '');
    $nomeNorm = normalizeCategoriaName($nomeRaw);

    $erro = null;
    if (!validateCategoriaName($nomeNorm, $erro)) {
        $_SESSION['flash'] = ['type' => 'warning', 'msg' => $erro];
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    }

    // Verifica duplicidade no banco (case/space-insensitive)
    // Se seu collation já for case-insensitive, isso ainda ajuda contra espaços diferentes.
    $sqlCheck = "SELECT id 
                 FROM categorias
                 WHERE LOWER(REPLACE(nome, ' ', '')) = LOWER(REPLACE(?, ' ', ''))
                 LIMIT 1";
    $stmt = $db->prepare($sqlCheck);

    if ($stmt) {
        $stmt->bind_param("s", $nomeNorm);
        $stmt->execute();
        $res = $stmt->get_result();
        $exists = ($res && $res->num_rows > 0);
        $stmt->close();

        if ($exists) {
            $_SESSION['flash'] = ['type' => 'warning', 'msg' => 'Essa categoria já existe.'];
            header("Location: " . $_SERVER['PHP_SELF']);
            exit;
        }
    } else {
        // Se falhar o prepare, pelo menos não derruba tudo.
        $_SESSION['flash'] = ['type' => 'danger', 'msg' => 'Erro ao validar categoria no banco.'];
        header("Location: " . $_SERVER['PHP_SELF']);
        exit;
    }

    // Insere (usando sua classe Admin, mas com nome já normalizado)
    $admin->item_catName = $nomeNorm;
    $admin->item_catStatus = 1;

    // Se insertCategoria() retornar bool, você pode checar aqui.
    $admin->insertCategoria();

    $_SESSION['flash'] = ['type' => 'success', 'msg' => 'Categoria adicionada com sucesso!'];
    header("Location: " . $_SERVER['PHP_SELF']);
    exit;
}

$adminTitle = 'Nova categoria';
require __DIR__ . '/_header.php';
include('./inc/nav-rango.php');
?>



<main class="admin-shell admin-main admin-form">
    <div class="admin-heading"><h1>Nova categoria</h1><a href="index.php">Voltar aos produtos</a></div>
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
                <form action="" method="post">
                    <input type="hidden" name="csrf" value="<?php echo e(csrf_token()); ?>">

                    <div class="mb-3">
                        <label for="nome" class="form-label">Nome</label>
                        <input type="text" name="nome" id="nome" class="form-control" required autocomplete="off">
                        <div class="form-text text-muted">
                            Dica: espaços duplicados serão ajustados automaticamente.
                        </div>
                    </div>

                    <div class="d-flex justify-content-center gap-2 mt-4">
                        <a href="index.php" class="btn btn-secondary">Cancelar</a>
                        <button type="submit" class="btn btn-success" name="submit"><i class="bi bi-save" aria-hidden="true"></i> 
                        Cadastrar</button>
                    </div>

                    
                    
                </form>
            </div>
        </div>
    </div>

    <section class="admin-surface admin-category-list mt-4" aria-labelledby="categorias-ativas">
        <h2 id="categorias-ativas">Categorias ativas</h2>
        <?php $listedCategories = $categoria->categoriasList()->fetch_all(MYSQLI_ASSOC); ?>
        <?php if ($listedCategories): ?>
            <ul>
                <?php foreach ($listedCategories as $listedCategory): ?>
                    <li><?= e($listedCategory['nome']) ?></li>
                <?php endforeach; ?>
            </ul>
        <?php else: ?>
            <p class="mb-0">Nenhuma categoria ativa.</p>
        <?php endif; ?>
    </section>
</main>
</body>
</html>

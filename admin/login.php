<?php
require_once __DIR__ . '/inc/session.php';
include_once '../config/Database.php';
include_once '../class/Admin.php';

$database = new Database();
$db = $database->getConexao();
$admin = new Admin($db);

// 2. Verifique se já está logado e use exit() para parar a renderização
if ($admin->loggedIn()) {
    header("Location: index.php");
    exit(); 
}

$loginMessage = '';

// 3. Lógica de processamento do formulário
if (isset($_POST["login"])) {
    if (!empty($_POST["email"]) && !empty($_POST["password"])) {
        if (is_string($_POST["email"]) && is_string($_POST["password"]) && $admin->login($_POST["email"], $_POST["password"])) {
            header("Location: index.php");
            exit();
        } else {
            $loginMessage = 'Dados incorretos!';
        }
    } else {
        $loginMessage = 'Preencha todos os campos';
    }
}

$adminTitle = 'Entrar';
require __DIR__ . '/_header.php';
?>
<main class="admin-shell admin-login">
    <div class="admin-login-brand">
        <img src="../images/rango-logo.jpeg" width="88" height="88" alt="">
        <strong>Rangô Burger’s</strong>
    </div>
    <section class="admin-surface admin-login-panel" aria-labelledby="login-titulo">
        <h1 id="login-titulo">Entrar no painel</h1>
        <?php if ($loginMessage !== ''): ?>
            <p id="login-alert" class="alert alert-danger" role="alert"><?= htmlspecialchars($loginMessage, ENT_QUOTES, 'UTF-8') ?></p>
        <?php endif; ?>
        <form id="loginform" method="post">
            <label for="email">E-mail</label>
            <input type="email" class="form-control" id="email" name="email" autocomplete="username" required
                value="<?= htmlspecialchars(is_string($_POST['email'] ?? null) ? $_POST['email'] : '', ENT_QUOTES, 'UTF-8') ?>">
            <label for="password">Senha</label>
            <input type="password" class="form-control" id="password" name="password" autocomplete="current-password" required>
            <button type="submit" name="login" value="1" class="btn btn-primary">Entrar</button>
        </form>
        <a href="../index.php">Voltar ao cardápio</a>
    </section>
</main>
</body>
</html>

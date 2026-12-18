<?php
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
require_once __DIR__ . '/../config/Database.php';

$email = $argv[1] ?? '';
$name = trim($argv[2] ?? '');
$password = rtrim((string)stream_get_contents(STDIN), "\r\n");
if (!filter_var($email, FILTER_VALIDATE_EMAIL) || $name === '' || strlen($password) < 12) {
    fwrite(STDERR, "Informe e-mail, nome e uma senha com pelo menos 12 caracteres pela entrada padrão.\n");
    exit(1);
}
$db = (new Database())->getConexao();
$hash = password_hash($password, PASSWORD_DEFAULT);
$stmt = $db->prepare('INSERT INTO admin (nome, email, password) VALUES (?, ?, ?)');
$stmt->bind_param('sss', $name, $email, $hash);
$stmt->execute();
echo "Administrador cadastrado.\n";

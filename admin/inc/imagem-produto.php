<?php

function salvarImagemProduto(?array $arquivo): ?string
{
    $erro = $arquivo['error'] ?? UPLOAD_ERR_NO_FILE;
    if ($erro === UPLOAD_ERR_NO_FILE) {
        return null;
    }
    if ($erro !== UPLOAD_ERR_OK || $arquivo['size'] > 2 * 1024 * 1024) {
        throw new InvalidArgumentException('Envie uma imagem de até 2 MB.');
    }
    $arquivoTemporario = $arquivo['tmp_name'];
    $tipos = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'];
    if (!is_uploaded_file($arquivoTemporario)) {
        throw new InvalidArgumentException('Não foi possível receber a imagem.');
    }
    $tipo = (new finfo(FILEINFO_MIME_TYPE))->file($arquivoTemporario);
    if (!isset($tipos[$tipo]) || !@getimagesize($arquivoTemporario)) {
        throw new InvalidArgumentException('Escolha uma imagem JPG, PNG ou WEBP válida.');
    }
    $nome = bin2hex(random_bytes(16)) . '.' . $tipos[$tipo];
    if (!@move_uploaded_file($arquivoTemporario, __DIR__ . '/../../images/' . $nome)) {
        throw new RuntimeException('Não foi possível gravar a foto na pasta images.');
    }
    return $nome;
}

function descartarImagemProduto(?string $nome): void
{
    if ($nome !== null) {
        @unlink(__DIR__ . '/../../images/' . $nome);
    }
}

function fotoProdutoAdmin(?string $arquivo): string
{
    $nome = basename(trim($arquivo ?? ''));
    if ($nome === '' || $nome === 'brabo_bg.png' || !is_file(__DIR__ . '/../../images/' . $nome)) {
        return 'rango-logo.jpeg';
    }
    return $nome;
}

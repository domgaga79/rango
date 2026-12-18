<?php
if (session_status() === PHP_SESSION_NONE && PHP_SAPI !== 'cli') {
    session_start();
}

class Database
{
    public function getConexao(): mysqli
    {
        $connection = new mysqli(
            getenv('RANGO_DB_HOST') ?: 'localhost',
            getenv('RANGO_DB_USER') ?: 'SEU_USUARIO',
            getenv('RANGO_DB_PASSWORD') ?: 'SUA_SENHA',
            getenv('RANGO_DB_NAME') ?: 'SEU_BANCO',
            (int)(getenv('RANGO_DB_PORT') ?: 3306),
            getenv('RANGO_DB_SOCKET') ?: null
        );
        $connection->set_charset('utf8mb4');
        $connection->query("SET time_zone = '-03:00'");
        return $connection;
    }
}

<?php
declare(strict_types=1);

class Categoria
{
    private string $categoriasTable = 'categorias';
    private mysqli $con;

    public function __construct(mysqli $db)
    {
        $this->con = $db;
    }

    /**
     * Lista categorias ativas (status=1)
     * Retorna mysqli_result para você iterar com fetch_assoc()
     */
    public function categoriasList(): mysqli_result
    {
        $sql = "SELECT id, nome, status FROM {$this->categoriasTable} WHERE status = ? ORDER BY id ASC";
        $stmt = $this->con->prepare($sql);

        if (!$stmt) {
            throw new RuntimeException("Erro prepare categoriasList: " . $this->con->error);
        }

        $status = 1;
        $stmt->bind_param("i", $status);

        if (!$stmt->execute()) {
            $stmt->close();
            throw new RuntimeException("Erro execute categoriasList: " . $stmt->error);
        }

        $result = $stmt->get_result();
        $stmt->close();

        return $result;
    }

    /**
     * Retorna o nome da categoria pelo ID (ou '' se não existir)
     */
    public function nomeCategoria(int $id): string
    {
        $sql = "SELECT nome FROM {$this->categoriasTable} WHERE id = ? LIMIT 1";
        $stmt = $this->con->prepare($sql);

        if (!$stmt) {
            throw new RuntimeException("Erro prepare nomeCategoria: " . $this->con->error);
        }

        $stmt->bind_param("i", $id);

        if (!$stmt->execute()) {
            $stmt->close();
            throw new RuntimeException("Erro execute nomeCategoria: " . $stmt->error);
        }

        $result = $stmt->get_result();
        $item = $result ? $result->fetch_assoc() : null;

        $stmt->close();

        return $item['nome'] ?? '';
    }
}

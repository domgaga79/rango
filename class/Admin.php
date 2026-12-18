<?php
class Admin
{
	private $produtosTable = 'produtos';
	private $categoriasTable = 'categorias';
	
	private $con;
    public $item_name;
    public $item_idcategory;
    public $item_price;
    public $item_description;
    public $item_image;
    public $item_status;
    public $item_options;
    public $item_catName;
    public $item_catStatus;
	
	public function __construct($db) {
        $this->con = $db;
    }


    public function login(string $email, string $password): int
    {
        $stmt = $this->con->prepare("SELECT id, nome, email, password FROM admin WHERE email = ?");
        $stmt->bind_param("s", $email);
        $stmt->execute();
        $user = $stmt->get_result()->fetch_assoc();
        if (!$user || !password_verify($password, $user['password'])) {
            return 0;
        }
        session_regenerate_id(true);
        $_SESSION['admin'] = [
            'id' => (int)$user['id'],
            'nome' => $user['nome'],
            'email' => $user['email'],
            'ts' => time(),
        ];
        return 1;
    }

    public function loggedIn() {
        return !empty($_SESSION["admin"]["id"]) ? 1 : 0;
    }

    // --- CORREÇÃO DE SEGURANÇA (SQL INJECTION) ---
    public function updateProduto($id) {
        if ($this->item_name) {
            $stmt = $this->con->prepare("UPDATE " . $this->produtosTable . " SET name=?, id_categoria=?, price=?, description=?, images=?, status=?, option_groups=? WHERE id=?");
            
            $stmt->bind_param("sidssisi", 
                $this->item_name, 
                $this->item_idcategory, 
                $this->item_price, 
                $this->item_description, 
                $this->item_image, 
                $this->item_status,
                $this->item_options,
                $id
            );
            return $stmt->execute();
        }
        return false;
    }

    public function deleteCategoria($id) {
        $stmt = $this->con->prepare("DELETE FROM " . $this->categoriasTable . " WHERE id = ?");
        $stmt->bind_param("i", $id);
        return $stmt->execute();
    }

    public function deleteProduto($id) {
        $stmt = $this->con->prepare("DELETE FROM " . $this->produtosTable . " WHERE id = ?");
        $stmt->bind_param("i", $id);
        return $stmt->execute();
    }



	public function insertProduto()	{
		if ($this->item_name) {
			$stmt = $this->con->prepare("
			INSERT INTO " . $this->produtosTable . "(`name`, `id_categoria`, `price`, `description`, `images`, `status`, `option_groups`)
			VALUES(?,?,?,?,?,?,?)");
			$this->item_name = htmlspecialchars(strip_tags($this->item_name));
			$this->item_idcategory = htmlspecialchars(strip_tags($this->item_idcategory));
			$this->item_price = htmlspecialchars(strip_tags($this->item_price));
			$this->item_description = htmlspecialchars(strip_tags($this->item_description));
			$this->item_status = htmlspecialchars(strip_tags($this->item_status));
			$stmt->bind_param(
				"sidssis",
				$this->item_name,
				$this->item_idcategory,
				$this->item_price,
				$this->item_description,
				$this->item_image,
				$this->item_status,
				$this->item_options
			);
			if ($stmt->execute()) {
				return true;
			}
		}
	}

	
	
	public function allProdutos() {		
		$stmt = $this->con->prepare("SELECT id, name, id_categoria, price, description, images, status FROM ".$this->produtosTable. " order by id_categoria, name ASC");				
		$stmt->execute();			
		$result = $stmt->get_result();		
		return $result;	
	}

	public function buscarProduto($id) {		
		$stmt = $this->con->prepare("SELECT * FROM ".$this->produtosTable. " WHERE id = ".$id);				
		$stmt->execute();			
		$result = $stmt->get_result();	
		return $result->fetch_assoc();	
	}

	public function insertCategoria() {
		if ($this->item_catName) {
			$stmt = $this->con->prepare("
			INSERT INTO " . $this->categoriasTable . "(`nome`, `status`)
			VALUES(?,?)");
			$this->item_catName = htmlspecialchars(strip_tags($this->item_catName));
			$this->item_catStatus = htmlspecialchars(strip_tags($this->item_catStatus));
			$stmt->bind_param("si", $this->item_catName, $this->item_catStatus);
			if ($stmt->execute()) {
				return true;
			}
		}
	}
	
}

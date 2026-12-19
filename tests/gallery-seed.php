<?php
require __DIR__.'/../config/Database.php';
if (getenv('GITHUB_ACTIONS') !== 'true' || getenv('RANGO_DB_NAME') !== 'rango_gallery' || getenv('RANGO_DB_HOST') !== '127.0.0.1') {
    throw new RuntimeException('Somente banco descartável de CI.');
}
$db=(new Database())->getConexao();
$db->query("INSERT INTO categorias (id,nome,imagem,status) VALUES (1,'Hambúrgueres','',1),(2,'Acompanhamentos','',1),(3,'Bebidas','',1)");
$db->query("INSERT INTO produtos (id,name,id_categoria,price,description,images,status) VALUES
(1,'Burger Clássico',1,23.90,'Pão, carne artesanal, queijo e salada','rango-ilustrativa-burger.jpg',1),
(2,'Burger Bacon',1,29.90,'Carne, bacon crocante e molho da casa','rango-ilustrativa-bacon.jpg',1),
(3,'Burger Frango',1,24.90,'Frango, queijo e salada','rango-ilustrativa-frango.jpg',1),
(4,'Batata Frita',2,14.00,'Porção crocante','rango-ilustrativa-palito.jpg',1),
(5,'Suco Natural',3,9.00,'Suco de fruta','rango-ilustrativa-suco.png',1),
(6,'Burger Prime',1,34.90,'Carne artesanal e queijo','rango-ilustrativa-prime.jpg',1)");
$options=json_encode([['title'=>'Adicionais','min'=>0,'max'=>2,'options'=>[['name'=>'Queijo extra','cents'=>400],['name'=>'Bacon','cents'=>500]]]],JSON_THROW_ON_ERROR);
$stmt=$db->prepare('UPDATE produtos SET option_groups=? WHERE id=1');
$stmt->bind_param('s',$options);
$stmt->execute();
$hash=password_hash('Senha-exclusiva-CI-123!',PASSWORD_DEFAULT);
$stmt=$db->prepare("INSERT INTO admin (nome,email,password) VALUES ('Administrador demo','admin@example.test',?)");
$stmt->bind_param('s',$hash);
$stmt->execute();
$db->query("INSERT INTO forma_pgto (id,opcao) VALUES (1,'Pix'),(2,'Cartão')");
for($i=0;$i<7;$i++){
    $order=101+$i;
    $date=$i<3?'NOW()':"NOW() - INTERVAL ".($i-2)." DAY";
    $db->query("INSERT INTO pedidosvendas (item_id,name,price,quantity,cliente_nome,cliente_contato,cliente_endereco,cliente_opc_pgt,observacao,order_date,order_id,delivery_fee) VALUES (1,'Burger Clássico',23.90,2,'Cliente Demo $order','00000000000','Endereço fictício',1,'Sem cebola',$date,$order,6),(4,'Batata Frita',14,1,'Cliente Demo $order','00000000000','Endereço fictício',1,'',$date,$order,6)");
    $db->query("INSERT INTO pedidos_status (order_id,status) VALUES ($order,".($i<3?0:1).")");
}

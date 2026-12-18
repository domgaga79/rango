<?php
class Pedido
{
    public function __construct(private mysqli $connection) {}

    public function insert(array $order, array $items): void
    {
        $stmt = $this->connection->prepare(
            'INSERT INTO pedidosvendas
             (order_id, cliente_nome, cliente_endereco, cliente_contato, cliente_opc_pgt,
              delivery_fee, order_troco, observacao, item_id, name, price, quantity)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $this->connection->begin_transaction();
        try {
            $reservation = $this->connection->prepare('INSERT INTO numeros_pedidos (order_id) VALUES (?)');
            $reservation->bind_param('i', $order['id']);
            $reservation->execute();
            foreach ($items as $line) {
                $stmt->bind_param(
                    'isssiddsisdi',
                    $order['id'], $order['name'], $order['address'], $order['phone'],
                    $order['payment'], $order['delivery'], $order['change'], $order['note'],
                    $line['item_id'], $line['item_name'], $line['item_price'], $line['item_quantity']
                );
                $stmt->execute();
            }
            $this->connection->commit();
        } catch (Throwable $failure) {
            $this->connection->rollback();
            throw $failure;
        }
    }
}

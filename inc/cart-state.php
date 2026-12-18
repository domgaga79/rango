<?php

function cartLineTotalCents(array $item): int
{
    return (int) round((float) $item['item_price'] * 100) * (int) $item['item_quantity'];
}

function catalogCartState(array $cart): array
{
    $count = 0;
    $subtotalCents = 0;
    $lines = [];

    foreach ($cart as $key => $item) {
        $quantity = (int)$item['item_quantity'];
        $totalCents = cartLineTotalCents($item);
        $count += $quantity;
        $subtotalCents += $totalCents;
        $lines[] = [
            'key' => (int) $key,
            'signature' => cartLineSignature($item),
            'name' => $item['item_name'],
            'quantity' => $quantity,
            'totalCents' => $totalCents,
        ];
    }

    return [
        'count' => $count,
        'subtotalCents' => $subtotalCents,
        'lines' => $lines,
    ];
}

function cartLineSignature(array $item): string
{
    return hash('sha256', (int)$item['item_id'] . '\n'
        . (int)round((float)$item['item_price'] * 100) . '\n' . $item['item_name']);
}

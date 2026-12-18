<?php
require_once __DIR__ . '/config/Database.php';
require_once __DIR__ . '/class/OpcoesProduto.php';
require_once __DIR__ . '/inc/cart-state.php';

function respondToCatalog(bool $wantsJson, string $message, string $location, int $status = 200): void
{
    if ($wantsJson) {
        http_response_code($status);
        header('Content-Type: application/json; charset=UTF-8');
        header('Cache-Control: no-store');
        $response = ['message' => $message];
        if ($status === 200) {
            $response += catalogCartState($_SESSION['cart'] ?? []);
        }
        echo json_encode($response, JSON_UNESCAPED_UNICODE | JSON_INVALID_UTF8_SUBSTITUTE);
    } else {
        $_SESSION['catalog_notice'] = $message;
        header('Location: ' . $location, true, 303);
    }
    exit;
}

$type = (int)($_POST['type'] ?? 0);
if ($type === 6) {
    $wantsJson = stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false;
    if (!isset($_SESSION['catalog_token']) || !is_string($_POST['token'] ?? null)
        || !hash_equals($_SESSION['catalog_token'], $_POST['token'])) {
        if ($wantsJson) {
            respondToCatalog(true, 'Abra o cardápio novamente para adicionar o produto.', 'index.php', 403);
        }
        http_response_code(403);
        exit('Abra o cardápio novamente para adicionar o produto.');
    }

    try {
        $id = filter_var($_POST['item_id'] ?? null, FILTER_VALIDATE_INT);
        $quantity = filter_var($_POST['quantity'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 99]]);
        if (!$id || !$quantity) {
            throw new InvalidArgumentException('Confira o produto e a quantidade.');
        }
        $db = (new Database())->getConexao();
        $stmt = $db->prepare('SELECT p.* FROM produtos p JOIN categorias c ON c.id = p.id_categoria WHERE p.id = ? AND p.status = 1 AND c.status = 1');
        $stmt->bind_param('i', $id);
        $stmt->execute();
        $product = $stmt->get_result()->fetch_assoc();
        if (!$product) {
            throw new InvalidArgumentException('Esse produto está indisponível.');
        }

        $groups = opcoesProduto($product);
        if (isset($product['option_groups']) && ($_POST['option_revision'] ?? '') !== hash('sha256', json_encode($groups))) {
            throw new InvalidArgumentException('As opções do produto mudaram. Escolha novamente.');
        }
        $selected = $_POST['options'] ?? [];
        if (!is_array($selected) || array_diff_key($selected, $groups)) {
            throw new InvalidArgumentException('Confira as opções selecionadas.');
        }
        $baseCents = (int)round((float)$product['price'] * 100);
        $extrasCents = 0;
        $labels = [];
        foreach ($groups as $key => $group) {
            $choices = $selected[$key] ?? [];
            if (!is_array($choices) || count($choices) < $group['min'] || count($choices) > $group['max']
                || count(array_filter($choices, 'is_string')) !== count($choices) || count(array_unique($choices)) !== count($choices)) {
                throw new InvalidArgumentException('Confira a quantidade de opções em ' . $group['title'] . '.');
            }
            sort($choices, SORT_NUMERIC);
            foreach ($choices as $choice) {
                if (!isset($group['options'][$choice])) {
                    throw new InvalidArgumentException('Uma das opções está indisponível.');
                }
                $option = $group['options'][$choice];
                $labels[] = $option['name'];
                $extrasCents += $option['cents'];
            }
        }

        $cents = $baseCents + $extrasCents;
        $name = $product['name'] . ($labels ? ' + ' . implode(', ', $labels) : '');
        $image = basename(trim((string)($product['images'] ?? '')));
        $categoryLocation = 'index.php#categoria-' . (int)$product['id_categoria'];
        $_SESSION['cart'] ??= [];
        foreach ($_SESSION['cart'] as &$line) {
            if ((int)$line['item_id'] === $id && $line['item_name'] === $name && (int)round((float)$line['item_price'] * 100) === $cents) {
                if ($line['item_quantity'] + $quantity > 99) {
                    throw new InvalidArgumentException('O limite é de 99 unidades por item.');
                }
                $line['item_quantity'] += $quantity;
                $line['item_title'] = $product['name'];
                $line['item_options'] = $labels;
                $line['item_addons_cents'] = $extrasCents;
                $line['item_image'] = $image;
                unset($line);
                respondToCatalog($wantsJson, 'Carrinho atualizado.', $categoryLocation);
            }
        }
        unset($line);
        $_SESSION['cart'][] = [
            'food_id' => $id,
            'item_id' => $id,
            'item_name' => $name,
            'item_price' => $cents / 100,
            'item_quantity' => $quantity,
            'item_category' => (int)$product['id_categoria'],
            'item_title' => $product['name'],
            'item_options' => $labels,
            'item_addons_cents' => $extrasCents,
            'item_image' => $image,
        ];
        respondToCatalog($wantsJson, 'Produto adicionado ao carrinho.', $categoryLocation);
    } catch (InvalidArgumentException $error) {
        respondToCatalog($wantsJson, $error->getMessage(), 'index.php', 422);
    }
}

if (in_array($type, [7, 8], true)) {
    $catalogRemoval = $type === 8 && ($_POST['source'] ?? '') === 'catalog'
        && ($_POST['action'] ?? '') === 'delete';
    $wantsJson = $catalogRemoval && stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'application/json') !== false;
    $location = $catalogRemoval ? 'index.php#carrinho-cardapio' : 'cart.php';
    if (!isset($_SESSION['catalog_token']) || !is_string($_POST['token'] ?? null)
        || !hash_equals($_SESSION['catalog_token'], $_POST['token'])) {
        if ($catalogRemoval) {
            respondToCatalog($wantsJson, 'Recarregue o cardápio e tente novamente.', $location, 403);
        }
        http_response_code(403);
        exit('Abra o carrinho novamente.');
    }
    if ($type === 7 && ($_POST['action'] ?? '') === 'empty') {
        unset($_SESSION['cart']);
    }
    if ($type === 8) {
        $key = filter_var($_POST['cart_key'] ?? null, FILTER_VALIDATE_INT);
        $action = $_POST['action'] ?? '';
        $signature = $_POST['line_signature'] ?? null;
        $matchesLine = $key !== false && isset($_SESSION['cart'][$key])
            && (($signature === null && !$catalogRemoval) || (is_string($signature)
                && hash_equals(cartLineSignature($_SESSION['cart'][$key]), $signature)));
        if ($matchesLine) {
            if ($action === 'delete') {
                unset($_SESSION['cart'][$key]);
            } elseif ($action === 'increase' || $action === 'decrease') {
                $quantity = (int)$_SESSION['cart'][$key]['item_quantity'];
                $change = $action === 'increase' ? 1 : -1;
                $_SESSION['cart'][$key]['item_quantity'] = min(99, max(1, $quantity + $change));
                $location .= '#item-carrinho-' . $key;
            }
        }
        if ($catalogRemoval) {
            // Devolve o estado atual também quando a linha já saiu em outra aba.
            respondToCatalog($wantsJson, $matchesLine ? 'Item removido do carrinho.' : 'O carrinho já foi atualizado.', $location);
        }
    }
    header('Location: ' . $location, true, 303);
    exit;
}

header('Content-Type: application/json; charset=UTF-8');
switch ($type) {
    case 9:
        echo json_encode(['count' => count($_SESSION['cart'] ?? [])]);
        break;
    default:
        http_response_code(400);
        echo json_encode(['status' => 400]);
}

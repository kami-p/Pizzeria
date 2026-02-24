<?php
session_start();
header('Content-Type: application/json; charset=utf-8');

$data   = json_decode(file_get_contents('php://input'), true) ?? [];
$action = $data['action'] ?? '';

if (!isset($_SESSION['cart'])) $_SESSION['cart'] = [];

function cartResp(array $payload): void {
    echo json_encode($payload);
    exit;
}

function cartState(): array {
    return ['ok' => true, 'cart' => $_SESSION['cart']];
}

// -- GET -----------------------------------------------------------------------
if ($action === 'get') {
    cartResp(cartState());
}

// -- ADD -----------------------------------------------------------------------
if ($action === 'add') {
    $item = $data['item'] ?? null;
    if (!$item || empty($item['id'])) cartResp(['ok' => false, 'message' => 'Item invalide.']);

    $id = (int) $item['id'];
    $found = false;
    foreach ($_SESSION['cart'] as &$row) {
        if ((int)$row['id'] === $id) {
            $row['quantity'] += 1;
            $found = true;
            break;
        }
    }
    unset($row);
    if (!$found) {
        $_SESSION['cart'][] = [
            'id'            => $id,
            'name'          => htmlspecialchars($item['name'] ?? ''),
            'price'         => (float) ($item['price'] ?? 0),
            'category'      => $item['category'] ?? '',
            'categoryLabel' => $item['categoryLabel'] ?? '',
            'description'   => $item['description'] ?? '',
            'image'         => $item['image'] ?? '',
            'quantity'      => 1,
        ];
    }
    cartResp(cartState());
}

// -- UPDATE QUANTITY -----------------------------------------------------------
if ($action === 'update') {
    $id     = (int) ($data['id']     ?? 0);
    $change = (int) ($data['change'] ?? 0);

    foreach ($_SESSION['cart'] as $k => &$row) {
        if ((int)$row['id'] === $id) {
            $row['quantity'] += $change;
            if ($row['quantity'] <= 0) array_splice($_SESSION['cart'], $k, 1);
            break;
        }
    }
    unset($row);
    cartResp(cartState());
}

// -- REMOVE --------------------------------------------------------------------
if ($action === 'remove') {
    $id = (int) ($data['id'] ?? 0);
    $_SESSION['cart'] = array_values(array_filter($_SESSION['cart'], fn($r) => (int)$r['id'] !== $id));
    cartResp(cartState());
}

// -- CLEAR ---------------------------------------------------------------------
if ($action === 'clear') {
    $_SESSION['cart'] = [];
    cartResp(cartState());
}

cartResp(['ok' => false, 'message' => 'Action inconnue.']);

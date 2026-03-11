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

// -- REORDER -------------------------------------------------------------------
if ($action === 'reorder') {
    $orderId = (int) ($data['id_commande'] ?? 0);
    if (!$orderId) cartResp(['ok' => false, 'error' => 'ID commande invalide.']);
    
    // Get DB connection
    require_once __DIR__ . '/../db_config.php';
    
    try {
        // Fetch order lines
        $stmt = $pdo->prepare("
            SELECT lc.id_pizza, lc.id_boisson, lc.quantite, lc.prix_unitaire
            FROM ligne_commande lc
            WHERE lc.id_commande = ?
        ");
        $stmt->execute([$orderId]);
        $lines = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        if (empty($lines)) cartResp(['ok' => false, 'error' => 'Commande vide ou introuvable.']);
        
        // Add each item to cart
        foreach ($lines as $line) {
            $itemData = null;
            
            if ($line['id_pizza']) {
                // Fetch pizza details
                $pizzaStmt = $pdo->prepare("SELECT id_pizza, nom_pizza, prix_pizza, description, image_pizza FROM pizza WHERE id_pizza = ?");
                $pizzaStmt->execute([$line['id_pizza']]);
                $pizza = $pizzaStmt->fetch(PDO::FETCH_ASSOC);
                
                if ($pizza) {
                    $itemData = [
                        'id'            => (int) $pizza['id_pizza'],
                        'name'          => htmlspecialchars($pizza['nom_pizza']),
                        'price'         => (float) $pizza['prix_pizza'],
                        'category'      => 'pizza',
                        'categoryLabel' => 'PIZZA',
                        'description'   => $pizza['description'] ?? '',
                        'image'         => $pizza['image_pizza'] ?? '',
                        'quantity'      => (int) $line['quantite'],
                    ];
                }
            } elseif ($line['id_boisson']) {
                // Fetch boisson details
                $boissonStmt = $pdo->prepare("SELECT id_boisson, nom_boisson, prix_boisson, image_boisson FROM boisson WHERE id_boisson = ?");
                $boissonStmt->execute([$line['id_boisson']]);
                $boisson = $boissonStmt->fetch(PDO::FETCH_ASSOC);
                
                if ($boisson) {
                    $itemData = [
                        'id'            => (int) $boisson['id_boisson'],
                        'name'          => htmlspecialchars($boisson['nom_boisson']),
                        'price'         => (float) $boisson['prix_boisson'],
                        'category'      => 'boissons',
                        'categoryLabel' => 'BOISSON',
                        'description'   => $boisson['nom_boisson'],
                        'image'         => $boisson['image_boisson'] ?? '',
                        'quantity'      => (int) $line['quantite'],
                    ];
                }
            }
            
            // Add to cart if item found
            if ($itemData) {
                $id = $itemData['id'];
                $found = false;
                
                foreach ($_SESSION['cart'] as &$row) {
                    if ((int)$row['id'] === $id && $row['category'] === $itemData['category']) {
                        $row['quantity'] += $itemData['quantity'];
                        $found = true;
                        break;
                    }
                }
                unset($row);
                
                if (!$found) {
                    $_SESSION['cart'][] = $itemData;
                }
            }
        }
        
        cartResp(cartState());
        
    } catch (Exception $e) {
        cartResp(['ok' => false, 'error' => 'Erreur lors de la récupération de la commande.']);
    }
}

cartResp(['ok' => false, 'message' => 'Action inconnue.']);

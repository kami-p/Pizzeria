<?php
session_start();
require __DIR__ . '/../db_config.php';

// Auth guard
if (empty($_SESSION['user_id'])) {
    // For JSON API calls return error instead of redirect
    if (($_GET['action'] ?? '') === 'checkout') {
        header('Content-Type: application/json');
        echo json_encode(['ok' => false, 'error' => 'Non connecté']);
        exit;
    }
    header('Location: ../indexe.php');
    exit;
}

// ── CHECKOUT ACTION (called via fetch from pizza-final2.php) ─────────────────
if (($_GET['action'] ?? '') === 'checkout' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');

    $userId  = (int) $_SESSION['user_id'];
    $cart    = $_SESSION['cart'] ?? [];
    $input   = json_decode(file_get_contents('php://input'), true);
    $methode = in_array($input['methode'] ?? '', ['cash','carte','paypal']) ? $input['methode'] : 'cash';

    if (empty($cart)) {
        echo json_encode(['ok' => false, 'error' => 'Panier vide']);
        exit;
    }

    $total = 0;
    foreach ($cart as $item) {
        $total += (float)($item['price'] ?? 0) * (int)($item['quantity'] ?? 1);
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare('
            INSERT INTO commande (id_client, date_commande, statut_commande, total)
            VALUES (?, NOW(), \'en_attente\', ?)
        ');
        $stmt->execute([$userId, $total]);
        $orderId = (int) $pdo->lastInsertId();

        $lineStmt = $pdo->prepare('
            INSERT INTO ligne_commande (id_commande, id_pizza, id_boisson, quantite, prix_unitaire)
            VALUES (?, ?, ?, ?, ?)
        ');

        foreach ($cart as $item) {
            $itemId    = (int)   ($item['id']       ?? 0);
            $qty       = (int)   ($item['quantity'] ?? 1);
            $price     = (float) ($item['price']    ?? 0);
            $category  = $item['category'] ?? '';
            $idPizza   = $category === 'boissons' ? null : $itemId;
            $idBoisson = $category === 'boissons' ? $itemId : null;
            $lineStmt->execute([$orderId, $idPizza, $idBoisson, $qty, $price]);
        }

        // Insert payment record
        $pdo->prepare('
            INSERT INTO paiement (id_commande, date_paiement, montant, methode)
            VALUES (?, NOW(), ?, ?)
        ')->execute([$orderId, $total, $methode]);

        $pdo->commit();
        $_SESSION['cart'] = [];
        echo json_encode(['ok' => true, 'id_commande' => $orderId, 'total' => $total, 'methode' => $methode]);

    } catch (Throwable $e) {
        $pdo->rollBack();
        echo json_encode(['ok' => false, 'error' => 'Erreur serveur: ' . $e->getMessage()]);
    }
    exit;
}

// ── CANCEL ORDER ACTION ───────────────────────────────────────────────────────
if (($_GET['action'] ?? '') === 'cancel_order' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');

    $userId  = (int) $_SESSION['user_id'];
    $input   = json_decode(file_get_contents('php://input'), true);
    $orderId = (int) ($input['id_commande'] ?? 0);

    if (!$orderId) {
        echo json_encode(['ok' => false, 'error' => 'Commande invalide']);
        exit;
    }

    // Only allow cancellation of own orders that are still en_attente
    $stmt = $pdo->prepare('
        UPDATE commande
        SET statut_commande = \'annulee\'
        WHERE id_commande = ? AND id_client = ? AND statut_commande = \'en_attente\'
    ');
    $stmt->execute([$orderId, $userId]);

    if ($stmt->rowCount() > 0) {
        echo json_encode(['ok' => true]);
    } else {
        echo json_encode(['ok' => false, 'error' => 'Impossible d\'annuler cette commande']);
    }
    exit;
}

// ── CLEAR HISTORY ACTION ─────────────────────────────────────────────────────
if (($_GET['action'] ?? '') === 'clear_history' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    header('Content-Type: application/json');
    $userId = (int) $_SESSION['user_id'];
    // Only delete finalized orders (livree or annulee) — never active ones
    $stmt = $pdo->prepare('
        DELETE FROM commande
        WHERE id_client = ?
          AND statut_commande IN (\'livree\', \'annulee\')
    ');
    $stmt->execute([$userId]);
    echo json_encode(['ok' => true, 'deleted' => $stmt->rowCount()]);
    exit;
}

$userId   = (int)  $_SESSION['user_id'];
$userName = $_SESSION['user_name']  ?? '';
$userPhoto= $_SESSION['user_photo'] ?? null;

// ── Auto-advance: en_attente → en_livraison after 3 minutes ─────────────────
$pdo->prepare('
    UPDATE commande
    SET statut_commande = \'en_livraison\'
    WHERE id_client = ?
      AND statut_commande = \'en_attente\'
      AND date_commande <= DATE_SUB(NOW(), INTERVAL 3 MINUTE)
')->execute([$userId]);

// ── Auto-advance: en_livraison → livree after 3 more minutes (6 min total) ──
$pdo->prepare('
    UPDATE commande
    SET statut_commande = \'livree\'
    WHERE id_client = ?
      AND statut_commande = \'en_livraison\'
      AND date_commande <= DATE_SUB(NOW(), INTERVAL 6 MINUTE)
')->execute([$userId]);

// ── Fetch full client row ────────────────────────────────────────────────────
$stmt = $pdo->prepare('SELECT nom, prenom, email, telephone, adresse, photo FROM client WHERE id_client = ?');
$stmt->execute([$userId]);
$client = $stmt->fetch();

// ── Fetch orders ─────────────────────────────────────────────────────────────
$orders = $pdo->prepare('
    SELECT
        c.id_commande,
        c.date_commande,
        c.statut_commande,
        c.total,
        l.statut_livraison,
        l.adresse_livraison,
        l.date_livraison
    FROM commande c
    LEFT JOIN livraison l ON l.id_commande = c.id_commande
    WHERE c.id_client = ?
    ORDER BY c.date_commande DESC
');
$orders->execute([$userId]);
$orderList = $orders->fetchAll();

// ── For each order, fetch its lines ─────────────────────────────────────────
$orderDetails = [];
foreach ($orderList as $order) {
    $lines = $pdo->prepare('
        SELECT
            lc.quantite,
            lc.prix_unitaire,
            COALESCE(p.nom_pizza, b.nom_boisson) AS nom_produit
        FROM ligne_commande lc
        LEFT JOIN pizza   p ON p.id_pizza   = lc.id_pizza
        LEFT JOIN boisson b ON b.id_boisson = lc.id_boisson
        WHERE lc.id_commande = ?
    ');
    $lines->execute([$order['id_commande']]);
    $orderDetails[$order['id_commande']] = $lines->fetchAll();
}

$flash = '';
// ── Handle profile update form (POST) ────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $newPrenom = trim($_POST['prenom'] ?? '');
    $newNom    = trim($_POST['nom']    ?? '');
    $newTel    = trim($_POST['telephone'] ?? '');
    $newAdr    = trim($_POST['adresse']   ?? '');
    $newPhoto  = $client['photo'];

    if ($newPrenom && $newNom) {
        // Handle photo upload
        if (!empty($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
            $allowed = ['image/jpeg','image/jpg','image/png','image/gif','image/webp'];
            $mime    = mime_content_type($_FILES['photo']['tmp_name']);
            if (in_array($mime, $allowed) && $_FILES['photo']['size'] <= 2*1024*1024) {
                // Delete old photo if exists
                if ($newPhoto && file_exists(__DIR__ . '/../' . $newPhoto)) {
                    @unlink(__DIR__ . '/../' . $newPhoto);
                }
                $ext      = pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION);
                $filename = 'u_' . uniqid() . '.' . strtolower($ext);
                $dir      = __DIR__ . '/../uploads/';
                if (!is_dir($dir)) mkdir($dir, 0755, true);
                if (move_uploaded_file($_FILES['photo']['tmp_name'], $dir . $filename)) {
                    $newPhoto = 'uploads/' . $filename;
                }
            }
        }

        $upd = $pdo->prepare('UPDATE client SET prenom=?, nom=?, telephone=?, adresse=?, photo=? WHERE id_client=?');
        $upd->execute([$newPrenom, $newNom, $newTel, $newAdr, $newPhoto, $userId]);

        $_SESSION['user_name']  = $newPrenom . ' ' . $newNom;
        $_SESSION['user_photo'] = $newPhoto;

        // Refresh client data
        $client['prenom']    = $newPrenom;
        $client['nom']       = $newNom;
        $client['telephone'] = $newTel;
        $client['adresse']   = $newAdr;
        $client['photo']     = $newPhoto;
        $userName  = $_SESSION['user_name'];
        $userPhoto = $newPhoto;
        $flash = 'success';
    } else {
        $flash = 'error';
    }
}

// ── Status helpers ────────────────────────────────────────────────────────────
function statusLabel(string $s): array {
    return match($s) {
        'en_attente'   => ['label' => 'En attente',    'color' => '#f59e0b', 'icon' => '⏳'],
        'en_livraison' => ['label' => 'En livraison',  'color' => '#8b5cf6', 'icon' => '🛵'],
        'confirmee'    => ['label' => 'Confirmée',     'color' => '#3b82f6', 'icon' => '✅'],
        'en_cours'     => ['label' => 'En cours',      'color' => '#3b82f6', 'icon' => '🍕'],
        'livree'       => ['label' => 'Livrée',        'color' => '#10b981', 'icon' => '✅'],
        'annulee'      => ['label' => 'Annulée',       'color' => '#ef4444', 'icon' => '❌'],
        default        => ['label' => ucfirst($s),     'color' => '#6b7280', 'icon' => '📦'],
    };
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Mon Profil — Pizza House</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
<style>
    :root { --red:#E31837; --dark:#1E1E1E; --light:#FAFAFA; }
    *, *::before, *::after { margin:0; padding:0; box-sizing:border-box; }
    body { font-family:'Poppins',sans-serif; background:#f5f5f5; color:var(--dark); min-height:100vh; }

    /* ── NAV ── */
    .top-nav {
        background:#fff;
        padding:.9rem 2rem;
        display:flex; align-items:center; justify-content:space-between;
        box-shadow:0 2px 12px rgba(0,0,0,.08);
        position:sticky; top:0; z-index:100;
    }
    .top-nav .brand { font-size:1.2rem; font-weight:900; color:var(--red); text-decoration:none; display:flex; align-items:center; gap:.4rem; }
    .top-nav .back-btn {
        display:flex; align-items:center; gap:.4rem;
        text-decoration:none; color:#666; font-size:.9rem; font-weight:500;
        padding:.45rem .9rem; border-radius:20px; border:1.5px solid #ddd; transition:all .2s;
    }
    .top-nav .back-btn:hover { border-color:var(--red); color:var(--red); }

    /* ── LAYOUT ── */
    .container { max-width:1000px; margin:2.5rem auto; padding:0 1.2rem; display:grid; grid-template-columns:300px 1fr; gap:1.5rem; }
    @media(max-width:740px) { .container { grid-template-columns:1fr; } }

    /* ── CARD ── */
    .card { background:#fff; border-radius:20px; box-shadow:0 4px 20px rgba(0,0,0,.07); overflow:hidden; }

    /* ── PROFILE CARD ── */
    .profile-header {
        background:linear-gradient(135deg,var(--red),#c01020);
        padding:2rem 1.5rem; text-align:center;
    }
    .profile-avatar-wrap { position:relative; display:inline-block; }
    .profile-avatar {
        width:100px; height:100px; border-radius:50%; object-fit:cover;
        border:3px solid rgba(255,255,255,.5); display:block;
    }
    .profile-avatar-placeholder {
        width:100px; height:100px; border-radius:50%;
        background:rgba(255,255,255,.15); border:3px solid rgba(255,255,255,.4);
        display:flex; align-items:center; justify-content:center; font-size:2.8rem;
    }
    .profile-name { color:#fff; font-size:1.1rem; font-weight:700; margin-top:.8rem; }
    .profile-email { color:rgba(255,255,255,.75); font-size:.82rem; margin-top:.2rem; }

    .profile-body { padding:1.5rem; }
    .profile-body h3 { font-size:.95rem; font-weight:700; color:var(--dark); margin-bottom:1rem; padding-bottom:.5rem; border-bottom:2px solid #f0f0f0; }

    .form-group { margin-bottom:1rem; }
    .form-group label { display:block; font-size:.78rem; font-weight:600; color:#666; margin-bottom:.35rem; text-transform:uppercase; letter-spacing:.04em; }
    .form-group input {
        width:100%; padding:.6rem .9rem; border:1.5px solid #e5e5e5; border-radius:10px;
        font-family:'Poppins',sans-serif; font-size:.9rem; color:var(--dark); outline:none;
        transition:border-color .2s;
    }
    .form-group input:focus { border-color:var(--red); }

    /* avatar picker in form */
    .form-avatar-row { display:flex; align-items:center; gap:1rem; margin-bottom:1rem; }
    .form-avatar-preview {
        width:64px; height:64px; border-radius:50%; object-fit:cover;
        border:2.5px dashed #ddd; cursor:pointer;
        display:flex; align-items:center; justify-content:center;
        overflow:hidden; flex-shrink:0; transition:border-color .2s;
    }
    .form-avatar-preview:hover { border-color:var(--red); }
    .form-avatar-preview img { width:100%; height:100%; object-fit:cover; display:none; }
    .form-avatar-hint { font-size:.78rem; color:#aaa; }
    .form-avatar-change { font-size:.8rem; color:var(--red); cursor:pointer; font-weight:600; }

    .save-btn {
        width:100%; padding:.75rem; background:var(--red); color:#fff; border:none;
        border-radius:12px; font-family:'Poppins',sans-serif; font-size:.95rem; font-weight:700;
        cursor:pointer; transition:background .2s;
    }
    .save-btn:hover { background:#c01020; }

    .flash { padding:.7rem 1rem; border-radius:10px; font-size:.85rem; font-weight:500; margin-bottom:1rem; }
    .flash.success { background:#ecfdf5; color:#065f46; border:1px solid #a7f3d0; }
    .flash.error   { background:#fef2f2; color:#991b1b; border:1px solid #fca5a5; }

    /* ── ORDERS ── */
    .orders-panel { display:flex; flex-direction:column; gap:1rem; }
    .orders-header { padding:1.4rem 1.5rem 0; display:flex; align-items:flex-start; justify-content:space-between; }
    .orders-header-left h2 { font-size:1.1rem; font-weight:800; }
    .orders-header-left p  { font-size:.82rem; color:#999; margin-top:.2rem; }
    .clear-history-btn {
        display:inline-flex; align-items:center; gap:.3rem; flex-shrink:0; margin-top:.15rem;
        padding:.32rem .75rem; border-radius:20px; font-size:.76rem; font-weight:600;
        border:1.5px solid #d1d5db; color:#9ca3af; background:transparent;
        cursor:pointer; transition:all .18s; font-family:'Poppins',sans-serif;
    }
    .clear-history-btn:hover { border-color:#ef4444; color:#ef4444; }
    .clear-history-btn:disabled { opacity:.4; cursor:not-allowed; }

    .order-card { margin:0 1rem 1rem; border:1.5px solid #f0f0f0; border-radius:14px; overflow:hidden; transition:box-shadow .2s; }
    .order-card:hover { box-shadow:0 4px 16px rgba(0,0,0,.08); }
    .order-card-head {
        display:flex; justify-content:space-between; align-items:center;
        padding:.85rem 1.1rem; background:#fafafa; cursor:pointer; user-select:none;
    }
    .order-meta { display:flex; flex-direction:column; gap:.15rem; }
    .order-id   { font-weight:700; font-size:.92rem; }
    .order-date { font-size:.77rem; color:#aaa; }
    .order-status-pill {
        display:inline-flex; align-items:center; gap:.3rem;
        padding:.3rem .75rem; border-radius:20px; font-size:.78rem; font-weight:600; color:#fff;
    }
    .order-right { display:flex; align-items:center; gap:.8rem; }
    .order-total { font-weight:800; font-size:.95rem; color:var(--red); }
    .order-chevron { color:#bbb; font-size:.8rem; transition:transform .25s; }
    .order-card.open .order-chevron { transform:rotate(180deg); }
    .cancel-btn {
        display:inline-flex; align-items:center; gap:.3rem;
        padding:.28rem .7rem; border-radius:20px; font-size:.76rem; font-weight:600;
        border:1.5px solid #ef4444; color:#ef4444; background:transparent;
        cursor:pointer; transition:all .18s; font-family:'Poppins',sans-serif;
    }
    .cancel-btn:hover { background:#ef4444; color:#fff; }
    .cancel-btn:disabled { opacity:.45; cursor:not-allowed; }

    .order-lines { display:none; border-top:1px solid #f0f0f0; }
    .order-card.open .order-lines { display:block; }
    .order-line {
        display:flex; justify-content:space-between; align-items:center;
        padding:.6rem 1.1rem; border-bottom:1px solid #fafafa; font-size:.85rem;
    }
    .order-line:last-child { border-bottom:none; }
    .order-line-name { color:#444; }
    .order-line-qty  { color:#aaa; font-size:.78rem; }
    .order-line-price{ font-weight:600; color:var(--dark); }

    .order-delivery { padding:.75rem 1.1rem; background:#fffbf0; font-size:.82rem; color:#666; display:flex; gap:.6rem; align-items:flex-start; }
    .no-orders { text-align:center; padding:3rem 1rem; color:#bbb; }
    .no-orders span { font-size:3rem; display:block; margin-bottom:.8rem; }

    /* ── RESPONSIVE ── */
    @media(max-width:740px) {
        .top-nav { padding:.7rem 1rem; }
        .top-nav .brand { font-size:1rem; }
        .top-nav .back-btn { font-size:.82rem; padding:.35rem .7rem; }
        .container { margin:1rem auto; padding:0 .8rem; gap:1rem; }
        .profile-header { padding:1.5rem 1rem; }
        .profile-avatar { width:80px; height:80px; }
        .profile-name { font-size:1.1rem; }
        .card-body { padding:1rem; }
        .form-avatar-row { flex-direction:column; align-items:flex-start; gap:.6rem; }
        .order-card-head { flex-wrap:wrap; gap:.5rem; }
        .order-total { font-size:.9rem; }
        .order-lines { padding:.5rem .8rem; }
    }
    @media(max-width:480px) {
        .top-nav { gap:.5rem; }
        .top-nav .brand span { display:none; }
        .container { grid-template-columns:1fr; }
        .flash { font-size:.82rem; padding:.5rem .8rem; }
        .order-id, .order-date { font-size:.82rem; }
        .cancel-btn { font-size:.76rem; padding:.3rem .7rem; }
    }
</style>
</head>
<body>

<nav class="top-nav">
    <a href="../indexe.php" class="brand">🍕 PIZZA HOUSE</a>
    <a href="../indexe.php" class="back-btn">&#8592; Retour au menu</a>
</nav>

<div class="container">

    <!-- ── LEFT: Profile edit ── -->
    <div>
        <div class="card">
            <div class="profile-header">
                <div class="profile-avatar-wrap">
                    <?php if ($client['photo']): ?>
                        <img class="profile-avatar" src="../<?= htmlspecialchars($client['photo']) ?>" alt="avatar">
                    <?php else: ?>
                        <div class="profile-avatar-placeholder">👤</div>
                    <?php endif; ?>
                </div>
                <div class="profile-name"><?= htmlspecialchars($client['prenom'] . ' ' . $client['nom']) ?></div>
                <div class="profile-email"><?= htmlspecialchars($client['email']) ?></div>
            </div>

            <div class="profile-body">
                <h3>✏️ Modifier le profil</h3>

                <?php if ($flash === 'success'): ?>
                    <div class="flash success">✅ Profil mis à jour avec succès!</div>
                <?php elseif ($flash === 'error'): ?>
                    <div class="flash error">❌ Veuillez remplir les champs obligatoires.</div>
                <?php endif; ?>

                <form method="POST" enctype="multipart/form-data">
                    <!-- Avatar -->
                    <div class="form-avatar-row">
                        <div class="form-avatar-preview" id="formAvatarPreview" title="Choisir une photo">
                            <?php if ($client['photo']): ?>
                                <img id="formAvatarImg" src="../<?= htmlspecialchars($client['photo']) ?>" style="display:block" alt="avatar">
                            <?php else: ?>
                                <span style="font-size:1.8rem">👤</span>
                                <img id="formAvatarImg" src="" alt="">
                            <?php endif; ?>
                        </div>
                        <div>
                            <div class="form-avatar-hint">Photo de profil</div>
                            <div class="form-avatar-change" onclick="document.getElementById('profilePhotoInput').click()">📷 Changer la photo</div>
                            <input type="file" name="photo" id="profilePhotoInput" accept="image/jpeg,image/png,image/webp,image/gif" style="display:none">
                        </div>
                    </div>

                    <div class="form-group">
                        <label>Prénom *</label>
                        <input type="text" name="prenom" value="<?= htmlspecialchars($client['prenom']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Nom *</label>
                        <input type="text" name="nom" value="<?= htmlspecialchars($client['nom']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label>Téléphone</label>
                        <input type="tel" name="telephone" value="<?= htmlspecialchars($client['telephone'] ?? '') ?>">
                    </div>
                    <div class="form-group">
                        <label>Adresse</label>
                        <input type="text" name="adresse" value="<?= htmlspecialchars($client['adresse'] ?? '') ?>">
                    </div>
                    <button type="submit" name="update_profile" class="save-btn">💾 Enregistrer</button>
                </form>
            </div>
        </div>
    </div>

    <!-- ── RIGHT: Orders ── -->
    <div>
        <div class="card">
            <div class="orders-header">
                <div class="orders-header-left">
                    <h2>📦 Mes commandes</h2>
                    <p id="orderCount"><?= count($orderList) ?> commande<?= count($orderList) !== 1 ? 's' : '' ?> au total</p>
                </div>
                <?php if (!empty($orderList)): ?>
                <button class="clear-history-btn" id="clearHistoryBtn" onclick="clearHistory()" title="Supprime uniquement les commandes livrées ou annulées">
                    🗑️ Vider l'historique
                </button>
                <?php endif; ?>
            </div>
            <div class="orders-panel" style="padding:.8rem 0 .5rem">
                <?php if (empty($orderList)): ?>
                    <div class="no-orders">
                        <span>🛒</span>
                        <p>Aucune commande pour le moment.</p>
                        <a href="../indexe.php" style="color:var(--red);font-weight:600;font-size:.9rem;text-decoration:none">Commander maintenant →</a>
                    </div>
                <?php else: ?>
                    <?php foreach ($orderList as $order):
                        $st = statusLabel($order['statut_commande']);
                        $lines = $orderDetails[$order['id_commande']] ?? [];
                    ?>
                    <div class="order-card" onclick="this.classList.toggle('open')">
                        <div class="order-card-head">
                            <div class="order-meta">
                                <span class="order-id">#<?= $order['id_commande'] ?></span>
                                <span class="order-date"><?= date('d/m/Y H:i', strtotime($order['date_commande'])) ?></span>
                            </div>
                            <div class="order-right">
                                <span class="order-status-pill" style="background:<?= $st['color'] ?>"><?= $st['icon'] ?> <?= $st['label'] ?></span>
                                <span class="order-total"><?= number_format($order['total'], 2) ?> DH</span>
                                <?php if ($order['statut_commande'] === 'en_attente'): ?>
                                <button class="cancel-btn" onclick="event.stopPropagation(); cancelOrder(this, <?= $order['id_commande'] ?>)">✕ Annuler</button>
                                <?php endif; ?>
                                <span class="order-chevron">▼</span>
                            </div>
                        </div>
                        <div class="order-lines">
                            <?php foreach ($lines as $line): ?>
                            <div class="order-line">
                                <div>
                                    <div class="order-line-name"><?= htmlspecialchars($line['nom_produit'] ?? 'Article') ?></div>
                                    <div class="order-line-qty">x<?= $line['quantite'] ?></div>
                                </div>
                                <div class="order-line-price"><?= number_format($line['prix_unitaire'] * $line['quantite'], 2) ?> DH</div>
                            </div>
                            <?php endforeach; ?>
                            <?php if ($order['adresse_livraison']): ?>
                            <div class="order-delivery">
                                🛵 <span>Livraison : <?= htmlspecialchars($order['adresse_livraison']) ?>
                                <?php if ($order['statut_livraison']): ?>
                                 — <strong><?= htmlspecialchars($order['statut_livraison']) ?></strong>
                                <?php endif; ?></span>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
    </div>

</div>

<script>
    // Clear history (livree + annulee orders only)
    function clearHistory() {
        if (!confirm('Supprimer toutes les commandes livrées et annulées de l\'historique ?')) return;
        const btn = document.getElementById('clearHistoryBtn');
        btn.disabled = true;
        fetch('profile.php?action=clear_history', { method: 'POST' })
            .then(r => r.json())
            .then(data => {
                if (data.ok) {
                    // Remove all order-card elements whose pill is Livrée or Annulée
                    document.querySelectorAll('.order-card').forEach(card => {
                        const pill = card.querySelector('.order-status-pill');
                        if (pill && (pill.textContent.includes('Livrée') || pill.textContent.includes('Annulée') || pill.textContent.includes('Annulé'))) {
                            card.remove();
                        }
                    });
                    // Update counter
                    const remaining = document.querySelectorAll('.order-card').length;
                    const countEl = document.getElementById('orderCount');
                    if (countEl) countEl.textContent = remaining + ' commande' + (remaining !== 1 ? 's' : '') + ' au total';
                    // If nothing left, swap panel to empty state
                    if (remaining === 0) {
                        const panel = document.querySelector('.orders-panel');
                        panel.innerHTML = '<div class="no-orders"><span>🛒</span><p>Aucune commande pour le moment.</p><a href="../indexe.php" style="color:var(--red);font-weight:600;font-size:.9rem;text-decoration:none">Commander maintenant →</a></div>';
                        if (btn) btn.remove();
                    } else {
                        btn.disabled = false;
                    }
                } else {
                    alert('Erreur lors de la suppression.');
                    btn.disabled = false;
                }
            })
            .catch(() => { alert('Erreur réseau.'); btn.disabled = false; });
    }

    // Cancel order
    function cancelOrder(btn, orderId) {
        if (!confirm('Annuler la commande #' + orderId + ' ?')) return;
        btn.disabled = true;
        btn.textContent = '...';
        fetch('profile.php?action=cancel_order', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id_commande: orderId })
        })
        .then(r => r.json())
        .then(data => {
            if (data.ok) {
                // Update the pill and remove the cancel button without a full reload
                const card = btn.closest('.order-card');
                const pill = card.querySelector('.order-status-pill');
                pill.style.background = '#ef4444';
                pill.textContent = '❌ Annulée';
                btn.remove();
            } else {
                alert(data.error || 'Impossible d\'annuler cette commande.');
                btn.disabled = false;
                btn.textContent = '✕ Annuler';
            }
        })
        .catch(() => {
            alert('Erreur réseau.');
            btn.disabled = false;
            btn.textContent = '✕ Annuler';
        });
    }

    // Profile photo preview
    document.getElementById('profilePhotoInput').addEventListener('change', function() {
        if (!this.files || !this.files[0]) return;
        const reader = new FileReader();
        reader.onload = e => {
            const img = document.getElementById('formAvatarImg');
            img.src = e.target.result;
            img.style.display = 'block';
            const placeholder = document.querySelector('#formAvatarPreview span');
            if (placeholder) placeholder.style.display = 'none';
        };
        reader.readAsDataURL(this.files[0]);
    });
</script>
</body>
</html>

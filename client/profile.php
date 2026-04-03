<?php
session_start();
require __DIR__ . '/../db_config.php';
function jOut(array $d): never { header('Content-Type: application/json'); echo json_encode($d); exit; }
function jOk(array $x = []): never { jOut(['ok'=>true] + $x); }
function jErr(string $m): never   { jOut(['ok'=>false,'error'=>$m]); }

// Auth guard
if (empty($_SESSION['user_id'])) {
    if (($_GET['action'] ?? '') !== '') jErr('Non connecté');
    header('Location: /index.php');
    exit;
}

if (($_GET['action'] ?? '') === 'checkout' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    $userId  = (int) $_SESSION['user_id'];
    $cart    = $_SESSION['cart'] ?? [];
    $input   = json_decode(file_get_contents('php://input'), true);
    $methode = in_array($input['methode'] ?? '', ['cash','carte','paypal']) ? $input['methode'] : 'cash';

    if (empty($cart)) jErr('Panier vide');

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
            INSERT INTO paiement (id_commande, date_paiement, montant)
            VALUES (?, NOW(), ?)
        ')->execute([$orderId, $total]);

        $pdo->commit();
        $_SESSION['cart'] = [];
        jOk(['id_commande'=>$orderId,'total'=>$total,'methode'=>$methode]);

    } catch (Throwable $e) {
        $pdo->rollBack();
        jErr('Erreur serveur: '.$e->getMessage());
    }
}

// ── CANCEL ORDER ACTION ───────────────────────────────────────
if (($_GET['action'] ?? '') === 'cancel_order' && $_SERVER['REQUEST_METHOD'] === 'POST') {

    $userId  = (int) $_SESSION['user_id'];
    $input   = json_decode(file_get_contents('php://input'), true);
    $orderId = (int)($input['id_commande'] ?? 0);
    if (!$orderId) jErr('Commande invalide');

    // Only allow cancellation of own orders that are still en_attente
    $stmt = $pdo->prepare('
        UPDATE commande
        SET statut_commande = \'annulee\'
        WHERE id_commande = ? AND id_client = ? AND statut_commande = \'en_attente\'
    ');
    $stmt->execute([$orderId, $userId]);

    if ($stmt->rowCount() > 0) {
        jOk();
    } else {
        jErr("Impossible d'annuler cette commande");
    }
}

// ── CLEAR HISTORY ACTION ──────────────────────────────────────
if (($_GET['action'] ?? '') === 'clear_history' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $userId = (int) $_SESSION['user_id'];
    // Only delete finalized orders (livree or annulee) — never active ones
    $stmt = $pdo->prepare('
        DELETE FROM commande
        WHERE id_client = ?
          AND statut_commande IN (\'livree\', \'annulee\')
    ');
    $stmt->execute([$userId]);
    jOk(['deleted'=>$stmt->rowCount()]);
}

// ── UPDATE PROFILE (AJAX) ────────────────────────────────────────────────────
if (($_GET['action'] ?? '') === 'update_profile' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $userId    = (int) $_SESSION['user_id'];
    $newPrenom = trim($_POST['prenom']    ?? '');
    $newNom    = trim($_POST['nom']       ?? '');
    $newTel    = trim($_POST['telephone'] ?? '');
    $newAdr    = trim($_POST['adresse']   ?? '');
    if (!$newPrenom || !$newNom) jErr('Prénom et nom sont requis.');
    if (!$newTel || !preg_match('/^\d{10}$/', $newTel)) jErr('Le numéro de téléphone doit contenir exactement 10 chiffres.');

    $row = $pdo->prepare('SELECT photo FROM client WHERE id_client=?');
    $row->execute([$userId]);
    $newPhoto = $row->fetchColumn() ?: null;

    if (!empty($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
        $allowed = ['image/jpeg','image/jpg','image/png','image/gif','image/webp'];
        $mime    = mime_content_type($_FILES['photo']['tmp_name']);
        if (!in_array($mime, $allowed)) jErr('Format de photo invalide (jpg/png/gif/webp).');
        if ($_FILES['photo']['size'] > 2*1024*1024) jErr('Photo trop volumineuse (max 2 Mo).');
        if ($newPhoto && file_exists(__DIR__ . '/../' . $newPhoto)) @unlink(__DIR__ . '/../' . $newPhoto);
        $ext      = pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION);
        $filename = 'u_' . uniqid() . '.' . strtolower($ext);
        $dir      = __DIR__ . '/../uploads/';
        if (!is_dir($dir)) mkdir($dir, 0755, true);
        if (!move_uploaded_file($_FILES['photo']['tmp_name'], $dir . $filename)) jErr("Erreur lors de l'upload.");
        $newPhoto = 'uploads/' . $filename;
    }

    $pdo->prepare('UPDATE client SET prenom=?, nom=?, telephone=?, adresse=?, photo=? WHERE id_client=?')
        ->execute([$newPrenom, $newNom, $newTel, $newAdr, $newPhoto, $userId]);
    $_SESSION['user_name']  = $newPrenom . ' ' . $newNom;
    $_SESSION['user_photo'] = $newPhoto;
    jOk(['photo'=>$newPhoto, 'name'=>$newPrenom.' '.$newNom]);
}

// ── CHANGE PASSWORD (AJAX) ───────────────────────────────────────────────────
if (($_GET['action'] ?? '') === 'change_password' && $_SERVER['REQUEST_METHOD'] === 'POST') {
    $userId    = (int) $_SESSION['user_id'];
    $input     = json_decode(file_get_contents('php://input'), true) ?? [];
    $currentPw = $input['current_password'] ?? '';
    $newPw     = $input['new_password']     ?? '';
    $confirmPw = $input['confirm_password'] ?? '';

    $row = $pdo->prepare('SELECT mot_de_passe FROM client WHERE id_client=?');
    $row->execute([$userId]);
    $hash = $row->fetchColumn();

    if (!password_verify($currentPw, $hash)) jErr('Mot de passe actuel incorrect.');
    if (strlen($newPw) < 6) jErr('Le mot de passe doit contenir au moins 6 caractères.');
    if ($newPw !== $confirmPw) jErr('Les mots de passe ne correspondent pas.');
    $pdo->prepare('UPDATE client SET mot_de_passe=? WHERE id_client=?')
        ->execute([password_hash($newPw, PASSWORD_DEFAULT), $userId]);
    jOk();
}

$userId   = (int)  $_SESSION['user_id'];
$userName = $_SESSION['user_name']  ?? '';
$userPhoto= $_SESSION['user_photo'] ?? null;

// ── Fetch full client row ────────────────────────────────────────────────────
$stmt = $pdo->prepare('SELECT nom, prenom, email, telephone, adresse, photo FROM client WHERE id_client = ?');
$stmt->execute([$userId]);
$client = $stmt->fetch();

// ── Fetch orders ────────────────────────────────────────────────────────────?"?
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

// ── For each order, fetch its lines ────────────────────────────────────────?"?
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

// ── Split into active vs history ──────────────────────────────────────────?"?
$activeStatuses  = ['en_attente','en_livraison','confirmee','en_cours'];
$activeOrders    = array_filter($orderList, fn($o) => in_array($o['statut_commande'], $activeStatuses));
$historyOrders   = array_filter($orderList, fn($o) => !in_array($o['statut_commande'], $activeStatuses));

$flash = '';
// ── Handle profile update form (POST) ────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $newPrenom = trim($_POST['prenom'] ?? '');
    $newNom    = trim($_POST['nom']    ?? '');
    $newTel    = trim($_POST['telephone'] ?? '');
    $newAdr    = trim($_POST['adresse']   ?? '');
    $newPhoto  = $client['photo'];

    if ($newPrenom && $newNom) {
        if (!$newTel || !preg_match('/^\d{10}$/', $newTel)) {
            $flash = 'tel_invalid';
        } else {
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
        } // end else (tel valid)
    } else {
        $flash = 'error';
    }
}

$flashPw = '';
// ── Handle password change form (POST) ──────────────────────────────────────?"?
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $currentPw  = $_POST['current_password']  ?? '';
    $newPw      = $_POST['new_password']       ?? '';
    $confirmPw  = $_POST['confirm_password']   ?? '';

    // Fetch current hash
    $row = $pdo->prepare('SELECT mot_de_passe FROM client WHERE id_client = ?');
    $row->execute([$userId]);
    $hash = $row->fetchColumn();

    if (!password_verify($currentPw, $hash)) {
        $flashPw = 'wrong';
    } elseif (strlen($newPw) < 6) {
        $flashPw = 'short';
    } elseif ($newPw !== $confirmPw) {
        $flashPw = 'mismatch';
    } else {
        $pdo->prepare('UPDATE client SET mot_de_passe = ? WHERE id_client = ?')
            ->execute([password_hash($newPw, PASSWORD_DEFAULT), $userId]);
        $flashPw = 'success';
    }
}

// ── Status helpers ────────────────────────────────────────────────────────────
function statusLabel(string $s): array {
    return match($s) {
        'en_attente'   => ['label' => 'En attente',    'color' => '#f59e0b', 'icon' => '⏳'],
        'en_livraison' => ['label' => 'En livraison',  'color' => '#8b5cf6', 'icon' => '🚗'],
        'confirmee'    => ['label' => 'Confirmée',     'color' => '#3b82f6', 'icon' => '✅'],
        'en_cours'     => ['label' => 'En cours',      'color' => '#3b82f6', 'icon' => '🔄'],
        'livree'       => ['label' => 'Livrée',        'color' => '#10b981', 'icon' => '✅'],
        'annulee'      => ['label' => 'Annulée',       'color' => '#ef4444', 'icon' => '❌'],
        default        => ['label' => ucfirst($s),     'color' => '#6b7280', 'icon' => '❓'],
    };
}

$sessionUser    = $_SESSION['user_name']  ?? null;
$sessionPhoto   = $_SESSION['user_photo'] ?? null;
$basePath       = '../';
$hideNavExtras  = false;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Mon Profil — Pizza House</title>
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Poppins:wght@300;400;500;600;700;800;900&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../css/profile.css?v=<?= filemtime(__DIR__.'/../css/profile.css') ?>">
</head>
<body>

<div id="profileToastContainer" class="profile-toast-container"></div>

<?php include __DIR__ . '/../includes/header.php'; ?>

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
                <?php elseif ($flash === 'tel_invalid'): ?>
                    <div class="flash error">❌ Le numéro de téléphone est obligatoire et doit contenir exactement 10 chiffres.</div>
                <?php endif; ?>

                <form method="POST" enctype="multipart/form-data" id="profileUpdateForm" novalidate>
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
                        <input type="tel" name="telephone" id="profileTelephone" value="<?= htmlspecialchars($client['telephone'] ?? '') ?>" maxlength="10" required>
                    </div>
                    <div class="form-group">
                        <label>Adresse</label>
                        <input type="text" name="adresse" value="<?= htmlspecialchars($client['adresse'] ?? '') ?>">
                    </div>
                    <button type="submit" name="update_profile" class="save-btn">💾 Enregistrer</button>
                </form>
            </div>
        </div>

        <!-- ── Password change card ── -->
        <div class="card" style="margin-top:1.2rem">
            <div class="profile-body">
                <h3>🔒 Changer le mot de passe</h3>

                <?php if ($flashPw === 'success'): ?>
                    <div class="flash success">✅ Mot de passe modifié avec succès !</div>
                <?php elseif ($flashPw === 'wrong'): ?>
                    <div class="flash error">❌ Mot de passe actuel incorrect.</div>
                <?php elseif ($flashPw === 'short'): ?>
                    <div class="flash error">❌ Le nouveau mot de passe doit contenir au moins 6 caractères.</div>
                <?php elseif ($flashPw === 'mismatch'): ?>
                    <div class="flash error">❌ Les deux nouveaux mots de passe ne correspondent pas.</div>
                <?php endif; ?>

                <form method="POST" id="pwChangeForm">
                    <div class="form-group">
                        <label>Mot de passe actuel</label>
                        <div class="pw-wrap">
                            <input type="password" name="current_password" id="pwCurrent" required autocomplete="current-password">
                            <button type="button" class="pw-eye" onclick="togglePw('pwCurrent',this)" tabindex="-1" aria-label="Afficher"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg></button>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Nouveau mot de passe</label>
                        <div class="pw-wrap">
                            <input type="password" name="new_password" id="pwNew" required autocomplete="new-password" minlength="6">
                            <button type="button" class="pw-eye" onclick="togglePw('pwNew',this)" tabindex="-1" aria-label="Afficher"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg></button>
                        </div>
                    </div>
                    <div class="form-group">
                        <label>Confirmer le nouveau mot de passe</label>
                        <div class="pw-wrap">
                            <input type="password" name="confirm_password" id="pwConfirm" required autocomplete="new-password">
                            <button type="button" class="pw-eye" onclick="togglePw('pwConfirm',this)" tabindex="-1" aria-label="Afficher"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg></button>
                        </div>
                    </div>
                    <button type="submit" name="change_password" class="save-btn">🔒 Modifier le mot de passe</button>
                </form>
            </div>
        </div>
    </div>

    <!-- ── RIGHT: Orders ── -->
    <div>
        <div class="card">

            <!-- Active orders -->
            <div class="orders-header">
                <div class="orders-header-left">
                    <h2>📋 Mes commandes</h2>
                    <p id="activeOrderCount"><?= count($activeOrders) ?> commande<?= count($activeOrders) !== 1 ? 's' : '' ?> en cours</p>
                </div>
            </div>
            <div class="orders-panel" id="activePanel" style="padding:.8rem 0 .5rem">
                <?php if (empty($activeOrders)): ?>
                    <div class="no-orders">
                        <span>🛒</span>
                        <p>Aucune commande en cours.</p>
                        <a href="../index.php#menu" style="color:var(--red);font-weight:600;font-size:.9rem;text-decoration:none">Commander maintenant →</a>
                    </div>
                <?php else: ?>
                    <?php foreach ($activeOrders as $order):
                        $st    = statusLabel($order['statut_commande']);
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
                                <span class="order-chevron">›</span>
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
                                🚗 <span>Livraison : <?= htmlspecialchars($order['adresse_livraison']) ?>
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

            <!-- History toggle -->
            <?php if (!empty($historyOrders)): ?>
            <div class="history-section">
                <button class="history-toggle-btn" id="historyToggleBtn" onclick="toggleHistory()">
                    <span class="htb-left">
                        📜 Historique des commandes
                        <span class="htb-count"><?= count($historyOrders) ?></span>
                    </span>
                    <span class="htb-arrow">▼</span>
                </button>
                <div class="history-body" id="historyBody">
                    <?php foreach ($historyOrders as $order):
                        $st    = statusLabel($order['statut_commande']);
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
                                <button class="reorder-btn" onclick="event.stopPropagation(); reorderOrder(<?= $order['id_commande'] ?>)" title="Commander à nouveau">🔄</button>
                                <span class="order-chevron">›</span>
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
                                🚗 <span>Livraison : <?= htmlspecialchars($order['adresse_livraison']) ?>
                                <?php if ($order['statut_livraison']): ?>
                                 — <strong><?= htmlspecialchars($order['statut_livraison']) ?></strong>
                                <?php endif; ?></span>
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                    <?php endforeach; ?>

                </div>
            </div>
            <?php endif; ?>

        </div>
    </div>

</div>

    <?php include __DIR__ . '/../includes/footer.php'; ?>

    <script src="../js/profile.js?v=<?= filemtime(__DIR__.'/../js/profile.js') ?>"></script>
</body>
</html>

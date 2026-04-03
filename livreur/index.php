<?php
session_start();
require __DIR__ . '/../db_config.php';
function jOut(array $d): never { header('Content-Type: application/json'); echo json_encode($d); exit; }
function jOk(array $x = []): never { jOut(['ok'=>true] + $x); }
function jErr(string $m): never   { jOut(['ok'=>false,'error'=>$m]); }

// ── AJAX ACTIONS ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['action'])) {    // Login is allowed before session check
    if ($_GET['action'] === 'login') {
        $input = json_decode(file_get_contents('php://input'), true) ?? [];
        $email = trim($input['email'] ?? '');
        $pass  = $input['password'] ?? '';
        if (!$email || !$pass) jErr('Veuillez remplir tous les champs.');
        $stmt  = $pdo->prepare('SELECT id_livreur, mot_de_passe, zone, nom, prenom FROM livreur WHERE email = ?');
        $stmt->execute([$email]);
        $row = $stmt->fetch();
        if (!$row || !password_verify($pass, $row['mot_de_passe'])) jErr('Email ou mot de passe incorrect.');
        unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_photo'], $_SESSION['cart']);
        $_SESSION['livreur_id']    = $row['id_livreur'];
        $_SESSION['livreur_email'] = $email;
        $_SESSION['livreur_zone']  = $row['zone'];
        $_SESSION['livreur_name']  = trim($row['prenom'] . ' ' . $row['nom']);
        jOk();
    }
    if (empty($_SESSION['livreur_id'])) jErr('Non autorisé');
    $livreurId = (int) $_SESSION['livreur_id'];
    $input = json_decode(file_get_contents('php://input'), true);

    // Accept an order (assign self)
    if ($_GET['action'] === 'accept') {
        $orderId = (int)($input['id_commande'] ?? 0);
        if (!$orderId) jErr('Commande invalide');
        // Insert or update livraison row
        $exists = $pdo->prepare('SELECT id_livraison FROM livraison WHERE id_commande = ?');
        $exists->execute([$orderId]);
        if ($exists->fetch()) {
            $pdo->prepare('UPDATE livraison SET id_livreur=?, statut_livraison=\'en_cours\' WHERE id_commande=?')
                ->execute([$livreurId, $orderId]);
        } else {
            $pdo->prepare('INSERT INTO livraison (id_commande, id_livreur, statut_livraison) VALUES (?,?,\'en_cours\')')
                ->execute([$orderId, $livreurId]);
        }
        jOk();
    }

    // Mark as delivered
    if ($_GET['action'] === 'deliver') {
        $orderId = (int)($input['id_commande'] ?? 0);
        if (!$orderId) jErr('Commande invalide');
        $pdo->prepare("UPDATE commande SET statut_commande='livree' WHERE id_commande=? AND statut_commande='en_livraison'")
            ->execute([$orderId]);
        $pdo->prepare("UPDATE livraison SET statut_livraison='livree', date_livraison=NOW() WHERE id_commande=? AND id_livreur=?")
            ->execute([$orderId, $livreurId]);
        jOk();
    }

    jErr('Action inconnue');
}

// ── LOGIN ─────────────────────────────────────────────────────────────────────
$loginError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['livreur_login'])) {
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';
    $stmt  = $pdo->prepare('SELECT id_livreur, mot_de_passe, zone, nom, prenom FROM livreur WHERE email = ?');
    $stmt->execute([$email]);
    $row = $stmt->fetch();
    if ($row && password_verify($pass, $row['mot_de_passe'])) {
        // Clear any client session data
        unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_photo'], $_SESSION['cart']);
        
        $_SESSION['livreur_id']    = $row['id_livreur'];
        $_SESSION['livreur_email'] = $email;
        $_SESSION['livreur_zone']  = $row['zone'];
        $_SESSION['livreur_name']  = trim($row['prenom'] . ' ' . $row['nom']);
        header('Location: index.php');
        exit;
    }
    $loginError = 'Email ou mot de passe incorrect.';
}

// ── LOGOUT ────────────────────────────────────────────────────────────────────
if (isset($_GET['logout'])) {
    session_destroy();
    header('Location: index.php');
    exit;
}

// ── GUARD ────────────────────────────────────────────────────────────────────
$isLivreur = !empty($_SESSION['livreur_id']);
$livreurId = $isLivreur ? (int)$_SESSION['livreur_id'] : 0;

// ── DATA ──────────────────────────────────────────────────────────────────────
$myOrders      = [];  // assigned to me + en_livraison
$openOrders    = [];  // en_livraison, not yet assigned or assigned to me
$historyOrders = [];  // livree orders I delivered
$stats = ['delivered'=>0,'in_progress'=>0];

if ($isLivreur) {
    // Orders in progress assigned to me
    $myOrders = $pdo->prepare("
        SELECT c.id_commande, c.date_commande, c.total, c.statut_commande,
               cl.prenom, cl.nom, cl.telephone, cl.adresse,
               l.adresse_livraison, l.statut_livraison
        FROM commande c
        JOIN client cl ON cl.id_client = c.id_client
        LEFT JOIN livraison l ON l.id_commande = c.id_commande
        WHERE c.statut_commande = 'en_livraison'
          AND l.id_livreur = ?
        ORDER BY c.date_commande ASC
    ");
    $myOrders->execute([$livreurId]);
    $myOrders = $myOrders->fetchAll();

    // Available en_livraison orders not assigned to anyone
    $openOrders = $pdo->prepare("
        SELECT c.id_commande, c.date_commande, c.total,
               cl.prenom, cl.nom, cl.adresse
        FROM commande c
        JOIN client cl ON cl.id_client = c.id_client
        LEFT JOIN livraison l ON l.id_commande = c.id_commande
        WHERE c.statut_commande = 'en_livraison'
          AND (l.id_livreur IS NULL OR l.id_commande IS NULL)
        ORDER BY c.date_commande ASC
    ");
    $openOrders->execute();
    $openOrders = $openOrders->fetchAll();

    // Delivery history
    $historyOrders = $pdo->prepare("
        SELECT c.id_commande, c.date_commande, c.total, c.statut_commande,
               cl.prenom, cl.nom,
               l.date_livraison, l.adresse_livraison
        FROM commande c
        JOIN client cl ON cl.id_client = c.id_client
        JOIN livraison l ON l.id_commande = c.id_commande
        WHERE l.id_livreur = ? AND c.statut_commande = 'livree'
        ORDER BY l.date_livraison DESC
        LIMIT 30
    ");
    $historyOrders->execute([$livreurId]);
    $historyOrders = $historyOrders->fetchAll();

    $stats['in_progress'] = count($myOrders);
    $stats['delivered']   = count($historyOrders);
}

// ── PREPARE FOR HEADER ───────────────────────────────────────────────────────
$sessionUser  = $isLivreur ? ($_SESSION['livreur_name'] ?? $_SESSION['livreur_email']) : null;
$sessionPhoto = null;
$basePath     = '../';
$hideNavExtras = false;

?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Espace Livreur — Pizza House</title>
<link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../css/indexe.css?v=<?= filemtime(__DIR__.'/../css/indexe.css') ?>">
<link rel="stylesheet" href="../css/livreur.css?v=<?= filemtime(__DIR__.'/../css/livreur.css') ?>">
</head>
<body>

<?php if ($isLivreur): include __DIR__ . '/../includes/header.php'; endif; ?>

<?php if (!$isLivreur): ?>
<!-- ?.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.? LOGIN ?.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.? -->
<div class="login-wrap">
    <div class="login-card">
        <div class="login-brand"><img src="../uploads/logo.png" alt="Pizza House" style="max-width:160px;max-height:70px;object-fit:contain"></div>
        <div class="login-sub">Espace Livreur</div>
        <h2>Connexion</h2>
        <?php if ($loginError): ?>
            <div class="lf-error"><?= htmlspecialchars($loginError) ?></div>
        <?php endif; ?>
        <form method="POST" id="livreurLoginForm">
            <div class="lf-group">
                <label>Email</label>
                <input type="email" name="email" required autofocus placeholder="livreur@pizza.ma">
            </div>
            <div class="lf-group">
                <label>Mot de passe</label>
                <input type="password" name="password" required>
            </div>
            <button class="lf-btn" type="submit" name="livreur_login">Se connecter</button>
        </form>
    </div>
</div>

<?php else: ?>
<!-- ?.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.? DASHBOARD ?.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.? -->

<div class="top-section">
    <div class="tab-bar">
        <button class="tab active" onclick="switchTab('tab-active',this)">En cours (<?= count($myOrders) + count($openOrders) ?>) ⏱️</button>
        <button class="tab"        onclick="switchTab('tab-history',this)">Historique (<?= $stats['delivered'] ?>) 📜</button>
    </div>

    <!-- Stats row -->
    <div class="stats-row">
        <div class="stat">
            <div class="s-val" style="color:var(--red)"><?= count($openOrders) ?></div>
            <div class="s-lbl">Commandes disponibles</div>
        </div>
        <div class="stat">
            <div class="s-val" style="color:var(--purple)"><?= count($myOrders) ?></div>
            <div class="s-lbl">Mes livraisons en cours</div>
        </div>
        <div class="stat">
            <div class="s-val" style="color:var(--green)"><?= $stats['delivered'] ?></div>
            <div class="s-lbl">Livraisons effectuées</div>
        </div>
    </div>
</div>

<div class="content">

    <!-- ── TAB: Active ── -->
    <div class="tab-panel active" id="tab-active">

        <?php if (!empty($myOrders)): ?>
        <div class="section-title">📦 Mes livraisons assignées</div>
        <div class="order-list" style="margin-bottom:1.5rem">
            <?php foreach ($myOrders as $o): ?>
            <div class="ocard mine" id="ocard-<?= $o['id_commande'] ?>">
                <div class="ocard-head">
                    <div class="ocard-meta">
                        <div class="ocard-id">#<?= $o['id_commande'] ?></div>
                        <div class="ocard-time"><?= date('d/m/Y H:i', strtotime($o['date_commande'])) ?></div>
                        <div class="ocard-client">👤 <?= htmlspecialchars($o['prenom'].' '.$o['nom']) ?>
                            <?php if ($o['telephone']): ?> — 📞 <?= htmlspecialchars($o['telephone']) ?><?php endif; ?>
                        </div>
                        <div class="ocard-addr">📍 <?= htmlspecialchars($o['adresse'] ?: '—') ?></div>
                    </div>
                    <div class="ocard-right">
                        <span class="badge" style="background:var(--purple)">🚗 En livraison</span>
                        <span class="ocard-total"><?= number_format($o['total'],2) ?> DH</span>
                        <button class="btn-deliver" onclick="deliverOrder(<?= $o['id_commande'] ?>, this)">✅ Livré</button>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if (!empty($openOrders)): ?>
        <div class="section-title">🛒 Commandes disponibles à prendre</div>
        <div class="order-list">
            <?php foreach ($openOrders as $o): ?>
            <div class="ocard open" id="ocard-<?= $o['id_commande'] ?>">
                <div class="ocard-head">
                    <div class="ocard-meta">
                        <div class="ocard-id">#<?= $o['id_commande'] ?></div>
                        <div class="ocard-time"><?= date('d/m/Y H:i', strtotime($o['date_commande'])) ?></div>
                        <div class="ocard-client">👤 <?= htmlspecialchars($o['prenom'].' '.$o['nom']) ?></div>
                        <div class="ocard-addr">📍 <?= htmlspecialchars($o['adresse'] ?: '—') ?></div>
                    </div>
                    <div class="ocard-right">
                        <span class="badge" style="background:var(--red)">⏳ En attente</span>
                        <span class="ocard-total"><?= number_format($o['total'],2) ?> DH</span>
                        <button class="btn-accept" onclick="acceptOrder(<?= $o['id_commande'] ?>, this)">🚗 Prendre</button>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if (empty($myOrders) && empty($openOrders)): ?>
        <div class="empty-state">
            <span>🚗</span>
            <p>Aucune commande en attente de livraison pour le moment.</p>
        </div>
        <?php endif; ?>

    </div><!-- /tab-active -->

    <!-- ── TAB: History ── -->
    <div class="tab-panel" id="tab-history">
        <?php if (empty($historyOrders)): ?>
        <div class="empty-state">
            <span>📜</span>
            <p>Vous n'avez pas encore effectué de livraisons.</p>
        </div>
        <?php else: ?>
        <div class="order-list">
            <?php foreach ($historyOrders as $o): ?>
            <div class="ocard done">
                <div class="ocard-head">
                    <div class="ocard-meta">
                        <div class="ocard-id">#<?= $o['id_commande'] ?></div>
                        <div class="ocard-time">Commandé le <?= date('d/m/Y H:i', strtotime($o['date_commande'])) ?></div>
                        <div class="ocard-client">👤 <?= htmlspecialchars($o['prenom'].' '.$o['nom']) ?></div>
                        <?php if ($o['date_livraison']): ?>
                        <div class="ocard-addr" style="color:var(--green)">✅ Livré le <?= date('d/m/Y H:i', strtotime($o['date_livraison'])) ?></div>
                        <?php endif; ?>
                    </div>
                    <div class="ocard-right">
                        <span class="badge" style="background:var(--green)">✅ Livré</span>
                        <span class="ocard-total"><?= number_format($o['total'],2) ?> DH</span>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div><!-- /tab-history -->

</div><!-- /content -->

<?php include __DIR__ . '/../includes/footer.php'; ?>

<script src="../js/livreur.js?v=<?= filemtime(__DIR__.'/../js/livreur.js') ?>"></script>
<?php endif; ?>
</body>
</html>

<?php
/**
 * livreur/index.php — Delivery driver dashboard (Pizza Oujda)
 *
 * Handles authentication and all real-time delivery operations.
 * Session key: $_SESSION['livreur_id']
 *
 * AJAX actions (POST ?action=...):
 *   login    — authenticate from JSON body (allowed BEFORE session check)
 *   accept   — assign an open order to this livreur (en_attente → en_livraison)
 *   deliver  — mark an order as delivered (en_livraison → livree)
 *   poll     — return current state: open orders + my active orders + delivered count
 *   history  — return last 30 completed deliveries
 *
 * Traditional POST:
 *   livreur_login field — form-based login fallback when JS is disabled
 *
 * GET:
 *   ?logout — destroy session and redirect to login screen
 */
session_start();
require __DIR__ . '/../db_config.php';

/** jOut — Emit a JSON response and halt. */
function jOut(array $d): never { header('Content-Type: application/json'); echo json_encode($d); exit; }
/** jOk — Emit {ok:true, ...extra} and halt. */
function jOk(array $x = []): never { jOut(['ok'=>true] + $x); }
/** jErr — Emit {ok:false, error:"..."} and halt. */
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
        // Clear any stale client session data to avoid role confusion
        unset($_SESSION['user_id'], $_SESSION['user_name'], $_SESSION['user_photo'], $_SESSION['cart']);
        $_SESSION['livreur_id']    = $row['id_livreur'];
        $_SESSION['livreur_email'] = $email;
        $_SESSION['livreur_zone']  = $row['zone'];
        $_SESSION['livreur_name']  = trim($row['prenom'] . ' ' . $row['nom']);
        jOk();
    }
    // All other actions require a valid livreur session
    if (empty($_SESSION['livreur_id'])) jErr('Non autorisé');
    $livreurId = (int) $_SESSION['livreur_id'];
    $input = json_decode(file_get_contents('php://input'), true);

    // Accept an open order: set status to 'en_livraison' and upsert a livraison row
    if ($_GET['action'] === 'accept') {
        $orderId = (int)($input['id_commande'] ?? 0);
        if (!$orderId) jErr('Commande invalide');
        // Update commande status to en_livraison
        $pdo->prepare("UPDATE commande SET statut_commande='en_livraison' WHERE id_commande=? AND statut_commande='en_attente'")
            ->execute([$orderId]);
        // Upsert livraison row (may already exist if order was previously reassigned)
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

    // Mark an order as delivered: update both commande and livraison tables
    if ($_GET['action'] === 'deliver') {
        $orderId = (int)($input['id_commande'] ?? 0);
        if (!$orderId) jErr('Commande invalide');
        $pdo->prepare("UPDATE commande SET statut_commande='livree' WHERE id_commande=? AND statut_commande='en_livraison'")
            ->execute([$orderId]);
        $pdo->prepare("UPDATE livraison SET statut_livraison='livree', date_livraison=NOW() WHERE id_commande=? AND id_livreur=?")
            ->execute([$orderId, $livreurId]);
        jOk();
    }

    // Poll current state: returns three datasets in one request to minimize round-trips:
    // - mine: orders currently assigned to this livreur (en_livraison)
    // - open: unassigned en_attente orders available to accept
    // - delivered: total count of completed deliveries by this livreur
    if ($_GET['action'] === 'poll') {
        $myStmt = $pdo->prepare("
            SELECT c.id_commande, c.date_commande, c.total,
                   cl.prenom, cl.nom, cl.telephone, cl.adresse
            FROM commande c
            JOIN client cl ON cl.id_client = c.id_client
            LEFT JOIN livraison l ON l.id_commande = c.id_commande
            WHERE c.statut_commande = 'en_livraison'
              AND l.id_livreur = ?
            ORDER BY c.date_commande ASC
        ");
        $myStmt->execute([$livreurId]);
        $mine = array_values($myStmt->fetchAll(PDO::FETCH_ASSOC));

        $openStmt = $pdo->prepare("
            SELECT c.id_commande, c.date_commande, c.total,
                   cl.prenom, cl.nom, cl.adresse
            FROM commande c
            JOIN client cl ON cl.id_client = c.id_client
            LEFT JOIN livraison l ON l.id_commande = c.id_commande
            WHERE c.statut_commande = 'en_attente'
              AND (l.id_livreur IS NULL OR l.id_commande IS NULL)
            ORDER BY c.date_commande ASC
        ");
        $openStmt->execute();
        $open = array_values($openStmt->fetchAll(PDO::FETCH_ASSOC));

        $dStmt = $pdo->prepare("SELECT COUNT(*) FROM livraison l JOIN commande c ON c.id_commande=l.id_commande WHERE l.id_livreur=? AND c.statut_commande='livree'");
        $dStmt->execute([$livreurId]);
        jOk(['open' => $open, 'mine' => $mine, 'delivered' => (int)$dStmt->fetchColumn()]);
    }

    // History: last 30 completed deliveries for this livreur (for the history tab)
    if ($_GET['action'] === 'history') {
        $hStmt = $pdo->prepare("
            SELECT c.id_commande, c.date_commande, c.total,
                   cl.prenom, cl.nom,
                   l.date_livraison
            FROM commande c
            JOIN client cl ON cl.id_client = c.id_client
            JOIN livraison l ON l.id_commande = c.id_commande
            WHERE l.id_livreur = ? AND c.statut_commande = 'livree'
            ORDER BY l.date_livraison DESC
            LIMIT 30
        ");
        $hStmt->execute([$livreurId]);
        jOk(['history' => array_values($hStmt->fetchAll(PDO::FETCH_ASSOC))]);
    }

    jErr('Action inconnue');
}

// ── LOGIN (traditional form POST — non-JS fallback) ──────────────────────────────
$loginError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['livreur_login'])) {
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';
    $stmt  = $pdo->prepare('SELECT id_livreur, mot_de_passe, zone, nom, prenom FROM livreur WHERE email = ?');
    $stmt->execute([$email]);
    $row = $stmt->fetch();
    if ($row && password_verify($pass, $row['mot_de_passe'])) {
        // Clear any client session data to avoid role confusion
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

// \u2500\u2500 DATA: initial page load queries (JS will live-update via poll) \u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500\u2500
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

    // Available en_attente orders not yet assigned
    $openOrders = $pdo->prepare("
        SELECT c.id_commande, c.date_commande, c.total,
               cl.prenom, cl.nom, cl.adresse
        FROM commande c
        JOIN client cl ON cl.id_client = c.id_client
        LEFT JOIN livraison l ON l.id_commande = c.id_commande
        WHERE c.statut_commande = 'en_attente'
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
$hideCart      = true;

?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Espace Livreur — Pizza Oujda</title>
<meta name="description" content="Espace livreur Pizza Oujda : consultez et gérez vos livraisons en cours, acceptez de nouvelles commandes et suivez votre historique.">
<link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="../css/indexe.css?v=<?= filemtime(__DIR__.'/../css/indexe.css') ?>">
<link rel="stylesheet" href="../css/livreur.css?v=<?= filemtime(__DIR__.'/../css/livreur.css') ?>">
</head>
<body>
<div id="toastContainer" class="toast-container"></div>

<?php if ($isLivreur): include __DIR__ . '/../includes/header.php'; endif; ?>

<?php if (!$isLivreur): ?>
<!-- ?.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.? LOGIN ?.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.? -->
<main class="login-wrap">
    <div class="login-card">
        <div class="login-brand"><img src="../uploads/logo.png" alt="Pizza Oujda" style="max-width:160px;max-height:70px;object-fit:contain"></div>
        <h1 class="login-sub">Espace Livreur</h1>
        <h2>Connexion</h2>
        <?php if ($loginError): ?>
            <script>document.addEventListener('DOMContentLoaded',function(){ if(window.showLivreurToast) showLivreurToast(<?= json_encode(htmlspecialchars($loginError)) ?>, 'error'); });</script>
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
</main>

<?php else: ?>
<!-- ?.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.? DASHBOARD ?.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.? -->

<main>
<h1 class="sr-only">Tableau de bord livreur</h1>
<div class="top-section">
    <div class="tab-bar">
        <button class="tab active" onclick="switchTab('tab-active',this)">En cours (<?= count($myOrders) + count($openOrders) ?>) ⏱️</button>
        <button class="tab"        onclick="switchTab('tab-history',this)">Historique (<?= $stats['delivered'] ?>) 📜</button>
    </div>

    <!-- Stats row -->
    <div class="stats-row">
        <div class="stat">
            <div class="s-val" style="color:#f59e0b"><?= count($openOrders) ?></div>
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
        <h2 class="section-title">📦 Mes livraisons assignées</h2>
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
        <h2 class="section-title">🛒 Commandes disponibles à prendre</h2>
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
                        <span class="badge" style="background:#f59e0b">⏳ En attente</span>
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
</main>

<?php include __DIR__ . '/../includes/footer.php'; ?>

<script src="../js/livreur.js?v=<?= filemtime(__DIR__.'/../js/livreur.js') ?>"></script>
<?php endif; ?>
</body>
</html>

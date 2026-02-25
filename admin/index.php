<?php
session_start();
require __DIR__ . '/../db_config.php';

// ── AJAX ACTIONS ─────────────────────────────────────────────────────────────

// Admin login
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admin_login'])) {
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';
    $row   = $pdo->prepare('SELECT id_administrateur, mot_de_passe FROM administrateur WHERE email = ?');
    $row->execute([$email]);
    $admin = $row->fetch();
    if ($admin && password_verify($pass, $admin['mot_de_passe'])) {
        $_SESSION['admin_id']    = $admin['id_administrateur'];
        $_SESSION['admin_email'] = $email;
        header('Location: index.php');
    } else {
        $loginError = 'Email ou mot de passe incorrect.';
    }
}

// Admin logout
if (isset($_GET['logout'])) {
    unset($_SESSION['admin_id'], $_SESSION['admin_email']);
    header('Location: index.php');
    exit;
}

// AJAX: update order status
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['action'])) {
    header('Content-Type: application/json');
    if (empty($_SESSION['admin_id'])) { echo json_encode(['ok'=>false,'error'=>'Non autorisé']); exit; }

    $input = json_decode(file_get_contents('php://input'), true);

    if ($_GET['action'] === 'update_status') {
        $id     = (int) ($input['id_commande'] ?? 0);
        $status = $input['statut'] ?? '';
        $allowed = ['en_attente','en_livraison','livree','annulee'];
        if (!$id || !in_array($status, $allowed)) { echo json_encode(['ok'=>false,'error'=>'Données invalides']); exit; }
        $pdo->prepare('UPDATE commande SET statut_commande=? WHERE id_commande=?')->execute([$status, $id]);
        echo json_encode(['ok'=>true]);
        exit;
    }

    if ($_GET['action'] === 'toggle_item') {
        $type = $input['type'] ?? ''; // 'pizza' or 'boisson'
        $id   = (int)($input['id'] ?? 0);
        if ($type === 'pizza')   { $pdo->prepare('UPDATE pizza   SET active = 1 - active WHERE id_pizza   = ?')->execute([$id]); }
        if ($type === 'boisson') { $pdo->prepare('UPDATE boisson SET active = 1 - active WHERE id_boisson = ?')->execute([$id]); }
        echo json_encode(['ok'=>true]);
        exit;
    }

    if ($_GET['action'] === 'delete_client') {
        $id = (int)($input['id_client'] ?? 0);
        if (!$id) { echo json_encode(['ok'=>false,'error'=>'ID invalide']); exit; }
        try {
            $pdo->prepare('DELETE FROM client WHERE id_client = ?')->execute([$id]);
            echo json_encode(['ok'=>true]);
        } catch (Throwable $e) {
            echo json_encode(['ok'=>false,'error'=>'Ce client a des commandes actives.']);
        }
        exit;
    }

    if ($_GET['action'] === 'create_livreur') {
        $email = trim($input['email'] ?? '');
        $pass  = trim($input['password'] ?? '');
        $zone  = trim($input['zone'] ?? '');
        if (!$email || !$pass) { echo json_encode(['ok'=>false,'error'=>'Email et mot de passe requis']); exit; }
        try {
            $hash = password_hash($pass, PASSWORD_BCRYPT);
            $s = $pdo->prepare('INSERT INTO livreur (email, mot_de_passe, zone) VALUES (?,?,?)');
            $s->execute([$email, $hash, $zone ?: null]);
            echo json_encode(['ok'=>true,'id'=>(int)$pdo->lastInsertId()]);
        } catch (Throwable $e) {
            $msg = str_contains($e->getMessage(),'Duplicate') ? 'Cet email est déjà utilisé.' : 'Erreur serveur.';
            echo json_encode(['ok'=>false,'error'=>$msg]);
        }
        exit;
    }

    if ($_GET['action'] === 'delete_livreur') {
        $id = (int)($input['id_livreur'] ?? 0);
        if (!$id) { echo json_encode(['ok'=>false,'error'=>'ID invalide']); exit; }
        $pdo->prepare('DELETE FROM livreur WHERE id_livreur = ?')->execute([$id]);
        echo json_encode(['ok'=>true]);
        exit;
    }

    if ($_GET['action'] === 'delete_avis') {
        $id = (int)($input['id_avis'] ?? 0);
        if (!$id) { echo json_encode(['ok'=>false,'error'=>'ID invalide']); exit; }
        $pdo->prepare('DELETE FROM avis WHERE id_avis = ?')->execute([$id]);
        echo json_encode(['ok'=>true]);
        exit;
    }

    echo json_encode(['ok'=>false,'error'=>'Action inconnue']);
    exit;
}

// ── GUARD ────────────────────────────────────────────────────────────────────
$isAdmin = !empty($_SESSION['admin_id']);

// ── DATA for current page ─────────────────────────────────────────────────────
$page = $_GET['page'] ?? 'dashboard';
$stats = $orders = $clients = $pizzas = $boissons = [];

if ($isAdmin) {
    // Stats
    $stats['total_orders']   = $pdo->query('SELECT COUNT(*) FROM commande')->fetchColumn();
    $stats['revenue']        = $pdo->query('SELECT COALESCE(SUM(total),0) FROM commande WHERE statut_commande = \'livree\'')->fetchColumn();
    $stats['pending']        = $pdo->query('SELECT COUNT(*) FROM commande WHERE statut_commande = \'en_attente\'')->fetchColumn();
    $stats['total_clients']  = $pdo->query('SELECT COUNT(*) FROM client')->fetchColumn();

    if ($page === 'orders' || $page === 'dashboard') {
        $limit = $page === 'dashboard' ? 'LIMIT 10' : '';
        $orders = $pdo->query("
            SELECT c.id_commande, c.date_commande, c.statut_commande, c.total,
                   cl.prenom, cl.nom, cl.email
            FROM commande c
            JOIN client cl ON cl.id_client = c.id_client
            ORDER BY c.date_commande DESC $limit
        ")->fetchAll();
    }
    if ($page === 'clients') {
        $clients = $pdo->query("
            SELECT id_client, prenom, nom, email, telephone, adresse, created_at,
                   (SELECT COUNT(*) FROM commande WHERE id_client = c.id_client) AS nb_commandes
            FROM client c ORDER BY created_at DESC
        ")->fetchAll();
    }
    if ($page === 'menu') {
        $pizzas  = $pdo->query('SELECT id_pizza,  nom_pizza,  prix_pizza,  active, image_pizza  FROM pizza   ORDER BY id_pizza')->fetchAll();
        $boissons= $pdo->query('SELECT id_boisson,nom_boisson,prix_boisson,active, image_boisson FROM boisson ORDER BY id_boisson')->fetchAll();
    }
    if ($page === 'livreurs') {
        $livreurs = $pdo->query("
            SELECT l.id_livreur, l.email, l.zone, l.created_at,
                   COUNT(lv.id_livraison) AS nb_livraisons
            FROM livreur l
            LEFT JOIN livraison lv ON lv.id_livreur = l.id_livreur
            GROUP BY l.id_livreur ORDER BY l.created_at DESC
        ")->fetchAll();
    }
    if ($page === 'avis') {
        $avis_list = $pdo->query("
            SELECT a.id_avis, a.note, a.commentaire, a.date_avis,
                   COALESCE(c.prenom, a.nom_affiche, 'Anonyme') AS auteur,
                   p.nom_pizza
            FROM avis a
            LEFT JOIN client c ON c.id_client = a.id_client
            LEFT JOIN pizza  p ON p.id_pizza  = a.id_pizza
            ORDER BY a.date_avis DESC
        ")->fetchAll();
    }
}

// ── STATUS HELPERS ────────────────────────────────────────────────────────────
function stBadge(string $s): string {
    $map = [
        'en_attente'   => ['⏳ En attente',   '#f59e0b'],
        'en_livraison' => ['🛵 En livraison',  '#8b5cf6'],
        'livree'       => ['✅ Livrée',        '#10b981'],
        'annulee'      => ['❌ Annulée',       '#ef4444'],
    ];
    [$label,$color] = $map[$s] ?? [ucfirst($s),'#6b7280'];
    return "<span style='display:inline-flex;align-items:center;padding:.2rem .65rem;border-radius:20px;font-size:.75rem;font-weight:700;color:#fff;background:$color;white-space:nowrap'>$label</span>";
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Admin — Pizza House</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<style>
    :root { --red:#E31837; --dark:#1a1a2e; --sidebar-w:240px; }
    *, *::before, *::after { margin:0; padding:0; box-sizing:border-box; }
    body { font-family:'Poppins',sans-serif; background:#f5f6fa; color:#333; min-height:100vh; }

    /* ── LOGIN ── */
    .login-wrap { min-height:100vh; display:flex; align-items:center; justify-content:center; background:linear-gradient(135deg,#1a1a2e,#16213e); }
    .login-card { background:#fff; border-radius:24px; padding:2.5rem 2rem; width:100%; max-width:380px; box-shadow:0 20px 60px rgba(0,0,0,.3); }
    .login-card .brand { text-align:center; font-size:1.5rem; font-weight:900; color:var(--red); margin-bottom:1.5rem; }
    .login-card h2 { font-size:1.1rem; font-weight:700; text-align:center; margin-bottom:1.5rem; color:#444; }
    .lf-group { margin-bottom:1rem; }
    .lf-group label { display:block; font-size:.78rem; font-weight:600; color:#666; margin-bottom:.35rem; text-transform:uppercase; letter-spacing:.04em; }
    .lf-group input { width:100%; padding:.65rem 1rem; border:1.5px solid #e5e5e5; border-radius:10px; font-family:'Poppins',sans-serif; font-size:.9rem; outline:none; transition:border-color .2s; }
    .lf-group input:focus { border-color:var(--red); }
    .lf-error { background:#fef2f2; color:#991b1b; border:1px solid #fca5a5; border-radius:8px; padding:.6rem .9rem; font-size:.82rem; margin-bottom:1rem; }
    .lf-btn { width:100%; padding:.75rem; background:var(--red); color:#fff; border:none; border-radius:12px; font-family:'Poppins',sans-serif; font-size:.95rem; font-weight:700; cursor:pointer; transition:background .2s; }
    .lf-btn:hover { background:#c01020; }

    /* ── LAYOUT ── */
    .shell { display:flex; min-height:100vh; }

    /* ── SIDEBAR ── */
    .sidebar { width:var(--sidebar-w); background:var(--dark); display:flex; flex-direction:column; flex-shrink:0; }
    .sidebar-brand { padding:1.5rem 1.2rem 1rem; font-size:1.15rem; font-weight:900; color:var(--red); letter-spacing:.02em; }
    .sidebar-brand span { color:#fff; font-size:.7rem; font-weight:400; display:block; margin-top:.1rem; opacity:.6; }
    .nav-label { font-size:.65rem; font-weight:700; text-transform:uppercase; letter-spacing:.1em; color:rgba(255,255,255,.3); padding:.6rem 1.2rem .3rem; margin-top:.5rem; }
    .nav-item { display:flex; align-items:center; gap:.7rem; padding:.7rem 1.2rem; text-decoration:none; color:rgba(255,255,255,.65); font-size:.88rem; font-weight:500; cursor:pointer; transition:all .15s; border-left:3px solid transparent; }
    .nav-item:hover { background:rgba(255,255,255,.06); color:#fff; }
    .nav-item.active { background:rgba(227,24,55,.15); color:var(--red); border-left-color:var(--red); font-weight:700; }
    .nav-item .ico { font-size:1.1rem; width:20px; text-align:center; }
    .sidebar-footer { margin-top:auto; padding:1.2rem; border-top:1px solid rgba(255,255,255,.06); }
    .logout-btn { display:flex; align-items:center; gap:.6rem; color:rgba(255,255,255,.4); font-size:.82rem; text-decoration:none; padding:.5rem; border-radius:8px; transition:all .2s; }
    .logout-btn:hover { color:#ef4444; background:rgba(239,68,68,.08); }

    /* ── MAIN ── */
    .main { flex:1; display:flex; flex-direction:column; overflow:hidden; }
    .topbar { background:#fff; padding:.9rem 1.8rem; display:flex; align-items:center; justify-content:space-between; box-shadow:0 1px 0 #eee; }
    .topbar h1 { font-size:1.1rem; font-weight:800; }
    .topbar-meta { font-size:.8rem; color:#aaa; }
    .content { padding:1.5rem 1.8rem; flex:1; overflow-y:auto; }

    /* ── STAT CARDS ── */
    .stats-grid { display:grid; grid-template-columns:repeat(4,1fr); gap:1rem; margin-bottom:1.5rem; }
    @media(max-width:900px) { .stats-grid { grid-template-columns:repeat(2,1fr); } }
    .stat-card { background:#fff; border-radius:16px; padding:1.2rem 1.4rem; box-shadow:0 2px 12px rgba(0,0,0,.06); display:flex; flex-direction:column; gap:.4rem; }
    .stat-card .st-icon { font-size:1.8rem; }
    .stat-card .st-val  { font-size:1.6rem; font-weight:900; color:var(--dark); line-height:1; }
    .stat-card .st-lbl  { font-size:.78rem; color:#aaa; font-weight:500; }
    .stat-card.accent   { background:var(--red); }
    .stat-card.accent .st-val, .stat-card.accent .st-lbl { color:#fff; }

    /* ── TABLE ── */
    .section-card { background:#fff; border-radius:16px; box-shadow:0 2px 12px rgba(0,0,0,.06); overflow:hidden; margin-bottom:1.5rem; }
    .section-head { padding:1rem 1.4rem; border-bottom:1px solid #f0f0f0; display:flex; align-items:center; justify-content:space-between; }
    .section-head h3 { font-size:.95rem; font-weight:800; }
    .tbl { width:100%; border-collapse:collapse; }
    .tbl th { padding:.6rem 1rem; text-align:left; font-size:.72rem; font-weight:700; text-transform:uppercase; letter-spacing:.06em; color:#aaa; background:#fafafa; border-bottom:1px solid #f0f0f0; white-space:nowrap; }
    .tbl td { padding:.7rem 1rem; font-size:.85rem; border-bottom:1px solid #f7f7f7; vertical-align:middle; }
    .tbl tr:last-child td { border-bottom:none; }
    .tbl tr:hover td { background:#fafafa; }

    /* ── STATUS SELECT ── */
    .status-select { border:1.5px solid #e5e5e5; border-radius:8px; padding:.3rem .5rem; font-family:'Poppins',sans-serif; font-size:.8rem; font-weight:600; outline:none; cursor:pointer; background:#fff; transition:border-color .2s; }
    .status-select:focus { border-color:var(--red); }

    /* ── TOGGLE ── */
    .toggle-wrap { display:flex; align-items:center; gap:.5rem; }
    .toggle { position:relative; width:40px; height:22px; }
    .toggle input { opacity:0; width:0; height:0; }
    .toggle-slider { position:absolute; inset:0; background:#ccc; border-radius:22px; cursor:pointer; transition:background .2s; }
    .toggle-slider::before { content:''; position:absolute; width:16px; height:16px; left:3px; top:3px; background:#fff; border-radius:50%; transition:transform .2s; }
    .toggle input:checked + .toggle-slider { background:var(--red); }
    .toggle input:checked + .toggle-slider::before { transform:translateX(18px); }

    /* ── MENU GRID ── */
    .menu-grid { display:grid; grid-template-columns:repeat(auto-fill,minmax(200px,1fr)); gap:1rem; padding:1rem 1.4rem; }
    .menu-item { border:1.5px solid #f0f0f0; border-radius:12px; overflow:hidden; transition:box-shadow .2s; }
    .menu-item.inactive { opacity:.5; filter:grayscale(.8); }
    .menu-item:hover { box-shadow:0 4px 16px rgba(0,0,0,.08); }
    .menu-img { width:100%; height:110px; object-fit:cover; background:#f5f5f5; }
    .menu-info { padding:.7rem; }
    .menu-name { font-size:.85rem; font-weight:700; margin-bottom:.3rem; white-space:nowrap; overflow:hidden; text-overflow:ellipsis; }
    .menu-price { font-size:.82rem; color:var(--red); font-weight:700; margin-bottom:.5rem; }
    .menu-foot { display:flex; align-items:center; justify-content:space-between; font-size:.75rem; color:#999; }

    /* ── ICON BTN ── */
    .icon-btn { border:none; background:none; cursor:pointer; font-size:1rem; padding:.3rem; border-radius:6px; transition:background .15s; }
    .icon-btn:hover { background:#f0f0f0; }
    .del-btn { color:#ef4444; }
    .del-btn:hover { background:#fef2f2; }

    /* ── SECTION TITLE ── */
    .section-tab { display:flex; gap:.5rem; margin-bottom:1rem; }
    .stab { padding:.4rem .9rem; border-radius:20px; font-size:.82rem; font-weight:600; background:#f0f0f0; color:#666; cursor:pointer; border:none; font-family:'Poppins',sans-serif; transition:all .15s; }
    .stab.active { background:var(--red); color:#fff; }

    .empty-state { padding:3rem; text-align:center; color:#ccc; font-size:.9rem; }

    /* ── MOBILE HAMBURGER ── */
    .burger { display:none; background:none; border:none; cursor:pointer; padding:.4rem; flex-direction:column; gap:5px; }
    .burger span { display:block; width:22px; height:2px; background:#fff; border-radius:2px; transition:all .3s; }

    /* ── RESPONSIVE ── */
    @media(max-width:768px) {
        :root { --sidebar-w: 220px; }
        .burger { display:flex; }
        .sidebar {
            position: fixed; top:0; left:0; bottom:0; z-index:1000;
            transform: translateX(-100%); transition: transform .3s;
        }
        .sidebar.open { transform: translateX(0); }
        .sidebar-overlay {
            display:none; position:fixed; inset:0; background:rgba(0,0,0,.45); z-index:999;
        }
        .sidebar-overlay.open { display:block; }
        .main { width:100%; overflow-x:hidden; }
        .topbar { padding:.8rem 1rem; gap:.6rem; flex-wrap:wrap; }
        .topbar h1 { font-size:.95rem; }
        .content { padding:1rem .8rem; }
        .stats-grid { grid-template-columns:repeat(2,1fr); gap:.7rem; }
        .tbl th, .tbl td { padding:.5rem .7rem; font-size:.78rem; }
        .section-card { overflow-x:auto; }
        .section-card > .tbl { min-width:600px; }
        .menu-grid { grid-template-columns:repeat(2,1fr); padding:.8rem; }
        .section-head { padding:.8rem 1rem; flex-wrap:wrap; gap:.5rem; }
        .stab { padding:.35rem .7rem; font-size:.78rem; }
    }
    @media(max-width:480px) {
        .stats-grid { grid-template-columns:1fr 1fr; }
        .stat-card .st-val { font-size:1.3rem; }
        .menu-grid { grid-template-columns:1fr 1fr; }
        .topbar-meta { display:none; }
    }
</style>
</head>
<body>

<?php if (!$isAdmin): ?>
<!-- ═══════════════════════════════════ LOGIN ═══════════════════════════════ -->
<div class="login-wrap">
    <div class="login-card">
        <div class="brand">🍕 PIZZA HOUSE</div>
        <h2>Panel Administrateur</h2>
        <?php if (!empty($loginError)): ?>
            <div class="lf-error"><?= htmlspecialchars($loginError) ?></div>
        <?php endif; ?>
        <form method="POST">
            <div class="lf-group">
                <label>Email</label>
                <input type="email" name="email" required autofocus placeholder="admin@pizza.ma">
            </div>
            <div class="lf-group">
                <label>Mot de passe</label>
                <input type="password" name="password" required placeholder="••••••••">
            </div>
            <button class="lf-btn" type="submit" name="admin_login">Se connecter</button>
        </form>
    </div>
</div>

<?php else: ?>
<!-- ════════════════════════════════ DASHBOARD ══════════════════════════════ -->
<div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>
<div class="shell">

    <!-- Sidebar -->
    <aside class="sidebar" id="mainSidebar">
        <div class="sidebar-brand">🍕 PIZZA HOUSE<span>Administration</span></div>
        <div class="nav-label">Navigation</div>
        <a href="index.php?page=dashboard" class="nav-item <?= $page==='dashboard'?'active':'' ?>"><span class="ico">📊</span> Tableau de bord</a>
        <a href="index.php?page=orders"    class="nav-item <?= $page==='orders'   ?'active':'' ?>"><span class="ico">📦</span> Commandes
            <?php if ($stats['pending'] > 0): ?><span style="margin-left:auto;background:var(--red);color:#fff;font-size:.65rem;padding:.1rem .45rem;border-radius:20px;font-weight:800"><?= $stats['pending'] ?></span><?php endif; ?>
        </a>
        <a href="index.php?page=clients"   class="nav-item <?= $page==='clients'  ?'active':'' ?>"><span class="ico">👥</span> Clients</a>
        <a href="index.php?page=menu"      class="nav-item <?= $page==='menu'     ?'active':'' ?>"><span class="ico">🍕</span> Menu</a>
        <a href="index.php?page=livreurs"  class="nav-item <?= $page==='livreurs' ?'active':'' ?>"><span class="ico">🛵</span> Livreurs</a>
        <a href="index.php?page=avis"      class="nav-item <?= $page==='avis'     ?'active':'' ?>"><span class="ico">⭐</span> Avis clients</a>
        <div class="sidebar-footer">
            <a href="index.php?logout=1" class="logout-btn"><span>🚪</span> Déconnexion</a>
        </div>
    </aside>

    <!-- Main -->
    <div class="main">
        <div class="topbar">
            <button class="burger" onclick="toggleSidebar()" aria-label="Menu"><span></span><span></span><span></span></button>
            <h1>
                <?= match($page) {
                    'dashboard' => '📊 Tableau de bord',
                    'orders'    => '📦 Commandes',
                    'clients'   => '👥 Clients',
                    'avis'      => '⭐ Avis clients',
                    'menu'      => '🍕 Gestion du menu',
                    default     => 'Admin'
                } ?>
            </h1>
            <span class="topbar-meta"><?= htmlspecialchars($_SESSION['admin_email']) ?> — <?= date('d/m/Y H:i') ?></span>
        </div>

        <div class="content">

        <?php if ($page === 'dashboard'): ?>
        <!-- ── STATS ── -->
        <div class="stats-grid">
            <div class="stat-card accent">
                <div class="st-icon">📦</div>
                <div class="st-val"><?= $stats['total_orders'] ?></div>
                <div class="st-lbl">Commandes totales</div>
            </div>
            <div class="stat-card">
                <div class="st-icon">💰</div>
                <div class="st-val"><?= number_format($stats['revenue'], 0) ?> DH</div>
                <div class="st-lbl">Chiffre d'affaires</div>
            </div>
            <div class="stat-card">
                <div class="st-icon">⏳</div>
                <div class="st-val"><?= $stats['pending'] ?></div>
                <div class="st-lbl">En attente</div>
            </div>
            <div class="stat-card">
                <div class="st-icon">👥</div>
                <div class="st-val"><?= $stats['total_clients'] ?></div>
                <div class="st-lbl">Clients inscrits</div>
            </div>
        </div>

        <!-- ── RECENT ORDERS ── -->
        <div class="section-card">
            <div class="section-head">
                <h3>Commandes récentes</h3>
                <a href="index.php?page=orders" style="font-size:.8rem;color:var(--red);text-decoration:none;font-weight:700">Voir tout →</a>
            </div>
            <?php if (empty($orders)): ?>
                <div class="empty-state">Aucune commande pour le moment.</div>
            <?php else: ?>
            <div style="overflow-x:auto">
            <table class="tbl">
                <tr><th>#</th><th>Client</th><th>Date</th><th>Total</th><th>Statut</th><th>Action</th></tr>
                <?php foreach ($orders as $o): ?>
                <tr>
                    <td style="font-weight:700">#<?= $o['id_commande'] ?></td>
                    <td><?= htmlspecialchars($o['prenom'].' '.$o['nom']) ?><br><span style="color:#aaa;font-size:.75rem"><?= htmlspecialchars($o['email']) ?></span></td>
                    <td style="color:#888;font-size:.8rem;white-space:nowrap"><?= date('d/m/Y H:i', strtotime($o['date_commande'])) ?></td>
                    <td style="font-weight:700;color:var(--red)"><?= number_format($o['total'],2) ?> DH</td>
                    <td><?= stBadge($o['statut_commande']) ?></td>
                    <td>
                        <select class="status-select" onchange="updateStatus(<?= $o['id_commande'] ?>, this)">
                            <?php foreach (['en_attente'=>'En attente','en_livraison'=>'En livraison','livree'=>'Livrée','annulee'=>'Annulée'] as $v=>$l): ?>
                            <option value="<?= $v ?>" <?= $o['statut_commande']===$v?'selected':'' ?>><?= $l ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                </tr>
                <?php endforeach; ?>
            </table>
            </div>
            <?php endif; ?>
        </div>

        <?php elseif ($page === 'orders'): ?>
        <!-- ════ ALL ORDERS ════ -->
        <div class="section-card">
            <div class="section-head"><h3>Toutes les commandes (<?= count($orders) ?>)</h3></div>
            <?php if (empty($orders)): ?>
                <div class="empty-state">Aucune commande.</div>
            <?php else: ?>
            <div style="overflow-x:auto">
            <table class="tbl">
                <tr><th>#</th><th>Client</th><th>Date</th><th>Total</th><th>Statut</th><th>Modifier statut</th></tr>
                <?php foreach ($orders as $o): ?>
                <tr id="row-<?= $o['id_commande'] ?>">
                    <td style="font-weight:700">#<?= $o['id_commande'] ?></td>
                    <td><?= htmlspecialchars($o['prenom'].' '.$o['nom']) ?><br><span style="color:#aaa;font-size:.75rem"><?= htmlspecialchars($o['email']) ?></span></td>
                    <td style="color:#888;font-size:.8rem;white-space:nowrap"><?= date('d/m/Y H:i', strtotime($o['date_commande'])) ?></td>
                    <td style="font-weight:700;color:var(--red)"><?= number_format($o['total'],2) ?> DH</td>
                    <td class="badge-cell-<?= $o['id_commande'] ?>"><?= stBadge($o['statut_commande']) ?></td>
                    <td>
                        <select class="status-select" onchange="updateStatus(<?= $o['id_commande'] ?>, this)">
                            <?php foreach (['en_attente'=>'En attente','en_livraison'=>'En livraison','livree'=>'Livrée','annulee'=>'Annulée'] as $v=>$l): ?>
                            <option value="<?= $v ?>" <?= $o['statut_commande']===$v?'selected':'' ?>><?= $l ?></option>
                            <?php endforeach; ?>
                        </select>
                    </td>
                </tr>
                <?php endforeach; ?>
            </table>
            </div>
            <?php endif; ?>
        </div>

        <?php elseif ($page === 'clients'): ?>
        <!-- ════ CLIENTS ════ -->
        <div class="section-card">
            <div class="section-head"><h3>Clients inscrits (<?= count($clients) ?>)</h3></div>
            <?php if (empty($clients)): ?>
                <div class="empty-state">Aucun client inscrit.</div>
            <?php else: ?>
            <div style="overflow-x:auto">
            <table class="tbl">
                <tr><th>#</th><th>Nom</th><th>Email</th><th>Téléphone</th><th>Adresse</th><th>Commandes</th><th>Inscrit le</th><th></th></tr>
                <?php foreach ($clients as $c): ?>
                <tr id="client-<?= $c['id_client'] ?>">
                    <td style="color:#aaa"><?= $c['id_client'] ?></td>
                    <td style="font-weight:600"><?= htmlspecialchars($c['prenom'].' '.$c['nom']) ?></td>
                    <td style="font-size:.82rem"><?= htmlspecialchars($c['email']) ?></td>
                    <td style="font-size:.82rem"><?= htmlspecialchars($c['telephone'] ?? '—') ?></td>
                    <td style="font-size:.8rem;max-width:160px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= htmlspecialchars($c['adresse'] ?? '—') ?></td>
                    <td style="text-align:center"><span style="background:#f0f0f0;padding:.2rem .6rem;border-radius:20px;font-size:.78rem;font-weight:700"><?= $c['nb_commandes'] ?></span></td>
                    <td style="font-size:.78rem;color:#aaa;white-space:nowrap"><?= date('d/m/Y', strtotime($c['created_at'])) ?></td>
                    <td><button class="icon-btn del-btn" title="Supprimer" onclick="deleteClient(<?= $c['id_client'] ?>, this)">🗑️</button></td>
                </tr>
                <?php endforeach; ?>
            </table>
            </div>
            <?php endif; ?>
        </div>

        <?php elseif ($page === 'menu'): ?>
        <!-- ════ MENU ════ -->
        <div class="section-tab" id="menuTabs">
            <button class="stab active" onclick="showTab('tab-pizza',this)">🍕 Pizzas (<?= count($pizzas) ?>)</button>
            <button class="stab"        onclick="showTab('tab-boisson',this)">🥤 Boissons (<?= count($boissons) ?>)</button>
        </div>

        <div id="tab-pizza">
            <div class="section-card">
                <div class="section-head"><h3>Pizzas</h3><span style="font-size:.8rem;color:#aaa">Activez/désactivez la visibilité sur le menu</span></div>
                <div class="menu-grid">
                    <?php foreach ($pizzas as $p): ?>
                    <div class="menu-item <?= $p['active']?'':'inactive' ?>" id="pizza-<?= $p['id_pizza'] ?>">
                        <img class="menu-img" src="<?= htmlspecialchars($p['image_pizza'] ?: 'https://placehold.co/200x110?text=Pizza') ?>" alt="" loading="lazy" onerror="this.src='https://placehold.co/200x110?text=Pizza'">
                        <div class="menu-info">
                            <div class="menu-name" title="<?= htmlspecialchars($p['nom_pizza']) ?>"><?= htmlspecialchars($p['nom_pizza']) ?></div>
                            <div class="menu-price"><?= number_format($p['prix_pizza'],2) ?> DH</div>
                            <div class="menu-foot">
                                <span><?= $p['active'] ? '✅ Visible' : '🚫 Masqué' ?></span>
                                <label class="toggle"><input type="checkbox" <?= $p['active']?'checked':'' ?> onchange="toggleItem('pizza',<?= $p['id_pizza'] ?>,this)"><span class="toggle-slider"></span></label>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div id="tab-boisson" style="display:none">
            <div class="section-card">
                <div class="section-head"><h3>Boissons</h3><span style="font-size:.8rem;color:#aaa">Activez/désactivez la visibilité sur le menu</span></div>
                <div class="menu-grid">
                    <?php foreach ($boissons as $b): ?>
                    <div class="menu-item <?= $b['active']?'':'inactive' ?>" id="boisson-<?= $b['id_boisson'] ?>">
                        <img class="menu-img" src="<?= htmlspecialchars($b['image_boisson'] ?: 'https://placehold.co/200x110?text=Boisson') ?>" alt="" loading="lazy" onerror="this.src='https://placehold.co/200x110?text=Boisson'">
                        <div class="menu-info">
                            <div class="menu-name" title="<?= htmlspecialchars($b['nom_boisson']) ?>"><?= htmlspecialchars($b['nom_boisson']) ?></div>
                            <div class="menu-price"><?= number_format($b['prix_boisson'],2) ?> DH</div>
                            <div class="menu-foot">
                                <span><?= $b['active'] ? '✅ Visible' : '🚫 Masqué' ?></span>
                                <label class="toggle"><input type="checkbox" <?= $b['active']?'checked':'' ?> onchange="toggleItem('boisson',<?= $b['id_boisson'] ?>,this)"><span class="toggle-slider"></span></label>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <?php elseif ($page === 'livreurs'): ?>
        <!-- ════ LIVREURS ════ -->
        <!-- Create form -->
        <div class="section-card" style="margin-bottom:1.5rem">
            <div class="section-head"><h3>➕ Ajouter un livreur</h3></div>
            <div style="padding:1.2rem 1.4rem">
                <div style="display:grid;grid-template-columns:1fr 1fr 1fr auto;gap:.8rem;align-items:end">
                    <div>
                        <label style="font-size:.72rem;font-weight:700;color:#aaa;text-transform:uppercase;letter-spacing:.05em;display:block;margin-bottom:.3rem">Email *</label>
                        <input id="lvEmail" type="email" placeholder="livreur@pizza.ma" style="width:100%;padding:.55rem .9rem;border:1.5px solid #e5e5e5;border-radius:9px;font-family:'Poppins',sans-serif;font-size:.88rem;outline:none">
                    </div>
                    <div>
                        <label style="font-size:.72rem;font-weight:700;color:#aaa;text-transform:uppercase;letter-spacing:.05em;display:block;margin-bottom:.3rem">Mot de passe *</label>
                        <input id="lvPass" type="text" placeholder="Ex: Livreur123!" style="width:100%;padding:.55rem .9rem;border:1.5px solid #e5e5e5;border-radius:9px;font-family:'Poppins',sans-serif;font-size:.88rem;outline:none">
                    </div>
                    <div>
                        <label style="font-size:.72rem;font-weight:700;color:#aaa;text-transform:uppercase;letter-spacing:.05em;display:block;margin-bottom:.3rem">Zone</label>
                        <input id="lvZone" type="text" placeholder="Ex: Casablanca Centre" style="width:100%;padding:.55rem .9rem;border:1.5px solid #e5e5e5;border-radius:9px;font-family:'Poppins',sans-serif;font-size:.88rem;outline:none">
                    </div>
                    <button id="lvCreateBtn" onclick="createLivreur()" style="padding:.6rem 1.2rem;background:var(--red);color:#fff;border:none;border-radius:9px;font-family:'Poppins',sans-serif;font-size:.88rem;font-weight:700;cursor:pointer;white-space:nowrap">Créer</button>
                </div>
                <div id="lvError" style="display:none;margin-top:.6rem;padding:.5rem .8rem;background:#fef2f2;color:#991b1b;border-radius:7px;font-size:.82rem"></div>
            </div>
        </div>

        <div class="section-card">
            <div class="section-head"><h3>Livreurs (<?= count($livreurs ?? []) ?>)</h3></div>
            <?php if (empty($livreurs)): ?>
                <div class="empty-state">Aucun livreur enregistré.</div>
            <?php else: ?>
            <div style="overflow-x:auto">
            <table class="tbl" id="livreursTable">
                <tr><th>#</th><th>Email</th><th>Zone</th><th>Livraisons</th><th>Créé le</th><th></th></tr>
                <?php foreach ($livreurs as $lv): ?>
                <tr id="lv-<?= $lv['id_livreur'] ?>">
                    <td style="color:#aaa"><?= $lv['id_livreur'] ?></td>
                    <td style="font-weight:600"><?= htmlspecialchars($lv['email']) ?></td>
                    <td><?= htmlspecialchars($lv['zone'] ?? '—') ?></td>
                    <td style="text-align:center"><span style="background:#f0f0f0;padding:.2rem .6rem;border-radius:20px;font-size:.78rem;font-weight:700"><?= $lv['nb_livraisons'] ?></span></td>
                    <td style="font-size:.78rem;color:#aaa;white-space:nowrap"><?= date('d/m/Y', strtotime($lv['created_at'])) ?></td>
                    <td><button class="icon-btn del-btn" onclick="deleteLivreur(<?= $lv['id_livreur'] ?>, this)" title="Supprimer">🗑️</button></td>
                </tr>
                <?php endforeach; ?>
            </table>
            </div>
            <?php endif; ?>
        </div>

        <?php elseif ($page === 'avis'): ?>
        <!-- ════ AVIS CLIENTS ════ -->
        <div class="section-card">
            <div class="section-head"><h3>Avis clients (<?= count($avis_list ?? []) ?>)</h3></div>
            <?php if (empty($avis_list)): ?>
                <div class="empty-state">Aucun avis pour l'instant.</div>
            <?php else: ?>
            <div style="overflow-x:auto">
            <table class="tbl" id="avisTable">
                <tr><th>#</th><th>Pizza</th><th>Auteur</th><th>Note</th><th>Commentaire</th><th>Date</th><th></th></tr>
                <?php foreach ($avis_list as $av): ?>
                <?php
                    $stars = '';
                    for ($i=1;$i<=5;$i++) $stars .= $i<=$av['note'] ? '★' : '☆';
                ?>
                <tr id="avis-<?= $av['id_avis'] ?>">
                    <td style="color:#aaa"><?= $av['id_avis'] ?></td>
                    <td style="font-weight:600"><?= htmlspecialchars($av['nom_pizza'] ?? '—') ?></td>
                    <td><?= htmlspecialchars($av['auteur']) ?></td>
                    <td style="color:#f59e0b;letter-spacing:.1em;font-size:1rem"><?= $stars ?> <span style="color:#888;font-size:.78rem">(<?= $av['note'] ?>/5)</span></td>
                    <td style="max-width:280px;white-space:normal;font-size:.85rem"><?= htmlspecialchars($av['commentaire']) ?></td>
                    <td style="font-size:.78rem;color:#aaa;white-space:nowrap"><?= date('d/m/Y H:i', strtotime($av['date_avis'])) ?></td>
                    <td><button class="icon-btn del-btn" onclick="deleteAvis(<?= $av['id_avis'] ?>, this)" title="Supprimer">🗑️</button></td>
                </tr>
                <?php endforeach; ?>
            </table>
            </div>
            <?php endif; ?>
        </div>

        <?php endif; ?>

        </div><!-- /content -->
    </div><!-- /main -->
</div><!-- /shell -->

<script>
    // Update order status
    function updateStatus(id, sel) {
        const orig = sel.dataset.orig || sel.querySelector('[selected]')?.value || sel.value;
        fetch('index.php?action=update_status', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id_commande: id, statut: sel.value })
        })
        .then(r => r.json())
        .then(d => {
            if (d.ok) {
                // Update badge in the same row if present
                const cell = document.querySelector('.badge-cell-' + id);
                if (cell) {
                    const map = { en_attente:'⏳ En attente', en_livraison:'🛵 En livraison', livree:'✅ Livrée', annulee:'❌ Annulée' };
                    const colors = { en_attente:'#f59e0b', en_livraison:'#8b5cf6', livree:'#10b981', annulee:'#ef4444' };
                    cell.innerHTML = `<span style="display:inline-flex;align-items:center;padding:.2rem .65rem;border-radius:20px;font-size:.75rem;font-weight:700;color:#fff;background:${colors[sel.value]};white-space:nowrap">${map[sel.value]}</span>`;
                }
            } else {
                alert('Erreur: ' + (d.error || 'Impossible de mettre à jour'));
                sel.value = orig;
            }
        })
        .catch(() => { alert('Erreur réseau'); sel.value = orig; });
        sel.dataset.orig = sel.value;
    }

    // Toggle pizza/boisson visibility
    function toggleItem(type, id, checkbox) {
        const card = document.getElementById(type + '-' + id);
        fetch('index.php?action=toggle_item', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ type, id })
        })
        .then(r => r.json())
        .then(d => {
            if (d.ok) {
                const active = checkbox.checked;
                card.classList.toggle('inactive', !active);
                card.querySelector('.menu-foot span').textContent = active ? '✅ Visible' : '🚫 Masqué';
            } else {
                checkbox.checked = !checkbox.checked;
                alert('Erreur lors de la mise à jour.');
            }
        })
        .catch(() => { checkbox.checked = !checkbox.checked; alert('Erreur réseau.'); });
    }

    // Delete client
    function deleteClient(id, btn) {
        if (!confirm('Supprimer ce client ? Cette action est irréversible.')) return;
        btn.disabled = true;
        fetch('index.php?action=delete_client', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id_client: id })
        })
        .then(r => r.json())
        .then(d => {
            if (d.ok) {
                document.getElementById('client-' + id)?.remove();
            } else {
                alert(d.error || 'Impossible de supprimer.');
                btn.disabled = false;
            }
        })
        .catch(() => { alert('Erreur réseau.'); btn.disabled = false; });
    }

    // Menu tab switch
    function showTab(tabId, btn) {
        document.querySelectorAll('#menuTabs .stab').forEach(b => b.classList.remove('active'));
        btn.classList.add('active');
        ['tab-pizza','tab-boisson'].forEach(t => {
            document.getElementById(t).style.display = t === tabId ? '' : 'none';
        });
    }

    // Create livreur
    function createLivreur() {
        const email = document.getElementById('lvEmail').value.trim();
        const pass  = document.getElementById('lvPass').value.trim();
        const zone  = document.getElementById('lvZone').value.trim();
        const errEl = document.getElementById('lvError');
        const btn   = document.getElementById('lvCreateBtn');
        errEl.style.display = 'none';
        if (!email || !pass) { errEl.textContent = 'Email et mot de passe sont requis.'; errEl.style.display = 'block'; return; }
        btn.disabled = true; btn.textContent = '...';
        fetch('index.php?action=create_livreur', {
            method: 'POST', headers: {'Content-Type':'application/json'},
            body: JSON.stringify({ email, password: pass, zone })
        })
        .then(r => r.json())
        .then(d => {
            if (d.ok) {
                // Add row to table
                const tbody = document.querySelector('#livreursTable') || null;
                if (tbody) {
                    const today = new Date().toLocaleDateString('fr-FR');
                    const tr = document.createElement('tr');
                    tr.id = 'lv-' + d.id;
                    tr.innerHTML = `<td style="color:#aaa">${d.id}</td><td style="font-weight:600">${email}</td><td>${zone||'—'}</td><td style="text-align:center"><span style="background:#f0f0f0;padding:.2rem .6rem;border-radius:20px;font-size:.78rem;font-weight:700">0</span></td><td style="font-size:.78rem;color:#aaa">${today}</td><td><button class="icon-btn del-btn" onclick="deleteLivreur(${d.id},this)" title="Supprimer">🗑️</button></td>`;
                    tbody.querySelector('tbody')?.appendChild(tr) || tbody.appendChild(tr);
                }
                document.getElementById('lvEmail').value = '';
                document.getElementById('lvPass').value  = '';
                document.getElementById('lvZone').value  = '';
            } else {
                errEl.textContent = d.error || 'Erreur.'; errEl.style.display = 'block';
            }
            btn.disabled = false; btn.textContent = 'Créer';
        })
        .catch(() => { errEl.textContent = 'Erreur réseau.'; errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Créer'; });
    }

    // Delete livreur
    function deleteLivreur(id, btn) {
        if (!confirm('Supprimer ce livreur ?')) return;
        btn.disabled = true;
        fetch('index.php?action=delete_livreur', {
            method: 'POST', headers: {'Content-Type':'application/json'},
            body: JSON.stringify({ id_livreur: id })
        })
        .then(r => r.json())
        .then(d => {
            if (d.ok) { document.getElementById('lv-' + id)?.remove(); }
            else { alert(d.error || 'Erreur.'); btn.disabled = false; }
        })
        .catch(() => { alert('Erreur réseau.'); btn.disabled = false; });
    }
</script>
<?php endif; ?>
<script>
function deleteAvis(id, btn) {
    if (!confirm('Supprimer cet avis ?')) return;
    btn.disabled = true;
    fetch('index.php?action=delete_avis', {
        method: 'POST',
        headers: {'Content-Type':'application/json'},
        body: JSON.stringify({id_avis: id})
    })
    .then(r => r.json())
    .then(d => {
        if (d.ok) { document.getElementById('avis-'+id)?.remove(); }
        else { alert('Erreur: '+(d.error||'Impossible de supprimer')); btn.disabled=false; }
    })
    .catch(() => { alert('Erreur réseau.'); btn.disabled=false; });
}
function toggleSidebar(){
    document.getElementById('mainSidebar').classList.toggle('open');
    document.getElementById('sidebarOverlay').classList.toggle('open');
}
function closeSidebar(){
    document.getElementById('mainSidebar').classList.remove('open');
    document.getElementById('sidebarOverlay').classList.remove('open');
}
</script>
</body>
</html>

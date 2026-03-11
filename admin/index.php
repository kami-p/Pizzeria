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
        $nom    = trim($input['nom'] ?? '');
        $prenom = trim($input['prenom'] ?? '');
        $email  = trim($input['email'] ?? '');
        $pass   = trim($input['password'] ?? '');
        $tel    = trim($input['telephone'] ?? '');
        $zone   = trim($input['zone'] ?? '');
        if (!$nom || !$prenom || !$email || !$pass) { 
            echo json_encode(['ok'=>false,'error'=>'Nom, prénom, email et mot de passe requis']); 
            exit; 
        }
        try {
            $hash = password_hash($pass, PASSWORD_BCRYPT);
            $s = $pdo->prepare('INSERT INTO livreur (nom, prenom, telephone, email, mot_de_passe, zone) VALUES (?,?,?,?,?,?)');
            $s->execute([$nom, $prenom, $tel ?: null, $email, $hash, $zone ?: null]);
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
            SELECT id_client, prenom, nom, email, telephone, adresse, date_inscription,
                   (SELECT COUNT(*) FROM commande WHERE id_client = c.id_client) AS nb_commandes
            FROM client c ORDER BY date_inscription DESC
        ")->fetchAll();
    }
    if ($page === 'menu') {
        $pizzas  = $pdo->query('SELECT id_pizza,  nom_pizza,  prix_pizza, image_pizza  FROM pizza   ORDER BY id_pizza')->fetchAll();
        $boissons= $pdo->query('SELECT id_boisson,nom_boisson,prix_boisson, image_boisson FROM boisson ORDER BY id_boisson')->fetchAll();
    }
    if ($page === 'livreurs') {
        $livreurs = $pdo->query("
            SELECT l.id_livreur, l.nom, l.prenom, l.telephone, l.email, l.zone, l.date_recrutement,
                   COUNT(lv.id_livraison) AS nb_livraisons
            FROM livreur l
            LEFT JOIN livraison lv ON lv.id_livreur = l.id_livreur
            GROUP BY l.id_livreur ORDER BY l.date_recrutement DESC
        ")->fetchAll();
    }
    if ($page === 'avis') {
        $avis_list = $pdo->query("
            SELECT a.id_avis, a.note, a.commentaire, a.date_avis,
                   COALESCE(c.prenom, 'Anonyme') AS auteur,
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
        'en_livraison' => ['🚗 En livraison',  '#8b5cf6'],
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
<link rel="stylesheet" href="../css/admin.css?v=<?= filemtime(__DIR__.'/../css/admin.css') ?>">
</head>
<body>

<?php if (!$isAdmin): ?>
<!-- ?.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.? LOGIN ?.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.? -->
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
                <input type="password" name="password" required>
            </div>
            <button class="lf-btn" type="submit" name="admin_login">Se connecter</button>
        </form>
    </div>
</div>

<?php else: ?>
<!-- ?.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.? DASHBOARD ?.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.??.? -->
<div class="sidebar-overlay" id="sidebarOverlay" onclick="closeSidebar()"></div>
<div class="shell">

    <!-- Sidebar -->
    <aside class="sidebar" id="mainSidebar">
        <div class="sidebar-brand">🍕 PIZZA HOUSE<span>Administration</span></div>
        <div class="nav-label">Navigation</div>
        <a href="index.php?page=dashboard" class="nav-item <?= $page==='dashboard'?'active':'' ?>"><span class="ico">📊</span> Tableau de bord</a>
        <a href="index.php?page=orders"    class="nav-item <?= $page==='orders'   ?'active':'' ?>"><span class="ico">📋</span> Commandes
            <?php if ($stats['pending'] > 0): ?><span style="margin-left:auto;background:var(--red);color:#fff;font-size:.65rem;padding:.1rem .45rem;border-radius:20px;font-weight:800"><?= $stats['pending'] ?></span><?php endif; ?>
        </a>
        <a href="index.php?page=clients"   class="nav-item <?= $page==='clients'  ?'active':'' ?>"><span class="ico">👤</span> Clients</a>
        <a href="index.php?page=menu"      class="nav-item <?= $page==='menu'     ?'active':'' ?>"><span class="ico">🍕</span> Menu</a>
        <a href="index.php?page=livreurs"  class="nav-item <?= $page==='livreurs' ?'active':'' ?>"><span class="ico">🚗</span> Livreurs</a>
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
                    'orders'    => '📋 Commandes',
                    'clients'   => '👤 Clients',
                    'avis'      => '? Avis clients',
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
                <div class="st-icon">📋</div>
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
                <div class="st-icon">�</div>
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
        <!-- ?.??.??.??.? ALL ORDERS ?.??.??.??.? -->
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
        <!-- ?.??.??.??.? CLIENTS ?.??.??.??.? -->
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
                    <td style="font-size:.78rem;color:#aaa;white-space:nowrap"><?= date('d/m/Y', strtotime($c['date_inscription'])) ?></td>
                    <td><button class="icon-btn del-btn" title="Supprimer" onclick="deleteClient(<?= $c['id_client'] ?>, this)">🗑️</button></td>
                </tr>
                <?php endforeach; ?>
            </table>
            </div>
            <?php endif; ?>
        </div>

        <?php elseif ($page === 'menu'): ?>
        <!-- ?.??.??.??.? MENU ?.??.??.??.? -->
        <div class="section-tab" id="menuTabs">
            <button class="stab active" onclick="showTab('tab-pizza',this)">🍕 Pizzas (<?= count($pizzas) ?>)</button>
            <button class="stab"        onclick="showTab('tab-boisson',this)">🥤 Boissons (<?= count($boissons) ?>)</button>
        </div>

        <div id="tab-pizza">
            <div class="section-card">
                <div class="section-head"><h3>Pizzas</h3></div>
                <div class="menu-grid">
                    <?php foreach ($pizzas as $p): ?>
                    <div class="menu-item" id="pizza-<?= $p['id_pizza'] ?>">
                        <img class="menu-img" src="<?= htmlspecialchars($p['image_pizza'] ?: 'https://placehold.co/200x110?text=Pizza') ?>" alt="" loading="lazy" onerror="this.src='https://placehold.co/200x110?text=Pizza'">
                        <div class="menu-info">
                            <div class="menu-name" title="<?= htmlspecialchars($p['nom_pizza']) ?>"><?= htmlspecialchars($p['nom_pizza']) ?></div>
                            <div class="menu-price"><?= number_format($p['prix_pizza'],2) ?> DH</div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <div id="tab-boisson" style="display:none">
            <div class="section-card">
                <div class="section-head"><h3>Boissons</h3></div>
                <div class="menu-grid">
                    <?php foreach ($boissons as $b): ?>
                    <div class="menu-item" id="boisson-<?= $b['id_boisson'] ?>">
                        <img class="menu-img" src="<?= htmlspecialchars($b['image_boisson'] ?: 'https://placehold.co/200x110?text=Boisson') ?>" alt="" loading="lazy" onerror="this.src='https://placehold.co/200x110?text=Boisson'">
                        <div class="menu-info">
                            <div class="menu-name" title="<?= htmlspecialchars($b['nom_boisson']) ?>"><?= htmlspecialchars($b['nom_boisson']) ?></div>
                            <div class="menu-price"><?= number_format($b['prix_boisson'],2) ?> DH</div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <?php elseif ($page === 'livreurs'): ?>
        <!-- ?.??.??.??.? LIVREURS ?.??.??.??.? -->
        <!-- Create form -->
        <div class="section-card" style="margin-bottom:1.5rem">
            <div class="section-head"><h3>?z. Ajouter un livreur</h3></div>
            <div style="padding:1.2rem 1.4rem">
                <div style="display:grid;grid-template-columns:1fr 1fr;gap:.8rem;margin-bottom:.8rem">
                    <div>
                        <label style="font-size:.72rem;font-weight:700;color:#aaa;text-transform:uppercase;letter-spacing:.05em;display:block;margin-bottom:.3rem">Nom *</label>
                        <input id="lvNom" type="text" placeholder="Ex: Ben Ali" style="width:100%;padding:.55rem .9rem;border:1.5px solid #e5e5e5;border-radius:9px;font-family:'Poppins',sans-serif;font-size:.88rem;outline:none">
                    </div>
                    <div>
                        <label style="font-size:.72rem;font-weight:700;color:#aaa;text-transform:uppercase;letter-spacing:.05em;display:block;margin-bottom:.3rem">Prénom *</label>
                        <input id="lvPrenom" type="text" placeholder="Ex: Mohammed" style="width:100%;padding:.55rem .9rem;border:1.5px solid #e5e5e5;border-radius:9px;font-family:'Poppins',sans-serif;font-size:.88rem;outline:none">
                    </div>
                </div>
                <div style="display:grid;grid-template-columns:1fr 1fr 1fr 1fr auto;gap:.8rem;align-items:end">
                    <div>
                        <label style="font-size:.72rem;font-weight:700;color:#aaa;text-transform:uppercase;letter-spacing:.05em;display:block;margin-bottom:.3rem">Téléphone</label>
                        <input id="lvPhone" type="tel" placeholder="0612345678" style="width:100%;padding:.55rem .9rem;border:1.5px solid #e5e5e5;border-radius:9px;font-family:'Poppins',sans-serif;font-size:.88rem;outline:none">
                    </div>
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
                        <input id="lvZone" type="text" placeholder="Ex: Casa Centre" style="width:100%;padding:.55rem .9rem;border:1.5px solid #e5e5e5;border-radius:9px;font-family:'Poppins',sans-serif;font-size:.88rem;outline:none">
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
                <tr><th>#</th><th>Nom</th><th>Prénom</th><th>Téléphone</th><th>Email</th><th>Zone</th><th>Livraisons</th><th>Créé le</th><th></th></tr>
                <?php foreach ($livreurs as $lv): ?>
                <tr id="lv-<?= $lv['id_livreur'] ?>">
                    <td style="color:#aaa"><?= $lv['id_livreur'] ?></td>
                    <td><?= htmlspecialchars($lv['nom']) ?></td>
                    <td><?= htmlspecialchars($lv['prenom']) ?></td>
                    <td><?= htmlspecialchars($lv['telephone'] ?? '—') ?></td>
                    <td style="font-weight:600"><?= htmlspecialchars($lv['email']) ?></td>
                    <td><?= htmlspecialchars($lv['zone'] ?? '—') ?></td>
                    <td style="text-align:center"><span style="background:#f0f0f0;padding:.2rem .6rem;border-radius:20px;font-size:.78rem;font-weight:700"><?= $lv['nb_livraisons'] ?></span></td>
                    <td style="font-size:.78rem;color:#aaa;white-space:nowrap"><?= date('d/m/Y', strtotime($lv['date_recrutement'])) ?></td>
                    <td><button class="icon-btn del-btn" onclick="deleteLivreur(<?= $lv['id_livreur'] ?>, this)" title="Supprimer">🗑️</button></td>
                </tr>
                <?php endforeach; ?>
            </table>
            </div>
            <?php endif; ?>
        </div>

        <?php elseif ($page === 'avis'): ?>
        <!-- ?.??.??.??.? AVIS CLIENTS ?.??.??.??.? -->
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

<?php endif; ?>
<script src="../js/admin.js?v=<?= filemtime(__DIR__.'/../js/admin.js') ?>"></script>
</body>
</html>

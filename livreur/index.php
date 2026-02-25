<?php
session_start();
require __DIR__ . '/../db_config.php';

// ── AJAX ACTIONS ─────────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_GET['action'])) {
    header('Content-Type: application/json');
    if (empty($_SESSION['livreur_id'])) { echo json_encode(['ok'=>false,'error'=>'Non autorisé']); exit; }
    $livreurId = (int) $_SESSION['livreur_id'];
    $input = json_decode(file_get_contents('php://input'), true);

    // Accept an order (assign self)
    if ($_GET['action'] === 'accept') {
        $orderId = (int)($input['id_commande'] ?? 0);
        if (!$orderId) { echo json_encode(['ok'=>false,'error'=>'Commande invalide']); exit; }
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
        echo json_encode(['ok'=>true]);
        exit;
    }

    // Mark as delivered
    if ($_GET['action'] === 'deliver') {
        $orderId = (int)($input['id_commande'] ?? 0);
        if (!$orderId) { echo json_encode(['ok'=>false,'error'=>'Commande invalide']); exit; }
        $pdo->prepare('UPDATE commande SET statut_commande=\'livree\' WHERE id_commande=? AND statut_commande=\'en_livraison\'')
            ->execute([$orderId]);
        $pdo->prepare('UPDATE livraison SET statut_livraison=\'livree\', date_livraison=NOW() WHERE id_commande=? AND id_livreur=?')
            ->execute([$orderId, $livreurId]);
        echo json_encode(['ok'=>true]);
        exit;
    }

    echo json_encode(['ok'=>false,'error'=>'Action inconnue']);
    exit;
}

// ── LOGIN ─────────────────────────────────────────────────────────────────────
$loginError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['livreur_login'])) {
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';
    $stmt  = $pdo->prepare('SELECT id_livreur, mot_de_passe, zone FROM livreur WHERE email = ?');
    $stmt->execute([$email]);
    $row = $stmt->fetch();
    if ($row && password_verify($pass, $row['mot_de_passe'])) {
        $_SESSION['livreur_id']    = $row['id_livreur'];
        $_SESSION['livreur_email'] = $email;
        $_SESSION['livreur_zone']  = $row['zone'];
        header('Location: index.php');
        exit;
    }
    $loginError = 'Email ou mot de passe incorrect.';
}

// ── LOGOUT ────────────────────────────────────────────────────────────────────
if (isset($_GET['logout'])) {
    unset($_SESSION['livreur_id'], $_SESSION['livreur_email'], $_SESSION['livreur_zone']);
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
?>
<!DOCTYPE html>
<html lang="fr">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<title>Espace Livreur — Pizza House</title>
<link href="https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700;800&display=swap" rel="stylesheet">
<style>
    :root { --red:#E31837; --dark:#1a1a2e; --green:#10b981; --purple:#8b5cf6; }
    *, *::before, *::after { margin:0; padding:0; box-sizing:border-box; }
    body { font-family:'Poppins',sans-serif; background:#f5f6fa; color:#333; min-height:100vh; }

    /* ── LOGIN ── */
    .login-wrap { min-height:100vh; display:flex; align-items:center; justify-content:center; background:linear-gradient(135deg,#1a1a2e,#16213e); }
    .login-card { background:#fff; border-radius:24px; padding:2.5rem 2rem; width:100%; max-width:380px; box-shadow:0 20px 60px rgba(0,0,0,.3); }
    .login-brand { text-align:center; font-size:1.4rem; font-weight:900; color:var(--red); margin-bottom:.2rem; }
    .login-sub { text-align:center; font-size:.8rem; color:#aaa; margin-bottom:1.5rem; }
    .login-card h2 { font-size:1rem; font-weight:700; text-align:center; margin-bottom:1.2rem; color:#555; }
    .lf-group { margin-bottom:1rem; }
    .lf-group label { display:block; font-size:.75rem; font-weight:700; color:#888; margin-bottom:.3rem; text-transform:uppercase; letter-spacing:.05em; }
    .lf-group input { width:100%; padding:.65rem 1rem; border:1.5px solid #e5e5e5; border-radius:10px; font-family:'Poppins',sans-serif; font-size:.9rem; outline:none; transition:border-color .2s; }
    .lf-group input:focus { border-color:var(--red); }
    .lf-error { background:#fef2f2; color:#991b1b; border:1px solid #fca5a5; border-radius:8px; padding:.6rem .9rem; font-size:.82rem; margin-bottom:.9rem; }
    .lf-btn { width:100%; padding:.75rem; background:var(--red); color:#fff; border:none; border-radius:12px; font-family:'Poppins',sans-serif; font-size:.95rem; font-weight:700; cursor:pointer; transition:background .2s; }
    .lf-btn:hover { background:#c01020; }

    /* ── DASHBOARD ── */
    .topbar { background:var(--dark); padding:.9rem 1.8rem; display:flex; align-items:center; justify-content:space-between; }
    .topbar-brand { font-size:1.05rem; font-weight:900; color:var(--red); }
    .topbar-brand span { color:rgba(255,255,255,.5); font-weight:400; font-size:.8rem; margin-left:.6rem; }
    .topbar-right { display:flex; align-items:center; gap:1rem; }
    .topbar-zone { background:rgba(255,255,255,.08); color:rgba(255,255,255,.7); padding:.3rem .75rem; border-radius:20px; font-size:.78rem; }
    .topbar-logout { color:rgba(255,255,255,.4); text-decoration:none; font-size:.82rem; transition:color .2s; }
    .topbar-logout:hover { color:#ef4444; }

    .tab-bar { background:#fff; border-bottom:1px solid #eee; display:flex; padding:0 1.8rem; }
    .tab { padding:.85rem 1.2rem; font-size:.88rem; font-weight:600; color:#aaa; cursor:pointer; border-bottom:2.5px solid transparent; transition:all .15s; border:none; background:none; font-family:'Poppins',sans-serif; }
    .tab.active { color:var(--red); border-bottom-color:var(--red); }

    .content { max-width:900px; margin:0 auto; padding:1.5rem 1.2rem; }

    /* ── STATS ── */
    .stats-row { display:grid; grid-template-columns:repeat(3,1fr); gap:1rem; margin-bottom:1.5rem; }
    .stat { background:#fff; border-radius:14px; padding:1.1rem 1.2rem; box-shadow:0 2px 10px rgba(0,0,0,.06); text-align:center; }
    .stat .s-val { font-size:1.8rem; font-weight:900; line-height:1; }
    .stat .s-lbl { font-size:.75rem; color:#aaa; margin-top:.3rem; }

    /* ── ORDER CARDS ── */
    .order-list { display:flex; flex-direction:column; gap:.9rem; }
    .ocard { background:#fff; border-radius:14px; box-shadow:0 2px 10px rgba(0,0,0,.06); overflow:hidden; border-left:4px solid #e5e5e5; transition:box-shadow .2s; }
    .ocard.mine   { border-left-color:var(--purple); }
    .ocard.open   { border-left-color:var(--red); }
    .ocard.done   { border-left-color:var(--green); }
    .ocard:hover  { box-shadow:0 4px 20px rgba(0,0,0,.1); }
    .ocard-head   { padding:.85rem 1.1rem; display:flex; align-items:center; justify-content:space-between; gap:.8rem; flex-wrap:wrap; }
    .ocard-meta   { display:flex; flex-direction:column; gap:.15rem; }
    .ocard-id     { font-weight:800; font-size:.95rem; }
    .ocard-time   { font-size:.75rem; color:#aaa; }
    .ocard-client { font-size:.85rem; font-weight:600; color:#444; }
    .ocard-addr   { font-size:.78rem; color:#888; }
    .ocard-right  { display:flex; align-items:center; gap:.7rem; flex-shrink:0; }
    .ocard-total  { font-weight:800; color:var(--red); font-size:.95rem; }

    .btn-accept  { padding:.4rem 1rem; background:var(--red); color:#fff; border:none; border-radius:20px; font-family:'Poppins',sans-serif; font-size:.8rem; font-weight:700; cursor:pointer; transition:background .2s; }
    .btn-accept:hover  { background:#c01020; }
    .btn-deliver { padding:.4rem 1rem; background:var(--green); color:#fff; border:none; border-radius:20px; font-family:'Poppins',sans-serif; font-size:.8rem; font-weight:700; cursor:pointer; transition:background .2s; }
    .btn-deliver:hover { background:#059669; }
    .btn-accept:disabled, .btn-deliver:disabled { opacity:.5; cursor:not-allowed; }

    .badge { display:inline-flex; align-items:center; padding:.2rem .65rem; border-radius:20px; font-size:.73rem; font-weight:700; color:#fff; white-space:nowrap; }

    .empty-state { text-align:center; padding:3rem 1rem; color:#ccc; }
    .empty-state span { font-size:3rem; display:block; margin-bottom:.6rem; }

    .section-title { font-size:.8rem; font-weight:800; text-transform:uppercase; letter-spacing:.08em; color:#aaa; margin-bottom:.7rem; }

    .tab-panel { display:none; }
    .tab-panel.active { display:block; }

    /* ── RESPONSIVE ── */
    @media(max-width:640px) {
        .topbar { padding:.7rem 1rem; flex-wrap:wrap; gap:.5rem; }
        .topbar-brand { font-size:.9rem; }
        .topbar-right { gap:.5rem; flex-wrap:wrap; }
        .topbar-zone { font-size:.72rem; padding:.25rem .6rem; }
        .topbar-logout { font-size:.76rem; }
        .tab-bar { padding:0 .6rem; overflow-x:auto; }
        .tab { padding:.7rem .8rem; font-size:.82rem; white-space:nowrap; }
        .content { padding:1rem .8rem; }
        .stats-row { grid-template-columns:1fr 1fr 1fr; gap:.6rem; }
        .stat .s-val { font-size:1.4rem; }
        .ocard-head { padding:.7rem .8rem; }
        .ocard-id { font-size:.88rem; }
        .btn-accept, .btn-deliver { padding:.35rem .8rem; font-size:.76rem; }
    }
    @media(max-width:400px) {
        .stats-row { grid-template-columns:1fr; }
        .ocard-right { width:100%; justify-content:space-between; margin-top:.4rem; }
        .ocard-head { flex-direction:column; align-items:flex-start; }
    }
</style>
</head>
<body>

<?php if (!$isLivreur): ?>
<!-- ══════════════════════════════ LOGIN ══════════════════════════════════ -->
<div class="login-wrap">
    <div class="login-card">
        <div class="login-brand">🛵 PIZZA HOUSE</div>
        <div class="login-sub">Espace Livreur</div>
        <h2>Connexion</h2>
        <?php if ($loginError): ?>
            <div class="lf-error"><?= htmlspecialchars($loginError) ?></div>
        <?php endif; ?>
        <form method="POST">
            <div class="lf-group">
                <label>Email</label>
                <input type="email" name="email" required autofocus placeholder="livreur@pizza.ma">
            </div>
            <div class="lf-group">
                <label>Mot de passe</label>
                <input type="password" name="password" required placeholder="••••••••">
            </div>
            <button class="lf-btn" type="submit" name="livreur_login">Se connecter</button>
        </form>
    </div>
</div>

<?php else: ?>
<!-- ══════════════════════════════ DASHBOARD ══════════════════════════════ -->
<div class="topbar">
    <div class="topbar-brand">🛵 PIZZA HOUSE <span>Espace Livreur</span></div>
    <div class="topbar-right">
        <?php if ($_SESSION['livreur_zone']): ?>
            <span class="topbar-zone">📍 <?= htmlspecialchars($_SESSION['livreur_zone']) ?></span>
        <?php endif; ?>
        <span style="color:rgba(255,255,255,.5);font-size:.82rem"><?= htmlspecialchars($_SESSION['livreur_email']) ?></span>
        <a href="index.php?logout=1" class="topbar-logout">🚪 Déconnexion</a>
    </div>
</div>

<div class="tab-bar">
    <button class="tab active" onclick="switchTab('tab-active',this)">🚚 En cours (<?= count($myOrders) + count($openOrders) ?>)</button>
    <button class="tab"        onclick="switchTab('tab-history',this)">📋 Historique (<?= $stats['delivered'] ?>)</button>
</div>

<div class="content">

    <!-- Stats row -->
    <div class="stats-row">
        <div class="stat">
            <div class="s-val" style="color:var(--purple)"><?= count($myOrders) ?></div>
            <div class="s-lbl">Mes livraisons en cours</div>
        </div>
        <div class="stat">
            <div class="s-val" style="color:var(--red)"><?= count($openOrders) ?></div>
            <div class="s-lbl">Commandes disponibles</div>
        </div>
        <div class="stat">
            <div class="s-val" style="color:var(--green)"><?= $stats['delivered'] ?></div>
            <div class="s-lbl">Livraisons effectuées</div>
        </div>
    </div>

    <!-- ── TAB: Active ── -->
    <div class="tab-panel active" id="tab-active">

        <?php if (!empty($myOrders)): ?>
        <div class="section-title">🟣 Mes livraisons assignées</div>
        <div class="order-list" style="margin-bottom:1.5rem">
            <?php foreach ($myOrders as $o): ?>
            <div class="ocard mine" id="ocard-<?= $o['id_commande'] ?>">
                <div class="ocard-head">
                    <div class="ocard-meta">
                        <div class="ocard-id">#<?= $o['id_commande'] ?></div>
                        <div class="ocard-time"><?= date('d/m/Y H:i', strtotime($o['date_commande'])) ?></div>
                        <div class="ocard-client">👤 <?= htmlspecialchars($o['prenom'].' '.$o['nom']) ?>
                            <?php if ($o['telephone']): ?> · 📞 <?= htmlspecialchars($o['telephone']) ?><?php endif; ?>
                        </div>
                        <div class="ocard-addr">📍 <?= htmlspecialchars($o['adresse'] ?: '—') ?></div>
                    </div>
                    <div class="ocard-right">
                        <span class="badge" style="background:var(--purple)">🛵 En livraison</span>
                        <span class="ocard-total"><?= number_format($o['total'],2) ?> DH</span>
                        <button class="btn-deliver" onclick="deliverOrder(<?= $o['id_commande'] ?>, this)">✅ Livré</button>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if (!empty($openOrders)): ?>
        <div class="section-title">🔴 Commandes disponibles à prendre</div>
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
                        <span class="badge" style="background:var(--red)">⏳ Disponible</span>
                        <span class="ocard-total"><?= number_format($o['total'],2) ?> DH</span>
                        <button class="btn-accept" onclick="acceptOrder(<?= $o['id_commande'] ?>, this)">🛵 Prendre</button>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>

        <?php if (empty($myOrders) && empty($openOrders)): ?>
        <div class="empty-state">
            <span>🛵</span>
            <p>Aucune commande en attente de livraison pour le moment.</p>
        </div>
        <?php endif; ?>

    </div><!-- /tab-active -->

    <!-- ── TAB: History ── -->
    <div class="tab-panel" id="tab-history">
        <?php if (empty($historyOrders)): ?>
        <div class="empty-state">
            <span>📋</span>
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
                        <span class="badge" style="background:var(--green)">✅ Livrée</span>
                        <span class="ocard-total"><?= number_format($o['total'],2) ?> DH</span>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
        <?php endif; ?>
    </div><!-- /tab-history -->

</div><!-- /content -->

<script>
    function switchTab(tabId, btn) {
        document.querySelectorAll('.tab').forEach(t => t.classList.remove('active'));
        document.querySelectorAll('.tab-panel').forEach(p => p.classList.remove('active'));
        btn.classList.add('active');
        document.getElementById(tabId).classList.add('active');
    }

    function acceptOrder(id, btn) {
        btn.disabled = true; btn.textContent = '...';
        fetch('index.php?action=accept', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id_commande: id })
        })
        .then(r => r.json())
        .then(d => {
            if (d.ok) {
                // Move card to "mine" section visually
                const card = document.getElementById('ocard-' + id);
                card.classList.remove('open'); card.classList.add('mine');
                const pill = card.querySelector('.badge');
                pill.style.background = 'var(--purple)'; pill.textContent = '🛵 En livraison';
                btn.className = 'btn-deliver'; btn.textContent = '✅ Livré'; btn.disabled = false;
                btn.setAttribute('onclick', 'deliverOrder('+id+', this)');
            } else {
                alert(d.error || 'Erreur'); btn.disabled = false; btn.textContent = '🛵 Prendre';
            }
        })
        .catch(() => { alert('Erreur réseau'); btn.disabled = false; btn.textContent = '🛵 Prendre'; });
    }

    function deliverOrder(id, btn) {
        if (!confirm('Confirmer la livraison de la commande #' + id + ' ?')) return;
        btn.disabled = true; btn.textContent = '...';
        fetch('index.php?action=deliver', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id_commande: id })
        })
        .then(r => r.json())
        .then(d => {
            if (d.ok) {
                const card = document.getElementById('ocard-' + id);
                card.style.transition = 'opacity .4s'; card.style.opacity = '0';
                setTimeout(() => card.remove(), 400);
            } else {
                alert(d.error || 'Erreur'); btn.disabled = false; btn.textContent = '✅ Livré';
            }
        })
        .catch(() => { alert('Erreur réseau'); btn.disabled = false; btn.textContent = '✅ Livré'; });
    }
</script>
<?php endif; ?>
</body>
</html>

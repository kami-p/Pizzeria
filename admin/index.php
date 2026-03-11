<?php
session_start();
require __DIR__ . '/../db_config.php';

// ── AJAX ACTIONS ─────────────────────────────────────────────────────────────

// Admin login
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['admin_login'])) {
    $email = trim($_POST['email'] ?? '');
    $pass  = $_POST['password'] ?? '';
    $row   = $pdo->prepare('SELECT id_administrateur, nom, mot_de_passe FROM administrateur WHERE email = ?');
    $row->execute([$email]);
    $admin = $row->fetch();
    if ($admin && password_verify($pass, $admin['mot_de_passe'])) {
        $_SESSION['admin_id']    = $admin['id_administrateur'];
        $_SESSION['admin_email'] = $email;
        $_SESSION['admin_nom']   = $admin['nom'];
        header('Location: index.php');
    } else {
        $loginError = 'Email ou mot de passe incorrect.';
    }
}

// Admin logout
if (isset($_GET['logout'])) {
    unset($_SESSION['admin_id'], $_SESSION['admin_email'], $_SESSION['admin_nom']);
    header('Location: index.php');
    exit;
}

// Admin profile update
$profileSuccess = $profileError = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_admin_profile'])) {
    if (!empty($_SESSION['admin_id'])) {
        $nom            = trim($_POST['nom']              ?? '');
        $email          = trim($_POST['email']            ?? '');
        $pass           = $_POST['new_password']          ?? '';
        $confirm        = $_POST['confirm_password']      ?? '';
        $currentPass    = $_POST['current_password']      ?? '';
        if ($nom && $email) {
            if ($pass !== '') {
                // verify current password first
                $row = $pdo->prepare('SELECT mot_de_passe FROM administrateur WHERE id_administrateur = ?');
                $row->execute([$_SESSION['admin_id']]);
                $adminRow = $row->fetch();
                if (!$adminRow || !password_verify($currentPass, $adminRow['mot_de_passe'])) {
                    $profileError = 'Mot de passe actuel incorrect.';
                } elseif ($pass !== $confirm) {
                    $profileError = 'Les nouveaux mots de passe ne correspondent pas.';
                } else {
                    $hash = password_hash($pass, PASSWORD_BCRYPT);
                    $pdo->prepare('UPDATE administrateur SET nom=?, email=?, mot_de_passe=? WHERE id_administrateur=?')
                        ->execute([$nom, $email, $hash, $_SESSION['admin_id']]);
                }
            } else {
                $pdo->prepare('UPDATE administrateur SET nom=?, email=? WHERE id_administrateur=?')
                    ->execute([$nom, $email, $_SESSION['admin_id']]);
            }
            if (empty($profileError)) {
                $_SESSION['admin_email'] = $email;
                $_SESSION['admin_nom']   = $nom;
                $profileSuccess = 'Profil mis à jour avec succès.';
            }
        } else {
            $profileError = 'Le nom et l\'email sont obligatoires.';
        }
    }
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
        echo json_encode(['ok'=>false,'error'=>'Fonctionnalité non disponible.']);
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
        $email  = trim($_POST['email'] ?? '');
        $pass   = trim($_POST['password'] ?? '');
        $zone   = trim($_POST['zone'] ?? '');
        $nom    = trim($_POST['nom'] ?? '');
        $prenom = trim($_POST['prenom'] ?? '');
        $tel    = trim($_POST['telephone'] ?? '');
        if (!$email || !$pass || !$nom || !$prenom) { echo json_encode(['ok'=>false,'error'=>'Nom, prénom, email et mot de passe sont requis']); exit; }
        $photo = null;
        if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime  = $finfo->file($_FILES['photo']['tmp_name']);
            $exts  = ['image/jpeg'=>'jpg','image/png'=>'png','image/gif'=>'gif','image/webp'=>'webp'];
            if (array_key_exists($mime, $exts)) {
                @mkdir(__DIR__ . '/../uploads/livreurs', 0755, true);
                $fn = uniqid('lv_', true) . '.' . $exts[$mime];
                @move_uploaded_file($_FILES['photo']['tmp_name'], __DIR__ . '/../uploads/livreurs/' . $fn);
                $photo = 'uploads/livreurs/' . $fn;
            }
        }
        try {
            $hash = password_hash($pass, PASSWORD_BCRYPT);
            $s = $pdo->prepare('INSERT INTO livreur (nom, prenom, telephone, email, mot_de_passe, zone, photo) VALUES (?,?,?,?,?,?,?)');
            $s->execute([$nom, $prenom, $tel ?: null, $email, $hash, $zone ?: null, $photo]);
            echo json_encode(['ok'=>true,'id'=>(int)$pdo->lastInsertId(),'photo'=>$photo]);
        } catch (Throwable $e) {
            $msg = str_contains($e->getMessage(),'Duplicate') ? 'Cet email est déjà utilisé.' : 'Erreur serveur.';
            echo json_encode(['ok'=>false,'error'=>$msg]);
        }
        exit;
    }

    if ($_GET['action'] === 'update_livreur') {
        $id     = (int)($_POST['id_livreur'] ?? 0);
        $nom    = trim($_POST['nom'] ?? '');
        $prenom = trim($_POST['prenom'] ?? '');
        $tel    = trim($_POST['telephone'] ?? '');
        $email  = trim($_POST['email'] ?? '');
        $zone   = trim($_POST['zone'] ?? '');
        $pass   = trim($_POST['password'] ?? '');
        if (!$id || !$email || !$nom || !$prenom) { echo json_encode(['ok'=>false,'error'=>'Nom, prénom et email sont requis']); exit; }
        $photo = trim($_POST['current_photo'] ?? '') ?: null;
        if (isset($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime  = $finfo->file($_FILES['photo']['tmp_name']);
            $exts  = ['image/jpeg'=>'jpg','image/png'=>'png','image/gif'=>'gif','image/webp'=>'webp'];
            if (array_key_exists($mime, $exts)) {
                @mkdir(__DIR__ . '/../uploads/livreurs', 0755, true);
                $fn = uniqid('lv_', true) . '.' . $exts[$mime];
                @move_uploaded_file($_FILES['photo']['tmp_name'], __DIR__ . '/../uploads/livreurs/' . $fn);
                $photo = 'uploads/livreurs/' . $fn;
            }
        }
        try {
            if ($pass) {
                $hash = password_hash($pass, PASSWORD_BCRYPT);
                $pdo->prepare('UPDATE livreur SET nom=?, prenom=?, telephone=?, email=?, zone=?, mot_de_passe=?, photo=? WHERE id_livreur=?')
                    ->execute([$nom, $prenom, $tel ?: null, $email, $zone ?: null, $hash, $photo, $id]);
            } else {
                $pdo->prepare('UPDATE livreur SET nom=?, prenom=?, telephone=?, email=?, zone=?, photo=? WHERE id_livreur=?')
                    ->execute([$nom, $prenom, $tel ?: null, $email, $zone ?: null, $photo, $id]);
            }
            echo json_encode(['ok'=>true,'photo'=>$photo]);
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

    // ── PIZZA CRUD ──
    if ($_GET['action'] === 'save_pizza') {
        $id    = (int)($_POST['id'] ?? 0);
        $nom   = trim($_POST['nom'] ?? '');
        $prix  = (float)($_POST['prix'] ?? 0);
        $desc  = trim($_POST['description'] ?? '');
        $taille= trim($_POST['taille'] ?? '');
        if (!$nom || $prix <= 0) { echo json_encode(['ok'=>false,'error'=>'Nom et prix requis']); exit; }
        $uploadImg = function(string $key, string $keep): string {
            if (!isset($_FILES[$key]) || $_FILES[$key]['error'] === UPLOAD_ERR_NO_FILE) return $keep;
            if ($_FILES[$key]['error'] !== UPLOAD_ERR_OK) return $keep;
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime  = $finfo->file($_FILES[$key]['tmp_name']);
            $exts  = ['image/jpeg'=>'jpg','image/png'=>'png','image/gif'=>'gif','image/webp'=>'webp'];
            if (!array_key_exists($mime, $exts)) return $keep;
            $fn = uniqid('img_', true) . '.' . $exts[$mime];
            @move_uploaded_file($_FILES[$key]['tmp_name'], __DIR__ . '/../uploads/pizzas/' . $fn);
            return 'uploads/pizzas/' . $fn;
        };
        $img  = $uploadImg('image',  trim($_POST['current_image']  ?? ''));
        $img2 = $uploadImg('image2', trim($_POST['current_image2'] ?? ''));
        $img3 = $uploadImg('image3', trim($_POST['current_image3'] ?? ''));
        if ($id) {
            $pdo->prepare('UPDATE pizza SET nom_pizza=?, prix_pizza=?, image_pizza=?, image_pizza2=?, image_pizza3=?, description=?, taille=? WHERE id_pizza=?')
                ->execute([$nom, $prix, $img ?: null, $img2 ?: null, $img3 ?: null, $desc ?: null, $taille ?: null, $id]);
            echo json_encode(['ok'=>true,'id'=>$id,'new'=>false]);
        } else {
            $pdo->prepare('INSERT INTO pizza (nom_pizza, prix_pizza, image_pizza, image_pizza2, image_pizza3, description, taille) VALUES (?,?,?,?,?,?,?)')
                ->execute([$nom, $prix, $img ?: null, $img2 ?: null, $img3 ?: null, $desc ?: null, $taille ?: null]);
            echo json_encode(['ok'=>true,'id'=>(int)$pdo->lastInsertId(),'new'=>true]);
        }
        exit;
    }

    if ($_GET['action'] === 'delete_pizza') {
        $id = (int)($input['id'] ?? 0);
        if (!$id) { echo json_encode(['ok'=>false,'error'=>'ID invalide']); exit; }
        try {
            $pdo->prepare('DELETE FROM pizza WHERE id_pizza=?')->execute([$id]);
            echo json_encode(['ok'=>true]);
        } catch (Throwable $e) {
            echo json_encode(['ok'=>false,'error'=>'Cette pizza est liée à des commandes existantes.']);
        }
        exit;
    }

    // ── BOISSON CRUD ──
    if ($_GET['action'] === 'save_boisson') {
        $id   = (int)($_POST['id'] ?? 0);
        $nom  = trim($_POST['nom'] ?? '');
        $prix = (float)($_POST['prix'] ?? 0);
        $vol  = trim($_POST['volume'] ?? '');
        if (!$nom || $prix <= 0) { echo json_encode(['ok'=>false,'error'=>'Nom et prix requis']); exit; }
        $keep = trim($_POST['current_image'] ?? '');
        $img  = $keep;
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime  = $finfo->file($_FILES['image']['tmp_name']);
            $exts  = ['image/jpeg'=>'jpg','image/png'=>'png','image/gif'=>'gif','image/webp'=>'webp'];
            if (array_key_exists($mime, $exts)) {
                $fn = uniqid('img_', true) . '.' . $exts[$mime];
                @move_uploaded_file($_FILES['image']['tmp_name'], __DIR__ . '/../uploads/boissons/' . $fn);
                $img = 'uploads/boissons/' . $fn;
            }
        }
        if ($id) {
            $pdo->prepare('UPDATE boisson SET nom_boisson=?, prix_boisson=?, image_boisson=?, volume=? WHERE id_boisson=?')
                ->execute([$nom, $prix, $img ?: null, $vol ?: null, $id]);
            echo json_encode(['ok'=>true,'id'=>$id,'new'=>false]);
        } else {
            $pdo->prepare('INSERT INTO boisson (nom_boisson, prix_boisson, image_boisson, volume) VALUES (?,?,?,?)')
                ->execute([$nom, $prix, $img ?: null, $vol ?: null]);
            echo json_encode(['ok'=>true,'id'=>(int)$pdo->lastInsertId(),'new'=>true]);
        }
        exit;
    }

    if ($_GET['action'] === 'delete_boisson') {
        $id = (int)($input['id'] ?? 0);
        if (!$id) { echo json_encode(['ok'=>false,'error'=>'ID invalide']); exit; }
        try {
            $pdo->prepare('DELETE FROM boisson WHERE id_boisson=?')->execute([$id]);
            echo json_encode(['ok'=>true]);
        } catch (Throwable $e) {
            echo json_encode(['ok'=>false,'error'=>'Cette boisson est liée à des commandes existantes.']);
        }
        exit;
    }

    // ── PROMO CRUD ──
    if ($_GET['action'] === 'save_promo') {
        $id      = (int)($_POST['id'] ?? 0);
        $taux    = strlen(trim($_POST['taux'] ?? '')) ? (float)$_POST['taux'] : null;
        $statut  = trim($_POST['statut'] ?? '');
        $debut   = trim($_POST['date_debut'] ?? '');
        $fin     = trim($_POST['date_fin'] ?? '');
        $id_pizza = ($_POST['id_pizza'] ?? '') !== '' ? (int)$_POST['id_pizza'] : null;
        $keep    = trim($_POST['current_image'] ?? '');
        $img     = $keep;
        if (isset($_FILES['image']) && $_FILES['image']['error'] === UPLOAD_ERR_OK) {
            $finfo = new finfo(FILEINFO_MIME_TYPE);
            $mime  = $finfo->file($_FILES['image']['tmp_name']);
            $exts  = ['image/jpeg'=>'jpg','image/png'=>'png','image/gif'=>'gif','image/webp'=>'webp'];
            if (array_key_exists($mime, $exts)) {
                @mkdir(__DIR__ . '/../uploads/promos', 0755, true);
                $fn = uniqid('img_', true) . '.' . $exts[$mime];
                @move_uploaded_file($_FILES['image']['tmp_name'], __DIR__ . '/../uploads/promos/' . $fn);
                $img = 'uploads/promos/' . $fn;
            }
        }
        if ($id) {
            $pdo->prepare('UPDATE promotion SET taux_reduction=?, statut=?, date_debut=?, date_fin=?, image_promotion=?, id_pizza=? WHERE id_promotion=?')
                ->execute([$taux, $statut ?: null, $debut ?: null, $fin ?: null, $img ?: null, $id_pizza, $id]);
            echo json_encode(['ok'=>true,'id'=>$id,'new'=>false]);
        } else {
            $pdo->prepare('INSERT INTO promotion (taux_reduction, statut, date_debut, date_fin, image_promotion, id_pizza) VALUES (?,?,?,?,?,?)')
                ->execute([$taux, $statut ?: null, $debut ?: null, $fin ?: null, $img ?: null, $id_pizza]);
            echo json_encode(['ok'=>true,'id'=>(int)$pdo->lastInsertId(),'new'=>true]);
        }
        exit;
    }

    if ($_GET['action'] === 'delete_promo') {
        $id = (int)($input['id'] ?? 0);
        if (!$id) { echo json_encode(['ok'=>false,'error'=>'ID invalide']); exit; }
        $pdo->prepare('DELETE FROM promotion WHERE id_promotion=?')->execute([$id]);
        echo json_encode(['ok'=>true]);
        exit;
    }

    if ($_GET['action'] === 'get_client_orders') {
        $id = (int)($input['id_client'] ?? 0);
        if (!$id) { echo json_encode(['ok'=>false,'error'=>'ID invalide']); exit; }
        $rows = $pdo->prepare("
            SELECT id_commande, date_commande, statut_commande, total
            FROM commande
            WHERE id_client = ?
            ORDER BY date_commande DESC
        ");
        $rows->execute([$id]);
        $orders = $rows->fetchAll(PDO::FETCH_ASSOC);
        // attach line items to each order
        foreach ($orders as &$ord) {
            $lines = $pdo->prepare("
                SELECT COALESCE(p.nom_pizza, b.nom_boisson) AS nom,
                       lc.quantite, lc.prix_unitaire,
                       CASE WHEN lc.id_boisson IS NOT NULL THEN 'boisson' ELSE 'pizza' END AS type
                FROM ligne_commande lc
                LEFT JOIN pizza p ON p.id_pizza = lc.id_pizza
                LEFT JOIN boisson b ON b.id_boisson = lc.id_boisson
                WHERE lc.id_commande = ?
            ");
            $lines->execute([$ord['id_commande']]);
            $ord['lines'] = $lines->fetchAll(PDO::FETCH_ASSOC);
        }
        unset($ord);
        echo json_encode(['ok'=>true,'orders'=>$orders]);
        exit;
    }

    if ($_GET['action'] === 'get_order_details') {
        $id = (int)($input['id_commande'] ?? 0);
        if (!$id) { echo json_encode(['ok'=>false,'error'=>'ID invalide']); exit; }
        $rows = $pdo->prepare("
            SELECT
                COALESCE(p.nom_pizza, b.nom_boisson) AS nom,
                lc.quantite, lc.prix_unitaire,
                CASE WHEN lc.id_boisson IS NOT NULL THEN 'boisson' ELSE 'pizza' END AS type
            FROM ligne_commande lc
            LEFT JOIN pizza p ON p.id_pizza = lc.id_pizza
            LEFT JOIN boisson b ON b.id_boisson = lc.id_boisson
            WHERE lc.id_commande = ?
        ");
        $rows->execute([$id]);
        echo json_encode(['ok'=>true,'lines'=>$rows->fetchAll(PDO::FETCH_ASSOC)]);
        exit;
    }

    echo json_encode(['ok'=>false,'error'=>'Action inconnue']);
    exit;
}

// ── CHART DATA (GET) ─────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'GET' && isset($_GET['action']) && $_GET['action'] === 'get_chart_data') {
    header('Content-Type: application/json');
    if (empty($_SESSION['admin_id'])) { echo json_encode(['ok'=>false,'error'=>'Non autorisé']); exit; }
    $range = $_GET['range'] ?? '7';
    if ($range === 'year') {
        $rows = $pdo->query("
            SELECT DATE_FORMAT(date_commande, '%Y-%m') AS day, COUNT(*) AS total
            FROM commande
            WHERE YEAR(date_commande) = YEAR(CURDATE())
            GROUP BY day
            ORDER BY day
        ")->fetchAll(PDO::FETCH_ASSOC);
    } else {
        $where = $range === '30'
            ? 'date_commande >= DATE_SUB(CURDATE(), INTERVAL 30 DAY)'
            : 'date_commande >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)';
        $rows = $pdo->query("
            SELECT DATE(date_commande) AS day, COUNT(*) AS total
            FROM commande
            WHERE $where
            GROUP BY day
            ORDER BY day
        ")->fetchAll(PDO::FETCH_ASSOC);
    }
    echo json_encode(['ok'=>true,'rows'=>$rows,'range'=>$range]);
    exit;
}

// ── GUARD ────────────────────────────────────────────────────────────────────
$isAdmin = !empty($_SESSION['admin_id']);

// ── AUTO-MIGRATE: add nom / prenom / telephone to livreur if missing ──────────
try {
    $cols = array_column($pdo->query('SHOW COLUMNS FROM livreur')->fetchAll(), 'Field');
    if (!in_array('nom', $cols))       $pdo->exec('ALTER TABLE livreur ADD COLUMN nom VARCHAR(120) NULL AFTER id_livreur');
    if (!in_array('prenom', $cols))    $pdo->exec('ALTER TABLE livreur ADD COLUMN prenom VARCHAR(120) NULL AFTER nom');
    if (!in_array('telephone', $cols)) $pdo->exec('ALTER TABLE livreur ADD COLUMN telephone VARCHAR(30) NULL AFTER prenom');
} catch (Throwable $e) { /* ignore */ }
// ── AUTO-MIGRATE: add image_promotion to promotion if missing ─────────────
try {
    $pcols = array_column($pdo->query('SHOW COLUMNS FROM promotion')->fetchAll(), 'Field');
    if (!in_array('image_promotion', $pcols)) $pdo->exec('ALTER TABLE promotion ADD COLUMN image_promotion VARCHAR(500) NULL');
    if (!in_array('id_pizza', $pcols))        $pdo->exec('ALTER TABLE promotion ADD COLUMN id_pizza INT UNSIGNED NULL');
} catch (Throwable $e) { /* ignore */ }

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
        $limit = $page === 'dashboard' ? 'LIMIT 5' : '';
        $orders = $pdo->query("
            SELECT c.id_commande, c.date_commande, c.statut_commande, c.total,
                   cl.prenom, cl.nom, cl.email
            FROM commande c
            JOIN client cl ON cl.id_client = c.id_client
            ORDER BY c.date_commande DESC $limit
        ")->fetchAll();
    }
        // Dashboard specific data
        if ($page === 'dashboard') {
            $recent_clients = $pdo->query("SELECT id_client, prenom, nom, email, date_inscription FROM client ORDER BY date_inscription DESC LIMIT 5")->fetchAll();
            $orders_by_day = $pdo->query("
                SELECT DATE(date_commande) AS day, COUNT(*) AS total
                FROM commande
                WHERE date_commande >= DATE_SUB(CURDATE(), INTERVAL 7 DAY)
                GROUP BY day
                ORDER BY day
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
        $pizzas  = $pdo->query('SELECT id_pizza, nom_pizza, prix_pizza, image_pizza, image_pizza2, image_pizza3, description, taille FROM pizza ORDER BY id_pizza')->fetchAll();
        $boissons= $pdo->query('SELECT id_boisson, nom_boisson, prix_boisson, image_boisson, volume FROM boisson ORDER BY id_boisson')->fetchAll();
        $promos  = $pdo->query('SELECT pr.id_promotion, pr.statut, pr.taux_reduction, pr.date_debut, pr.date_fin, pr.image_promotion, pr.id_pizza, p.nom_pizza FROM promotion pr LEFT JOIN pizza p ON p.id_pizza = pr.id_pizza ORDER BY pr.id_promotion')->fetchAll();
    }
    if ($page === 'livreurs') {
        $livreurs = $pdo->query("
            SELECT l.id_livreur, l.email, l.nom, l.prenom, l.telephone, l.zone, l.photo, l.date_recrutement,
                   COUNT(lv.id_livraison) AS nb_livraisons
            FROM livreur l
            LEFT JOIN livraison lv ON lv.id_livreur = l.id_livreur
            GROUP BY l.id_livreur ORDER BY l.date_recrutement DESC
        ")->fetchAll();
    }
    if ($page === 'profil') {
        $stAdmin = $pdo->prepare('SELECT nom, email FROM administrateur WHERE id_administrateur = ?');
        $stAdmin->execute([$_SESSION['admin_id']]);
        $adminProfile = $stAdmin->fetch(PDO::FETCH_ASSOC);
    }
    if ($page === 'avis') {
        $avis_list = $pdo->query("
            SELECT a.id_avis, a.id_pizza, a.note, a.commentaire, a.date_avis,
                   COALESCE(c.prenom, 'Anonyme') AS auteur,
                   p.nom_pizza
            FROM avis a
            LEFT JOIN client c ON c.id_client = a.id_client
            LEFT JOIN pizza  p ON p.id_pizza  = a.id_pizza
            ORDER BY a.date_avis DESC
        ")->fetchAll();
        $pizzas_avis_stats = $pdo->query("
            SELECT p.id_pizza, p.nom_pizza, p.image_pizza,
                   COUNT(a.id_avis) AS nb_avis,
                   ROUND(AVG(a.note), 1) AS avg_note
            FROM pizza p
            INNER JOIN avis a ON a.id_pizza = p.id_pizza
            GROUP BY p.id_pizza
            ORDER BY avg_note DESC, nb_avis DESC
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
    .chart-range-btn { border:1px solid #ddd; background:#fff; cursor:pointer; font-size:.75rem; padding:.25rem .65rem; border-radius:20px; font-weight:600; color:#666; transition:all .15s; }
    .chart-range-btn:hover { border-color:var(--red); color:var(--red); }
    .chart-range-btn.active { background:var(--red); border-color:var(--red); color:#fff; }

    /* ── AVIS FILTER ── */
    .avis-filter-btn { display:flex; align-items:center; gap:.4rem; padding:.45rem .9rem; border:2px solid #e5e5e5; border-radius:30px; background:#fff; cursor:pointer; font-family:'Poppins',sans-serif; transition:all .18s; white-space:nowrap; }
    .avis-filter-btn:hover { border-color:var(--red); color:var(--red); }
    .avis-filter-btn.active { border-color:var(--red); background:var(--red); color:#fff; }
    .avis-filter-btn.active .avis-filter-count { background:rgba(255,255,255,.25); color:#fff; }
    .avis-filter-count { background:#f0f0f0; border-radius:20px; padding:.1rem .45rem; font-size:.72rem; font-weight:700; }
    .del-btn { color:#ef4444; }
    .del-btn:hover { background:#fef2f2; }

    /* ── SECTION TITLE ── */
    .section-tab { display:flex; gap:.5rem; margin-bottom:1rem; }
    .stab { padding:.4rem .9rem; border-radius:20px; font-size:.82rem; font-weight:600; background:#f0f0f0; color:#666; cursor:pointer; border:none; font-family:'Poppins',sans-serif; transition:all .15s; }
    .stab.active { background:var(--red); color:#fff; }

    .empty-state { padding:3rem; text-align:center; color:#ccc; font-size:.9rem; }

    /* ── ADD BUTTON ── */
    .add-btn { padding:.45rem 1rem; background:var(--red); color:#fff; border:none; border-radius:9px; font-family:'Poppins',sans-serif; font-size:.82rem; font-weight:700; cursor:pointer; white-space:nowrap; }
    .add-btn:hover { background:#c01020; }

    /* ── MENU CARD ACTIONS ── */
    .menu-actions { display:flex; gap:.4rem; margin-top:.5rem; }
    .action-btn { flex:1; padding:.3rem .4rem; border:none; border-radius:7px; font-family:'Poppins',sans-serif; font-size:.72rem; font-weight:700; cursor:pointer; white-space:nowrap; }
    .action-btn.edit { background:#f0f4ff; color:#4f46e5; }
    .action-btn.edit:hover { background:#e0e7ff; }
    .action-btn.del  { background:#fef2f2; color:#ef4444; }
    .action-btn.del:hover  { background:#fee2e2; }

    /* ── MODAL ── */
    .mf-group { margin-bottom:.85rem; }
    .mf-label { display:block; font-size:.72rem; font-weight:700; color:#666; text-transform:uppercase; letter-spacing:.05em; margin-bottom:.3rem; }
    .mf-input { width:100%; padding:.55rem .9rem; border:1.5px solid #e5e5e5; border-radius:9px; font-family:'Poppins',sans-serif; font-size:.88rem; outline:none; transition:border-color .2s; }
    .mf-input:focus { border-color:var(--red); }
    textarea.mf-input { resize:vertical; }
    .mf-error { background:#fef2f2; color:#991b1b; border:1px solid #fca5a5; border-radius:7px; padding:.5rem .8rem; font-size:.82rem; margin-top:.5rem; }
    .mf-btn-save { padding:.6rem 1.4rem; background:var(--red); color:#fff; border:none; border-radius:9px; font-family:'Poppins',sans-serif; font-size:.88rem; font-weight:700; cursor:pointer; }
    .mf-btn-save:hover { background:#c01020; }
    .mf-btn-cancel { padding:.6rem 1.2rem; background:#f0f0f0; color:#555; border:none; border-radius:9px; font-family:'Poppins',sans-serif; font-size:.88rem; font-weight:600; cursor:pointer; }
    .mf-btn-cancel:hover { background:#e5e5e5; }
    .img-up-btn { display:inline-flex;align-items:center;gap:.4rem;cursor:pointer;background:#f5f5f5;border:1.5px dashed #ccc;border-radius:8px;padding:.35rem .85rem;font-size:.82rem;color:#555;transition:border-color .2s,color .2s; }
    .img-up-btn:hover { border-color:var(--red);color:var(--red); }
    .img-up-preview { width:64px;height:48px;object-fit:cover;border-radius:7px;border:1px solid #e5e5e5;background:#f5f5f5; }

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
        <div class="brand"><img src="../uploads/logo.png" alt="Pizza House" style="max-width:160px;max-height:70px;object-fit:contain"></div>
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
        <div class="sidebar-brand"><img src="../uploads/logo.png" alt="Pizza House" style="max-width:140px;max-height:55px;object-fit:contain;display:block"><span>Administration</span></div>
        <div class="nav-label">Navigation</div>
        <a href="index.php?page=dashboard" class="nav-item <?= $page==='dashboard'?'active':'' ?>"><span class="ico">📊</span> Tableau de bord</a>
        <a href="index.php?page=orders"    class="nav-item <?= $page==='orders'   ?'active':'' ?>"><span class="ico">📦</span> Commandes
            <?php if ($stats['pending'] > 0): ?><span style="margin-left:auto;background:var(--red);color:#fff;font-size:.65rem;padding:.1rem .45rem;border-radius:20px;font-weight:800"><?= $stats['pending'] ?></span><?php endif; ?>
        </a>
        <a href="index.php?page=clients"   class="nav-item <?= $page==='clients'  ?'active':'' ?>"><span class="ico">👥</span> Clients</a>
        <a href="index.php?page=menu"      class="nav-item <?= $page==='menu'     ?'active':'' ?>"><span class="ico">🍕</span> Menu</a>
        <a href="index.php?page=livreurs"  class="nav-item <?= $page==='livreurs' ?'active':'' ?>"><span class="ico">🛵</span> Livreurs</a>
        <a href="index.php?page=avis"      class="nav-item <?= $page==='avis'     ?'active':'' ?>"><span class="ico">⭐</span> Avis clients</a>
        <a href="index.php?page=profil"    class="nav-item <?= $page==='profil'   ?'active':'' ?>"><span class="ico">👤</span> Mon profil</a>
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
                    'livreurs'  => '🛵 Livreurs',
                    'profil'    => '👤 Mon profil',
                    default     => 'Admin'
                } ?>
            </h1>
            <span class="topbar-meta"><?= htmlspecialchars($_SESSION['admin_nom'] ?? $_SESSION['admin_email']) ?> — <?= date('d/m/Y H:i') ?></span>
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

        <!-- ── DASHBOARD: RECENT ORDERS + CHART ── -->
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:1rem;margin-top:1rem">
            <div class="section-card">
                <div class="section-head"><h3>Commandes récentes</h3><a href="index.php?page=orders" style="font-size:.8rem;color:var(--red);text-decoration:none;font-weight:700">Voir tout →</a></div>
                <?php if (empty($orders)): ?>
                    <div class="empty-state">Aucune commande pour le moment.</div>
                <?php else: ?>
                <div style="overflow-x:auto">
                <table class="tbl">
                    <tr><th>Client</th><th>Date</th><th>Total</th><th>Statut</th><th>Action</th></tr>
                    <?php foreach ($orders as $o): ?>
                    <tr>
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

            <div class="section-card">
                <div class="section-head">
                    <h3 id="chartTitle">Variation des commandes</h3>
                    <div style="display:flex;gap:.4rem;flex-shrink:0">
                        <button class="chart-range-btn active" onclick="loadChartData('7')">7 jours</button>
                        <button class="chart-range-btn" onclick="loadChartData('30')">30 jours</button>
                        <button class="chart-range-btn" onclick="loadChartData('year')">Cette année</button>
                    </div>
                </div>
                <div style="padding:1rem 1.2rem">
                    <canvas id="ordersChart" style="width:100%;height:220px"></canvas>
                </div>
            </div>
        </div>

        <!-- ── RECENT CLIENTS ── -->
        <div class="section-card" style="margin-top:1rem">
            <div class="section-head">
                <h3>Clients récents</h3>
                <a href="index.php?page=clients" style="font-size:.8rem;color:var(--red);text-decoration:none;font-weight:700">Voir tout →</a>
            </div>
            <?php if (empty($recent_clients)): ?>
                <div class="empty-state">Aucun client récent.</div>
            <?php else: ?>
            <div style="overflow-x:auto">
            <table class="tbl">
                <tr><th>Nom</th><th>Email</th><th>Inscrit le</th></tr>
                <?php foreach ($recent_clients as $rc): ?>
                <tr>
                    <td style="font-weight:600"><?= htmlspecialchars($rc['prenom'].' '.$rc['nom']) ?></td>
                    <td style="font-size:.82rem"><?= htmlspecialchars($rc['email']) ?></td>
                    <td style="font-size:.78rem;color:#aaa;white-space:nowrap"><?= date('d/m/Y', strtotime($rc['date_inscription'])) ?></td>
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
                <tr><th style="width:36px"></th><th>Client</th><th>Date</th><th>Total</th><th>Statut</th><th>Modifier statut</th></tr>
                <?php foreach ($orders as $o): ?>
                <tr id="row-<?= $o['id_commande'] ?>">
                    <td style="text-align:center">
                        <button class="order-toggle-btn" id="toggle-btn-<?= $o['id_commande'] ?>" onclick="toggleOrderDetails(<?= $o['id_commande'] ?>)" title="Voir le détail" style="background:none;border:none;cursor:pointer;font-size:1rem;color:#888;transition:transform .2s">&#9654;</button>
                    </td>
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
                <tr id="detail-row-<?= $o['id_commande'] ?>" style="display:none">
                    <td colspan="6" style="padding:0">
                        <div class="order-detail-panel" id="detail-panel-<?= $o['id_commande'] ?>" style="background:#f9f9f9;padding:1rem 1.4rem;border-top:1px solid #eee">
                            <em style="color:#aaa;font-size:.85rem">Chargement...</em>
                        </div>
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
                <tr><th style="width:32px"></th><th>Nom</th><th>Email</th><th>Téléphone</th><th>Adresse</th><th>Commandes</th><th>Inscrit le</th><th></th></tr>
                <?php foreach ($clients as $c): ?>
                <tr id="client-<?= $c['id_client'] ?>">
                    <td style="text-align:center">
                        <button id="ctoggle-<?= $c['id_client'] ?>" onclick="toggleClientOrders(<?= $c['id_client'] ?>)" title="Historique des commandes" style="background:none;border:none;cursor:pointer;font-size:1rem;color:#888;transition:transform .2s">&#9654;</button>
                    </td>
                    <td style="font-weight:600"><?= htmlspecialchars($c['prenom'].' '.$c['nom']) ?></td>
                    <td style="font-size:.82rem"><?= htmlspecialchars($c['email']) ?></td>
                    <td style="font-size:.82rem"><?= htmlspecialchars($c['telephone'] ?? '—') ?></td>
                    <td style="font-size:.8rem;max-width:160px;white-space:nowrap;overflow:hidden;text-overflow:ellipsis"><?= htmlspecialchars($c['adresse'] ?? '—') ?></td>
                    <td style="text-align:center"><span style="background:#f0f0f0;padding:.2rem .6rem;border-radius:20px;font-size:.78rem;font-weight:700"><?= $c['nb_commandes'] ?></span></td>
                    <td style="font-size:.78rem;color:#aaa;white-space:nowrap"><?= date('d/m/Y', strtotime($c['date_inscription'])) ?></td>
                    <td><button class="icon-btn del-btn" title="Supprimer" onclick="deleteClient(<?= $c['id_client'] ?>, this)">🗑️</button></td>
                </tr>
                <tr id="client-orders-row-<?= $c['id_client'] ?>" style="display:none">
                    <td colspan="8" style="padding:0">
                        <div id="client-orders-panel-<?= $c['id_client'] ?>" style="background:#f9f9f9;padding:1rem 1.4rem;border-top:1px solid #eee">
                            <em style="color:#aaa;font-size:.85rem">Chargement...</em>
                        </div>
                    </td>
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
            <button class="stab"        onclick="showTab('tab-promo',this)">🏷️ Promotions (<?= count($promos ?? []) ?>)</button>
        </div>

        <!-- ── PIZZAS ── -->
        <div id="tab-pizza">
            <div class="section-card">
                <div class="section-head">
                    <h3>Pizzas</h3>
                    <button class="add-btn" onclick="openItemModal('pizza',null)">➕ Ajouter une pizza</button>
                </div>
                <div class="menu-grid">
                    <?php foreach ($pizzas as $p): ?>
                    <div class="menu-item" id="pizza-<?= $p['id_pizza'] ?>"
                         data-item='<?= htmlspecialchars(json_encode(['nom'=>$p['nom_pizza'],'prix'=>$p['prix_pizza'],'image'=>$p['image_pizza'],'image2'=>$p['image_pizza2'],'image3'=>$p['image_pizza3'],'description'=>$p['description'],'taille'=>$p['taille']]),ENT_QUOTES) ?>'>
                        <?php $pImg = $p['image_pizza'] ? (preg_match('/^https?:\/\//', $p['image_pizza']) ? $p['image_pizza'] : '../'.$p['image_pizza']) : 'https://placehold.co/200x110?text=Pizza'; ?>
                        <img class="menu-img" src="<?= htmlspecialchars($pImg) ?>" alt="" loading="lazy" onerror="this.src='https://placehold.co/200x110?text=Pizza'">
                        <div class="menu-info">
                            <div class="menu-name" title="<?= htmlspecialchars($p['nom_pizza']) ?>"><?= htmlspecialchars($p['nom_pizza']) ?></div>
                            <div class="menu-price"><?= number_format($p['prix_pizza'],2) ?> DH</div>
                            <div class="menu-foot"><span style="font-size:.75rem;color:#888"><?= htmlspecialchars($p['description'] ? mb_strimwidth($p['description'],0,40,'…') : '—') ?></span></div>
                            <div class="menu-actions">
                                <button class="action-btn edit" onclick="openItemModal('pizza',<?= $p['id_pizza'] ?>)">✏️ Modifier</button>
                                <button class="action-btn del"  onclick="deleteItem('pizza',<?= $p['id_pizza'] ?>,this)">🗑️ Supprimer</button>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- ── BOISSONS ── -->
        <div id="tab-boisson" style="display:none">
            <div class="section-card">
                <div class="section-head">
                    <h3>Boissons</h3>
                    <button class="add-btn" onclick="openItemModal('boisson',null)">➕ Ajouter une boisson</button>
                </div>
                <div class="menu-grid">
                    <?php foreach ($boissons as $b): ?>
                    <div class="menu-item" id="boisson-<?= $b['id_boisson'] ?>"
                         data-item='<?= htmlspecialchars(json_encode(['nom'=>$b['nom_boisson'],'prix'=>$b['prix_boisson'],'image'=>$b['image_boisson'],'volume'=>$b['volume']]),ENT_QUOTES) ?>'>
                        <?php $bImg = $b['image_boisson'] ? (preg_match('/^https?:\/\//', $b['image_boisson']) ? $b['image_boisson'] : '../'.$b['image_boisson']) : 'https://placehold.co/200x110?text=Boisson'; ?>
                        <img class="menu-img" src="<?= htmlspecialchars($bImg) ?>" alt="" loading="lazy" onerror="this.src='https://placehold.co/200x110?text=Boisson'">
                        <div class="menu-info">
                            <div class="menu-name" title="<?= htmlspecialchars($b['nom_boisson']) ?>"><?= htmlspecialchars($b['nom_boisson']) ?></div>
                            <div class="menu-price"><?= number_format($b['prix_boisson'],2) ?> DH</div>
                            <div class="menu-foot"><span style="font-size:.75rem;color:#888"><?= htmlspecialchars($b['volume'] ?? '—') ?></span></div>
                            <div class="menu-actions">
                                <button class="action-btn edit" onclick="openItemModal('boisson',<?= $b['id_boisson'] ?>)">✏️ Modifier</button>
                                <button class="action-btn del"  onclick="deleteItem('boisson',<?= $b['id_boisson'] ?>,this)">🗑️ Supprimer</button>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- ── PROMOTIONS ── -->
        <div id="tab-promo" style="display:none">
            <div class="section-card">
                <div class="section-head">
                    <h3>Promotions</h3>
                    <button class="add-btn" onclick="openPromoModal(null)">➕ Ajouter une promo</button>
                </div>
                <?php if (empty($promos)): ?>
                    <div class="empty-state">Aucune promotion pour l'instant.</div>
                <?php else: ?>
                <div style="overflow-x:auto">
                <table class="tbl" id="promoTable">
                    <tr><th>Pizza liée</th><th>Image</th><th>Réduction</th><th>Statut</th><th>Début</th><th>Fin</th><th></th></tr>
                    <?php foreach ($promos as $pr): ?>
                    <tr id="promo-<?= $pr['id_promotion'] ?>" data-promo='<?= htmlspecialchars(json_encode($pr),ENT_QUOTES) ?>'>
                        <td style="font-size:.8rem;font-weight:600"><?= $pr['nom_pizza'] ? htmlspecialchars($pr['nom_pizza']) : '<span style="color:#bbb">Toutes</span>' ?></td>
                        <td><?php $piSrc = $pr['image_promotion'] ? (preg_match('/^https?:\/\//',$pr['image_promotion']) ? $pr['image_promotion'] : '../'.$pr['image_promotion']) : ''; ?>
                            <?php if ($piSrc): ?><img src="<?= htmlspecialchars($piSrc) ?>" style="width:48px;height:36px;object-fit:cover;border-radius:5px" onerror="this.style.display='none'"><?php else: ?>—<?php endif; ?></td>
                        <td><span style="background:#dcfce7;color:#166534;padding:.2rem .6rem;border-radius:20px;font-size:.75rem;font-weight:700"><?= $pr['taux_reduction'] !== null ? '-'.number_format($pr['taux_reduction'],0).'%' : '—' ?></span></td>
                        <td style="font-size:.8rem"><?= htmlspecialchars($pr['statut'] ?? '—') ?></td>
                        <td style="font-size:.78rem;color:#888"><?= $pr['date_debut'] ? date('d/m/Y',strtotime($pr['date_debut'])) : '—' ?></td>
                        <td style="font-size:.78rem;color:#888"><?= $pr['date_fin'] ? date('d/m/Y',strtotime($pr['date_fin'])) : '—' ?></td>
                        <td style="white-space:nowrap">
                            <button class="icon-btn" style="color:#6366f1" title="Modifier" onclick="openPromoModal(<?= $pr['id_promotion'] ?>)">✏️</button>
                            <button class="icon-btn del-btn" title="Supprimer" onclick="deletePromo(<?= $pr['id_promotion'] ?>,this)">🗑️</button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </table>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <?php elseif ($page === 'livreurs'): ?>
        <!-- ════ LIVREURS ════ -->
        <!-- Create form -->
        <div class="section-card" style="margin-bottom:1.5rem">
            <div class="section-head"><h3>➕ Ajouter un livreur</h3></div>
            <div style="padding:1.2rem 1.4rem">
                <div style="display:grid;grid-template-columns:1fr 1fr 1fr 1fr 1fr 1fr 1fr auto;gap:.8rem;align-items:end">
                    <div>
                        <label style="font-size:.72rem;font-weight:700;color:#aaa;text-transform:uppercase;letter-spacing:.05em;display:block;margin-bottom:.3rem">Nom *</label>
                        <input id="lvNom" type="text" placeholder="Ex: Alaoui" style="width:100%;padding:.55rem .9rem;border:1.5px solid #e5e5e5;border-radius:9px;font-family:'Poppins',sans-serif;font-size:.88rem;outline:none">
                    </div>
                    <div>
                        <label style="font-size:.72rem;font-weight:700;color:#aaa;text-transform:uppercase;letter-spacing:.05em;display:block;margin-bottom:.3rem">Prénom *</label>
                        <input id="lvPrenom" type="text" placeholder="Ex: Karim" style="width:100%;padding:.55rem .9rem;border:1.5px solid #e5e5e5;border-radius:9px;font-family:'Poppins',sans-serif;font-size:.88rem;outline:none">
                    </div>
                    <div>
                        <label style="font-size:.72rem;font-weight:700;color:#aaa;text-transform:uppercase;letter-spacing:.05em;display:block;margin-bottom:.3rem">Téléphone</label>
                        <input id="lvTel" type="text" placeholder="Ex: 0612345678" style="width:100%;padding:.55rem .9rem;border:1.5px solid #e5e5e5;border-radius:9px;font-family:'Poppins',sans-serif;font-size:.88rem;outline:none">
                    </div>
                    <div>
                        <label style="font-size:.72rem;font-weight:700;color:#aaa;text-transform:uppercase;letter-spacing:.05em;display:block;margin-bottom:.3rem">Photo</label>
                        <input id="lvPhoto" type="file" accept="image/*" style="width:100%;padding:.4rem .6rem;border:1.5px solid #e5e5e5;border-radius:9px;font-family:'Poppins',sans-serif;font-size:.82rem;outline:none">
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
                <tr><th></th><th>Nom</th><th>Prénom</th><th>Téléphone</th><th>Email</th><th>Zone</th><th>Livraisons</th><th>Créé le</th><th></th></tr>
                <?php foreach ($livreurs as $lv): ?>
                <tr id="lv-<?= $lv['id_livreur'] ?>" data-lv='<?= htmlspecialchars(json_encode(['nom'=>$lv['nom'],'prenom'=>$lv['prenom'],'telephone'=>$lv['telephone'],'email'=>$lv['email'],'zone'=>$lv['zone'],'photo'=>$lv['photo']]),ENT_QUOTES) ?>'>
                    <td><?php if ($lv['photo']): ?><img src="../<?= htmlspecialchars($lv['photo']) ?>" style="width:36px;height:36px;border-radius:50%;object-fit:cover;border:2px solid #e5e5e5" alt=""><?php else: ?><div style="width:36px;height:36px;border-radius:50%;background:#f0f0f0;display:flex;align-items:center;justify-content:center;font-size:1rem">👤</div><?php endif; ?></td>
                    <td style="font-weight:600"><?= htmlspecialchars($lv['nom'] ?? '—') ?></td>
                    <td style="font-size:.85rem"><?= htmlspecialchars($lv['prenom'] ?? '—') ?></td>
                    <td style="font-size:.85rem"><?= htmlspecialchars($lv['telephone'] ?? '—') ?></td>
                    <td style="font-size:.85rem"><?= htmlspecialchars($lv['email']) ?></td>
                    <td><?= htmlspecialchars($lv['zone'] ?? '—') ?></td>
                    <td style="text-align:center"><span style="background:#f0f0f0;padding:.2rem .6rem;border-radius:20px;font-size:.78rem;font-weight:700"><?= $lv['nb_livraisons'] ?></span></td>
                    <td style="font-size:.78rem;color:#aaa;white-space:nowrap"><?= date('d/m/Y', strtotime($lv['date_recrutement'])) ?></td>
                    <td style="white-space:nowrap">
                        <button class="icon-btn" style="color:#6366f1" title="Modifier" onclick="openEditLivreur(<?= $lv['id_livreur'] ?>)">✏️</button>
                        <button class="icon-btn del-btn" onclick="deleteLivreur(<?= $lv['id_livreur'] ?>, this)" title="Supprimer">🗑️</button>
                    </td>
                </tr>
                <?php endforeach; ?>
            </table>
            </div>
            <?php endif; ?>
        </div>

        <?php elseif ($page === 'avis'): ?>
        <!-- ════ AVIS CLIENTS ════ -->

        <!-- Pizza filter bar -->
        <div class="section-card" style="margin-bottom:1rem">
            <div style="padding:.9rem 1.2rem">
                <div style="display:flex;gap:.5rem;flex-wrap:wrap;align-items:center">
                    <button class="avis-filter-btn active" data-pizza="0" onclick="filterAvis(0, this)">
                        <span style="font-size:.85rem;font-weight:700">Toutes les pizzas</span>
                        <span class="avis-filter-count"><?= count($avis_list ?? []) ?></span>
                    </button>
                    <?php foreach ($pizzas_avis_stats ?? [] as $ps): ?>
                    <?php
                        $avg = round((float)$ps['avg_note']);
                        $avgStars = '';
                        for ($i = 1; $i <= 5; $i++) $avgStars .= $i <= $avg ? '★' : '☆';
                    ?>
                    <button class="avis-filter-btn" data-pizza="<?= $ps['id_pizza'] ?>" onclick="filterAvis(<?= $ps['id_pizza'] ?>, this)">
                        <?php if ($ps['image_pizza']): ?>
                        <img src="../<?= htmlspecialchars($ps['image_pizza']) ?>" style="width:26px;height:26px;border-radius:6px;object-fit:cover;flex-shrink:0" alt="">
                        <?php endif; ?>
                        <span style="font-size:.84rem;font-weight:700"><?= htmlspecialchars($ps['nom_pizza']) ?></span>
                        <span style="color:#f59e0b;font-size:.78rem;letter-spacing:.05em"><?= $avgStars ?> <span style="color:#aaa;font-size:.7rem"><?= $ps['avg_note'] ?></span></span>
                        <span class="avis-filter-count"><?= $ps['nb_avis'] ?></span>
                    </button>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>

        <!-- Avis table -->
        <div class="section-card">
            <div class="section-head">
                <h3 id="avisTitle">Avis clients (<?= count($avis_list ?? []) ?>)</h3>
            </div>
            <?php if (empty($avis_list)): ?>
                <div class="empty-state">Aucun avis pour l'instant.</div>
            <?php else: ?>
            <div style="overflow-x:auto">
            <table class="tbl" id="avisTable">
                <tr><th>Pizza</th><th>Auteur</th><th>Note</th><th>Commentaire</th><th>Date</th><th></th></tr>
                <?php foreach ($avis_list as $av): ?>
                <?php
                    $stars = '';
                    for ($i=1;$i<=5;$i++) $stars .= $i<=$av['note'] ? '★' : '☆';
                ?>
                <tr id="avis-<?= $av['id_avis'] ?>" data-pizza="<?= $av['id_pizza'] ?>">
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

        <?php elseif ($page === 'profil'): ?>
        <!-- ════ ADMIN PROFILE ════ -->
        <div style="display:flex;gap:1.5rem;align-items:flex-start;flex-wrap:wrap">

            <!-- Left: info card -->
            <div class="section-card" style="flex:1;min-width:280px;overflow:visible">
                <div style="padding:1.4rem 1.6rem;border-bottom:1px solid #f0f0f0">
                    <h3 style="font-size:1rem;font-weight:800;margin:0">👤 Informations du compte</h3>
                </div>
                <div style="padding:1.4rem 1.6rem">
                <?php if ($profileSuccess): ?>
                    <div style="background:#d1fae5;color:#065f46;border-radius:10px;padding:.75rem 1rem;margin-bottom:1rem;font-size:.88rem;font-weight:600">✅ <?= htmlspecialchars($profileSuccess) ?></div>
                <?php endif; ?>
                <?php if ($profileError): ?>
                    <div style="background:#fee2e2;color:#991b1b;border-radius:10px;padding:.75rem 1rem;margin-bottom:1rem;font-size:.88rem;font-weight:600">❌ <?= htmlspecialchars($profileError) ?></div>
                <?php endif; ?>
                <form method="POST" action="index.php?page=profil">
                    <input type="hidden" name="update_admin_profile" value="1">
                    <div class="mf-group">
                        <label class="mf-label">Nom *</label>
                        <input type="text" name="nom" class="mf-input" required value="<?= htmlspecialchars($adminProfile['nom'] ?? '') ?>">
                    </div>
                    <div class="mf-group">
                        <label class="mf-label">Email *</label>
                        <input type="email" name="email" class="mf-input" required value="<?= htmlspecialchars($adminProfile['email'] ?? '') ?>">
                    </div>
                    <button type="submit" class="mf-btn-save" style="width:100%;padding:.75rem;font-size:.9rem;margin-top:.4rem">💾 Enregistrer</button>
                </form>
                </div>
            </div>

            <!-- Right: password card -->
            <div class="section-card" style="flex:1;min-width:280px;overflow:visible">
                <div style="padding:1.4rem 1.6rem;border-bottom:1px solid #f0f0f0">
                    <h3 style="font-size:1rem;font-weight:800;margin:0">🔒 Changer le mot de passe</h3>
                </div>
                <div style="padding:1.4rem 1.6rem">
                <p style="font-size:.83rem;color:#aaa;margin:0 0 1.2rem">Laissez vide si vous ne souhaitez pas modifier votre mot de passe.</p>
                <form method="POST" action="index.php?page=profil">
                    <input type="hidden" name="update_admin_profile" value="1">
                    <input type="hidden" name="nom" value="<?= htmlspecialchars($adminProfile['nom'] ?? '') ?>">
                    <input type="hidden" name="email" value="<?= htmlspecialchars($adminProfile['email'] ?? '') ?>">
                    <div class="mf-group">
                        <label class="mf-label">Mot de passe actuel *</label>
                        <input type="password" name="current_password" class="mf-input" placeholder="••••••••">
                    </div>
                    <div class="mf-group">
                        <label class="mf-label">Nouveau mot de passe</label>
                        <input type="password" name="new_password" class="mf-input" placeholder="••••••••">
                    </div>
                    <div class="mf-group">
                        <label class="mf-label">Confirmer le mot de passe</label>
                        <input type="password" name="confirm_password" class="mf-input" placeholder="••••••••">
                    </div>
                    <button type="submit" class="mf-btn-save" style="width:100%;padding:.75rem;font-size:.9rem;margin-top:.4rem">🔑 Mettre à jour</button>
                </form>
                </div>
            </div>

        </div>

        <?php endif; ?>

        </div><!-- /content -->
    </div><!-- /main -->
</div><!-- /shell -->

<!-- ── Edit Livreur Modal ── -->
<div id="lvEditModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:2000;align-items:center;justify-content:center">
    <div style="background:#fff;border-radius:18px;padding:2rem;width:100%;max-width:480px;margin:1rem;box-shadow:0 20px 60px rgba(0,0,0,.3)">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1.2rem">
            <h3 style="font-size:1rem;font-weight:800">✏️ Modifier le livreur</h3>
            <button onclick="closeLvModal()" style="background:none;border:none;font-size:1.3rem;cursor:pointer;color:#999">✕</button>
        </div>
        <input type="hidden" id="lvEditId">
        <input type="hidden" id="lvEditCurrentPhoto">
        <div style="display:flex;align-items:center;gap:1rem;margin-bottom:.8rem">
            <img id="lvEditPhotoPreview" src="" alt="" style="width:64px;height:64px;border-radius:50%;object-fit:cover;border:2px solid #e5e5e5;display:none">
            <div id="lvEditPhotoPlaceholder" style="width:64px;height:64px;border-radius:50%;background:#f0f0f0;display:flex;align-items:center;justify-content:center;font-size:1.6rem;flex-shrink:0">👤</div>
            <div class="mf-group" style="flex:1;margin:0">
                <label class="mf-label">Photo <span style="font-weight:400;text-transform:none;color:#bbb">(laisser vide = inchangée)</span></label>
                <input id="lvEditPhoto" type="file" accept="image/*" class="mf-input" style="padding:.35rem .6rem">
            </div>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:.8rem">
            <div class="mf-group">
                <label class="mf-label">Nom *</label>
                <input id="lvEditNom" type="text" class="mf-input" placeholder="Ex: Alaoui">
            </div>
            <div class="mf-group">
                <label class="mf-label">Prénom *</label>
                <input id="lvEditPrenom" type="text" class="mf-input" placeholder="Ex: Karim">
            </div>
            <div class="mf-group">
                <label class="mf-label">Téléphone</label>
                <input id="lvEditTel" type="text" class="mf-input" placeholder="Ex: 0612345678">
            </div>
            <div class="mf-group">
                <label class="mf-label">Email *</label>
                <input id="lvEditEmail" type="email" class="mf-input" placeholder="livreur@pizza.ma">
            </div>
            <div class="mf-group">
                <label class="mf-label">Zone</label>
                <input id="lvEditZone" type="text" class="mf-input" placeholder="Ex: Casablanca Centre">
            </div>
        </div>
        <div class="mf-group">
            <label class="mf-label">Nouveau mot de passe <span style="font-weight:400;text-transform:none;color:#bbb">(laisser vide = inchangé)</span></label>
            <input id="lvEditPass" type="text" class="mf-input" placeholder="Laisser vide pour ne pas changer">
        </div>
        <div id="lvEditError" class="mf-error" style="display:none"></div>
        <div style="display:flex;gap:.7rem;justify-content:flex-end;margin-top:1.2rem">
            <button onclick="closeLvModal()" class="mf-btn-cancel">Annuler</button>
            <button onclick="saveEditLivreur()" class="mf-btn-save">Enregistrer</button>
        </div>
    </div>
</div>

<!-- ── Item Modal (Pizza / Boisson) ── -->
<div id="itemModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:2000;align-items:center;justify-content:center">
    <div style="background:#fff;border-radius:18px;padding:2rem;width:100%;max-width:480px;margin:1rem;box-shadow:0 20px 60px rgba(0,0,0,.3);max-height:90vh;overflow-y:auto">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1.2rem">
            <h3 id="itemModalTitle" style="font-size:1rem;font-weight:800"></h3>
            <button onclick="closeItemModal()" style="background:none;border:none;font-size:1.3rem;cursor:pointer;color:#999">✕</button>
        </div>
        <div class="mf-group">
            <label class="mf-label">Nom *</label>
            <input id="itemNom" type="text" class="mf-input" placeholder="Nom de l'article">
        </div>
        <div class="mf-group">
            <label class="mf-label">Prix (DH) *</label>
            <input id="itemPrix" type="number" step="0.01" min="0" class="mf-input" placeholder="Ex: 80.00">
        </div>
        <div id="itemExtraFields">
            <!-- extra fields injected by JS -->
        </div>
        <div id="itemMainImg"></div>
        <div id="itemError" class="mf-error" style="display:none"></div>
        <div style="display:flex;gap:.7rem;justify-content:flex-end;margin-top:1.2rem">
            <button onclick="closeItemModal()" class="mf-btn-cancel">Annuler</button>
            <button onclick="saveItem()" class="mf-btn-save">Enregistrer</button>
        </div>
    </div>
</div>

<!-- ── Promo Modal ── -->
<div id="promoModal" style="display:none;position:fixed;inset:0;background:rgba(0,0,0,.5);z-index:2000;align-items:center;justify-content:center">
    <div style="background:#fff;border-radius:18px;padding:2rem;width:100%;max-width:460px;margin:1rem;box-shadow:0 20px 60px rgba(0,0,0,.3);max-height:90vh;overflow-y:auto">
        <div style="display:flex;align-items:center;justify-content:space-between;margin-bottom:1.2rem">
            <h3 id="promoModalTitle" style="font-size:1rem;font-weight:800"></h3>
            <button onclick="closePromoModal()" style="background:none;border:none;font-size:1.3rem;cursor:pointer;color:#999">✕</button>
        </div>
        <div class="mf-group">
            <label class="mf-label">Pizza concernée</label>
            <select id="promoPizzaId" class="mf-input">
                <option value="">— Toutes les pizzas (générique) —</option>
                <?php foreach (($pizzas ?? $pdo->query('SELECT id_pizza, nom_pizza FROM pizza ORDER BY nom_pizza')->fetchAll()) as $pz): ?>
                <option value="<?= $pz['id_pizza'] ?>"><?= htmlspecialchars($pz['nom_pizza']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div style="display:grid;grid-template-columns:1fr 1fr;gap:.8rem">
            <div class="mf-group">
                <label class="mf-label">Réduction (%)</label>
                <input id="promoTaux" type="number" step="0.01" min="0" max="100" class="mf-input" placeholder="Ex: 25">
            </div>
            <div class="mf-group">
                <label class="mf-label">Statut / Badge</label>
                <input id="promoStatut" type="text" class="mf-input" placeholder="Ex: WEEKEND">
            </div>
            <div class="mf-group">
                <label class="mf-label">Date de début</label>
                <input id="promoDebut" type="date" class="mf-input">
            </div>
            <div class="mf-group">
                <label class="mf-label">Date de fin</label>
                <input id="promoFin" type="date" class="mf-input">
            </div>
        </div>
        <div id="promoImageField"></div>
        <div id="promoError" class="mf-error" style="display:none"></div>
        <div style="display:flex;gap:.7rem;justify-content:flex-end;margin-top:1.2rem">
            <button onclick="closePromoModal()" class="mf-btn-cancel">Annuler</button>
            <button onclick="savePromo()" class="mf-btn-save">Enregistrer</button>
        </div>
    </div>
</div>

<script>
    // Update order status
    const statusLabels = {
        'en_attente':   '⏳ En attente',
        'en_livraison': '🛵 En livraison',
        'livree':       '✅ Livrée',
        'annulee':      '❌ Annulée'
    };
    const statusColors = {
        'en_attente':   '#f59e0b',
        'en_livraison': '#8b5cf6',
        'livree':       '#10b981',
        'annulee':      '#ef4444'
    };

    function toggleClientOrders(id) {
        const row   = document.getElementById('client-orders-row-' + id);
        const panel = document.getElementById('client-orders-panel-' + id);
        const btn   = document.getElementById('ctoggle-' + id);
        if (!row) return;
        const isOpen = row.style.display !== 'none';
        if (isOpen) { row.style.display = 'none'; btn.style.transform = 'rotate(0deg)'; return; }
        row.style.display = '';
        btn.style.transform = 'rotate(90deg)';
        if (panel.dataset.loaded) return;
        fetch('?action=get_client_orders', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({id_client: id})
        })
        .then(r => r.json())
        .then(data => {
            if (!data.ok || !data.orders.length) {
                panel.innerHTML = '<em style="color:#aaa;font-size:.85rem">Aucune commande pour ce client.</em>';
                panel.dataset.loaded = '1';
                return;
            }
            let html = '';
            data.orders.forEach(o => {
                const label = statusLabels[o.statut_commande] || o.statut_commande;
                const color = statusColors[o.statut_commande] || '#6b7280';
                const d = new Date(o.date_commande);
                const dateStr = d.toLocaleDateString('fr-FR') + ' ' + d.toLocaleTimeString('fr-FR', {hour:'2-digit',minute:'2-digit'});
                // items summary
                const itemsSummary = (o.lines || []).map(l => {
                    const icon = l.type === 'boisson' ? '🥤' : '🍕';
                    return `${icon} ${l.nom} x${l.quantite}`;
                }).join(', ') || '—';
                html += `<div style="display:flex;align-items:center;gap:1rem;padding:.65rem 1rem;border-top:1px solid #eee;flex-wrap:wrap">`;
                html += `<div style="flex:1;min-width:200px;font-size:.83rem;color:#333">${itemsSummary}</div>`;
                html += `<div style="font-size:.78rem;color:#aaa;white-space:nowrap">${dateStr}</div>`;
                html += `<span style="display:inline-flex;align-items:center;padding:.15rem .55rem;border-radius:20px;font-size:.72rem;font-weight:700;color:#fff;background:${color};white-space:nowrap">${label}</span>`;
                html += `<div style="font-weight:700;color:#E31837;white-space:nowrap;min-width:70px;text-align:right">${parseFloat(o.total).toFixed(2)} DH</div>`;
                html += '</div>';
            });
            panel.innerHTML = html;
            panel.dataset.loaded = '1';
        })
        .catch(() => { panel.innerHTML = '<em style="color:red;font-size:.85rem">Erreur de chargement.</em>'; });
    }

    function toggleOrderDetails(id) {
        const row = document.getElementById('detail-row-' + id);
        const panel = document.getElementById('detail-panel-' + id);
        const btn = document.getElementById('toggle-btn-' + id);
        if (!row || !panel) return;
        const isOpen = row.style.display !== 'none';
        if (isOpen) {
            row.style.display = 'none';
            btn.style.transform = 'rotate(0deg)';
            return;
        }
        row.style.display = '';
        btn.style.transform = 'rotate(90deg)';
        if (panel.dataset.loaded) return;
        fetch('?action=get_order_details', {
            method: 'POST',
            headers: {'Content-Type': 'application/json'},
            body: JSON.stringify({id_commande: id})
        })
        .then(r => r.json())
        .then(data => {
            if (!data.ok || !data.lines.length) {
                panel.innerHTML = '<em style="color:#aaa;font-size:.85rem">Aucun article trouvé.</em>';
                return;
            }
            let html = '<table style="width:100%;border-collapse:collapse;font-size:.82rem">';
            html += '<thead><tr style="color:#888"><th style="text-align:left;padding:.3rem .5rem">Article</th><th style="text-align:center;padding:.3rem .5rem">Type</th><th style="text-align:center;padding:.3rem .5rem">Qté</th><th style="text-align:right;padding:.3rem .5rem">Prix unit.</th><th style="text-align:right;padding:.3rem .5rem">Sous-total</th></tr></thead><tbody>';
            data.lines.forEach(l => {
                const sub = (parseFloat(l.prix_unitaire) * parseInt(l.quantite)).toFixed(2);
                const typeLabel = l.type === 'boisson' ? '🥤 Boisson' : '🍕 Pizza';
                html += `<tr style="border-top:1px solid #eee">`;
                html += `<td style="padding:.35rem .5rem;font-weight:600">${l.nom || '—'}</td>`;
                html += `<td style="text-align:center;padding:.35rem .5rem;color:#888">${typeLabel}</td>`;
                html += `<td style="text-align:center;padding:.35rem .5rem">${l.quantite}</td>`;
                html += `<td style="text-align:right;padding:.35rem .5rem">${parseFloat(l.prix_unitaire).toFixed(2)} DH</td>`;
                html += `<td style="text-align:right;padding:.35rem .5rem;font-weight:700;color:#E31837">${sub} DH</td>`;
                html += '</tr>';
            });
            html += '</tbody></table>';
            panel.innerHTML = html;
            panel.dataset.loaded = '1';
        })
        .catch(() => { panel.innerHTML = '<em style="color:red;font-size:.85rem">Erreur de chargement.</em>'; });
    }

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
        ['tab-pizza','tab-boisson','tab-promo'].forEach(t => {
            const el = document.getElementById(t);
            if (el) el.style.display = t === tabId ? '' : 'none';
        });
    }

    // ── Item Modal (Pizza / Boisson) ──
    let _itemType = null, _itemId = null;
    let _currentImage = '', _currentImage2 = '', _currentImage3 = '';
    function previewImg(input, previewId) {
        const prev = document.getElementById(previewId);
        if (!prev || !input.files || !input.files[0]) return;
        prev.src = URL.createObjectURL(input.files[0]);
        prev.style.display = '';
        const nm = document.getElementById(input.id + 'Name');
        if (nm) nm.textContent = input.files[0].name;
    }
    function makeUploadField(fileId, labelText, currentPath) {
        const src = currentPath ? (currentPath.match(/^https?:\/\//) ? currentPath : '../' + currentPath) : '';
        const fname = currentPath ? currentPath.split('/').pop() : 'Aucun fichier';
        return `<div class="mf-group">
            <label class="mf-label">${labelText}</label>
            <div style="display:flex;align-items:center;gap:.7rem;flex-wrap:wrap">
                <img id="${fileId}Prev" src="${src}" alt="" class="img-up-preview"${src ? '' : ' style="display:none"'}>
                <label class="img-up-btn">📁 Choisir
                    <input id="${fileId}" type="file" accept="image/*" style="display:none"
                           onchange="previewImg(this,'${fileId}Prev')">
                </label>
                <span id="${fileId}Name" style="font-size:.75rem;color:#888">${fname}</span>
            </div>
        </div>`;
    }
    function openItemModal(type, id) {
        _itemType = type;
        _itemId   = id;
        const label = type === 'pizza' ? 'Pizza' : 'Boisson';
        document.getElementById('itemModalTitle').textContent = id ? 'Modifier ' + label : 'Ajouter ' + label;
        let data = {};
        if (id) {
            const card = document.getElementById(type + '-' + id);
            if (card && card.dataset.item) data = JSON.parse(card.dataset.item);
        }
        _currentImage  = data.image  || '';
        _currentImage2 = data.image2 || '';
        _currentImage3 = data.image3 || '';
        document.getElementById('itemNom').value  = data.nom  || '';
        document.getElementById('itemPrix').value = data.prix || '';
        // Extra fields
        const extra = document.getElementById('itemExtraFields');
        if (type === 'pizza') {
            extra.innerHTML = `
                <div class="mf-group"><label class="mf-label">Taille</label>
                <input id="itemTaille" type="text" class="mf-input" placeholder="Ex: 30cm" value="${(data.taille||'').replace(/"/g,'&quot;')}"></div>
                <div class="mf-group"><label class="mf-label">Description</label>
                <textarea id="itemDesc" class="mf-input" rows="2" placeholder="Ingrédients...">${(data.description||'')}</textarea></div>
                ${makeUploadField('itemImageFile2','Image 2',_currentImage2)}
                ${makeUploadField('itemImageFile3','Image 3',_currentImage3)}`;
        } else {
            extra.innerHTML = `<div class="mf-group"><label class="mf-label">Volume</label>
                <input id="itemVol" type="text" class="mf-input" placeholder="Ex: 33cl" value="${(data.volume||'').replace(/"/g,'&quot;')}"></div>`;
        }
        document.getElementById('itemMainImg').innerHTML = makeUploadField('itemImageFile', 'Image principale', _currentImage);
        document.getElementById('itemError').style.display = 'none';
        document.getElementById('itemModal').style.display = 'flex';
    }
    function closeItemModal() { document.getElementById('itemModal').style.display = 'none'; }
    function saveItem() {
        const nom  = document.getElementById('itemNom').value.trim();
        const prix = parseFloat(document.getElementById('itemPrix').value);
        const errEl = document.getElementById('itemError');
        errEl.style.display = 'none';
        if (!nom || isNaN(prix) || prix <= 0) { errEl.textContent = 'Le nom et un prix > 0 sont requis.'; errEl.style.display = 'block'; return; }
        const action = _itemType === 'pizza' ? 'save_pizza' : 'save_boisson';
        const fd = new FormData();
        fd.append('id',   _itemId || 0);
        fd.append('nom',  nom);
        fd.append('prix', prix);
        fd.append('current_image', _currentImage);
        const f1 = document.getElementById('itemImageFile');
        if (f1 && f1.files[0]) fd.append('image', f1.files[0]);
        if (_itemType === 'pizza') {
            fd.append('description', (document.getElementById('itemDesc')?.value    || '').trim());
            fd.append('taille',      (document.getElementById('itemTaille')?.value  || '').trim());
            fd.append('current_image2', _currentImage2);
            fd.append('current_image3', _currentImage3);
            const f2 = document.getElementById('itemImageFile2');
            const f3 = document.getElementById('itemImageFile3');
            if (f2 && f2.files[0]) fd.append('image2', f2.files[0]);
            if (f3 && f3.files[0]) fd.append('image3', f3.files[0]);
        } else {
            fd.append('volume', (document.getElementById('itemVol')?.value || '').trim());
        }
        fetch('index.php?action=' + action, { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.ok) { closeItemModal(); location.reload(); }
            else { errEl.textContent = d.error || 'Erreur.'; errEl.style.display = 'block'; }
        })
        .catch(() => { errEl.textContent = 'Erreur réseau.'; errEl.style.display = 'block'; });
    }
    function deleteItem(type, id, btn) {
        if (!confirm('Supprimer cet élément ? Cette action est irréversible.')) return;
        btn.disabled = true;
        const action = type === 'pizza' ? 'delete_pizza' : 'delete_boisson';
        fetch('index.php?action=' + action, {
            method: 'POST', headers: {'Content-Type':'application/json'},
            body: JSON.stringify({ id })
        })
        .then(r => r.json())
        .then(d => {
            if (d.ok) { document.getElementById(type + '-' + id)?.remove(); }
            else { alert(d.error || 'Impossible de supprimer.'); btn.disabled = false; }
        })
        .catch(() => { alert('Erreur réseau.'); btn.disabled = false; });
    }

    // ── Promo Modal ──
    let _promoId = null, _currentPromoImage = '';
    function openPromoModal(id) {
        _promoId = id;
        document.getElementById('promoModalTitle').textContent = id ? 'Modifier la promotion' : 'Ajouter une promotion';
        let data = {};
        if (id) {
            const row = document.getElementById('promo-' + id);
            if (row && row.dataset.promo) data = JSON.parse(row.dataset.promo);
        }
        _currentPromoImage = data.image_promotion || '';
        const pizzaSel = document.getElementById('promoPizzaId');
        if (pizzaSel) pizzaSel.value = data.id_pizza != null ? data.id_pizza : '';
        document.getElementById('promoTaux').value   = data.taux_reduction   != null ? data.taux_reduction   : '';
        document.getElementById('promoStatut').value = data.statut           || '';
        document.getElementById('promoDebut').value  = data.date_debut       || '';
        document.getElementById('promoFin').value    = data.date_fin         || '';
        document.getElementById('promoImageField').innerHTML = makeUploadField('promoImageFile', 'Image de la promotion', _currentPromoImage);
        document.getElementById('promoError').style.display = 'none';
        document.getElementById('promoModal').style.display = 'flex';
    }
    function closePromoModal() { document.getElementById('promoModal').style.display = 'none'; }
    function savePromo() {
        const pizzaId = document.getElementById('promoPizzaId').value;
        const taux   = document.getElementById('promoTaux').value;
        const statut = document.getElementById('promoStatut').value.trim();
        const debut  = document.getElementById('promoDebut').value;
        const fin    = document.getElementById('promoFin').value;
        const errEl  = document.getElementById('promoError');
        errEl.style.display = 'none';
        const fd = new FormData();
        fd.append('id',            _promoId || 0);
        fd.append('id_pizza',      pizzaId);
        fd.append('taux',          taux);
        fd.append('statut',        statut);
        fd.append('date_debut',    debut);
        fd.append('date_fin',      fin);
        fd.append('current_image', _currentPromoImage);
        const fi = document.getElementById('promoImageFile');
        if (fi && fi.files[0]) fd.append('image', fi.files[0]);
        fetch('index.php?action=save_promo', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.ok) { closePromoModal(); location.reload(); }
            else { errEl.textContent = d.error || 'Erreur.'; errEl.style.display = 'block'; }
        })
        .catch(() => { errEl.textContent = 'Erreur réseau.'; errEl.style.display = 'block'; });
    }
    function deletePromo(id, btn) {
        if (!confirm('Supprimer cette promotion ?')) return;
        btn.disabled = true;
        fetch('index.php?action=delete_promo', {
            method: 'POST', headers: {'Content-Type':'application/json'},
            body: JSON.stringify({ id })
        })
        .then(r => r.json())
        .then(d => {
            if (d.ok) { document.getElementById('promo-' + id)?.remove(); }
            else { alert(d.error || 'Impossible de supprimer.'); btn.disabled = false; }
        })
        .catch(() => { alert('Erreur réseau.'); btn.disabled = false; });
    }

    // Create livreur
    function createLivreur() {
        const nom    = document.getElementById('lvNom').value.trim();
        const prenom = document.getElementById('lvPrenom').value.trim();
        const tel    = document.getElementById('lvTel').value.trim();
        const email  = document.getElementById('lvEmail').value.trim();
        const pass   = document.getElementById('lvPass').value.trim();
        const zone   = document.getElementById('lvZone').value.trim();
        const errEl  = document.getElementById('lvError');
        const btn    = document.getElementById('lvCreateBtn');
        errEl.style.display = 'none';
        if (!nom || !prenom || !email || !pass) { errEl.textContent = 'Nom, prénom, email et mot de passe sont requis.'; errEl.style.display = 'block'; return; }
        btn.disabled = true; btn.textContent = '...';
        const fd = new FormData();
        fd.append('nom', nom); fd.append('prenom', prenom); fd.append('telephone', tel);
        fd.append('email', email); fd.append('password', pass); fd.append('zone', zone);
        const photoFile = document.getElementById('lvPhoto').files[0];
        if (photoFile) fd.append('photo', photoFile);
        fetch('index.php?action=create_livreur', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.ok) {
                const tbody = document.querySelector('#livreursTable') || null;
                if (tbody) {
                    const today = new Date().toLocaleDateString('fr-FR');
                    const tr = document.createElement('tr');
                    tr.id = 'lv-' + d.id;
                    tr.dataset.lv = JSON.stringify({ nom, prenom, telephone: tel, email, zone, photo: d.photo || '' });
                    const avatarHtml = d.photo
                        ? `<img src="../${d.photo}" style="width:36px;height:36px;border-radius:50%;object-fit:cover;border:2px solid #e5e5e5" alt="">`
                        : `<div style="width:36px;height:36px;border-radius:50%;background:#f0f0f0;display:flex;align-items:center;justify-content:center;font-size:1rem">👤</div>`;
                    tr.innerHTML = `<td>${avatarHtml}</td><td style="font-weight:600">${nom||'—'}</td><td style="font-size:.85rem">${prenom||'—'}</td><td style="font-size:.85rem">${tel||'—'}</td><td style="font-size:.85rem">${email}</td><td>${zone||'—'}</td><td style="text-align:center"><span style="background:#f0f0f0;padding:.2rem .6rem;border-radius:20px;font-size:.78rem;font-weight:700">0</span></td><td style="font-size:.78rem;color:#aaa">${today}</td><td style="white-space:nowrap"><button class="icon-btn" style="color:#6366f1" title="Modifier" onclick="openEditLivreur(${d.id})">✏️</button><button class="icon-btn del-btn" onclick="deleteLivreur(${d.id},this)" title="Supprimer">🗑️</button></td>`;
                    tbody.querySelector('tbody')?.appendChild(tr) || tbody.appendChild(tr);
                }
                ['lvNom','lvPrenom','lvTel','lvEmail','lvPass','lvZone'].forEach(id => document.getElementById(id).value = '');
                document.getElementById('lvPhoto').value = '';
            } else {
                errEl.textContent = d.error || 'Erreur.'; errEl.style.display = 'block';
            }
            btn.disabled = false; btn.textContent = 'Créer';
        })
        .catch(() => { errEl.textContent = 'Erreur réseau.'; errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Créer'; });
    }

    // Edit livreur
    function openEditLivreur(id) {
        const row = document.getElementById('lv-' + id);
        const data = row && row.dataset.lv ? JSON.parse(row.dataset.lv) : {};
        document.getElementById('lvEditId').value           = id;
        document.getElementById('lvEditCurrentPhoto').value = data.photo || '';
        document.getElementById('lvEditNom').value          = data.nom       || '';
        document.getElementById('lvEditPrenom').value       = data.prenom    || '';
        document.getElementById('lvEditTel').value          = data.telephone || '';
        document.getElementById('lvEditEmail').value        = data.email     || '';
        document.getElementById('lvEditZone').value         = data.zone      || '';
        document.getElementById('lvEditPass').value         = '';
        document.getElementById('lvEditPhoto').value        = '';
        const preview = document.getElementById('lvEditPhotoPreview');
        const placeholder = document.getElementById('lvEditPhotoPlaceholder');
        if (data.photo) {
            preview.src = '../' + data.photo;
            preview.style.display = 'block';
            placeholder.style.display = 'none';
        } else {
            preview.style.display = 'none';
            placeholder.style.display = 'flex';
        }
        document.getElementById('lvEditPhoto').onchange = function() {
            if (this.files[0]) {
                preview.src = URL.createObjectURL(this.files[0]);
                preview.style.display = 'block';
                placeholder.style.display = 'none';
            }
        };
        document.getElementById('lvEditError').style.display = 'none';
        document.getElementById('lvEditModal').style.display = 'flex';
    }
    function closeLvModal() { document.getElementById('lvEditModal').style.display = 'none'; }
    function saveEditLivreur() {
        const id     = parseInt(document.getElementById('lvEditId').value);
        const nom    = document.getElementById('lvEditNom').value.trim();
        const prenom = document.getElementById('lvEditPrenom').value.trim();
        const tel    = document.getElementById('lvEditTel').value.trim();
        const email  = document.getElementById('lvEditEmail').value.trim();
        const zone   = document.getElementById('lvEditZone').value.trim();
        const pass   = document.getElementById('lvEditPass').value.trim();
        const errEl  = document.getElementById('lvEditError');
        errEl.style.display = 'none';
        if (!nom || !prenom || !email) { errEl.textContent = 'Nom, prénom et email sont requis.'; errEl.style.display = 'block'; return; }
        const fd = new FormData();
        fd.append('id_livreur', id); fd.append('nom', nom); fd.append('prenom', prenom);
        fd.append('telephone', tel); fd.append('email', email); fd.append('zone', zone);
        fd.append('password', pass);
        fd.append('current_photo', document.getElementById('lvEditCurrentPhoto').value);
        const photoFile = document.getElementById('lvEditPhoto').files[0];
        if (photoFile) fd.append('photo', photoFile);
        fetch('index.php?action=update_livreur', { method: 'POST', body: fd })
        .then(r => r.json())
        .then(d => {
            if (d.ok) {
                const row = document.getElementById('lv-' + id);
                if (row) {
                    const cells = row.querySelectorAll('td');
                    const newPhoto = d.photo || '';
                    cells[0].innerHTML = newPhoto
                        ? `<img src="../${newPhoto}" style="width:36px;height:36px;border-radius:50%;object-fit:cover;border:2px solid #e5e5e5" alt="">`
                        : `<div style="width:36px;height:36px;border-radius:50%;background:#f0f0f0;display:flex;align-items:center;justify-content:center;font-size:1rem">👤</div>`;
                    cells[1].textContent = nom    || '—';
                    cells[2].textContent = prenom || '—';
                    cells[3].textContent = tel    || '—';
                    cells[4].textContent = email;
                    cells[5].textContent = zone   || '—';
                    row.dataset.lv = JSON.stringify({ nom, prenom, telephone: tel, email, zone, photo: newPhoto });
                }
                closeLvModal();
            } else {
                errEl.textContent = d.error || 'Erreur.'; errEl.style.display = 'block';
            }
        })
        .catch(() => { errEl.textContent = 'Erreur réseau.'; errEl.style.display = 'block'; });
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
function filterAvis(pizzaId, btn) {
    document.querySelectorAll('.avis-filter-btn').forEach(b => b.classList.toggle('active', b === btn));
    const rows = document.querySelectorAll('#avisTable tr[data-pizza]');
    let visible = 0;
    rows.forEach(r => {
        const show = pizzaId === 0 || parseInt(r.dataset.pizza) === pizzaId;
        r.style.display = show ? '' : 'none';
        if (show) visible++;
    });
    const titleEl = document.getElementById('avisTitle');
    if (titleEl) {
        const label = pizzaId === 0 ? 'Avis clients' : (btn.querySelector('span')?.textContent.trim() || 'Avis');
        titleEl.textContent = label + ' (' + visible + ')';
    }
}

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
        if (d.ok) {
            document.getElementById('avis-'+id)?.remove();
            // recount visible rows
            const activeBtn = document.querySelector('.avis-filter-btn.active');
            if (activeBtn) filterAvis(parseInt(activeBtn.dataset.pizza) || 0, activeBtn);
        }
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
<script src="https://cdn.jsdelivr.net/npm/chart.js"></script>
<script>
let ordersChartInstance = null;

function loadChartData(range) {
    document.querySelectorAll('.chart-range-btn').forEach(b => {
        const match = b.getAttribute('onclick');
        b.classList.toggle('active', match && match.includes("'" + range + "'"));
    });

    fetch('?action=get_chart_data&range=' + encodeURIComponent(range))
        .then(r => r.json())
        .then(data => {
            if (!data.ok) return;
            const labels = data.rows.map(r => {
                if (data.range === 'year') {
                    const [yr, mo] = r.day.split('-');
                    return new Date(yr, mo - 1, 1).toLocaleDateString('fr-FR', {month: 'short', year: 'numeric'});
                }
                return new Date(r.day + 'T00:00:00').toLocaleDateString('fr-FR', {day: '2-digit', month: '2-digit'});
            });
            const values = data.rows.map(r => parseInt(r.total));
            if (ordersChartInstance) {
                ordersChartInstance.data.labels = labels;
                ordersChartInstance.data.datasets[0].data = values;
                ordersChartInstance.update();
            }
        })
        .catch(() => {});
}

(function(){
    const el = document.getElementById('ordersChart');
    if (!el) return;
    const phpDays = <?= json_encode(array_column($orders_by_day ?? [], 'day')) ?>;
    const labels = phpDays.map(d => { const dt = new Date(d + 'T00:00:00'); return dt.toLocaleDateString('fr-FR',{day:'2-digit',month:'2-digit'}); });
    const data = <?= json_encode(array_map(function($r){ return (int)$r['total']; }, $orders_by_day ?? [])) ?>;
    const ctx = el.getContext('2d');
    ordersChartInstance = new Chart(ctx, {
        type: 'line',
        data: {
            labels: labels,
            datasets: [{
                label: 'Commandes',
                data: data,
                borderColor: '#E31837',
                backgroundColor: 'rgba(227,24,55,0.12)',
                fill: true,
                tension: 0.3,
                pointRadius: 4
            }]
        },
        options: { responsive: true, scales: { y: { beginAtZero: true, ticks: { precision: 0 } } } }
    });
})();
</script>
</body>
</html>

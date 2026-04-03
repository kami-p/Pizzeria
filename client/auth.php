<?php
session_start();
require __DIR__ . '/../db_config.php';

header('Content-Type: application/json; charset=utf-8');

// Support multipart/FormData (register with photo) AND JSON (all other actions)
if (!empty($_POST['action'])) {
    $data   = $_POST;
    $action = $_POST['action'];
} else {
    $data   = json_decode(file_get_contents('php://input'), true) ?? [];
    $action = $data['action'] ?? '';
}

// ── helpers ─────────────────────────────────────────────────────────────────
function resp(bool $ok, string $msg, array $extra = []): void {
    echo json_encode(array_merge(['ok' => $ok, 'message' => $msg], $extra));
    exit;
}

// ── LOGIN ────────────────────────────────────────────────────────────────────
if ($action === 'login') {
    $email = trim($data['email'] ?? '');
    $pass  = $data['password'] ?? '';

    if (!$email || !$pass) resp(false, 'Veuillez remplir tous les champs.');

    global $pdo;
    $stmt = $pdo->prepare('SELECT id_client, nom, prenom, mot_de_passe, photo FROM client WHERE email = ? LIMIT 1');
    $stmt->execute([$email]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($pass, $user['mot_de_passe'])) {
        resp(false, 'Email ou mot de passe incorrect.');
    }

    // Clear any livreur session data
    unset($_SESSION['livreur_id'], $_SESSION['livreur_email'], $_SESSION['livreur_zone']);
    
    $_SESSION['user_id']    = $user['id_client'];
    $_SESSION['user_name']  = $user['prenom'] . ' ' . $user['nom'];
    $_SESSION['user_photo'] = $user['photo'];
    resp(true, 'Connexion réussie!', ['name' => $_SESSION['user_name'], 'photo' => $user['photo']]);
}

// ── REGISTER ─────────────────────────────────────────────────────────────────
if ($action === 'register') {
    $nom       = trim($data['nom']       ?? '');
    $prenom    = trim($data['prenom']    ?? '');
    $email     = trim($data['email']     ?? '');
    $pass      = $data['password']       ?? '';
    $telephone = trim($data['telephone'] ?? '');
    $adresse   = trim($data['adresse']   ?? '');

    if (!$nom || !$prenom || !$email || !$pass || !$telephone || !$adresse) resp(false, 'Veuillez remplir tous les champs.');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) resp(false, 'Email invalide.');
    if (!preg_match('/^\d{10}$/', $telephone)) resp(false, 'Le numéro de téléphone doit contenir exactement 10 chiffres.');
    if (strlen($pass) < 6) resp(false, 'Le mot de passe doit contenir au moins 6 caractères.');

    // ── Handle optional profile photo ────────────────────────────────────────
    $photoPath = null;
    if (!empty($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
        $allowed = ['image/jpeg','image/jpg','image/png','image/gif','image/webp'];
        $mime    = mime_content_type($_FILES['photo']['tmp_name']);
        if (!in_array($mime, $allowed)) resp(false, 'Format de photo invalide (jpg/png/gif/webp).');
        if ($_FILES['photo']['size'] > 2 * 1024 * 1024) resp(false, 'Photo trop volumineuse (max 2 Mo).');
        $ext       = pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION);
        $filename  = 'u_' . uniqid() . '.' . strtolower($ext);
        $uploadDir = __DIR__ . '/../uploads/';
        if (!is_dir($uploadDir)) mkdir($uploadDir, 0755, true);
        if (!move_uploaded_file($_FILES['photo']['tmp_name'], $uploadDir . $filename)) {
            resp(false, "Erreur lors de l'upload de la photo.");
        }
        $photoPath = 'uploads/' . $filename;
    }

    global $pdo;
    $check = $pdo->prepare('SELECT id_client FROM client WHERE email = ? LIMIT 1');
    $check->execute([$email]);
    if ($check->fetch()) resp(false, 'Cet email est déjà utilisé.');

    $hash = password_hash($pass, PASSWORD_BCRYPT);
    $ins  = $pdo->prepare(
        'INSERT INTO client (nom, prenom, email, mot_de_passe, telephone, adresse, photo) VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $ins->execute([$nom, $prenom, $email, $hash, $telephone, $adresse, $photoPath]);

    // Clear any livreur session data
    unset($_SESSION['livreur_id'], $_SESSION['livreur_email'], $_SESSION['livreur_zone']);
    
    $_SESSION['user_id']    = (int) $pdo->lastInsertId();
    $_SESSION['user_name']  = $prenom . ' ' . $nom;
    $_SESSION['user_photo'] = $photoPath;
    resp(true, 'Compte créé avec succès!', ['name' => $_SESSION['user_name'], 'photo' => $photoPath]);
}

// ── GET AVIS ─────────────────────────────────────────────────────────────────
if ($action === 'get_avis') {
    $id_pizza = (int) ($data['id_pizza'] ?? 0);
    if (!$id_pizza) resp(false, 'Pizza introuvable.');
    global $pdo;
    $stmt = $pdo->prepare('
        SELECT
            COALESCE(c.prenom, \'Anonyme\') AS nom,
            a.note,
            a.commentaire,
            a.date_avis
        FROM avis a
        LEFT JOIN client c ON c.id_client = a.id_client
        WHERE a.id_pizza = ?
        ORDER BY a.date_avis DESC
    ');
    $stmt->execute([$id_pizza]);
    $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);
    echo json_encode(['ok' => true, 'reviews' => $rows]);
    exit;
}

// ── ADD AVIS ─────────────────────────────────────────────────────────────────
if ($action === 'add_avis') {
    if (empty($_SESSION['user_id'])) resp(false, 'Vous devez être connecté pour laisser un avis.');
    $id_pizza    = (int)   ($data['id_pizza']    ?? 0);
    $note        = (int)   ($data['note']        ?? 0);
    $commentaire = trim($data['commentaire'] ?? '');
    if (!$id_pizza)              resp(false, 'Pizza introuvable.');
    if ($note < 1 || $note > 5)  resp(false, 'Note invalide.');
    if (!$commentaire)           resp(false, 'Veuillez écrire un commentaire.');
    global $pdo;
    $ins = $pdo->prepare('INSERT INTO avis (id_client, id_pizza, note, commentaire) VALUES (?, ?, ?, ?)');
    $ins->execute([$_SESSION['user_id'], $id_pizza, $note, $commentaire]);
    resp(true, 'Avis publié!');
}

// ── LOGOUT ───────────────────────────────────────────────────────────────────
if ($action === 'logout') {
    session_destroy();
    resp(true, 'Déconnecté.');
}

resp(false, 'Action inconnue.');

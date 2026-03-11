<?php
session_start();
require __DIR__ . '/../db_config.php';

// ── GUARD ────────────────────────────────────────────────────────────────────
if (empty($_SESSION['livreur_id'])) {
    header('Location: index.php');
    exit;
}

$livreurId = (int)$_SESSION['livreur_id'];
$message = '';

// ── UPDATE PROFILE ───────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['update_profile'])) {
    $nom       = trim($_POST['nom'] ?? '');
    $prenom    = trim($_POST['prenom'] ?? '');
    $telephone = trim($_POST['telephone'] ?? '');
    $email     = trim($_POST['email'] ?? '');
    $zone      = trim($_POST['zone'] ?? '');
    $newPhoto  = $livreur['photo'] ?? null;
    
    if ($nom && $prenom && $email) {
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
                $filename = 'l_' . uniqid() . '.' . strtolower($ext);
                $dir      = __DIR__ . '/../uploads/';
                if (!is_dir($dir)) mkdir($dir, 0755, true);
                if (move_uploaded_file($_FILES['photo']['tmp_name'], $dir . $filename)) {
                    $newPhoto = 'uploads/' . $filename;
                }
            }
        }
        
        // Check email uniqueness (except for current user)
        $checkEmail = $pdo->prepare('SELECT id_livreur FROM livreur WHERE email = ? AND id_livreur != ?');
        $checkEmail->execute([$email, $livreurId]);
        if ($checkEmail->fetch()) {
            $message = 'error|Cet email est déjà utilisé par un autre livreur.';
        } else {
            $stmt = $pdo->prepare('UPDATE livreur SET nom=?, prenom=?, telephone=?, email=?, zone=?, photo=? WHERE id_livreur=?');
            $stmt->execute([$nom, $prenom, $telephone, $email, $zone, $newPhoto, $livreurId]);
            $_SESSION['livreur_email'] = $email;
            $_SESSION['livreur_zone'] = $zone;
            
            // Refresh livreur data
            $livreur['nom'] = $nom;
            $livreur['prenom'] = $prenom;
            $livreur['telephone'] = $telephone;
            $livreur['email'] = $email;
            $livreur['zone'] = $zone;
            $livreur['photo'] = $newPhoto;
            $sessionPhoto = $newPhoto;
            
            $message = 'success|Profil mis à jour avec succès.';
        }
    } else {
        $message = 'error|Nom, prénom et email sont requis.';
    }
}

// ── CHANGE PASSWORD ──────────────────────────────────────────────────────────
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['change_password'])) {
    $currentPw = $_POST['current_password'] ?? '';
    $newPw     = $_POST['new_password'] ?? '';
    $confirmPw = $_POST['confirm_password'] ?? '';
    
    $row = $pdo->prepare('SELECT mot_de_passe FROM livreur WHERE id_livreur = ?');
    $row->execute([$livreurId]);
    $livreur = $row->fetch();
    
    if (!password_verify($currentPw, $livreur['mot_de_passe'])) {
        $message = 'error|Mot de passe actuel incorrect.';
    } elseif ($newPw !== $confirmPw) {
        $message = 'error|Les mots de passe ne correspondent pas.';
    } elseif (strlen($newPw) < 4) {
        $message = 'error|Le mot de passe doit contenir au moins 4 caractères.';
    } else {
        $hash = password_hash($newPw, PASSWORD_BCRYPT);
        $pdo->prepare('UPDATE livreur SET mot_de_passe = ? WHERE id_livreur = ?')->execute([$hash, $livreurId]);
        $message = 'success|Mot de passe modifié avec succès.';
    }
}

// ── FETCH LIVREUR DATA ───────────────────────────────────────────────────────
$stmt = $pdo->prepare('SELECT * FROM livreur WHERE id_livreur = ?');
$stmt->execute([$livreurId]);
$livreur = $stmt->fetch();

if (!$livreur) {
    header('Location: index.php');
    exit;
}

// ── FETCH STATISTICS ─────────────────────────────────────────────────────────
$stats = $pdo->prepare('
    SELECT 
        COUNT(*) as total_deliveries,
        SUM(c.total) as total_earned
    FROM livraison l
    JOIN commande c ON c.id_commande = l.id_commande
    WHERE l.id_livreur = ? AND c.statut_commande = "livree"
');
$stats->execute([$livreurId]);
$stats = $stats->fetch();

// ── PREPARE FOR HEADER ───────────────────────────────────────────────────────
$sessionUser  = $livreur['email'];
$sessionPhoto = $livreur['photo'] ?? null;
$basePath     = '../';
$hideNavExtras = false;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mon Profil Livreur — Pizza House</title>
    <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../css/indexe.css?v=<?= filemtime(__DIR__.'/../css/indexe.css') ?>">
    <link rel="stylesheet" href="../css/profile.css?v=<?= filemtime(__DIR__.'/../css/profile.css') ?>">
</head>
<body>

<?php include __DIR__ . '/../includes/header.php'; ?>

<div class="profile-container">
    <?php if ($message): 
        list($type, $text) = explode('|', $message, 2);
    ?>
        <div class="alert alert-<?= $type ?>">
            <?= $type === 'success' ? '✓' : '⚠' ?> <?= htmlspecialchars($text) ?>
        </div>
    <?php endif; ?>

    <div class="profile-content">
        <!-- Statistics Card -->
        <div class="profile-card stats-card">
            <h2>📊 Statistiques</h2>
            <div class="stats-grid">
                <div class="stat-item">
                    <div class="stat-value"><?= $stats['total_deliveries'] ?? 0 ?></div>
                    <div class="stat-label">Livraisons effectuées</div>
                </div>
                <div class="stat-item">
                    <div class="stat-value"><?= number_format($stats['total_earned'] ?? 0, 2) ?> DH</div>
                    <div class="stat-label">Total des commandes livrées</div>
                </div>
                <div class="stat-item">
                    <div class="stat-value"><?= htmlspecialchars($livreur['zone'] ?: 'Non définie') ?></div>
                    <div class="stat-label">Zone de livraison</div>
                </div>
            </div>
        </div>

        <!-- Profile Information -->
        <div class="profile-card">
            <h2>👤 Informations personnelles</h2>
            <form method="POST" class="profile-form" enctype="multipart/form-data">
                <!-- Avatar -->
                <div class="form-avatar-row">
                    <div class="form-avatar-preview" id="formAvatarPreview" title="Choisir une photo">
                        <?php if ($livreur['photo']): ?>
                            <img id="formAvatarImg" src="../<?= htmlspecialchars($livreur['photo']) ?>" style="display:block" alt="avatar">
                        <?php else: ?>
                            <span style="font-size:1.8rem">👤</span>
                            <img id="formAvatarImg" src="" alt="" style="display:none">
                        <?php endif; ?>
                    </div>
                    <div>
                        <div class="form-avatar-hint">Photo de profil</div>
                        <div class="form-avatar-change" onclick="document.getElementById('profilePhotoInput').click()">📷 Changer la photo</div>
                        <input type="file" name="photo" id="profilePhotoInput" accept="image/jpeg,image/png,image/webp,image/gif" style="display:none">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="nom">Nom *</label>
                        <input type="text" id="nom" name="nom" value="<?= htmlspecialchars($livreur['nom']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="prenom">Prénom *</label>
                        <input type="text" id="prenom" name="prenom" value="<?= htmlspecialchars($livreur['prenom']) ?>" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="email">Email *</label>
                        <input type="email" id="email" name="email" value="<?= htmlspecialchars($livreur['email']) ?>" required>
                    </div>
                    <div class="form-group">
                        <label for="telephone">Téléphone</label>
                        <input type="tel" id="telephone" name="telephone" value="<?= htmlspecialchars($livreur['telephone'] ?? '') ?>" placeholder="+212 6XX-XXXXXX">
                    </div>
                </div>

                <div class="form-group">
                    <label for="zone">Zone de livraison</label>
                    <input type="text" id="zone" name="zone" value="<?= htmlspecialchars($livreur['zone'] ?? '') ?>" placeholder="Ex: Centre-ville, Hay Qods, etc.">
                </div>

                <button type="submit" name="update_profile" class="btn-primary">💾 Enregistrer les modifications</button>
            </form>
        </div>

        <!-- Change Password -->
        <div class="profile-card">
            <h2>🔒 Modifier le mot de passe</h2>
            <form method="POST" class="profile-form">
                <div class="form-group">
                    <label for="current_password">Mot de passe actuel *</label>
                    <input type="password" id="current_password" name="current_password" required>
                </div>
                <div class="form-group">
                    <label for="new_password">Nouveau mot de passe *</label>
                    <input type="password" id="new_password" name="new_password" required minlength="4">
                </div>
                <div class="form-group">
                    <label for="confirm_password">Confirmer le mot de passe *</label>
                    <input type="password" id="confirm_password" name="confirm_password" required minlength="4">
                </div>
                <button type="submit" name="change_password" class="btn-primary">🔑 Changer le mot de passe</button>
            </form>
        </div>

        <!-- Actions -->
        <div class="profile-actions">
            <a href="index.php" class="btn-secondary">🚗 Retour au tableau de bord</a>
            <a href="index.php?logout=1" class="btn-danger">🚪 Se déconnecter</a>
        </div>
    </div>
</div>

<?php include __DIR__ . '/../includes/footer.php'; ?>

<script>
// Profile photo preview
const photoInput = document.getElementById('profilePhotoInput');
if (photoInput) {
    photoInput.addEventListener('change', function() {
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
}
</script>

</body>
</html>

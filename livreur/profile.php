<?php
/**
 * livreur/profile.php — Delivery driver profile page (Pizza Oujda)
 *
 * Requires an active livreur session ($_SESSION['livreur_id']).
 * Redirects to livreur/index.php if the session is missing.
 *
 * AJAX actions (GET ?action=...):
 *   update_profile  — update name, email, zone, phone and optional photo (multipart)
 *   change_password — change password (requires current password verification)
 *
 * Page data:
 *   - Full livreur row from DB
 *   - Delivery statistics (total deliveries + total earnings)
 */
session_start();
require __DIR__ . '/../db_config.php';

/** jOut — Emit a JSON response and halt. */
function jOut(array $d): never { header('Content-Type: application/json'); echo json_encode($d); exit; }
/** jOk — Emit {ok:true, ...extra} and halt. */
function jOk(array $x = []): never { jOut(['ok'=>true] + $x); }
/** jErr — Emit {ok:false, error:"..."} and halt. */
function jErr(string $m): never   { jOut(['ok'=>false,'error'=>$m]); }

// ── GUARD ────────────────────────────────────────────────────────────────────
if (empty($_SESSION['livreur_id'])) {
    if (!empty($_GET['action'])) jErr('Non connecté');
    header('Location: index.php');
    exit;
}

$livreurId = (int)$_SESSION['livreur_id'];

// ── AJAX ACTIONS ─────────────────────────────────────────────────────────────
if (!empty($_GET['action'])) {

    if ($_GET['action'] === 'update_profile') {
        $nom       = trim($_POST['nom']       ?? '');
        $prenom    = trim($_POST['prenom']    ?? '');
        $telephone = trim($_POST['telephone'] ?? '');
        $email     = trim($_POST['email']     ?? '');
        $zone      = trim($_POST['zone']      ?? '');
        if (!$nom || !$prenom || !$email) jErr('Nom, prénom et email sont requis.');

        // Fetch current photo path before overwriting (needed for old-file cleanup)
        $row = $pdo->prepare('SELECT photo FROM livreur WHERE id_livreur=?');
        $row->execute([$livreurId]);
        $newPhoto = $row->fetchColumn() ?: null;

        if (!empty($_FILES['photo']) && $_FILES['photo']['error'] === UPLOAD_ERR_OK) {
            // Validate MIME type against whitelist (blocks disguised executables)
            $allowed = ['image/jpeg','image/jpg','image/png','image/gif','image/webp'];
            $mime    = mime_content_type($_FILES['photo']['tmp_name']);
            if (!in_array($mime, $allowed)) jErr('Format de photo invalide.');
            if ($_FILES['photo']['size'] > 2*1024*1024) jErr('Photo trop volumineuse (max 2 Mo).');
            if ($newPhoto && file_exists(__DIR__ . '/../' . $newPhoto)) @unlink(__DIR__ . '/../' . $newPhoto);
            $ext      = pathinfo($_FILES['photo']['name'], PATHINFO_EXTENSION);
            $filename = 'l_' . uniqid() . '.' . strtolower($ext);
            $dir      = __DIR__ . '/../uploads/';
            if (!is_dir($dir)) mkdir($dir, 0755, true);
            if (!move_uploaded_file($_FILES['photo']['tmp_name'], $dir . $filename)) jErr("Erreur lors de l'upload.");
            $newPhoto = 'uploads/' . $filename;
        }

        // Prevent email collision with another livreur account
        $check = $pdo->prepare('SELECT id_livreur FROM livreur WHERE email=? AND id_livreur!=?');
        $check->execute([$email, $livreurId]);
        if ($check->fetch()) jErr('Cet email est déjà utilisé par un autre livreur.');

        $pdo->prepare('UPDATE livreur SET nom=?,prenom=?,telephone=?,email=?,zone=?,photo=? WHERE id_livreur=?')
            ->execute([$nom, $prenom, $telephone, $email, $zone, $newPhoto, $livreurId]);
        $_SESSION['livreur_email'] = $email;
        $_SESSION['livreur_zone']  = $zone;
        $_SESSION['livreur_name']  = trim($prenom . ' ' . $nom);
        jOk(['photo'=>$newPhoto, 'name'=>trim($prenom.' '.$nom)]);
    }

    if ($_GET['action'] === 'change_password') {
        $input     = json_decode(file_get_contents('php://input'), true) ?? [];
        $currentPw = $input['current_password'] ?? '';
        $newPw     = $input['new_password']     ?? '';
        $confirmPw = $input['confirm_password'] ?? '';

        // Fetch current hash to verify before allowing the change
        $row = $pdo->prepare('SELECT mot_de_passe FROM livreur WHERE id_livreur=?');
        $row->execute([$livreurId]);
        $hash = $row->fetchColumn();

        if (!password_verify($currentPw, $hash)) jErr('Mot de passe actuel incorrect.');
        if ($newPw !== $confirmPw) jErr('Les mots de passe ne correspondent pas.');
        if (strlen($newPw) < 4) jErr('Le mot de passe doit contenir au moins 4 caractères.');
        $pdo->prepare('UPDATE livreur SET mot_de_passe=? WHERE id_livreur=?')
            ->execute([password_hash($newPw, PASSWORD_BCRYPT), $livreurId]);
        jOk();
    }

    jErr('Action inconnue.');
}

// ── FETCH LIVREUR DATA ───────────────────────────────────────────────────────
// Redirect if the livreur row doesn't exist (e.g. deleted by admin)
$stmt = $pdo->prepare('SELECT * FROM livreur WHERE id_livreur = ?');
$stmt->execute([$livreurId]);
$livreur = $stmt->fetch();

if (!$livreur) {
    header('Location: index.php');
    exit;
}

// ── FETCH STATISTICS ─────────────────────────────────────────────────────────
// One query: total completed deliveries and sum of order totals for earnings display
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

// ── PREPARE VARIABLES FOR HEADER INCLUDE ────────────────────────────────────
// header.php reads these to render the nav avatar and detect the livreur role
$sessionUser  = $_SESSION['livreur_name'] ?? $livreur['email'];
$sessionPhoto = $livreur['photo'] ?? null;
$basePath     = '../';
$hideNavExtras = false;
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Mon Profil Livreur — Pizza Oujda</title>
    <meta name="description" content="Gérez votre profil livreur Pizza Oujda : modifiez vos informations personnelles, votre zone de livraison et votre mot de passe.">
    <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../css/indexe.css?v=<?= filemtime(__DIR__.'/../css/indexe.css') ?>">
    <link rel="stylesheet" href="../css/profile.css?v=<?= filemtime(__DIR__.'/../css/profile.css') ?>">
</head>
<body>

<?php include __DIR__ . '/../includes/header.php'; ?>

<div id="livreurToastContainer" style="position:fixed;bottom:2rem;right:2rem;z-index:9999;display:flex;flex-direction:column;gap:.5rem;pointer-events:none"></div>

<main class="profile-container">
    <h1 class="sr-only">Mon profil livreur</h1>

    <div class="profile-content">
        <!-- Profile Information -->
        <div class="profile-card">
            <h2>👤 Informations personnelles</h2>
            <form method="POST" class="profile-form" enctype="multipart/form-data" id="livreurProfileForm">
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
                        <input type="text" id="nom" name="nom" value="<?= htmlspecialchars($livreur['nom']) ?>">
                    </div>
                    <div class="form-group">
                        <label for="prenom">Prénom *</label>
                        <input type="text" id="prenom" name="prenom" value="<?= htmlspecialchars($livreur['prenom']) ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label for="email">Email *</label>
                        <input type="text" id="email" name="email" value="<?= htmlspecialchars($livreur['email']) ?>">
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

                <button type="submit" class="btn-primary">💾 Enregistrer les modifications</button>
            </form>
        </div>

        <!-- Change Password -->
        <div class="profile-card">
            <h2>🔒 Modifier le mot de passe</h2>
            <form method="POST" class="profile-form" id="livreurPwForm">
                <div class="form-group">
                    <label for="current_password">Mot de passe actuel *</label>
                    <input type="password" id="current_password" name="current_password">
                </div>
                <div class="form-group">
                    <label for="new_password">Nouveau mot de passe *</label>
                    <input type="password" id="new_password" name="new_password">
                </div>
                <div class="form-group">
                    <label for="confirm_password">Confirmer le mot de passe *</label>
                    <input type="password" id="confirm_password" name="confirm_password">
                </div>
                <button type="submit" class="btn-primary">🔑 Changer le mot de passe</button>
            </form>
        </div>

        <!-- Actions -->
        <div class="profile-actions">
            <a href="index.php" class="btn-secondary">🚗 Retour au tableau de bord</a>
            <a href="index.php?logout=1" class="btn-danger">🚪 Se déconnecter</a>
        </div>
    </div>
</main>

<?php include __DIR__ . '/../includes/footer.php'; ?>

<script>
// ── Toast helper ────────────────────────────────────────────────────────────
function livreurToast(msg, type = 'success') {
    const c = document.getElementById('livreurToastContainer');
    const t = document.createElement('div');
    t.style.cssText = 'background:' + (type === 'success' ? '#10b981' : '#ef4444') + ';color:#fff;padding:.75rem 1.2rem;border-radius:10px;font-weight:700;font-size:.88rem;box-shadow:0 4px 18px rgba(0,0,0,.2);pointer-events:auto';
    t.textContent = msg;
    c.appendChild(t);
    setTimeout(() => { t.style.opacity = '0'; t.style.transition = 'opacity .3s'; setTimeout(() => t.remove(), 300); }, 8000);
}

// ── Field validation helpers ─────────────────────────────────────────────────
function fieldErr(input, msg) {
    input.classList.add('field-invalid');
    let span = input.parentNode.querySelector('.field-error-msg');
    if (!span) { span = document.createElement('span'); span.className = 'field-error-msg'; input.after(span); }
    span.textContent = msg;
    span.classList.add('show');
}
function clearFieldErrs(form) {
    form.querySelectorAll('.field-invalid').forEach(el => el.classList.remove('field-invalid'));
    form.querySelectorAll('.field-error-msg').forEach(el => { el.textContent = ''; el.classList.remove('show'); });
}
function isValidEmail(v) { return /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/.test(v); }
function isValidPhone(v) { return v === '' || /^\+?[\d\s\-]{8,15}$/.test(v); }

// ── Profile photo preview ────────────────────────────────────────────────────
const photoInput = document.getElementById('profilePhotoInput');
if (photoInput) {
    photoInput.addEventListener('change', function() {
        if (!this.files || !this.files[0]) return;
        const file = this.files[0];
        if (!file.type.startsWith('image/')) { livreurToast('Format de photo invalide (jpg/png/webp/gif)', 'error'); this.value = ''; return; }
        if (file.size > 2 * 1024 * 1024) { livreurToast('Photo trop volumineuse (max 2 Mo)', 'error'); this.value = ''; return; }
        const reader = new FileReader();
        reader.onload = e => {
            const img = document.getElementById('formAvatarImg');
            img.src = e.target.result;
            img.style.display = 'block';
            const placeholder = document.querySelector('#formAvatarPreview span');
            if (placeholder) placeholder.style.display = 'none';
        };
        reader.readAsDataURL(file);
    });
}

// ── AJAX: profile update ─────────────────────────────────────────────────────
const livreurProfileForm = document.getElementById('livreurProfileForm');
if (livreurProfileForm) {
    livreurProfileForm.addEventListener('submit', async e => {
        e.preventDefault();
        clearFieldErrs(livreurProfileForm);

        const nom       = document.getElementById('nom').value.trim();
        const prenom    = document.getElementById('prenom').value.trim();
        const email     = document.getElementById('email').value.trim();
        const telephone = document.getElementById('telephone').value.trim();

        let valid = true;
        if (!nom) {
            fieldErr(document.getElementById('nom'), 'Le nom est obligatoire.'); valid = false;
        } else if (nom.length < 2) {
            fieldErr(document.getElementById('nom'), 'Le nom doit contenir au moins 2 caractères.'); valid = false;
        }
        if (!prenom) {
            fieldErr(document.getElementById('prenom'), 'Le prénom est obligatoire.'); valid = false;
        } else if (prenom.length < 2) {
            fieldErr(document.getElementById('prenom'), 'Le prénom doit contenir au moins 2 caractères.'); valid = false;
        }
        if (!email) {
            fieldErr(document.getElementById('email'), "L'email est obligatoire."); valid = false;
        } else if (!isValidEmail(email)) {
            fieldErr(document.getElementById('email'), "L'adresse email n'est pas valide."); valid = false;
        }
        if (telephone && !isValidPhone(telephone)) {
            fieldErr(document.getElementById('telephone'), 'Le numéro de téléphone n\'est pas valide.'); valid = false;
        }
        if (!valid) return;

        const btn = livreurProfileForm.querySelector('button[type="submit"]');
        const orig = btn.textContent;
        btn.disabled = true; btn.textContent = '⏳ Enregistrement...';
        try {
            const fd = new FormData(livreurProfileForm);
            const r  = await fetch('profile.php?action=update_profile', { method: 'POST', body: fd });
            const d  = await r.json();
            if (d.ok) {
                livreurToast('✅ Profil mis à jour avec succès!');
                if (d.photo) {
                    const imgs = document.querySelectorAll('#formAvatarImg, .profile-avatar');
                    imgs.forEach(img => { img.src = '../' + d.photo + '?' + Date.now(); img.style.display = 'block'; });
                    const ph = document.querySelector('#formAvatarPreview span');
                    if (ph) ph.style.display = 'none';
                }
            } else {
                livreurToast('❌ ' + (d.error || 'Erreur'), 'error');
            }
        } catch { livreurToast('❌ Erreur réseau', 'error'); }
        btn.disabled = false; btn.textContent = orig;
    });
}

// ── AJAX: password change ────────────────────────────────────────────────────
const livreurPwForm = document.getElementById('livreurPwForm');
if (livreurPwForm) {
    livreurPwForm.addEventListener('submit', async e => {
        e.preventDefault();
        clearFieldErrs(livreurPwForm);

        const currentPw = document.getElementById('current_password').value;
        const newPw     = document.getElementById('new_password').value;
        const confirmPw = document.getElementById('confirm_password').value;

        let valid = true;
        if (!currentPw) {
            fieldErr(document.getElementById('current_password'), 'Le mot de passe actuel est obligatoire.'); valid = false;
        }
        if (!newPw) {
            fieldErr(document.getElementById('new_password'), 'Le nouveau mot de passe est obligatoire.'); valid = false;
        } else if (newPw.length < 4) {
            fieldErr(document.getElementById('new_password'), 'Le mot de passe doit contenir au moins 4 caractères.'); valid = false;
        }
        if (!confirmPw) {
            fieldErr(document.getElementById('confirm_password'), 'Veuillez confirmer le mot de passe.'); valid = false;
        } else if (newPw && newPw !== confirmPw) {
            fieldErr(document.getElementById('confirm_password'), 'Les mots de passe ne correspondent pas.'); valid = false;
        }
        if (!valid) return;

        const btn = livreurPwForm.querySelector('button[type="submit"]');
        btn.disabled = true;
        try {
            const r = await fetch('profile.php?action=change_password', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({current_password: currentPw, new_password: newPw, confirm_password: confirmPw})
            });
            const d = await r.json();
            if (d.ok) { livreurToast('✅ Mot de passe modifié avec succès!'); livreurPwForm.reset(); }
            else { livreurToast('❌ ' + d.error, 'error'); }
        } catch { livreurToast('❌ Erreur réseau', 'error'); }
        btn.disabled = false;
    });

    // Live confirm match
    document.getElementById('confirm_password').addEventListener('input', function() {
        const newPw = document.getElementById('new_password').value;
        if (this.value && newPw !== this.value) {
            fieldErr(this, 'Les mots de passe ne correspondent pas.');
        } else {
            this.classList.remove('field-invalid');
            const span = this.parentNode.querySelector('.field-error-msg');
            if (span) { span.textContent = ''; span.classList.remove('show'); }
        }
    });
}
</script>

</body>
</html>

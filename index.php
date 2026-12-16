<?php
/**
 * index.php — Home page (Pizza Oujda)
 *
 * Responsibilities:
 *  - Fetch all pizzas and boissons from the DB and pass them to the JS layer
 *    as a JSON array (window.pizzas) for client-side rendering.
 *  - Fetch all active promotions, build a pizza-to-best-promo map, and apply
 *    discounts to matching pizza items (oldPrice / badge / new price).
 *  - Render the full HTML page: hero, category tabs, menu grid, auth modal,
 *    cart sidebar, size selector, pizza detail / review modal.
 */
session_start();
require __DIR__ . '/db_config.php';

// ── Session variables made available to includes/header.php ──────────────────
$sessionUser  = $_SESSION['user_name']  ?? null;   // Displayed in the nav dropdown
$sessionPhoto = $_SESSION['user_photo'] ?? null;   // Avatar URL shown in the nav
$basePath     = '';                                // Root page — no path prefix needed

// ── Fetch pizzas from DB ────────────────────────────────────────────────────
// Alias DB columns to the keys expected by the JS CartManager / card renderer.
// Three optional image columns allow a 3-image carousel on pizza cards.
$menuItems = [];

$rows = $pdo->query(
    "SELECT id_pizza AS id, nom_pizza AS name, 'pizza' AS category,
            'PIZZA' AS categoryLabel,
            COALESCE(description,'') AS description,
            CAST(prix_pizza AS DECIMAL(10,2)) AS price,
            COALESCE(image_pizza,'') AS image,
            COALESCE(image_pizza2,'') AS image2,
            COALESCE(image_pizza3,'') AS image3,
            NULL AS oldPrice, NULL AS badge
     FROM pizza ORDER BY id_pizza"
)->fetchAll();
foreach ($rows as $r) {
    $r['id']       = (int)   $r['id'];
    $r['price']    = (float) $r['price'];
    $r['oldPrice'] = null;   // Filled in below when a promo applies
    $r['badge']    = null;   // Promo label shown on the card corner
    $menuItems[] = $r;
}

// ── Fetch boissons from DB ──────────────────────────────────────────────────
// Drinks don’t have a description column — reuse nom_boisson as the description
// so the card renderer always has something to display.
$rows = $pdo->query(
    "SELECT id_boisson AS id, nom_boisson AS name, 'boissons' AS category,
            'BOISSON' AS categoryLabel,
            nom_boisson AS description,
            CAST(prix_boisson AS DECIMAL(10,2)) AS price,
            COALESCE(image_boisson,'') AS image,
            NULL AS oldPrice, NULL AS badge
     FROM boisson ORDER BY id_boisson"
)->fetchAll();
foreach ($rows as $r) {
    $r['id']       = (int)   $r['id'];
    $r['price']    = (float) $r['price'];
    $r['oldPrice'] = null;
    $r['badge']    = null;
    $menuItems[] = $r;
}

// ── Fetch promotions and apply discounts to pizza items ──────────────────────
// Strategy:
//  1. Load all promotions; build a per-pizza map keeping only the BEST discount.
//  2. Walk the $menuItems array and mutate matching pizza entries in-place:
//       oldPrice → original price (shown crossed out)
//       price    → discounted price
//       badge    → promo label for the card corner ribbon
// Wrapped in try/catch because the promotion table columns may not exist
// in older DB migrations.
$promoItems = [];
try {
    $promoRows = $pdo->query('SELECT id_promotion, statut, taux_reduction, date_debut, date_fin, image_promotion, id_pizza FROM promotion ORDER BY id_promotion')->fetchAll();
    // Build a map: id_pizza => { taux, statut } keeping the highest discount per pizza
    $pizzaPromoMap = [];
    foreach ($promoRows as $r) {
        $promoItems[] = [
            'id'             => (int)$r['id_promotion'],
            'id_pizza'       => $r['id_pizza'] !== null ? (int)$r['id_pizza'] : null,
            'statut'         => $r['statut'] ?? '',
            'taux_reduction' => $r['taux_reduction'] !== null ? (float)$r['taux_reduction'] : null,
            'date_debut'     => $r['date_debut'] ?? null,
            'date_fin'       => $r['date_fin']   ?? null,
            'image'          => $r['image_promotion'] ?? '',
        ];
        if ($r['id_pizza'] !== null && $r['taux_reduction'] !== null) {
            $pid = (int)$r['id_pizza'];
            // Only keep the single best promo per pizza to avoid double-discounting
            if (!isset($pizzaPromoMap[$pid]) || (float)$r['taux_reduction'] > $pizzaPromoMap[$pid]['taux']) {
                $pizzaPromoMap[$pid] = [
                    'taux'   => (float)$r['taux_reduction'],
                    'statut' => $r['statut'] ?? '',
                ];
            }
        }
    }
    // Apply the best available discount to each matching pizza
    foreach ($menuItems as &$item) {
        if ($item['category'] === 'pizza' && isset($pizzaPromoMap[$item['id']])) {
            $promo = $pizzaPromoMap[$item['id']];
            $item['oldPrice'] = $item['price'];   // Preserve original for strikethrough display
            $item['price']    = round($item['price'] * (1 - $promo['taux'] / 100), 2);
            $item['badge']    = $promo['statut'] ?: '-'.number_format($promo['taux'],0).'%';
        }
    }
    unset($item);   // Break the reference after the loop
} catch (Throwable $e) { /* Silently skip if promotion table/columns don’t exist yet */ }

?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pizza Oujda - Livraison de Pizza à Oujda | Commander en ligne</title>
    <meta name="description" content="Pizza Oujda : commandez vos pizzas préférées en ligne. Ingrédients frais, goût authentique et livraison rapide à Oujda. Découvrez notre menu et nos promotions.">
    <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="css/indexe.css?v=<?= filemtime(__DIR__.'/css/indexe.css') ?>">
</head>
<body>

    <?php include __DIR__ . '/includes/header.php'; ?>

    <main>

    <section class="hero" id="accueil">
        <div class="hero-content">
            <div class="hero-text">
                <h1>MEGA PIZZA CAMPAIGN</h1>
                <div class="price-tag">À partir de 50 DH</div>
                <p>Profitez de nos offres incroyables ! Des pizzas délicieuses préparées avec passion. Commandez maintenant et savourez le meilleur de la cuisine italienne.</p>
                <a href="#menu" class="cta-btn">COMMANDER MAINTENANT</a>
            </div>
            <div class="hero-image">
                <img class="hero-pizza" src="uploads/rotating.png" alt="Pizza">
            </div>
        </div>
    </section>

    <div class="categories">
        <div class="cat-container" role="tablist">
            <div class="cat-item active" data-category="all" role="tab" tabindex="0"><div class="cat-icon">🍽️</div><div>Tout</div></div>
            <div class="cat-item" data-category="pizza" role="tab" tabindex="0"><div class="cat-icon">🍕</div><div>Pizzas</div></div>
            <div class="cat-item" data-category="boissons" role="tab" tabindex="0"><div class="cat-icon">🥤</div><div>Boissons</div></div>
            <div class="cat-item" data-category="promotions" role="tab" tabindex="0"><div class="cat-icon">🎁</div><div>Promos</div></div>
        </div>
    </div>

    <section class="section" id="menu">
        <h2 class="section-title" id="menuTitle">Notre Menu</h2>
        <div class="grid" id="pizzaGrid"></div>
    </section>

    <!-- Login Modal -->
    <div class="login-modal-overlay" id="loginModalOverlay"></div>
    <div class="login-modal" id="loginModal" role="dialog" aria-modal="true">
        <div class="login-modal-header">
            <div class="login-logo">🍕</div>
            <h3>Connexion</h3>
            <p>Connectez-vous pour profiter de nos offres</p>
            <button class="close-login-modal" id="closeLoginModal">&times;</button>
        </div>
        <div class="login-modal-body">

            <!-- LOGIN PANEL -->
            <div class="auth-panel active" id="loginPanel">
                <div class="input-group">
                    <label for="loginEmail">Email</label>
                    <div class="input-wrapper">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
                        <input type="email" id="loginEmail" placeholder="votre@email.com">
                    </div>
                </div>
                <div class="input-group">
                    <label for="loginPassword">Mot de passe</label>
                    <div class="input-wrapper">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        <input type="password" id="loginPassword" placeholder="••••••••" class="has-eye">
                        <button type="button" class="pw-eye-btn" onclick="togglePw(this)" tabindex="-1" aria-label="Afficher le mot de passe"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg></button>
                    </div>
                </div>
                <button class="login-submit-btn" id="loginSubmitBtn">Se connecter</button>
                <div class="login-divider"><span>ou</span></div>
                <button class="register-btn" id="showRegisterBtn">Créer un compte</button>
            </div>

            <!-- REGISTER PANEL -->
            <div class="auth-panel" id="registerPanel">
                <button class="auth-back-btn" id="showLoginBtn">&#8592; Retour à la connexion</button>
                <div class="input-group">
                    <label for="regPrenom">Prénom</label>
                    <div class="input-wrapper">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        <input type="text" id="regPrenom" placeholder="Votre prénom">
                    </div>
                </div>
                <div class="input-group">
                    <label for="regNom">Nom</label>
                    <div class="input-wrapper">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/><circle cx="12" cy="7" r="4"/></svg>
                        <input type="text" id="regNom" placeholder="Votre nom">
                    </div>
                </div>
                <div class="input-group">
                    <label for="regTelephone">Téléphone</label>
                    <div class="input-wrapper">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.69 12 19.79 19.79 0 0 1 1.6 3.37A2 2 0 0 1 3.56 1h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L7.91 8.73a16 16 0 0 0 6.29 6.29l1.85-1.85a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                        <input type="tel" id="regTelephone" placeholder="0612345678" pattern="[0-9]{10}" maxlength="10">
                    </div>
                </div>
                <div class="input-group">
                    <label for="regAdresse">Adresse</label>
                    <div class="input-wrapper">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                        <input type="text" id="regAdresse" placeholder="Votre adresse complète">
                    </div>
                </div>
                <div class="input-group">
                    <label for="regEmail">Email</label>
                    <div class="input-wrapper">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M4 4h16c1.1 0 2 .9 2 2v12c0 1.1-.9 2-2 2H4c-1.1 0-2-.9-2-2V6c0-1.1.9-2 2-2z"/><polyline points="22,6 12,13 2,6"/></svg>
                        <input type="email" id="regEmail" placeholder="votre@email.com">
                    </div>
                </div>
                <div class="input-group">
                    <label for="regPassword">Mot de passe <small style="color:#999">(min. 6 caractères)</small></label>
                    <div class="input-wrapper">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        <input type="password" id="regPassword" placeholder="••••••••" class="has-eye">
                        <button type="button" class="pw-eye-btn" onclick="togglePw(this)" tabindex="-1" aria-label="Afficher le mot de passe"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg></button>
                    </div>
                </div>
                <div class="input-group">
                    <label for="regConfirmPassword">Confirmer le mot de passe</label>
                    <div class="input-wrapper">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><rect x="3" y="11" width="18" height="11" rx="2" ry="2"/><path d="M7 11V7a5 5 0 0 1 10 0v4"/></svg>
                        <input type="password" id="regConfirmPassword" placeholder="••••••••" class="has-eye">
                        <button type="button" class="pw-eye-btn" onclick="togglePw(this)" tabindex="-1" aria-label="Afficher le mot de passe"><svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg></button>
                    </div>
                </div>
                <div class="avatar-picker">
                    <label style="font-size:.85rem;color:#555;font-weight:500;align-self:flex-start">Photo de profil <small style="color:#aaa">(optionnel)</small></label>
                    <div class="avatar-preview" id="avatarPreview" title="Cliquez pour choisir une photo">
                        <span class="avatar-placeholder">👤</span>
                        <img id="avatarPreviewImg" src="" alt="preview">
                        <span class="avatar-edit-badge">✎</span>
                    </div>
                    <span class="avatar-hint">JPG, PNG, WEBP — max 2 Mo</span>
                    <input type="file" id="regPhoto" accept="image/jpeg,image/png,image/webp,image/gif" style="display:none">
                </div>
                <button class="login-submit-btn" id="registerSubmitBtn">Créer mon compte</button>
            </div>

        </div>
    </div>

    <!-- Size Modal -->
    <div class="size-modal-overlay" id="sizeModalOverlay"></div>
    <div class="size-modal" id="sizeModal" role="dialog">
        <div class="size-modal-header">
            <h3>Choisissez la taille</h3>
            <button class="close-size-modal" id="closeSizeModal">&times;</button>
        </div>
        <div class="size-options" id="sizeOptions"></div>
    </div>

    <!-- Cart Modal -->
    <div class="cart-overlay" id="cartOverlay"></div>
    <div class="cart-modal" id="cartModal" role="dialog" aria-modal="true">
        <div class="cart-header">
            <h2>Mon Panier</h2>
            <button class="close-cart" id="closeCart">&times;</button>
        </div>
        <div class="cart-items" id="cartItems">
            <div class="cart-empty">
                <div class="cart-empty-icon">🛒</div>
                <p>Votre panier est vide</p>
            </div>
        </div>
        <div class="cart-footer">
            <div class="cart-total">
                <span class="cart-total-label">Total :</span>
                <span class="cart-total-amount" id="cartTotal">0 DH</span>
            </div>
            <button class="checkout-btn" id="checkoutBtn" disabled>Passer la commande</button>
        </div>
    </div>

    <div class="toast-container" id="toastContainer" aria-live="polite"></div>
    <div class="loading" id="loading"><div class="spinner"></div></div>

    <!-- â”€â”€ PAYMENT MODAL â”€â”€ -->
    <div class="pay-overlay" id="payOverlay">
        <div class="pay-modal">
            <div class="pay-head">
                <h3>💳 Choisir le paiement</h3>
                <button class="pay-close" onclick="closePayModal()">×</button>
            </div>
            <div class="pay-summary">
                <span>Total à payer</span>
                <strong id="payTotalDisplay">0 DH</strong>
            </div>

            <!-- Method selector -->
            <div class="pay-methods">
                <div class="pay-method selected" id="pm-cash" onclick="selectPayMethod('cash')">
                    <span class="pm-icon">💵</span>
                    <div class="pm-name">À la livraison</div>
                    <div class="pm-desc">Payer en espèces</div>
                </div>
                <div class="pay-method" id="pm-carte" onclick="selectPayMethod('carte')">
                    <span class="pm-icon">💳</span>
                    <div class="pm-name">Carte bancaire</div>
                    <div class="pm-desc">Visa / Mastercard</div>
                </div>
                <div class="pay-method" id="pm-paypal" onclick="selectPayMethod('paypal')">
                    <span class="pm-icon">🅿️</span>
                    <div class="pm-name">PayPal</div>
                    <div class="pm-desc">Paiement sécurisé</div>
                </div>
            </div>

            <!-- Cash panel -->
            <div class="pay-panel active" id="panel-cash">
                <div class="cash-box">
                    <span class="cash-icon">👛</span>
                    <p>Votre commande sera préparée et livrée.<br>Vous réglerez le montant en espèces<br><strong>à la réception de votre commande.</strong></p>
                </div>
                <button class="pay-confirm-btn" id="payConfirmBtn" onclick="submitPayment()">✅ Confirmer la commande</button>
            </div>

            <!-- Card panel -->
            <div class="pay-panel" id="panel-carte">
                <div id="cardError" class="pay-error"></div>
                <div class="pf-group">
                    <label>Numéro de carte</label>
                    <input type="text" id="cardNumber" placeholder="1234 5678 9012 3456" maxlength="19" oninput="formatCardNumber(this)">
                </div>
                <div class="pf-group">
                    <label>Nom sur la carte</label>
                    <input type="text" id="cardName" placeholder="PRÉNOM NOM">
                </div>
                <div class="pf-row">
                    <div class="pf-group">
                        <label>Date d'expiration</label>
                        <input type="text" id="cardExpiry" placeholder="MM/AA" maxlength="5" oninput="formatExpiry(this)">
                    </div>
                    <div class="pf-group">
                        <label>CVV</label>
                        <input type="password" id="cardCvv" placeholder="•••" maxlength="4">
                    </div>
                </div>
                <button class="pay-confirm-btn" onclick="submitPayment()">💳 Payer maintenant</button>
            </div>

            <!-- PayPal panel -->
            <div class="pay-panel" id="panel-paypal">
                <div class="paypal-box">
                    <div style="font-size:2rem;margin-bottom:.4rem">🅿️</div>
                    <div style="font-weight:800;font-size:1.1rem;color:#003087;margin-bottom:.3rem">PayPal</div>
                    <div style="font-size:.8rem;color:#666;margin-bottom:.9rem">Connectez-vous à votre compte PayPal pour payer en toute sécurité.</div>
                    <div id="ppError" class="pay-error" style="text-align:left"></div>
                    <div class="pf-group" style="text-align:left">
                        <label>Email PayPal</label>
                        <input type="email" id="ppEmail" placeholder="exemple@email.com">
                    </div>
                    <div class="pf-group" style="text-align:left">
                        <label>Mot de passe</label>
                        <input type="password" id="ppPass" placeholder="••••••••">
                    </div>
                </div>
                <button class="pay-confirm-btn" style="background:#003087" onclick="submitPayment()">🅿️ Payer avec PayPal</button>
            </div>
        </div>
    </div>

    </main>

    <?php include __DIR__ . '/includes/footer.php'; ?>

    <script data-cfasync="false" src="/cdn-cgi/scripts/5c5dd728/cloudflare-static/email-decode.min.js"></script>

    <!-- PIZZA INFO MODAL -->
    <div class="pz-overlay" id="pzOverlay">
      <div class="pz-box" id="pzBox">
        <div class="pz-img-wrap" id="pzImgWrap">
          <img class="pz-img" id="pzImg" src="" alt="">
          <button class="pz-close" id="pzClose">&times;</button>
        </div>
        <div class="pz-body">
          <div class="pz-header">
            <div class="pz-name" id="pzName"></div>
            <div class="pz-price" id="pzPrice"></div>
          </div>
          <p class="pz-desc" id="pzDesc"></p>
          <button class="pz-order-btn" id="pzOrderBtn">🛒 Commander cette pizza</button>
          <div class="pz-reviews-title">⭐ Avis clients</div>
          <div class="pz-review-list" id="pzReviewList"></div>
          <div class="pz-add-review">
            <h4>✍️ Laisser un avis</h4>
            <div id="pzLoginPrompt" style="display:none;text-align:center;padding:.8rem;background:#fff5f5;border-radius:.5rem;color:#cc0000;font-size:.9rem;margin-bottom:.5rem">
              🔒 Connectez-vous pour laisser un avis
            </div>
            <div id="pzAddReviewForm">
              <div class="pz-stars" id="pzStars">
                <button class="pz-star" data-v="1">★</button>
                <button class="pz-star" data-v="2">★</button>
                <button class="pz-star" data-v="3">★</button>
                <button class="pz-star" data-v="4">★</button>
                <button class="pz-star" data-v="5">★</button>
              </div>
              <textarea class="pz-input pz-textarea" id="pzComment" placeholder="Votre commentaire..."></textarea>
              <button class="pz-submit" id="pzSubmit">Publier</button>
            </div>
          </div>
        </div>
      </div>
    </div>


    <!-- EAU SIZE MODAL -->
    <div class="eau-overlay" id="eauOverlay">
      <div class="eau-box">
        <div class="eau-header">
          <span style="font-size:2.2rem;display:block;margin-bottom:.3rem">💧</span>
          <h3>EAU MINÉRALE</h3>
          <p>Choisissez votre format</p>
          <button class="eau-x" id="eauClose">&times;</button>
        </div>
        <div class="eau-body">
          <div class="eau-opt" id="eauOpt25">
            <div class="eau-opt-info"><h4>Petite bouteille</h4><p>25cl — fraîche et légère</p></div>
            <div class="eau-opt-price">5 DH</div>
          </div>
          <div class="eau-opt" id="eauOpt1L">
            <div class="eau-opt-info"><h4>Grande bouteille</h4><p>1L — pour toute la table</p></div>
            <div class="eau-opt-price">13 DH</div>
          </div>
        </div>
      </div>
    </div>



    <script>
        const pizzas = <?php echo json_encode($menuItems, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
        const promos = <?php echo json_encode($promoItems, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;
        var pzLoggedInUser = <?php echo $sessionUser ? json_encode($sessionUser) : 'null'; ?>;
    </script>
    <script src="js/indexe.js?v=<?= filemtime(__DIR__.'/js/indexe.js') ?>" charset="utf-8"></script>

</body>
</html>

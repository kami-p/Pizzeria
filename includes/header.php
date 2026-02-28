<?php
// $sessionUser    — string|null  (set by parent page)
// $sessionPhoto   — string|null  (set by parent page)
// $basePath       — string       '' for root pages, '../' for pages in subdirs
// $hideNavExtras  — bool         true to hide profile link, name & cart button
$basePath      = $basePath      ?? '';
$hideNavExtras = $hideNavExtras ?? false;
?>
    <header>
        <nav>
            <!-- LEFT: profile / login -->
            <div class="nav-left">
                <?php if (!$hideNavExtras): ?>
                <!-- Profile dropdown (visible when logged in) -->
                <div class="nav-profile-wrap" id="navProfileWrap" style="display:<?php echo $sessionUser ? 'flex' : 'none'; ?>;">
                    <button class="nav-profile-btn" id="navProfileBtn" aria-haspopup="true" aria-expanded="false" aria-label="Menu utilisateur">
                        <?php if ($sessionUser && $sessionPhoto): ?>
                        <img id="navAvatar" src="<?= htmlspecialchars($basePath . $sessionPhoto) ?>" alt="avatar" class="nav-avatar-img">
                        <?php else: ?>
                        <span class="nav-avatar-fallback" id="navAvatarFallback">
                            <svg viewBox="0 0 24 24" fill="currentColor" width="20" height="20"><path d="M12 12c2.7 0 4.8-2.1 4.8-4.8S14.7 2.4 12 2.4 7.2 4.5 7.2 7.2 9.3 12 12 12zm0 2.4c-3.2 0-9.6 1.6-9.6 4.8v2.4h19.2v-2.4c0-3.2-6.4-4.8-9.6-4.8z"/></svg>
                        </span>
                        <img id="navAvatar" src="" alt="avatar" class="nav-avatar-img" style="display:none;">
                        <?php endif; ?>
                        <span id="navUserName" class="nav-username"><?php echo $sessionUser ? htmlspecialchars($sessionUser) : ''; ?></span>
                        <svg class="nav-chevron" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" width="14" height="14"><path d="M6 9l6 6 6-6"/></svg>
                    </button>
                    <div class="nav-dropdown" id="navDropdown" role="menu">
                        <a class="nav-dd-item" href="<?= $basePath ?>client/profile.php" role="menuitem">
                            <svg viewBox="0 0 24 24" fill="currentColor" width="16" height="16"><path d="M12 12c2.7 0 4.8-2.1 4.8-4.8S14.7 2.4 12 2.4 7.2 4.5 7.2 7.2 9.3 12 12 12zm0 2.4c-3.2 0-9.6 1.6-9.6 4.8v2.4h19.2v-2.4c0-3.2-6.4-4.8-9.6-4.8z"/></svg>
                            Profil
                        </a>
                        <a class="nav-dd-item" href="<?= $basePath ?>indexe.php#accueil" role="menuitem">🏠 Accueil</a>
                        <a class="nav-dd-item" href="<?= $basePath ?>indexe.php#menu" role="menuitem">🍕 Menu</a>
                        <a class="nav-dd-item" href="<?= $basePath ?>indexe.php#contact" role="menuitem">📞 Contact</a>
                        <div class="nav-dd-divider"></div>
                        <button class="nav-dd-item nav-dd-logout" id="dropdownLogoutBtn" role="menuitem">🚪 Déconnexion</button>
                    </div>
                </div>
                <?php endif; ?>
                <button class="login-btn" id="loginBtn" aria-label="Se connecter" style="<?php echo $sessionUser ? 'display:none;' : ''; ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                        <circle cx="12" cy="7" r="4"/>
                    </svg>
                    Connexion
                </button>
                <button class="login-btn" id="logoutBtn" style="display:none;" aria-label="Se déconnecter">D&eacute;connexion</button>
            </div><!-- /nav-left -->

            <!-- CENTER: logo -->
            <div class="logo">
                <a href="<?= $basePath ?>indexe.php"><img src="<?= $basePath ?>uploads/logo.png" alt="Pizza House" style="height:48px;width:auto;display:block;"></a>
            </div>

            <!-- RIGHT: cart -->
            <div class="nav-right">
                <?php if (!$hideNavExtras): ?>
                <button class="cart-btn" id="cartBtn" aria-label="Ouvrir le panier">
                    🛒
                    <span class="cart-count" id="cartCount">0</span>
                </button>
                <?php endif; ?>

                <!-- Mobile hamburger -->
                <div class="menu-toggle" id="menuToggle" aria-label="Toggle menu" role="button" tabindex="0">
                    <span></span><span></span><span></span>
                </div>
            </div><!-- /nav-right -->

            <!-- Mobile nav drawer -->
            <ul class="nav-links" id="navLinks">
                <li class="mobile-user-li" id="mobileUserLi" style="display:<?php echo $sessionUser ? 'list-item' : 'none'; ?>">
                    <a href="<?= $basePath ?>client/profile.php" style="display:flex;align-items:center;gap:8px;text-decoration:none;">
                        <img id="navAvatarMobile" src="<?php echo $sessionPhoto ? htmlspecialchars($basePath . $sessionPhoto) : ''; ?>" alt="avatar"
                            style="width:32px;height:32px;border-radius:50%;object-fit:cover;border:2px solid var(--red);<?php echo ($sessionUser && $sessionPhoto) ? '' : 'display:none;'; ?>">
                        <span style="font-weight:700;color:var(--red)"><?php echo $sessionUser ? htmlspecialchars($sessionUser) : ''; ?></span>
                    </a>
                </li>
                <li class="mobile-logout-li" id="mobileLogoutLi" style="display:<?php echo $sessionUser ? 'list-item' : 'none'; ?>">
                    <button id="logoutBtnMobile" style="background:none;border:2px solid var(--red);color:var(--red);padding:.5rem 1.2rem;border-radius:25px;font-family:'Poppins',sans-serif;font-weight:700;font-size:.9rem;cursor:pointer;width:100%">🚪 Déconnexion</button>
                </li>
            </ul>
        </nav>
    </header>

    <style>
    .nav-profile-wrap { position: relative; display: flex; align-items: center; }

    .nav-profile-btn {
        display: flex; align-items: center; gap: 8px;
        background: none; border: none; cursor: pointer;
        padding: 4px 8px; border-radius: 25px;
        transition: background .2s;
        font-family: 'Poppins', sans-serif;
    }
    .nav-profile-btn:hover { background: rgba(0,0,0,.06); }

    .nav-avatar-img {
        width: 36px; height: 36px; border-radius: 50%;
        object-fit: cover; border: 2px solid var(--red);
    }
    .nav-avatar-fallback {
        width: 36px; height: 36px; border-radius: 50%;
        background: var(--red); color: #fff;
        display: flex; align-items: center; justify-content: center;
        border: 2px solid var(--red);
    }
    .nav-username { font-weight: 600; color: var(--red); font-size: .92rem; }
    .nav-chevron  { color: var(--red); transition: transform .2s; flex-shrink: 0; }
    .nav-profile-wrap.open .nav-chevron { transform: rotate(180deg); }

    .nav-dropdown {
        display: none;
        position: absolute; top: calc(100% + 10px); left: 0;
        background: #fff; border-radius: 12px;
        box-shadow: 0 8px 30px rgba(0,0,0,.14);
        min-width: 190px; overflow: hidden;
        z-index: 9999;
        animation: ddFadeIn .18s ease;
    }
    .nav-profile-wrap.open .nav-dropdown { display: block; }

    @keyframes ddFadeIn {
        from { opacity: 0; transform: translateY(-6px); }
        to   { opacity: 1; transform: translateY(0); }
    }

    .nav-dd-item {
        display: flex; align-items: center; gap: 10px;
        padding: .7rem 1.1rem;
        color: #222; text-decoration: none;
        font-size: .88rem; font-weight: 500;
        font-family: 'Poppins', sans-serif;
        transition: background .15s;
        width: 100%; text-align: left;
        background: none; border: none; cursor: pointer;
    }
    .nav-dd-item:hover { background: #f5f5f5; }

    .nav-dd-divider { height: 1px; background: #eee; margin: .3rem 0; }

    .nav-dd-logout { color: var(--red); font-weight: 600; }
    .nav-dd-logout:hover { background: #fff0f0; }
    </style>

    <script>
    (function() {
        var wrap = document.getElementById('navProfileWrap');
        var btn  = document.getElementById('navProfileBtn');
        var ddLogout = document.getElementById('dropdownLogoutBtn');
        if (!btn) return;

        btn.addEventListener('click', function(e) {
            e.stopPropagation();
            var open = wrap.classList.toggle('open');
            btn.setAttribute('aria-expanded', open);
        });

        document.addEventListener('click', function() {
            wrap.classList.remove('open');
            btn.setAttribute('aria-expanded', 'false');
        });

        wrap.addEventListener('click', function(e) { e.stopPropagation(); });

        // Escape key closes
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                wrap.classList.remove('open');
                btn.setAttribute('aria-expanded', 'false');
            }
        });

        // Wire dropdown logout to the existing logout button logic
        if (ddLogout) {
            ddLogout.addEventListener('click', function() {
                var realLogout = document.getElementById('logoutBtn');
                if (realLogout) realLogout.click();
            });
        }
    })();
    </script>

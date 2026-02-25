<?php
session_start();
require __DIR__ . '/db_config.php';

// Logged-in user (from session)
$sessionUser  = $_SESSION['user_name']  ?? null;
$sessionPhoto = $_SESSION['user_photo'] ?? null;

// ── Fetch pizzas from DB ─────────────────────────────────────────────────────
$menuItems = [];

$rows = $pdo->query(
    "SELECT id_pizza AS id, nom_pizza AS name, 'pizza' AS category,
            COALESCE(category_label,'PIZZA') AS categoryLabel,
            COALESCE(description,'') AS description,
            CAST(prix_pizza AS DECIMAL(10,2)) AS price,
            COALESCE(image_pizza,'') AS image,
            NULL AS oldPrice, NULL AS badge
     FROM pizza WHERE active = 1 ORDER BY id_pizza"
)->fetchAll();
foreach ($rows as $r) {
    $r['id']    = (int)   $r['id'];
    $r['price'] = (float) $r['price'];
    $r['oldPrice'] = null;
    $r['badge']    = null;
    $menuItems[] = $r;
}

// ── Fetch boissons ────────────────────────────────────────────────────────────
$rows = $pdo->query(
    "SELECT id_boisson AS id, nom_boisson AS name, 'boissons' AS category,
            'BOISSON' AS categoryLabel,
            COALESCE(description, nom_boisson) AS description,
            CAST(prix_boisson AS DECIMAL(10,2)) AS price,
            COALESCE(image_boisson,'') AS image,
            NULL AS oldPrice, NULL AS badge
     FROM boisson WHERE active = 1 ORDER BY id_boisson"
)->fetchAll();
foreach ($rows as $r) {
    $r['id']    = (int)   $r['id'];
    $r['price'] = (float) $r['price'];
    $r['oldPrice'] = null;
    $r['badge']    = null;
    $menuItems[] = $r;
}

// ── Fetch promotions ─────────────────────────────────────────────────────────
$rows = $pdo->query(
    "SELECT id_promotion AS id, nom_promotion AS name, 'promotions' AS category,
            'PROMOTION' AS categoryLabel,
            COALESCE(description_promotion,'') AS description,
            CAST(prix_promotion AS DECIMAL(10,2)) AS price,
            COALESCE(image_promotion,'') AS image,
            old_price AS oldPrice, statut AS badge
     FROM promotion ORDER BY id_promotion"
)->fetchAll();
foreach ($rows as $r) {
    $r['id']       = (int)   $r['id'];
    $r['price']    = (float) $r['price'];
    $r['oldPrice'] = $r['oldPrice'] !== null ? (float) $r['oldPrice'] : null;
    $menuItems[] = $r;
}
?>
<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pizza House - Restaurant Pizzeria</title>
    <link href="https://fonts.googleapis.com/css2?family=Bebas+Neue&family=Poppins:wght@300;400;600;700;800&display=swap" rel="stylesheet">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }

        :root {
            --red: #E31837;
            --yellow: #FFC72C;
            --dark: #1E1E1E;
        }

        body {
            font-family: 'Poppins', sans-serif;
            overflow-x: hidden;
            position: relative;
        }

        body::before {
            content: '';
            position: fixed;
            top: -50%; left: -50%;
            width: 200%; height: 200%;
            background:
                radial-gradient(circle at 20% 50%, rgba(227,24,55,0.03) 0%, transparent 50%),
                radial-gradient(circle at 80% 80%, rgba(255,199,44,0.03) 0%, transparent 50%),
                radial-gradient(circle at 40% 20%, rgba(227,24,55,0.02) 0%, transparent 50%);
            animation: bgMove 20s ease-in-out infinite;
            z-index: -1;
            pointer-events: none;
        }

        @keyframes bgMove {
            0%,100% { transform: translate(0,0) rotate(0deg); }
            25% { transform: translate(-5%,-5%) rotate(90deg); }
            50% { transform: translate(0,-10%) rotate(180deg); }
            75% { transform: translate(5%,-5%) rotate(270deg); }
        }

        /* HEADER */
        header {
            background: white;
            padding: 1rem 0;
            box-shadow: 0 4px 20px rgba(0,0,0,0.1);
            position: sticky;
            top: 0;
            z-index: 1000;
            animation: slideDown 0.5s ease;
        }

        @keyframes slideDown {
            from { transform: translateY(-100%); }
            to { transform: translateY(0); }
        }

        nav {
            max-width: 1400px;
            margin: 0 auto;
            padding: 0 2rem;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .logo {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 3rem;
            color: var(--red);
            display: flex;
            align-items: center;
            gap: 0.5rem;
        }

        .logo span {
            font-size: 4rem;
            display: inline-block;
            animation: rotatePizza 3s ease-in-out infinite;
        }

        @keyframes rotatePizza {
            0%,100% { transform: rotate(0deg) scale(1); }
            25% { transform: rotate(-15deg) scale(1.1); }
            50% { transform: rotate(0deg) scale(1); }
            75% { transform: rotate(15deg) scale(1.1); }
        }

        .nav-links {
            display: flex;
            gap: 2rem;
            list-style: none;
        }

        .nav-links a {
            color: var(--dark);
            text-decoration: none;
            font-weight: 600;
            position: relative;
            transition: color 0.3s;
        }

        .nav-links a::after {
            content: '';
            position: absolute;
            bottom: -5px; left: 0;
            width: 0; height: 3px;
            background: var(--red);
            transition: width 0.3s;
        }

        .nav-links a:hover::after { width: 100%; }

        .nav-actions {
            display: flex;
            align-items: center;
            gap: 0.8rem;
        }

        .login-btn {
            background: transparent;
            color: var(--dark);
            border: 2px solid var(--dark);
            padding: 0.6rem 1.4rem;
            border-radius: 25px;
            font-weight: 700;
            font-size: 0.9rem;
            cursor: pointer;
            transition: all 0.3s;
            display: flex;
            align-items: center;
            gap: 0.4rem;
            font-family: 'Poppins', sans-serif;
        }

        .login-btn svg { width: 18px; height: 18px; flex-shrink: 0; }

        .login-btn:hover {
            background: var(--dark);
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(30,30,30,0.2);
        }

        .cart-btn {
            background: var(--red);
            color: white;
            width: 48px; height: 48px;
            border-radius: 50%;
            border: none;
            font-size: 1.4rem;
            cursor: pointer;
            transition: all 0.3s;
            position: relative;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .cart-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 5px 15px rgba(227,24,55,0.4);
        }

        .cart-count {
            position: absolute;
            top: -5px; right: -5px;
            background: var(--yellow);
            color: var(--dark);
            width: 22px; height: 22px;
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.7rem;
            font-weight: 800;
            opacity: 0;
            transform: scale(0);
            transition: all 0.3s;
        }

        .cart-count.show { opacity: 1; transform: scale(1); }

        .menu-toggle {
            display: none;
            flex-direction: column;
            gap: 5px;
            cursor: pointer;
            padding: 5px;
        }

        /* hide mobile-only nav items on desktop */
        .mobile-user-li, .mobile-logout-li { display: none; }
        @media (min-width: 769px) {
            .mobile-user-li, .mobile-logout-li { display: none !important; }
        }

        .menu-toggle span {
            width: 25px; height: 3px;
            background: var(--dark);
            transition: all 0.3s;
            border-radius: 2px;
        }

        .menu-toggle.active span:nth-child(1) { transform: rotate(45deg) translate(8px,8px); }
        .menu-toggle.active span:nth-child(2) { opacity: 0; }
        .menu-toggle.active span:nth-child(3) { transform: rotate(-45deg) translate(7px,-7px); }

        /* HERO */
        .hero {
            background: linear-gradient(135deg, var(--red) 0%, #C01020 100%);
            padding: 5rem 2rem;
            position: relative;
            overflow: hidden;
        }

        .hero::before {
            content: '🍕';
            position: absolute;
            font-size: 25rem;
            opacity: 0.05;
            right: -5rem; top: 50%;
            transform: translateY(-50%) rotate(-20deg);
            animation: float 6s ease-in-out infinite;
        }

        @keyframes float {
            0%,100% { transform: translateY(-50%) rotate(-20deg); }
            50% { transform: translateY(-55%) rotate(-15deg); }
        }

        .hero-content {
            max-width: 1400px;
            margin: 0 auto;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 4rem;
            align-items: center;
            position: relative;
            z-index: 1;
        }

        .hero-text h1 {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 6rem;
            color: white;
            line-height: 0.9;
            margin-bottom: 2rem;
            animation: fadeIn 0.8s ease;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(20px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .price-tag {
            background: white;
            color: var(--red);
            padding: 1.5rem 3rem;
            border-radius: 50px;
            display: inline-block;
            font-size: 2.5rem;
            font-weight: 900;
            margin-bottom: 2rem;
            animation: bounce 2s ease infinite;
        }

        @keyframes bounce {
            0%,100% { transform: translateY(0); }
            50% { transform: translateY(-10px); }
        }

        .hero-text p {
            color: white;
            font-size: 1.2rem;
            margin-bottom: 2rem;
            line-height: 1.6;
        }

        .cta-btn {
            background: var(--yellow);
            color: var(--dark);
            padding: 1.2rem 3rem;
            border-radius: 50px;
            border: none;
            font-weight: 800;
            font-size: 1.1rem;
            cursor: pointer;
            transition: all 0.3s;
            text-decoration: none;
            display: inline-block;
            animation: glow 2s ease-in-out infinite;
        }

        @keyframes glow {
            0%,100% { box-shadow: 0 0 20px rgba(255,199,44,0.5); }
            50% { box-shadow: 0 0 40px rgba(255,199,44,0.8), 0 0 60px rgba(255,199,44,0.4); }
        }

        .cta-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 10px 25px rgba(255,199,44,0.5);
            animation: none;
        }

        .hero-image { text-align: center; animation: slideIn 1s ease; }

        @keyframes slideIn {
            from { opacity: 0; transform: translateX(50px); }
            to { opacity: 1; transform: translateX(0); }
        }

        .hero-pizza {
            width: 100%; max-width: 500px;
            animation: spin 20s linear infinite;
            filter: drop-shadow(0 20px 40px rgba(0,0,0,0.3));
        }

        @keyframes spin {
            from { transform: rotate(0deg); }
            to { transform: rotate(360deg); }
        }

        /* CATEGORIES */
        .categories {
            background: white;
            padding: 2rem;
            position: sticky;
            top: 80px;
            z-index: 100;
            box-shadow: 0 4px 15px rgba(0,0,0,0.08);
        }

        .cat-container {
            max-width: 1400px;
            margin: 0 auto;
            display: flex;
            gap: 1rem;
            overflow-x: auto;
            justify-content: center;
            scrollbar-width: none;
        }

        .cat-container::-webkit-scrollbar { display: none; }

        .cat-item {
            display: flex;
            flex-direction: column;
            align-items: center;
            gap: 0.5rem;
            padding: 1rem 1.5rem;
            background: #f5f5f5;
            border-radius: 15px;
            cursor: pointer;
            transition: all 0.3s;
            min-width: 120px;
            animation: pulse 2s ease-in-out infinite;
        }

        @keyframes pulse {
            0%,100% { box-shadow: 0 0 0 0 rgba(227,24,55,0.2); }
            50% { box-shadow: 0 0 0 10px rgba(227,24,55,0); }
        }

        .cat-item:hover, .cat-item.active {
            background: var(--red);
            color: white;
            transform: translateY(-5px);
            animation: none;
        }

        .cat-icon { font-size: 2.5rem; }

        /* SECTION */
        .section { padding: 5rem 2rem; }

        .section-title {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 4rem;
            text-align: center;
            margin-bottom: 3rem;
            color: var(--dark);
        }

        .grid {
            max-width: 1400px;
            margin: 0 auto;
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(320px, 1fr));
            gap: 2rem;
        }

        .card {
            background: white;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 10px 30px rgba(0,0,0,0.1);
            transition: all 0.3s;
            cursor: pointer;
            animation: cardFloat 3s ease-in-out infinite;
            position: relative;
        }

        @keyframes cardFloat {
            0%,100% { transform: translateY(0px); }
            50% { transform: translateY(-5px); }
        }

        .card:nth-child(2n) { animation-delay: 0.3s; }
        .card:nth-child(3n) { animation-delay: 0.6s; }

        .card:hover {
            transform: translateY(-10px);
            box-shadow: 0 20px 50px rgba(0,0,0,0.2);
        }

        .card-img {
            width: 100%; height: 250px;
            overflow: hidden;
            background: #FFE5B4;
        }

        .card-img img {
            width: 100%; height: 100%;
            object-fit: cover;
            transition: transform 0.5s;
            display: block;
        }

        .card:hover .card-img img { transform: scale(1.1); }

        .card-body { padding: 1.5rem; }

        .card-category {
            display: inline-block;
            background: #f5f5f5;
            color: var(--red);
            padding: 0.3rem 1rem;
            border-radius: 15px;
            font-size: 0.8rem;
            font-weight: 700;
            margin-bottom: 1rem;
        }

        .card-badge {
            position: absolute;
            top: 15px; right: 15px;
            background: var(--yellow);
            color: var(--dark);
            padding: 0.5rem 1rem;
            border-radius: 20px;
            font-size: 0.7rem;
            font-weight: 800;
            z-index: 10;
            animation: badgePulse 2s ease-in-out infinite;
            box-shadow: 0 3px 10px rgba(255,199,44,0.5);
        }

        @keyframes badgePulse {
            0%,100% { transform: scale(1); }
            50% { transform: scale(1.05); }
        }

        .card-title { font-size: 1.5rem; font-weight: 800; margin-bottom: 0.8rem; }
        .card-desc { color: #666; font-size: 0.9rem; margin-bottom: 1rem; line-height: 1.6; }

        .card-footer {
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .price { font-size: 2rem; font-weight: 900; color: var(--red); }

        .old-price {
            font-size: 1.2rem;
            color: #999;
            text-decoration: line-through;
            margin-right: 0.5rem;
        }

        .price-container {
            display: flex;
            flex-direction: column;
            align-items: flex-start;
        }

        .add-btn {
            background: var(--red);
            color: white;
            width: 40px; height: 40px;
            border-radius: 50%;
            border: none;
            font-size: 1.5rem;
            cursor: pointer;
            transition: all 0.3s;
        }

        .add-btn:hover { transform: rotate(90deg) scale(1.1); }

        /* LOGIN MODAL */
        .login-modal-overlay {
            position: fixed;
            top: 0; left: 0;
            width: 100%; height: 100vh;
            background: rgba(0,0,0,0.6);
            backdrop-filter: blur(4px);
            z-index: 3500;
            opacity: 0;
            pointer-events: none;
            transition: opacity 0.3s;
        }

        .login-modal-overlay.show { opacity: 1; pointer-events: all; }

        .login-modal {
            position: fixed;
            top: 50%; left: 50%;
            transform: translate(-50%,-50%) scale(0.85);
            width: 90%; max-width: 440px;
            max-height: 90vh;
            display: flex;
            flex-direction: column;
            background: white;
            border-radius: 28px;
            box-shadow: 0 25px 70px rgba(0,0,0,0.3);
            z-index: 3600;
            opacity: 0;
            pointer-events: none;
            transition: all 0.35s cubic-bezier(0.34,1.56,0.64,1);
            overflow: hidden;
        }

        .login-modal.open {
            transform: translate(-50%,-50%) scale(1);
            opacity: 1;
            pointer-events: all;
        }

        .login-modal-header {
            background: linear-gradient(135deg, var(--red), #C01020);
            padding: 2.5rem 2rem 2rem;
            text-align: center;
            position: relative;
            color: white;
        }

        .login-logo {
            font-size: 3.5rem;
            margin-bottom: 0.5rem;
            animation: rotatePizza 3s ease-in-out infinite;
            display: inline-block;
        }

        .login-modal-header h3 {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 2.5rem;
            letter-spacing: 2px;
            margin-bottom: 0.3rem;
        }

        .login-modal-header p { font-size: 0.9rem; opacity: 0.85; }

        .close-login-modal {
            position: absolute;
            top: 1rem; right: 1rem;
            background: rgba(255,255,255,0.2);
            border: none;
            color: white;
            font-size: 1.5rem;
            width: 36px; height: 36px;
            border-radius: 50%;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: background 0.3s;
        }

        .close-login-modal:hover { background: rgba(255,255,255,0.35); }

        .login-modal-body {
            padding: 2rem;
            overflow-y: auto;
            flex: 1;
            scrollbar-width: thin;
            scrollbar-color: var(--red) #f5f5f5;
        }
        .login-modal-body::-webkit-scrollbar { width: 5px; }
        .login-modal-body::-webkit-scrollbar-track { background: #f5f5f5; border-radius: 10px; }
        .login-modal-body::-webkit-scrollbar-thumb { background: var(--red); border-radius: 10px; }

        .input-group { margin-bottom: 1.3rem; }

        .input-group label {
            display: block;
            font-weight: 700;
            font-size: 0.85rem;
            color: var(--dark);
            margin-bottom: 0.5rem;
        }

        .input-wrapper {
            position: relative;
            display: flex;
            align-items: center;
        }

        .input-wrapper svg {
            position: absolute;
            left: 14px;
            width: 18px; height: 18px;
            color: #aaa;
            pointer-events: none;
        }

        .input-wrapper input {
            width: 100%;
            padding: 0.85rem 1rem 0.85rem 2.8rem;
            border: 2px solid #eee;
            border-radius: 12px;
            font-family: 'Poppins', sans-serif;
            font-size: 0.95rem;
            color: var(--dark);
            transition: border-color 0.3s, box-shadow 0.3s;
            outline: none;
        }

        .input-wrapper input:focus {
            border-color: var(--red);
            box-shadow: 0 0 0 4px rgba(227,24,55,0.08);
        }

        .input-wrapper input::placeholder { color: #bbb; }

        .login-options {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            font-size: 0.85rem;
        }

        .remember-me {
            display: flex;
            align-items: center;
            gap: 0.4rem;
            cursor: pointer;
            color: #555;
            font-weight: 600;
        }

        .remember-me input[type="checkbox"] { accent-color: var(--red); width: 16px; height: 16px; }

        .forgot-password {
            color: var(--red);
            text-decoration: none;
            font-weight: 700;
            transition: opacity 0.3s;
        }

        .forgot-password:hover { opacity: 0.75; }

        .login-submit-btn {
            width: 100%;
            background: var(--red);
            color: white;
            border: none;
            padding: 1rem;
            border-radius: 12px;
            font-weight: 800;
            font-size: 1rem;
            font-family: 'Poppins', sans-serif;
            cursor: pointer;
            transition: all 0.3s;
            margin-bottom: 1.2rem;
        }

        .login-submit-btn:hover:not(:disabled) {
            background: #C01020;
            transform: translateY(-2px);
            box-shadow: 0 6px 18px rgba(227,24,55,0.35);
        }

        .login-submit-btn:disabled { opacity: 0.65; cursor: not-allowed; }

        .login-divider {
            text-align: center;
            position: relative;
            margin-bottom: 1.2rem;
        }

        .login-divider::before {
            content: '';
            position: absolute;
            top: 50%; left: 0; right: 0;
            height: 1px;
            background: #eee;
        }

        .login-divider span {
            background: white;
            padding: 0 1rem;
            color: #aaa;
            font-size: 0.85rem;
            position: relative;
        }

        .register-btn {
            width: 100%;
            background: transparent;
            color: var(--dark);
            border: 2px solid var(--dark);
            padding: 0.9rem;
            border-radius: 12px;
            font-weight: 700;
            font-size: 0.95rem;
            font-family: 'Poppins', sans-serif;
            cursor: pointer;
            transition: all 0.3s;
        }

        .register-btn:hover {
            background: var(--dark);
            color: white;
            transform: translateY(-2px);
        }

        .auth-panel { display: none; }
        .auth-panel.active { display: block; }
        .auth-back-btn {
            background: none; border: none; color: #888;
            font-size: 0.85rem; cursor: pointer; margin-bottom: 1rem;
            font-family: 'Poppins', sans-serif; padding: 0;
            display: flex; align-items: center; gap: 0.3rem;
        }
        .auth-back-btn:hover { color: var(--red); }

        /* AVATAR PICKER */
        .avatar-picker { display:flex; flex-direction:column; align-items:center; gap:.6rem; margin-bottom:1rem; }
        .avatar-preview {
            width:90px; height:90px; border-radius:50%;
            background:#f5f5f5; border:2.5px dashed #ddd;
            display:flex; align-items:center; justify-content:center;
            cursor:pointer; overflow:hidden; transition:border-color .2s;
            position:relative;
        }
        .avatar-preview:hover { border-color:var(--red); }
        .avatar-preview img { width:100%; height:100%; object-fit:cover; display:none; }
        .avatar-preview .avatar-placeholder { font-size:2rem; color:#bbb; }
        .avatar-preview .avatar-edit-badge {
            position:absolute; bottom:4px; right:4px;
            background:var(--red); color:#fff; border-radius:50%;
            width:22px; height:22px; display:flex; align-items:center; justify-content:center;
            font-size:.75rem;
        }
        .avatar-hint { font-size:.78rem; color:#aaa; }
        .size-modal {
            position: fixed;
            top: 50%; left: 50%;
            transform: translate(-50%,-50%) scale(0);
            width: 90%; max-width: 500px;
            background: white;
            border-radius: 25px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.4);
            z-index: 3000;
            transition: transform 0.3s ease;
            padding: 2rem;
        }

        .size-modal.open { transform: translate(-50%,-50%) scale(1); }

        .size-modal-overlay {
            position: fixed;
            top: 0; left: 0;
            width: 100%; height: 100vh;
            background: rgba(0,0,0,0.6);
            z-index: 2999;
            opacity: 0;
            pointer-events: none;
            transition: opacity 0.3s;
        }

        .size-modal-overlay.show { opacity: 1; pointer-events: all; }

        .size-modal-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 2rem;
        }

        .size-modal-header h3 { font-size: 1.8rem; color: var(--dark); }

        .close-size-modal {
            background: none;
            border: none;
            font-size: 2rem;
            cursor: pointer;
            color: #999;
            width: 40px; height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            transition: all 0.3s;
        }

        .close-size-modal:hover { background: #f5f5f5; color: var(--dark); }

        .size-options { display: grid; gap: 1rem; }

        .size-option {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 1.5rem;
            border: 3px solid #f5f5f5;
            border-radius: 15px;
            cursor: pointer;
            transition: all 0.3s;
            background: white;
            position: relative;
        }

        .size-option:hover { border-color: var(--yellow); background: #fffef8; transform: translateX(5px); }
        .size-option.popular { border-color: var(--red); background: #fff5f5; }

        .size-option.popular::after {
            content: '⭐ POPULAIRE';
            position: absolute;
            top: -12px; right: 10px;
            background: var(--red);
            color: white;
            padding: 0.3rem 0.8rem;
            border-radius: 10px;
            font-size: 0.7rem;
            font-weight: 800;
        }

        .size-info h4 { font-size: 1.3rem; margin-bottom: 0.5rem; color: var(--dark); }
        .size-info p { color: #666; font-size: 0.9rem; }
        .size-price { font-size: 1.8rem; font-weight: 900; color: var(--red); }

        /* CART MODAL */
        .cart-modal {
            position: fixed;
            top: 0; right: -100%;
            width: 100%; max-width: 450px;
            height: 100vh;
            background: white;
            box-shadow: -5px 0 30px rgba(0,0,0,0.3);
            z-index: 2000;
            transition: right 0.3s ease;
            display: flex;
            flex-direction: column;
        }

        .cart-modal.open { right: 0; }

        .cart-overlay {
            position: fixed;
            top: 0; left: 0;
            width: 100%; height: 100vh;
            background: rgba(0,0,0,0.5);
            z-index: 1999;
            opacity: 0;
            pointer-events: none;
            transition: opacity 0.3s;
        }

        .cart-overlay.show { opacity: 1; pointer-events: all; }

        .cart-header {
            padding: 2rem;
            background: var(--red);
            color: white;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .cart-header h2 { font-family: 'Bebas Neue', sans-serif; font-size: 2rem; }

        .close-cart {
            background: none;
            border: none;
            color: white;
            font-size: 2rem;
            cursor: pointer;
            width: 40px; height: 40px;
            display: flex;
            align-items: center;
            justify-content: center;
            border-radius: 50%;
            transition: background 0.3s;
        }

        .close-cart:hover { background: rgba(255,255,255,0.2); }

        .cart-items { flex: 1; overflow-y: auto; padding: 1.5rem; }

        .cart-item {
            display: flex;
            gap: 1rem;
            padding: 1rem;
            background: #f5f5f5;
            border-radius: 15px;
            margin-bottom: 1rem;
            animation: slideInRight 0.3s ease;
        }

        @keyframes slideInRight {
            from { opacity: 0; transform: translateX(20px); }
            to { opacity: 1; transform: translateX(0); }
        }

        .cart-item-info { flex: 1; }
        .cart-item-info h4 { font-size: 1.1rem; margin-bottom: 0.5rem; }
        .cart-item-price { color: var(--red); font-weight: 800; font-size: 1.2rem; }

        .cart-item-controls {
            display: flex;
            align-items: center;
            gap: 0.5rem;
            margin-top: 0.5rem;
        }

        .qty-btn {
            background: white;
            border: 2px solid var(--red);
            color: var(--red);
            width: 30px; height: 30px;
            border-radius: 50%;
            cursor: pointer;
            font-weight: 800;
            transition: all 0.3s;
        }

        .qty-btn:hover { background: var(--red); color: white; }
        .qty-display { min-width: 30px; text-align: center; font-weight: 700; }

        .remove-item {
            background: #ff4444;
            color: white;
            border: none;
            padding: 0.5rem 1rem;
            border-radius: 10px;
            cursor: pointer;
            font-size: 0.9rem;
            transition: all 0.3s;
        }

        .remove-item:hover { background: #cc0000; }

        .cart-empty { text-align: center; padding: 4rem 2rem; color: #999; }
        .cart-empty-icon { font-size: 5rem; margin-bottom: 1rem; }

        .cart-footer {
            padding: 2rem;
            background: #f5f5f5;
            border-top: 2px solid #ddd;
        }

        .cart-total {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 1.5rem;
            font-size: 1.5rem;
        }

        .cart-total-label { font-weight: 700; }
        .cart-total-amount { color: var(--red); font-weight: 900; font-size: 2rem; }

        .checkout-btn {
            width: 100%;
            background: var(--red);
            color: white;
            border: none;
            padding: 1.2rem;
            border-radius: 15px;
            font-weight: 800;
            font-size: 1.1rem;
            cursor: pointer;
            transition: all 0.3s;
        }

        .checkout-btn:hover { background: #C01020; transform: translateY(-2px); box-shadow: 0 5px 15px rgba(227,24,55,0.4); }
        .checkout-btn:disabled { opacity: 0.5; cursor: not-allowed; }

        /* ── PAYMENT MODAL ── */
        .pay-overlay { position:fixed; inset:0; background:rgba(0,0,0,.65); z-index:3000; display:flex; align-items:center; justify-content:center; opacity:0; pointer-events:none; transition:opacity .25s; }
        .pay-overlay.show { opacity:1; pointer-events:all; }
        .pay-modal { background:#fff; border-radius:22px; width:100%; max-width:480px; max-height:90vh; overflow-y:auto; box-shadow:0 24px 64px rgba(0,0,0,.25); transform:translateY(24px); transition:transform .25s; }
        .pay-overlay.show .pay-modal { transform:translateY(0); }
        .pay-head { display:flex; align-items:center; justify-content:space-between; padding:1.3rem 1.5rem; border-bottom:1px solid #f0f0f0; }
        .pay-head h3 { font-size:1.05rem; font-weight:800; }
        .pay-head .pay-close { background:none; border:none; font-size:1.4rem; cursor:pointer; color:#aaa; line-height:1; }
        .pay-head .pay-close:hover { color:#333; }
        .pay-summary { padding:.9rem 1.5rem; background:#fafafa; border-bottom:1px solid #f0f0f0; display:flex; justify-content:space-between; font-size:.88rem; }
        .pay-summary strong { font-size:1.05rem; color:#E31837; }
        .pay-methods { display:grid; grid-template-columns:repeat(3,1fr); gap:.75rem; padding:1.2rem 1.5rem; }
        .pay-method { border:2px solid #e5e5e5; border-radius:14px; padding:.9rem .6rem; text-align:center; cursor:pointer; transition:all .18s; }
        .pay-method:hover { border-color:#E31837; }
        .pay-method.selected { border-color:#E31837; background:#fff5f6; }
        .pay-method .pm-icon { font-size:1.8rem; display:block; margin-bottom:.4rem; }
        .pay-method .pm-name { font-size:.78rem; font-weight:700; color:#333; }
        .pay-method .pm-desc { font-size:.68rem; color:#aaa; margin-top:.15rem; }
        .pay-panel { padding:0 1.5rem 1.2rem; display:none; }
        .pay-panel.active { display:block; }
        .pf-group { margin-bottom:.85rem; }
        .pf-group label { display:block; font-size:.73rem; font-weight:700; color:#888; text-transform:uppercase; letter-spacing:.05em; margin-bottom:.3rem; }
        .pf-group input { width:100%; padding:.6rem .9rem; border:1.5px solid #e5e5e5; border-radius:10px; font-family:'Poppins',sans-serif; font-size:.9rem; outline:none; transition:border-color .2s; }
        .pf-group input:focus { border-color:#E31837; }
        .pf-row { display:grid; grid-template-columns:1fr 1fr; gap:.75rem; }
        .pay-confirm-btn { width:100%; padding:.8rem; background:#E31837; color:#fff; border:none; border-radius:12px; font-family:'Poppins',sans-serif; font-size:.95rem; font-weight:800; cursor:pointer; transition:background .2s; margin-top:.5rem; }
        .pay-confirm-btn:hover { background:#c01020; }
        .pay-confirm-btn:disabled { opacity:.5; cursor:not-allowed; }
        .paypal-box { background:#ffc43926; border:2px solid #ffc439; border-radius:14px; padding:1.2rem; text-align:center; margin-bottom:1rem; }
        .paypal-box img { height:28px; margin-bottom:.6rem; }
        .paypal-btn { display:inline-flex; align-items:center; gap:.5rem; background:#ffc439; color:#003087; border:none; border-radius:8px; padding:.65rem 1.5rem; font-weight:800; font-size:.92rem; cursor:pointer; font-family:'Poppins',sans-serif; transition:background .2s; }
        .paypal-btn:hover { background:#e6b030; }
        .cash-box { text-align:center; padding:1rem 0 .5rem; }
        .cash-box .cash-icon { font-size:3rem; display:block; margin-bottom:.6rem; }
        .cash-box p { font-size:.88rem; color:#666; line-height:1.6; }
        .pay-error { background:#fef2f2; color:#991b1b; border-radius:8px; padding:.5rem .8rem; font-size:.8rem; margin-bottom:.8rem; display:none; }

        /* TOAST */
        .toast-container {
            position: fixed;
            top: 100px; right: 20px;
            z-index: 5000;
            display: flex;
            flex-direction: column;
            gap: 1rem;
        }

        .toast {
            background: white;
            padding: 1rem 1.5rem;
            border-radius: 15px;
            box-shadow: 0 5px 20px rgba(0,0,0,0.2);
            display: flex;
            align-items: center;
            gap: 1rem;
            min-width: 300px;
            animation: slideInToast 0.3s ease;
            border-left: 4px solid var(--red);
        }

        @keyframes slideInToast {
            from { opacity: 0; transform: translateX(100px); }
            to { opacity: 1; transform: translateX(0); }
        }

        .toast.success { border-left-color: #22c55e; }
        .toast.error { border-left-color: #ef4444; }
        .toast-icon { font-size: 1.5rem; }
        .toast-message { flex: 1; font-weight: 600; }

        /* LOADING */
        .loading {
            display: none;
            position: fixed;
            top: 50%; left: 50%;
            transform: translate(-50%,-50%);
            z-index: 4000;
        }

        .loading.show { display: block; }

        .spinner {
            width: 60px; height: 60px;
            border: 5px solid #f3f3f3;
            border-top: 5px solid var(--red);
            border-radius: 50%;
            animation: spinLoader 1s linear infinite;
        }

        @keyframes spinLoader { to { transform: rotate(360deg); } }

        /* FOOTER */
        footer {
            background: var(--dark);
            color: white;
            padding: 3rem 2rem 1.5rem;
        }

        .footer-content {
            max-width: 1000px;
            margin: 0 auto 2rem;
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 3rem;
        }

        .footer-brand h3 {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 2rem;
            color: var(--yellow);
            margin-bottom: 1rem;
        }

        .footer-brand p { color: #ccc; line-height: 1.8; font-size: 0.95rem; }

        .footer-contact h3 {
            font-family: 'Bebas Neue', sans-serif;
            font-size: 1.6rem;
            color: var(--yellow);
            margin-bottom: 1rem;
        }

        .footer-contact p { color: #ccc; line-height: 1.8; font-size: 0.95rem; margin-bottom: 0.3rem; }

        .footer-social {
            display: flex;
            justify-content: center;
            gap: 1.2rem;
            padding: 1.5rem 0;
            border-top: 1px solid #333;
            border-bottom: 1px solid #333;
            margin-bottom: 1.5rem;
        }

        .footer-social a {
            width: 48px; height: 48px;
            background: rgba(255,255,255,0.1);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            transition: all 0.3s;
            text-decoration: none;
        }

        .footer-social a svg { width: 22px; height: 22px; fill: white; }

        .footer-social a:hover {
            background: var(--red);
            transform: translateY(-4px);
            box-shadow: 0 6px 16px rgba(227,24,55,0.4);
        }

        .footer-bottom { text-align: center; color: #888; font-size: 0.9rem; }

        /* RESPONSIVE */
        @media (max-width: 768px) {
            nav { padding: 0 1rem; }
            .hero-content { grid-template-columns: 1fr; gap: 1.5rem; text-align: center; }
            .hero-text h1 { font-size: 2.8rem; }
            .price-tag { font-size: 1.5rem; padding: .8rem 1.5rem; }
            .hero-image { display: none; }

            .nav-links {
                display: none;
                position: absolute;
                top: 100%; left: 0; right: 0;
                background: white;
                flex-direction: column;
                padding: 1.5rem;
                box-shadow: 0 5px 20px rgba(0,0,0,0.1);
                z-index: 999;
            }
            .nav-links.active { display: flex; }
            .menu-toggle { display: flex; }

            .grid { grid-template-columns: 1fr 1fr; gap: 1rem; }
            .section-title { font-size: 2rem; }
            .logo { font-size: 1.6rem; }
            .logo span { font-size: 2rem; }

            .categories { padding: .8rem 1rem; }
            .cat-container { gap: .6rem; overflow-x: auto; padding-bottom: .3rem; flex-wrap: nowrap; }
            .cat-item { min-width: 75px; padding: .6rem .5rem; font-size: .75rem; }
            .cat-icon { font-size: 1.4rem; }

            .cart-modal {
                max-width: 100%; width: 100%;
                right: 0 !important; left: 0;
                top: auto; bottom: -100%;
                height: auto; max-height: 85vh;
                border-radius: 20px 20px 0 0;
                transition: bottom .3s ease;
            }
            .cart-modal.open { bottom: 0 !important; }

            .footer-content { grid-template-columns: 1fr; gap: 1.5rem; }

            /* Size modal */
            .size-modal { padding: 1.2rem .8rem; }
            .size-options { grid-template-columns: 1fr; gap: .7rem; }

            /* Payment modal */
            .pay-modal { width: 100%; max-width: 100%; border-radius: 20px 20px 0 0; max-height: 92vh; position: fixed; bottom: 0; top: auto; }
            .pay-overlay { align-items: flex-end; }
            .pay-methods { gap: .5rem; }
            .pay-method { padding: .7rem .5rem; }
            .pm-icon { font-size: 1.3rem; }
            .pm-name { font-size: .8rem; }
            .pm-desc { font-size: .68rem; }

            /* Login/register modal */
            .auth-modal { width: 95%; max-width: 100%; margin: 0 auto; }
        }
        @media (max-width: 480px) {
            .grid { grid-template-columns: 1fr; }
            .hero-text h1 { font-size: 2.2rem; }
            .nav-actions { gap: .4rem; }
            #navUserName { display: none; }
            .cart-btn { padding: .55rem .75rem; font-size: .85rem; }
            #logoutBtn { display: none !important; }
            #profileLink { display: none !important; }
        }

        *:focus-visible { outline: 3px solid var(--yellow); outline-offset: 2px; }

        /* ── PIZZA INFO MODAL ── */
        .pz-overlay {
            display:none; position:fixed; inset:0;
            background:rgba(0,0,0,0.65); backdrop-filter:blur(5px);
            z-index:4000; align-items:center; justify-content:center;
        }
        .pz-overlay.open { display:flex; }
        .pz-box {
            background:#fff; border-radius:24px; width:92%; max-width:540px;
            max-height:88vh; overflow:hidden; display:flex; flex-direction:column;
            box-shadow:0 30px 80px rgba(0,0,0,0.4);
            animation: pzIn .35s cubic-bezier(.34,1.56,.64,1);
        }
        @keyframes pzIn { from{transform:scale(.85);opacity:0} to{transform:scale(1);opacity:1} }
        .pz-img-wrap { position:relative; flex-shrink:0; }
        .pz-img { width:100%; height:210px; object-fit:cover; display:block; }
        .pz-close {
            position:absolute; top:10px; right:10px;
            background:rgba(0,0,0,.5); color:#fff; border:none;
            width:34px; height:34px; border-radius:50%; font-size:1.2rem;
            cursor:pointer; display:flex; align-items:center; justify-content:center;
        }
        .pz-body { padding:1.4rem; overflow-y:auto; flex:1; }
        .pz-header { display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:.5rem; }
        .pz-name { font-family:'Bebas Neue',sans-serif; font-size:1.9rem; color:#1E1E1E; }
        .pz-price { font-size:1.6rem; font-weight:900; color:#E31837; white-space:nowrap; }
        .pz-desc { color:#666; font-size:.9rem; line-height:1.7; margin-bottom:1rem; }
        .pz-order-btn {
            width:100%; background:#E31837; color:#fff; border:none;
            padding:.95rem; border-radius:12px; font-weight:800; font-size:1rem;
            cursor:pointer; margin-bottom:1.3rem; transition:all .25s;
        }
        .pz-order-btn:hover { background:#c01020; transform:translateY(-2px); }
        .pz-reviews-title {
            font-family:'Bebas Neue',sans-serif; font-size:1.3rem;
            color:#1E1E1E; margin-bottom:.9rem;
        }
        .pz-review-list { display:flex; flex-direction:column; gap:.8rem; margin-bottom:1.2rem; }
        .pz-review {
            background:#f9f9f9; border-radius:12px; padding:.9rem 1rem;
            border-left:3px solid #FFC72C;
        }
        .pz-review-top { display:flex; justify-content:space-between; margin-bottom:.3rem; }
        .pz-review-author { font-weight:800; font-size:.88rem; }
        .pz-review-stars { color:#ffc107; font-size:.88rem; }
        .pz-review-text { color:#555; font-size:.85rem; line-height:1.6; }
        .pz-review-date { color:#bbb; font-size:.75rem; margin-top:.25rem; }
        .pz-add-review { border-top:1px solid #eee; padding-top:1rem; }
        .pz-add-review h4 { font-weight:800; font-size:.9rem; margin-bottom:.7rem; }
        .pz-input {
            width:100%; border:2px solid #eee; border-radius:10px;
            padding:.65rem .9rem; font-family:'Poppins',sans-serif;
            font-size:.9rem; outline:none; margin-bottom:.6rem;
            transition:border-color .2s;
        }
        .pz-input:focus { border-color:#E31837; }
        .pz-stars { display:flex; gap:.25rem; margin-bottom:.6rem; }
        .pz-star { background:none; border:none; font-size:1.4rem; color:#ddd; cursor:pointer; transition:color .15s; }
        .pz-star.on { color:#ffc107; }
        .pz-textarea { height:75px; resize:none; }
        .pz-submit {
            background:#FFC72C; color:#1E1E1E; border:none;
            padding:.7rem 1.8rem; border-radius:10px; font-weight:800;
            font-size:.88rem; cursor:pointer; transition:all .2s;
        }
        .pz-submit:hover { background:#e6b000; transform:translateY(-1px); }


        /* ── EAU SIZE MODAL ── */
        .eau-overlay {
            display:none; position:fixed; inset:0;
            background:rgba(0,0,0,0.6); backdrop-filter:blur(4px);
            z-index:4100; align-items:center; justify-content:center;
        }
        .eau-overlay.open { display:flex; }
        .eau-box {
            background:#fff; border-radius:22px; width:88%; max-width:400px;
            overflow:hidden; box-shadow:0 25px 70px rgba(0,0,0,0.35);
            animation: pzIn .35s cubic-bezier(.34,1.56,.64,1);
        }
        .eau-header {
            background:linear-gradient(135deg,#0099cc,#007ab8);
            padding:1.6rem 1.5rem; color:#fff; text-align:center; position:relative;
        }
        .eau-header h3 { font-family:'Bebas Neue',sans-serif; font-size:1.8rem; letter-spacing:1px; }
        .eau-header p { font-size:.88rem; opacity:.85; margin-top:.2rem; }
        .eau-x {
            position:absolute; top:10px; right:12px;
            background:rgba(255,255,255,.25); border:none; color:#fff;
            width:32px; height:32px; border-radius:50%; font-size:1.2rem;
            cursor:pointer; display:flex; align-items:center; justify-content:center;
            transition:background .2s;
        }
        .eau-x:hover { background:rgba(255,255,255,.45); }
        .eau-body { padding:1.3rem; display:flex; flex-direction:column; gap:.9rem; }
        .eau-opt {
            display:flex; justify-content:space-between; align-items:center;
            padding:1.1rem 1.3rem; border:2px solid #eee; border-radius:14px;
            cursor:pointer; transition:all .22s;
        }
        .eau-opt:hover { border-color:#0099cc; background:#f0faff; transform:translateY(-2px); }
        .eau-opt-info h4 { font-size:1rem; font-weight:800; color:#1E1E1E; }
        .eau-opt-info p { font-size:.82rem; color:#999; margin-top:2px; }
        .eau-opt-price { font-size:1.4rem; font-weight:900; color:#0099cc; }

    </style>
</head>
<body>

    <header>
        <nav>
            <div class="logo">
                <span>🍕</span> PIZZA HOUSE
            </div>
            <div class="menu-toggle" id="menuToggle" aria-label="Toggle menu" role="button" tabindex="0">
                <span></span><span></span><span></span>
            </div>
            <ul class="nav-links" id="navLinks">
                <li><a href="#accueil">Accueil</a></li>
                <li><a href="#menu">Menu</a></li>
                <li><a href="#contact">Contact</a></li>
                <li class="mobile-user-li" id="mobileUserLi" style="display:<?php echo $sessionUser ? 'list-item' : 'none'; ?>">
                    <a href="client/profile.php" style="display:flex;align-items:center;gap:8px;text-decoration:none;">
                        <img id="navAvatarMobile" src="<?php echo $sessionPhoto ? htmlspecialchars($sessionPhoto) : ''; ?>" alt="avatar"
                            style="width:32px;height:32px;border-radius:50%;object-fit:cover;border:2px solid var(--red);<?php echo ($sessionUser && $sessionPhoto) ? '' : 'display:none;'; ?>">
                        <span style="font-weight:700;color:var(--red)"><?php echo $sessionUser ? htmlspecialchars($sessionUser) : ''; ?></span>
                    </a>
                </li>
                <li class="mobile-logout-li" id="mobileLogoutLi" style="display:<?php echo $sessionUser ? 'list-item' : 'none'; ?>">
                    <button id="logoutBtnMobile" style="background:none;border:2px solid var(--red);color:var(--red);padding:.5rem 1.2rem;border-radius:25px;font-family:'Poppins',sans-serif;font-weight:700;font-size:.9rem;cursor:pointer;width:100%">🚪 Déconnexion</button>
                </li>
            </ul>
            <div class="nav-actions">
                <a href="client/profile.php" id="profileLink" style="display:<?php echo $sessionUser ? 'inline-flex' : 'none'; ?>;align-items:center;gap:4px;text-decoration:none;cursor:pointer;">
                <?php if ($sessionUser && $sessionPhoto): ?>
                <img id="navAvatar" src="<?= htmlspecialchars($sessionPhoto) ?>" alt="avatar" style="width:30px;height:30px;border-radius:50%;object-fit:cover;border:2px solid var(--red)">
                <?php else: ?>
                <img id="navAvatar" src="" alt="avatar" style="width:30px;height:30px;border-radius:50%;object-fit:cover;border:2px solid var(--red);display:none;">
                <?php endif; ?>
                <span id="navUserName" style="font-weight:600;color:var(--red);"><?php echo $sessionUser ? htmlspecialchars($sessionUser) : ''; ?></span>
                </a>
                <button class="login-btn" id="loginBtn" aria-label="Se connecter" style="<?php echo $sessionUser ? 'display:none;' : ''; ?>">
                    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round">
                        <path d="M20 21v-2a4 4 0 0 0-4-4H8a4 4 0 0 0-4 4v2"/>
                        <circle cx="12" cy="7" r="4"/>
                    </svg>
                    Connexion
                </button>
                <button class="login-btn" id="logoutBtn" style="border-color:var(--red);color:var(--red);<?php echo $sessionUser ? '' : 'display:none;'; ?>" aria-label="Se déconnecter">D&eacute;connexion</button>
                <button class="cart-btn" id="cartBtn" aria-label="Ouvrir le panier">
                    🛒
                    <span class="cart-count" id="cartCount">0</span>
                </button>
            </div>
        </nav>
    </header>

    <section class="hero" id="accueil">
        <div class="hero-content">
            <div class="hero-text">
                <h1>MEGA PIZZA CAMPAIGN</h1>
                <div class="price-tag">À partir de 50 DH</div>
                <p>Profitez de nos offres incroyables ! Des pizzas délicieuses préparées avec passion. Commandez maintenant et savourez le meilleur de la cuisine italienne.</p>
                <a href="#menu" class="cta-btn">COMMANDER MAINTENANT</a>
            </div>
            <div class="hero-image">
                <svg class="hero-pizza" viewBox="0 0 400 400" aria-hidden="true">
                    <circle cx="200" cy="200" r="180" fill="#FFD68F"/>
                    <circle cx="200" cy="200" r="160" fill="#FFC04D"/>
                    <circle cx="130" cy="140" r="20" fill="#D2691E"/>
                    <circle cx="250" cy="130" r="18" fill="#8B4513"/>
                    <circle cx="170" cy="200" r="22" fill="#A0522D"/>
                    <circle cx="280" cy="210" r="19" fill="#D2691E"/>
                    <circle cx="150" cy="270" r="21" fill="#8B4513"/>
                    <circle cx="260" cy="280" r="20" fill="#A0522D"/>
                    <ellipse cx="190" cy="160" rx="15" ry="10" fill="#228B22" opacity="0.7"/>
                    <ellipse cx="230" cy="180" rx="17" ry="11" fill="#228B22" opacity="0.7"/>
                    <ellipse cx="210" cy="250" rx="16" ry="10" fill="#228B22" opacity="0.7"/>
                </svg>
            </div>
        </div>
    </section>

    <div class="categories">
        <div class="cat-container" role="tablist">
            <div class="cat-item active" data-category="all" role="tab" tabindex="0"><div class="cat-icon">🍽️</div><div>Tout</div></div>
            <div class="cat-item" data-category="pizza" role="tab" tabindex="0"><div class="cat-icon">🍕</div><div>Pizzas</div></div>
            <div class="cat-item" data-category="promotions" role="tab" tabindex="0"><div class="cat-icon">🎁</div><div>Promos</div></div>
            <div class="cat-item" data-category="boissons" role="tab" tabindex="0"><div class="cat-icon">🥤</div><div>Boissons</div></div>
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
                        <input type="password" id="loginPassword" placeholder="••••••••">
                    </div>
                </div>
                <div class="login-options">
                    <label class="remember-me"><input type="checkbox"> Se souvenir de moi</label>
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
                        <input type="password" id="regPassword" placeholder="••••••••">
                    </div>
                </div>
                <div class="input-group">
                    <label for="regTelephone">Téléphone</label>
                    <div class="input-wrapper">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M22 16.92v3a2 2 0 0 1-2.18 2 19.79 19.79 0 0 1-8.63-3.07A19.5 19.5 0 0 1 4.69 12 19.79 19.79 0 0 1 1.6 3.37 2 2 0 0 1 3.56 1h3a2 2 0 0 1 2 1.72c.127.96.361 1.903.7 2.81a2 2 0 0 1-.45 2.11L7.91 8.73a16 16 0 0 0 6.29 6.29l1.85-1.85a2 2 0 0 1 2.11-.45c.907.339 1.85.573 2.81.7A2 2 0 0 1 22 16.92z"/></svg>
                        <input type="tel" id="regTelephone" placeholder="0612345678">
                    </div>
                </div>
                <div class="input-group">
                    <label for="regAdresse">Adresse</label>
                    <div class="input-wrapper">
                        <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2"><path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0 1 18 0z"/><circle cx="12" cy="10" r="3"/></svg>
                        <input type="text" id="regAdresse" placeholder="Votre adresse complète">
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
                <span class="cart-total-label">Total:</span>
                <span class="cart-total-amount" id="cartTotal">0 DH</span>
            </div>
            <button class="checkout-btn" id="checkoutBtn" disabled>Passer la commande</button>
        </div>
    </div>

    <div class="toast-container" id="toastContainer" aria-live="polite"></div>
    <div class="loading" id="loading"><div class="spinner"></div></div>

    <!-- ── PAYMENT MODAL ── -->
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
                    <span class="cash-icon">🏠</span>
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

    <footer id="contact">
        <div class="footer-content">
            <div class="footer-brand">
                <h3>🍕 Pizza House</h3>
                <p>La meilleure pizzeria en ville. Des pizzas artisanales préparées avec passion depuis 1995.</p>
            </div>
            <div class="footer-contact">
                <h3>Contact</h3>
                <p>📍 123 Rue de la Pizza, Oujda</p>
                <p>📞 +212 6XX XXX XXX</p>
                <p>✉️ <a href="/cdn-cgi/l/email-protection" class="__cf_email__" data-cfemail="e2818d8c96838196a2928b9898838a8d979187cc8f83">[email&#160;protected]</a></p>
                <p>⏰ 11h00 - 23h00</p>
            </div>
        </div>
        <div class="footer-social">
            <a href="#" title="Facebook" aria-label="Facebook">
                <svg viewBox="0 0 24 24"><path d="M24 12.073c0-6.627-5.373-12-12-12s-12 5.373-12 12c0 5.99 4.388 10.954 10.125 11.854v-8.385H7.078v-3.47h3.047V9.43c0-3.007 1.792-4.669 4.533-4.669 1.312 0 2.686.235 2.686.235v2.953H15.83c-1.491 0-1.956.925-1.956 1.874v2.25h3.328l-.532 3.47h-2.796v8.385C19.612 23.027 24 18.062 24 12.073z"/></svg>
            </a>
            <a href="#" title="Instagram" aria-label="Instagram">
                <svg viewBox="0 0 24 24"><path d="M12 2.163c3.204 0 3.584.012 4.85.07 3.252.148 4.771 1.691 4.919 4.919.058 1.265.069 1.645.069 4.849 0 3.205-.012 3.584-.069 4.849-.149 3.225-1.664 4.771-4.919 4.919-1.266.058-1.644.07-4.85.07-3.204 0-3.584-.012-4.849-.07-3.26-.149-4.771-1.699-4.919-4.92-.058-1.265-.07-1.644-.07-4.849 0-3.204.013-3.583.07-4.849.149-3.227 1.664-4.771 4.919-4.919 1.266-.057 1.645-.069 4.849-.069zm0-2.163c-3.259 0-3.667.014-4.947.072-4.358.2-6.78 2.618-6.98 6.98-.059 1.281-.073 1.689-.073 4.948 0 3.259.014 3.668.072 4.948.2 4.358 2.618 6.78 6.98 6.98 1.281.058 1.689.072 4.948.072 3.259 0 3.668-.014 4.948-.072 4.354-.2 6.782-2.618 6.979-6.98.059-1.28.073-1.689.073-4.948 0-3.259-.014-3.667-.072-4.947-.196-4.354-2.617-6.78-6.979-6.98-1.281-.059-1.69-.073-4.949-.073zm0 5.838c-3.403 0-6.162 2.759-6.162 6.162s2.759 6.163 6.162 6.163 6.162-2.759 6.162-6.163c0-3.403-2.759-6.162-6.162-6.162zm0 10.162c-2.209 0-4-1.79-4-4 0-2.209 1.791-4 4-4s4 1.791 4 4c0 2.21-1.791 4-4 4zm6.406-11.845c-.796 0-1.441.645-1.441 1.44s.645 1.44 1.441 1.44c.795 0 1.439-.645 1.439-1.44s-.644-1.44-1.439-1.44z"/></svg>
            </a>
            <a href="#" title="WhatsApp" aria-label="WhatsApp">
                <svg viewBox="0 0 24 24"><path d="M17.472 14.382c-.297-.149-1.758-.867-2.03-.967-.273-.099-.471-.148-.67.15-.197.297-.767.966-.94 1.164-.173.199-.347.223-.644.075-.297-.15-1.255-.463-2.39-1.475-.883-.788-1.48-1.761-1.653-2.059-.173-.297-.018-.458.13-.606.134-.133.298-.347.446-.52.149-.174.198-.298.298-.497.099-.198.05-.371-.025-.52-.075-.149-.669-1.612-.916-2.207-.242-.579-.487-.5-.669-.51-.173-.008-.371-.01-.57-.01-.198 0-.52.074-.792.372-.272.297-1.04 1.016-1.04 2.479 0 1.462 1.065 2.875 1.213 3.074.149.198 2.096 3.2 5.077 4.487.709.306 1.262.489 1.694.625.712.227 1.36.195 1.871.118.571-.085 1.758-.719 2.006-1.413.248-.694.248-1.289.173-1.413-.074-.124-.272-.198-.57-.347m-5.421 7.403h-.004a9.87 9.87 0 01-5.031-1.378l-.361-.214-3.741.982.998-3.648-.235-.374a9.86 9.86 0 01-1.51-5.26c.001-5.45 4.436-9.884 9.888-9.884 2.64 0 5.122 1.03 6.988 2.898a9.825 9.825 0 012.893 6.994c-.003 5.45-4.437 9.884-9.885 9.884m8.413-18.297A11.815 11.815 0 0012.05 0C5.495 0 .16 5.335.157 11.892c0 2.096.547 4.142 1.588 5.945L.057 24l6.305-1.654a11.882 11.882 0 005.683 1.448h.005c6.554 0 11.89-5.335 11.893-11.893a11.821 11.821 0 00-3.48-8.413Z"/></svg>
            </a>
        </div>
        <div class="footer-bottom">
            <p>© 2024 Pizza House. Tous droits réservés. Fait avec ❤️</p>
        </div>
    </footer>

    <script data-cfasync="false" src="/cdn-cgi/scripts/5c5dd728/cloudflare-static/email-decode.min.js"></script><script>
        const pizzas = <?php echo json_encode($menuItems, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES); ?>;

        // CART MANAGER — session-backed via cart.php
        class CartManager {
            constructor() {
                this.items = [];
                this.attachEventListeners();
                this.fetchCart();
            }

            async fetchCart() {
                try {
                    const res  = await fetch('client/cart.php', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({action:'get'}) });
                    const data = await res.json();
                    if (data.ok) { this.items = data.cart; this.updateUI(); }
                } catch(e) {}
            }

            async addItem(pizza) {
                try {
                    const res  = await fetch('client/cart.php', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({action:'add', item: pizza}) });
                    const data = await res.json();
                    if (data.ok) { this.items = data.cart; this.updateUI(); this.showToast(`${pizza.name} ajoutée au panier!`, 'success'); }
                } catch(e) { this.showToast('Erreur réseau', 'error'); }
            }

            async updateQuantity(id, change) {
                try {
                    const res  = await fetch('client/cart.php', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({action:'update', id, change}) });
                    const data = await res.json();
                    if (data.ok) { this.items = data.cart; this.updateUI(); }
                } catch(e) {}
            }

            async removeItem(id) {
                try {
                    const res  = await fetch('client/cart.php', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({action:'remove', id}) });
                    const data = await res.json();
                    if (data.ok) { this.items = data.cart; this.updateUI(); this.showToast('Article retiré du panier', 'success'); }
                } catch(e) {}
            }

            getTotal() { return this.items.reduce((s, i) => s + (i.price * i.quantity), 0); }

            updateUI() {
                const cartCount  = document.getElementById('cartCount');
                const cartItems  = document.getElementById('cartItems');
                const cartTotal  = document.getElementById('cartTotal');
                const checkoutBtn = document.getElementById('checkoutBtn');
                const total = this.items.reduce((s, i) => s + i.quantity, 0);

                if (total > 0) { cartCount.textContent = total; cartCount.classList.add('show'); }
                else cartCount.classList.remove('show');

                if (this.items.length === 0) {
                    cartItems.innerHTML = `<div class="cart-empty"><div class="cart-empty-icon">🛒</div><p>Votre panier est vide</p></div>`;
                    checkoutBtn.disabled = true;
                } else {
                    cartItems.innerHTML = this.items.map(item => `
                        <div class="cart-item">
                            <div class="cart-item-info">
                                <h4>${item.name}</h4>
                                <div class="cart-item-price">${item.price} DH</div>
                                <div class="cart-item-controls">
                                    <button class="qty-btn" onclick="cart.updateQuantity(${item.id},-1)">-</button>
                                    <span class="qty-display">${item.quantity}</span>
                                    <button class="qty-btn" onclick="cart.updateQuantity(${item.id},1)">+</button>
                                    <button class="remove-item" onclick="cart.removeItem(${item.id})">Retirer</button>
                                </div>
                            </div>
                        </div>`).join('');
                    checkoutBtn.disabled = false;
                }

                cartTotal.textContent = `${this.getTotal()} DH`;
            }

            showToast(message, type = 'success') {
                const container = document.getElementById('toastContainer');
                const toast = document.createElement('div');
                toast.className = `toast ${type}`;
                toast.innerHTML = `<span class="toast-icon">${type === 'success' ? '✅' : '❌'}</span><span class="toast-message">${message}</span>`;
                container.appendChild(toast);
                setTimeout(() => { toast.style.animation = 'slideInToast 0.3s ease reverse'; setTimeout(() => toast.remove(), 300); }, 3000);
            }

            attachEventListeners() {
                document.getElementById('cartBtn').addEventListener('click', () => {
                    document.getElementById('cartModal').classList.add('open');
                    document.getElementById('cartOverlay').classList.add('show');
                });
                document.getElementById('closeCart').addEventListener('click', () => this.closeCart());
                document.getElementById('cartOverlay').addEventListener('click', () => this.closeCart());
                document.getElementById('checkoutBtn').addEventListener('click', () => this.checkout());
            }

            closeCart() {
                document.getElementById('cartModal').classList.remove('open');
                document.getElementById('cartOverlay').classList.remove('show');
            }

            checkout() {
                if (!this.items.length) return;
                if (!pzLoggedInUser) {
                    this.closeCart();
                    this.showToast('Connectez-vous pour passer la commande', 'error');
                    setTimeout(() => {
                        document.getElementById('loginModal').classList.add('open');
                        document.getElementById('loginModalOverlay').classList.add('show');
                    }, 400);
                    return;
                }
                // Open payment modal instead of placing order directly
                this.closeCart();
                document.getElementById('payTotalDisplay').textContent = this.getTotal() + ' DH';
                selectPayMethod('cash'); // reset to default
                document.getElementById('payOverlay').classList.add('show');
            }
        }

        const cart = new CartManager();

        function loadPizzas(category = 'all') {
            const grid = document.getElementById('pizzaGrid');
            const title = document.getElementById('menuTitle');
            const titles = { all:'Notre Menu', pizza:'Nos Pizzas', boissons:'Nos Boissons', promotions:'Nos Promotions' };
            title.textContent = titles[category] || 'Notre Menu';
            const items = category === 'all' ? pizzas : pizzas.filter(p => p.category === category);
            if (!items.length) { grid.innerHTML = '<p style="text-align:center;grid-column:1/-1;color:#999">Aucun produit</p>'; return; }
            grid.innerHTML = items.map(function(item) {
                var badge = item.badge ? '<div class="card-badge">'+item.badge+'</div>' : '';
                var oldPr = item.oldPrice ? '<span class="old-price">'+item.oldPrice+' DH</span>' : '';
                var cursor = item.category === 'pizza' ? 'cursor:pointer;' : '';
                var cardClick = item.category === 'pizza' ? 'data-pizza-id="'+item.id+'"' : '';
                return '<div class="card" style="'+cursor+'" '+cardClick+'>'
                    + badge
                    + '<div class="card-img"><img src="'+item.image+'" alt="'+item.name+'" loading="lazy"></div>'
                    + '<div class="card-body">'
                    + '<span class="card-category">'+item.categoryLabel+'</span>'
                    + '<h3 class="card-title">'+item.name+'</h3>'
                    + '<p class="card-desc">'+item.description+'</p>'
                    + '<div class="card-footer">'
                    + '<div class="price-container">'+oldPr+'<span class="price">'+item.price+' DH</span></div>'
                    + '<button class="add-btn" data-add-id="'+item.id+'">+</button>'
                    + '</div></div></div>';
            }).join('');
            
            // Event delegation for grid clicks
            grid.onclick = function(e) {
                var addBtn = e.target.closest('[data-add-id]');
                if (addBtn) {
                    e.stopPropagation();
                    var id = parseInt(addBtn.getAttribute('data-add-id'));
                    var item = pizzas.find(function(p){ return p.id === id; });
                    if (!item) return;
                    if (item.category === 'pizza') showSizeModal(id);
                    else if (item.id === 15) showEauModal();
                    else cart.addItem(item);
                    return;
                }
                var card = e.target.closest('[data-pizza-id]');
                if (card) {
                    var id = parseInt(card.getAttribute('data-pizza-id'));
                    showPizzaModal(id);
                }
            };
        }

        // Categories
        document.querySelectorAll('.cat-item').forEach(item => {
            item.addEventListener('click', function() {
                document.querySelectorAll('.cat-item').forEach(i => i.classList.remove('active'));
                this.classList.add('active');
                loadPizzas(this.getAttribute('data-category'));
            });
            item.addEventListener('keypress', e => { if (e.key === 'Enter' || e.key === ' ') { e.preventDefault(); item.click(); } });
        });

        // Smooth scroll
        document.querySelectorAll('a[href^="#"]').forEach(a => {
            a.addEventListener('click', e => {
                e.preventDefault();
                const t = document.querySelector(a.getAttribute('href'));
                if (t) t.scrollIntoView({ behavior: 'smooth' });
            });
        });

        // Mobile menu
        const menuToggle = document.getElementById('menuToggle');
        const navLinks = document.getElementById('navLinks');
        menuToggle.addEventListener('click', () => { menuToggle.classList.toggle('active'); navLinks.classList.toggle('active'); });
        navLinks.querySelectorAll('a').forEach(l => l.addEventListener('click', () => { menuToggle.classList.remove('active'); navLinks.classList.remove('active'); }));

        // Size Modal
        let selectedPizza = null;
        const sizeModal = document.getElementById('sizeModal');
        const sizeModalOverlay = document.getElementById('sizeModalOverlay');

        function showSizeModal(id) {
            selectedPizza = pizzas.find(p => p.id === id);
            if (!selectedPizza) return;
            const sizes = [
                { size:'Petite', diameter:'25cm', price:selectedPizza.price - 15, popular:false },
                { size:'Moyenne', diameter:'30cm', price:selectedPizza.price, popular:true },
                { size:'Grande', diameter:'40cm', price:selectedPizza.price + 20, popular:false }
            ];
            document.getElementById('sizeOptions').innerHTML = sizes.map(s => `
                <div class="size-option ${s.popular ? 'popular' : ''}" onclick="selectSize('${s.size}',${s.price})">
                    <div class="size-info"><h4>${s.size}</h4><p>${s.diameter} de diamètre</p></div>
                    <div class="size-price">${s.price} DH</div>
                </div>`).join('');
            sizeModal.classList.add('open');
            sizeModalOverlay.classList.add('show');
        }

        function selectSize(size, price) {
            if (!selectedPizza) return;
            cart.addItem({ ...selectedPizza, name:`${selectedPizza.name} - ${size}`, price, size });
            closeSizeModal();
        }

        function closeSizeModal() {
            sizeModal.classList.remove('open');
            sizeModalOverlay.classList.remove('show');
            selectedPizza = null;
        }

        document.getElementById('closeSizeModal').addEventListener('click', closeSizeModal);
        sizeModalOverlay.addEventListener('click', closeSizeModal);

        // Login Modal
        const loginModal = document.getElementById('loginModal');
        const loginModalOverlay = document.getElementById('loginModalOverlay');

        document.getElementById('loginBtn').addEventListener('click', () => {
            loginModal.classList.add('open');
            loginModalOverlay.classList.add('show');
        });

        document.getElementById('closeLoginModal').addEventListener('click', () => closeLoginModal());
        loginModalOverlay.addEventListener('click', () => closeLoginModal());

        function closeLoginModal() {
            loginModal.classList.remove('open');
            loginModalOverlay.classList.remove('show');
        }

        // ── Toggle login / register panels ────────────────────────────────
        document.getElementById('showRegisterBtn').addEventListener('click', () => {
            document.getElementById('loginPanel').classList.remove('active');
            document.getElementById('registerPanel').classList.add('active');
            document.querySelector('#loginModal h3').textContent = 'Créer un compte';
        });
        document.getElementById('showLoginBtn').addEventListener('click', () => {
            document.getElementById('registerPanel').classList.remove('active');
            document.getElementById('loginPanel').classList.add('active');
            document.querySelector('#loginModal h3').textContent = 'Connexion';
        });

        // ── Helpers ───────────────────────────────────────────────────────────
        function setLoggedIn(name, photo) {
            // Update name
            const userNameEl = document.getElementById('navUserName');
            userNameEl.textContent = name;
            // Update avatar
            const navAvatar = document.getElementById('navAvatar');
            if (navAvatar && photo) {
                navAvatar.src = photo;
                navAvatar.style.display = 'block';
            }
            // Show profile link
            const profileLink = document.getElementById('profileLink');
            if (profileLink) profileLink.style.display = 'inline-flex';
            document.getElementById('loginBtn').style.display = 'none';
            document.getElementById('logoutBtn').style.display = 'inline-flex';
            // Mobile nav items
            const mobileUserLi   = document.getElementById('mobileUserLi');
            const mobileLogoutLi = document.getElementById('mobileLogoutLi');
            if (mobileUserLi)   { mobileUserLi.querySelector('span').textContent = name; mobileUserLi.style.display = 'list-item'; }
            if (mobileLogoutLi) mobileLogoutLi.style.display = 'list-item';
            const navAvatarMobile = document.getElementById('navAvatarMobile');
            if (navAvatarMobile && photo) { navAvatarMobile.src = photo; navAvatarMobile.style.display = 'block'; }
            pzLoggedInUser = name;
            closeLoginModal();
            cart.showToast('Bienvenue, ' + name + '! 🎉', 'success');
        }

        // ── LOGIN ─────────────────────────────────────────────────────────────
        document.getElementById('loginSubmitBtn').addEventListener('click', async () => {
            const email = document.getElementById('loginEmail').value.trim();
            const pass  = document.getElementById('loginPassword').value;
            if (!email || !pass) { cart.showToast('Veuillez remplir tous les champs', 'error'); return; }
            const btn = document.getElementById('loginSubmitBtn');
            btn.textContent = 'Connexion...'; btn.disabled = true;
            try {
                const res  = await fetch('client/auth.php', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({action:'login', email, password:pass}) });
                const data = await res.json();
                if (data.ok) { setLoggedIn(data.name, data.photo); }
                else { cart.showToast(data.message, 'error'); }
            } catch(e) { cart.showToast('Erreur réseau', 'error'); }
            btn.textContent = 'Se connecter'; btn.disabled = false;
        });

        // ── REGISTER ──────────────────────────────────────────────────────────
        // Avatar preview
        document.getElementById('avatarPreview').addEventListener('click', () => document.getElementById('regPhoto').click());
        document.getElementById('regPhoto').addEventListener('change', function() {
            if (!this.files || !this.files[0]) return;
            const reader = new FileReader();
            reader.onload = e => {
                const img = document.getElementById('avatarPreviewImg');
                img.src = e.target.result;
                img.style.display = 'block';
                document.querySelector('#avatarPreview .avatar-placeholder').style.display = 'none';
            };
            reader.readAsDataURL(this.files[0]);
        });

        document.getElementById('registerSubmitBtn').addEventListener('click', async () => {
            const prenom    = document.getElementById('regPrenom').value.trim();
            const nom       = document.getElementById('regNom').value.trim();
            const email     = document.getElementById('regEmail').value.trim();
            const password  = document.getElementById('regPassword').value;
            const telephone = document.getElementById('regTelephone').value.trim();
            const adresse   = document.getElementById('regAdresse').value.trim();
            if (!prenom || !nom || !email || !password || !telephone || !adresse) { cart.showToast('Veuillez remplir tous les champs', 'error'); return; }
            const btn = document.getElementById('registerSubmitBtn');
            btn.textContent = 'Création...'; btn.disabled = true;
            try {
                const fd = new FormData();
                fd.append('action', 'register');
                fd.append('nom', nom); fd.append('prenom', prenom);
                fd.append('email', email); fd.append('password', password);
                fd.append('telephone', telephone); fd.append('adresse', adresse);
                const photoFile = document.getElementById('regPhoto').files[0];
                if (photoFile) fd.append('photo', photoFile);
                const res  = await fetch('client/auth.php', { method:'POST', body: fd });
                const data = await res.json();
                if (data.ok) { setLoggedIn(data.name, data.photo); }
                else { cart.showToast(data.message, 'error'); }
            } catch(e) { cart.showToast('Erreur réseau', 'error'); }
            btn.textContent = 'Créer mon compte'; btn.disabled = false;
        });

        // ── LOGOUT ────────────────────────────────────────────────────────────
        const logoutBtn = document.getElementById('logoutBtn');
        if (logoutBtn) {
            logoutBtn.addEventListener('click', async () => {
                await fetch('client/auth.php', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({action:'logout'}) });
                location.reload();
            });
        }
        const logoutBtnMobile = document.getElementById('logoutBtnMobile');
        if (logoutBtnMobile) {
            logoutBtnMobile.addEventListener('click', async () => {
                await fetch('client/auth.php', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({action:'logout'}) });
                location.reload();
            });
        }


        // ── PIZZA REVIEWS DATA ──
        var pzCurrentId = null;
        var pzSelectedStars = 0;
        var pzLoggedInUser = <?php echo $sessionUser ? json_encode($sessionUser) : 'null'; ?>;

        function showPizzaModal(id) {
            var pizza = pizzas.find(function(p){ return p.id === id; });
            if (!pizza) return;
            pzCurrentId = id;
            pzSelectedStars = 0;
            document.querySelectorAll('.pz-star').forEach(function(b){ b.classList.remove('on'); });
            document.getElementById('pzComment').value = '';

            document.getElementById('pzImg').src = pizza.image;
            document.getElementById('pzImg').alt = pizza.name;
            document.getElementById('pzName').textContent = pizza.name;
            document.getElementById('pzPrice').textContent = 'À partir de ' + pizza.price + ' DH';
            document.getElementById('pzDesc').textContent = pizza.description;
            document.getElementById('pzOrderBtn').onclick = function() { closePizzaModal(); showSizeModal(id); };

            document.getElementById('pzAddReviewForm').style.display = pzLoggedInUser ? 'block' : 'none';
            document.getElementById('pzLoginPrompt').style.display  = pzLoggedInUser ? 'none'  : 'block';

            renderPzReviews(id);
            document.getElementById('pzOverlay').classList.add('open');
        }

        function renderPzReviews(id) {
            var list = document.getElementById('pzReviewList');
            list.innerHTML = "<p style='color:#aaa;text-align:center;padding:1rem;font-size:.9rem'>Chargement...</p>";
            fetch('client/auth.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({action: 'get_avis', id_pizza: id})
            })
            .then(function(r){ return r.json(); })
            .then(function(data) {
                if (!data.ok || !data.reviews.length) {
                    list.innerHTML = "<p style='color:#aaa;text-align:center;padding:1rem;font-size:.9rem'>Aucun avis. Soyez le premier!</p>";
                    return;
                }
                list.innerHTML = data.reviews.map(function(r){
                    var stars = '';
                    for(var i=1;i<=5;i++) stars += i<=r.note ? '★' : '☆';
                    var d = new Date(r.date_avis);
                    var dateStr = d.toLocaleDateString('fr-FR', {day:'numeric', month:'long', year:'numeric'});
                    return '<div class="pz-review">'
                        + '<div class="pz-review-top"><span class="pz-review-author">👤 '+r.nom+'</span><span class="pz-review-stars">'+stars+'</span></div>'
                        + '<p class="pz-review-text">'+r.commentaire+'</p>'
                        + '<div class="pz-review-date">'+dateStr+'</div>'
                        + '</div>';
                }).join('');
            })
            .catch(function(){ list.innerHTML = "<p style='color:#aaa;text-align:center;padding:1rem'>Erreur de chargement</p>"; });
        }

        function closePizzaModal() {
            document.getElementById('pzOverlay').classList.remove('open');
            pzCurrentId = null;
        }

        // pz listeners moved below HTML

        // pz star/submit listeners moved below HTML


        // Init
        loadPizzas();
    </script>

    <!-- PIZZA INFO MODAL -->
    <div class="pz-overlay" id="pzOverlay">
      <div class="pz-box" id="pzBox">
        <div class="pz-img-wrap">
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
        // ── PIZZA MODAL LISTENERS (after HTML) ──
        document.getElementById('pzClose').addEventListener('click', function(e){
            e.stopPropagation();
            closePizzaModal();
        });
        document.getElementById('pzOverlay').addEventListener('click', function(e){
            if (e.target === this) closePizzaModal();
        });
        document.getElementById('pzStars').addEventListener('click', function(e){
            var btn = e.target.closest('.pz-star');
            if (!btn) return;
            pzSelectedStars = parseInt(btn.getAttribute('data-v'));
            document.querySelectorAll('.pz-star').forEach(function(b){
                b.classList.toggle('on', parseInt(b.getAttribute('data-v')) <= pzSelectedStars);
            });
        });
        document.getElementById('pzSubmit').addEventListener('click', function(){
            if (!pzLoggedInUser) { cart.showToast('Connectez-vous pour laisser un avis', 'error'); return; }
            var text = document.getElementById('pzComment').value.trim();
            if (!pzSelectedStars) { cart.showToast('Choisissez une note', 'error'); return; }
            if (!text)            { cart.showToast('Ecrivez un commentaire', 'error'); return; }
            fetch('client/auth.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({action: 'add_avis', id_pizza: pzCurrentId, note: pzSelectedStars, commentaire: text})
            })
            .then(function(r){ return r.json(); })
            .then(function(data) {
                if (data.ok) {
                    document.getElementById('pzComment').value = '';
                    document.querySelectorAll('.pz-star').forEach(function(b){ b.classList.remove('on'); });
                    pzSelectedStars = 0;
                    renderPzReviews(pzCurrentId);
                    cart.showToast('Avis publié! Merci 🙏', 'success');
                } else {
                    cart.showToast(data.message, 'error');
                }
            })
            .catch(function(){ cart.showToast('Erreur réseau', 'error'); });
        });
    </script>

    <script>
        var eauItem = null;

        function showEauModal() {
            document.getElementById('eauOverlay').classList.add('open');
        }
        function closeEauModal() {
            document.getElementById('eauOverlay').classList.remove('open');
        }

        document.getElementById('eauClose').addEventListener('click', function(e){
            e.stopPropagation();
            closeEauModal();
        });
        document.getElementById('eauOverlay').addEventListener('click', function(e){
            if (e.target === this) closeEauModal();
        });
        document.getElementById('eauOpt25').addEventListener('click', function(){
            cart.addItem({id:15, name:'Eau Minérale 25cl', price:5, category:'boissons', categoryLabel:'BOISSON', description:'Eau 25cl', image:'https://images.unsplash.com/photo-1616118132534-381148898bb4?w=600&q=80'});
            closeEauModal();
        });
        document.getElementById('eauOpt1L').addEventListener('click', function(){
            cart.addItem({id:151, name:'Eau Minérale 1L', price:13, category:'boissons', categoryLabel:'BOISSON', description:'Eau 1L', image:'https://images.unsplash.com/photo-1616118132534-381148898bb4?w=600&q=80'});
            closeEauModal();
        });

        // ── PAYMENT MODAL ─────────────────────────────────────────────────────
        let currentPayMethod = 'cash';

        function selectPayMethod(method) {
            currentPayMethod = method;
            ['cash','carte','paypal'].forEach(m => {
                document.getElementById('pm-' + m).classList.toggle('selected', m === method);
                document.getElementById('panel-' + m).classList.toggle('active', m === method);
            });
            // Clear errors on switch
            document.getElementById('cardError').style.display = 'none';
            document.getElementById('ppError').style.display   = 'none';
        }

        function closePayModal() {
            document.getElementById('payOverlay').classList.remove('show');
        }
        // Click outside to close
        document.getElementById('payOverlay').addEventListener('click', function(e) {
            if (e.target === this) closePayModal();
        });

        function formatCardNumber(inp) {
            let v = inp.value.replace(/\D/g,'').substring(0,16);
            inp.value = v.replace(/(.{4})/g,'$1 ').trim();
        }
        function formatExpiry(inp) {
            let v = inp.value.replace(/\D/g,'');
            if (v.length >= 2) v = v.substring(0,2) + '/' + v.substring(2,4);
            inp.value = v;
        }
        function luhn(num) {
            let s=0,d=false;
            for (let i=num.length-1;i>=0;i--) {
                let n=parseInt(num[i]);
                if (d && (n*=2)>9) n-=9;
                s+=n; d=!d;
            }
            return s%10===0;
        }

        function submitPayment() {
            // Validate based on method
            if (currentPayMethod === 'carte') {
                const errEl  = document.getElementById('cardError');
                const num    = document.getElementById('cardNumber').value.replace(/\s/g,'');
                const name   = document.getElementById('cardName').value.trim();
                const expiry = document.getElementById('cardExpiry').value.trim();
                const cvv    = document.getElementById('cardCvv').value.trim();
                errEl.style.display = 'none';
                if (num.length < 16 || !luhn(num))   { errEl.textContent = 'Numéro de carte invalide.'; errEl.style.display='block'; return; }
                if (!name)                            { errEl.textContent = 'Veuillez entrer le nom sur la carte.'; errEl.style.display='block'; return; }
                if (!/^\d{2}\/\d{2}$/.test(expiry))  { errEl.textContent = 'Date d\'expiration invalide (MM/AA).'; errEl.style.display='block'; return; }
                if (cvv.length < 3)                   { errEl.textContent = 'CVV invalide.'; errEl.style.display='block'; return; }
            }
            if (currentPayMethod === 'paypal') {
                const errEl = document.getElementById('ppError');
                const email = document.getElementById('ppEmail').value.trim();
                const pass  = document.getElementById('ppPass').value;
                errEl.style.display = 'none';
                if (!email || !email.includes('@')) { errEl.textContent = 'Adresse email PayPal invalide.'; errEl.style.display='block'; return; }
                if (pass.length < 4)                { errEl.textContent = 'Mot de passe trop court.'; errEl.style.display='block'; return; }
            }

            // Place order
            const btn = document.querySelector('#panel-' + currentPayMethod + ' .pay-confirm-btn') ||
                        document.querySelector('.pay-confirm-btn');
            if (btn) { btn.disabled = true; btn.textContent = 'Traitement...'; }
            const loading = document.getElementById('loading');
            loading.classList.add('show');

            fetch('client/profile.php?action=checkout', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({ methode: currentPayMethod })
            })
            .then(r => r.json())
            .then(data => {
                if (data.ok) {
                    closePayModal();
                    cart.items = [];
                    cart.updateUI();
                    const labels = { cash:'💵 Paiement à la livraison', carte:'💳 Paiement par carte', paypal:'🅿️ Paiement PayPal' };
                    cart.showToast('✅ Commande #' + data.id_commande + ' confirmée! ' + labels[data.methode] + ' • Livraison dans ~3 min 🛵', 'success');
                } else {
                    cart.showToast('❌ ' + (data.error || 'Erreur'), 'error');
                }
            })
            .catch(() => cart.showToast('❌ Erreur réseau, réessayez.', 'error'))
            .finally(() => {
                loading.classList.remove('show');
                if (btn) { btn.disabled = false; btn.textContent = btn.textContent.replace('Traitement...', btn.id === 'payConfirmBtn' ? '✅ Confirmer la commande' : btn.textContent); }
            });
        }
    </script>

</body>
</html>
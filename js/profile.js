    // Show/hide password
    function togglePw(id, btn) {
        const inp = document.getElementById(id);
        if (inp.type === 'password') { inp.type = 'text'; btn.textContent = '🙈'; }
        else { inp.type = 'password'; btn.textContent = '👁'; }
    }

    // Toggle history section
    function toggleHistory() {
        const btn  = document.getElementById('historyToggleBtn');
        const body = document.getElementById('historyBody');
        btn.classList.toggle('open');
        body.classList.toggle('open');
    }

    // Cancel order
    function cancelOrder(btn, orderId) {
        if (!confirm('Annuler la commande #' + orderId + ' ?')) return;
        btn.disabled = true;
        btn.textContent = '...';
        fetch('profile.php?action=cancel_order', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ id_commande: orderId })
        })
        .then(r => r.json())
        .then(data => {
            if (data.ok) {
                // Update the pill and remove the cancel button without a full reload
                const card = btn.closest('.order-card');
                const pill = card.querySelector('.order-status-pill');
                pill.style.background = '#ef4444';
                pill.textContent = '❌ Annulée';
                btn.remove();
            } else {
                alert(data.error || 'Impossible d\'annuler cette commande.');
                btn.disabled = false;
                btn.textContent = '✕ Annuler';
            }
        })
        .catch(() => {
            alert('Erreur réseau.');
            btn.disabled = false;
            btn.textContent = '✕ Annuler';
        });
    }

    // Reorder - add items from past order to cart
    function reorderOrder(orderId) {
        if (!confirm('Ajouter les articles de cette commande au panier ?')) return;
        
        fetch('cart.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({ action: 'reorder', id_commande: orderId })
        })
        .then(r => r.json())
        .then(data => {
            if (data.ok) {
                alert('✅ Articles ajoutés au panier ! Redirection vers la page d\'accueil...');
                window.location.href = '../index.php#menu';
            } else {
                alert(data.error || 'Erreur lors de la recommande.');
            }
        })
        .catch(() => {
            alert('Erreur réseau.');
        });
    }

    // Profile photo preview
    document.getElementById('profilePhotoInput').addEventListener('change', function() {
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

    // ── Header buttons (shared header on profile page) ──
    const cartBtn = document.getElementById('cartBtn');
    if (cartBtn) cartBtn.addEventListener('click', () => { window.location.href = '../index.php'; });

    const logoutBtn = document.getElementById('logoutBtn');
    if (logoutBtn) {
        logoutBtn.addEventListener('click', async () => {
            await fetch('../client/auth.php', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({action:'logout'}) });
            window.location.href = '../index.php';
        });
    }
    const logoutBtnMobile = document.getElementById('logoutBtnMobile');
    if (logoutBtnMobile) {
        logoutBtnMobile.addEventListener('click', async () => {
            await fetch('../client/auth.php', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({action:'logout'}) });
            window.location.href = '../index.php';
        });
    }
    const loginBtn = document.getElementById('loginBtn');
    if (loginBtn) loginBtn.addEventListener('click', () => { window.location.href = '../index.php'; });

    // Mobile menu toggle
    const menuToggle = document.getElementById('menuToggle');
    const navLinks   = document.getElementById('navLinks');
    if (menuToggle && navLinks) {
        menuToggle.addEventListener('click', () => { menuToggle.classList.toggle('active'); navLinks.classList.toggle('active'); });
        navLinks.querySelectorAll('a').forEach(l => l.addEventListener('click', () => { menuToggle.classList.remove('active'); navLinks.classList.remove('active'); }));
    }

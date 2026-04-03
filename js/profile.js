    // Show/hide password
    const _eyeOpen  = `<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>`;
    const _eyeClose = `<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>`;
    function togglePw(id, btn) {
        const inp = document.getElementById(id);
        const reveal = inp.type === 'password';
        inp.type = reveal ? 'text' : 'password';
        btn.innerHTML = reveal ? _eyeClose : _eyeOpen;
    }

    // Custom toast notification
    function showProfileToast(message, type = 'error') {
        const container = document.getElementById('profileToastContainer');
        const toast = document.createElement('div');
        toast.className = `profile-toast ${type}`;
        toast.innerHTML = `<span class="profile-toast-icon">${type === 'success' ? '✅' : '❌'}</span><span class="profile-toast-message">${message}</span>`;
        container.appendChild(toast);
        setTimeout(() => {
            toast.style.animation = 'profileSlideInToast 0.3s ease reverse';
            setTimeout(() => toast.remove(), 300);
        }, 8000);
    }

    // Profile update form — full AJAX submit
    const profileUpdateForm = document.getElementById('profileUpdateForm');
    if (profileUpdateForm) {
        profileUpdateForm.addEventListener('submit', async function(e) {
            e.preventDefault();
            const tel = document.getElementById('profileTelephone').value.trim();
            if (!tel) return showProfileToast('Le numéro de téléphone est obligatoire');
            if (!/^\d{10}$/.test(tel)) return showProfileToast('Le numéro de téléphone doit contenir exactement 10 chiffres');
            const btn = profileUpdateForm.querySelector('button[type="submit"]');
            const orig = btn.textContent;
            btn.disabled = true; btn.textContent = '⏳ Enregistrement...';
            try {
                const fd = new FormData(profileUpdateForm);
                const r  = await fetch('profile.php?action=update_profile', { method: 'POST', body: fd });
                const d  = await r.json();
                if (d.ok) {
                    showProfileToast('✅ Profil mis à jour avec succès!', 'success');
                    if (d.photo) {
                        const avatar = document.querySelector('.profile-avatar');
                        if (avatar) { avatar.src = '../' + d.photo + '?' + Date.now(); avatar.style.display = 'block'; }
                        const previewImg = document.getElementById('formAvatarImg');
                        if (previewImg) { previewImg.src = '../' + d.photo + '?' + Date.now(); previewImg.style.display = 'block'; }
                        const ph = document.querySelector('#formAvatarPreview span');
                        if (ph) ph.style.display = 'none';
                    }
                    if (d.name) {
                        const nameEl = document.querySelector('.profile-name');
                        if (nameEl) nameEl.textContent = d.name;
                    }
                } else {
                    showProfileToast('❌ ' + (d.error || 'Erreur lors de la mise à jour'));
                }
            } catch { showProfileToast('❌ Erreur réseau'); }
            btn.disabled = false; btn.textContent = orig;
        });
    }

    // Password change form — full AJAX submit
    const pwChangeForm = document.getElementById('pwChangeForm');
    if (pwChangeForm) {
        pwChangeForm.addEventListener('submit', async function(e) {
            e.preventDefault();
            const btn       = pwChangeForm.querySelector('button[type="submit"]');
            const orig      = btn.textContent;
            const currentPw = pwChangeForm.querySelector('input[name="current_password"]').value;
            const newPw     = pwChangeForm.querySelector('input[name="new_password"]').value;
            const confirmPw = pwChangeForm.querySelector('input[name="confirm_password"]').value;
            btn.disabled = true; btn.textContent = '⏳ Modification...';
            try {
                const r = await fetch('profile.php?action=change_password', {
                    method: 'POST',
                    headers: {'Content-Type': 'application/json'},
                    body: JSON.stringify({current_password: currentPw, new_password: newPw, confirm_password: confirmPw})
                });
                const d = await r.json();
                if (d.ok) { showProfileToast('✅ Mot de passe modifié avec succès!', 'success'); pwChangeForm.reset(); }
                else { showProfileToast('❌ ' + d.error); }
            } catch { showProfileToast('❌ Erreur réseau'); }
            btn.disabled = false; btn.textContent = orig;
        });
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

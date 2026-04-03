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

// ── AJAX: livreur login form ───────────────────────────────────────────────────
const livreurLoginForm = document.getElementById('livreurLoginForm');
if (livreurLoginForm) {
    livreurLoginForm.addEventListener('submit', async e => {
        e.preventDefault();
        const btn   = livreurLoginForm.querySelector('button[type="submit"]');
        const email = livreurLoginForm.querySelector('input[name="email"]').value;
        const pass  = livreurLoginForm.querySelector('input[name="password"]').value;
        btn.disabled = true; btn.textContent = 'Connexion...';
        try {
            const r = await fetch('index.php?action=login', {
                method: 'POST',
                headers: {'Content-Type': 'application/json'},
                body: JSON.stringify({email, password: pass})
            });
            const d = await r.json();
            if (d.ok) {
                window.location.reload();
            } else {
                let err = livreurLoginForm.querySelector('.lf-error');
                if (!err) {
                    err = document.createElement('div');
                    err.className = 'lf-error';
                    livreurLoginForm.prepend(err);
                }
                err.textContent = d.error;
                btn.disabled = false; btn.textContent = 'Se connecter';
            }
        } catch { btn.disabled = false; btn.textContent = 'Se connecter'; }
    });
}


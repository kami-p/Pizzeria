    // Update order status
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
        ['tab-pizza','tab-boisson'].forEach(t => {
            document.getElementById(t).style.display = t === tabId ? '' : 'none';
        });
    }

    // Create livreur
    function createLivreur() {
        const email = document.getElementById('lvEmail').value.trim();
        const pass  = document.getElementById('lvPass').value.trim();
        const zone  = document.getElementById('lvZone').value.trim();
        const errEl = document.getElementById('lvError');
        const btn   = document.getElementById('lvCreateBtn');
        errEl.style.display = 'none';
        if (!email || !pass) { errEl.textContent = 'Email et mot de passe sont requis.'; errEl.style.display = 'block'; return; }
        btn.disabled = true; btn.textContent = '...';
        fetch('index.php?action=create_livreur', {
            method: 'POST', headers: {'Content-Type':'application/json'},
            body: JSON.stringify({ email, password: pass, zone })
        })
        .then(r => r.json())
        .then(d => {
            if (d.ok) {
                // Add row to table
                const tbody = document.querySelector('#livreursTable') || null;
                if (tbody) {
                    const today = new Date().toLocaleDateString('fr-FR');
                    const tr = document.createElement('tr');
                    tr.id = 'lv-' + d.id;
                    tr.innerHTML = `<td style="color:#aaa">${d.id}</td><td style="font-weight:600">${email}</td><td>${zone||'—'}</td><td style="text-align:center"><span style="background:#f0f0f0;padding:.2rem .6rem;border-radius:20px;font-size:.78rem;font-weight:700">0</span></td><td style="font-size:.78rem;color:#aaa">${today}</td><td><button class="icon-btn del-btn" onclick="deleteLivreur(${d.id},this)" title="Supprimer">🗑️</button></td>`;
                    tbody.querySelector('tbody')?.appendChild(tr) || tbody.appendChild(tr);
                }
                document.getElementById('lvEmail').value = '';
                document.getElementById('lvPass').value  = '';
                document.getElementById('lvZone').value  = '';
            } else {
                errEl.textContent = d.error || 'Erreur.'; errEl.style.display = 'block';
            }
            btn.disabled = false; btn.textContent = 'Créer';
        })
        .catch(() => { errEl.textContent = 'Erreur réseau.'; errEl.style.display = 'block'; btn.disabled = false; btn.textContent = 'Créer'; });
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
            if (d.ok) { document.getElementById('avis-'+id)?.remove(); }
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

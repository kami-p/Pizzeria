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
                setTimeout(() => { toast.style.animation = 'slideInToast 0.3s ease reverse'; setTimeout(() => toast.remove(), 300); }, 8000);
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
                this.closeCart();
                const loading = document.getElementById('loading');
                if (loading) loading.classList.add('show');
                fetch('client/profile.php?action=checkout', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ methode: 'cash' })
                })
                .then(r => r.json())
                .then(data => {
                    if (data.ok) {
                        this.items = [];
                        this.updateUI();
                        this.showToast('✅ Commande #' + data.id_commande + ' confirmée! 💵 Paiement à la livraison', 'success');
                    } else {
                        this.showToast('❌ ' + (data.error || 'Erreur'), 'error');
                    }
                })
                .catch(() => this.showToast('❌ Erreur réseau, réessayez.', 'error'))
                .finally(() => { if (loading) loading.classList.remove('show'); });
            }
        }

        const cart = new CartManager();

        function loadPizzas(category = 'all') {
            const grid = document.getElementById('pizzaGrid');
            const title = document.getElementById('menuTitle');
            const titles = { all:'Notre Menu', pizza:'Nos Pizzas', boissons:'Nos Boissons', promotions:'Nos Promotions' };
            title.textContent = titles[category] || 'Notre Menu';

            // Promos tab  → only discounted pizzas (badge set by server)
            // Pizzas tab  → only pizzas WITHOUT a discount
            // All tab     → everything
            const items = category === 'all'
                ? pizzas
                : category === 'promotions'
                    ? pizzas.filter(p => p.category === 'pizza' && p.badge)
                    : category === 'pizza'
                        ? pizzas.filter(p => p.category === 'pizza' && !p.badge)
                        : pizzas.filter(p => p.category === category);
            if (!items.length) { grid.innerHTML = '<p style="text-align:center;grid-column:1/-1;color:#999">Aucun produit</p>'; return; }
            grid.innerHTML = items.map(function(item) {
                var oldPr = item.oldPrice ? '<span class="old-price">'+item.oldPrice+' DH</span>' : '';
                var cursor = item.category === 'pizza' ? 'cursor:pointer;' : '';
                var cardClick = item.category === 'pizza' ? 'data-pizza-id="'+item.id+'"' : '';
                
                // Build image carousel HTML
                var imgHtml = '';
                if (item.image2 && item.image3) {
                    // Multiple images - create carousel
                    imgHtml = '<div class="card-carousel">'
                        + '<div class="card-carousel-images">'
                        + '<img src="'+item.image+'" alt="'+item.name+'" loading="lazy" class="carousel-img active">'
                        + '<img src="'+item.image2+'" alt="'+item.name+'" loading="lazy" class="carousel-img">'
                        + '<img src="'+item.image3+'" alt="'+item.name+'" loading="lazy" class="carousel-img">'
                        + '</div>'
                        + '<div class="carousel-dots">'
                        + '<span class="dot active" data-index="0"></span>'
                        + '<span class="dot" data-index="1"></span>'
                        + '<span class="dot" data-index="2"></span>'
                        + '</div></div>';
                } else {
                    // Single image
                    imgHtml = '<img src="'+item.image+'" alt="'+item.name+'" loading="lazy">';
                }
                
                return '<div class="card" style="'+cursor+'" '+cardClick+'>'
                    + '<div class="card-img">'+imgHtml+'</div>'
                    + '<div class="card-body">'
                    + '<h3 class="card-title">'+item.name+'</h3>'
                    + (item.category !== 'boissons' ? '<p class="card-desc">'+item.description+'</p>' : '')
                    + '<div class="card-footer">'
                    + '<div class="price-container">'+oldPr+'<span class="price">'+item.price+' DH</span></div>'
                    + '<button class="add-btn" data-add-id="'+item.id+'">+</button>'
                    + '</div></div></div>';
            }).join('');
            
            // Initialize carousels
            initCarousels();
            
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

        // ── CAROUSEL INITIALIZATION ──────────────────────────────────────────
        function initCarousels() {
            const carousels = document.querySelectorAll('.card-carousel');
            carousels.forEach(carousel => {
                let currentIndex = 0;
                const images = carousel.querySelectorAll('.carousel-img');
                const dots = carousel.querySelectorAll('.dot');
                let autoPlayInterval;

                function showImage(index) {
                    images.forEach(img => img.classList.remove('active'));
                    dots.forEach(dot => dot.classList.remove('active'));
                    images[index].classList.add('active');
                    dots[index].classList.add('active');
                    currentIndex = index;
                }

                function nextImage() {
                    let next = (currentIndex + 1) % images.length;
                    showImage(next);
                }

                // Dot navigation
                dots.forEach(dot => {
                    dot.addEventListener('click', (e) => {
                        e.stopPropagation(); // Prevent opening pizza modal
                        const index = parseInt(dot.getAttribute('data-index'));
                        showImage(index);
                        resetAutoPlay();
                    });
                });

                // Auto-play
                function startAutoPlay() {
                    autoPlayInterval = setInterval(nextImage, 3000);
                }

                function stopAutoPlay() {
                    clearInterval(autoPlayInterval);
                }

                function resetAutoPlay() {
                    stopAutoPlay();
                    startAutoPlay();
                }

                // Start auto-play
                startAutoPlay();

                // Pause on hover
                carousel.addEventListener('mouseenter', stopAutoPlay);
                carousel.addEventListener('mouseleave', startAutoPlay);
            });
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
        if (menuToggle && navLinks) {
            menuToggle.addEventListener('click', () => { menuToggle.classList.toggle('active'); navLinks.classList.toggle('active'); });
            navLinks.querySelectorAll('a').forEach(l => l.addEventListener('click', () => { menuToggle.classList.remove('active'); navLinks.classList.remove('active'); }));
        }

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
                const fallback = document.getElementById('navAvatarFallback');
                if (fallback) fallback.style.display = 'none';
            }
            // Show profile dropdown
            const navProfileWrap = document.getElementById('navProfileWrap');
            if (navProfileWrap) navProfileWrap.style.display = 'flex';
            document.getElementById('loginBtn').style.display = 'none';
            document.getElementById('logoutBtn').style.display = 'none';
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
            const prenom          = document.getElementById('regPrenom').value.trim();
            const nom             = document.getElementById('regNom').value.trim();
            const email           = document.getElementById('regEmail').value.trim();
            const password        = document.getElementById('regPassword').value;
            const confirmPassword = document.getElementById('regConfirmPassword').value;
            const telephone       = document.getElementById('regTelephone').value.trim();
            const adresse         = document.getElementById('regAdresse').value.trim();
            if (!prenom || !nom || !email || !password || !confirmPassword || !telephone || !adresse) { cart.showToast('Veuillez remplir tous les champs', 'error'); return; }
            if (!/^\d{10}$/.test(telephone)) { cart.showToast('Le numéro de téléphone doit contenir exactement 10 chiffres', 'error'); return; }
            if (password !== confirmPassword) { cart.showToast('Les mots de passe ne correspondent pas', 'error'); return; }
            if (password.length < 6) { cart.showToast('Le mot de passe doit contenir au moins 6 caractères', 'error'); return; }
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
        const dropdownLogoutBtn = document.getElementById('dropdownLogoutBtn');
        if (dropdownLogoutBtn) {
            dropdownLogoutBtn.addEventListener('click', async () => {
                // Check if livreur session exists
                if (window.location.pathname.includes('/livreur/')) {
                    window.location.href = 'index.php?logout=1';
                } else {
                    await fetch('client/auth.php', { method:'POST', headers:{'Content-Type':'application/json'}, body: JSON.stringify({action:'logout'}) });
                    location.reload();
                }
            });
        }


        // ── PIZZA REVIEWS DATA ──
        var pzCurrentId = null;
        var pzSelectedStars = 0;

        function showPizzaModal(id) {
            var pizza = pizzas.find(function(p){ return p.id === id; });
            if (!pizza) return;
            pzCurrentId = id;
            pzSelectedStars = 0;
            document.querySelectorAll('.pz-star').forEach(function(b){ b.classList.remove('on'); });
            document.getElementById('pzComment').value = '';

            // Setup carousel for modal if multiple images exist
            const imgWrap = document.getElementById('pzImgWrap');
            const closeBtn = document.getElementById('pzClose');
            
            if (pizza.image2 && pizza.image3) {
                // Multiple images - create carousel
                imgWrap.innerHTML = '<div class="pz-carousel">'
                    + '<div class="pz-carousel-images">'
                    + '<img class="pz-img pz-carousel-img active" src="'+pizza.image+'" alt="'+pizza.name+'">'
                    + '<img class="pz-img pz-carousel-img" src="'+pizza.image2+'" alt="'+pizza.name+'">'
                    + '<img class="pz-img pz-carousel-img" src="'+pizza.image3+'" alt="'+pizza.name+'">'
                    + '</div>'
                    + '<button class="pz-carousel-prev">&#10094;</button>'
                    + '<button class="pz-carousel-next">&#10095;</button>'
                    + '<div class="pz-carousel-dots">'
                    + '<span class="pz-dot active" data-index="0"></span>'
                    + '<span class="pz-dot" data-index="1"></span>'
                    + '<span class="pz-dot" data-index="2"></span>'
                    + '</div></div>';
                imgWrap.appendChild(closeBtn);
                
                // Initialize modal carousel
                let currentIdx = 0;
                const imgs = imgWrap.querySelectorAll('.pz-carousel-img');
                const dots = imgWrap.querySelectorAll('.pz-dot');
                const prevBtn = imgWrap.querySelector('.pz-carousel-prev');
                const nextBtn = imgWrap.querySelector('.pz-carousel-next');
                let autoPlay;
                
                function showImg(idx) {
                    imgs.forEach(i => i.classList.remove('active'));
                    dots.forEach(d => d.classList.remove('active'));
                    imgs[idx].classList.add('active');
                    dots[idx].classList.add('active');
                    currentIdx = idx;
                }
                
                function nextImg() {
                    showImg((currentIdx + 1) % imgs.length);
                }
                
                function prevImg() {
                    showImg((currentIdx - 1 + imgs.length) % imgs.length);
                }
                
                function startAutoPlay() {
                    autoPlay = setInterval(nextImg, 3000);
                }
                
                function stopAutoPlay() {
                    clearInterval(autoPlay);
                }
                
                nextBtn.addEventListener('click', function(e) {
                    e.stopPropagation();
                    nextImg();
                    stopAutoPlay();
                    startAutoPlay();
                });
                
                prevBtn.addEventListener('click', function(e) {
                    e.stopPropagation();
                    prevImg();
                    stopAutoPlay();
                    startAutoPlay();
                });
                
                dots.forEach(dot => {
                    dot.addEventListener('click', function(e) {
                        e.stopPropagation();
                        showImg(parseInt(this.getAttribute('data-index')));
                        stopAutoPlay();
                        startAutoPlay();
                    });
                });
                
                imgWrap.addEventListener('mouseenter', stopAutoPlay);
                imgWrap.addEventListener('mouseleave', startAutoPlay);
                startAutoPlay();
            } else {
                // Single image
                imgWrap.innerHTML = '<img class="pz-img" src="'+pizza.image+'" alt="'+pizza.name+'">';
                imgWrap.appendChild(closeBtn);
            }

            document.getElementById('pzName').textContent = pizza.name;
            document.getElementById('pzPrice').textContent = 'À partir de ' + (pizza.price - 15) + ' DH';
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
                function buildReviewHTML(r) {
                    var stars = '';
                    for(var i=1;i<=5;i++) stars += i<=r.note ? '\u2605' : '\u2606';
                    var d = new Date(r.date_avis);
                    var dateStr = d.toLocaleDateString('fr-FR', {day:'numeric', month:'long', year:'numeric'});
                    return '<div class="pz-review">'
                        + '<div class="pz-review-top"><span class="pz-review-author">\u{1F464} '+r.nom+'</span><span class="pz-review-stars">'+stars+'</span></div>'
                        + '<p class="pz-review-text">'+r.commentaire+'</p>'
                        + '<div class="pz-review-date">'+dateStr+'</div>'
                        + '</div>';
                }

                var reviews = data.reviews;
                var top3    = reviews.slice(0, 3);
                var rest    = reviews.slice(3);

                list.innerHTML = top3.map(buildReviewHTML).join('');

                if (rest.length > 0) {
                    var moreBtn = document.createElement('button');
                    moreBtn.className = 'pz-see-more-btn';
                    moreBtn.textContent = 'Voir plus (' + rest.length + ' avis)';
                    moreBtn.addEventListener('click', function() {
                        var extra = document.createElement('div');
                        extra.innerHTML = rest.map(buildReviewHTML).join('');
                        list.insertBefore(extra, moreBtn);
                        moreBtn.remove();
                    });
                    list.appendChild(moreBtn);
                }
            })
            .catch(function(){ list.innerHTML = "<p style='color:#aaa;text-align:center;padding:1rem'>Erreur de chargement</p>"; });
        }

        function closePizzaModal() {
            document.getElementById('pzOverlay').classList.remove('open');
            pzCurrentId = null;
        }

        // Init
        loadPizzas();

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

        // ── EAU MODAL ──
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
            cart.addItem({id:15, name:'Eau Minérale 25cl', price:5, category:'boissons', categoryLabel:'BOISSON', description:'Eau 25cl', image:'uploads/boissons/eau.png'});
            closeEauModal();
        });
        document.getElementById('eauOpt1L').addEventListener('click', function(){
            cart.addItem({id:151, name:'Eau Minérale 1L', price:13, category:'boissons', categoryLabel:'BOISSON', description:'Eau 1L', image:'uploads/boissons/eau.png'});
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
                    cart.showToast('✅ Commande #' + data.id_commande + ' confirmée! ' + labels[data.methode], 'success');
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

        // Password visibility toggle
        const _eyeOpen  = '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>';
        const _eyeClose = '<svg xmlns="http://www.w3.org/2000/svg" width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>';
        function togglePw(btn) {
            const inp = btn.closest('.input-wrapper, .pw-wrap').querySelector('input[type="password"], input[type="text"]');
            if (!inp) return;
            const reveal = inp.type === 'password';
            inp.type = reveal ? 'text' : 'password';
            btn.innerHTML = reveal ? _eyeClose : _eyeOpen;
        }

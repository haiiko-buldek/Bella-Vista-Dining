// File: assets/js/cart.js
document.addEventListener('DOMContentLoaded', () => {
    // --- INLINE CART UPDATES (Menu Page) ---
    function updateInlineCartUI(data) {
        // Update Badge
        const badge = document.getElementById('bvdHeaderCartCount');
        if (badge) badge.textContent = String(data.total_qty);
        
        // Update Inline Cart Count
        const inlineCount = document.getElementById('inlineCartCount');
        if (inlineCount) inlineCount.textContent = String(data.total_qty);

        // Update Items List
        const itemsContainer = document.getElementById('inlineCartItems');
        if (itemsContainer) itemsContainer.innerHTML = data.cart_html;
        
        // Update Totals
        const formatPeso = (num) => '₱' + Number(num).toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
        
        const subtotalEl = document.getElementById('inlineSubtotal');
        const feeEl = document.getElementById('inlineResFee');
        const totalEl = document.getElementById('inlineTotal');
        
        if (subtotalEl) subtotalEl.textContent = formatPeso(data.subtotal);
        if (feeEl) feeEl.textContent = formatPeso(data.res_fee || 0);
        if (totalEl) totalEl.textContent = formatPeso(data.total);
    }

    async function handleInlineCartAction(itemId, action) {
        const csrfMeta = document.querySelector('meta[name="csrf-token"]');
        const csrfToken = csrfMeta ? csrfMeta.content : '';

        const fd = new FormData();
        fd.append('csrf_token', csrfToken);
        fd.append('item_id', itemId);

        if (action === 'remove') {
            fd.append('cart_action', 'remove');
        } else {
            const btn = document.querySelector(`.inline-qty-btn[data-item-id="${itemId}"][data-action="${action}"]`);
            if(!btn) return;
            const qtyValEl = btn.parentElement.querySelector('.inline-qty-val');
            let currentQty = parseInt(qtyValEl.textContent) || 1;
            let newQty = action === 'increase' ? currentQty + 1 : currentQty - 1;

            fd.append('cart_action', 'update_qty');
            fd.append('quantity', newQty);
        }

        try {
            const res = await fetch('/bella-vista-dining/cart.php', {
                method: 'POST',
                body: fd,
                headers: { 'X-Requested-With': 'XMLHttpRequest' }
            });
            const data = await res.json();
            if (data && data.ok) {
                updateInlineCartUI(data);
            }
        } catch (err) {
            console.error("Cart update failed", err);
        }
    }

    const inlineCartItems = document.getElementById('inlineCartItems');
    if (inlineCartItems) {
        inlineCartItems.addEventListener('click', (e) => {
            const btn = e.target.closest('button');
            if (!btn) return;
            const itemId = btn.dataset.itemId;
            const action = btn.dataset.action;
            if (itemId && action) {
                e.preventDefault();
                handleInlineCartAction(itemId, action);
            }
        });
    }

    // --- MENU FILTERS ---
    const categoryPills = document.querySelectorAll('[data-category-filter]');
    const nutritionPills = document.querySelectorAll('[data-nutrition-filter]');
    const searchInput = document.getElementById('bvdMenuSearch');
    const menuCards = document.querySelectorAll('[data-menu-item]');

    let activeCategory = 'all';
    let activeNutrition = 'all';

    function matchesNutrition(card, filterKey) {
        const cal = parseFloat(card.dataset.calories || '0');
        const carbs = parseFloat(card.dataset.carbs || '0');
        const protein = parseFloat(card.dataset.protein || '0');
        const fat = parseFloat(card.dataset.fat || '0');

        switch (filterKey) {
            case 'high-protein': return protein >= 30;
            case 'low-carbs': return carbs <= 15;
            case 'low-calories': return cal <= 500;
            case 'low-fat': return fat <= 15;
            case 'balanced': return protein >= 15 && carbs <= 45 && fat <= 25 && cal <= 650;
            case 'all': default: return true;
        }
    }

    function applyMenuFilters() {
        const query = (searchInput ? searchInput.value : '').trim().toLowerCase();
        menuCards.forEach((card) => {
            const cat = (card.dataset.category || '').toLowerCase();
            const searchHaystack = (card.dataset.search || '').toLowerCase();
            const catOk = activeCategory === 'all' || cat === activeCategory;
            const nutOk = matchesNutrition(card, activeNutrition);
            const searchOk = query === '' || searchHaystack.includes(query);
            card.style.display = (catOk && nutOk && searchOk) ? '' : 'none';
        });
    }

    categoryPills.forEach((btn) => {
        btn.addEventListener('click', () => {
            categoryPills.forEach((b) => b.classList.remove('is-active'));
            btn.classList.add('is-active');
            activeCategory = (btn.dataset.categoryFilter || 'all').toLowerCase();
            applyMenuFilters();
        });
    });

    nutritionPills.forEach((btn) => {
        btn.addEventListener('click', () => {
            nutritionPills.forEach((b) => b.classList.remove('is-active'));
            btn.classList.add('is-active');
            activeNutrition = (btn.dataset.nutritionFilter || 'all').toLowerCase();
            applyMenuFilters();
        });
    });

    if (searchInput) searchInput.addEventListener('input', applyMenuFilters);

    // --- AJAX ADD TO CART (Menu Page) ---
    document.querySelectorAll('[data-ajax-add-cart]').forEach((form) => {
        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            const formData = new FormData(form);
            try {
                const res = await fetch(form.action, {
                    method: 'POST',
                    body: formData,
                    headers: { 'X-Requested-With': 'XMLHttpRequest' }
                });
                const data = await res.json();
                
                if (data && data.ok) {
                    updateInlineCartUI(data);
                    
                    // Animation sa button
                    const btn = form.querySelector('button[type="submit"]');
                    if (btn) {
                        const prev = btn.textContent;
                        btn.textContent = 'Added!';
                        btn.style.backgroundColor = '#3b82f6'; // Blue temporary
                        setTimeout(() => { 
                            btn.textContent = prev; 
                            btn.style.backgroundColor = ''; 
                        }, 1000);
                    }
                } else if (data && data.redirect) {
                    window.location.href = data.redirect;
                }
            } catch (_) {
                form.submit();
            }
        });
    });
});
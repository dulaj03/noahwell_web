/**
 * NOAHVELLE — cart.js
 * Shopping Bag state management & localStorage persistence
 */

(function () {
  'use strict';

  const CART_KEY_PREFIX = 'noahvelle_cart_';
  const PROMO_KEY_PREFIX = 'noahvelle_promo_';
  const SHIPPING_THRESHOLD = 150.00;
  const STANDARD_SHIPPING = 15.00;

  function getStorageScope() {
    try {
      if (localStorage.getItem('noahvelle_session') === 'true') {
        const raw = localStorage.getItem('noahvelle_user');
        if (raw) {
          const u = JSON.parse(raw);
          if (u && u.id && u.role !== 'admin' && !u.isAdmin) {
            return `user_${u.id}`;
          }
        }
      }
    } catch (e) {}
    return 'guest';
  }

  function getCartKey() {
    return `${CART_KEY_PREFIX}${getStorageScope()}`;
  }

  function getPromoKey() {
    return `${PROMO_KEY_PREFIX}${getStorageScope()}`;
  }

  // Active promo codes
  const PROMO_CODES = {
    'NOAHVELLE10': 0.10, // 10% off
    'WELCOME20': 0.20,   // 20% off
    'ELEGANCE15': 0.15   // 15% off
  };

  function loadCart() {
    try {
      return JSON.parse(localStorage.getItem(getCartKey())) || [];
    } catch (e) {
      return [];
    }
  }

  function saveCart(cart) {
    localStorage.setItem(getCartKey(), JSON.stringify(cart));
    updateCartBadge();
  }

  // Merge guest cart items into user cart on sign-in
  window.mergeGuestCartToUser = function (userId) {
    if (!userId) return;
    try {
      const guestRaw = localStorage.getItem(`${CART_KEY_PREFIX}guest`);
      if (!guestRaw) return;
      const guestCart = JSON.parse(guestRaw);
      if (!Array.isArray(guestCart) || guestCart.length === 0) return;

      const userKey = `${CART_KEY_PREFIX}user_${userId}`;
      const userCart = JSON.parse(localStorage.getItem(userKey) || '[]');
      guestCart.forEach(gItem => {
        const idx = userCart.findIndex(
          uItem => uItem.id === gItem.id && uItem.size === gItem.size && uItem.color === gItem.color
        );
        if (idx > -1) {
          userCart[idx].quantity = (userCart[idx].quantity || 1) + (gItem.quantity || 1);
        } else {
          userCart.push(gItem);
        }
      });
      localStorage.setItem(userKey, JSON.stringify(userCart));
      localStorage.removeItem(`${CART_KEY_PREFIX}guest`);
      localStorage.removeItem(`${PROMO_KEY_PREFIX}guest`);
      updateCartBadge();
    } catch (e) {}
  };

  window.getCart = function () {
    return loadCart();
  };

  window.getCartCount = function () {
    const cart = loadCart();
    return cart.reduce((total, item) => total + (item.quantity || 1), 0);
  };

  window.getCartSubtotal = function () {
    const cart = loadCart();
    return cart.reduce((total, item) => total + (item.price * (item.quantity || 1)), 0);
  };

  function getVariationStock(product, size) {
    if (!product) return null;
    const vars = Array.isArray(product.variations) ? product.variations : [];
    if (vars.length > 0) {
      const targetSize = String(size || '').trim().toUpperCase();
      const matching = vars.filter(v => String(v.size || '').trim().toUpperCase() === targetSize);
      if (matching.length > 0) {
        return matching.reduce((sum, v) => sum + Math.max(0, Number(v.stock) || 0), 0);
      }
      // If product has variations but none match the requested size, fallback to totalStock if size is One Size/empty
      if (!targetSize || targetSize === 'ONE SIZE') {
        return vars.reduce((sum, v) => sum + Math.max(0, Number(v.stock) || 0), 0);
      }
      return 0;
    }
    if (typeof product.totalStock === 'number') {
      return Math.max(0, Number(product.totalStock));
    }
    return null;
  }
  window.getVariationStock = getVariationStock;

  function getMaxStockForCartItem(productId, size) {
    if (!window.liveProductsLoaded) return null;
    const product = window.getProductById ? window.getProductById(productId) : null;
    return getVariationStock(product, size);
  }

  window.addToCart = function (productId, size, color, quantity = 1) {
    const product = window.getProductById ? window.getProductById(productId) : null;
    if (!product) return false;

    const cart = loadCart();
    const chosenSize = size || (product.sizes && product.sizes[0]) || 'One Size';
    const chosenColor = color || 'Default';
    const qty = parseInt(quantity, 10) || 1;

    // Enforce DB stock limit per variation/size
    const maxStock = getVariationStock(product, chosenSize);
    const existingIndex = cart.findIndex(
      item => Number(item.id) === Number(product.id) && item.size === chosenSize && item.color === chosenColor
    );
    const currentInBag = existingIndex > -1 ? (cart[existingIndex].quantity || 0) : 0;

    if (maxStock !== null) {
      if (maxStock <= 0) {
        if (typeof window.showToast === 'function') {
          window.showToast(`Sorry, "${product.name}" (${chosenSize}) is currently out of stock.`, 'error');
        }
        return false;
      }
      if (currentInBag >= maxStock) {
        if (typeof window.showToast === 'function') {
          window.showToast(`Maximum available stock (${maxStock}) for "${product.name}" (${chosenSize}) is already in your bag.`, 'error');
        }
        return false;
      }
    }

    const allowedAdd = maxStock !== null ? Math.min(qty, maxStock - currentInBag) : qty;

    if (existingIndex > -1) {
      cart[existingIndex].quantity += allowedAdd;
    } else {
      cart.push({
        id: product.id,
        name: product.name,
        category: product.category,
        price: product.price,
        image: product.image,
        size: chosenSize,
        color: chosenColor,
        quantity: allowedAdd
      });
    }

    saveCart(cart);

    if (typeof window.showToast === 'function') {
      if (maxStock !== null && allowedAdd < qty) {
        window.showToast(`Added ${allowedAdd} to bag (maximum ${maxStock} in stock for ${chosenSize}).`, 'info');
      } else {
        window.showToast(`"${product.name}" added to your bag.`, 'success');
      }
    }

    // If on cart page, re-render
    if (document.getElementById('cart-items-container')) {
      renderCartPage();
    }
    return true;
  };

  window.removeFromCart = function (index) {
    const cart = loadCart();
    if (index >= 0 && index < cart.length) {
      const removed = cart.splice(index, 1)[0];
      saveCart(cart);
      if (typeof window.showToast === 'function' && removed) {
        window.showToast(`Removed "${removed.name}" from your bag.`, 'info');
      }
      renderCartPage();
    }
  };

  window.updateCartQuantity = function (index, delta) {
    const cart = loadCart();
    if (index >= 0 && index < cart.length) {
      const item = cart[index];
      const nextQty = (item.quantity || 1) + delta;
      if (nextQty <= 0) {
        window.removeFromCart(index);
        return;
      }
      if (delta > 0) {
        const maxStock = getMaxStockForCartItem(item.id, item.size);
        if (maxStock !== null && nextQty > maxStock) {
          if (typeof window.showToast === 'function') {
            window.showToast(`Only ${maxStock} unit${maxStock === 1 ? '' : 's'} available in stock for ${item.name} (${item.size}).`, 'error');
          }
          return;
        }
      }
      cart[index].quantity = nextQty;
      saveCart(cart);
      renderCartPage();
    }
  };

  window.clearCart = function () {
    localStorage.removeItem(getCartKey());
    localStorage.removeItem(getPromoKey());
    updateCartBadge();
    renderCartPage();
  };

  function updateCartBadge() {
    const count = window.getCartCount();
    const badges = document.querySelectorAll('.cart-count');
    badges.forEach(badge => {
      badge.textContent = count;
      badge.setAttribute('data-count', count);
      if (count > 0) {
        badge.style.display = 'flex';
      } else {
        badge.style.display = 'none';
      }
    });

    const pageCountEl = document.getElementById('cart-item-count');
    if (pageCountEl) {
      pageCountEl.textContent = count;
    }
  }
  window.updateCartBadge = updateCartBadge;

  let liveShippingRules = { threshold_items: 2, below_fee: 400, above_mode: 'free', above_fee: 0 };

  function computeLiveShipping(totalItems) {
    if (totalItems <= 0) return 0.00;
    const th = Number(liveShippingRules.threshold_items) || 2;
    if (totalItems < th) return Number(liveShippingRules.below_fee) || 0;
    return liveShippingRules.above_mode === 'free' ? 0.00 : (Number(liveShippingRules.above_fee) || 0);
  }

  async function fetchLiveShippingRules() {
    try {
      const apiBase = (window.NoahvelleAPI && window.NoahvelleAPI.BASE_URL) || '../backend/api/';
      const res = await fetch(`${apiBase}settings.php`, { credentials: 'same-origin' });
      const json = await res.json();
      if (json && json.status === 'success' && json.data && json.data.shipping) {
        liveShippingRules = json.data.shipping;
        renderCartPage();
      }
    } catch (e) {}
  }

  function renderCartPage() {
    const container = document.getElementById('cart-items-container');
    const emptyState = document.getElementById('empty-cart');
    if (!container) return;

    const cart = loadCart();
    const subtotal = window.getCartSubtotal();
    const totalItemCount = cart.reduce((s, it) => s + (Number(it.quantity) || 1), 0);

    // Check Promo
    let discountRate = 0;
    const storedPromo = localStorage.getItem(getPromoKey());
    if (storedPromo && PROMO_CODES[storedPromo]) {
      discountRate = PROMO_CODES[storedPromo];
    }

    const discountAmount = subtotal * discountRate;
    const shipping = computeLiveShipping(totalItemCount);
    const total = Math.max(0, subtotal - discountAmount + shipping);

    if (cart.length === 0) {
      container.style.display = 'none';
      if (emptyState) emptyState.style.display = 'block';
    } else {
      if (emptyState) emptyState.style.display = 'none';
      container.style.display = 'block';

      container.innerHTML = cart.map((item, idx) => {
        const maxStock = getMaxStockForCartItem(item.id, item.size);
        const atMax = maxStock !== null && item.quantity >= maxStock;
        const stockHint = maxStock !== null
          ? `<span style="display:block;font-size:0.74rem;color:${maxStock <= 0 ? '#c0392b' : '#756d63'};margin-top:4px;">${maxStock <= 0 ? 'Out of stock' : `${maxStock} in stock`}</span>`
          : '';
        return `
        <div class="cart-item" data-index="${idx}">
          <div class="cart-item-image">
            <img src="${item.image}" alt="${item.name}" />
          </div>
          <div class="cart-item-details">
            <div class="cart-item-info">
              <h3 class="cart-item-name">${item.name}</h3>
              <p class="cart-item-category">${item.category}</p>
              <p class="cart-item-meta">Size: <strong>${item.size}</strong></p>
              ${stockHint}
            </div>
            <div class="cart-item-price-col">
              <p class="cart-item-price">${window.formatPrice ? window.formatPrice(item.price) : 'LKR ' + item.price.toFixed(2)}</p>
              <div class="quantity-control">
                <button class="qty-btn qty-minus" onclick="window.updateCartQuantity(${idx}, -1)" aria-label="Decrease quantity">−</button>
                <span class="qty-value">${item.quantity}</span>
                <button class="qty-btn qty-plus" onclick="window.updateCartQuantity(${idx}, 1)" aria-label="Increase quantity" ${atMax ? 'disabled style="opacity:0.4;cursor:not-allowed;" title="Maximum available stock reached"' : ''}>+</button>
              </div>
              <p class="cart-item-subtotal">${window.formatPrice ? window.formatPrice(item.price * item.quantity) : 'LKR ' + (item.price * item.quantity).toFixed(2)}</p>
              <button class="remove-item" onclick="window.removeFromCart(${idx})" aria-label="Remove item" title="Remove">✕</button>
            </div>
          </div>
        </div>
      `;
      }).join('');
    }

    // Update Summary fields
    const format = window.formatPrice || (val => `LKR ${Number(val).toFixed(2)}`);
    const subtotalEl = document.getElementById('summary-subtotal');
    if (subtotalEl) subtotalEl.textContent = format(subtotal);

    const shippingEl = document.getElementById('summary-shipping');
    if (shippingEl) shippingEl.textContent = shipping === 0 ? 'FREE' : format(shipping);

    const discountRow = document.getElementById('discount-row');
    const discountEl = document.getElementById('summary-discount');
    if (discountRow && discountEl) {
      if (discountAmount > 0) {
        discountRow.style.display = 'flex';
        discountEl.textContent = `-${format(discountAmount)} (${Math.round(discountRate * 100)}% off)`;
      } else {
        discountRow.style.display = 'none';
      }
    }

    const totalEl = document.getElementById('summary-total');
    if (totalEl) totalEl.textContent = format(total);
  }
  window.renderCartPage = renderCartPage;

  // Setup Promo Code handling
  function initPromoForm() {
    const applyBtn = document.getElementById('apply-promo');
    const promoInput = document.getElementById('promo-input');
    const promoMsg = document.getElementById('promo-message');
    if (!applyBtn || !promoInput) return;

    applyBtn.addEventListener('click', function (e) {
      e.preventDefault();
      const code = promoInput.value.trim().toUpperCase();
      if (!code) return;

      if (PROMO_CODES[code]) {
        localStorage.setItem(getPromoKey(), code);
        if (promoMsg) {
          promoMsg.textContent = `Code ${code} applied successfully!`;
          promoMsg.className = 'promo-message promo-success';
        }
        if (typeof window.showToast === 'function') {
          window.showToast(`Promo code ${code} applied!`, 'success');
        }
        renderCartPage();
      } else {
        if (promoMsg) {
          promoMsg.textContent = 'Invalid promo code. Try NOAHVELLE10 or WELCOME20.';
          promoMsg.className = 'promo-message promo-error';
        }
        if (typeof window.showToast === 'function') {
          window.showToast('Invalid promo code.', 'error');
        }
      }
    });

    const checkoutBtn = document.getElementById('checkout-btn');
    const checkoutModal = document.getElementById('checkout-modal');
    const checkoutClose = document.getElementById('checkout-close');
    const checkoutForm = document.getElementById('checkout-form');
    const orderSuccessView = document.getElementById('order-success-view');

    function openCheckoutModal() {
      const cart = loadCart();
      if (cart.length === 0) {
        if (typeof window.showToast === 'function') {
          window.showToast('Your bag is currently empty.', 'error');
        }
        return;
      }

      if (!checkoutModal) return;

      // Prefill user details if available
      const user = window.getCurrentUser ? window.getCurrentUser() : null;
      if (user) {
        const nameInput = document.getElementById('checkout-name');
        const emailInput = document.getElementById('checkout-email');
        const phoneInput = document.getElementById('checkout-phone');
        const addressInput = document.getElementById('checkout-address');
        const cityInput = document.getElementById('checkout-city');

        if (nameInput && !nameInput.value) nameInput.value = `${user.firstName || ''} ${user.lastName || ''}`.trim();
        if (emailInput && !emailInput.value) emailInput.value = user.email || '';
        if (phoneInput && !phoneInput.value) phoneInput.value = user.phone || '';
        if (addressInput && !addressInput.value) addressInput.value = user.address || '';
        if (cityInput && !cityInput.value) cityInput.value = user.city || 'Colombo';
      }

      // Calculate totals
      const subtotal = cart.reduce((sum, item) => sum + (item.price * item.quantity), 0);
      const shipping = subtotal >= 10000 || subtotal === 0 ? 0 : 350;
      const total = subtotal + shipping;

      const subtotalEl = document.getElementById('modal-subtotal');
      const shippingEl = document.getElementById('modal-shipping');
      const totalEl = document.getElementById('modal-total');

      if (subtotalEl) subtotalEl.textContent = format(subtotal);
      if (shippingEl) shippingEl.textContent = shipping === 0 ? 'Complimentary' : format(shipping);
      if (totalEl) totalEl.textContent = format(total);

      // Reset view
      if (checkoutForm) checkoutForm.style.display = 'block';
      if (orderSuccessView) orderSuccessView.style.display = 'none';

      checkoutModal.classList.add('open');
      document.body.style.overflow = 'hidden';
    }

    function closeCheckoutModal() {
      if (checkoutModal) {
        checkoutModal.classList.remove('open');
        document.body.style.overflow = '';
      }
    }

    if (checkoutBtn) {
      checkoutBtn.addEventListener('click', function (e) {
        e.preventDefault();
        const cart = loadCart();
        if (cart.length === 0) {
          if (typeof window.showToast === 'function') {
            window.showToast('Your bag is currently empty.', 'error');
          }
          return;
        }
        window.location.href = 'checkout.html';
      });
    }

    // Auto-open checkout / payment gateway if redirected from Buy Now (?checkout=1)
    try {
      const params = new URLSearchParams(window.location.search);
      if (params.get('checkout') === '1') {
        setTimeout(() => {
          openCheckoutModal();
        }, 120);
      }
    } catch (e) {}

    if (checkoutClose) {
      checkoutClose.addEventListener('click', closeCheckoutModal);
    }

    if (checkoutModal) {
      checkoutModal.addEventListener('click', function (e) {
        if (e.target === checkoutModal) closeCheckoutModal();
      });
    }

    // Handle Order Submission
    if (checkoutForm) {
      checkoutForm.addEventListener('submit', async function (e) {
        e.preventDefault();
        const cart = loadCart();
        if (cart.length === 0) return;

        const submitBtn = document.getElementById('submit-order-btn');
        if (submitBtn) {
          submitBtn.disabled = true;
          submitBtn.textContent = 'CONNECTING TO ATELIER...';
        }

        const name = document.getElementById('checkout-name').value.trim();
        const email = document.getElementById('checkout-email').value.trim();
        const phone = document.getElementById('checkout-phone').value.trim();
        const address = document.getElementById('checkout-address').value.trim();
        const city = document.getElementById('checkout-city').value.trim();
        const paymentMethod = document.getElementById('checkout-payment').value;
        const notes = document.getElementById('checkout-notes') ? document.getElementById('checkout-notes').value.trim() : '';

        const orderData = {
          name,
          email,
          phone,
          address,
          city,
          payment_method: paymentMethod,
          notes,
          items: cart
        };

        try {
          if (window.NoahvelleAPI && typeof window.NoahvelleAPI.createOrder === 'function') {
            const res = await window.NoahvelleAPI.createOrder(orderData);
            if (res && res.status === 'success' && res.order) {
              // Empty bag
              saveCart([]);
              updateCartBadge();
              renderCartPage();

              // Show success view
              if (checkoutForm) checkoutForm.style.display = 'none';
              if (orderSuccessView) {
                orderSuccessView.style.display = 'block';
                const confirmedNum = document.getElementById('confirmed-order-number');
                if (confirmedNum) confirmedNum.textContent = res.order.order_number;
              }

              if (typeof window.showToast === 'function') {
                window.showToast(`Order ${res.order.order_number} confirmed!`, 'success');
              }
              return;
            } else if (res && res.status === 'error' && !res.networkError) {
              if (typeof window.showToast === 'function') {
                window.showToast(res.message || 'Unable to place order.', 'error');
              }
              if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.textContent = 'CONFIRM & PLACE ORDER';
              }
              return;
            }
          }

          // Fallback demo order placement
          const demoOrderNum = 'NV-' + Math.floor(100000 + Math.random() * 900000);
          saveCart([]);
          updateCartBadge();
          renderCartPage();

          if (checkoutForm) checkoutForm.style.display = 'none';
          if (orderSuccessView) {
            orderSuccessView.style.display = 'block';
            const confirmedNum = document.getElementById('confirmed-order-number');
            if (confirmedNum) confirmedNum.textContent = demoOrderNum;
          }

          if (typeof window.showToast === 'function') {
            window.showToast(`Order ${demoOrderNum} confirmed!`, 'success');
          }

        } catch (err) {
          console.error('[Noahvelle] Order error:', err);
          if (typeof window.showToast === 'function') {
            window.showToast('Something went wrong placing your order. Please try again.', 'error');
          }
        } finally {
          if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.textContent = 'CONFIRM & PLACE ORDER';
          }
        }
      });
    }
  }

  // Populate recommendations on cart page
  function initCartRecommendations() {
    const recGrid = document.getElementById('recommendations-grid');
    if (!recGrid || !window.PRODUCTS) return;
    const recs = window.PRODUCTS.slice(4, 8);
    if (window.renderProductCards) {
      window.renderProductCards(recs, recGrid);
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    updateCartBadge();
    renderCartPage();
    fetchLiveShippingRules();
    initPromoForm();
    initCartRecommendations();
  });

  // Re-render cart once live DB products (and variation stocks) load
  const onCartProductsLoaded = () => {
    renderCartPage();
  };
  window.addEventListener('noahvelle:products-loaded', onCartProductsLoaded);
  document.addEventListener('noahvelle:products-loaded', onCartProductsLoaded);

})();

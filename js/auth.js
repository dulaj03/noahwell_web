/**
 * NOAHVELLE — auth.js
 * Database-backed Authentication, Registration & Account Management
 */

(function () {
  'use strict';

  const USER_KEY = 'noahvelle_user';
  const SESSION_KEY = 'noahvelle_session';
  const JUST_REGISTERED_KEY = 'noahvelle_just_registered';

  function normalizeUser(apiUser) {
    if (!apiUser) return null;
    return {
      id: apiUser.id,
      firstName: apiUser.first_name || apiUser.firstName || '',
      lastName: apiUser.last_name || apiUser.lastName || '',
      email: apiUser.email || '',
      phone: apiUser.phone || '',
      address: apiUser.address || '',
      city: apiUser.city || '',
      postalCode: apiUser.postal_code || apiUser.postalCode || '',
      role: apiUser.role || 'customer'
    };
  }

  function getCurrentUser() {
    try {
      if (localStorage.getItem(SESSION_KEY) !== 'true') return null;
      const stored = localStorage.getItem(USER_KEY);
      return stored ? JSON.parse(stored) : null;
    } catch (e) {
      return null;
    }
  }

  function saveCurrentUser(user) {
    if (!user) return;
    localStorage.setItem(USER_KEY, JSON.stringify(user));
    localStorage.setItem(SESSION_KEY, 'true');
    if (user.id) {
      if (typeof window.mergeGuestCartToUser === 'function') window.mergeGuestCartToUser(user.id);
      if (typeof window.mergeGuestWishlistToUser === 'function') window.mergeGuestWishlistToUser(user.id);
    }
    if (typeof window.updateNavbarAuthUI === 'function') {
      window.updateNavbarAuthUI();
    }
  }

  function clearCurrentUser() {
    localStorage.removeItem(USER_KEY);
    localStorage.removeItem(SESSION_KEY);
    localStorage.removeItem('noahvelle_cart');
    localStorage.removeItem('noahvelle_promo');
    localStorage.removeItem('noahvelle_wishlist');
    if (typeof window.updateNavbarAuthUI === 'function') window.updateNavbarAuthUI();
    if (typeof window.updateCartBadge === 'function') window.updateCartBadge();
    if (typeof window.updateWishlistBadge === 'function') window.updateWishlistBadge();
    if (typeof window.syncWishlistButtons === 'function') window.syncWishlistButtons();
    if (typeof window.renderAllWishlists === 'function') window.renderAllWishlists();
    if (typeof window.renderCartPage === 'function') window.renderCartPage();
  }

  function escapeHtml(str) {
    return String(str || '').replace(/[&<>"']/g, s => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[s]));
  }

  window.getCurrentUser = getCurrentUser;

  // Init Auth Forms on login.html
  function initAuth() {
    const authContainer = document.querySelector('.auth-container');
    if (!authContainer) return;

    // Tab Switching
    const tabs = document.querySelectorAll('.auth-tab');
    const sections = document.querySelectorAll('.auth-section');

    tabs.forEach(tab => {
      tab.addEventListener('click', function () {
        tabs.forEach(t => t.classList.remove('active'));
        sections.forEach(s => s.classList.remove('active'));

        this.classList.add('active');
        const targetId = `${this.getAttribute('data-tab')}-form-section`;
        const targetSection = document.getElementById(targetId);
        if (targetSection) {
          targetSection.classList.add('active');
        }
      });
    });

    // Check for query parameter (e.g. ?tab=signup or ?tab=register)
    try {
      const urlParams = new URLSearchParams(window.location.search);
      const tabParam = urlParams.get('tab');
      if (tabParam === 'signup' || tabParam === 'register') {
        const signupBtn = document.querySelector('.auth-tab[data-tab="signup"]');
        if (signupBtn) signupBtn.click();
      }
    } catch (e) {
      // Ignore URL parsing errors
    }

    // SVG icons for password visibility toggle
    const EYE_ICON_SVG = `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M1 12s4-8 11-8 11 8 11 8-4 8-11 8-11-8-11-8z"/><circle cx="12" cy="12" r="3"/></svg>`;
    const EYE_OFF_ICON_SVG = `<svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" aria-hidden="true"><path d="M17.94 17.94A10.07 10.07 0 0 1 12 20c-7 0-11-8-11-8a18.45 18.45 0 0 1 5.06-5.94M9.9 4.24A9.12 9.12 0 0 1 12 4c7 0 11 8 11 8a18.5 18.5 0 0 1-2.16 3.19m-6.72-1.07a3 3 0 1 1-4.24-4.24"/><line x1="1" y1="1" x2="23" y2="23"/></svg>`;

    // Password Visibility Toggles
    document.querySelectorAll('.toggle-password').forEach(btn => {
      btn.addEventListener('click', function () {
        const input = this.previousElementSibling || this.parentElement.querySelector('input');
        if (!input) return;
        const isPassword = input.type === 'password';
        input.type = isPassword ? 'text' : 'password';
        this.innerHTML = isPassword ? EYE_OFF_ICON_SVG : EYE_ICON_SVG;
        this.setAttribute('aria-label', isPassword ? 'Hide password' : 'Show password');
      });
    });

    // Password Strength Meter
    const signupPass = document.getElementById('signup-password');
    const strengthBar = document.getElementById('password-strength');
    if (signupPass && strengthBar) {
      signupPass.addEventListener('input', function () {
        const val = this.value;
        let score = 0;
        if (val.length >= 8) score++;
        if (/[A-Z]/.test(val)) score++;
        if (/[0-9]/.test(val)) score++;
        if (/[^A-Za-z0-9]/.test(val)) score++;

        strengthBar.className = 'password-strength';
        if (val.length === 0) {
          strengthBar.textContent = '';
        } else if (score <= 1) {
          strengthBar.classList.add('strength-weak');
          strengthBar.textContent = 'Weak password';
        } else if (score <= 3) {
          strengthBar.classList.add('strength-medium');
          strengthBar.textContent = 'Good password';
        } else {
          strengthBar.classList.add('strength-strong');
          strengthBar.textContent = 'Strong password';
        }
      });
    }

    // Login Form Validation & Submit
    const loginForm = document.getElementById('login-form');
    if (loginForm) {
      loginForm.addEventListener('submit', async function (e) {
        e.preventDefault();
        clearErrors();

        const email = document.getElementById('login-email').value.trim();
        const password = document.getElementById('login-password').value;
        let hasError = false;

        if (!email) {
          showError('login-email-error', 'Please enter your email address.');
          hasError = true;
        } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
          showError('login-email-error', 'Please enter a valid email address.');
          hasError = true;
        }

        if (!password) {
          showError('login-password-error', 'Please enter your password.');
          hasError = true;
        } else if (password.length < 6) {
          showError('login-password-error', 'Password must be at least 6 characters.');
          hasError = true;
        }

        if (hasError) return;

        const submitBtn = loginForm.querySelector('button[type="submit"]');
        const originalText = submitBtn ? submitBtn.textContent : '';
        if (submitBtn) {
          submitBtn.disabled = true;
          submitBtn.textContent = 'SIGNING IN...';
        }

        try {
          if (!window.NoahvelleAPI || typeof window.NoahvelleAPI.login !== 'function') {
            showError('login-password-error', 'Authentication service is unavailable. Please try again.');
            return;
          }

          const res = await window.NoahvelleAPI.login(email, password);
          if (res && res.status === 'success' && res.user) {
            const user = normalizeUser(res.user);
            sessionStorage.removeItem(JUST_REGISTERED_KEY);
            saveCurrentUser(user);

            if (typeof window.showToast === 'function') {
              window.showToast(`Welcome back, ${user.firstName}!`, 'success');
            }

            setTimeout(() => {
              window.location.href = 'account.html';
            }, 600);
          } else {
            showError('login-password-error', (res && res.message) || 'Invalid email or password.');
          }
        } finally {
          if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.textContent = originalText;
          }
        }
      });
    }

    // Signup Form Validation & Submit
    const signupForm = document.getElementById('signup-form');
    if (signupForm) {
      signupForm.addEventListener('submit', async function (e) {
        e.preventDefault();
        clearErrors();

        const first = document.getElementById('signup-first').value.trim();
        const last = document.getElementById('signup-last').value.trim();
        const email = document.getElementById('signup-email').value.trim();
        const pass = document.getElementById('signup-password').value;
        const confirm = document.getElementById('signup-confirm').value;
        const agree = document.getElementById('agree-terms');
        let hasError = false;

        if (!first) {
          showError('signup-first-error', 'First name is required.');
          hasError = true;
        }
        if (!last) {
          showError('signup-last-error', 'Last name is required.');
          hasError = true;
        }
        if (!email) {
          showError('signup-email-error', 'Email is required.');
          hasError = true;
        } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(email)) {
          showError('signup-email-error', 'Please enter a valid email address.');
          hasError = true;
        }
        if (!pass || pass.length < 8) {
          showError('signup-password-error', 'Password must be at least 8 characters.');
          hasError = true;
        }
        if (pass !== confirm) {
          showError('signup-confirm-error', 'Passwords do not match.');
          hasError = true;
        }
        if (agree && !agree.checked) {
          showError('terms-error', 'You must agree to the Privacy Policy.');
          hasError = true;
        }

        if (hasError) return;

        const submitBtn = signupForm.querySelector('button[type="submit"]');
        const originalText = submitBtn ? submitBtn.textContent : '';
        if (submitBtn) {
          submitBtn.disabled = true;
          submitBtn.textContent = 'CREATING ACCOUNT...';
        }

        try {
          if (!window.NoahvelleAPI || typeof window.NoahvelleAPI.register !== 'function') {
            showError('signup-email-error', 'Registration service is unavailable. Please try again.');
            return;
          }

          const res = await window.NoahvelleAPI.register({
            first_name: first,
            last_name: last,
            email: email,
            password: pass
          });

          if (res && res.status === 'success' && res.user) {
            const newUser = normalizeUser(res.user);
            sessionStorage.setItem(JUST_REGISTERED_KEY, 'true');
            saveCurrentUser(newUser);

            if (typeof window.showToast === 'function') {
              window.showToast(`Welcome to NOAHVELLE, ${newUser.firstName}!`, 'success');
            }

            setTimeout(() => {
              window.location.href = 'account.html';
            }, 700);
          } else {
            showError('signup-email-error', (res && res.message) || 'Unable to create account.');
          }
        } finally {
          if (submitBtn) {
            submitBtn.disabled = false;
            submitBtn.textContent = originalText;
          }
        }
      });
    }

    function showError(elementId, message) {
      const el = document.getElementById(elementId);
      if (el) {
        el.textContent = message;
        el.style.display = 'block';
      }
    }

    function clearErrors() {
      document.querySelectorAll('.field-error').forEach(el => {
        el.textContent = '';
        el.style.display = 'none';
      });
    }
  }

  function formatOrderDate(dateStr) {
    if (!dateStr) return '';
    const d = new Date(dateStr.replace(' ', 'T'));
    if (isNaN(d.getTime())) return dateStr;
    return d.toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric' });
  }

  function formatMoney(amount) {
    const num = Number(amount) || 0;
    return `LKR ${num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
  }

  function renderAccountOrders(orders) {
    const container = document.getElementById('account-orders-list');
    if (!container) return;

    if (!orders || orders.length === 0) {
      container.innerHTML = `
        <div class="empty-state" style="padding: 48px 20px;">
          <div class="empty-state-icon" aria-hidden="true">
            <svg width="48" height="48" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.2">
              <line x1="16.5" y1="9.4" x2="7.5" y2="4.21"/>
              <path d="M21 16V8a2 2 0 0 0-1-1.73l-7-4a2 2 0 0 0-2 0l-7 4A2 2 0 0 0 3 8v8a2 2 0 0 0 1 1.73l7 4a2 2 0 0 0 2 0l7-4A2 2 0 0 0 21 16z"/>
              <polyline points="3.27 6.96 12 12.01 20.73 6.96"/>
              <line x1="12" y1="22.08" x2="12" y2="12"/>
            </svg>
          </div>
          <h3>NO ORDERS YET</h3>
          <p>When you place an order, its status and details will appear here.</p>
          <a href="shop.html" class="btn btn-primary">EXPLORE COLLECTION</a>
        </div>
      `;
      return;
    }

    container.innerHTML = orders.map(order => {
      const items = Array.isArray(order.items) ? order.items : [];
      const totalQty = items.reduce((sum, it) => sum + (Number(it.quantity) || 1), 0) || items.length;
      const status = (order.order_status || 'pending').toLowerCase();
      const statusLabel = status.charAt(0).toUpperCase() + status.slice(1);
      const thumbsHtml = items.slice(0, 3).map(it => `
        <div class="order-thumb" title="${escapeHtml(it.product_name)}">
          <img src="../backend/api/image.php?id=${encodeURIComponent(it.product_id)}" alt="${escapeHtml(it.product_name)}" loading="lazy" onerror="this.onerror=null; this.src='../backend/api/image.php?fallback=1';">
        </div>
      `).join('');
      const extraCount = items.length > 3 ? `<div class="order-thumb order-thumb-more"><span>+${items.length - 3}</span></div>` : '';

      return `
        <div class="order-card">
          <div class="order-header">
            <span class="order-number">#${escapeHtml(order.order_number)}</span>
            <span class="order-date">${escapeHtml(formatOrderDate(order.created_at))}</span>
            <span class="order-status status-${escapeHtml(status)}">${escapeHtml(statusLabel)}</span>
          </div>
          <div class="order-items-preview">
            <div class="order-thumb-list">
              ${thumbsHtml}
              ${extraCount}
            </div>
            <p class="order-items-label">${totalQty} ${totalQty === 1 ? 'item' : 'items'}</p>
          </div>
          <div class="order-footer">
            <span class="order-total">${formatMoney(order.total_amount)}</span>
            <div class="order-actions">
              <span class="order-payment-note" style="font-size: 0.78rem; color: #7a736b; text-transform: uppercase; letter-spacing: 0.08em;">${escapeHtml(order.payment_method || 'cod')}</span>
            </div>
          </div>
        </div>
      `;
    }).join('');
  }

  function renderAccountAddresses(user) {
    const grid = document.getElementById('account-addresses-list');
    if (!grid) return;

    const hasAddress = Boolean(user && (user.address || user.city));
    const addCard = grid.querySelector('.address-add');

    // Remove previously rendered address cards (keep .address-add)
    grid.querySelectorAll('.address-card:not(.address-add)').forEach(el => el.remove());

    if (hasAddress && addCard) {
      const card = document.createElement('div');
      card.className = 'address-card address-default';
      card.innerHTML = `
        <div class="address-badge">Default</div>
        <div class="address-body">
          <p class="address-name">${escapeHtml(`${user.firstName} ${user.lastName}`.trim())}</p>
          ${user.address ? `<p>${escapeHtml(user.address)}</p>` : ''}
          ${(user.city || user.postalCode) ? `<p>${escapeHtml([user.city, user.postalCode].filter(Boolean).join(', '))}</p>` : ''}
          ${user.phone ? `<p class="address-phone">${escapeHtml(user.phone)}</p>` : ''}
        </div>
        <div class="address-actions">
          <button type="button" class="btn btn-ghost btn-sm" id="edit-saved-address-btn">EDIT</button>
          <button type="button" class="btn btn-ghost btn-sm address-delete" id="remove-saved-address-btn">REMOVE</button>
        </div>
      `;
      grid.insertBefore(card, addCard);

      const editBtn = card.querySelector('#edit-saved-address-btn');
      if (editBtn) {
        editBtn.addEventListener('click', () => {
          const formWrapper = document.getElementById('address-form-wrapper');
          if (formWrapper) {
            formWrapper.style.display = 'block';
            const addrFirst = document.getElementById('addr-first-name');
            const addrLast = document.getElementById('addr-last-name');
            const addrLine1 = document.getElementById('addr-line1');
            const addrCity = document.getElementById('addr-city');
            const addrZip = document.getElementById('addr-zip');
            const addrPhone = document.getElementById('addr-phone');
            if (addrFirst) addrFirst.value = user.firstName || '';
            if (addrLast) addrLast.value = user.lastName || '';
            if (addrLine1) addrLine1.value = user.address || '';
            if (addrCity) addrCity.value = user.city || '';
            if (addrZip) addrZip.value = user.postalCode || '';
            if (addrPhone) addrPhone.value = user.phone || '';
          }
          if (addCard) addCard.style.display = 'none';
        });
      }

      const removeBtn = card.querySelector('#remove-saved-address-btn');
      if (removeBtn) {
        removeBtn.addEventListener('click', async () => {
          if (!window.NoahvelleAPI) return;
          const res = await window.NoahvelleAPI.updateProfile({
            first_name: user.firstName,
            last_name: user.lastName,
            phone: user.phone,
            address: '',
            city: '',
            postal_code: ''
          });
          if (res && res.status === 'success' && res.user) {
            const updated = normalizeUser(res.user);
            saveCurrentUser(updated);
            renderAccountAddresses(updated);
            if (typeof window.showToast === 'function') {
              window.showToast('Address removed.', 'info');
            }
          }
        });
      }
    }
  }

  // Populate user data on account.html
  async function populateAccountPage() {
    const accountPage = document.querySelector('.account-page');
    if (!accountPage) return;

    // Verify real session from backend database
    let user = null;
    if (window.NoahvelleAPI && typeof window.NoahvelleAPI.checkAuth === 'function') {
      const authRes = await window.NoahvelleAPI.checkAuth();
      if (authRes && authRes.status === 'success') {
        if (authRes.authenticated && authRes.user) {
          user = normalizeUser(authRes.user);
          saveCurrentUser(user);
        } else if (!authRes.networkError) {
          clearCurrentUser();
          window.location.href = 'login.html';
          return;
        }
      }
    }

    if (!user) {
      user = getCurrentUser();
      if (!user) {
        window.location.href = 'login.html';
        return;
      }
    }

    // Greeting: "Welcome, Dulaj" right after registering, "Welcome back, Dulaj" on subsequent logins
    const greetingEl = document.getElementById('account-greeting');
    const justRegistered = sessionStorage.getItem(JUST_REGISTERED_KEY) === 'true';
    if (justRegistered) {
      sessionStorage.removeItem(JUST_REGISTERED_KEY);
    }
    if (greetingEl) {
      const greetingPrefix = justRegistered ? 'Welcome' : 'Welcome back';
      greetingEl.innerHTML = `${greetingPrefix}, <span id="customer-name">${escapeHtml(user.firstName || 'Member')}</span>`;
    } else {
      const nameSpan = document.getElementById('customer-name');
      if (nameSpan) nameSpan.textContent = user.firstName || 'Member';
    }

    // Populate Profile Form
    const firstInput = document.getElementById('first-name');
    const lastInput = document.getElementById('last-name');
    const emailInput = document.getElementById('email');
    const phoneInput = document.getElementById('phone');

    if (firstInput) firstInput.value = user.firstName || '';
    if (lastInput) lastInput.value = user.lastName || '';
    if (emailInput) {
      emailInput.value = user.email || '';
      emailInput.readOnly = true;
    }
    if (phoneInput) phoneInput.value = user.phone || '';

    // Load real orders from database
    if (window.NoahvelleAPI && typeof window.NoahvelleAPI.getMyOrders === 'function') {
      const ordersRes = await window.NoahvelleAPI.getMyOrders();
      if (ordersRes && ordersRes.status === 'success' && Array.isArray(ordersRes.data)) {
        renderAccountOrders(ordersRes.data);
      } else {
        renderAccountOrders([]);
      }
    } else {
      renderAccountOrders([]);
    }

    // Render saved address from database
    renderAccountAddresses(user);

    // Handle Profile Form Submit (saves to web_users in DB)
    const profileForm = document.getElementById('profile-form');
    if (profileForm) {
      profileForm.addEventListener('submit', async function (e) {
        e.preventDefault();
        const firstName = firstInput ? firstInput.value.trim() : user.firstName;
        const lastName = lastInput ? lastInput.value.trim() : user.lastName;
        const phone = phoneInput ? phoneInput.value.trim() : user.phone;

        if (!firstName) {
          if (typeof window.showToast === 'function') window.showToast('First name is required.', 'error');
          return;
        }

        const res = await window.NoahvelleAPI.updateProfile({
          first_name: firstName,
          last_name: lastName,
          phone: phone,
          address: user.address || '',
          city: user.city || '',
          postal_code: user.postalCode || ''
        });

        if (res && res.status === 'success' && res.user) {
          user = normalizeUser(res.user);
          saveCurrentUser(user);
          const nameSpan = document.getElementById('customer-name');
          if (nameSpan) nameSpan.textContent = user.firstName;
          if (typeof window.showToast === 'function') {
            window.showToast('Profile information saved.', 'success');
          }
        } else {
          if (typeof window.showToast === 'function') {
            window.showToast((res && res.message) || 'Could not update profile.', 'error');
          }
        }
      });
    }

    // Handle Address Form Submit (saves to web_users in DB)
    const addressForm = document.getElementById('address-form');
    if (addressForm) {
      addressForm.addEventListener('submit', async function (e) {
        e.preventDefault();
        const line1 = (document.getElementById('addr-line1')?.value || '').trim();
        const line2 = (document.getElementById('addr-line2')?.value || '').trim();
        const city = (document.getElementById('addr-city')?.value || '').trim();
        const zip = (document.getElementById('addr-zip')?.value || '').trim();
        const phone = (document.getElementById('addr-phone')?.value || '').trim() || user.phone;
        const fullAddress = [line1, line2].filter(Boolean).join(', ');

        if (!fullAddress || !city) {
          if (typeof window.showToast === 'function') {
            window.showToast('Please enter your street address and city.', 'error');
          }
          return;
        }

        const res = await window.NoahvelleAPI.updateProfile({
          first_name: user.firstName,
          last_name: user.lastName,
          phone: phone,
          address: fullAddress,
          city: city,
          postal_code: zip
        });

        if (res && res.status === 'success' && res.user) {
          user = normalizeUser(res.user);
          saveCurrentUser(user);
          renderAccountAddresses(user);

          const formWrapper = document.getElementById('address-form-wrapper');
          const addCard = document.querySelector('#account-addresses-list .address-add');
          if (formWrapper) formWrapper.style.display = 'none';
          if (addCard) addCard.style.display = 'flex';

          if (typeof window.showToast === 'function') {
            window.showToast('Shipping address saved.', 'success');
          }
        } else {
          if (typeof window.showToast === 'function') {
            window.showToast((res && res.message) || 'Could not save address.', 'error');
          }
        }
      });
    }

    // Handle Password Change Form
    const passwordForm = document.getElementById('password-form');
    if (passwordForm) {
      passwordForm.addEventListener('submit', async function (e) {
        e.preventDefault();
        const currentPass = document.getElementById('current-password')?.value || '';
        const newPass = document.getElementById('new-password')?.value || '';
        const confirmPass = document.getElementById('confirm-password')?.value || '';

        if (!currentPass || !newPass) {
          if (typeof window.showToast === 'function') window.showToast('Please fill in all password fields.', 'error');
          return;
        }
        if (newPass.length < 8) {
          if (typeof window.showToast === 'function') window.showToast('New password must be at least 8 characters.', 'error');
          return;
        }
        if (newPass !== confirmPass) {
          if (typeof window.showToast === 'function') window.showToast('New passwords do not match.', 'error');
          return;
        }

        const res = await window.NoahvelleAPI.changePassword(currentPass, newPass);
        if (res && res.status === 'success') {
          passwordForm.reset();
          if (typeof window.showToast === 'function') window.showToast('Password updated successfully.', 'success');
        } else {
          if (typeof window.showToast === 'function') window.showToast((res && res.message) || 'Could not update password.', 'error');
        }
      });
    }

    // Handle Delete Account
    const deleteBtn = document.getElementById('delete-account-btn');
    if (deleteBtn) {
      deleteBtn.addEventListener('click', async function () {
        if (!window.confirm('Are you sure you want to permanently delete your NOAHVELLE account?')) {
          return;
        }
        const res = await window.NoahvelleAPI.deleteAccount();
        if (res && res.status === 'success') {
          clearCurrentUser();
          if (typeof window.showToast === 'function') window.showToast('Account deleted.', 'info');
          setTimeout(() => {
            window.location.href = '../index.html';
          }, 600);
        } else {
          if (typeof window.showToast === 'function') window.showToast((res && res.message) || 'Could not delete account.', 'error');
        }
      });
    }

    // Handle Logout
    const logoutBtn = document.getElementById('logout-btn') || document.querySelector('.nav-logout a');
    if (logoutBtn) {
      logoutBtn.addEventListener('click', function (e) {
        if (typeof window.handleGlobalLogout === 'function') {
          window.handleGlobalLogout(e);
        } else {
          e.preventDefault();
          clearCurrentUser();
          window.location.href = 'login.html';
        }
      });
    }
  }

  document.addEventListener('DOMContentLoaded', () => {
    initAuth();
    populateAccountPage();
  });

})();

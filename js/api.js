/**
 * NOAHVELLE Luxury Fashion Atelier — Frontend API Client
 * Seamlessly interfaces with PHP Backend & Dual Databases:
 * - POS Database (noahvellepandan_pos): Catalog, Products, Variations, Inventory
 * - Web Database (noahvelle_web): Customer Auth, Orders, Reviews, Newsletter
 */

(function () {
  'use strict';

  // Base API path determination
  function getApiBase() {
    const pathname = window.location.pathname;

    // Check if running under XAMPP (e.g. /Noahwell_Web/ or /noahwell_web/ or /noahvelle_web/)
    const match = pathname.match(/\/(noah[vw]ell?e?_?web)\//i);
    if (match) {
      const idx = match.index;
      return pathname.substring(0, idx + match[0].length) + 'backend/api/';
    }
    if (pathname.includes('/pages/')) {
      return '../backend/api/';
    }
    return 'backend/api/';
  }

  const API_BASE = getApiBase();

  async function request(endpoint, options = {}) {
    const url = endpoint.startsWith('http') ? endpoint : `${API_BASE}${endpoint}`;
    const defaultHeaders = {
      'Accept': 'application/json'
    };

    if (options.body && typeof options.body === 'object' && !(options.body instanceof FormData)) {
      defaultHeaders['Content-Type'] = 'application/json';
      options.body = JSON.stringify(options.body);
    }

    options.headers = {
      ...defaultHeaders,
      ...options.headers
    };

    try {
      const res = await fetch(url, options);
      const json = await res.json();
      return json;
    } catch (err) {
      console.warn(`[NoahvelleAPI] Request failed for ${url}:`, err);
      return { status: 'error', message: err.message, networkError: true };
    }
  }

  window.NoahvelleAPI = {
    BASE_URL: API_BASE,

    // 1. PRODUCTS & CATEGORIES (from noahvellepandan_pos)
    async getProducts(params = {}) {
      const query = new URLSearchParams(params).toString();
      return await request(`products.php${query ? '?' + query : ''}`);
    },

    async getProduct(id) {
      return await request(`products.php?id=${encodeURIComponent(id)}`);
    },

    async getCategories() {
      return await request('categories.php');
    },

    // 2. AUTHENTICATION & PROFILE (from noahvelle_web)
    async register(userData) {
      return await request('auth.php?action=register', {
        method: 'POST',
        body: userData
      });
    },

    async login(email, password) {
      return await request('auth.php?action=login', {
        method: 'POST',
        body: { email, password }
      });
    },

    async checkAuth() {
      return await request('auth.php?action=check');
    },

    async logout() {
      return await request('auth.php?action=logout', { method: 'POST' });
    },

    async updateProfile(profileData) {
      return await request('auth.php?action=update_profile', {
        method: 'POST',
        body: profileData
      });
    },

    async changePassword(currentPassword, newPassword) {
      return await request('auth.php?action=change_password', {
        method: 'POST',
        body: { current_password: currentPassword, new_password: newPassword }
      });
    },

    async deleteAccount() {
      return await request('auth.php?action=delete_account', {
        method: 'POST'
      });
    },

    // 3. ORDERS & CHECKOUT (from noahvelle_web + decrement POS stock)
    async createOrder(orderData) {
      return await request('orders.php', {
        method: 'POST',
        body: orderData
      });
    },

    async getOrder(orderNumberOrId) {
      return await request(`orders.php?order_number=${encodeURIComponent(orderNumberOrId)}`);
    },

    async getMyOrders() {
      return await request('orders.php');
    },

    // 4. NEWSLETTER & REVIEWS (from noahvelle_web)
    async subscribeNewsletter(email) {
      return await request('newsletter.php', {
        method: 'POST',
        body: { email }
      });
    },

    async getProductReviews(productId) {
      return await request(`reviews.php?product_id=${encodeURIComponent(productId)}`);
    },

    async submitReview(reviewData) {
      return await request('reviews.php', {
        method: 'POST',
        body: reviewData
      });
    }
  };

})();

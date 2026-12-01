/**
 * NOAHVELLE — Admin Panel Controller (panel.js / admin.js)
 * All requests go through backend/api/admin.php with session verification.
 */

(function () {
  'use strict';

  const API = 'backend/api/admin.php';
  let cachedCategories = [];
  let cachedProducts = [];
  let cachedOrders = [];
  let cachedNewsletter = [];

  function escapeHtml(str) {
    return String(str ?? '').replace(/[&<>"']/g, s => ({
      '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
    }[s]));
  }

  function fmtMoney(n) {
    return 'LKR ' + (Number(n) || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
  }

  function fmtDate(d) {
    if (!d) return '—';
    const dt = new Date(String(d).replace(' ', 'T'));
    if (isNaN(dt.getTime())) return d;
    return dt.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
  }

  function showToast(msg) {
    const el = document.getElementById('admin-toast');
    if (!el) return;
    el.textContent = msg;
    el.classList.add('show');
    clearTimeout(el._timer);
    el._timer = setTimeout(() => el.classList.remove('show'), 3200);
  }

  async function apiGet(action, params = {}) {
    const qs = new URLSearchParams({ action, ...params }).toString();
    const res = await fetch(`${API}?${qs}`, { credentials: 'same-origin' });
    if (res.status === 401 || res.status === 403) {
      window.location.replace('pandan.html');
      throw new Error('Unauthorized');
    }
    return await res.json();
  }

  async function apiPost(action, body = {}) {
    const res = await fetch(`${API}?action=${encodeURIComponent(action)}`, {
      method: 'POST',
      credentials: 'same-origin',
      headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
      body: JSON.stringify(body)
    });
    if (res.status === 401 || res.status === 403) {
      window.location.replace('pandan.html');
      throw new Error('Unauthorized');
    }
    return await res.json();
  }

  // Modal helpers
  function openModal(title, html) {
    document.getElementById('admin-modal-title').textContent = title;
    document.getElementById('admin-modal-body').innerHTML = html;
    document.getElementById('admin-modal-backdrop').classList.add('open');
  }

  function closeModal() {
    document.getElementById('admin-modal-backdrop').classList.remove('open');
  }

  const SECTION_TITLES = {
    overview: 'Dashboard Overview',
    orders: 'Web Orders',
    products: 'Products & Photos',
    categories: 'Categories',
    offers: 'Product Offers',
    seasonal: 'Seasonal Effects',
    shipping: 'Shipping Fee Rules',
    customers: 'Customers & Admins',
    reviews: 'Customer Reviews',
    newsletter: 'Newsletter Subscribers',
    messages: 'Contact Messages'
  };

  window.switchAdminSection = function (sec) {
    document.querySelectorAll('.sidebar-link').forEach(btn => {
      btn.classList.toggle('active', btn.dataset.section === sec);
    });
    document.querySelectorAll('.admin-section').forEach(el => {
      el.classList.toggle('active', el.id === `sec-${sec}`);
    });
    const titleEl = document.getElementById('topbar-title');
    if (titleEl) titleEl.textContent = SECTION_TITLES[sec] || 'Dashboard';

    // Close mobile sidebar
    document.getElementById('admin-sidebar')?.classList.remove('open');

    if (sec === 'overview') loadDashboard();
    if (sec === 'orders') loadOrders();
    if (sec === 'products') loadProducts();
    if (sec === 'categories') loadCategories();
    if (sec === 'customers') loadCustomers();
    if (sec === 'reviews') loadReviews();
    if (sec === 'newsletter') loadNewsletter();
    if (sec === 'messages') loadMessages();
  };

  // ------------------------------------------------------------------
  // 1. OVERVIEW
  // ------------------------------------------------------------------
  async function loadDashboard() {
    const res = await apiGet('dashboard');
    if (res.status !== 'success') return;
    const s = res.stats;

    const pendingBadge = document.getElementById('badge-pending-orders');
    if (pendingBadge) {
      pendingBadge.textContent = s.pending_orders;
      pendingBadge.style.display = s.pending_orders > 0 ? 'inline-block' : 'none';
    }
    const msgBadge = document.getElementById('badge-unread-msgs');
    if (msgBadge) {
      msgBadge.textContent = s.unread_messages;
      msgBadge.style.display = s.unread_messages > 0 ? 'inline-block' : 'none';
    }

    document.getElementById('kpi-grid').innerHTML = `
      <div class="kpi-card">
        <div class="kpi-label">Total Revenue</div>
        <div class="kpi-value">${fmtMoney(s.total_revenue)}</div>
        <div class="kpi-sub">${s.total_orders} total web orders</div>
      </div>
      <div class="kpi-card">
        <div class="kpi-label">Pending Orders</div>
        <div class="kpi-value">${s.pending_orders}</div>
        <div class="kpi-sub">Awaiting processing</div>
      </div>
      <div class="kpi-card">
        <div class="kpi-label">Active Products</div>
        <div class="kpi-value">${s.active_products} <span style="font-size:0.9rem;color:#756d63;">/ ${s.total_products}</span></div>
        <div class="kpi-sub">${s.low_stock_count} low-stock variants</div>
      </div>
      <div class="kpi-card">
        <div class="kpi-label">Customers &amp; Subscribers</div>
        <div class="kpi-value">${s.customers_count}</div>
        <div class="kpi-sub">${s.newsletter_count} newsletter subscribers</div>
      </div>
    `;

    const recentBody = document.getElementById('overview-recent-orders');
    if (!res.recent_orders || res.recent_orders.length === 0) {
      recentBody.innerHTML = '<tr><td colspan="4" style="text-align:center;color:#756d63;">No orders yet.</td></tr>';
    } else {
      recentBody.innerHTML = res.recent_orders.map(o => `
        <tr>
          <td><strong>#${escapeHtml(o.order_number)}</strong></td>
          <td>${escapeHtml(o.customer_name)}</td>
          <td>${fmtMoney(o.total_amount)}</td>
          <td><span class="badge badge-${escapeHtml(o.order_status)}">${escapeHtml(o.order_status)}</span></td>
        </tr>
      `).join('');
    }

    const lowBody = document.getElementById('overview-low-stock');
    if (!res.low_stock_items || res.low_stock_items.length === 0) {
      lowBody.innerHTML = '<tr><td colspan="3" style="text-align:center;color:#756d63;">All stock levels healthy.</td></tr>';
    } else {
      lowBody.innerHTML = res.low_stock_items.map(v => `
        <tr>
          <td>${escapeHtml(v.product_name)}</td>
          <td>${escapeHtml(v.size || '')} ${escapeHtml(v.color || '')}</td>
          <td><span class="badge ${v.stock <= 0 ? 'badge-cancelled' : 'badge-pending'}">${v.stock} left</span></td>
        </tr>
      `).join('');
    }
  }

  // ------------------------------------------------------------------
  // 2. ORDERS
  // ------------------------------------------------------------------
  async function loadOrders() {
    const status = document.getElementById('orders-status-filter')?.value || 'all';
    const search = document.getElementById('orders-search')?.value.trim() || '';
    const res = await apiGet('orders', { status, search });
    if (res.status !== 'success') return;
    cachedOrders = res.data || [];

    const tbody = document.getElementById('orders-table-body');
    if (cachedOrders.length === 0) {
      tbody.innerHTML = '<tr><td colspan="8" style="text-align:center;color:#756d63;padding:28px;">No orders found.</td></tr>';
      return;
    }

    tbody.innerHTML = cachedOrders.map(o => {
      const items = o.items || [];
      const qty = items.reduce((sum, i) => sum + Number(i.quantity || 1), 0);
      return `
        <tr>
          <td><strong>#${escapeHtml(o.order_number)}</strong></td>
          <td>
            <div>${escapeHtml(o.customer_name)}</div>
            <div style="font-size:0.78rem;color:#756d63;">${escapeHtml(o.customer_email)}</div>
          </td>
          <td>${qty} item(s)</td>
          <td><strong>${fmtMoney(o.total_amount)}</strong></td>
          <td>
            <select class="select-control" style="padding:4px 8px;font-size:0.78rem;" onchange="window.updateOrderStatus(${o.id}, null, this.value)">
              ${['pending', 'paid', 'failed', 'refunded'].map(st => `<option value="${st}" ${o.payment_status === st ? 'selected' : ''}>${st.toUpperCase()}</option>`).join('')}
            </select>
          </td>
          <td>
            <select class="select-control" style="padding:4px 8px;font-size:0.78rem;" onchange="window.updateOrderStatus(${o.id}, this.value, null)">
              ${['pending', 'processing', 'shipped', 'delivered', 'cancelled'].map(st => `<option value="${st}" ${o.order_status === st ? 'selected' : ''}>${st.toUpperCase()}</option>`).join('')}
            </select>
          </td>
          <td>${fmtDate(o.created_at)}</td>
          <td>
            <button class="btn btn-outline btn-sm" onclick="window.viewOrderDetails(${o.id})">Details</button>
          </td>
        </tr>
      `;
    }).join('');
  }

  window.updateOrderStatus = async function (orderId, orderStatus, paymentStatus) {
    const payload = { order_id: orderId };
    if (orderStatus) payload.order_status = orderStatus;
    if (paymentStatus) payload.payment_status = paymentStatus;
    const res = await apiPost('update_order_status', payload);
    if (res.status === 'success') {
      showToast('Order updated.');
      loadDashboard();
    } else {
      showToast(res.message || 'Update failed.');
    }
  };

  window.viewOrderDetails = function (orderId) {
    const o = cachedOrders.find(x => Number(x.id) === Number(orderId));
    if (!o) return;
    const itemsHtml = (o.items || []).map(it => `
      <tr>
        <td>${escapeHtml(it.product_name)}</td>
        <td>${escapeHtml(it.size || '—')} / ${escapeHtml(it.color || '—')}</td>
        <td>${it.quantity}</td>
        <td>${fmtMoney(it.subtotal)}</td>
      </tr>
    `).join('');

    openModal(`Order #${o.order_number}`, `
      <div style="margin-bottom:16px;font-size:0.9rem;line-height:1.6;">
        <p><strong>Customer:</strong> ${escapeHtml(o.customer_name)} (${escapeHtml(o.customer_email)})</p>
        <p><strong>Phone:</strong> ${escapeHtml(o.customer_phone)}</p>
        <p><strong>Delivery:</strong> ${escapeHtml(o.shipping_address)}, ${escapeHtml(o.city)} ${escapeHtml(o.postal_code || '')}</p>
        <p><strong>Payment Method:</strong> ${escapeHtml((o.payment_method || '').toUpperCase())}</p>
        ${o.notes ? `<p><strong>Notes:</strong> ${escapeHtml(o.notes)}</p>` : ''}
      </div>
      <table class="admin-table">
        <thead><tr><th>Product</th><th>Variant</th><th>Qty</th><th>Subtotal</th></tr></thead>
        <tbody>${itemsHtml}</tbody>
      </table>
      <div style="margin-top:16px;text-align:right;font-size:0.95rem;">
        <div>Subtotal: ${fmtMoney(o.subtotal)}</div>
        <div>Shipping: ${fmtMoney(o.shipping_fee)}</div>
        <div style="font-size:1.1rem;margin-top:4px;"><strong>Total: ${fmtMoney(o.total_amount)}</strong></div>
      </div>
    `);
  };

  // ------------------------------------------------------------------
  // 3. PRODUCTS & PHOTOS
  // ------------------------------------------------------------------
  async function ensureCategoriesLoaded() {
    if (cachedCategories.length === 0) {
      const res = await apiGet('categories');
      if (res.status === 'success') {
        cachedCategories = res.data || [];
      }
    }
    const filter = document.getElementById('products-cat-filter');
    if (filter && filter.options.length <= 1) {
      cachedCategories.forEach(c => {
        const opt = document.createElement('option');
        opt.value = c.id;
        opt.textContent = c.name;
        filter.appendChild(opt);
      });
    }
  }

  async function loadProducts() {
    await ensureCategoriesLoaded();
    const search = document.getElementById('products-search')?.value.trim() || '';
    const categoryId = document.getElementById('products-cat-filter')?.value || '0';
    const res = await apiGet('products', { search, category_id: categoryId });
    if (res.status !== 'success') return;
    cachedProducts = res.data || [];

    const tbody = document.getElementById('products-table-body');
    if (cachedProducts.length === 0) {
      tbody.innerHTML = '<tr><td colspan="7" style="text-align:center;color:#756d63;padding:28px;">No products found.</td></tr>';
      return;
    }

    tbody.innerHTML = cachedProducts.map(p => `
      <tr>
        <td>
          <img class="prod-thumb" src="backend/api/image.php?id=${p.id}&t=${Date.now()}" alt="${escapeHtml(p.name)}" onerror="this.src='backend/api/image.php?fallback=1'" />
        </td>
        <td>
          <strong>${escapeHtml(p.name)}</strong>
          <div style="font-size:0.75rem;color:#756d63;">ID #${p.id} &bull; ${escapeHtml(p.brand || 'NOAHVELLE')}</div>
        </td>
        <td>${escapeHtml(p.category_name || 'Uncategorized')}</td>
        <td>${fmtMoney(p.price)}</td>
        <td>
          <button class="btn btn-outline btn-sm" onclick="window.openStockModal(${p.id})">${Number(p.total_stock)} in stock (${p.variation_count})</button>
        </td>
        <td>
          <span class="badge badge-${escapeHtml(p.status)}">${escapeHtml(p.status)}</span>
        </td>
        <td>
          <div class="toolbar">
            <button class="btn btn-outline btn-sm" onclick="window.openProductModal(${p.id})">Edit</button>
            <button class="btn btn-gold btn-sm" onclick="window.openUploadPhotoModal(${p.id})">Photo</button>
            <button class="btn btn-outline btn-sm" onclick="window.toggleProductStatus(${p.id}, '${p.status === 'active' ? 'inactive' : 'active'}')">
              ${p.status === 'active' ? 'Disable' : 'Enable'}
            </button>
          </div>
        </td>
      </tr>
    `).join('');
  }

  window.openProductModal = async function (productId = 0) {
    await ensureCategoriesLoaded();
    const p = productId ? cachedProducts.find(x => Number(x.id) === Number(productId)) : null;
    const catOptions = cachedCategories.map(c =>
      `<option value="${c.id}" ${p && Number(p.category_id) === Number(c.id) ? 'selected' : ''}>${escapeHtml(c.name)}</option>`
    ).join('');

    let currentImages = p && Array.isArray(p.images) ? [...p.images] : [];
    let pendingNewFiles = [];

    openModal(p ? `Edit Product #${p.id}` : 'Add New Product', `
      <form id="admin-product-form">
        <input type="hidden" id="pf-id" value="${p ? p.id : 0}" />
        <div class="form-field">
          <label>Product Name *</label>
          <input type="text" id="pf-name" class="input-control" required value="${escapeHtml(p ? p.name : '')}" />
        </div>
        <div class="form-grid">
          <div class="form-field">
            <label>Category</label>
            <select id="pf-cat" class="select-control">${catOptions}</select>
          </div>
          <div class="form-field">
            <label>Brand</label>
            <input type="text" id="pf-brand" class="input-control" value="${escapeHtml(p ? (p.brand || 'NOAHVELLE') : 'NOAHVELLE')}" />
          </div>
        </div>
        <div class="form-grid">
          <div class="form-field">
            <label>Selling Price (LKR) *</label>
            <input type="number" step="0.01" id="pf-price" class="input-control" required value="${p ? p.price : ''}" />
          </div>
          <div class="form-field">
            <label>Cost (LKR)</label>
            <input type="number" step="0.01" id="pf-cost" class="input-control" value="${p ? p.cost : '0'}" />
          </div>
        </div>
        ${!p ? `
        <div class="form-grid">
          <div class="form-field">
            <label>Initial Size</label>
            <input type="text" id="pf-size" class="input-control" value="UK 10" />
          </div>
          <div class="form-field">
            <label>Initial Stock</label>
            <input type="number" id="pf-stock" class="input-control" value="10" />
          </div>
        </div>` : ''}

        <!-- Multi-Image Device Uploader (Max 5) -->
        <div class="form-field">
          <div class="multi-img-header">
            <label style="margin-bottom:0;">Product Images (Max 5)</label>
            <span class="multi-img-count" id="pf-img-count">0 / 5 images</span>
          </div>
          <div class="multi-img-grid" id="pf-multi-img-grid"></div>
          <div class="multi-img-upload-bar">
            <input type="file" id="pf-multi-file-input" accept="image/jpeg,image/png,image/webp" multiple class="input-control" style="flex:1;padding:6px 10px;" />
            <span id="pf-upload-status" style="font-size:0.78rem;color:#756d63;"></span>
          </div>
        </div>

        <input type="hidden" id="pf-image" value="${escapeHtml(p ? (p.image_url || '') : '')}" />

        <div class="form-field">
          <label>Description</label>
          <textarea id="pf-desc" rows="3" class="textarea-control">${escapeHtml(p ? (p.description || '') : '')}</textarea>
        </div>
        <div class="form-field">
          <label>Status</label>
          <select id="pf-status" class="select-control">
            <option value="active" ${!p || p.status === 'active' ? 'selected' : ''}>Active (Visible on Website)</option>
            <option value="inactive" ${p && p.status === 'inactive' ? 'selected' : ''}>Inactive (Hidden)</option>
          </select>
        </div>
        <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:18px;">
          <button type="button" class="btn btn-outline" onclick="document.getElementById('admin-modal-close').click()">Cancel</button>
          <button type="submit" class="btn btn-primary" id="pf-save-btn">Save Product</button>
        </div>
      </form>
    `);

    const gridEl = document.getElementById('pf-multi-img-grid');
    const countEl = document.getElementById('pf-img-count');
    const fileInput = document.getElementById('pf-multi-file-input');
    const statusEl = document.getElementById('pf-upload-status');
    const hiddenImgInput = document.getElementById('pf-image');

    async function moveSlot(fromIdx, toIdx) {
      if (fromIdx < 0 || toIdx < 0) return;
      if (p) {
        if (fromIdx >= currentImages.length || toIdx >= currentImages.length) return;
        const [moved] = currentImages.splice(fromIdx, 1);
        currentImages.splice(toIdx, 0, moved);
        p.images = currentImages;
        hiddenImgInput.value = currentImages[0] ? currentImages[0].image_path : '';
        renderImageSlots();

        const res = await apiPost('reorder_product_images', {
          product_id: p.id,
          image_ids: currentImages.map(img => img.id)
        });
        if (res.status === 'success') {
          currentImages = res.images || currentImages;
          p.images = currentImages;
          showToast('Image order updated.');
          loadProducts();
        } else {
          showToast(res.message || 'Could not update order.');
        }
      } else {
        if (fromIdx >= pendingNewFiles.length || toIdx >= pendingNewFiles.length) return;
        const [moved] = pendingNewFiles.splice(fromIdx, 1);
        pendingNewFiles.splice(toIdx, 0, moved);
        renderImageSlots();
      }
    }

    function renderImageSlots() {
      const totalCount = p ? currentImages.length : pendingNewFiles.length;
      countEl.textContent = `${totalCount} / 5 images (First is primary on website)`;
      fileInput.disabled = totalCount >= 5;

      if (totalCount === 0) {
        gridEl.innerHTML = `<div class="multi-img-empty">No images uploaded yet. Select up to 5 images from your device below.</div>`;
        return;
      }

      if (p) {
        gridEl.innerHTML = currentImages.map((img, idx) => `
          <div class="multi-img-slot" draggable="true" data-slot-index="${idx}">
            <img src="backend/api/image.php?img_id=${img.id}&t=${Date.now()}" alt="Product image ${idx + 1}" onerror="this.src='backend/api/image.php?fallback=1'" />
            <span class="slot-order-badge ${idx === 0 ? 'slot-primary-badge' : ''}">${idx === 0 ? '★ #1 Primary' : `#${idx + 1}`}</span>
            <button type="button" class="slot-remove-btn" data-img-id="${img.id}" title="Remove image">&times;</button>
            <div class="slot-reorder-bar">
              <button type="button" class="slot-move-btn slot-move-prev" data-index="${idx}" ${idx === 0 ? 'disabled' : ''} title="Move Left / Show Earlier">&larr;</button>
              ${idx !== 0 ? `<button type="button" class="slot-make-primary-btn" data-index="${idx}" title="Set as 1st (Primary)">Make 1st</button>` : `<span style="font-size:0.55rem;color:#c9b99a;text-transform:uppercase;letter-spacing:0.06em;flex:1;text-align:center;">Primary</span>`}
              <button type="button" class="slot-move-btn slot-move-next" data-index="${idx}" ${idx === totalCount - 1 ? 'disabled' : ''} title="Move Right / Show Later">&rarr;</button>
            </div>
          </div>
        `).join('');

        gridEl.querySelectorAll('.slot-remove-btn').forEach(btn => {
          btn.addEventListener('click', async (e) => {
            e.stopPropagation();
            const imgId = Number(btn.dataset.imgId);
            const res = await apiPost('delete_product_image', { product_id: p.id, image_id: imgId });
            if (res.status === 'success') {
              currentImages = res.images || [];
              p.images = currentImages;
              hiddenImgInput.value = currentImages[0] ? currentImages[0].image_path : '';
              renderImageSlots();
              loadProducts();
              showToast('Image removed.');
            } else {
              showToast(res.message || 'Could not remove image.');
            }
          });
        });

        gridEl.querySelectorAll('.slot-move-prev').forEach(btn => {
          btn.addEventListener('click', (e) => {
            e.stopPropagation();
            const idx = Number(btn.dataset.index);
            moveSlot(idx, idx - 1);
          });
        });

        gridEl.querySelectorAll('.slot-move-next').forEach(btn => {
          btn.addEventListener('click', (e) => {
            e.stopPropagation();
            const idx = Number(btn.dataset.index);
            moveSlot(idx, idx + 1);
          });
        });

        gridEl.querySelectorAll('.slot-make-primary-btn').forEach(btn => {
          btn.addEventListener('click', (e) => {
            e.stopPropagation();
            const idx = Number(btn.dataset.index);
            moveSlot(idx, 0);
          });
        });
      } else {
        gridEl.innerHTML = pendingNewFiles.map((file, idx) => `
          <div class="multi-img-slot" draggable="true" data-slot-index="${idx}">
            <img src="${URL.createObjectURL(file)}" alt="Preview ${idx + 1}" />
            <span class="slot-order-badge ${idx === 0 ? 'slot-primary-badge' : ''}">${idx === 0 ? '★ #1 Primary' : `#${idx + 1}`}</span>
            <button type="button" class="slot-remove-btn" data-pending-idx="${idx}" title="Remove">&times;</button>
            <div class="slot-reorder-bar">
              <button type="button" class="slot-move-btn slot-move-prev" data-index="${idx}" ${idx === 0 ? 'disabled' : ''} title="Move Left">&larr;</button>
              ${idx !== 0 ? `<button type="button" class="slot-make-primary-btn" data-index="${idx}" title="Set as 1st">Make 1st</button>` : `<span style="font-size:0.55rem;color:#c9b99a;text-transform:uppercase;letter-spacing:0.06em;flex:1;text-align:center;">Primary</span>`}
              <button type="button" class="slot-move-btn slot-move-next" data-index="${idx}" ${idx === totalCount - 1 ? 'disabled' : ''} title="Move Right">&rarr;</button>
            </div>
          </div>
        `).join('');

        gridEl.querySelectorAll('.slot-remove-btn').forEach(btn => {
          btn.addEventListener('click', (e) => {
            e.stopPropagation();
            pendingNewFiles.splice(Number(btn.dataset.pendingIdx), 1);
            renderImageSlots();
          });
        });

        gridEl.querySelectorAll('.slot-move-prev').forEach(btn => {
          btn.addEventListener('click', (e) => {
            e.stopPropagation();
            const idx = Number(btn.dataset.index);
            moveSlot(idx, idx - 1);
          });
        });

        gridEl.querySelectorAll('.slot-move-next').forEach(btn => {
          btn.addEventListener('click', (e) => {
            e.stopPropagation();
            const idx = Number(btn.dataset.index);
            moveSlot(idx, idx + 1);
          });
        });

        gridEl.querySelectorAll('.slot-make-primary-btn').forEach(btn => {
          btn.addEventListener('click', (e) => {
            e.stopPropagation();
            const idx = Number(btn.dataset.index);
            moveSlot(idx, 0);
          });
        });
      }

      // Drag and Drop reordering
      let draggedSlotIndex = null;
      gridEl.querySelectorAll('.multi-img-slot').forEach(slot => {
        slot.addEventListener('dragstart', (e) => {
          draggedSlotIndex = Number(slot.dataset.slotIndex);
          slot.classList.add('is-dragging');
          if (e.dataTransfer) {
            e.dataTransfer.effectAllowed = 'move';
            e.dataTransfer.setData('text/plain', String(draggedSlotIndex));
          }
        });
        slot.addEventListener('dragover', (e) => {
          e.preventDefault();
          if (e.dataTransfer) e.dataTransfer.dropEffect = 'move';
          slot.classList.add('drag-over');
        });
        slot.addEventListener('dragleave', () => {
          slot.classList.remove('drag-over');
        });
        slot.addEventListener('drop', (e) => {
          e.preventDefault();
          slot.classList.remove('drag-over');
          const targetIndex = Number(slot.dataset.slotIndex);
          if (draggedSlotIndex !== null && !isNaN(draggedSlotIndex) && draggedSlotIndex !== targetIndex) {
            moveSlot(draggedSlotIndex, targetIndex);
          }
        });
        slot.addEventListener('dragend', () => {
          slot.classList.remove('is-dragging');
          gridEl.querySelectorAll('.multi-img-slot').forEach(s => s.classList.remove('drag-over'));
          draggedSlotIndex = null;
        });
      });
    }

    renderImageSlots();

    fileInput.addEventListener('change', async () => {
      const selected = Array.from(fileInput.files || []);
      if (!selected.length) return;

      if (p) {
        const remaining = 5 - currentImages.length;
        if (selected.length > remaining) {
          showToast(`You can only add ${remaining} more image(s) (max 5 total).`);
          fileInput.value = '';
          return;
        }
        statusEl.textContent = 'Uploading...';
        const fd = new FormData();
        fd.append('product_id', p.id);
        selected.forEach(f => fd.append('images[]', f));

        try {
          const r = await fetch(`${API}?action=upload_product_images`, {
            method: 'POST',
            credentials: 'same-origin',
            body: fd
          });
          const res = await r.json();
          if (res.status === 'success') {
            currentImages = res.images || [];
            p.images = currentImages;
            hiddenImgInput.value = currentImages[0] ? currentImages[0].image_path : '';
            renderImageSlots();
            loadProducts();
            showToast(res.message || 'Images uploaded!');
          } else {
            showToast(res.message || 'Upload failed.');
          }
        } finally {
          statusEl.textContent = '';
          fileInput.value = '';
        }
      } else {
        const remaining = 5 - pendingNewFiles.length;
        if (selected.length > remaining) {
          showToast(`Maximum 5 images allowed. Only the first ${remaining} will be kept.`);
        }
        pendingNewFiles.push(...selected.slice(0, remaining));
        fileInput.value = '';
        renderImageSlots();
      }
    });

    document.getElementById('admin-product-form').addEventListener('submit', async (e) => {
      e.preventDefault();
      const saveBtn = document.getElementById('pf-save-btn');
      saveBtn.disabled = true;
      saveBtn.textContent = 'Saving...';

      try {
        const payload = {
          id: Number(document.getElementById('pf-id').value),
          name: document.getElementById('pf-name').value.trim(),
          category_id: Number(document.getElementById('pf-cat').value),
          brand: document.getElementById('pf-brand').value.trim(),
          price: Number(document.getElementById('pf-price').value),
          cost: Number(document.getElementById('pf-cost').value) || 0,
          image_url: hiddenImgInput.value.trim(),
          description: document.getElementById('pf-desc').value.trim(),
          status: document.getElementById('pf-status').value
        };
        if (!p) {
          payload.default_size = document.getElementById('pf-size').value.trim();
          payload.default_stock = Number(document.getElementById('pf-stock').value) || 0;
        }
        const res = await apiPost('save_product', payload);
        if (res.status === 'success') {
          if (!p && res.id && pendingNewFiles.length > 0) {
            const fd = new FormData();
            fd.append('product_id', res.id);
            pendingNewFiles.forEach(f => fd.append('images[]', f));
            await fetch(`${API}?action=upload_product_images`, {
              method: 'POST',
              credentials: 'same-origin',
              body: fd
            });
          }
          closeModal();
          showToast(res.message || 'Product saved.');
          loadProducts();
        } else {
          showToast(res.message || 'Failed to save product.');
        }
      } finally {
        saveBtn.disabled = false;
        saveBtn.textContent = 'Save Product';
      }
    });
  };

  window.openUploadPhotoModal = function (productId) {
    window.openProductModal(productId);
  };

  window.openStockModal = function (productId) {
    const p = cachedProducts.find(x => Number(x.id) === Number(productId));
    if (!p) return;
    const rows = (p.variations || []).map(v => `
      <tr>
        <td>${escapeHtml(v.size || '—')}</td>
        <td>${escapeHtml(v.color || '—')}</td>
        <td>${escapeHtml(v.sku || '—')}</td>
        <td>
          <input type="number" min="0" value="${v.stock}" id="var-stock-${escapeHtml(v.id)}" class="input-control" style="width:90px;padding:5px 8px;" />
        </td>
        <td>
          <button class="btn btn-primary btn-sm" onclick="window.saveVariationStock('${escapeHtml(v.id)}')">Save</button>
        </td>
      </tr>
    `).join('');

    openModal(`Inventory — ${p.name}`, `
      <table class="admin-table">
        <thead><tr><th>Size</th><th>Color</th><th>SKU</th><th>Stock</th><th></th></tr></thead>
        <tbody>${rows || '<tr><td colspan="5">No variations found.</td></tr>'}</tbody>
      </table>
    `);
  };

  window.saveVariationStock = async function (variationId) {
    const input = document.getElementById(`var-stock-${variationId}`);
    if (!input) return;
    const res = await apiPost('update_variation_stock', { variation_id: variationId, stock: Number(input.value) });
    if (res.status === 'success') {
      showToast('Stock updated.');
      loadProducts();
    } else {
      showToast(res.message || 'Failed.');
    }
  };

  window.toggleProductStatus = async function (id, newStatus) {
    const res = await apiPost('toggle_product_status', { id, status: newStatus });
    if (res.status === 'success') {
      showToast(`Product set to ${newStatus}.`);
      loadProducts();
    }
  };

  // ------------------------------------------------------------------
  // 4. CATEGORIES
  // ------------------------------------------------------------------
  async function loadCategories() {
    const res = await apiGet('categories');
    if (res.status !== 'success') return;
    cachedCategories = res.data || [];
    const tbody = document.getElementById('categories-table-body');
    tbody.innerHTML = cachedCategories.map(c => `
      <tr>
        <td>#${c.id}</td>
        <td><strong>${escapeHtml(c.name)}</strong></td>
        <td>${escapeHtml(c.description || '—')}</td>
        <td>${c.product_count}</td>
        <td><button class="btn btn-outline btn-sm" onclick="window.openCategoryModal(${c.id})">Edit</button></td>
      </tr>
    `).join('');
  }

  window.openCategoryModal = function (catId = 0) {
    const c = catId ? cachedCategories.find(x => Number(x.id) === Number(catId)) : null;
    openModal(c ? 'Edit Category' : 'Add Category', `
      <form id="admin-cat-form">
        <input type="hidden" id="cf-id" value="${c ? c.id : 0}" />
        <div class="form-field">
          <label>Category Name *</label>
          <input type="text" id="cf-name" class="input-control" required value="${escapeHtml(c ? c.name : '')}" />
        </div>
        <div class="form-field">
          <label>Description</label>
          <textarea id="cf-desc" rows="3" class="textarea-control">${escapeHtml(c ? (c.description || '') : '')}</textarea>
        </div>
        <div style="display:flex;justify-content:flex-end;gap:10px;">
          <button type="button" class="btn btn-outline" onclick="document.getElementById('admin-modal-close').click()">Cancel</button>
          <button type="submit" class="btn btn-primary">Save Category</button>
        </div>
      </form>
    `);
    document.getElementById('admin-cat-form').addEventListener('submit', async (e) => {
      e.preventDefault();
      const res = await apiPost('save_category', {
        id: Number(document.getElementById('cf-id').value),
        name: document.getElementById('cf-name').value.trim(),
        description: document.getElementById('cf-desc').value.trim()
      });
      if (res.status === 'success') {
        closeModal();
        showToast(res.message || 'Saved.');
        cachedCategories = [];
        loadCategories();
      } else {
        showToast(res.message || 'Failed.');
      }
    });
  };

  // ------------------------------------------------------------------
  // 5. CUSTOMERS & ADMINS
  // ------------------------------------------------------------------
  async function loadCustomers() {
    const res = await apiGet('customers');
    if (res.status !== 'success') return;
    const users = res.data || [];
    const tbody = document.getElementById('customers-table-body');
    tbody.innerHTML = users.map(u => `
      <tr>
        <td>
          <strong>${escapeHtml(u.first_name)} ${escapeHtml(u.last_name)}</strong>
          ${u.username ? `<div style="font-size:0.75rem;color:#756d63;">@${escapeHtml(u.username)}</div>` : ''}
        </td>
        <td>${escapeHtml(u.email)}</td>
        <td>${escapeHtml(u.phone || '—')}<div style="font-size:0.75rem;color:#756d63;">${escapeHtml(u.city || '')}</div></td>
        <td><span class="badge ${u.role === 'admin' ? 'badge-processing' : 'badge-pending'}">${escapeHtml(u.role)}</span></td>
        <td>${u.orders_count}</td>
        <td>${fmtMoney(u.total_spent)}</td>
        <td><span class="badge ${Number(u.is_active) ? 'badge-active' : 'badge-inactive'}">${Number(u.is_active) ? 'Active' : 'Disabled'}</span></td>
        <td>
          <button class="btn btn-outline btn-sm" onclick="window.toggleUserActive(${u.id}, ${Number(u.is_active) ? 0 : 1})">
            ${Number(u.is_active) ? 'Disable' : 'Enable'}
          </button>
        </td>
      </tr>
    `).join('');
  }

  window.toggleUserActive = async function (userId, isActive) {
    const res = await apiPost('toggle_user_active', { user_id: userId, is_active: isActive });
    if (res.status === 'success') {
      showToast('User status updated.');
      loadCustomers();
    } else {
      showToast(res.message || 'Failed.');
    }
  };

  window.openNewAdminModal = function () {
    openModal('Create Administrator Account', `
      <form id="new-admin-form">
        <div class="form-grid">
          <div class="form-field">
            <label>First Name *</label>
            <input type="text" id="af-first" class="input-control" required />
          </div>
          <div class="form-field">
            <label>Last Name</label>
            <input type="text" id="af-last" class="input-control" />
          </div>
        </div>
        <div class="form-grid">
          <div class="form-field">
            <label>Admin Username *</label>
            <input type="text" id="af-username" class="input-control" required placeholder="e.g. dulaj_admin" />
          </div>
          <div class="form-field">
            <label>Admin Email *</label>
            <input type="email" id="af-email" class="input-control" required placeholder="admin@noahvelle.com" />
          </div>
        </div>
        <div class="form-field">
          <label>Password (min 8 chars) *</label>
          <input type="password" id="af-pass" class="input-control" minlength="8" required />
        </div>
        <div style="display:flex;justify-content:flex-end;gap:10px;">
          <button type="button" class="btn btn-outline" onclick="document.getElementById('admin-modal-close').click()">Cancel</button>
          <button type="submit" class="btn btn-primary">Create Admin</button>
        </div>
      </form>
    `);
    document.getElementById('new-admin-form').addEventListener('submit', async (e) => {
      e.preventDefault();
      const res = await apiPost('create_admin', {
        first_name: document.getElementById('af-first').value.trim(),
        last_name: document.getElementById('af-last').value.trim(),
        username: document.getElementById('af-username').value.trim(),
        email: document.getElementById('af-email').value.trim(),
        password: document.getElementById('af-pass').value
      });
      if (res.status === 'success') {
        closeModal();
        showToast('Administrator created.');
        loadCustomers();
      } else {
        showToast(res.message || 'Failed.');
      }
    });
  };

  // ------------------------------------------------------------------
  // 6. REVIEWS (PRODUCT-WISE & MAX 5 WEBSITE FEATURED)
  // ------------------------------------------------------------------
  let cachedReviewProducts = [];
  let currentReviewProductId = null;

  function renderReviewProductsTable(query = '') {
    const tbody = document.getElementById('reviews-products-table-body');
    if (!tbody) return;
    const q = (query || '').trim().toLowerCase();
    const rows = q
      ? cachedReviewProducts.filter(p =>
          (p.name || '').toLowerCase().includes(q) ||
          String(p.product_id).includes(q) ||
          (p.category || '').toLowerCase().includes(q)
        )
      : cachedReviewProducts;

    if (rows.length === 0) {
      tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;color:#756d63;padding:28px;">No matching products found.</td></tr>';
      return;
    }

    tbody.innerHTML = rows.map(p => `
      <tr style="cursor:pointer;" onclick="window.openProductReviews(${p.product_id})">
        <td>
          <div style="display:flex;align-items:center;gap:12px;">
            <img src="${escapeHtml(p.image)}" alt="" style="width:42px;height:52px;object-fit:cover;border-radius:4px;background:#f4f1ec;" onerror="this.style.visibility='hidden'" />
            <div>
              <strong>${escapeHtml(p.name)}</strong>
              <div style="font-size:0.75rem;color:#756d63;">ID #${p.product_id}</div>
            </div>
          </div>
        </td>
        <td>${escapeHtml(p.category || '—')}</td>
        <td>
          <strong>${p.total_reviews}</strong>
          ${p.pending_count > 0 ? `<span class="badge badge-pending" style="margin-left:6px;">${p.pending_count} pending</span>` : ''}
        </td>
        <td>${p.total_reviews > 0 ? `${'★'.repeat(Math.round(p.avg_rating || 5))} <span style="color:#756d63;font-size:0.8rem;">(${p.avg_rating})</span>` : '<span style="color:#aaa;">No ratings</span>'}</td>
        <td>
          <span class="badge ${p.selected_count > 0 ? 'badge-approved' : 'badge-pending'}">
            ${p.selected_count} / 5 selected
          </span>
        </td>
        <td>
          <button type="button" class="btn btn-outline btn-sm" onclick="event.stopPropagation(); window.openProductReviews(${p.product_id})">
            View Reviews
          </button>
        </td>
      </tr>
    `).join('');
  }

  async function loadReviews() {
    currentReviewProductId = null;
    const prodView = document.getElementById('reviews-products-view');
    const detailView = document.getElementById('reviews-detail-view');
    if (prodView) prodView.style.display = '';
    if (detailView) detailView.style.display = 'none';

    const res = await apiGet('review_products');
    if (res.status !== 'success') return;
    cachedReviewProducts = res.data || [];

    const searchInput = document.getElementById('reviews-product-search');
    if (searchInput && searchInput.dataset.bound !== '1') {
      searchInput.dataset.bound = '1';
      searchInput.addEventListener('input', () => {
        renderReviewProductsTable(searchInput.value);
      });
    }
    renderReviewProductsTable(searchInput ? searchInput.value : '');
  }

  window.backToReviewProducts = function () {
    loadReviews();
  };

  window.openProductReviews = async function (productId) {
    currentReviewProductId = productId;
    const prodView = document.getElementById('reviews-products-view');
    const detailView = document.getElementById('reviews-detail-view');
    if (prodView) prodView.style.display = 'none';
    if (detailView) detailView.style.display = '';

    const res = await apiGet('product_reviews', { product_id: productId });
    if (res.status !== 'success') {
      showToast(res.message || 'Could not load product reviews', 'error');
      return;
    }

    const prod = res.product || {};
    const rows = res.data || [];

    const imgEl = document.getElementById('rev-detail-prod-img');
    const nameEl = document.getElementById('rev-detail-prod-name');
    const metaEl = document.getElementById('rev-detail-prod-meta');
    const counterEl = document.getElementById('rev-detail-selected-counter');

    if (imgEl) { imgEl.src = prod.image || ''; imgEl.style.visibility = prod.image ? 'visible' : 'hidden'; }
    if (nameEl) nameEl.textContent = prod.name || `Product #${productId}`;
    if (metaEl) metaEl.textContent = `ID #${productId} • ${prod.category || 'Collection'} • ${rows.length} total review${rows.length === 1 ? '' : 's'}`;
    if (counterEl) {
      const selCount = Number(prod.selected_count || 0);
      counterEl.textContent = `Selected for Website: ${selCount} / 5`;
      counterEl.className = `badge ${selCount >= 5 ? 'badge-pending' : 'badge-approved'}`;
    }

    const tbody = document.getElementById('reviews-detail-table-body');
    if (!tbody) return;

    if (rows.length === 0) {
      tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;color:#756d63;padding:32px;">No customer reviews submitted for this product yet.</td></tr>';
      return;
    }

    tbody.innerHTML = rows.map(r => {
      const isSelected = Number(r.is_selected) === 1 && r.status === 'approved';
      const dateStr = r.created_at ? new Date(r.created_at.replace(' ', 'T')).toLocaleDateString() : '';
      return `
        <tr style="${isSelected ? 'background: rgba(139, 94, 26, 0.05);' : ''}">
          <td>
            <strong>${escapeHtml(r.reviewer_name)}</strong>
            <div style="font-size:0.75rem;color:#756d63;">${escapeHtml(r.reviewer_email)}</div>
            <div style="font-size:0.72rem;color:#999;">${escapeHtml(dateStr)}${Number(r.is_verified_purchase) === 1 ? ' • ✓ Verified Buyer' : ''}</div>
          </td>
          <td>${'★'.repeat(Number(r.rating) || 5)}</td>
          <td style="max-width:300px;">
            ${r.title ? `<div style="font-weight:600;margin-bottom:3px;">${escapeHtml(r.title)}</div>` : ''}
            <div style="font-size:0.86rem;color:#4a453e;">${escapeHtml(r.comment)}</div>
          </td>
          <td><span class="badge badge-${escapeHtml(r.status)}">${escapeHtml(r.status)}</span></td>
          <td>
            <button
              type="button"
              class="btn ${isSelected ? 'btn-primary' : 'btn-outline'} btn-sm"
              onclick="window.toggleReviewSelection(${r.id}, ${productId}, ${isSelected ? 0 : 1})"
              title="${isSelected ? 'Remove from storefront display' : 'Show on storefront (max 5)'}"
            >
              ${isSelected ? '★ Featured (On Site)' : '☆ Select for Site'}
            </button>
          </td>
          <td>
            <div class="toolbar">
              ${r.status !== 'approved' ? `<button class="btn btn-outline btn-sm" onclick="window.setReviewStatus(${r.id}, 'approved')">Approve</button>` : ''}
              ${r.status !== 'rejected' ? `<button class="btn btn-outline btn-sm" onclick="window.setReviewStatus(${r.id}, 'rejected')">Reject</button>` : ''}
              <button class="btn btn-danger-outline btn-sm" onclick="window.deleteReview(${r.id})">Delete</button>
            </div>
          </td>
        </tr>
      `;
    }).join('');
  };

  window.toggleReviewSelection = async function (id, productId, isSelected) {
    const res = await apiPost('toggle_select_review', { id, is_selected: isSelected });
    if (res.status === 'success') {
      showToast(res.message || 'Updated featured review selection.');
      window.openProductReviews(productId);
    } else {
      showToast(res.message || 'Could not update selection.', 'error');
    }
  };

  window.setReviewStatus = async function (id, status) {
    const res = await apiPost('update_review_status', { id, status });
    if (res.status === 'success') {
      showToast('Review updated.');
      if (currentReviewProductId) window.openProductReviews(currentReviewProductId);
      else loadReviews();
    }
  };

  window.deleteReview = async function (id) {
    if (!confirm('Delete this review?')) return;
    const res = await apiPost('delete_review', { id });
    if (res.status === 'success') {
      showToast('Review deleted.');
      if (currentReviewProductId) window.openProductReviews(currentReviewProductId);
      else loadReviews();
    }
  };

  // ------------------------------------------------------------------
  // 7. NEWSLETTER
  // ------------------------------------------------------------------
  async function loadNewsletter() {
    const res = await apiGet('newsletter');
    if (res.status !== 'success') return;
    cachedNewsletter = res.data || [];
    const tbody = document.getElementById('newsletter-table-body');
    if (cachedNewsletter.length === 0) {
      tbody.innerHTML = '<tr><td colspan="4" style="text-align:center;color:#756d63;padding:28px;">No subscribers yet.</td></tr>';
      return;
    }
    tbody.innerHTML = cachedNewsletter.map(s => `
      <tr>
        <td><strong>${escapeHtml(s.email)}</strong></td>
        <td><span class="badge badge-${escapeHtml(s.status)}">${escapeHtml(s.status)}</span></td>
        <td>${fmtDate(s.subscribed_at)}</td>
        <td><button class="btn btn-danger-outline btn-sm" onclick="window.deleteSubscriber(${s.id})">Remove</button></td>
      </tr>
    `).join('');
  }

  window.deleteSubscriber = async function (id) {
    const res = await apiPost('delete_subscriber', { id });
    if (res.status === 'success') { showToast('Subscriber removed.'); loadNewsletter(); }
  };

  // ------------------------------------------------------------------
  // 8. MESSAGES
  // ------------------------------------------------------------------
  async function loadMessages() {
    const res = await apiGet('messages');
    if (res.status !== 'success') return;
    const msgs = res.data || [];
    const tbody = document.getElementById('messages-table-body');
    if (msgs.length === 0) {
      tbody.innerHTML = '<tr><td colspan="6" style="text-align:center;color:#756d63;padding:28px;">No messages yet.</td></tr>';
      return;
    }
    tbody.innerHTML = msgs.map(m => `
      <tr>
        <td><strong>${escapeHtml(m.name)}</strong><div style="font-size:0.75rem;color:#756d63;">${escapeHtml(m.email)}</div></td>
        <td>${escapeHtml(m.subject || '—')}</td>
        <td style="max-width:300px;">${escapeHtml(m.message)}</td>
        <td><span class="badge ${Number(m.is_read) ? 'badge-delivered' : 'badge-pending'}">${Number(m.is_read) ? 'Read' : 'Unread'}</span></td>
        <td>${fmtDate(m.created_at)}</td>
        <td>
          <div class="toolbar">
            <button class="btn btn-outline btn-sm" onclick="window.markMessageRead(${m.id}, ${Number(m.is_read) ? 0 : 1})">
              ${Number(m.is_read) ? 'Mark Unread' : 'Mark Read'}
            </button>
            <button class="btn btn-danger-outline btn-sm" onclick="window.deleteMessage(${m.id})">Delete</button>
          </div>
        </td>
      </tr>
    `).join('');
  }

  window.markMessageRead = async function (id, isRead) {
    const res = await apiPost('mark_message_read', { id, is_read: isRead });
    if (res.status === 'success') { loadMessages(); loadDashboard(); }
  };

  window.deleteMessage = async function (id) {
    if (!confirm('Delete this message?')) return;
    const res = await apiPost('delete_message', { id });
    if (res.status === 'success') { showToast('Message deleted.'); loadMessages(); }
  };

  // ------------------------------------------------------------------
  // 9. PRODUCT OFFERS
  // ------------------------------------------------------------------
  async function loadHeroOfferStatus() {
    const statusText = document.getElementById('hero-offer-status-text');
    const clearBtn = document.getElementById('clear-hero-offer-btn');
    if (!statusText) return;
    try {
      const res = await apiGet('hero_offer');
      if (res.status !== 'success') return;
      const h = res.data || {};
      if (h.active && h.discount_percent > 0) {
        statusText.innerHTML = `Active Hero Campaign: <strong>${escapeHtml(h.title || 'SEASONAL EDIT')}</strong> — <strong>UP TO ${h.discount_percent}% OFF</strong> • Ends: <strong>${escapeHtml(h.ends_at || 'Not set')}</strong>`;
        if (clearBtn) clearBtn.style.display = '';
      } else {
        statusText.innerHTML = 'No dedicated Hero Campaign set. The Offers page will derive its banner from any active individual product offers.';
        if (clearBtn) clearBtn.style.display = 'none';
      }
    } catch (e) {}
  }

  window.openBulkHeroOfferModal = async function () {
    let prods = (typeof cachedProducts !== 'undefined' && Array.isArray(cachedProducts) && cachedProducts.length) ? cachedProducts : [];
    if (!prods.length) {
      const pRes = await apiGet('products');
      if (pRes.status === 'success') prods = pRes.data || [];
    }

    const today = new Date().toISOString().split('T')[0];
    const html = `
      <form id="bulk-hero-offer-form">
        <div class="form-grid" style="display:grid;grid-template-columns:1fr 1fr;gap:12px;margin-bottom:12px;">
          <div class="form-field">
            <label>Campaign / Hero Title *</label>
            <input type="text" id="bh-title" class="input-control" value="SEASONAL EDIT" required placeholder="e.g. SEASONAL EDIT" />
          </div>
          <div class="form-field">
            <label>Discount Percentage (%) *</label>
            <input type="number" id="bh-percent" class="input-control" min="1" max="95" step="1" required placeholder="e.g. 30" />
          </div>
        </div>
        <div class="form-grid" style="display:grid;grid-template-columns:1fr 1fr 1fr;gap:12px;margin-bottom:14px;">
          <div class="form-field">
            <label>Product Badge Label</label>
            <input type="text" id="bh-badge" class="input-control" placeholder="Defaults to title" maxlength="40" />
          </div>
          <div class="form-field">
            <label>Start Date (optional)</label>
            <input type="date" id="bh-starts" class="input-control" value="${today}" />
          </div>
          <div class="form-field">
            <label>End Date (Countdown Clock) *</label>
            <input type="date" id="bh-ends" class="input-control" required min="${today}" />
          </div>
        </div>
        <div class="form-field" style="margin-bottom:8px;">
          <div style="display:flex;align-items:center;justify-content:space-between;gap:8px;margin-bottom:6px;flex-wrap:wrap;">
            <label style="margin:0;">Select Products (<span id="bh-selected-count">0</span> selected) *</label>
            <div style="display:flex;gap:6px;">
              <input type="text" id="bh-prod-search" class="input-control" placeholder="Filter products..." style="padding:4px 8px;font-size:0.8rem;width:170px;" />
              <button type="button" class="btn btn-outline btn-sm" id="bh-select-all">Select Visible</button>
              <button type="button" class="btn btn-outline btn-sm" id="bh-clear-all">Clear</button>
            </div>
          </div>
          <div id="bh-product-list" style="max-height:230px;overflow-y:auto;border:1px solid var(--admin-border,#e0d9d0);border-radius:6px;padding:6px;">
            ${prods.length === 0 ? '<p style="padding:12px;color:#756d63;text-align:center;">No active products found.</p>' : prods.map(p => `
              <label class="bh-prod-item" data-name="${escapeHtml((p.name || '').toLowerCase())}" style="display:flex;align-items:center;justify-content:space-between;gap:10px;padding:7px 8px;border-bottom:1px solid #f2eee8;cursor:pointer;font-size:0.86rem;">
                <span style="display:flex;align-items:center;gap:8px;">
                  <input type="checkbox" class="bh-prod-cb" value="${p.id}" style="width:15px;height:15px;accent-color:#1a1a1a;" />
                  <strong>${escapeHtml(p.name)}</strong>
                  <span style="color:#888;font-size:0.76rem;">#${p.id}</span>
                </span>
                <span style="color:#666;font-size:0.8rem;">LKR ${Number(p.price || 0).toLocaleString()}</span>
              </label>
            `).join('')}
          </div>
        </div>
        <div class="modal-actions" style="display:flex;justify-content:flex-end;gap:10px;margin-top:16px;">
          <button type="button" class="btn btn-outline" onclick="document.getElementById('admin-modal-close').click()">Cancel</button>
          <button type="submit" class="btn btn-primary">Apply Offer &amp; Update Hero</button>
        </div>
      </form>
    `;

    openModal('Create Seasonal Hero & Bulk Offer', html);

    const updateCount = () => {
      const cnt = document.querySelectorAll('.bh-prod-cb:checked').length;
      const el = document.getElementById('bh-selected-count');
      if (el) el.textContent = cnt;
    };
    document.querySelectorAll('.bh-prod-cb').forEach(cb => cb.addEventListener('change', updateCount));

    document.getElementById('bh-prod-search')?.addEventListener('input', (e) => {
      const q = (e.target.value || '').trim().toLowerCase();
      document.querySelectorAll('.bh-prod-item').forEach(row => {
        row.style.display = (!q || row.dataset.name.includes(q)) ? 'flex' : 'none';
      });
    });

    document.getElementById('bh-select-all')?.addEventListener('click', () => {
      document.querySelectorAll('.bh-prod-item').forEach(row => {
        if (row.style.display !== 'none') {
          const cb = row.querySelector('.bh-prod-cb');
          if (cb) cb.checked = true;
        }
      });
      updateCount();
    });

    document.getElementById('bh-clear-all')?.addEventListener('click', () => {
      document.querySelectorAll('.bh-prod-cb').forEach(cb => { cb.checked = false; });
      updateCount();
    });

    document.getElementById('bulk-hero-offer-form')?.addEventListener('submit', async (e) => {
      e.preventDefault();
      const selectedIds = Array.from(document.querySelectorAll('.bh-prod-cb:checked')).map(cb => Number(cb.value));
      if (!selectedIds.length) {
        showToast('Please select at least one product.', 'error');
        return;
      }
      const res = await apiPost('save_bulk_hero_offer', {
        title: document.getElementById('bh-title').value.trim(),
        discount_percent: Number(document.getElementById('bh-percent').value),
        badge_label: document.getElementById('bh-badge').value.trim(),
        starts_at: document.getElementById('bh-starts').value || null,
        ends_at: document.getElementById('bh-ends').value || null,
        product_ids: selectedIds
      });
      if (res.status === 'success') {
        closeModal();
        showToast(res.message || 'Hero & bulk offer applied!');
        loadOffers();
      } else {
        showToast(res.message || 'Could not apply bulk offer.', 'error');
      }
    });
  };

  async function loadOffers() {
    loadHeroOfferStatus();
    const res = await apiGet('offers');
    const tbody = document.getElementById('offers-table-body');
    if (!tbody) return;
    if (res.status !== 'success') {
      tbody.innerHTML = '<tr><td colspan="10" style="text-align:center;color:#756d63;padding:28px;">Could not load offers.</td></tr>';
      return;
    }
    const rows = res.data || [];
    if (rows.length === 0) {
      tbody.innerHTML = '<tr><td colspan="10" style="text-align:center;color:#756d63;padding:28px;">No product offers yet. Click <strong>+ Add Offer</strong> to create one.</td></tr>';
      return;
    }
    tbody.innerHTML = rows.map(o => {
      const validity = (o.starts_at || o.ends_at)
        ? `${o.starts_at ? o.starts_at : '∞'} → ${o.ends_at ? o.ends_at : '∞'}`
        : 'Always active';
      const discLabel = o.offer_type === 'percentage'
        ? `-${o.discount_value}%`
        : `LKR ${Number(o.discount_value).toLocaleString('en-US', { minimumFractionDigits: 2 })} off`;
      return `
        <tr>
          <td><strong>${escapeHtml(o.product_name)}</strong><div style="font-size:0.74rem;color:#9a8f83;">#${o.product_id}</div></td>
          <td>${escapeHtml(o.category_name)}</td>
          <td>LKR ${Number(o.base_price).toLocaleString('en-US', { minimumFractionDigits: 2 })}</td>
          <td>${escapeHtml(discLabel)}</td>
          <td style="color:#27ae60;font-weight:600;">LKR ${Number(o.offer_price).toLocaleString('en-US', { minimumFractionDigits: 2 })}<span style="margin-left:4px;font-size:0.72rem;color:#666;">(${o.discount_percent}% off)</span></td>
          <td>${o.badge_label ? `<span style="background:#1a1a1a;color:#fff;padding:2px 8px;border-radius:2px;font-size:0.72rem;letter-spacing:0.08em;">${escapeHtml(o.badge_label)}</span>` : '—'}</td>
          <td style="text-align:center;">${Number(o.is_seasonal) ? '✅' : '—'}</td>
          <td style="font-size:0.76rem;">${escapeHtml(validity)}</td>
          <td><span class="badge badge-${Number(o.is_active) ? 'active' : 'inactive'}">${Number(o.is_active) ? 'Active' : 'Paused'}</span></td>
          <td>
            <div class="toolbar">
              <button class="btn btn-outline btn-sm" onclick="window.openEditOfferModal(${o.id})">Edit</button>
              <button class="btn btn-outline btn-sm" onclick="window.toggleOffer(${o.id}, ${Number(o.is_active) ? 0 : 1})">${Number(o.is_active) ? 'Pause' : 'Activate'}</button>
              <button class="btn btn-danger-outline btn-sm" onclick="window.deleteOffer(${o.id})">Remove</button>
            </div>
          </td>
        </tr>`;
    }).join('');
  }

  function offerFormHtml(o = {}) {
    return `
      <form id="offer-form">
        <input type="hidden" id="of-id" value="${Number(o.id) || 0}">
        <div class="form-field" style="margin-bottom:14px;">
          <label>Product ID *</label>
          <input type="number" id="of-product-id" class="input-control" value="${Number(o.product_id) || ''}" min="1" required placeholder="Enter product ID from Products list" />
        </div>
        <div class="form-grid">
          <div class="form-field">
            <label>Offer Type</label>
            <select id="of-type" class="select-control">
              <option value="percentage" ${!o.offer_type || o.offer_type === 'percentage' ? 'selected' : ''}>Percentage (%)</option>
              <option value="fixed" ${o.offer_type === 'fixed' ? 'selected' : ''}>Fixed Amount (LKR)</option>
            </select>
          </div>
          <div class="form-field">
            <label>Discount Value *</label>
            <input type="number" id="of-value" class="input-control" value="${o.discount_value || ''}" min="0" step="0.01" required placeholder="e.g. 20 for 20%" />
          </div>
        </div>
        <div class="form-field" style="margin-top:14px;">
          <label>Badge Label <small style="color:#9a8f83;">(optional — shown on product cards)</small></label>
          <input type="text" id="of-badge" class="input-control" value="${escapeHtml(o.badge_label || '')}" maxlength="60" placeholder="e.g. CHRISTMAS OFFER" />
        </div>
        <div class="form-grid" style="margin-top:14px;">
          <div class="form-field">
            <label>Start Date <small style="color:#9a8f83;">(optional)</small></label>
            <input type="date" id="of-starts" class="input-control" value="${o.starts_at || ''}" />
          </div>
          <div class="form-field">
            <label>End Date <small style="color:#9a8f83;">(optional)</small></label>
            <input type="date" id="of-ends" class="input-control" value="${o.ends_at || ''}" />
          </div>
        </div>
        <div style="margin-top:14px;display:flex;gap:20px;">
          <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
            <input type="checkbox" id="of-seasonal" ${Number(o.is_seasonal) ? 'checked' : ''} style="width:15px;height:15px;accent-color:#1a1a1a;"> Seasonal offer (activates with seasonal theme)
          </label>
          <label style="display:flex;align-items:center;gap:8px;cursor:pointer;">
            <input type="checkbox" id="of-active" ${!o.id || Number(o.is_active) ? 'checked' : ''} style="width:15px;height:15px;accent-color:#1a1a1a;"> Active
          </label>
        </div>
        <div style="display:flex;justify-content:flex-end;gap:10px;margin-top:22px;">
          <button type="button" class="btn btn-outline" onclick="document.getElementById('admin-modal-close').click()">Cancel</button>
          <button type="submit" class="btn btn-primary">Save Offer</button>
        </div>
      </form>`;
  }

  window.openEditOfferModal = async function (offerId) {
    let offerData = {};
    if (offerId) {
      const res = await apiGet('offers');
      if (res.status === 'success') {
        offerData = (res.data || []).find(o => o.id === offerId) || {};
      }
    }
    openModal(offerId ? 'Edit Product Offer' : 'Add Product Offer', offerFormHtml(offerData));
    document.getElementById('offer-form').addEventListener('submit', async (e) => {
      e.preventDefault();
      const body = {
        id: parseInt(document.getElementById('of-id').value) || 0,
        product_id: parseInt(document.getElementById('of-product-id').value),
        offer_type: document.getElementById('of-type').value,
        discount_value: parseFloat(document.getElementById('of-value').value),
        badge_label: document.getElementById('of-badge').value.trim(),
        starts_at: document.getElementById('of-starts').value,
        ends_at: document.getElementById('of-ends').value,
        is_seasonal: document.getElementById('of-seasonal').checked ? 1 : 0,
        is_active: document.getElementById('of-active').checked ? 1 : 0
      };
      const res = await apiPost('save_product_offer', body);
      if (res.status === 'success') {
        closeModal(); showToast('Offer saved.'); loadOffers();
      } else {
        showToast(res.message || 'Failed to save offer.');
      }
    });
  };

  window.toggleOffer = async function (id, isActive) {
    const res = await apiPost('toggle_product_offer', { id, is_active: isActive });
    if (res.status === 'success') { showToast('Offer updated.'); loadOffers(); }
  };

  window.deleteOffer = async function (id) {
    if (!confirm('Remove this offer? The product will revert to its original price.')) return;
    const res = await apiPost('delete_product_offer', { id });
    if (res.status === 'success') { showToast('Offer removed.'); loadOffers(); }
  };

  // ------------------------------------------------------------------
  // 10. SEASONAL EFFECTS
  // ------------------------------------------------------------------
  async function loadSeasonalSettings() {
    const res = await apiGet('seasonal_settings');
    if (res.status !== 'success') return;
    const s = res.data || {};
    const effSel = document.getElementById('seasonal-effect-select');
    const snowChk = document.getElementById('seasonal-snow-toggle');
    const bannerInp = document.getElementById('seasonal-banner-text');
    if (effSel) effSel.value = s.seasonal_effect || 'none';
    if (snowChk) snowChk.checked = Boolean(s.seasonal_snow);
    if (bannerInp) bannerInp.value = s.seasonal_banner_text || '';
  }

  async function saveSeasonalSettings(e) {
    e.preventDefault();
    const statusEl = document.getElementById('seasonal-save-status');
    if (statusEl) statusEl.textContent = 'Saving…';
    const res = await apiPost('save_seasonal_settings', {
      seasonal_effect: document.getElementById('seasonal-effect-select')?.value || 'none',
      seasonal_snow: document.getElementById('seasonal-snow-toggle')?.checked ? 1 : 0,
      seasonal_banner_text: document.getElementById('seasonal-banner-text')?.value?.trim() || ''
    });
    if (res.status === 'success') {
      showToast('Seasonal settings saved.');
      if (statusEl) statusEl.textContent = 'Saved ✓';
      setTimeout(() => { if (statusEl) statusEl.textContent = ''; }, 3000);
    } else {
      showToast(res.message || 'Failed to save.');
      if (statusEl) statusEl.textContent = 'Error.';
    }
  }

  // ------------------------------------------------------------------
  // INIT
  // ------------------------------------------------------------------
  document.addEventListener('DOMContentLoaded', async () => {
    const admin = await window.__adminAuthPromise;
    if (!admin) return; // Redirect already triggered

    document.getElementById('admin-auth-gate').style.display = 'none';
    document.getElementById('admin-shell').style.display = 'flex';
    document.getElementById('admin-name-display').textContent = admin.name || admin.email;

    // Sidebar switching
    document.querySelectorAll('.sidebar-link').forEach(btn => {
      btn.addEventListener('click', () => window.switchAdminSection(btn.dataset.section));
    });

    // Mobile sidebar toggle
    document.getElementById('mobile-nav-btn')?.addEventListener('click', () => {
      document.getElementById('admin-sidebar')?.classList.toggle('open');
    });

    // Modal close
    document.getElementById('admin-modal-close')?.addEventListener('click', closeModal);
    document.getElementById('admin-modal-backdrop')?.addEventListener('click', (e) => {
      if (e.target.id === 'admin-modal-backdrop') closeModal();
    });

    // Logout
    document.getElementById('admin-logout-btn')?.addEventListener('click', async () => {
      await apiPost('logout');
      window.location.replace('pandan.html');
    });

    // Toolbar listeners
    document.getElementById('orders-refresh-btn')?.addEventListener('click', loadOrders);
    document.getElementById('orders-status-filter')?.addEventListener('change', loadOrders);
    document.getElementById('orders-search')?.addEventListener('input', loadOrders);

    document.getElementById('products-search')?.addEventListener('input', loadProducts);
    document.getElementById('products-cat-filter')?.addEventListener('change', loadProducts);
    document.getElementById('add-product-btn')?.addEventListener('click', () => window.openProductModal(0));
    document.getElementById('add-category-btn')?.addEventListener('click', () => window.openCategoryModal(0));
    document.getElementById('add-admin-btn')?.addEventListener('click', window.openNewAdminModal);
    document.getElementById('add-offer-btn')?.addEventListener('click', () => window.openEditOfferModal(0));
    document.getElementById('open-bulk-hero-offer-btn')?.addEventListener('click', window.openBulkHeroOfferModal);
    document.getElementById('clear-hero-offer-btn')?.addEventListener('click', async () => {
      if (!confirm('Reset the Offers Hero campaign banner?')) return;
      const res = await apiPost('clear_hero_offer', {});
      if (res.status === 'success') {
        showToast('Hero campaign reset.');
        loadHeroOfferStatus();
      }
    });
    document.getElementById('seasonal-settings-form')?.addEventListener('submit', saveSeasonalSettings);

    // Shipping Fee Rules handlers
    function updateShippingPreview() {
      const th = Math.max(1, parseInt(document.getElementById('ship-threshold-items')?.value, 10) || 2);
      const below = Math.max(0, parseFloat(document.getElementById('ship-below-fee')?.value) || 0);
      const mode = document.getElementById('ship-above-mode')?.value || 'free';
      const above = mode === 'free' ? 0 : Math.max(0, parseFloat(document.getElementById('ship-above-fee')?.value) || 0);

      document.querySelectorAll('.ship-thresh-label').forEach(el => { el.textContent = th; });
      const wrap = document.getElementById('ship-above-fee-wrap');
      if (wrap) wrap.style.display = mode === 'fixed' ? '' : 'none';

      const preview = document.getElementById('ship-rule-preview');
      if (preview) {
        const belowTxt = below <= 0 ? 'FREE' : `LKR ${below.toLocaleString('en-US', { minimumFractionDigits: 2 })}`;
        const aboveTxt = (mode === 'free' || above <= 0) ? 'FREE' : `LKR ${above.toLocaleString('en-US', { minimumFractionDigits: 2 })}`;
        preview.innerHTML = `Preview: Below <strong>${th}</strong> item${th === 1 ? '' : 's'} &rarr; <strong>${belowTxt}</strong> &bull; <strong>${th}</strong> or more items &rarr; <strong>${aboveTxt}</strong>`;
      }
    }

    async function loadShippingSettings() {
      const res = await apiGet('shipping_settings');
      if (res.status !== 'success') return;
      const d = res.data || {};
      const thEl = document.getElementById('ship-threshold-items');
      const belowEl = document.getElementById('ship-below-fee');
      const modeEl = document.getElementById('ship-above-mode');
      const aboveEl = document.getElementById('ship-above-fee');
      if (thEl) thEl.value = d.threshold_items || 2;
      if (belowEl) belowEl.value = d.below_fee ?? 400;
      if (modeEl) modeEl.value = d.above_mode || 'free';
      if (aboveEl) aboveEl.value = d.above_fee ?? 0;
      updateShippingPreview();
    }

    ['ship-threshold-items', 'ship-below-fee', 'ship-above-mode', 'ship-above-fee'].forEach(id => {
      document.getElementById(id)?.addEventListener('input', updateShippingPreview);
      document.getElementById(id)?.addEventListener('change', updateShippingPreview);
    });

    document.getElementById('shipping-settings-form')?.addEventListener('submit', async (e) => {
      e.preventDefault();
      const statusEl = document.getElementById('shipping-save-status');
      if (statusEl) statusEl.textContent = 'Saving…';
      const res = await apiPost('save_shipping_settings', {
        threshold_items: Number(document.getElementById('ship-threshold-items')?.value) || 2,
        below_fee: Number(document.getElementById('ship-below-fee')?.value) || 0,
        above_mode: document.getElementById('ship-above-mode')?.value || 'free',
        above_fee: Number(document.getElementById('ship-above-fee')?.value) || 0
      });
      if (res.status === 'success') {
        showToast('Shipping fee rules saved.');
        if (statusEl) statusEl.textContent = 'Saved ✓';
        setTimeout(() => { if (statusEl) statusEl.textContent = ''; }, 3000);
      } else {
        showToast(res.message || 'Failed to save.', 'error');
        if (statusEl) statusEl.textContent = 'Error.';
      }
    });

    document.getElementById('export-newsletter-btn')?.addEventListener('click', () => {
      if (!cachedNewsletter.length) { showToast('No subscribers to export.'); return; }
      const csv = 'Email,Status,Subscribed At\n' + cachedNewsletter.map(s => `"${s.email}","${s.status}","${s.subscribed_at}"`).join('\n');
      const blob = new Blob([csv], { type: 'text/csv' });
      const a = document.createElement('a');
      a.href = URL.createObjectURL(blob);
      a.download = 'noahvelle-newsletter.csv';
      a.click();
    });

    // Override switchAdminSection to lazy-load section-specific data
    const _origSwitch = window.switchAdminSection;
    window.switchAdminSection = function (sec) {
      _origSwitch(sec);
      if (sec === 'offers') loadOffers();
      else if (sec === 'seasonal') loadSeasonalSettings();
      else if (sec === 'shipping') loadShippingSettings();
    };

    // Load initial overview
    loadDashboard();
  });

})();

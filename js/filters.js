/**
 * NOAHVELLE — filters.js
 * Shop page filtering, sorting, pagination & responsive sidebar controls
 */

(function () {
  'use strict';

  function initShopFilters() {
    const shopGrid = document.getElementById('shop-grid');
    if (!shopGrid || !window.PRODUCTS) return;

    let activeCategory = 'all';
    let selectedCategories = [];
    let selectedSizes = [];
    let maxPrice = 10000;
    let inStockOnly = false;
    let minRating = 0;
    let sortOrder = 'featured';
    let visibleCount = 12;

    // Read URL params (e.g. ?cat=dresses, ?category=tops, ?sale=true)
    const urlParams = new URLSearchParams(window.location.search);
    const catParam = urlParams.get('cat') || urlParams.get('category');
    const saleParam = urlParams.get('sale');

    if (catParam) {
      activeCategory = catParam.toLowerCase();
    }
    if (saleParam === 'true') {
      activeCategory = 'sale';
    }

    function uncheckSidebarCategories() {
      document.querySelectorAll('.filter-section[data-section="category"] input[type="checkbox"]').forEach(cb => {
        cb.checked = false;
      });
    }

    function bindCategoryTabs() {
      const tabBtns = document.querySelectorAll('.category-tabs .tab-btn');
      tabBtns.forEach(btn => {
        const filter = (btn.getAttribute('data-filter') || '').toLowerCase();
        if (filter === activeCategory && selectedCategories.length === 0) {
          tabBtns.forEach(b => b.classList.remove('active'));
          btn.classList.add('active');
        }
        if (btn.dataset.bound === '1') return;
        btn.dataset.bound = '1';
        btn.addEventListener('click', function () {
          document.querySelectorAll('.category-tabs .tab-btn').forEach(b => b.classList.remove('active'));
          this.classList.add('active');
          activeCategory = (this.getAttribute('data-filter') || 'all').toLowerCase();
          selectedCategories = []; // reset sidebar category override
          uncheckSidebarCategories();
          visibleCount = 12;
          applyFilters();
        });
      });
    }

    function bindSidebarCategories() {
      document.querySelectorAll('.filter-section[data-section="category"] input[type="checkbox"]').forEach(cb => {
        if (cb.dataset.bound === '1') return;
        cb.dataset.bound = '1';
        cb.addEventListener('change', () => {
          selectedCategories = Array.from(
            document.querySelectorAll('.filter-section[data-section="category"] input[type="checkbox"]:checked')
          ).map(el => ({
            slug: (el.value || '').toLowerCase(),
            id: Number(el.getAttribute('data-cat-id')) || 0
          }));
          // Sync top category tabs
          document.querySelectorAll('.category-tabs .tab-btn').forEach(b => b.classList.remove('active'));
          if (selectedCategories.length === 0) {
            const allTab = document.querySelector('.category-tabs .tab-btn[data-filter="all"]');
            if (allTab) allTab.classList.add('active');
            activeCategory = 'all';
          }
          visibleCount = 12;
          applyFilters();
        });
      });
    }

    // Bind initial tabs & any static sidebar categories
    bindCategoryTabs();
    bindSidebarCategories();

    // Load live categories from DB (Admin Panel Categories)
    async function loadDynamicCategories() {
      const catContainer = document.getElementById('category-filter-options');
      const tabsContainer = document.getElementById('category-tabs') || document.querySelector('.category-tabs');
      if (!catContainer && !tabsContainer) return;

      try {
        let res = null;
        if (window.NoahvelleAPI && typeof window.NoahvelleAPI.getCategories === 'function') {
          res = await window.NoahvelleAPI.getCategories();
        } else {
          const r = await fetch('../backend/api/categories.php');
          res = await r.json();
        }

        if (!res || res.status !== 'success' || !Array.isArray(res.data)) return;
        const categories = res.data;

        if (catContainer) {
          if (categories.length === 0) {
            catContainer.innerHTML = '<span style="color:#756d63;font-size:0.85rem;">No categories found</span>';
          } else {
            catContainer.innerHTML = categories.map(cat => {
              const slug = String(cat.slug || '').toLowerCase();
              const isChecked = activeCategory === slug || activeCategory === String(cat.id);
              return `
                <label class="filter-checkbox">
                  <input type="checkbox" value="${slug.replace(/"/g, '&quot;')}" data-cat-id="${cat.id}" ${isChecked ? 'checked' : ''} />
                  <span>${String(cat.name || '').replace(/</g, '&lt;')}</span>
                </label>
              `;
            }).join('');
            bindSidebarCategories();
            if (activeCategory && activeCategory !== 'all' && activeCategory !== 'sale') {
              const checked = Array.from(catContainer.querySelectorAll('input[type="checkbox"]:checked'));
              if (checked.length > 0) {
                selectedCategories = checked.map(el => ({
                  slug: (el.value || '').toLowerCase(),
                  id: Number(el.getAttribute('data-cat-id')) || 0
                }));
              }
            }
          }
        }

        if (tabsContainer) {
          const staticTabs = `
            <button class="tab-btn ${activeCategory === 'all' ? 'active' : ''}" data-filter="all">All</button>
            <button class="tab-btn ${activeCategory === 'sale' ? 'active' : ''}" data-filter="sale">Offers</button>
          `;
          const dynamicTabs = categories.map(cat => {
            const slug = String(cat.slug || '').toLowerCase();
            const isAct = activeCategory === slug || activeCategory === String(cat.id);
            return `<button class="tab-btn ${isAct ? 'active' : ''}" data-filter="${slug.replace(/"/g, '&quot;')}" data-cat-id="${cat.id}">${String(cat.name || '').replace(/</g, '&lt;')}</button>`;
          }).join('');
          tabsContainer.innerHTML = staticTabs + dynamicTabs;
          bindCategoryTabs();
        }

        applyFilters();
      } catch (err) {
        if (catContainer) {
          catContainer.innerHTML = '<span style="color:#756d63;font-size:0.85rem;">Unable to load categories</span>';
        }
      }
    }

    loadDynamicCategories();

    // Bind sizes
    document.querySelectorAll('.size-grid input[type="checkbox"], .filter-section[data-section="size"] input[type="checkbox"]').forEach(cb => {
      cb.addEventListener('change', () => {
        selectedSizes = Array.from(
          document.querySelectorAll('.filter-section[data-section="size"] input[type="checkbox"]:checked')
        ).map(el => el.value.toUpperCase()); // e.g. "UK 6", "UK 8" …
        visibleCount = 12;
        applyFilters();
      });
    });

    // Bind Price Range slider
    const priceRange = document.getElementById('price-range') || document.getElementById('price-max') || document.querySelector('.price-slider');
    const priceDisplay = document.getElementById('price-val') || document.getElementById('price-max-display') || document.querySelector('.price-value');
    if (priceRange) {
      priceRange.addEventListener('input', function () {
        maxPrice = parseFloat(this.value);
        if (priceDisplay) {
          priceDisplay.textContent = `LKR ${maxPrice}`;
        }
        visibleCount = 12;
        applyFilters();
      });
    }

    // Bind In Stock Only
    const inStockCb = document.getElementById('in-stock-only') || document.querySelector('input[value="in-stock"]');
    if (inStockCb) {
      inStockCb.addEventListener('change', function () {
        inStockOnly = this.checked;
        visibleCount = 12;
        applyFilters();
      });
    }

    // Bind Rating checkboxes / radios
    document.querySelectorAll('.filter-section[data-section="rating"] input').forEach(el => {
      el.addEventListener('change', function () {
        minRating = parseFloat(this.value) || 0;
        visibleCount = 12;
        applyFilters();
      });
    });

    // Bind Sort dropdown
    const sortSelect = document.getElementById('sort-select');
    if (sortSelect) {
      sortSelect.addEventListener('change', function () {
        sortOrder = this.value;
        applyFilters();
      });
    }

    // Bind View toggles (grid vs list)
    document.querySelectorAll('.view-btn').forEach(btn => {
      btn.addEventListener('click', function () {
        document.querySelectorAll('.view-btn').forEach(b => b.classList.remove('active'));
        this.classList.add('active');
        const view = this.getAttribute('data-view');
        if (view === 'list') {
          shopGrid.classList.add('list-view');
        } else {
          shopGrid.classList.remove('list-view');
        }
      });
    });

    // Clear filters button
    const clearBtn = document.getElementById('clear-filters');
    if (clearBtn) {
      clearBtn.addEventListener('click', () => {
        window.clearAllFilters();
      });
    }

    window.clearAllFilters = function () {
      activeCategory = 'all';
      selectedCategories = [];
      selectedSizes = [];
      maxPrice = 10000;
      inStockOnly = false;
      minRating = 0;
      sortOrder = 'featured';
      visibleCount = 12;

      document.querySelectorAll('.category-tabs .tab-btn').forEach(b => b.classList.remove('active'));
      const allTab = document.querySelector('.tab-btn[data-filter="all"]');
      if (allTab) allTab.classList.add('active');

      document.querySelectorAll('.shop-sidebar input[type="checkbox"], .shop-sidebar input[type="radio"]').forEach(inp => {
        inp.checked = false;
      });

      if (priceRange) {
        priceRange.value = 10000;
        if (priceDisplay) priceDisplay.textContent = 'LKR 10,000';
      }

      if (sortSelect) sortSelect.value = 'featured';

      applyFilters();
    };

    // Filter section accordion toggles
    document.querySelectorAll('.filter-section-toggle').forEach(btn => {
      btn.addEventListener('click', function () {
        const expanded = this.getAttribute('aria-expanded') === 'true';
        this.setAttribute('aria-expanded', !expanded);
        const content = this.nextElementSibling;
        if (content) {
          content.style.display = expanded ? 'none' : 'block';
        }
        const icon = this.querySelector('.toggle-icon');
        if (icon) {
          icon.style.transform = expanded ? 'rotate(-90deg)' : 'rotate(0deg)';
        }
      });
    });

    // Mobile filter drawer controls
    const mobileFilterBtn = document.getElementById('mobile-filter-btn');
    const sidebar = document.getElementById('shop-sidebar');
    const overlay = document.getElementById('sidebar-overlay');
    const closeSidebarBtn = document.getElementById('sidebar-close-btn');
    const applySidebarBtn = document.getElementById('sidebar-apply-btn');

    if (mobileFilterBtn && sidebar) {
      mobileFilterBtn.addEventListener('click', () => {
        sidebar.classList.add('active', 'is-open', 'sidebar-open');
        if (overlay) overlay.classList.add('active', 'is-open');
        document.body.style.overflow = 'hidden';
      });
    }

    function closeMobileSidebar() {
      if (sidebar) sidebar.classList.remove('active', 'is-open', 'sidebar-open');
      if (overlay) overlay.classList.remove('active', 'is-open');
      document.body.style.overflow = '';
    }

    if (overlay) {
      overlay.addEventListener('click', closeMobileSidebar);
    }
    if (closeSidebarBtn) {
      closeSidebarBtn.addEventListener('click', closeMobileSidebar);
    }
    if (applySidebarBtn) {
      applySidebarBtn.addEventListener('click', closeMobileSidebar);
    }

    document.addEventListener('keydown', (e) => {
      if (e.key === 'Escape' && sidebar && (sidebar.classList.contains('active') || sidebar.classList.contains('is-open'))) {
        closeMobileSidebar();
      }
    });

    // Load More button
    const loadMoreBtn = document.getElementById('load-more-btn');
    if (loadMoreBtn) {
      loadMoreBtn.addEventListener('click', () => {
        visibleCount += 8;
        applyFilters();
      });
    }

    function applyFilters() {
      let filtered = [...window.PRODUCTS];

      // 1. Category filter (matches DB categoryId, slug, subcategory name, or tags)
      if (selectedCategories.length > 0) {
        filtered = filtered.filter(p => {
          const pCat = (p.category || '').toLowerCase();
          const pSub = (p.subcategory || '').toLowerCase();
          const pId = Number(p.categoryId) || 0;
          return selectedCategories.some(sel => {
            const slug = typeof sel === 'string' ? sel : (sel.slug || '');
            const catId = typeof sel === 'object' ? (sel.id || 0) : 0;
            return (catId > 0 && pId === catId) ||
              pCat === slug ||
              pSub === slug ||
              (Array.isArray(p.tags) && p.tags.includes(slug));
          });
        });
      } else if (activeCategory && activeCategory !== 'all') {
        if (activeCategory === 'new-arrivals' || activeCategory === 'new') {
          filtered = filtered.filter(p => p.isNew);
        } else if (activeCategory === 'sale' || activeCategory === 'offers') {
          filtered = filtered.filter(p => p.isOnSale);
        } else {
          const activeTabEl = document.querySelector(`.category-tabs .tab-btn[data-filter="${activeCategory}"]`);
          const activeCatId = activeTabEl ? (Number(activeTabEl.getAttribute('data-cat-id')) || 0) : 0;
          filtered = filtered.filter(p => {
            const pCat = (p.category || '').toLowerCase();
            const pSub = (p.subcategory || '').toLowerCase();
            const pId = Number(p.categoryId) || 0;
            return (activeCatId > 0 && pId === activeCatId) ||
              String(pId) === activeCategory ||
              pCat === activeCategory ||
              pSub === activeCategory ||
              (Array.isArray(p.tags) && p.tags.includes(activeCategory));
          });
        }
      }

      // 2. Sizes — direct UK size match against DB variation sizes (e.g. "UK 8", "UK 10")
      if (selectedSizes.length > 0) {
        filtered = filtered.filter(p => {
          if (!p.sizes || !p.sizes.length) return false;
          return p.sizes.some(s => selectedSizes.includes(s.toUpperCase()));
        });
      }

      // 3. Price
      filtered = filtered.filter(p => p.price <= maxPrice);

      // 5. In Stock
      if (inStockOnly) {
        filtered = filtered.filter(p => p.inStock);
      }

      // 6. Rating
      if (minRating > 0) {
        filtered = filtered.filter(p => p.rating >= minRating);
      }

      // 7. Sort
      switch (sortOrder) {
        case 'price-asc':
        case 'price-low':
          filtered.sort((a, b) => a.price - b.price);
          break;
        case 'price-desc':
        case 'price-high':
          filtered.sort((a, b) => b.price - a.price);
          break;
        case 'newest':
          filtered.sort((a, b) => (b.isNew ? 1 : 0) - (a.isNew ? 1 : 0) || b.id - a.id);
          break;
        case 'best-selling':
          filtered.sort((a, b) => (b.isBestSeller ? 1 : 0) - (a.isBestSeller ? 1 : 0) || b.rating - a.rating);
          break;
        case 'featured':
        default:
          filtered.sort((a, b) =>
            (b.isOnSale || b.offerBadge ? 1 : 0) - (a.isOnSale || a.offerBadge ? 1 : 0) ||
            (b.isFeatured ? 1 : 0) - (a.isFeatured ? 1 : 0) ||
            b.id - a.id
          );
          break;
      }

      // Update count display
      const countEl = document.getElementById('product-count') || document.getElementById('results-count');
      if (countEl) {
        countEl.textContent = filtered.length;
      }

      // Slice for pagination
      const visibleItems = filtered.slice(0, visibleCount);

      if (window.renderProductCards) {
        window.renderProductCards(visibleItems, shopGrid);
      }

      // Update Load More button state
      if (loadMoreBtn) {
        if (visibleCount >= filtered.length) {
          loadMoreBtn.style.display = 'none';
        } else {
          loadMoreBtn.style.display = 'inline-block';
          loadMoreBtn.textContent = `Load More (${filtered.length - visibleCount} remaining)`;
        }
      }

      if (window.syncWishlistButtons) {
        window.syncWishlistButtons();
      }
    }

    // Initial render
    applyFilters();

    // Re-render when live products are loaded from POS database
    const handleLiveProducts = () => {
      applyFilters();
    };
    document.addEventListener('noahvelle:products-loaded', handleLiveProducts);
    window.addEventListener('noahvelle:products-loaded', handleLiveProducts);
  }

  if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initShopFilters);
  } else {
    initShopFilters();
  }

})();

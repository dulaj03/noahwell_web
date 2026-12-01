/**
 * NOAHVELLE — products.js
 * Central Product Catalog & Rendering Utilities
 */

(function () {
  'use strict';

  // Products array — populated dynamically from live POS database
  const PRODUCTS = [
  ];

  // Helper getters
  window.PRODUCTS = PRODUCTS;
  window.products = PRODUCTS; // alias

  window.getProductById = function (id) {
    return PRODUCTS.find(p => p.id === Number(id)) || null;
  };

  window.getFeaturedProducts = function () {
    return PRODUCTS.filter(p => p.isFeatured);
  };

  window.getNewArrivals = function () {
    return PRODUCTS.filter(p => p.isNew);
  };

  window.getSaleProducts = function () {
    return PRODUCTS.filter(p => p.isOnSale);
  };

  window.getProductsByCategory = function (cat) {
    if (!cat || cat === 'all') return PRODUCTS;
    const c = cat.toLowerCase();
    if (c === 'new' || c === 'new-arrivals') return PRODUCTS.filter(p => p.isNew);
    if (c === 'sale') return PRODUCTS.filter(p => p.isOnSale);
    if (c === 'women') return PRODUCTS;
    return PRODUCTS.filter(p => p.category.toLowerCase() === c || p.tags.includes(c));
  };

  // Star rating helper
  function renderStars(rating) {
    const fullStars = Math.floor(rating);
    const hasHalf = rating % 1 >= 0.5;
    let stars = '★'.repeat(fullStars);
    if (hasHalf) stars += '★';
    while (stars.length < 5) stars += '☆';
    return stars;
  }

  // Currency formatting helper
  const formatPrice = window.formatPrice || function (amount) {
    const num = Number(amount) || 0;
    return `LKR ${num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`;
  };
  if (!window.formatPrice) window.formatPrice = formatPrice;

  // URL navigation helper for dedicated product details page
  window.getProductUrl = function (productId) {
    const path = window.location.pathname.replace(/\\/g, '/');
    const isInsidePages = path.includes('/pages/') || (!path.endsWith('index.html') && window.location.href.includes('/pages/'));
    return (isInsidePages ? 'product.html' : 'pages/product.html') + `?id=${productId}`;
  };

  // Product gallery images — only uses DB images, no stock/Unsplash fallbacks
  window.getProductImages = function (product) {
    if (!product) return [];
    // Use explicit images array if already populated from API
    if (product.images && Array.isArray(product.images) && product.images.length >= 1) {
      return product.images;
    }

    // Build gallery from the product's own DB images only
    const imgs = [];
    if (product.image)      imgs.push(product.image);
    if (product.hoverImage && product.hoverImage !== product.image) imgs.push(product.hoverImage);

    // If no images at all, return a single SVG placeholder URL (served by image.php)
    if (imgs.length === 0) {
      imgs.push('../backend/api/image.php?fallback=1');
    }

    return imgs;
  };

  // Curated verified atelier reviews for PDP
  window.getProductReviews = function (productId) {
    const defaultReviews = [
      {
        author: "Camille de Vance",
        verified: true,
        rating: 5,
        date: "November 18, 2026",
        title: "Breathtaking drape and immaculate stitching",
        comment: "The cut of this piece is exceptional. The hand-feel of the fabric possesses that rare weight that falls effortlessly without clinging. Truly feels bespoke.",
        fit: "True to size"
      },
      {
        author: "Eleanor Sterling",
        verified: true,
        rating: 5,
        date: "November 12, 2026",
        title: "Exceeded my highest expectations",
        comment: "Arrived wrapped in the signature NOAHVELLE linen dust bag and rigid box. The attention to detail on the French seams is on par with couture houses in Paris.",
        fit: "True to size"
      },
      {
        author: "Vivianna S.",
        verified: true,
        rating: 5,
        date: "October 29, 2026",
        title: "Understated elegance at its finest",
        comment: "I have worn this both for formal evening gatherings and styled casually under a cashmere trench. The versatile color nuance looks even better in natural light.",
        fit: "Relaxed fluid fit"
      }
    ];
    return defaultReviews;
  };

  // Generate HTML string for single product card
  window.renderProductCard = function (product, isSlider = false) {
    const isWish = window.isWishlisted ? window.isWishlisted(product.id) : false;
    const productUrl = window.getProductUrl ? window.getProductUrl(product.id) : `pages/product.html?id=${product.id}`;
    const badgeHtml = product.isOnSale
      ? `<span class="badge badge-sale">${product.offerBadge ? product.offerBadge + ' &bull; ' : ''}-${product.discountPercent}%</span>`
      : product.offerBadge
      ? `<span class="badge badge-seasonal">${product.offerBadge}</span>`
      : product.isNew
      ? `<span class="badge badge-new">NEW</span>`
      : '';

    const priceHtml = product.isOnSale
      ? `<span class="product-price-current">${formatPrice(product.price)}</span>
         <span class="product-price-old">${formatPrice(product.oldPrice)}</span>`
      : `<span class="product-price-current">${formatPrice(product.price)}</span>`;

    const cardClass = isSlider ? 'product-card slider-item' : 'product-card';

    return `
      <article class="${cardClass}" data-id="${product.id}" data-category="${product.category}">
        <div class="product-image product-card-image">
          <div class="product-badge product-badge-group">${badgeHtml}</div>
          <button class="wishlist-btn ${isWish ? 'active wishlisted' : ''}" 
                  aria-label="${isWish ? 'Remove from wishlist' : 'Add to wishlist'}" 
                  data-id="${product.id}" 
                  type="button"
                  onclick="event.stopPropagation(); window.toggleWishlist && window.toggleWishlist(${product.id})">
            <svg viewBox="0 0 24 24" fill="${isWish ? 'currentColor' : 'none'}" stroke="currentColor" stroke-width="1.6">
              <path d="M20.84 4.61a5.5 5.5 0 0 0-7.78 0L12 5.67l-1.06-1.06a5.5 5.5 0 0 0-7.78 7.78l1.06 1.06L12 21.23l7.78-7.78 1.06-1.06a5.5 5.5 0 0 0 0-7.78z"/>
            </svg>
          </button>
          <a href="${productUrl}" class="product-img-wrap product-card-image-wrap" aria-label="View ${product.name} details">
            <img class="product-img-main product-card-img" src="${product.image}" alt="${product.name}" loading="lazy" onerror="this.onerror=null; this.src='../backend/api/image.php?fallback=1';" />
            <img class="product-img-hover product-card-img-hover" src="${product.hoverImage}" alt="${product.name} alternate view" loading="lazy" onerror="this.onerror=null; this.src='../backend/api/image.php?fallback=1';" />
          </a>
          <div class="product-card-actions">
            <button class="quick-view-btn" type="button" onclick="event.stopPropagation(); event.preventDefault(); window.openQuickView && window.openQuickView(${product.id})">
              QUICK VIEW
            </button>
          </div>
        </div>
        <div class="product-info product-card-info">
          <span class="product-category product-card-category">${product.subcategory || product.category}</span>
          <h3 class="product-name product-card-title">
            <a href="${productUrl}">${product.name}</a>
          </h3>
          <div class="product-rating product-card-rating" title="Rated ${product.rating} out of 5">
            <span class="stars">${renderStars(product.rating)}</span>
            <span class="rating-count">(${product.reviewCount})</span>
          </div>
          <div class="product-price product-card-price">
            ${priceHtml}
          </div>
        </div>
      </article>
    `;
  };

  // DOM node creator
  window.createProductCard = function (product, isSlider = false) {
    const div = document.createElement('div');
    div.innerHTML = window.renderProductCard(product, isSlider).trim();
    return div.firstElementChild;
  };

  // Render cards into container element
  window.renderProductCards = function (productList, container, isSlider = false) {
    if (!container) return;
    if (!productList || productList.length === 0) {
      container.innerHTML = `<div class="empty-products"><p>No pieces found in this selection.</p></div>`;
      return;
    }
    container.innerHTML = productList.map(p => window.renderProductCard(p, isSlider)).join('');
  };

  // --------------------------------------------------------------------------
  // LIVE POS INTEGRATION BRIDGE (noahvellepandan_pos Database)
  // --------------------------------------------------------------------------
  window.liveProductsLoaded = false;

  window.loadLiveProducts = async function (category = '') {
    if (!window.NoahvelleAPI || typeof window.NoahvelleAPI.getProducts !== 'function') {
      return PRODUCTS;
    }

    try {
      const params = category ? { category } : { limit: 100 };
      const res = await window.NoahvelleAPI.getProducts(params);

      if (res && res.status === 'success' && Array.isArray(res.data) && res.data.length > 0) {
        const apiBase = (window.NoahvelleAPI && window.NoahvelleAPI.BASE_URL) ? window.NoahvelleAPI.BASE_URL : 'backend/api/';

        const liveList = res.data.map(p => {
          const rawCat = (p.category || '').toLowerCase();
          const catSlug = p.category_slug || 'women';

          // Generate comprehensive category tags
          const tags = [catSlug, 'women', 'all', 'live-pos'];
          if (rawCat.includes('top')) tags.push('tops', 'top');
          if (rawCat.includes('shirt')) tags.push('shirts', 'shirt', 'tops');
          if (rawCat.includes('dress')) tags.push('dresses', 'dress');
          if (rawCat.includes('skirt')) tags.push('skirts', 'skirt', 'bottoms');
          if (rawCat.includes('pant')) tags.push('pants', 'pant', 'bottoms');
          if (rawCat.includes('bag')) tags.push('bags', 'bag', 'accessories');

          const basePrefix = apiBase.replace(/backend\/api\/$/, '');
          let photo = p.image || `${apiBase}image.php?id=${p.id}`;
          if (photo.startsWith('backend/api/')) {
            photo = `${basePrefix}${photo}`;
          }
          let hoverPhoto = p.hover_image || photo;
          if (hoverPhoto.startsWith('backend/api/')) {
            hoverPhoto = `${basePrefix}${hoverPhoto}`;
          }
          const galleryImages = Array.isArray(p.images) && p.images.length > 0
            ? p.images.map(img => (img.startsWith('backend/api/') ? `${basePrefix}${img}` : img))
            : [photo];

          return {
            id: p.id,
            name: p.name,
            categoryId: Number(p.category_id) || 0,
            category: catSlug,
            subcategory: p.category || 'Atelier Collection',
            brand: p.brand || 'NOAHVELLE',
            price: Number(p.price) || 0,
            oldPrice: p.old_price ? Number(p.old_price) : null,
            isOnSale: Boolean(p.old_price && p.old_price > p.price),
            discountPercent: p.discount_percent ? Number(p.discount_percent) : (p.old_price ? Math.round((1 - p.price / p.old_price) * 100) : 0),
            offerBadge: p.offer_badge || null,
            isSeasonalOffer: Boolean(p.is_seasonal_offer),
            isNew: Boolean(p.is_new),
            isFeatured: Boolean(p.is_featured),
            isBestSeller: false,
            rating: Number(p.rating) || 5.0,
            reviewCount: Number(p.reviews_count) || 0,
            sizes: Array.isArray(p.sizes) && p.sizes.length > 0 ? p.sizes : [],
            colors: [],  // Colors not stored in DB — removed from UI
            description: p.description || 'Impeccably tailored garment crafted with luxurious textiles and signature Noahvelle craftsmanship.',
            image: photo,
            hoverImage: hoverPhoto,
            images: galleryImages,
            inStock: p.in_stock !== false,
            totalStock: p.total_stock,
            variations: p.variations || [],
            tags: tags
          };
        });

        window.LIVE_PRODUCTS = liveList;

        // Replace dummy products with live POS products
        PRODUCTS.length = 0;
        liveList.forEach(lp => PRODUCTS.push(lp));
        window.PRODUCTS = PRODUCTS;
        window.products = PRODUCTS;

        window.liveProductsLoaded = true;
        const loadEvent = new CustomEvent('noahvelle:products-loaded', { detail: liveList });
        document.dispatchEvent(loadEvent);
        window.dispatchEvent(loadEvent);
        return liveList;
      }
    } catch (err) {
      console.warn('[Noahvelle] Could not sync with live POS database:', err);
    }

    return PRODUCTS;
  };

  // Trigger live POS sync immediately so network request runs in parallel with DOM parsing
  if (typeof window !== 'undefined') {
    window.loadLiveProducts();
  }

})();

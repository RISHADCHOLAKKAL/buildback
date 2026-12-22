/**
 * BuildBack Global Frontend Helpers (Theme, Wishlist, Comparison, Notifications Polling, Star Ratings)
 */

function populateSubtypeSelect(catSel, subSel, subtypesMap, preferred = '') {
  if (!catSel || !subSel || !subtypesMap) return;
  const opt = catSel.options[catSel.selectedIndex];
  const catName = (opt && (opt.dataset.name || opt.textContent.replace(/\s*\([^)]*\)$/, ''))) || '';
  const list = subtypesMap[catName.trim()] || ['Standard'];
  subSel.innerHTML = list.map(st => `<option value="${escapeHtml(st)}">${escapeHtml(st)}</option>`).join('');
  if (preferred && list.includes(preferred)) {
    subSel.value = preferred;
  }
}

function syncThemeIcon() {
  const isDark = document.documentElement.getAttribute('data-theme') === 'dark';
  const sun = document.getElementById('themeIconSun');
  const moon = document.getElementById('themeIconMoon');
  if (sun) sun.style.display = isDark ? 'block' : 'none';
  if (moon) moon.style.display = isDark ? 'none' : 'block';
}

function toggleBuildBackTheme() {
  const current = document.documentElement.getAttribute('data-theme') === 'dark' ? 'dark' : 'light';
  const next = current === 'dark' ? 'light' : 'dark';
  document.documentElement.setAttribute('data-theme', next);
  try { localStorage.setItem('bb_theme', next); } catch (_) {}
  syncThemeIcon();
}

document.addEventListener('DOMContentLoaded', () => {
  syncThemeIcon();
  document.addEventListener('click', (e) => {
    const nav = document.getElementById('mainNav');
    if (nav && nav.classList.contains('open') && !e.target.closest('#mainNav') && !e.target.closest('.bb-mobile-toggle')) {
      nav.classList.remove('open');
    }
  });

  // Update interactive star-rating caption when user picks a star
  document.addEventListener('change', (e) => {
    const inp = e.target;
    if (inp && inp.matches('.bb-star-picker input[type="radio"]')) {
      const wrap = inp.closest('.bb-star-wrap');
      const cap = wrap ? wrap.querySelector('.bb-star-caption') : null;
      if (cap && inp.dataset.starLabel) {
        cap.textContent = inp.dataset.starLabel;
      }
    }
  });

  // Subtle scroll-reveal for cards and landing sections (respects reduced motion)
  const prefersReduced = window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches;
  const targets = document.querySelectorAll('.bb-container section, .kpi-card, .bb-cat-tile');
  if (!prefersReduced && 'IntersectionObserver' in window) {
    const io = new IntersectionObserver((entries, obs) => {
      entries.forEach(entry => {
        if (entry.isIntersecting) {
          entry.target.classList.add('is-visible');
          obs.unobserve(entry.target);
        }
      });
    }, { threshold: 0.06, rootMargin: '0px 0px -20px 0px' });
    targets.forEach(el => {
      el.classList.add('bb-reveal');
      io.observe(el);
    });
  }
});

async function bbFetch(url, options = {}) {
  const headers = Object.assign({
    'X-Requested-With': 'XMLHttpRequest',
    'X-CSRF-TOKEN': window.BUILDBACK_CSRF || ''
  }, options.headers || {});

  const resp = await fetch(url, Object.assign({}, options, { headers }));
  const data = await resp.json().catch(() => ({}));
  if (!resp.ok) {
    throw new Error(data.message || 'Request failed');
  }
  return data;
}

function showToast(message, type = 'success') {
  const existing = document.getElementById('bbToast');
  if (existing) existing.remove();
  const el = document.createElement('div');
  el.id = 'bbToast';
  el.className = `bb-alert bb-alert-${type}`;
  el.style.cssText = 'position:fixed;top:84px;right:20px;z-index:2000;min-width:260px;max-width:400px;box-shadow:0 12px 30px rgba(0,0,0,0.12);';
  el.innerHTML = `<span>${escapeHtml(message)}</span><button type="button" onclick="this.parentElement.remove()" style="background:none;border:none;cursor:pointer;font-weight:700;">&times;</button>`;
  document.body.appendChild(el);
  setTimeout(() => { if (el.parentElement) el.remove(); }, 4000);
}

function escapeHtml(str) {
  return String(str ?? '').replace(/[&<>"']/g, m => ({
    '&': '&amp;', '<': '&lt;', '>': '&gt;', '"': '&quot;', "'": '&#39;'
  }[m]));
}

async function toggleFavorite(materialId, btnEl) {
  if (!window.BUILDBACK_LOGGED_IN) {
    window.location.href = `${window.BUILDBACK_BASE}/auth/login.php`;
    return;
  }
  try {
    const fd = new FormData();
    fd.append('material_id', materialId);
    fd.append('csrf_token', window.BUILDBACK_CSRF);
    const res = await bbFetch(`${window.BUILDBACK_BASE}/api/favorites.php`, { method: 'POST', body: fd });
    if (btnEl) {
      btnEl.classList.toggle('is-fav', res.favorited);
      btnEl.style.color = res.favorited ? '#DC2626' : '#4B5563';
      btnEl.innerHTML = res.favorited ? '&#9829;' : '&#9825;';
    }
    showToast(res.message, 'success');
  } catch (err) {
    showToast(err.message, 'error');
  }
}

async function toggleCompare(materialId, btnEl) {
  try {
    const fd = new FormData();
    fd.append('action', 'toggle');
    fd.append('material_id', materialId);
    fd.append('csrf_token', window.BUILDBACK_CSRF);
    const res = await bbFetch(`${window.BUILDBACK_BASE}/api/compare.php`, { method: 'POST', body: fd });
    updateCompareBar(res.count);
    if (btnEl) {
      btnEl.textContent = res.in_compare ? 'Compared ✓' : '+ Compare';
      btnEl.classList.toggle('btn-primary', res.in_compare);
      btnEl.classList.toggle('btn-secondary', !res.in_compare);
    }
    showToast(res.message, 'info');
  } catch (err) {
    showToast(err.message, 'error');
  }
}

async function clearCompareList() {
  try {
    const fd = new FormData();
    fd.append('action', 'clear');
    fd.append('csrf_token', window.BUILDBACK_CSRF);
    const res = await bbFetch(`${window.BUILDBACK_BASE}/api/compare.php`, { method: 'POST', body: fd });
    updateCompareBar(0);
    if (window.location.pathname.includes('compare.php')) {
      window.location.reload();
    }
  } catch (err) {
    showToast(err.message, 'error');
  }
}

function updateCompareBar(count) {
  const bar = document.getElementById('compareFloatBar');
  const cnt = document.getElementById('compareFloatCount');
  if (!bar || !cnt) return;
  cnt.textContent = count;
  bar.style.display = count > 0 ? 'flex' : 'none';
}

// Lightweight background poll for unread notifications & messages
if (window.BUILDBACK_LOGGED_IN) {
  setInterval(async () => {
    try {
      const res = await bbFetch(`${window.BUILDBACK_BASE}/api/notifications.php?action=counts`);
      const notifBadge = document.getElementById('navNotifBadge');
      const msgBadge = document.getElementById('navMsgBadge');
      if (notifBadge && typeof res.unread_notifications === 'number') {
        notifBadge.textContent = res.unread_notifications;
        notifBadge.style.display = res.unread_notifications > 0 ? 'inline-flex' : 'none';
      }
      if (msgBadge && typeof res.unread_messages === 'number') {
        msgBadge.textContent = res.unread_messages;
        msgBadge.style.display = res.unread_messages > 0 ? 'inline-flex' : 'none';
      }
    } catch (_) {}
  }, 15000);
}

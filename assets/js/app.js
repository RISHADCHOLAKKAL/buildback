/**
 * BuildBack Global Frontend Helpers (Wishlist, Comparison, Notifications Polling)
 */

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


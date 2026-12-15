/**
 * BuildBack Real-Time-Like AJAX Polling Chat & Offer Bargaining
 */

let lastMessageId = 0;
let offersById = {};
let isPolling = false;

async function pollChatMessages(initial = false) {
  if (isPolling || !window.ACTIVE_CONV_ID) return;
  isPolling = true;
  try {
    const res = await bbFetch(`${window.BUILDBACK_BASE}/api/chat.php?action=poll&conv_id=${ACTIVE_CONV_ID}&after_id=${lastMessageId}`);
    if (Array.isArray(res.offers)) {
      res.offers.forEach(o => { offersById[o.id] = o; });
    }
    const container = document.getElementById('chatMessages');
    if (initial) container.innerHTML = '';

    if (Array.isArray(res.messages) && res.messages.length > 0) {
      res.messages.forEach(m => {
        if (m.id <= lastMessageId) return;
        lastMessageId = m.id;
        container.appendChild(renderMessageNode(m));
      });
      container.scrollTop = container.scrollHeight;
    } else if (initial && lastMessageId === 0) {
      container.innerHTML = '<div style="text-align:center;color:var(--bb-muted);font-size:0.86rem;margin-top:30px;">No messages yet. Say hello or send a price offer!</div>';
    }
    refreshOfferCards();
  } catch (err) {
    console.error(err);
  } finally {
    isPolling = false;
  }
}

function renderMessageNode(m) {
  const mine = parseInt(m.sender_id, 10) === CURRENT_USER_ID;
  const wrap = document.createElement('div');

  if (m.message_type === 'offer' || m.message_type === 'counteroffer') {
    wrap.className = 'msg-offer-card';
    wrap.dataset.offerId = m.offer_id || '';
    const st = (m.offer_status || 'pending').toLowerCase();
    const canAct = !mine && (st === 'pending' || st === 'countered');
    wrap.innerHTML = `
      <div style="display:flex;justify-content:space-between;align-items:center;margin-bottom:6px;">
        <strong style="font-size:0.86rem;">${m.message_type === 'counteroffer' ? 'Counteroffer' : 'Price Offer'} by ${escapeHtml(m.sender_name)}</strong>
        <span class="badge badge-sand offer-status-badge">${escapeHtml(st.toUpperCase())}</span>
      </div>
      <div style="font-size:0.9rem;margin-bottom:6px;">${escapeHtml(m.body)}</div>
      <div style="font-size:0.75rem;color:#6B7280;margin-bottom:8px;">Expires: ${escapeHtml(m.offer_expires_at || '')} &bull; ${escapeHtml(m.created_at)}</div>
      <div class="offer-actions-slot" style="display:${canAct ? 'flex' : 'none'};gap:8px;flex-wrap:wrap;">
        <button type="button" class="btn btn-primary btn-sm" onclick="respondOffer(${m.offer_id}, 'accept_offer')">Accept Offer</button>
        <button type="button" class="btn btn-secondary btn-sm" onclick="openCounterPrompt(${m.offer_id}, ${m.offer_quantity || 1}, ${m.offer_unit_price || 0})">Counteroffer</button>
        <button type="button" class="btn btn-ghost btn-sm" style="color:#DC2626;" onclick="respondOffer(${m.offer_id}, 'reject_offer')">Reject</button>
      </div>
    `;
    return wrap;
  }

  if (m.message_type === 'system') {
    wrap.style.cssText = 'align-self:center;font-size:0.8rem;color:#3F7634;background:#EAF4E7;padding:6px 14px;border-radius:999px;text-align:center;';
    wrap.textContent = m.body;
    return wrap;
  }

  wrap.className = `msg-bubble ${mine ? 'msg-mine' : 'msg-theirs'}`;
  let html = '';
  if (m.attachment_path) {
    html += `<img src="${window.BUILDBACK_BASE}/${escapeHtml(m.attachment_path)}" style="max-width:240px;border-radius:10px;margin-bottom:6px;">`;
  }
  if (m.body) {
    html += `<div>${escapeHtml(m.body)}</div>`;
  }
  html += `<div style="font-size:0.68rem;opacity:0.75;margin-top:4px;text-align:right;">${escapeHtml(m.created_at)}</div>`;
  wrap.innerHTML = html;
  return wrap;
}

function refreshOfferCards() {
  document.querySelectorAll('.msg-offer-card[data-offer-id]').forEach(card => {
    const oid = card.dataset.offerId;
    const o = offersById[oid];
    if (!o) return;
    const badge = card.querySelector('.offer-status-badge');
    if (badge) badge.textContent = o.status.toUpperCase();
    const slot = card.querySelector('.offer-actions-slot');
    if (slot) {
      const canAct = parseInt(o.offered_by, 10) !== CURRENT_USER_ID && (o.status === 'pending' || o.status === 'countered');
      slot.style.display = canAct ? 'flex' : 'none';
    }
  });
}

async function sendChatMessage(e) {
  e.preventDefault();
  const form = e.target;
  const fd = new FormData(form);
  fd.append('action', 'send');
  fd.append('conv_id', ACTIVE_CONV_ID);
  fd.append('csrf_token', window.BUILDBACK_CSRF);
  try {
    await bbFetch(`${window.BUILDBACK_BASE}/api/chat.php`, { method: 'POST', body: fd });
    form.reset();
    document.getElementById('chatImgLabel').textContent = '';
    pollChatMessages();
  } catch (err) {
    showToast(err.message, 'error');
  }
}

async function submitOffer(e) {
  e.preventDefault();
  const fd = new FormData(e.target);
  fd.append('action', 'create_offer');
  fd.append('conv_id', ACTIVE_CONV_ID);
  fd.append('csrf_token', window.BUILDBACK_CSRF);
  try {
    const res = await bbFetch(`${window.BUILDBACK_BASE}/api/offers.php`, { method: 'POST', body: fd });
    showToast(res.message, 'success');
    document.getElementById('offerDrawer').classList.remove('open-drawer');
    pollChatMessages();
  } catch (err) {
    showToast(err.message, 'error');
  }
}

async function respondOffer(offerId, action) {
  const fd = new FormData();
  fd.append('action', action);
  fd.append('offer_id', offerId);
  fd.append('conv_id', ACTIVE_CONV_ID);
  fd.append('csrf_token', window.BUILDBACK_CSRF);
  try {
    const res = await bbFetch(`${window.BUILDBACK_BASE}/api/offers.php`, { method: 'POST', body: fd });
    showToast(res.message, 'success');
    lastMessageId = 0;
    pollChatMessages(true);
  } catch (err) {
    showToast(err.message, 'error');
  }
}

async function openCounterPrompt(offerId, defaultQty, defaultPrice) {
  const newPrice = prompt(`Enter your counteroffer unit price (₹) for ${defaultQty} units:`, defaultPrice);
  if (!newPrice || isNaN(newPrice) || parseFloat(newPrice) <= 0) return;
  const notes = prompt('Optional note for your counteroffer:', '') || '';
  const fd = new FormData();
  fd.append('action', 'counter_offer');
  fd.append('offer_id', offerId);
  fd.append('conv_id', ACTIVE_CONV_ID);
  fd.append('quantity', defaultQty);
  fd.append('unit_price', parseFloat(newPrice));
  fd.append('notes', notes);
  fd.append('csrf_token', window.BUILDBACK_CSRF);
  try {
    const res = await bbFetch(`${window.BUILDBACK_BASE}/api/offers.php`, { method: 'POST', body: fd });
    showToast(res.message, 'success');
    lastMessageId = 0;
    pollChatMessages(true);
  } catch (err) {
    showToast(err.message, 'error');
  }
}

document.addEventListener('DOMContentLoaded', () => {
  pollChatMessages(true);
  setInterval(() => pollChatMessages(false), 3500);
});


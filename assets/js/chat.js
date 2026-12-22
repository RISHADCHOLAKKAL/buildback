/**
 * BuildBack Real-Time-Like AJAX Polling Chat & Offer Bargaining
 */

let lastMessageId = 0;
let offersById = {};
let isPolling = false;

function formatInr(amount) {
  const num = parseFloat(amount);
  if (Number.isNaN(num)) return '₹0.00';
  return '₹' + num.toLocaleString('en-IN', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function formatChatTime(ts) {
  if (!ts) return '';
  const normalized = String(ts).replace(' ', 'T');
  const d = new Date(normalized);
  if (Number.isNaN(d.getTime())) return String(ts);
  return d.toLocaleString('en-IN', { month: 'short', day: 'numeric', hour: 'numeric', minute: '2-digit' });
}

function offerStatusBadgeClass(status) {
  switch ((status || '').toLowerCase()) {
    case 'accepted': return 'badge-green';
    case 'countered': return 'badge-sky';
    case 'rejected':
    case 'expired': return 'badge-terracotta';
    default: return 'badge-sand';
  }
}

function handleChatFileSelect(input) {
  const pill = document.getElementById('chatImgPreviewPill');
  const label = document.getElementById('chatImgLabel');
  if (!pill || !label) return;
  const file = input.files && input.files[0];
  if (file) {
    label.textContent = file.name;
    pill.style.display = 'inline-flex';
  } else {
    label.textContent = '';
    pill.style.display = 'none';
  }
}

function clearChatFile() {
  const input = document.getElementById('chatImageInput');
  const pill = document.getElementById('chatImgPreviewPill');
  const label = document.getElementById('chatImgLabel');
  if (input) input.value = '';
  if (label) label.textContent = '';
  if (pill) pill.style.display = 'none';
}

function updateOfferPreview() {
  const qty = parseFloat(document.getElementById('offerQtyInput')?.value || '0');
  const price = parseFloat(document.getElementById('offerPriceInput')?.value || '0');
  const totalEl = document.getElementById('offerLiveTotal');
  if (!totalEl) return;
  const total = Math.max(0, (Number.isNaN(qty) ? 0 : qty) * (Number.isNaN(price) ? 0 : price));
  totalEl.textContent = `Total: ${formatInr(total)}`;
}

function openOfferDrawer(mode = 'create_offer', offerId = '', defaultQty = null, defaultPrice = null) {
  const drawer = document.getElementById('offerDrawer');
  const titleEl = document.getElementById('offerDrawerTitle');
  const actionInput = document.getElementById('offerActionInput');
  const idInput = document.getElementById('counterOfferIdInput');
  const qtyInput = document.getElementById('offerQtyInput');
  const priceInput = document.getElementById('offerPriceInput');
  const submitBtn = document.getElementById('offerSubmitBtn');
  if (!drawer) return;

  if (mode === 'counter_offer' && offerId) {
    if (titleEl) titleEl.textContent = 'Send Counteroffer';
    if (actionInput) actionInput.value = 'counter_offer';
    if (idInput) idInput.value = String(offerId);
    if (submitBtn) submitBtn.textContent = 'Send Counteroffer';
    if (qtyInput && defaultQty !== null) qtyInput.value = defaultQty;
    if (priceInput && defaultPrice !== null) priceInput.value = defaultPrice;
  } else {
    if (drawer.classList.contains('open-drawer') && actionInput && actionInput.value === 'create_offer') {
      closeOfferDrawer();
      return;
    }
    if (titleEl) titleEl.textContent = 'Send Price Offer';
    if (actionInput) actionInput.value = 'create_offer';
    if (idInput) idInput.value = '';
    if (submitBtn) submitBtn.textContent = 'Send Offer';
    if (qtyInput && window.ACTIVE_STOCK) qtyInput.value = window.ACTIVE_STOCK;
    if (priceInput && window.ACTIVE_LISTED_PRICE) priceInput.value = window.ACTIVE_LISTED_PRICE;
  }

  drawer.classList.add('open-drawer');
  updateOfferPreview();
  if (priceInput) priceInput.focus();
}

function closeOfferDrawer() {
  const drawer = document.getElementById('offerDrawer');
  if (drawer) drawer.classList.remove('open-drawer');
}

function openFareDrawer(defaultFare = null) {
  const drawer = document.getElementById('fareDrawer');
  const fareInput = document.getElementById('chatFareInput');
  if (!drawer) return;
  if (defaultFare !== null && fareInput) {
    fareInput.value = defaultFare;
    drawer.classList.add('open-drawer');
  } else {
    drawer.classList.toggle('open-drawer');
  }
  if (drawer.classList.contains('open-drawer') && fareInput) {
    fareInput.focus();
  }
}

function closeFareDrawer() {
  const drawer = document.getElementById('fareDrawer');
  if (drawer) drawer.classList.remove('open-drawer');
}

async function submitTransportFare(e) {
  e.preventDefault();
  if (!window.ACTIVE_BOOKING_ID) return;
  const btn = document.getElementById('chatFareSubmitBtn');
  if (btn) btn.disabled = true;

  const fd = new FormData();
  fd.append('action', 'send_fare_offer');
  fd.append('booking_id', window.ACTIVE_BOOKING_ID);
  fd.append('fare_amount', document.getElementById('chatFareInput').value);
  fd.append('message', document.getElementById('chatFareNoteInput').value);
  fd.append('csrf_token', window.BUILDBACK_CSRF);
  try {
    const res = await bbFetch(`${window.BUILDBACK_BASE}/api/transport.php`, { method: 'POST', body: fd });
    showToast(res.message, 'success');
    closeFareDrawer();
    const noteInput = document.getElementById('chatFareNoteInput');
    if (noteInput) noteInput.value = '';
    lastMessageId = 0;
    await pollChatMessages(true);
  } catch (err) {
    showToast(err.message, 'error');
  } finally {
    if (btn) btn.disabled = false;
  }
}

async function respondTransportFare(offerId) {
  if (!window.ACTIVE_BOOKING_ID) return;
  const fd = new FormData();
  fd.append('action', 'accept_fare_offer');
  fd.append('booking_id', window.ACTIVE_BOOKING_ID);
  fd.append('offer_id', offerId);
  fd.append('csrf_token', window.BUILDBACK_CSRF);
  try {
    const res = await bbFetch(`${window.BUILDBACK_BASE}/api/transport.php`, { method: 'POST', body: fd });
    showToast(res.message, 'success');
    window.ACTIVE_BOOKING_STATUS = 'Accepted';
    lastMessageId = 0;
    await pollChatMessages(true);
  } catch (err) {
    showToast(err.message, 'error');
  }
}

async function pollChatMessages(initial = false) {
  const convId = window.ACTIVE_CONV_ID;
  if (isPolling || !convId) return;
  isPolling = true;
  try {
    const res = await bbFetch(`${window.BUILDBACK_BASE}/api/chat.php?action=poll&conv_id=${convId}&after_id=${lastMessageId}`);
    if (Array.isArray(res.offers)) {
      res.offers.forEach(o => { offersById[o.id] = o; });
    }
    const container = document.getElementById('chatMessages');
    if (initial) container.innerHTML = '';

    if (Array.isArray(res.messages) && res.messages.length > 0) {
      const wasNearBottom = (container.scrollHeight - container.scrollTop - container.clientHeight) < 120;
      res.messages.forEach(m => {
        if (m.id <= lastMessageId) return;
        lastMessageId = m.id;
        container.appendChild(renderMessageNode(m));
      });
      if (initial || wasNearBottom) {
        container.scrollTop = container.scrollHeight;
      }
    } else if (initial && lastMessageId === 0) {
      const emptyPrompt = window.ACTIVE_CONV_TYPE === 'transport'
        ? 'No messages yet. Say hello to coordinate pickup time, gate access, or delivery details!'
        : 'No messages yet. Say hello or click <strong>Make Price Offer</strong> to start bargaining!';
      container.innerHTML = `<div class="chat-empty-state">${emptyPrompt}</div>`;
    }
    refreshOfferCards();
  } catch (err) {
    console.error(err);
    if (initial) {
      const container = document.getElementById('chatMessages');
      if (container) {
        container.innerHTML = `<div class="chat-empty-state" style="color:#DC2626;">Unable to load conversation: ${escapeHtml(err.message || 'Network error')}</div>`;
      }
    }
  } finally {
    isPolling = false;
  }
}

function renderMessageNode(m) {
  const mine = parseInt(m.sender_id, 10) === parseInt(window.CURRENT_USER_ID, 10);
  const wrap = document.createElement('div');

  if (m.message_type === 'offer' || m.message_type === 'counteroffer') {
    wrap.className = `msg-offer-card ${mine ? 'msg-offer-mine' : 'msg-offer-theirs'}`;
    wrap.dataset.offerId = m.offer_id || '';
    const liveOffer = (m.offer_id && offersById[m.offer_id]) ? offersById[m.offer_id] : null;
    const st = ((liveOffer ? liveOffer.status : m.offer_status) || 'pending').toLowerCase();

    if (window.ACTIVE_CONV_TYPE === 'transport') {
      const canActTransport = !mine && st === 'pending' && Boolean(window.ACTIVE_BOOKING_ID) && ['Requested', 'Accepted'].includes(window.ACTIVE_BOOKING_STATUS || '');
      const fareAmount = liveOffer ? liveOffer.fare_amount : m.offer_total_price;
      const fareNotes = liveOffer ? liveOffer.message : m.offer_notes;
      const titleLabel = m.message_type === 'counteroffer'
        ? (mine ? 'Your Counter Fare Offer' : `Counter Fare from ${m.sender_name}`)
        : (mine ? 'Your Proposed Fare' : `Fare Offer from ${m.sender_name}`);

      wrap.innerHTML = `
        <div class="offer-card-head">
          <strong style="font-size:0.88rem;">${escapeHtml(titleLabel)}</strong>
          <span class="badge ${offerStatusBadgeClass(st)} offer-status-badge">${escapeHtml(st.toUpperCase())}</span>
        </div>
        <div class="offer-metrics">
          <div>
            <span>Proposed Fare</span>
            <strong style="color:var(--bb-green-text);font-size:1.05rem;">${formatInr(fareAmount)}</strong>
          </div>
          <div>
            <span>Sent By</span>
            <strong>${escapeHtml(m.sender_name)}</strong>
          </div>
        </div>
        ${fareNotes ? `<div class="offer-notes">${escapeHtml(fareNotes)}</div>` : ''}
        <div class="offer-meta">
          <span>Transport Fare Negotiation</span>
          <span>${escapeHtml(formatChatTime(m.created_at))}</span>
        </div>
        <div class="offer-actions-slot" style="display:${canActTransport ? 'flex' : 'none'};gap:8px;flex-wrap:wrap;margin-top:10px;">
          <button type="button" class="btn btn-primary btn-sm" onclick="respondTransportFare(${m.offer_id})">Accept Fare</button>
          <button type="button" class="btn btn-secondary btn-sm" onclick="openFareDrawer(${fareAmount || 0})">Counter Fare</button>
        </div>
        <div class="offer-accepted-slot" style="display:${st === 'accepted' && window.ACTIVE_BOOKING_ID ? 'flex' : 'none'};justify-content:space-between;align-items:center;margin-top:10px;padding-top:8px;border-top:1px solid var(--bb-border);">
          <span style="font-size:0.78rem;color:var(--bb-green-text);font-weight:600;">Fare accepted &amp; booking confirmed</span>
          <a href="${window.BUILDBACK_BASE}/transport/view.php?id=${window.ACTIVE_BOOKING_ID}" class="btn btn-primary btn-sm">Open Booking &rarr;</a>
        </div>
      `;
      return wrap;
    }

    const canAct = !mine && st === 'pending';
    const qty = liveOffer ? liveOffer.quantity : m.offer_quantity;
    const unitPrice = liveOffer ? liveOffer.unit_price : m.offer_unit_price;
    const totalPrice = liveOffer ? liveOffer.total_price : m.offer_total_price;
    const notes = liveOffer ? liveOffer.notes : m.offer_notes;
    const unit = window.ACTIVE_MATERIAL_UNIT || 'units';
    const titleLabel = m.message_type === 'counteroffer'
      ? (mine ? 'Your Counteroffer' : `Counteroffer from ${m.sender_name}`)
      : (mine ? 'Your Price Offer' : `Price Offer from ${m.sender_name}`);

    wrap.innerHTML = `
      <div class="offer-card-head">
        <strong style="font-size:0.88rem;">${escapeHtml(titleLabel)}</strong>
        <span class="badge ${offerStatusBadgeClass(st)} offer-status-badge">${escapeHtml(st.toUpperCase())}</span>
      </div>
      <div class="offer-metrics">
        <div>
          <span>Quantity</span>
          <strong>${escapeHtml(qty)} ${escapeHtml(unit)}</strong>
        </div>
        <div>
          <span>Unit Rate</span>
          <strong>${formatInr(unitPrice)}</strong>
        </div>
        <div>
          <span>Total Offer</span>
          <strong style="color:var(--bb-green-text);">${formatInr(totalPrice)}</strong>
        </div>
      </div>
      ${notes ? `<div class="offer-notes">${escapeHtml(notes)}</div>` : ''}
      <div class="offer-meta">
        <span>Expires: ${escapeHtml(formatChatTime(m.offer_expires_at || ''))}</span>
        <span>${escapeHtml(formatChatTime(m.created_at))}</span>
      </div>
      <div class="offer-actions-slot" style="display:${canAct ? 'flex' : 'none'};gap:8px;flex-wrap:wrap;margin-top:10px;">
        <button type="button" class="btn btn-primary btn-sm" onclick="respondOffer(${m.offer_id}, 'accept_offer')">Accept Offer</button>
        <button type="button" class="btn btn-secondary btn-sm" onclick="openOfferDrawer('counter_offer', ${m.offer_id}, ${qty || 1}, ${unitPrice || 0})">Counteroffer</button>
        <button type="button" class="btn btn-ghost btn-sm" style="color:#DC2626;" onclick="respondOffer(${m.offer_id}, 'reject_offer')">Reject</button>
      </div>
      <div class="offer-accepted-slot" style="display:${st === 'accepted' ? 'flex' : 'none'};justify-content:space-between;align-items:center;margin-top:10px;padding-top:8px;border-top:1px solid var(--bb-border);">
        <span style="font-size:0.78rem;color:var(--bb-green-text);font-weight:600;">Deal ready for final confirmation</span>
        <a href="${window.BUILDBACK_BASE}/buyer/transactions.php" class="btn btn-primary btn-sm">Open Deals &rarr;</a>
      </div>
    `;
    return wrap;
  }

  if (m.message_type === 'system') {
    const isMultiLine = String(m.body || '').includes('\n');
    wrap.className = isMultiLine ? 'msg-system msg-system-card' : 'msg-system';
    wrap.textContent = m.body;
    return wrap;
  }

  wrap.className = `msg-bubble ${mine ? 'msg-mine' : 'msg-theirs'}`;
  let html = '';
  if (!mine && m.sender_name) {
    html += `<div class="msg-sender-name">${escapeHtml(m.sender_name)}</div>`;
  }
  if (m.attachment_path) {
    const imgUrl = `${window.BUILDBACK_BASE}/${escapeHtml(m.attachment_path)}`;
    html += `<a href="${imgUrl}" target="_blank" rel="noopener noreferrer" style="display:block;margin-bottom:${m.body ? '6px' : '2px'};"><img src="${imgUrl}" alt="Shared attachment" style="display:block;max-width:240px;width:100%;border-radius:10px;"></a>`;
  }
  if (m.body) {
    html += `<div class="msg-text">${escapeHtml(m.body)}</div>`;
  }
  html += `<div class="msg-time">${escapeHtml(formatChatTime(m.created_at))}</div>`;
  wrap.innerHTML = html;
  return wrap;
}

function refreshOfferCards() {
  document.querySelectorAll('.msg-offer-card[data-offer-id]').forEach(card => {
    const oid = card.dataset.offerId;
    const o = offersById[oid];
    if (!o) return;
    const st = (o.status || 'pending').toLowerCase();
    const badge = card.querySelector('.offer-status-badge');
    if (badge) {
      badge.textContent = st.toUpperCase();
      badge.className = `badge ${offerStatusBadgeClass(st)} offer-status-badge`;
    }
    const slot = card.querySelector('.offer-actions-slot');
    if (slot) {
      let canAct = parseInt(o.offered_by, 10) !== parseInt(window.CURRENT_USER_ID, 10) && st === 'pending';
      if (window.ACTIVE_CONV_TYPE === 'transport') {
        canAct = canAct && Boolean(window.ACTIVE_BOOKING_ID) && ['Requested', 'Accepted'].includes(window.ACTIVE_BOOKING_STATUS || '');
      }
      slot.style.display = canAct ? 'flex' : 'none';
    }
    const accSlot = card.querySelector('.offer-accepted-slot');
    if (accSlot) {
      accSlot.style.display = st === 'accepted' ? 'flex' : 'none';
    }
  });
}

async function sendChatMessage(e) {
  e.preventDefault();
  const form = e.target;
  const bodyInput = document.getElementById('chatBodyInput');
  const fileInput = document.getElementById('chatImageInput');
  const hasBody = bodyInput && bodyInput.value.trim() !== '';
  const hasFile = fileInput && fileInput.files && fileInput.files.length > 0;
  if (!hasBody && !hasFile) return;

  const submitBtn = document.getElementById('chatSendBtn') || form.querySelector('button[type="submit"]');
  if (submitBtn) submitBtn.disabled = true;

  const fd = new FormData(form);
  fd.append('action', 'send');
  fd.append('conv_id', window.ACTIVE_CONV_ID);
  fd.append('csrf_token', window.BUILDBACK_CSRF);
  try {
    await bbFetch(`${window.BUILDBACK_BASE}/api/chat.php`, { method: 'POST', body: fd });
    form.reset();
    clearChatFile();
    await pollChatMessages();
  } catch (err) {
    showToast(err.message, 'error');
  } finally {
    if (submitBtn) submitBtn.disabled = false;
    if (bodyInput) bodyInput.focus();
  }
}

async function submitOffer(e) {
  e.preventDefault();
  const form = e.target;
  const submitBtn = document.getElementById('offerSubmitBtn');
  if (submitBtn) submitBtn.disabled = true;

  const fd = new FormData(form);
  const offerAction = fd.get('offer_action') || 'create_offer';
  fd.append('action', offerAction);
  fd.append('conv_id', window.ACTIVE_CONV_ID);
  fd.append('csrf_token', window.BUILDBACK_CSRF);
  try {
    const res = await bbFetch(`${window.BUILDBACK_BASE}/api/offers.php`, { method: 'POST', body: fd });
    showToast(res.message, 'success');
    closeOfferDrawer();
    document.getElementById('offerNotesInput').value = '';
    lastMessageId = 0;
    await pollChatMessages(true);
  } catch (err) {
    showToast(err.message, 'error');
  } finally {
    if (submitBtn) submitBtn.disabled = false;
  }
}

async function respondOffer(offerId, action) {
  const fd = new FormData();
  fd.append('action', action);
  fd.append('offer_id', offerId);
  fd.append('conv_id', window.ACTIVE_CONV_ID);
  fd.append('csrf_token', window.BUILDBACK_CSRF);
  try {
    const res = await bbFetch(`${window.BUILDBACK_BASE}/api/offers.php`, { method: 'POST', body: fd });
    showToast(res.message, 'success');
    lastMessageId = 0;
    await pollChatMessages(true);
  } catch (err) {
    showToast(err.message, 'error');
  }
}

document.addEventListener('DOMContentLoaded', () => {
  updateOfferPreview();
  pollChatMessages(true);
  setInterval(() => pollChatMessages(false), 3500);
});

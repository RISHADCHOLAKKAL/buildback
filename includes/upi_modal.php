<!-- Reusable Clean UPI Payment Interface Modal -->
<div id="bbUpiModal" style="display:none;position:fixed;inset:0;z-index:2500;background:rgba(15,23,42,0.58);backdrop-filter:blur(4px);align-items:center;justify-content:center;padding:16px;">
  <div class="bb-surface-frame" style="width:100%;max-width:410px;padding:24px;background:var(--bb-surface);color:var(--bb-ink);position:relative;animation:bbFadeUp 0.22s var(--bb-ease) both;">
    <button type="button" onclick="closeUpiModal()" aria-label="Close" style="position:absolute;top:14px;right:14px;background:none;border:none;font-size:1.4rem;color:var(--bb-muted);cursor:pointer;line-height:1;">&times;</button>

    <div style="text-align:center;margin-bottom:14px;">
      <span class="badge badge-green" style="margin-bottom:6px;">UPI Payment Window</span>
      <h3 style="margin:2px 0;font-size:1.25rem;" id="upiPayeeName">BuildBack Pay</h3>
      <div style="font-size:0.8rem;color:var(--bb-muted);" id="upiOrderRef">Order Reference</div>
      <div style="font-size:2rem;font-weight:800;color:var(--bb-green-text);margin-top:6px;" id="upiAmountText">₹0.00</div>
    </div>

    <div style="text-align:center;padding:12px;border:1px solid var(--bb-border);border-radius:12px;background:#FFFFFF;margin-bottom:12px;">
      <img id="upiQrImg" src="" alt="UPI QR Code" style="width:160px;height:160px;margin:0 auto;display:block;">
      <div style="margin-top:8px;font-size:0.78rem;color:#475569;display:flex;align-items:center;justify-content:center;gap:6px;">
        <span>UPI ID: <strong id="upiIdText">buildback@upi</strong></span>
        <button type="button" onclick="copyUpiId()" style="border:1px solid #CBD5E1;background:#F8FAFC;border-radius:6px;padding:2px 7px;font-size:0.7rem;cursor:pointer;">Copy</button>
      </div>
    </div>

    <div style="display:grid;grid-template-columns:repeat(4,1fr);gap:6px;margin-bottom:14px;">
      <a id="upiDeepLinkGpay" href="#" class="btn btn-secondary btn-sm" style="padding:6px 4px;font-size:0.74rem;justify-content:center;">GPay</a>
      <a id="upiDeepLinkPhonepe" href="#" class="btn btn-secondary btn-sm" style="padding:6px 4px;font-size:0.74rem;justify-content:center;">PhonePe</a>
      <a id="upiDeepLinkPaytm" href="#" class="btn btn-secondary btn-sm" style="padding:6px 4px;font-size:0.74rem;justify-content:center;">Paytm</a>
      <a id="upiDeepLinkBhim" href="#" class="btn btn-secondary btn-sm" style="padding:6px 4px;font-size:0.74rem;justify-content:center;">BHIM</a>
    </div>

    <div class="form-group" style="margin-bottom:12px;">
      <label class="form-label" style="font-size:0.8rem;">Enter UPI Transaction ID / UTR (after paying)</label>
      <input type="text" id="upiUtrInput" class="form-control" placeholder="e.g., 435612987451" maxlength="60">
    </div>

    <div style="display:flex;gap:8px;">
      <button type="button" class="btn btn-secondary" style="flex:1;" onclick="closeUpiModal()">Cancel</button>
      <button type="button" class="btn btn-primary" style="flex:2;" onclick="confirmUpiModalSubmit()">I Have Paid &rarr;</button>
    </div>
    <div style="text-align:center;font-size:0.72rem;color:var(--bb-muted);margin-top:8px;">
      Payment is verified by the recipient before the order closes.
    </div>
  </div>
</div>

<script>
let _upiSubmitCallback = null;

function openUpiModal({ payee, amount, refCode, defaultUtr = '', upiId = 'buildback@upi', onConfirm }) {
  const numAmt = Math.max(0, parseFloat(amount) || 0).toFixed(2);
  const upiUri = `upi://pay?pa=${encodeURIComponent(upiId)}&pn=${encodeURIComponent(payee)}&am=${encodeURIComponent(numAmt)}&cu=INR&tn=${encodeURIComponent('BuildBack ' + refCode)}`;

  document.getElementById('upiPayeeName').textContent = payee;
  document.getElementById('upiOrderRef').textContent = refCode;
  document.getElementById('upiAmountText').textContent = '₹' + Number(numAmt).toLocaleString('en-IN', { minimumFractionDigits: 2 });
  document.getElementById('upiIdText').textContent = upiId;
  document.getElementById('upiQrImg').src = `https://api.qrserver.com/v1/create-qr-code/?size=160x160&data=${encodeURIComponent(upiUri)}`;
  document.getElementById('upiUtrInput').value = defaultUtr || '';

  ['Gpay', 'Phonepe', 'Paytm', 'Bhim'].forEach(app => {
    const a = document.getElementById('upiDeepLink' + app);
    if (a) a.href = upiUri;
  });

  _upiSubmitCallback = onConfirm;
  const modal = document.getElementById('bbUpiModal');
  modal.style.display = 'flex';
}

function closeUpiModal() {
  document.getElementById('bbUpiModal').style.display = 'none';
  _upiSubmitCallback = null;
}

function copyUpiId() {
  const id = document.getElementById('upiIdText').textContent;
  navigator.clipboard?.writeText(id).then(() => showToast('UPI ID copied!', 'success')).catch(() => prompt('Copy UPI ID:', id));
}

function confirmUpiModalSubmit() {
  const utr = document.getElementById('upiUtrInput').value.trim();
  if (!utr) {
    showToast('Please enter your UPI Transaction ID / UTR reference.', 'warning');
    document.getElementById('upiUtrInput').focus();
    return;
  }
  const cb = _upiSubmitCallback;
  closeUpiModal();
  if (typeof cb === 'function') cb(utr);
}
</script>


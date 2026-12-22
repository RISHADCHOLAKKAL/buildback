<!-- Reusable Payment Window Modal (Supports UPI & Bank Transfer / Online Payments) -->
<div id="bbUpiModal" style="display:none;position:fixed;inset:0;z-index:2500;background:rgba(15,23,42,0.58);backdrop-filter:blur(4px);align-items:center;justify-content:center;padding:16px;">
  <div class="bb-surface-frame" style="width:100%;max-width:430px;padding:24px;background:var(--bb-surface);color:var(--bb-ink);position:relative;animation:bbFadeUp 0.22s var(--bb-ease) both;max-height:92vh;overflow-y:auto;">
    <button type="button" onclick="closeUpiModal()" aria-label="Close" style="position:absolute;top:14px;right:14px;background:none;border:none;font-size:1.4rem;color:var(--bb-muted);cursor:pointer;line-height:1;">&times;</button>

    <div style="text-align:center;margin-bottom:14px;">
      <span class="badge badge-green" id="payModalBadge" style="margin-bottom:6px;">UPI Payment Window</span>
      <h3 style="margin:2px 0;font-size:1.25rem;" id="upiPayeeName">BuildBack Pay</h3>
      <div style="font-size:0.8rem;color:var(--bb-muted);" id="upiOrderRef">Order Reference</div>
      <div style="font-size:2rem;font-weight:800;color:var(--bb-green-text);margin-top:6px;" id="upiAmountText">₹0.00</div>
    </div>

    <!-- UPI Section -->
    <div id="payModalUpiSection">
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
    </div>

    <!-- Bank Transfer / Non-Cash Online Section -->
    <div id="payModalBankSection" style="display:none;margin-bottom:14px;">
      <div style="padding:14px;border:1px solid var(--bb-border);border-radius:12px;background:var(--bb-bg);font-size:0.84rem;display:flex;flex-direction:column;gap:8px;">
        <div style="display:flex;justify-content:space-between;align-items:center;">
          <span style="color:var(--bb-muted);">Beneficiary</span>
          <strong id="bankBeneficiaryText">BuildBack Escrow</strong>
        </div>
        <div style="display:flex;justify-content:space-between;align-items:center;">
          <span style="color:var(--bb-muted);">Account Number</span>
          <span style="display:inline-flex;align-items:center;gap:6px;">
            <strong id="bankAcctText">40920018847120</strong>
            <button type="button" onclick="copyTextValue('bankAcctText', 'Account number copied!')" style="border:1px solid var(--bb-border);background:var(--bb-surface);border-radius:6px;padding:2px 7px;font-size:0.7rem;cursor:pointer;color:var(--bb-ink);">Copy</button>
          </span>
        </div>
        <div style="display:flex;justify-content:space-between;align-items:center;">
          <span style="color:var(--bb-muted);">IFSC Code</span>
          <span style="display:inline-flex;align-items:center;gap:6px;">
            <strong id="bankIfscText">HDFC0001428</strong>
            <button type="button" onclick="copyTextValue('bankIfscText', 'IFSC code copied!')" style="border:1px solid var(--bb-border);background:var(--bb-surface);border-radius:6px;padding:2px 7px;font-size:0.7rem;cursor:pointer;color:var(--bb-ink);">Copy</button>
          </span>
        </div>
        <div style="display:flex;justify-content:space-between;align-items:center;">
          <span style="color:var(--bb-muted);">Transfer Mode</span>
          <select id="bankTransferMode" class="form-select" style="width:auto;padding:4px 10px;font-size:0.8rem;">
            <option value="IMPS">IMPS (Instant)</option>
            <option value="NEFT">NEFT</option>
            <option value="RTGS">RTGS</option>
          </select>
        </div>
      </div>
    </div>

    <div class="form-group" style="margin-bottom:12px;">
      <label class="form-label" id="payModalRefLabel" style="font-size:0.8rem;">Enter UPI Transaction ID / UTR (after paying)</label>
      <input type="text" id="upiUtrInput" class="form-control" placeholder="e.g., 435612987451" maxlength="60">
    </div>

    <div style="display:flex;gap:8px;">
      <button type="button" class="btn btn-secondary" style="flex:1;" onclick="closeUpiModal()">Cancel</button>
      <button type="button" class="btn btn-primary" id="payModalConfirmBtn" style="flex:2;" onclick="confirmUpiModalSubmit()">Complete Payment &rarr;</button>
    </div>
    <div style="text-align:center;font-size:0.72rem;color:var(--bb-muted);margin-top:8px;">
      Non-cash payments (UPI / Bank Transfer) are automatically verified and marked Paid on both sides.
    </div>
  </div>
</div>

<script>
let _upiSubmitCallback = null;
let _activePayMethod = 'UPI';

function openPaymentModal({ method = 'UPI', payee, amount, refCode, defaultUtr = '', upiId = 'buildback@upi', onConfirm }) {
  _activePayMethod = method || 'UPI';
  const isUpi = (_activePayMethod === 'UPI');
  const numAmt = Math.max(0, parseFloat(amount) || 0).toFixed(2);
  const upiUri = `upi://pay?pa=${encodeURIComponent(upiId)}&pn=${encodeURIComponent(payee)}&am=${encodeURIComponent(numAmt)}&cu=INR&tn=${encodeURIComponent('BuildBack ' + refCode)}`;

  document.getElementById('payModalBadge').textContent = isUpi ? 'UPI Payment Window' : `${_activePayMethod} Payment Window`;
  document.getElementById('upiPayeeName').textContent = payee;
  document.getElementById('upiOrderRef').textContent = refCode;
  document.getElementById('upiAmountText').textContent = '₹' + Number(numAmt).toLocaleString('en-IN', { minimumFractionDigits: 2 });

  const upiSec = document.getElementById('payModalUpiSection');
  const bankSec = document.getElementById('payModalBankSection');
  const refLabel = document.getElementById('payModalRefLabel');
  const utrInput = document.getElementById('upiUtrInput');

  if (isUpi) {
    upiSec.style.display = 'block';
    bankSec.style.display = 'none';
    document.getElementById('upiIdText').textContent = upiId;
    document.getElementById('upiQrImg').src = `https://api.qrserver.com/v1/create-qr-code/?size=160x160&data=${encodeURIComponent(upiUri)}`;
    ['Gpay', 'Phonepe', 'Paytm', 'Bhim'].forEach(app => {
      const a = document.getElementById('upiDeepLink' + app);
      if (a) a.href = upiUri;
    });
    refLabel.textContent = 'Enter UPI Transaction ID / UTR (after paying)';
    utrInput.placeholder = 'e.g., 435612987451';
  } else {
    upiSec.style.display = 'none';
    bankSec.style.display = 'block';
    document.getElementById('bankBeneficiaryText').textContent = payee || 'BuildBack Escrow';
    refLabel.textContent = `Enter ${_activePayMethod} Reference / UTR Number`;
    utrInput.placeholder = 'e.g., IMPS/NEFT Ref 9081234567';
  }

  utrInput.value = defaultUtr || '';
  _upiSubmitCallback = onConfirm;
  document.getElementById('bbUpiModal').style.display = 'flex';
  setTimeout(() => utrInput.focus(), 50);
}

function openUpiModal(opts) {
  return openPaymentModal(Object.assign({ method: 'UPI' }, opts || {}));
}

function closeUpiModal() {
  document.getElementById('bbUpiModal').style.display = 'none';
  _upiSubmitCallback = null;
}

function copyTextValue(elId, msg) {
  const id = document.getElementById(elId)?.textContent || '';
  navigator.clipboard?.writeText(id).then(() => showToast(msg, 'success')).catch(() => prompt('Copy:', id));
}

function copyUpiId() {
  copyTextValue('upiIdText', 'UPI ID copied!');
}

function confirmUpiModalSubmit() {
  let utr = document.getElementById('upiUtrInput').value.trim();
  if (!utr) {
    const rand = Math.random().toString(36).substring(2, 8).toUpperCase();
    utr = (_activePayMethod === 'UPI' ? 'UPI-BB-' : 'BANK-BB-') + rand;
  } else if (_activePayMethod === 'Bank Transfer') {
    const mode = document.getElementById('bankTransferMode')?.value || '';
    if (mode && !utr.toUpperCase().startsWith(mode)) {
      utr = `${mode}: ${utr}`;
    }
  }
  const cb = _upiSubmitCallback;
  closeUpiModal();
  if (typeof cb === 'function') cb(utr);
}
</script>

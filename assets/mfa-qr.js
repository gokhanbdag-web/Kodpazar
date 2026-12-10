'use strict';
document.querySelectorAll('[data-mfa-qr]').forEach(container => {
  const key = container.querySelector('[data-mfa-secret]');
  const image = container.querySelector('[data-mfa-image]');
  if (!key || !image || typeof qrcode !== 'function') return;
  const secret = key.textContent.trim();
  if (!/^[A-Z2-7]{32}$/.test(secret)) return;
  try {
    const label = 'KodPazar:' + encodeURIComponent(container.dataset.mfaAccount);
    const uri = 'otpauth://totp/' + label + '?secret=' + secret + '&issuer=KodPazar&algorithm=SHA1&digits=6&period=30';
    const qr = qrcode(0, 'M');
    qr.addData(uri, 'Byte');
    qr.make();
    image.src = qr.createDataURL(4, 16);
    image.hidden = false;
  } catch (_) {
    // Manual setup remains available if QR rendering is unsupported.
  }
});

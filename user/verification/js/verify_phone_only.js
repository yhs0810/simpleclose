document.addEventListener('DOMContentLoaded', function() {
  const sendForm = document.getElementById('sendOtpForm');
  const verifyForm = document.getElementById('verifyOtpForm');

  if (sendForm) {
    sendForm.addEventListener('submit', function(e) {
      e.preventDefault();
      const raw = document.getElementById('phoneInput').value.trim();
      const ccSel = document.getElementById('countryCode');
      const cc = ccSel ? ccSel.value : '';

      const digits = raw.replace(/\D/g, '');
      let formatted = raw;
      if (/^\d{10}$/.test(digits)) {
        formatted = `${digits.slice(0,3)}-${digits.slice(3,6)}-${digits.slice(6)}`;
      }

      const full = (cc && formatted[0] !== '+') ? `${cc} ${formatted}` : formatted;
      const hidden = document.getElementById('phoneHidden');
      if (hidden) hidden.value = full;

      fetch('/user/verification/api_phone_send.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'phone=' + encodeURIComponent(full)
      }).then(r => {
        if (r.ok) alert('Verification code sent!');
        else alert('Invalid phone number format.');
      }).catch(() => alert('Connection error. Please try again.'));
    });
  }

  if (verifyForm) {
    verifyForm.addEventListener('submit', function(e) {
      e.preventDefault();
      if (!document.getElementById('phoneHidden').value) {
        const raw = document.getElementById('phoneInput').value || '';
        const digits = raw.replace(/\D/g, '');
        if (/^\d{10}$/.test(digits)) {
          document.getElementById('phoneHidden').value = `${digits.slice(0,3)}-${digits.slice(3,6)}-${digits.slice(6)}`;
        } else {
          document.getElementById('phoneHidden').value = raw.trim();
        }
      }

      const fd = new FormData(verifyForm);
      const body = new URLSearchParams();
      for (const [k,v] of fd.entries()) body.append(k, String(v));

      fetch('/user/verification/api_phone_verify.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: body.toString()
      }).then(r => r.json())
        .then(d => {
          if (d && d.success) {
            alert('Phone verified successfully!');
            window.location.href = '/user/login.php?verified=success';
          } else {
            alert((d && d.error) ? d.error : 'Verification failed.');
          }
        }).catch(() => alert('Connection error. Please try again.'));
    });
  }
});



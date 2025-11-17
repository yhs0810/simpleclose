document.addEventListener('DOMContentLoaded', function() {
  const form = document.getElementById('emailVerifyForm');
  if (!form) return;

  form.addEventListener('submit', function(e) {
    e.preventDefault();
    const code = document.getElementById('emailCodeInput').value.trim();
    const errorDiv = document.getElementById('emailError');
    const successDiv = document.getElementById('emailSuccess');
    const btn = form.querySelector('button[type="submit"]');

    errorDiv.style.display = 'none';
    successDiv.style.display = 'none';
    btn.disabled = true;
    btn.textContent = 'Verifying...';

    fetch('/user/verification/api_email_verify.php', {
      method: 'POST',
      headers: {'Content-Type': 'application/x-www-form-urlencoded'},
      body: 'code=' + encodeURIComponent(code)
    }).then(r => r.json())
      .then(d => {
        if (d && d.success) {
          successDiv.textContent = d.message || 'Email verified successfully!';
          successDiv.style.display = 'block';
          setTimeout(() => {
            window.location.href = '/user/verification/verify_phone.php';
          }, 800);
        } else {
          errorDiv.textContent = (d && d.error) ? d.error : 'Verification failed.';
          errorDiv.style.display = 'block';
          btn.disabled = false;
          btn.textContent = 'Verify';
        }
      }).catch(() => {
        errorDiv.textContent = 'Connection error. Please try again.';
        errorDiv.style.display = 'block';
        btn.disabled = false;
        btn.textContent = 'Verify';
      });
  });
});



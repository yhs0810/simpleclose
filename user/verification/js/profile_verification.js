/**
 * Profile Verification JavaScript
 * Handles email and phone verification form submissions
 */

document.addEventListener('DOMContentLoaded', function() {
    // Redirect to login after phone verification success
    const phoneSuccessMsg = document.getElementById('phoneSuccessMessage');
    if (phoneSuccessMsg) {
        setTimeout(function() {
            window.location.href = '/user/login.php?verified=success';
        }, 2000);
    }

    // Email verification form handler
    const emailForm = document.getElementById('emailVerifyForm');
    if (emailForm) {
        emailForm.addEventListener('submit', function(e) {
            e.preventDefault();
            
            const code = document.getElementById('emailCodeInput').value;
            const errorDiv = document.getElementById('emailError');
            const successDiv = document.getElementById('emailSuccess');
            const submitBtn = emailForm.querySelector('button[type="submit"]');
            
            // Hide previous messages
            errorDiv.style.display = 'none';
            successDiv.style.display = 'none';
            
            // Disable submit button
            submitBtn.disabled = true;
            submitBtn.textContent = 'Verifying...';
            
            fetch('/user/verification/api_email_verify.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'code=' + encodeURIComponent(code)
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    successDiv.textContent = data.message;
                    successDiv.style.display = 'block';
                    // 이메일 인증 성공 -> 1초 후 전화 인증 섹션으로 스크롤/포커스 이동
                    setTimeout(() => {
                        // 우선 페이지 새로 고침으로 상태 반영
                        window.location.href = window.location.pathname + '#phone';
                        // 혹시 해시만 이동이 필요한 경우 대비
                        const phoneSection = document.getElementById('phone');
                        if (phoneSection) {
                            phoneSection.scrollIntoView({behavior:'smooth', block:'start'});
                        }
                    }, 1000);
                } else {
                    errorDiv.textContent = data.error;
                    errorDiv.style.display = 'block';
                    submitBtn.disabled = false;
                    submitBtn.textContent = 'Verify';
                }
            })
            .catch(error => {
                errorDiv.textContent = 'Connection error. Please try again.';
                errorDiv.style.display = 'block';
                submitBtn.disabled = false;
                submitBtn.textContent = 'Verify';
            });
        });
    }

    // Sync phone input to hidden field and send OTP
    const sendOtpForm = document.getElementById('sendOtpForm');
    if (sendOtpForm) {
        sendOtpForm.addEventListener('submit', function(e) {
            e.preventDefault();
            const phone = document.getElementById('phoneInput').value.trim();

            // Accept: 123-456-7890 OR 1234567890 (auto-format to 3-3-4)
            const hyphenPattern = /^\d{3}-\d{3}-\d{4}$/;
            const digitsOnly = phone.replace(/\D/g, '');
            let localNumber = '';

            if (hyphenPattern.test(phone)) {
                localNumber = phone;
            } else if (/^\d{10}$/.test(digitsOnly)) {
                localNumber = `${digitsOnly.slice(0,3)}-${digitsOnly.slice(3,6)}-${digitsOnly.slice(6)}`;
            } else {
                alert('Please enter a valid 10-digit number (e.g. 123-456-7890 or 1234567890).');
                return;
            }
            const cc = (document.getElementById('countryCode') && document.getElementById('countryCode').value) || '';
            // Normalize: attach cc if not already present
            let fullNumber = localNumber;
            if (cc && !fullNumber.startsWith('+')) {
                fullNumber = cc + ' ' + fullNumber;
            }
            document.getElementById('phoneHidden').value = fullNumber;
            
            fetch('/user/verification/api_phone_send.php', {
                method: 'POST',
                headers: {'Content-Type': 'application/x-www-form-urlencoded'},
                body: 'phone=' + encodeURIComponent(fullNumber)
            })
            .then(response => {
                if (response.ok) {
                    alert('Verification code sent!\n\nPlease enter the 6-digit code you received by SMS below.');
                } else {
                    // Show concise message only (in English), hide server details
                    alert('Invalid phone number format. Use 123-456-7890 or 1234567890.');
                }
            })
            .catch(error => {
                alert('❌ Connection failed: ' + error + '\n\nPlease make sure the server is running.');
            });
        });
    }

    // Update hidden phone field when verifying
    const verifyOtpForm = document.getElementById('verifyOtpForm');
    if (verifyOtpForm) {
        verifyOtpForm.addEventListener('submit', function(e) {
            e.preventDefault();
            // Ensure hidden phone populated
            if (!document.getElementById('phoneHidden').value) {
                const raw = document.getElementById('phoneInput').value || '';
                const digits = raw.replace(/\D/g, '');
                if (/^\d{10}$/.test(digits)) {
                    document.getElementById('phoneHidden').value = `${digits.slice(0,3)}-${digits.slice(3,6)}-${digits.slice(6)}`;
                } else {
                    document.getElementById('phoneHidden').value = raw.trim();
                }
            }

            const fd = new FormData(verifyOtpForm);
            const formData = new URLSearchParams();
            for (const [k, v] of fd.entries()) {
                formData.append(k, String(v));
            }
            fetch('/user/verification/api_phone_verify.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: formData.toString()
            }).then(r => r.json())
              .then(d => {
                if (d && d.success) {
                    alert('Phone verified successfully!');
                    window.location.href = '/user/login.php?verified=success';
                } else {
                    const msg = (d && d.error) ? d.error : 'Verification failed.';
                    alert(msg);
                }
              }).catch(() => alert('Connection error. Please try again.'));
        });
    }
});


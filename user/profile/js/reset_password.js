/**
 * Reset Password JavaScript
 * 새 비밀번호 설정 폼 처리
 */

document.addEventListener('DOMContentLoaded', function() {
  const form = document.getElementById('resetPasswordForm');
  const submitBtn = document.getElementById('submitBtn');
  const messageContainer = document.getElementById('messageContainer');

  if (form) {
    form.addEventListener('submit', function(e) {
      e.preventDefault();

      const newPassword = document.getElementById('new_password').value;
      const confirmPassword = document.getElementById('confirm_password').value;
      const token = document.querySelector('input[name="token"]').value;

      // 비밀번호 확인
      if (newPassword !== confirmPassword) {
        showMessage('Passwords do not match', 'error');
        return;
      }

      if (newPassword.length < 6) {
        showMessage('Password must be at least 6 characters', 'error');
        return;
      }

      // 버튼 비활성화
      submitBtn.disabled = true;
      submitBtn.querySelector('span').textContent = 'Resetting...';

      // API 호출
      fetch('reset_password_api.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'token=' + encodeURIComponent(token) + '&new_password=' + encodeURIComponent(newPassword)
      })
      .then(response => response.json())
      .then(data => {
        if (data.success) {
          showMessage(data.message || 'Password reset successfully!', 'success');
          
          // 2초 후 로그인 페이지로 이동
          setTimeout(() => {
            window.location.href = '../login.php?msg=password_reset';
          }, 2000);
        } else {
          showMessage(data.message || 'Failed to reset password', 'error');
          submitBtn.disabled = false;
          submitBtn.querySelector('span').textContent = 'Reset Password';
        }
      })
      .catch(error => {
        console.error('Error:', error);
        showMessage('An error occurred. Please try again.', 'error');
        submitBtn.disabled = false;
        submitBtn.querySelector('span').textContent = 'Reset Password';
      });
    });
  }

  function showMessage(message, type) {
    messageContainer.innerHTML = '';
    
    const messageDiv = document.createElement('div');
    messageDiv.className = 'alert alert-' + type;
    
    const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    icon.setAttribute('width', '20');
    icon.setAttribute('height', '20');
    icon.setAttribute('viewBox', '0 0 24 24');
    icon.setAttribute('fill', 'none');
    icon.setAttribute('stroke', 'currentColor');
    icon.setAttribute('stroke-width', '2');
    
    if (type === 'success') {
      const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
      path.setAttribute('d', 'M9 12L11 14L15 10M21 12C21 16.9706 16.9706 21 12 21C7.02944 21 3 16.9706 3 12C3 7.02944 7.02944 3 12 3C16.9706 3 21 7.02944 21 12Z');
      icon.appendChild(path);
    } else {
      const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
      path.setAttribute('d', 'M12 9V13M12 17H12.01M21 12C21 16.9706 16.9706 21 12 21C7.02944 21 3 16.9706 3 12C3 7.02944 7.02944 3 12 3C16.9706 3 21 7.02944 21 12Z');
      icon.appendChild(path);
    }
    
    const text = document.createTextNode(message);
    
    messageDiv.appendChild(icon);
    messageDiv.appendChild(text);
    messageContainer.appendChild(messageDiv);
    
    messageContainer.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
  }
});

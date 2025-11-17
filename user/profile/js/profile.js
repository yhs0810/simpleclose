/**
 * Profile Page JavaScript
 * 프로필 수정 및 계정 관리 기능
 */

document.addEventListener('DOMContentLoaded', function() {
  // 요소 가져오기
  const changePasswordBtn = document.getElementById('changePasswordBtn');
  const deleteAccountBtn = document.getElementById('deleteAccountBtn');
  const deleteModal = document.getElementById('deleteModal');
  const closeDeleteModal = document.getElementById('closeDeleteModal');
  const cancelDeleteBtn = document.getElementById('cancelDeleteBtn');
  const confirmDeleteBtn = document.getElementById('confirmDeleteBtn');
  const messageContainer = document.getElementById('messageContainer');

  // 프로필 이미지 업로드
  const uploadAvatarBtn = document.getElementById('uploadAvatarBtn');
  const profileImageInput = document.getElementById('profileImageInput');
  const profileAvatar = document.getElementById('profileAvatar');

  if (uploadAvatarBtn && profileImageInput) {
    uploadAvatarBtn.addEventListener('click', function() {
      profileImageInput.click();
    });

    profileImageInput.addEventListener('change', function(e) {
      const file = e.target.files[0];
      
      if (!file) return;

      // 파일 타입 체크
      if (!file.type.startsWith('image/')) {
        showMessage('Please select an image file', 'error');
        return;
      }

      // 파일 크기 체크 (5MB)
      if (file.size > 5 * 1024 * 1024) {
        showMessage('Image size must be less than 5MB', 'error');
        return;
      }

      // FormData로 업로드
      const formData = new FormData();
      formData.append('action', 'upload_profile_image');
      formData.append('profile_image', file);

      // 로딩 상태 표시
      uploadAvatarBtn.disabled = true;

      fetch('profile_api.php', {
        method: 'POST',
        body: formData
      })
      .then(response => response.json())
      .then(data => {
        if (data.success) {
          showMessage(data.message || 'Profile image updated successfully!', 'success');
          
          // 이미지 미리보기 업데이트
          if (data.image_url) {
            profileAvatar.innerHTML = `<img src="${data.image_url}?t=${Date.now()}" alt="Profile" class="profile-avatar-img">`;
          }
        } else {
          showMessage(data.message || 'Failed to upload image', 'error');
        }
      })
      .catch(error => {
        console.error('Error:', error);
        showMessage('An error occurred. Please try again.', 'error');
      })
      .finally(() => {
        uploadAvatarBtn.disabled = false;
        profileImageInput.value = ''; // Reset input
      });
    });
  }

  // Update Name Information
  const updateNameBtn = document.getElementById('updateNameBtn');
  const firstNameInput = document.getElementById('firstNameInput');
  const middleNameInput = document.getElementById('middleNameInput');
  const lastNameInput = document.getElementById('lastNameInput');

  if (updateNameBtn) {
    updateNameBtn.addEventListener('click', function() {
      const firstName = firstNameInput.value.trim();
      const middleName = middleNameInput.value.trim();
      const lastName = lastNameInput.value.trim();

      // Validation
      if (!firstName) {
        showMessage('First name is required.', 'error');
        return;
      }

      if (!lastName) {
        showMessage('Last name is required.', 'error');
        return;
      }

      // Disable button
      updateNameBtn.disabled = true;
      updateNameBtn.textContent = 'Saving...';

      // API call
      fetch('profile_api.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'action=update_name&first_name=' + encodeURIComponent(firstName) + 
              '&middle_name=' + encodeURIComponent(middleName) + 
              '&last_name=' + encodeURIComponent(lastName)
      })
      .then(response => response.json())
      .then(data => {
        if (data.success) {
          showMessage(data.message || 'Name information updated successfully!', 'success');
          
          // Reload page after 2 seconds
          setTimeout(() => {
            window.location.reload();
          }, 2000);
        } else {
          showMessage(data.message || 'Failed to update name information.', 'error');
        }
      })
      .catch(error => {
        console.error('Error:', error);
        showMessage('An error occurred. Please try again.', 'error');
      })
      .finally(() => {
        updateNameBtn.disabled = false;
        updateNameBtn.textContent = 'Save Name Information';
      });
    });
  }

  // 이메일 변경 프로세스
  const changeEmailBtn = document.getElementById('changeEmailBtn');
  const newEmailSection = document.getElementById('newEmailSection');
  const newEmailInput = document.getElementById('newEmailInput');
  const sendEmailCodeBtn = document.getElementById('sendEmailCodeBtn');
  const cancelNewEmailBtn = document.getElementById('cancelNewEmailBtn');
  const emailVerificationSection = document.getElementById('emailVerificationSection');
  const verifyEmailCodeBtn = document.getElementById('verifyEmailCodeBtn');
  const cancelEmailVerificationBtn = document.getElementById('cancelEmailVerificationBtn');
  const emailCodeInput = document.getElementById('emailCodeInput');
  const emailInput = document.getElementById('emailInput');
  
  // 원래 이메일 저장 (취소 시 되돌리기 위해)
  let originalEmail = emailInput ? emailInput.value : '';

  // 1단계: "Change Email" 버튼 클릭 → 새 이메일 입력 섹션 표시
  if (changeEmailBtn) {
    changeEmailBtn.addEventListener('click', function() {
      newEmailSection.style.display = 'block';
      changeEmailBtn.style.display = 'none';
      newEmailInput.focus();
    });
  }

  // 새 이메일 입력 취소
  if (cancelNewEmailBtn) {
    cancelNewEmailBtn.addEventListener('click', function() {
      newEmailSection.style.display = 'none';
      changeEmailBtn.style.display = 'inline-flex';
      newEmailInput.value = '';
    });
  }

  // 2단계: "Send Verification Code" 버튼 클릭 → 이메일로 코드 전송
  if (sendEmailCodeBtn) {
    sendEmailCodeBtn.addEventListener('click', function() {
      const email = newEmailInput.value.trim();
      
      if (!email) {
        showMessage('Please enter an email address', 'error');
        return;
      }
      
      if (!validateEmail(email)) {
        showMessage('Please enter a valid email address', 'error');
        return;
      }

      sendEmailCodeBtn.disabled = true;
      sendEmailCodeBtn.textContent = 'Sending...';

      fetch('profile_api.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'action=send_email_code&email=' + encodeURIComponent(email)
      })
      .then(response => response.json())
      .then(data => {
        if (data.success) {
          showMessage('Verification code sent to your email!', 'success');
          // 새 이메일 입력 섹션 숨기고 인증 코드 입력 섹션 표시
          newEmailSection.style.display = 'none';
          emailVerificationSection.style.display = 'block';
          emailCodeInput.focus();
        } else {
          showMessage(data.message || 'Failed to send verification code', 'error');
        }
      })
      .catch(error => {
        console.error('Error:', error);
        showMessage('An error occurred. Please try again.', 'error');
      })
      .finally(() => {
        sendEmailCodeBtn.disabled = false;
        sendEmailCodeBtn.textContent = 'Send Verification Code';
      });
    });
  }

  // 3단계: 이메일 인증 코드 확인 및 업데이트
  if (verifyEmailCodeBtn) {
    verifyEmailCodeBtn.addEventListener('click', function() {
      const email = newEmailInput.value.trim();
      const code = emailCodeInput.value.trim();
      
      if (!code) {
        showMessage('Please enter the verification code', 'error');
        return;
      }

      if (code.length !== 6 || !/^\d{6}$/.test(code)) {
        showMessage('Please enter a valid 6-digit code', 'error');
        return;
      }

      verifyEmailCodeBtn.disabled = true;
      verifyEmailCodeBtn.textContent = 'Verifying...';

      fetch('profile_api.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'action=verify_email_code&email=' + encodeURIComponent(email) + '&code=' + encodeURIComponent(code)
      })
      .then(response => response.json())
      .then(data => {
        if (data.success) {
          showMessage('Email verified and updated successfully!', 'success');
          emailVerificationSection.style.display = 'none';
          changeEmailBtn.style.display = 'inline-flex';
          emailCodeInput.value = '';
          newEmailInput.value = '';
          
          // Update email input value
          emailInput.value = email;
          
          // Update original email (인증 성공 시 새 이메일이 원본이 됨)
          originalEmail = email;
          
          // Update verified badge
          const emailBadge = document.querySelector('#emailInput').nextElementSibling;
          if (emailBadge && emailBadge.classList.contains('verified')) {
            // Already has badge, do nothing
          } else {
            // Add verified badge
            const badge = document.createElement('span');
            badge.className = 'input-badge verified';
            badge.innerHTML = `
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <polyline points="20 6 9 17 4 12"/>
              </svg>
              Verified
            `;
            document.querySelector('#emailInput').parentElement.appendChild(badge);
          }
          
          // Reload page after 2 seconds to reflect changes
          setTimeout(() => {
            window.location.reload();
          }, 2000);
        } else {
          showMessage(data.error || 'Verification failed', 'error');
        }
      })
      .catch(error => {
        console.error('Error:', error);
        showMessage('An error occurred. Please try again.', 'error');
      })
      .finally(() => {
        verifyEmailCodeBtn.disabled = false;
        verifyEmailCodeBtn.textContent = 'Verify & Update Email';
      });
    });
  }

  // 이메일 인증 취소
  if (cancelEmailVerificationBtn) {
    cancelEmailVerificationBtn.addEventListener('click', function() {
      // UI 초기화
      emailVerificationSection.style.display = 'none';
      changeEmailBtn.style.display = 'inline-flex';
      emailCodeInput.value = '';
      newEmailInput.value = '';
      
      showMessage('Email change cancelled', 'info');
    });
  }

  // 전화번호 변경 프로세스
  const changePhoneBtn = document.getElementById('changePhoneBtn');
  const newPhoneSection = document.getElementById('newPhoneSection');
  const newPhoneInput = document.getElementById('newPhoneInput');
  const sendPhoneCodeBtn = document.getElementById('sendPhoneCodeBtn');
  const cancelNewPhoneBtn = document.getElementById('cancelNewPhoneBtn');
  const phoneVerificationSection = document.getElementById('phoneVerificationSection');
  const verifyPhoneCodeBtn = document.getElementById('verifyPhoneCodeBtn');
  const cancelPhoneVerificationBtn = document.getElementById('cancelPhoneVerificationBtn');
  const phoneCodeInput = document.getElementById('phoneCodeInput');
  const phoneInput = document.getElementById('phoneInput');
  
  // 원래 전화번호 저장 (취소 시 되돌리기 위해)
  let originalPhone = phoneInput ? phoneInput.value : '';

  // 1단계: "Change Phone Number" 버튼 클릭 → 새 전화번호 입력 섹션 표시
  if (changePhoneBtn) {
    changePhoneBtn.addEventListener('click', function() {
      newPhoneSection.style.display = 'block';
      changePhoneBtn.style.display = 'none';
      newPhoneInput.focus();
    });
  }

  // 새 전화번호 입력 취소
  if (cancelNewPhoneBtn) {
    cancelNewPhoneBtn.addEventListener('click', function() {
      newPhoneSection.style.display = 'none';
      changePhoneBtn.style.display = 'inline-flex';
      newPhoneInput.value = '';
    });
  }

  // 2단계: "Send Verification Code" 버튼 클릭 → SMS로 코드 전송
  if (sendPhoneCodeBtn) {
    sendPhoneCodeBtn.addEventListener('click', function() {
      const phone = newPhoneInput.value.trim();
      
      if (!phone) {
        showMessage('Please enter a phone number', 'error');
        return;
      }

      // Basic phone validation
      const phoneRegex = /^(\+?\d{1,3})?[\s\-\(\)]?\d{3}[\s\-\(\)]?\d{3}[\s\-\(\)]?\d{4}$/;
      if (!phoneRegex.test(phone)) {
        showMessage('Please enter a valid phone number (e.g., +1-604-555-1234)', 'error');
        return;
      }

      sendPhoneCodeBtn.disabled = true;
      sendPhoneCodeBtn.textContent = 'Sending...';

      fetch('profile_api.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'action=send_phone_code&phone=' + encodeURIComponent(phone)
      })
      .then(response => response.text())
      .then(text => {
        if (text === 'OK') {
          showMessage('Verification code sent to your phone!', 'success');
          // 새 전화번호 입력 섹션 숨기고 인증 코드 입력 섹션 표시
          newPhoneSection.style.display = 'none';
          phoneVerificationSection.style.display = 'block';
          phoneCodeInput.focus();
        } else {
          showMessage(text || 'Failed to send verification code', 'error');
        }
      })
      .catch(error => {
        console.error('Error:', error);
        showMessage('An error occurred. Please try again.', 'error');
      })
      .finally(() => {
        sendPhoneCodeBtn.disabled = false;
        sendPhoneCodeBtn.textContent = 'Send Verification Code';
      });
    });
  }

  // 3단계: 전화번호 인증 코드 확인 및 업데이트
  if (verifyPhoneCodeBtn) {
    verifyPhoneCodeBtn.addEventListener('click', function() {
      const phone = newPhoneInput.value.trim();
      const code = phoneCodeInput.value.trim();
      
      if (!code) {
        showMessage('Please enter the verification code', 'error');
        return;
      }

      if (code.length !== 6 || !/^\d{6}$/.test(code)) {
        showMessage('Please enter a valid 6-digit code', 'error');
        return;
      }

      verifyPhoneCodeBtn.disabled = true;
      verifyPhoneCodeBtn.textContent = 'Verifying...';

      fetch('profile_api.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'action=verify_phone_code&phone=' + encodeURIComponent(phone) + '&code=' + encodeURIComponent(code)
      })
      .then(response => response.json())
      .then(data => {
        if (data.success) {
          showMessage('Phone number verified and updated successfully!', 'success');
          phoneVerificationSection.style.display = 'none';
          changePhoneBtn.style.display = 'inline-flex';
          phoneCodeInput.value = '';
          newPhoneInput.value = '';
          
          // Update phone input value
          phoneInput.value = phone;
          
          // Update original phone (인증 성공 시 새 전화번호가 원본이 됨)
          originalPhone = phone;
          
          // Update verified badge
          const phoneBadge = document.querySelector('#phoneInput').nextElementSibling;
          if (phoneBadge && phoneBadge.classList.contains('verified')) {
            // Already has badge, do nothing
          } else {
            // Add verified badge
            const badge = document.createElement('span');
            badge.className = 'input-badge verified';
            badge.innerHTML = `
              <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <polyline points="20 6 9 17 4 12"/>
              </svg>
              Verified
            `;
            document.querySelector('#phoneInput').parentElement.appendChild(badge);
          }
          
          // Reload page after 2 seconds to reflect changes
          setTimeout(() => {
            window.location.reload();
          }, 2000);
        } else {
          showMessage(data.error || 'Verification failed', 'error');
        }
      })
      .catch(error => {
        console.error('Error:', error);
        showMessage('An error occurred. Please try again.', 'error');
      })
      .finally(() => {
        verifyPhoneCodeBtn.disabled = false;
        verifyPhoneCodeBtn.textContent = 'Verify & Update Phone';
      });
    });
  }

  // 전화번호 인증 취소
  if (cancelPhoneVerificationBtn) {
    cancelPhoneVerificationBtn.addEventListener('click', function() {
      // UI 초기화
      phoneVerificationSection.style.display = 'none';
      changePhoneBtn.style.display = 'inline-flex';
      phoneCodeInput.value = '';
      newPhoneInput.value = '';
      
      showMessage('Phone number change cancelled', 'info');
    });
  }

  // 비밀번호 리셋 링크 발송
  const sendResetLinkBtn = document.getElementById('sendResetLinkBtn');
  if (sendResetLinkBtn) {
    sendResetLinkBtn.addEventListener('click', function() {
      if (!confirm('Send password reset link to your email?')) {
        return;
      }

      sendResetLinkBtn.disabled = true;
      sendResetLinkBtn.textContent = 'Sending...';

      fetch('profile_api.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'action=send_reset_link'
      })
      .then(response => response.json())
      .then(data => {
        if (data.success) {
          showMessage(data.message || 'Password reset link sent! Check your email.', 'success');
        } else {
          showMessage(data.message || 'Failed to send reset link', 'error');
        }
      })
      .catch(error => {
        console.error('Error:', error);
        showMessage('An error occurred. Please try again.', 'error');
      })
      .finally(() => {
        sendResetLinkBtn.disabled = false;
        sendResetLinkBtn.textContent = 'Send Password Reset Link';
      });
    });
  }

  // 계정 삭제 모달 열기
  if (deleteAccountBtn) {
    deleteAccountBtn.addEventListener('click', function() {
      deleteModal.classList.add('show');
      document.getElementById('deletePassword').value = '';
    });
  }

  // 모달 닫기
  if (closeDeleteModal) {
    closeDeleteModal.addEventListener('click', function() {
      deleteModal.classList.remove('show');
    });
  }

  if (cancelDeleteBtn) {
    cancelDeleteBtn.addEventListener('click', function() {
      deleteModal.classList.remove('show');
    });
  }

  // 모달 외부 클릭 시 닫기
  deleteModal.addEventListener('click', function(e) {
    if (e.target === deleteModal) {
      deleteModal.classList.remove('show');
    }
  });

  // 계정 삭제 확인
  if (confirmDeleteBtn) {
    confirmDeleteBtn.addEventListener('click', function() {
      const password = document.getElementById('deletePassword').value;

      if (!password) {
        showMessage('Please enter your password to confirm', 'error');
        return;
      }

      if (!confirm('Are you absolutely sure? This action CANNOT be undone!')) {
        return;
      }

      confirmDeleteBtn.disabled = true;
      confirmDeleteBtn.textContent = 'Deleting...';

      fetch('profile_api.php', {
        method: 'POST',
        headers: {
          'Content-Type': 'application/x-www-form-urlencoded',
        },
        body: 'action=delete_account&password=' + encodeURIComponent(password)
      })
      .then(response => response.json())
      .then(data => {
        if (data.success) {
          showMessage('Account deleted successfully. Redirecting...', 'success');
          setTimeout(() => {
            window.location.href = '../logout.php';
          }, 2000);
        } else {
          showMessage(data.message || 'Failed to delete account', 'error');
          confirmDeleteBtn.disabled = false;
          confirmDeleteBtn.textContent = 'Delete Account';
        }
      })
      .catch(error => {
        console.error('Error:', error);
        showMessage('An error occurred. Please try again.', 'error');
        confirmDeleteBtn.disabled = false;
        confirmDeleteBtn.textContent = 'Delete Account';
      });
    });
  }

  // 유틸리티 함수: 메시지 표시
  function showMessage(message, type) {
    messageContainer.innerHTML = '';
    
    const messageDiv = document.createElement('div');
    messageDiv.className = type === 'success' ? 'success-message' : 'error-message';
    
    const icon = document.createElementNS('http://www.w3.org/2000/svg', 'svg');
    icon.setAttribute('width', '24');
    icon.setAttribute('height', '24');
    icon.setAttribute('viewBox', '0 0 24 24');
    icon.setAttribute('fill', 'none');
    icon.setAttribute('stroke', 'currentColor');
    icon.setAttribute('stroke-width', '2');
    
    if (type === 'success') {
      const path = document.createElementNS('http://www.w3.org/2000/svg', 'path');
      path.setAttribute('d', 'M22 11.08V12a10 10 0 1 1-5.93-9.14');
      icon.appendChild(path);
      
      const polyline = document.createElementNS('http://www.w3.org/2000/svg', 'polyline');
      polyline.setAttribute('points', '22 4 12 14.01 9 11.01');
      icon.appendChild(polyline);
    } else {
      const circle = document.createElementNS('http://www.w3.org/2000/svg', 'circle');
      circle.setAttribute('cx', '12');
      circle.setAttribute('cy', '12');
      circle.setAttribute('r', '10');
      icon.appendChild(circle);
      
      const line1 = document.createElementNS('http://www.w3.org/2000/svg', 'line');
      line1.setAttribute('x1', '12');
      line1.setAttribute('y1', '8');
      line1.setAttribute('x2', '12');
      line1.setAttribute('y2', '12');
      icon.appendChild(line1);
      
      const line2 = document.createElementNS('http://www.w3.org/2000/svg', 'line');
      line2.setAttribute('x1', '12');
      line2.setAttribute('y1', '16');
      line2.setAttribute('x2', '12.01');
      line2.setAttribute('y2', '16');
      icon.appendChild(line2);
    }
    
    const text = document.createTextNode(message);
    
    messageDiv.appendChild(icon);
    messageDiv.appendChild(text);
    messageContainer.appendChild(messageDiv);
    messageContainer.classList.add('show');
    
    // 스크롤을 메시지로 이동
    messageContainer.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
    
    // 5초 후 자동 숨김
    setTimeout(() => {
      messageContainer.classList.remove('show');
    }, 5000);
  }

  // 유틸리티 함수: 이메일 유효성 검사
  function validateEmail(email) {
    const re = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
    return re.test(email);
  }
});


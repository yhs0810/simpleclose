// Mobile nav
const toggle = document.querySelector('.nav-toggle');
const mobileMenu = document.getElementById('mobileMenu');
const mobileMenuClose = document.getElementById('mobileMenuClose');

// 햄버거 버튼 클릭 시 모바일 메뉴 열기
if (toggle && mobileMenu) {
  toggle.addEventListener('click', () => {
    mobileMenu.classList.add('active');
    document.body.style.overflow = 'hidden'; // 스크롤 방지
  });
}

// 모바일 메뉴 닫기 버튼
if (mobileMenuClose) {
  mobileMenuClose.addEventListener('click', () => {
    mobileMenu.classList.remove('active');
    document.body.style.overflow = ''; // 스크롤 복원
  });
}

// 모바일 메뉴 배경 클릭 시 닫기
if (mobileMenu) {
  mobileMenu.addEventListener('click', (e) => {
    if (e.target === mobileMenu) {
      mobileMenu.classList.remove('active');
      document.body.style.overflow = '';
    }
  });
}

// ESC 키로 모바일 메뉴 닫기
document.addEventListener('keydown', (e) => {
  if (e.key === 'Escape' && mobileMenu && mobileMenu.classList.contains('active')) {
    mobileMenu.classList.remove('active');
    document.body.style.overflow = '';
  }
});

// User dropdown
const userToggle = document.querySelector('.user-toggle');
const userMenu = document.querySelector('.user-menu');

if (userToggle) {
  userToggle.addEventListener('click', (e) => {
    e.stopPropagation();
    const isExpanded = userToggle.getAttribute('aria-expanded') === 'true';
    const newState = String(!isExpanded);
    userToggle.setAttribute('aria-expanded', newState);
    
    // 메뉴 표시 제어 (CSS가 aria-expanded로 제어하지만 확실하게)
    if (userMenu) {
      if (newState === 'true') {
        userMenu.style.display = 'block';
        userMenu.style.opacity = '1';
        userMenu.style.visibility = 'visible';
      } else {
        userMenu.style.opacity = '0';
        userMenu.style.visibility = 'hidden';
        setTimeout(() => {
          if (userToggle.getAttribute('aria-expanded') === 'false') {
            userMenu.style.display = 'none';
          }
        }, 300);
      }
    }
  });
}

// Close dropdown when clicking outside
document.addEventListener('click', (e) => {
  const userDropdown = document.querySelector('.user-dropdown');
  const userToggle = document.querySelector('.user-toggle');
  const userMenu = document.querySelector('.user-menu');
  
  if (userDropdown && userToggle && userMenu && !userDropdown.contains(e.target)) {
    userToggle.setAttribute('aria-expanded', 'false');
    if (userMenu) {
      userMenu.style.opacity = '0';
      userMenu.style.visibility = 'hidden';
      setTimeout(() => {
        userMenu.style.display = 'none';
      }, 300);
    }
  }
});
//Pricing Tabs
const tabs = document.querySelectorAll('.seller .tab');
  const panels = document.querySelectorAll('.seller .panel');
  tabs.forEach(tab => {
    tab.addEventListener('click', () => {
      // tabs
      tabs.forEach(t => { t.classList.remove('is-active'); t.setAttribute('aria-selected','false'); });
      tab.classList.add('is-active'); tab.setAttribute('aria-selected','true');

      // panels
      panels.forEach(p => { p.classList.remove('is-active'); p.hidden = true; });
      const panel = document.getElementById(tab.getAttribute('aria-controls'));
      panel.hidden = false; panel.classList.add('is-active');
    });
  });

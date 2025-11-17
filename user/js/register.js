/**
 * Register Page JavaScript
 * Registration page functionality
 */

// Dropdown functionality
function toggleDropdown() {
  const dropdown = document.getElementById('userDropdown');
  dropdown.classList.toggle('show');
}

// Close dropdown when clicking outside
document.addEventListener('click', function(event) {
  const dropdown = document.getElementById('userDropdown');
  const userInfo = document.querySelector('.user-info');
  
  if (userInfo && !userInfo.contains(event.target)) {
    dropdown.classList.remove('show');
  }
});

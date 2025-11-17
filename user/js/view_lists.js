/**
 * View Lists JavaScript
 * Post detail page functionality
 */

// Image gallery functionality
let images = [];
let currentImageIndex = 0;

// Initialize gallery
document.addEventListener('DOMContentLoaded', function() {
  // Get images from PHP
  const scriptTag = document.querySelector('script[data-images]');
  if (scriptTag) {
    images = JSON.parse(scriptTag.getAttribute('data-images'));
  }
});

function showImage(index) {
  if (index >= 0 && index < images.length) {
    currentImageIndex = index;
    const mainImage = document.getElementById('mainImage');
    if (mainImage) {
      mainImage.src = images[index];
    }
    
    // Update thumbnail active state
    document.querySelectorAll('.detail-thumbnail, .thumbnail').forEach((thumb, i) => {
      thumb.classList.toggle('active', i === index);
    });
    
    // Update image counter
    const imageCounter = document.getElementById('imageCounter');
    if (imageCounter) {
      imageCounter.textContent = `${index + 1} / ${images.length}`;
    }
  }
}

function nextImage() {
  const nextIndex = (currentImageIndex + 1) % images.length;
  showImage(nextIndex);
}

function previousImage() {
  const prevIndex = (currentImageIndex - 1 + images.length) % images.length;
  showImage(prevIndex);
}

// Keyboard navigation
document.addEventListener('keydown', function(e) {
  if (e.key === 'ArrowLeft') {
    previousImage();
  } else if (e.key === 'ArrowRight') {
    nextImage();
  }
});

// Dropdown functionality
function toggleDropdown() {
  const dropdown = document.getElementById('userDropdown');
  if (dropdown) {
    dropdown.classList.toggle('show');
  }
}

// Close dropdown when clicking outside
document.addEventListener('click', function(event) {
  const dropdown = document.getElementById('userDropdown');
  const userInfo = document.querySelector('.user-info');
  
  if (dropdown && userInfo && !userInfo.contains(event.target)) {
    dropdown.classList.remove('show');
  }
});

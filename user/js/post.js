// Mortgage Calculator
function calcMonthly(principal, annualRatePct, years) {
    const p = Math.max(0, principal);
    const r = (annualRatePct || 0) / 100 / 12;
    const n = (years || 0) * 12;
    if (p <= 0 || n <= 0) return 0;
    if (r === 0) return p / n;
    const pow = Math.pow(1 + r, n);
    return (p * (r * pow)) / (pow - 1);
}

function formatCAD(n) {
    return new Intl.NumberFormat('en-CA', { style: 'currency', currency: 'CAD' }).format(n);
}

function updateCalculator() {
    const homePrice = parseFloat(document.getElementById('homePrice').value) || 0;
    const downPayment = parseFloat(document.getElementById('downPayment').value) || 0;
    const rate = parseFloat(document.getElementById('interestRate').value) || 0;
    const years = parseInt(document.getElementById('amortYears').value) || 0;
    
    const includeTax = document.getElementById('includeTax').checked;
    const includeIns = document.getElementById('includeInsurance').checked;
    const includeHoa = document.getElementById('includeHoa').checked;
    
    const taxAnnual = includeTax ? (parseFloat(document.getElementById('taxAnnual').value) || 0) : 0;
    const insAnnual = includeIns ? (parseFloat(document.getElementById('insAnnual').value) || 0) : 0;
    const hoaMonthly = includeHoa ? (parseFloat(document.getElementById('hoaMonthly').value) || 0) : 0;
    
    const principal = Math.max(0, homePrice - downPayment);
    const mortgageMonthly = calcMonthly(principal, rate, years);
    const extrasMonthly = (taxAnnual / 12) + (insAnnual / 12) + hoaMonthly;
    const totalMonthly = mortgageMonthly + extrasMonthly;
    
    document.getElementById('loanPrincipal').textContent = formatCAD(principal);
    document.getElementById('mortgageMonthly').textContent = formatCAD(mortgageMonthly);
    document.getElementById('extrasMonthly').textContent = formatCAD(extrasMonthly);
    document.getElementById('totalMonthly').textContent = formatCAD(totalMonthly);
}

// Event listeners
document.addEventListener('DOMContentLoaded', function() {
    // Calculator inputs
    ['homePrice', 'downPayment', 'interestRate', 'amortYears', 'taxAnnual', 'insAnnual', 'hoaMonthly'].forEach(id => {
        const el = document.getElementById(id);
        if (el) el.addEventListener('input', updateCalculator);
    });
    
    // Checkboxes
    document.getElementById('includeTax').addEventListener('change', function() {
        document.getElementById('taxInput').style.display = this.checked ? 'block' : 'none';
        updateCalculator();
    });
    
    document.getElementById('includeInsurance').addEventListener('change', function() {
        document.getElementById('insInput').style.display = this.checked ? 'block' : 'none';
        updateCalculator();
    });
    
    document.getElementById('includeHoa').addEventListener('change', function() {
        document.getElementById('hoaInput').style.display = this.checked ? 'block' : 'none';
        updateCalculator();
    });
    
    // Initial calculation
    updateCalculator();
});

// Wishlist
function toggleWishlist(postId) {
    fetch('wishlist_api.php', {
        method: 'POST',
        headers: {'Content-Type': 'application/x-www-form-urlencoded'},
        body: 'action=toggle&post_id=' + postId
    })
    .then(r => r.json())
    .then(data => {
        if (data.success) {
            const btn = document.getElementById('wishlist-btn');
            const icon = btn.querySelector('i');
            if (data.in_wishlist) {
                btn.classList.add('wishlisted');
                icon.classList.remove('far');
                icon.classList.add('fas');
            } else {
                btn.classList.remove('wishlisted');
                icon.classList.remove('fas');
                icon.classList.add('far');
            }
        }
    });
}

// Share
function shareProperty() {
    if (navigator.share) {
        navigator.share({
            title: window.postTitle || '',
            text: window.postPrice || '',
            url: window.location.href
        });
    } else {
        navigator.clipboard.writeText(window.location.href);
        alert('Link copied to clipboard!');
    }
}

function requestViewing() {
    // Open schedule modal instead of redirecting
    // Check if openBuyerSchedule function is available (from message_room.js)
    console.log('🔘 Request Viewing button clicked');
    console.log('  openBuyerSchedule function:', typeof openBuyerSchedule);
    console.log('  window.postId:', window.postId);
    console.log('  window.userId:', window.userId);
    
    if (typeof openBuyerSchedule === 'function') {
        console.log('✅ Calling openBuyerSchedule from post.js');
        try {
            // Call openBuyerSchedule which will load availability and generate calendar
            openBuyerSchedule();
        } catch (error) {
            console.error('❌ Error opening modal:', error);
            console.error('Error stack:', error.stack);
            alert('Error opening schedule modal: ' + error.message);
            // Fallback: redirect to message room
            if (window.postId) {
                window.location.href = 'message/message_room.php?post_id=' + window.postId;
            }
        }
    } else {
        console.error('❌ openBuyerSchedule function not available');
        console.error('  Available functions:', Object.keys(window).filter(k => typeof window[k] === 'function' && (k.includes('Schedule') || k.includes('Viewing'))));
        
        // Try to wait for message_room.js to load
        console.log('⏳ Waiting for message_room.js to load...');
        let attempts = 0;
        const checkInterval = setInterval(function() {
            attempts++;
            if (typeof openBuyerSchedule === 'function') {
                console.log('✅ openBuyerSchedule now available, calling it...');
                clearInterval(checkInterval);
                try {
                    openBuyerSchedule();
                } catch (error) {
                    console.error('❌ Error after waiting:', error);
                    if (window.postId) {
                        window.location.href = 'message/message_room.php?post_id=' + window.postId;
                    }
                }
            } else if (attempts >= 50) { // Wait up to 5 seconds (50 * 100ms)
                console.error('❌ Timeout waiting for openBuyerSchedule');
                clearInterval(checkInterval);
                // Fallback: redirect to message room
                if (window.postId) {
                    window.location.href = 'message/message_room.php?post_id=' + window.postId;
                }
            }
        }, 100);
    }
}

// Gallery Functions
let currentImageIndex = 0;

function showAllPhotos() {
    const modal = document.getElementById('photoGalleryModal');
    modal.classList.add('active');
    document.body.style.overflow = 'hidden';
}

function closeGallery() {
    const modal = document.getElementById('photoGalleryModal');
    modal.classList.remove('active');
    document.body.style.overflow = '';
}

// Lightbox Functions
function openLightbox(index) {
    currentImageIndex = index;
    const lightbox = document.getElementById('imageLightbox');
    const lightboxImage = document.getElementById('lightboxImage');
    const lightboxCounter = document.getElementById('lightboxCounter');
    
    lightboxImage.src = window.postImages[index];
    lightboxCounter.textContent = `${index + 1} / ${window.postImages.length}`;
    
    lightbox.classList.add('active');
    document.body.style.overflow = 'hidden';
}

function closeLightbox() {
    const lightbox = document.getElementById('imageLightbox');
    lightbox.classList.remove('active');
    document.body.style.overflow = 'hidden'; // Keep gallery scrollable
}

function nextImage() {
    currentImageIndex = (currentImageIndex + 1) % window.postImages.length;
    openLightbox(currentImageIndex);
}

function prevImage() {
    currentImageIndex = (currentImageIndex - 1 + window.postImages.length) % window.postImages.length;
    openLightbox(currentImageIndex);
}

// Keyboard navigation for lightbox
document.addEventListener('keydown', function(e) {
    const lightbox = document.getElementById('imageLightbox');
    if (lightbox && lightbox.classList.contains('active')) {
        if (e.key === 'ArrowRight') {
            nextImage();
        } else if (e.key === 'ArrowLeft') {
            prevImage();
        } else if (e.key === 'Escape') {
            closeLightbox();
        }
    }
    
    const gallery = document.getElementById('photoGalleryModal');
    if (gallery && gallery.classList.contains('active') && !lightbox.classList.contains('active')) {
        if (e.key === 'Escape') {
            closeGallery();
        }
    }
});

// Mobile menu toggle
document.addEventListener('DOMContentLoaded', function() {
    const navToggle = document.querySelector('.nav-toggle');
    const mobileMenu = document.getElementById('mobileMenu');
    const mobileMenuClose = document.getElementById('mobileMenuClose');
    const userToggle = document.querySelector('.user-toggle');
    const userMenu = document.querySelector('.user-menu');
    
    // Open mobile menu
    if (navToggle && mobileMenu) {
        navToggle.addEventListener('click', function() {
            mobileMenu.classList.add('active');
            document.body.style.overflow = 'hidden';
        });
    }
    
    // Close mobile menu
    if (mobileMenuClose && mobileMenu) {
        mobileMenuClose.addEventListener('click', function() {
            mobileMenu.classList.remove('active');
            document.body.style.overflow = '';
        });
    }
    
    // Close mobile menu when clicking outside
    if (mobileMenu) {
        mobileMenu.addEventListener('click', function(e) {
            if (e.target === mobileMenu) {
                mobileMenu.classList.remove('active');
                document.body.style.overflow = '';
            }
        });
    }
    
    // User dropdown toggle
    if (userToggle && userMenu) {
        userToggle.addEventListener('click', function(e) {
            e.stopPropagation();
            userMenu.classList.toggle('active');
        });
        
        // Close dropdown when clicking outside
        document.addEventListener('click', function() {
            userMenu.classList.remove('active');
        });
        
        // Prevent closing when clicking inside menu
        userMenu.addEventListener('click', function(e) {
            e.stopPropagation();
        });
    }
});

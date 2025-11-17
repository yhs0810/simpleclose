// Open message conversation
function openMessage(postId) {
    if (postId) {
        window.location.href = 'message_room.php?post_id=' + postId;
    }
}

// Filter conversations
let currentFilter = 'all';

function filterConversations(filter) {
    currentFilter = filter;
    
    // Update active button
    document.querySelectorAll('.filter-btn').forEach(btn => {
        btn.classList.remove('active');
    });
    document.querySelector(`[data-filter="${filter}"]`).classList.add('active');
    
    // Apply filter
    applyFilters();
}

function applyFilters() {
    const searchTerm = document.getElementById('searchInput').value.toLowerCase();
    const conversations = document.querySelectorAll('.conversation-item');
    let visibleCount = 0;
    
    conversations.forEach(conv => {
        let show = true;
        
        // Apply filter
        if (currentFilter === 'unread') {
            show = parseInt(conv.dataset.unread) > 0;
        } else if (currentFilter === 'buyer') {
            show = conv.dataset.role === 'buyer';
        } else if (currentFilter === 'seller') {
            show = conv.dataset.role === 'seller';
        }
        
        // Apply search
        if (show && searchTerm) {
            const title = (conv.dataset.title || '').toLowerCase();
            const person = (conv.dataset.person || '').toLowerCase();
            const address = (conv.dataset.address || '').toLowerCase();
            
            show = title.includes(searchTerm) || 
                   person.includes(searchTerm) || 
                   address.includes(searchTerm);
        }
        
        if (show) {
            conv.classList.remove('hidden');
            visibleCount++;
        } else {
            conv.classList.add('hidden');
        }
    });
    
    // Show/hide empty state
    const emptyState = document.querySelector('.empty-inbox');
    if (emptyState) {
        emptyState.style.display = visibleCount === 0 ? 'block' : 'none';
    }
}

// Search input handler
document.addEventListener('DOMContentLoaded', function() {
    const searchInput = document.getElementById('searchInput');
    if (searchInput) {
        searchInput.addEventListener('input', applyFilters);
    }
});

// Navigation menu toggle
const navToggle = document.querySelector('.nav-toggle');
const mobileMenu = document.getElementById('mobileMenu');
const mobileMenuClose = document.getElementById('mobileMenuClose');
const userToggle = document.querySelector('.user-toggle');
const userMenu = document.querySelector('.user-menu');

if (navToggle && mobileMenu) {
    navToggle.addEventListener('click', function() {
        mobileMenu.classList.add('active');
        document.body.style.overflow = 'hidden';
    });
}

if (mobileMenuClose && mobileMenu) {
    mobileMenuClose.addEventListener('click', function() {
        mobileMenu.classList.remove('active');
        document.body.style.overflow = '';
    });
}

if (userToggle && userMenu) {
    userToggle.addEventListener('click', function(e) {
        e.stopPropagation();
        userMenu.classList.toggle('active');
    });

    document.addEventListener('click', function() {
        userMenu.classList.remove('active');
    });

    userMenu.addEventListener('click', function(e) {
        e.stopPropagation();
    });
}

// Debugging: Log all conversation items on page load
console.log('Inbox loaded. Total conversations:', document.querySelectorAll('.conversation-item').length);
document.querySelectorAll('.conversation-item').forEach((item, index) => {
    const postId = item.getAttribute('data-post-id');
    console.log(`Conversation ${index + 1}: Post ID = ${postId}, Links to message_room.php?post_id=${postId}`);
});

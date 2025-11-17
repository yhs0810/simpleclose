// Open message conversation
function openMessage(postId) {
    console.log('openMessage called with postId:', postId);
    
    if (!postId || postId <= 0) {
        console.error('Invalid postId:', postId);
        alert('Invalid conversation ID');
        return;
    }
    
    console.log('Navigating to message_room.php?post_id=' + postId);
    
    // Simple navigation - this should work
    window.location.href = 'message_room.php?post_id=' + postId;
}

// Mark conversation as read
function markConversationAsRead(postId) {
    // Update UI immediately
    const conversationItem = document.querySelector(`[data-post-id="${postId}"]`);
    if (conversationItem) {
        // Remove unread badge
        const unreadBadge = conversationItem.querySelector('.unread-badge');
        if (unreadBadge) {
            unreadBadge.remove();
        }
        
        // Update unread count attribute
        conversationItem.setAttribute('data-unread', '0');
        
        // Remove unread styling
        const lastMessage = conversationItem.querySelector('.conversation-last-message');
        if (lastMessage) {
            lastMessage.classList.remove('unread');
        }
    }
    
    // Send request to server
    fetch('message_api.php', {
        method: 'POST',
        headers: {
            'Content-Type': 'application/json'
        },
        body: JSON.stringify({
            action: 'mark_conversation_read',
            post_id: postId
        })
    }).catch(error => console.error('Error marking conversation as read:', error));
}

// Filter conversations
let currentFilter = 'all';

function filterConversations(filter) {
    currentFilter = filter;
    
    // Update filter buttons
    document.querySelectorAll('.filter-btn').forEach(btn => {
        btn.classList.remove('active');
    });
    document.querySelector(`[data-filter="${filter}"]`).classList.add('active');
    
    // Filter conversations
    const conversations = document.querySelectorAll('.conversation-item');
    conversations.forEach(conv => {
        let show = true;
        
        if (filter === 'unread') {
            show = parseInt(conv.getAttribute('data-unread')) > 0;
        } else if (filter === 'buyer') {
            show = conv.getAttribute('data-role') === 'buyer';
        } else if (filter === 'seller') {
            show = conv.getAttribute('data-role') === 'seller';
        }
        
        conv.style.display = show ? 'flex' : 'none';
    });
}

// Search functionality
document.getElementById('searchInput').addEventListener('input', function(e) {
    const searchTerm = e.target.value.toLowerCase();
    const conversations = document.querySelectorAll('.conversation-item');
    
    conversations.forEach(conv => {
        const title = conv.getAttribute('data-title').toLowerCase();
        const person = conv.getAttribute('data-person').toLowerCase();
        const address = conv.getAttribute('data-address').toLowerCase();
        
        const matches = title.includes(searchTerm) || 
                      person.includes(searchTerm) || 
                      address.includes(searchTerm);
        
        conv.style.display = matches ? 'flex' : 'none';
    });
});

// Simple click handler for conversation items
document.addEventListener('DOMContentLoaded', function() {
    console.log('DOM loaded, conversation items should be clickable now');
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

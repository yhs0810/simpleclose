// These variables will be set by the PHP file
const conversationId = window.conversationId;
const userId = window.userId;
const userName = window.userName;
const messagesContainer = document.getElementById('messagesContainer');
const messageInput = document.getElementById('messageInput');
const sendButton = document.getElementById('sendButton');
const attachButton = document.getElementById('attachButton');
const mediaInput = document.getElementById('mediaInput');
const mediaPreview = document.getElementById('mediaPreview');
const previewImg = document.getElementById('previewImg');
const previewVideo = document.getElementById('previewVideo');
const fileInfo = document.getElementById('fileInfo');

// Auto-resize textarea (if it's a textarea)
if (messageInput && messageInput.tagName === 'TEXTAREA') {
    messageInput.addEventListener('input', function() {
        this.style.height = 'auto';
        this.style.height = Math.min(this.scrollHeight, 120) + 'px';
    });
}

// Media attachment (image or video)
let selectedMedia = null;

if (attachButton) {
    attachButton.addEventListener('click', function() {
        mediaInput.click();
    });
}

if (mediaInput) {
    mediaInput.addEventListener('change', function(e) {
        const file = e.target.files[0];
        if (!file) return;

    // Check file size (100MB limit)
    const maxSize = 100 * 1024 * 1024; // 100MB in bytes
    if (file.size > maxSize) {
        alert(`File size is too large. Maximum 100MB can be uploaded.\n\nFile size: ${formatFileSize(file.size)}\nLimit: 100MB`);
        mediaInput.value = '';
        return;
    }

    // Validate file type
    if (file.type.startsWith('image/')) {
        // Image file
        selectedMedia = file;
        const reader = new FileReader();
        reader.onload = function(event) {
            previewImg.src = event.target.result;
            previewImg.style.display = 'block';
            previewVideo.style.display = 'none';
            fileInfo.textContent = `Image: ${file.name} (${formatFileSize(file.size)})`;
            mediaPreview.style.display = 'block';
        };
        reader.readAsDataURL(file);
    } else if (file.type.startsWith('video/')) {
        // Video file - validate duration
        const video = document.createElement('video');
        video.preload = 'metadata';
        
        video.onloadedmetadata = function() {
            window.URL.revokeObjectURL(video.src);
            const duration = video.duration;
            
            // Check if video is longer than 10 minutes (600 seconds)
            if (duration > 600) {
                alert('Video duration exceeds 10 minutes. Maximum 10 minutes can be uploaded.');
                mediaInput.value = '';
                return;
            }
            
            // Video is valid
            selectedMedia = file;
            previewVideo.src = URL.createObjectURL(file);
            previewVideo.style.display = 'block';
            previewImg.style.display = 'none';
            
            const minutes = Math.floor(duration / 60);
            const seconds = Math.floor(duration % 60);
            fileInfo.textContent = `Video: ${file.name} (${formatFileSize(file.size)}, ${minutes}:${seconds.toString().padStart(2, '0')})`;
            mediaPreview.style.display = 'block';
        };
        
        video.onerror = function() {
            alert('Unable to load video file.');
            mediaInput.value = '';
        };
        
        video.src = URL.createObjectURL(file);
    } else {
        alert('Only image or video files can be uploaded.');
        mediaInput.value = '';
    }
    });
}

function removeMedia() {
    selectedMedia = null;
    if (mediaInput) mediaInput.value = '';
    if (mediaPreview) mediaPreview.style.display = 'none';
    if (previewImg) {
        previewImg.src = '';
        previewImg.style.display = 'none';
    }
    if (previewVideo) {
        previewVideo.src = '';
        previewVideo.style.display = 'none';
    }
    if (fileInfo) fileInfo.textContent = '';
}

function formatFileSize(bytes) {
    if (bytes === 0) return '0 Bytes';
    const k = 1024;
    const sizes = ['Bytes', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return Math.round(bytes / Math.pow(k, i) * 100) / 100 + ' ' + sizes[i];
}

// Handle Enter key (without Shift)
if (messageInput) {
    messageInput.addEventListener('keydown', function(e) {
        if (e.key === 'Enter' && !e.shiftKey) {
            e.preventDefault();
            sendMessage();
        }
    });
}

// Send message function
async function sendMessage() {
    if (!messageInput || !sendButton) {
        console.warn('⚠️ Message input or send button not available (probably on post.php page)');
        return;
    }
    
    const message = messageInput.value.trim();
    
    // Check if there's at least a message or a file
    if (!message && !selectedMedia) {
        alert('Please enter a message or attach a file.');
        return;
    }

    // Disable input while sending
    if (sendButton) sendButton.disabled = true;
    if (messageInput) messageInput.disabled = true;
    if (attachButton) attachButton.disabled = true;

    try {
        console.log('Sending message:', { conversationId, message, hasMedia: !!selectedMedia });
        
        if (!conversationId || conversationId <= 0) {
            throw new Error('Invalid conversation ID');
        }
        
        // Prepare FormData for file upload
        const formData = new FormData();
        formData.append('action', 'send');
        formData.append('conversation_id', conversationId);
        formData.append('message', message || '');
        
        if (selectedMedia) {
            formData.append('media', selectedMedia);
        }
        
        // Debug: Log FormData contents
        console.log('FormData contents:');
        for (let [key, value] of formData.entries()) {
            console.log(key, ':', value);
        }
        
        const response = await fetch('message_api.php', {
            method: 'POST',
            body: formData
        });

        if (!response.ok) {
            throw new Error(`HTTP error! status: ${response.status}`);
        }

        const data = await response.json();
        console.log('Send message response:', data);

        if (data.success) {
            console.log('Message sent successfully, message_id:', data.message_id);
            
            // Clear input
            if (messageInput) {
                messageInput.value = '';
                if (messageInput.tagName === 'TEXTAREA') {
                    messageInput.style.height = 'auto';
                }
            }
            
            // Remove attached media
            if (selectedMedia) {
                removeMedia();
            }
            
            // Add message to UI immediately
            if (messagesContainer) {
                const newMessage = {
                    message_id: data.message_id,
                    sender_id: userId,
                    sender_name: userName,
                    message_text: message || '',
                    media_path: data.media_path || null,
                    media_type: data.media_type || null,
                    created_at: new Date().toISOString()
                };
                
                addMessageToUI(newMessage, true);

                // Scroll to bottom
                scrollToBottom();
                
                // Force immediate check for any server-side updates
                setTimeout(() => {
                    console.log('Checking for new messages after send');
                    checkForNewMessages();
                }, 200);
                
                // Additional check after a longer delay to ensure message is received
                setTimeout(() => {
                    console.log('Second check for new messages after send');
                    checkForNewMessages();
                }, 1000);
            }
        } else {
            console.error('Failed to send message:', data.error);
            alert('Failed to send message: ' + (data.error || 'Unknown error'));
            
            // Try to reload messages to see if there are any
            if (messagesContainer) {
                console.log('Attempting to reload messages after send failure');
                checkForNewMessages();
            }
        }
    } catch (error) {
        console.error('Error:', error);
        alert('Failed to send message. Please try again.');
    } finally {
        if (sendButton) sendButton.disabled = false;
        if (messageInput) {
            messageInput.disabled = false;
            messageInput.focus();
        }
        if (attachButton) attachButton.disabled = false;
    }
}

// Send button click handler
if (sendButton) {
    sendButton.addEventListener('click', function(e) {
        e.preventDefault();
        sendMessage();
    });
}

// Add message to UI
function addMessageToUI(msg, isSent) {
    // Check if message already displayed (prevent duplicates)
    const messageId = msg.message_id || `${msg.sender_id}-${msg.created_at}`;
    if (displayedMessageIds.has(messageId)) {
        return; // Skip duplicate
    }
    displayedMessageIds.add(messageId);
    
    // Check if message is a system message (JSON format)
    let isSystemMessage = false;
    let systemData = null;
    if (msg.message_text && msg.message_text[0] === '{') {
        try {
            const decoded = JSON.parse(msg.message_text);
            if (decoded && decoded.type) {
                isSystemMessage = true;
                systemData = decoded;
            }
        } catch (e) {
            // Not a system message
        }
    }
    
    // Handle system messages (schedule updates)
    if (isSystemMessage && systemData.type === 'schedule_update') {
        const systemDiv = document.createElement('div');
        systemDiv.className = 'system-message schedule-update-message';
        systemDiv.setAttribute('data-message-id', messageId);
        
        systemDiv.innerHTML = `
            <div class="system-icon">
                <svg width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <rect x="3" y="4" width="18" height="18" rx="2" ry="2"/>
                    <line x1="16" y1="2" x2="16" y2="6"/>
                    <line x1="8" y1="2" x2="8" y2="6"/>
                    <line x1="3" y1="10" x2="21" y2="10"/>
                </svg>
            </div>
            <div class="system-content">
                <div class="system-title">📅 Schedule Updated</div>
                <div class="schedule-change">
                    <div class="old-schedule">
                        <span class="schedule-label">Previous:</span>
                        <span class="schedule-value">${systemData.old_schedule}</span>
                    </div>
                    <div class="arrow">→</div>
                    <div class="new-schedule">
                        <span class="schedule-label">New:</span>
                        <span class="schedule-value">${systemData.new_schedule}</span>
                    </div>
                </div>
                <div class="system-time">${new Date(msg.created_at).toLocaleString('en-US', { month: 'short', day: 'numeric', hour: '2-digit', minute: '2-digit' })}</div>
            </div>
        `;
        
        messagesContainer.appendChild(systemDiv);
        return;
    }
    
    // Validate message data - allow empty text if there's media
    if ((!msg.message_text || msg.message_text.trim() === '') && !msg.media_path) {
        console.error('Invalid message: no text and no media');
        return;
    }
    
    // Remove empty state if exists
    const emptyState = messagesContainer.querySelector('.empty-state');
    if (emptyState) {
        emptyState.remove();
    }

    const messageDiv = document.createElement('div');
    messageDiv.className = 'message ' + (isSent ? 'sent' : 'received');
    messageDiv.setAttribute('data-message-id', messageId);
    
    const avatar = document.createElement('div');
    avatar.className = 'message-avatar';
    avatar.textContent = (msg.sender_name || 'U').charAt(0).toUpperCase();
    
    const content = document.createElement('div');
    content.className = 'message-content';
    
    const sender = document.createElement('div');
    sender.className = 'message-sender';
    sender.textContent = msg.sender_name || 'Unknown';
    
    const bubble = document.createElement('div');
    bubble.className = 'message-bubble';
    
    // Add text if present
    if (msg.message_text && msg.message_text.trim() !== '') {
        bubble.innerHTML = msg.message_text.replace(/\n/g, '<br>');
    }
    
    // Add media if present
    if (msg.media_path) {
        if (msg.media_type === 'image') {
            const img = document.createElement('img');
            img.src = msg.media_path;
            img.alt = 'Attached image';
            img.className = 'message-media message-image';
            img.onclick = function() { window.open(msg.media_path, '_blank'); };
            bubble.appendChild(img);
        } else if (msg.media_type === 'video') {
            const video = document.createElement('video');
            video.className = 'message-media message-video';
            video.controls = true;
            
            const source = document.createElement('source');
            source.src = msg.media_path;
            
            video.appendChild(source);
            bubble.appendChild(video);
        }
    }
    
    const time = document.createElement('div');
    time.className = 'message-time';
    time.textContent = formatTime(msg.created_at);
    time.setAttribute('data-timestamp', msg.created_at);
    
    // Add delete button for sent messages
    if (isSent) {
        const deleteBtn = document.createElement('button');
        deleteBtn.className = 'message-delete-btn';
        deleteBtn.innerHTML = '🗑️';
        deleteBtn.title = 'Delete message';
        deleteBtn.onclick = function(e) {
            e.stopPropagation();
            deleteMessage(messageId, messageDiv);
        };
        time.appendChild(deleteBtn);
    }
    
    content.appendChild(sender);
    content.appendChild(bubble);
    content.appendChild(time);
    
    messageDiv.appendChild(avatar);
    messageDiv.appendChild(content);
    
    messagesContainer.appendChild(messageDiv);
}

// Delete message function
async function deleteMessage(messageId, messageElement) {
    // Confirm deletion
    if (!confirm('Are you sure you want to delete this message?')) {
        return;
    }
    
    try {
        const response = await fetch(`message_api.php?action=delete&message_id=${messageId}`, {
            method: 'GET'
        });
        
        const data = await response.json();
        
        if (data.success) {
            // Remove message from DOM
            messageElement.style.transition = 'opacity 0.3s';
            messageElement.style.opacity = '0';
            setTimeout(() => {
                messageElement.remove();
                displayedMessageIds.delete(messageId.toString());
                
                // Check if there are any messages left
                const remainingMessages = messagesContainer.querySelectorAll('.message');
                if (remainingMessages.length === 0) {
                    messagesContainer.innerHTML = '<div class="empty-state">No messages</div>';
                }
            }, 300);
        } else {
            // Show error message
            alert(data.error || 'Unable to delete message.');
        }
    } catch (error) {
        console.error('Error deleting message:', error);
        alert('An error occurred while deleting the message.');
    }
}

// Format time
function formatTime(timestamp) {
    const date = new Date(timestamp);
    return date.toLocaleString('en-US', {
        month: 'short',
        day: 'numeric',
        year: 'numeric',
        hour: 'numeric',
        minute: '2-digit',
        hour12: true
    });
}

// Track displayed message IDs to prevent duplicates
const displayedMessageIds = new Set();

// Scroll to bottom
function scrollToBottom() {
    messagesContainer.scrollTop = messagesContainer.scrollHeight;
}

// Initialize displayed message IDs from existing messages
const initialMessages = document.querySelectorAll('.message');
initialMessages.forEach((msg) => {
    const messageId = msg.getAttribute('data-message-id');
    if (messageId) {
        displayedMessageIds.add(messageId);
    }
});

// Initial scroll to bottom
scrollToBottom();

// Function to check for new messages
async function checkForNewMessages() {
    try {
        // Find last actual message (not system message)
        const allMessages = messagesContainer.querySelectorAll('.message:not(.system-message)');
        const lastMessage = allMessages.length > 0 ? allMessages[allMessages.length - 1] : null;
        const lastMessageTime = lastMessage ? 
            lastMessage.querySelector('.message-time')?.getAttribute('data-timestamp') : 
            null;

        const response = await fetch(`message_api.php?action=get&conversation_id=${conversationId}&since=${lastMessageTime || ''}`);
        
        if (!response.ok) {
            console.error('Message polling error:', response.status);
            return;
        }
        
        const data = await response.json();

        if (data.success && data.messages && data.messages.length > 0) {
            // New messages received - add to UI
            data.messages.forEach(msg => {
                addMessageToUI(msg, msg.sender_id == userId);
            });
            scrollToBottom();
            
            // Mark new messages as read automatically
            const newMessageIds = data.messages
                .filter(msg => msg.sender_id != userId)
                .map(msg => msg.message_id);
            
            if (newMessageIds.length > 0) {
                fetch('message_api.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        action: 'mark_read',
                        message_ids: newMessageIds
                    })
                }).catch(error => console.error('Error marking messages as read:', error));
            }
        }
    } catch (error) {
        console.error('Error fetching messages:', error);
    }
}

// Poll for new messages every 5 seconds (optimized for performance)
setInterval(checkForNewMessages, 5000);

// Also check immediately when page becomes visible
document.addEventListener('visibilitychange', function() {
    if (!document.hidden) {
        checkForNewMessages();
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

// Schedule Modal Functions
// Initialize selectedSlotValue on window object
if (typeof window.selectedSlotValue === 'undefined') {
    window.selectedSlotValue = null;
}
var selectedSlotValue = window.selectedSlotValue;

// Global variables for availability scheduling
// Use window object to ensure they're truly global
if (typeof window.availabilityRules === 'undefined') {
    window.availabilityRules = [];
}
if (typeof window.scheduleType === 'undefined') {
    window.scheduleType = 'weekday';
}
if (typeof window.selectedDate === 'undefined') {
    window.selectedDate = null;
}
if (typeof window.editingRuleId === 'undefined') {
    window.editingRuleId = null;
}
if (typeof window.displayedRequestIds === 'undefined') {
    window.displayedRequestIds = new Set();
}
if (typeof window.displayedCancellations === 'undefined') {
    window.displayedCancellations = new Set();
}
if (typeof window.globalSlotsByDate === 'undefined') {
    window.globalSlotsByDate = {};
}

// Create local references for convenience
var availabilityRules = window.availabilityRules;
var scheduleType = window.scheduleType;
var selectedDate = window.selectedDate;
var editingRuleId = window.editingRuleId;
var displayedRequestIds = window.displayedRequestIds;
var displayedCancellations = window.displayedCancellations;
var globalSlotsByDate = window.globalSlotsByDate;

// Helper function to show English-only alert modal
function showEnglishAlert(message) {
    // Remove any existing custom alert
    const existing = document.getElementById('customEnglishAlert');
    if (existing) {
        existing.remove();
    }
    
    // Create overlay
    const overlay = document.createElement('div');
    overlay.id = 'customEnglishAlert';
    overlay.style.cssText = `
        position: fixed;
        top: 0;
        left: 0;
        width: 100%;
        height: 100%;
        background: rgba(0, 0, 0, 0.5);
        z-index: 10000;
        display: flex;
        align-items: center;
        justify-content: center;
    `;
    
    // Create modal
    const modal = document.createElement('div');
    modal.style.cssText = `
        background: #1F2937;
        color: white;
        padding: 24px;
        border-radius: 8px;
        max-width: 500px;
        width: 90%;
        box-shadow: 0 10px 25px rgba(0, 0, 0, 0.3);
    `;
    
    // Create message content
    const messageDiv = document.createElement('div');
    messageDiv.style.cssText = `
        margin-bottom: 20px;
        line-height: 1.6;
        white-space: pre-line;
    `;
    messageDiv.textContent = message;
    
    // Create OK button (English only)
    const button = document.createElement('button');
    button.textContent = 'OK';
    button.style.cssText = `
        background: #3B82F6;
        color: white;
        border: none;
        padding: 10px 24px;
        border-radius: 6px;
        cursor: pointer;
        font-weight: 600;
        font-size: 14px;
        float: right;
    `;
    button.onclick = function() {
        overlay.remove();
    };
    
    // Add hover effect
    button.onmouseenter = function() {
        this.style.background = '#2563EB';
    };
    button.onmouseleave = function() {
        this.style.background = '#3B82F6';
    };
    
    // Assemble modal
    modal.appendChild(messageDiv);
    modal.appendChild(button);
    overlay.appendChild(modal);
    
    // Close on overlay click
    overlay.onclick = function(e) {
        if (e.target === overlay) {
            overlay.remove();
        }
    };
    
    // Add to body
    document.body.appendChild(overlay);
}

// Helper function to get correct API path based on current page
function getApiPath(apiFileName) {
    const currentPath = window.location.pathname;
    const currentUrl = window.location.href;
    
    if (currentPath.includes('post.php') || currentUrl.includes('post.php')) {
        // From post.php (in user/), we need to go to user/message/
        return `message/${apiFileName}`;
    } else if (currentPath.includes('message_room.php') || currentUrl.includes('message_room.php')) {
        // From message_room.php (in user/message/), use current directory
        return apiFileName;
    } else {
        // Fallback: try to determine from current directory
        if (currentPath.includes('/message/')) {
            return apiFileName;
        } else {
            return `message/${apiFileName}`;
        }
    }
}

// Load availability rules from server (database)
async function loadAvailabilityRules() {
    const postId = window.postId || 0;
    const calendarContainer = document.getElementById('dateCalendar');
    
    if (!postId) {
        console.error('❌ No post ID available');
        // Update both local and window references
        window.availabilityRules = [];
        availabilityRules = window.availabilityRules;
        if (calendarContainer) {
            calendarContainer.innerHTML = `
                <div class="empty-state-small">
                    <p style="color: #dc2626;">Error: No post ID available</p>
                </div>
            `;
        }
        return;
    }
    
    // Show loading state
    if (calendarContainer) {
        calendarContainer.innerHTML = `
            <div class="empty-state-small">
                <p>Loading available dates...</p>
            </div>
        `;
    }
    
    try {
        // Use helper function to get correct API path
        const apiPath = getApiPath('availability_api.php');
        const url = `${apiPath}?action=load&post_id=${postId}`;
        console.log(`📥 Loading availability rules for post ${postId}...`);
        console.log(`🔗 Request URL: ${url}`);
        console.log(`📍 Current path: ${window.location.pathname}`);
        console.log(`📍 Resolved API path: ${apiPath}`);
        
        const response = await fetch(url);
        console.log('📥 Response status:', response.status, response.statusText);
        
        if (!response.ok) {
            // If 404, try alternative paths
            if (response.status === 404) {
                console.log('⚠️ 404 error, trying alternative paths...');
                
                // Try absolute path from root
                const altPaths = [
                    '/user/message/availability_api.php',
                    origin + '/user/message/availability_api.php',
                    '../message/availability_api.php'
                ];
                
                for (const altPath of altPaths) {
                    try {
                        const altUrl = `${altPath}?action=load&post_id=${postId}`;
                        console.log(`🔗 Trying alternative URL: ${altUrl}`);
                        const altResponse = await fetch(altUrl);
                        if (altResponse.ok) {
                            const altResponseText = await altResponse.text();
                            console.log('📥 Alternative response text:', altResponseText.substring(0, 200));
                            
                            // Check if alternative is HTML
                            if (altResponseText.trim().startsWith('<!') || altResponseText.includes('<html>')) {
                                console.log('⚠️ Alternative path also returned HTML, trying next...');
                                continue;
                            }
                            
                            const altData = JSON.parse(altResponseText);
                            if (altData.success) {
                                window.availabilityRules = altData.rules || [];
                                availabilityRules = window.availabilityRules;
                                console.log(`✅ Loaded ${availabilityRules.length} availability rules from alternative path: ${altPath}`);
                                return; // Success, exit early
                            }
                        }
                    } catch (altError) {
                        console.error(`❌ Alternative path ${altPath} failed:`, altError);
                        continue;
                    }
                }
            }
            throw new Error(`HTTP error! status: ${response.status}`);
        }
        
        const responseText = await response.text();
        console.log('📥 Response text (first 500 chars):', responseText.substring(0, 500));
        
        // Check if response is HTML (404 page)
        if (responseText.trim().startsWith('<!') || responseText.includes('<html>') || responseText.toLowerCase().includes('404')) {
            console.error('❌ Received HTML response instead of JSON (likely 404)');
            console.error('Full response:', responseText);
            
            // Try alternative paths
            const altPaths = [
                '/user/message/availability_api.php',
                window.location.origin + '/user/message/availability_api.php',
                '../message/availability_api.php'
            ];
            
            for (const altPath of altPaths) {
                try {
                    const altUrl = `${altPath}?action=load&post_id=${postId}`;
                    console.log(`⚠️ Trying alternative URL: ${altUrl}`);
                    const altResponse = await fetch(altUrl);
                    if (altResponse.ok) {
                        const altResponseText = await altResponse.text();
                        console.log('📥 Alternative response:', altResponseText.substring(0, 200));
                        
                        // Check if alternative is also HTML
                        if (altResponseText.trim().startsWith('<!') || altResponseText.includes('<html>')) {
                            console.log('⚠️ Alternative path also returned HTML, trying next...');
                            continue;
                        }
                        
                        const altData = JSON.parse(altResponseText);
                        if (altData.success) {
                            window.availabilityRules = altData.rules || [];
                            availabilityRules = window.availabilityRules;
                            console.log(`✅ Loaded ${availabilityRules.length} availability rules from alternative path: ${altPath}`);
                            return; // Success, exit early
                        }
                    }
                } catch (altError) {
                    console.error(`❌ Alternative path ${altPath} failed:`, altError);
                    continue;
                }
            }
            
            // Show error to user
            if (calendarContainer) {
                calendarContainer.innerHTML = `
                    <div class="empty-state-small">
                        <p style="color: #dc2626;">Error loading availability schedule. Please try again.</p>
                        <p style="font-size: 12px; color: #6B7280; margin-top: 8px;">API endpoint not found (404). Please check server configuration.</p>
                    </div>
                `;
            }
            return;
        }
        
        let data;
        try {
            data = JSON.parse(responseText);
        } catch (e) {
            console.error('❌ Failed to parse JSON response:', e);
            console.error('Response was:', responseText);
            // Update both local and window references
            window.availabilityRules = [];
            availabilityRules = window.availabilityRules;
            if (calendarContainer) {
                calendarContainer.innerHTML = `
                    <div class="empty-state-small">
                        <p style="color: #dc2626;">Error loading availability schedule. Please try again.</p>
                        <p style="font-size: 12px; color: #6B7280; margin-top: 8px;">Invalid server response</p>
                    </div>
                `;
            }
            return;
        }
        
        console.log('📥 Parsed response:', data);
        
        if (data.success) {
            // Update both local and window references
            window.availabilityRules = data.rules || [];
            availabilityRules = window.availabilityRules;
            console.log(`✅ Loaded ${availabilityRules.length} availability rules from server`);
            if (availabilityRules.length > 0) {
                console.log('📋 Rules details:', JSON.stringify(availabilityRules, null, 2));
            } else {
                console.log('⚠️ No availability rules found for this post');
            }
            // Rules loaded successfully - generateDateCalendar will be called by openBuyerSchedule
        } else {
            console.error('❌ Failed to load availability rules:', data.error);
            // Update both local and window references
            window.availabilityRules = [];
            availabilityRules = window.availabilityRules;
            if (calendarContainer) {
                calendarContainer.innerHTML = `
                    <div class="empty-state-small">
                        <p style="color: #dc2626;">Error loading availability schedule. Please try again.</p>
                        <p style="font-size: 12px; color: #6B7280; margin-top: 8px;">${data.error || 'Unknown error'}</p>
                    </div>
                `;
            }
            return; // Don't generate calendar if loading failed
        }
    } catch (e) {
        console.error('❌ Exception while loading availability rules:', e);
        console.error('Error details:', e.message);
        console.error('Error stack:', e.stack);
        
        // Update both local and window references
        window.availabilityRules = [];
        availabilityRules = window.availabilityRules;
        
        if (calendarContainer) {
            calendarContainer.innerHTML = `
                <div class="empty-state-small">
                    <p style="color: #dc2626;">Error loading availability schedule. Please try again.</p>
                    <p style="font-size: 12px; color: #6B7280; margin-top: 8px;">${e.message || 'Network error'}</p>
                </div>
            `;
        }
    }
}

// Save availability rules to server (database)
async function saveAvailabilityRules() {
    const postId = window.postId || 0;
    
    if (!postId) {
        console.error('❌ No post ID available');
        return false;
    }
    
    const payload = {
        action: 'save',
        post_id: postId,
        rules: availabilityRules
    };
    
    try {
        console.log(`💾 Saving ${availabilityRules.length} availability rules for post ${postId}...`);
        console.log('📤 Request payload:', JSON.stringify(payload, null, 2));
        
        const response = await fetch('availability_api.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(payload)
        });
        
        console.log('📥 Response status:', response.status, response.statusText);
        
        const responseText = await response.text();
        console.log('📥 Response text:', responseText);
        
        let data;
        try {
            data = JSON.parse(responseText);
        } catch (e) {
            console.error('❌ Failed to parse JSON response:', e);
            console.error('Response was:', responseText);
            alert('Failed to parse server response.\n\nResponse: ' + responseText.substring(0, 200));
            return false;
        }
        
        console.log('📥 Parsed response:', data);
        
        if (data.success) {
            console.log(`✅ Saved availability rules to server`);
            return true;
        } else {
            console.error('❌ Failed to save availability rules:', data.error);
            alert('Failed to save schedule: ' + data.error);
            return false;
        }
    } catch (e) {
        console.error('❌ Exception while saving availability rules:', e);
        alert('An error occurred while saving the schedule: ' + e.message);
        return false;
    }
}

// Load rules on page load (only if we're on message_room.php, not post.php)
// Check if we're on message_room.php before auto-loading
if (window.location.pathname.includes('message_room.php')) {
    loadAvailabilityRules();
}

// Seller Schedule Modal
async function openSellerSchedule() {
    document.getElementById('sellerScheduleModal').style.display = 'flex';
    document.body.style.overflow = 'hidden';
    
    // Hide notification badge when opened (seller has seen the pending requests)
    const sellerBadge = document.getElementById('sellerScheduleBadge');
    if (sellerBadge) {
        sellerBadge.style.display = 'none';
    }
    
    // Set min and max dates
    const today = new Date();
    const sixMonthsLater = new Date();
    sixMonthsLater.setMonth(sixMonthsLater.getMonth() + 6);
    
    const todayStr = today.toISOString().split('T')[0];
    const maxDateStr = sixMonthsLater.toISOString().split('T')[0];
    
    const startDateInput = document.getElementById('slotStartDate');
    const endDateInput = document.getElementById('slotEndDate');
    
    startDateInput.min = todayStr;
    startDateInput.max = maxDateStr;
    startDateInput.value = todayStr;
    
    endDateInput.min = todayStr;
    endDateInput.max = maxDateStr;
    endDateInput.value = todayStr;
    
    if (document.getElementById('specificDate')) {
        document.getElementById('specificDate').min = todayStr;
        document.getElementById('specificDate').max = maxDateStr;
        document.getElementById('specificDate').value = todayStr;
    }
    
    // Remove existing listeners to prevent duplicates
    const newStartDateInput = startDateInput.cloneNode(true);
    const newEndDateInput = endDateInput.cloneNode(true);
    startDateInput.parentNode.replaceChild(newStartDateInput, startDateInput);
    endDateInput.parentNode.replaceChild(newEndDateInput, endDateInput);
    
    // Add event listeners to date inputs to check range
    newStartDateInput.addEventListener('change', function() {
        // Update end date minimum to match start date
        newEndDateInput.min = newStartDateInput.value;
        
        // If end date is before start date, update it
        if (newEndDateInput.value < newStartDateInput.value) {
            newEndDateInput.value = newStartDateInput.value;
        }
        
        checkDateRange();
    });
    
    newEndDateInput.addEventListener('change', checkDateRange);
    
    // Initial check
    checkDateRange();
    
    // Load and render saved availability from server
    await loadAvailabilityRules();
    renderAvailability();
    
    // Load confirmed showings
    loadConfirmedShowings();
}

// Check date range and adjust UI accordingly
function checkDateRange() {
    const startDate = document.getElementById('slotStartDate').value;
    const endDate = document.getElementById('slotEndDate').value;
    
    if (!startDate || !endDate) return;
    
    const isSameDay = startDate === endDate;
    const weekdayBtn = document.querySelector('.toggle-btn[data-type="weekday"]');
    const specificBtn = document.querySelector('.toggle-btn[data-type="specific"]');
    const weekdaySection = document.getElementById('weekdaySelection');
    const specificSection = document.getElementById('specificDateSelection');
    
    if (isSameDay) {
        // Force specific date mode for single day
        scheduleType = 'specific';
        
        // Disable weekday button
        weekdayBtn.disabled = true;
        weekdayBtn.style.opacity = '0.5';
        weekdayBtn.style.cursor = 'not-allowed';
        weekdayBtn.classList.remove('active');
        
        // Enable and activate specific button
        specificBtn.disabled = false;
        specificBtn.classList.add('active');
        
        // Show specific date section
        weekdaySection.style.display = 'none';
        specificSection.style.display = 'block';
        
        // Auto-fill specific date
        document.getElementById('specificDate').value = startDate;
        
        // Show hint
        if (!document.getElementById('singleDayHint')) {
            const hint = document.createElement('p');
            hint.id = 'singleDayHint';
            hint.className = 'form-hint';
            hint.style.marginTop = '8px';
            hint.innerHTML = '<i class="fas fa-info-circle"></i> When only one day is selected, it will automatically be set as a specific date.';
            document.querySelector('.schedule-type-toggle').parentElement.appendChild(hint);
        }
    } else {
        // Enable both options for date range
        weekdayBtn.disabled = false;
        weekdayBtn.style.opacity = '1';
        weekdayBtn.style.cursor = 'pointer';
        specificBtn.disabled = false;
        
        // Remove hint
        const hint = document.getElementById('singleDayHint');
        if (hint) hint.remove();
        
        // Keep current selection
        if (scheduleType === 'weekday') {
            weekdayBtn.classList.add('active');
            specificBtn.classList.remove('active');
            weekdaySection.style.display = 'block';
            specificSection.style.display = 'none';
        }
    }
}

function closeSellerSchedule() {
    document.getElementById('sellerScheduleModal').style.display = 'none';
    document.body.style.overflow = '';
}

// Set Schedule Type (weekday or specific)
function setScheduleType(type) {
    scheduleType = type;
    
    // Update toggle buttons
    document.querySelectorAll('.toggle-btn').forEach(btn => {
        btn.classList.remove('active');
        if (btn.dataset.type === type) {
            btn.classList.add('active');
        }
    });
    
    // Show/hide appropriate sections
    if (type === 'weekday') {
        document.getElementById('weekdaySelection').style.display = 'block';
        document.getElementById('specificDateSelection').style.display = 'none';
    } else {
        document.getElementById('weekdaySelection').style.display = 'none';
        document.getElementById('specificDateSelection').style.display = 'block';
    }
}

// Buyer Schedule Modal
async function openBuyerSchedule() {
    const modal = document.getElementById('buyerScheduleModal');
    if (!modal) {
        console.error('❌ Buyer schedule modal not found');
        return;
    }
    
    modal.style.display = 'flex';
    document.body.style.overflow = 'hidden';
    
    // Hide notification badge when opened (buyer has seen the status updates)
    const buyerBadge = document.getElementById('buyerScheduleBadge');
    if (buyerBadge) {
        buyerBadge.style.display = 'none';
    }
    
    // Mark all status updates as seen for this buyer (only if conversationId exists)
    if (window.conversationId) {
        try {
            const apiPath = getApiPath('showing_request_api.php');
            await fetch(apiPath, {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    action: 'mark_seen',
                    conversation_id: window.conversationId
                })
            });
        } catch (e) {
            console.error('Failed to mark as seen:', e);
        }
    }
    
    // Load availability rules from server
    console.log('=== openBuyerSchedule Debug ===');
    console.log('Loading availability rules for buyer...');
    console.log('Current postId:', window.postId);
    console.log('Current userId:', window.userId);
    
    // Show loading state
    const calendarContainer = document.getElementById('dateCalendar');
    if (calendarContainer) {
        calendarContainer.innerHTML = `
            <div class="empty-state-small">
                <p>Loading available dates...</p>
            </div>
        `;
    }
    
    // Load availability rules
    await loadAvailabilityRules();
    console.log('✅ After loadAvailabilityRules:');
    console.log('  availabilityRules:', availabilityRules);
    console.log('  availabilityRules.length:', availabilityRules.length);
    console.log('  availabilityRules type:', typeof availabilityRules);
    console.log('  availabilityRules is array:', Array.isArray(availabilityRules));
    
    // Generate date calendar AFTER loading rules
    console.log('📅 Calling generateDateCalendar...');
    try {
        generateDateCalendar();
        console.log('✅ Date calendar generated successfully');
    } catch (error) {
        console.error('❌ Error generating date calendar:', error);
        console.error('Error stack:', error.stack);
        if (calendarContainer) {
            calendarContainer.innerHTML = `
                <div class="empty-state-small">
                    <p style="color: #dc2626;">Error generating calendar: ${error.message}</p>
                </div>
            `;
        }
    }
}

function closeBuyerSchedule() {
    document.getElementById('buyerScheduleModal').style.display = 'none';
    document.body.style.overflow = '';
    
        // Reset selection
        window.selectedDate = null;
        window.selectedSlotValue = null;
        selectedDate = null;
        selectedSlotValue = null;
    document.getElementById('timeSlotSection').style.display = 'none';
    document.getElementById('submitRequestBtn').disabled = true;
    
    // Clear editing mode
    window.editingShowingRequestId = null;
    
    // Reset button text
    const submitBtn = document.getElementById('submitRequestBtn');
    if (submitBtn) {
        submitBtn.textContent = 'Send Request';
    }
    
    // Remove edit note if exists
    const editNote = document.querySelector('.edit-note');
    if (editNote) editNote.remove();
}

// Switch Tab in Seller Modal
function switchTab(tab) {
    const tabs = document.querySelectorAll('#sellerScheduleModal .schedule-tab');
    const contents = document.querySelectorAll('#sellerScheduleModal .schedule-tab-content');
    
    tabs.forEach(t => t.classList.remove('active'));
    contents.forEach(c => c.style.display = 'none');
    
    if (tab === 'availability') {
        tabs[0].classList.add('active');
        document.getElementById('availabilityTab').style.display = 'block';
    } else if (tab === 'confirmed') {
        tabs[1].classList.add('active');
        document.getElementById('confirmedTab').style.display = 'block';
        loadConfirmedShowings('seller');
    }
}

// Switch between tabs (Buyer)
function switchBuyerTab(tab) {
    const tabs = document.querySelectorAll('#buyerScheduleModal .schedule-tab');
    const contents = document.querySelectorAll('#buyerScheduleModal .schedule-tab-content');
    
    tabs.forEach(t => t.classList.remove('active'));
    contents.forEach(c => c.style.display = 'none');
    
    if (tab === 'request') {
        tabs[0].classList.add('active');
        document.getElementById('requestTab').style.display = 'block';
    } else if (tab === 'myshowings') {
        tabs[1].classList.add('active');
        document.getElementById('myShowingsTab').style.display = 'block';
        loadConfirmedShowings('buyer');
    }
}

// Add Availability Rule
async function addAvailability() {
    const startDateInput = document.getElementById('slotStartDate');
    const endDateInput = document.getElementById('slotEndDate');
    const startTimeInput = document.getElementById('slotStartTime');
    const endTimeInput = document.getElementById('slotEndTime');
    
    const startDate = startDateInput.value;
    const endDate = endDateInput.value;
    const startTime = startTimeInput.value;
    const endTime = endTimeInput.value;
    
    // Validation
    if (!startDate || !endDate) {
        alert('Please select start and end dates.');
        return;
    }
    
    if (startDate > endDate) {
        alert('End date must be later than start date.');
        return;
    }
    
    if (!startTime || !endTime) {
        alert('Please enter start and end times.');
        return;
    }
    
    if (startTime >= endTime) {
        alert('End time must be later than start time.');
        return;
    }
    
    // Get selected weekdays or specific date
    let rule = {
        id: editingRuleId || Date.now(), // Use existing ID if editing
        type: scheduleType,
        startDate: startDate,
        endDate: endDate,
        startTime: startTime,
        endTime: endTime
    };
    
    if (scheduleType === 'weekday') {
        const selectedWeekdays = Array.from(
            document.querySelectorAll('#weekdaySelection input:checked')
        ).map(cb => parseInt(cb.value));
        
        if (selectedWeekdays.length === 0) {
            alert('Please select at least one weekday.');
            return;
        }
        
        rule.weekdays = selectedWeekdays;
    } else {
        const specificDate = document.getElementById('specificDate').value;
        if (!specificDate) {
            alert('Please select a specific date.');
            return;
        }
        
        // Validate specific date is within range
        if (specificDate < startDate || specificDate > endDate) {
            alert('Specific date must be within the start and end date range.');
            return;
        }
        
        rule.specificDate = specificDate;
    }
    
    // Update or add to array
    if (editingRuleId) {
        // Update existing rule
        const index = availabilityRules.findIndex(r => r.id === editingRuleId);
        if (index !== -1) {
            availabilityRules[index] = rule;
        }
        // Exit edit mode
        cancelEdit();
    } else {
        // Add new rule
        availabilityRules.push(rule);
        
        // Clear selections
        document.querySelectorAll('#weekdaySelection input:checked').forEach(cb => {
            cb.checked = false;
        });
    }
    
    // Save to server (don't wait for response here, will save all together)
    // Just update the UI immediately
    renderAvailability();
}

// Render Availability Rules List
function renderAvailability() {
    const listContainer = document.getElementById('availabilityList');
    
    if (availabilityRules.length === 0) {
        listContainer.innerHTML = `
            <div class="empty-state-small">
                <p>No time slots set yet</p>
            </div>
        `;
        return;
    }
    
    listContainer.innerHTML = availabilityRules.map(rule => {
        const startDateObj = new Date(rule.startDate);
        const endDateObj = new Date(rule.endDate);
        const dateRangeStr = `${startDateObj.toLocaleDateString('en-US', { month: 'short', day: 'numeric' })} ~ ${endDateObj.toLocaleDateString('en-US', { month: 'short', day: 'numeric' })}`;
        
        let typeInfo = '';
        if (rule.type === 'weekday') {
            const weekdayNames = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
            const weekdayStr = rule.weekdays.map(d => weekdayNames[d]).join(', ');
            typeInfo = `<div class="slot-item-weekdays">
                <span>Every:</span>
                ${rule.weekdays.map(d => `<span class="weekday-badge">${weekdayNames[d]}</span>`).join('')}
            </div>`;
        } else {
            const specificDateObj = new Date(rule.specificDate);
            typeInfo = `<div class="slot-item-date">Specific date: ${specificDateObj.toLocaleDateString('en-US', { year: 'numeric', month: 'long', day: 'numeric', weekday: 'short' })}</div>`;
        }
        
        const slotsCount = calculateSlotsCount(rule);
        
        return `
            <div class="slot-item">
                <div class="slot-item-info">
                    <div class="slot-item-icon">
                        <i class="far fa-calendar-check"></i>
                    </div>
                    <div class="slot-item-details">
                        <div class="slot-item-title">
                            ${rule.type === 'weekday' ? 'Weekdays' : 'Specific Date'}
                            <span class="slot-item-badge">${slotsCount} slot${slotsCount > 1 ? 's' : ''}</span>
                        </div>
                        <div class="slot-item-date">${dateRangeStr}</div>
                        <div class="slot-item-time">
                            <i class="far fa-clock"></i>
                            ${formatTime(rule.startTime)} - ${formatTime(rule.endTime)}
                        </div>
                        ${typeInfo}
                    </div>
                </div>
                <div class="slot-item-actions">
                    <button class="slot-item-edit" onclick="editAvailability(${rule.id})" aria-label="Edit availability">
                        <i class="fas fa-edit"></i>
                    </button>
                    <button class="slot-item-remove" onclick="removeAvailability(${rule.id})" aria-label="Remove availability">
                        ×
                    </button>
                </div>
            </div>
        `;
    }).join('');
}

// Calculate number of 30-minute slots
function calculateSlotsCount(rule) {
    const [startHours, startMins] = rule.startTime.split(':').map(Number);
    const [endHours, endMins] = rule.endTime.split(':').map(Number);
    const startMinutes = startHours * 60 + startMins;
    const endMinutes = endHours * 60 + endMins;
    const durationMinutes = endMinutes - startMinutes;
    return Math.floor(durationMinutes / 30);
}

// Format time to 12-hour format
function formatTime(timeStr) {
    const [hours, minutes] = timeStr.split(':').map(Number);
    const period = hours >= 12 ? 'PM' : 'AM';
    const displayHours = hours % 12 || 12;
    return `${displayHours}:${minutes.toString().padStart(2, '0')} ${period}`;
}

// Edit Availability Rule
function editAvailability(ruleId) {
    const rule = availabilityRules.find(r => r.id === ruleId);
    if (!rule) return;
    
    // Set editing mode
    editingRuleId = ruleId;
    
    // Fill form with rule data
    document.getElementById('slotStartDate').value = rule.startDate;
    document.getElementById('slotEndDate').value = rule.endDate;
    document.getElementById('slotStartTime').value = rule.startTime;
    document.getElementById('slotEndTime').value = rule.endTime;
    
    // Set schedule type
    scheduleType = rule.type;
    setScheduleType(rule.type);
    
    // Fill type-specific data
    if (rule.type === 'weekday') {
        // Uncheck all first
        document.querySelectorAll('#weekdaySelection input[type="checkbox"]').forEach(cb => {
            cb.checked = false;
        });
        // Check selected weekdays
        rule.weekdays.forEach(day => {
            const checkbox = document.querySelector(`#weekdaySelection input[value="${day}"]`);
            if (checkbox) checkbox.checked = true;
        });
    } else {
        document.getElementById('specificDate').value = rule.specificDate;
    }
    
    // Update button text and show cancel button
    const addButton = document.querySelector('.btn-add');
    addButton.innerHTML = '<i class="fas fa-save"></i> Update Complete';
    addButton.style.background = 'var(--green)';
    
    // Add cancel button if not exists
    if (!document.getElementById('cancelEditBtn')) {
        const cancelBtn = document.createElement('button');
        cancelBtn.id = 'cancelEditBtn';
        cancelBtn.className = 'btn secondary';
        cancelBtn.style.width = '100%';
        cancelBtn.style.marginTop = '8px';
        cancelBtn.innerHTML = '<i class="fas fa-times"></i> Cancel';
        cancelBtn.onclick = cancelEdit;
        addButton.parentNode.insertBefore(cancelBtn, addButton.nextSibling);
    }
    
    // Scroll to form
    document.querySelector('.add-slot-form').scrollIntoView({ behavior: 'smooth', block: 'start' });
    
    // Check date range
    checkDateRange();
}

// Cancel Edit Mode
function cancelEdit() {
    editingRuleId = null;
    
    // Reset button
    const addButton = document.querySelector('.btn-add');
    addButton.innerHTML = '<i class="fas fa-plus"></i> Add Time Slot';
    addButton.style.background = '';
    
    // Remove cancel button
    const cancelBtn = document.getElementById('cancelEditBtn');
    if (cancelBtn) cancelBtn.remove();
    
    // Clear form
    document.querySelectorAll('#weekdaySelection input:checked').forEach(cb => {
        cb.checked = false;
    });
}

// Remove Availability Rule
function removeAvailability(ruleId) {
    if (!confirm('Are you sure you want to delete this time slot?')) return;
    
    availabilityRules = availabilityRules.filter(rule => rule.id !== ruleId);
    renderAvailability();
    
    // If currently editing this rule, cancel edit
    if (editingRuleId === ruleId) {
        cancelEdit();
    }
    
    // Note: Changes will be saved when user clicks "Save and Apply" button
}

// Save Availability (Seller)
async function saveAvailability() {
    if (availabilityRules.length === 0) {
        alert('Please add at least one time slot.');
        return;
    }
    
    // Disable button to prevent double-click
    const saveBtn = document.querySelector('.btn-save-availability');
    if (saveBtn) {
        saveBtn.disabled = true;
        saveBtn.innerHTML = '<i class="fas fa-spinner fa-spin"></i> Saving...';
    }
    
    // Save to server
    const success = await saveAvailabilityRules();
    
    // Re-enable button
    if (saveBtn) {
        saveBtn.disabled = false;
        saveBtn.innerHTML = '<i class="fas fa-save"></i> Save and Apply';
    }
    
    if (!success) {
        return; // Error already shown by saveAvailabilityRules
    }
    
    // Show success message
    const totalSlots = availabilityRules.reduce((sum, rule) => sum + calculateSlotsCount(rule), 0);
    alert(`✅ Saved!\nTotal ${totalSlots} 30-minute slots have been created.\n\nBuyers can now request showings during these time slots.`);
    
    // Close modal
    closeSellerSchedule();
}

// Generate Date Calendar for Buyers
function generateDateCalendar() {
    const calendarContainer = document.getElementById('dateCalendar');
    
    if (!calendarContainer) {
        console.error('❌ Date calendar container not found');
        return;
    }
    
    console.log('📅 Generating date calendar...');
    console.log('  Availability rules count:', availabilityRules ? availabilityRules.length : 'undefined');
    console.log('  Availability rules:', availabilityRules);
    console.log('  Availability rules type:', typeof availabilityRules);
    console.log('  Is array:', Array.isArray(availabilityRules));
    
    // Ensure availabilityRules is an array
    if (!Array.isArray(availabilityRules)) {
        console.error('❌ availabilityRules is not an array:', availabilityRules);
        availabilityRules = [];
    }
    
    if (availabilityRules.length === 0) {
        console.log('⚠️ No availability rules, showing empty state');
        calendarContainer.innerHTML = `
            <div class="empty-state-small">
                <p>The seller has not set any available time slots yet.</p>
            </div>
        `;
        return;
    }
    
    // Generate all slots and group by date
    const slotsByDate = {};
    const now = new Date();
    
    console.log('  Processing rules...');
    availabilityRules.forEach((rule, index) => {
        console.log(`  Rule ${index + 1}:`, rule);
        const startDate = new Date(rule.startDate + 'T00:00:00');
        const endDate = new Date(rule.endDate + 'T23:59:59');
        
        for (let d = new Date(startDate); d <= endDate; d.setDate(d.getDate() + 1)) {
            const currentDate = new Date(d);
            const dayOfWeek = currentDate.getDay();
            const dateStr = currentDate.toISOString().split('T')[0];
            
            let shouldInclude = false;
            
            if (rule.type === 'weekday' && rule.weekdays && rule.weekdays.includes(dayOfWeek)) {
                shouldInclude = true;
            } else if (rule.type === 'specific' && rule.specificDate === dateStr) {
                shouldInclude = true;
            }
            
            if (shouldInclude) {
                const [startHours, startMins] = rule.startTime.split(':').map(Number);
                const [endHours, endMins] = rule.endTime.split(':').map(Number);
                
                let currentTime = startHours * 60 + startMins;
                const endTime = endHours * 60 + endMins;
                
                while (currentTime < endTime) {
                    const slotHours = Math.floor(currentTime / 60);
                    const slotMins = currentTime % 60;
                    const slotDateTime = new Date(currentDate);
                    slotDateTime.setHours(slotHours, slotMins, 0, 0);
                    
                    const isPast = slotDateTime <= now;
                    
                    if (!isPast) {
                        const dateKey = currentDate.toISOString().split('T')[0];
                        if (!slotsByDate[dateKey]) {
                            slotsByDate[dateKey] = [];
                        }
                        slotsByDate[dateKey].push({
                            time: `${slotHours.toString().padStart(2, '0')}:${slotMins.toString().padStart(2, '0')}`,
                            dateTime: slotDateTime
                        });
                    }
                    
                    currentTime += 30;
                }
            }
        }
    });
    
    // Store globally for access in showTimeSlotsForDate
    window.globalSlotsByDate = slotsByDate;
    globalSlotsByDate = window.globalSlotsByDate;
    
    console.log('  Slots by date:', Object.keys(slotsByDate).length, 'dates');
    console.log('  Slots details:', slotsByDate);
    
    // Get unique dates and sort
    const dates = Object.keys(slotsByDate).sort();
    
    if (dates.length === 0) {
        console.log('⚠️ No available dates found');
        calendarContainer.innerHTML = `
            <div class="empty-state-small">
                <p>Currently there are no available dates.</p>
                <p style="font-size: 12px; color: #6B7280; margin-top: 8px;">
                    All time slots set by the seller are in the past,<br>
                    or there are no future time slots yet.
                </p>
            </div>
        `;
        return;
    }
    
    // Limit to first 30 days for display
    const displayDates = dates.slice(0, 30);
    
    console.log('  Rendering', displayDates.length, 'date cards');
    
    calendarContainer.innerHTML = displayDates.map(dateStr => {
        const dateObj = new Date(dateStr + 'T00:00:00');
        const slotsCount = slotsByDate[dateStr].length;
        
        return `
            <div class="date-card" data-date="${dateStr}" onclick="selectBuyerDate('${dateStr}', event)">
                <div class="date-card-day">${dateObj.getDate()}</div>
                <div class="date-card-month">${dateObj.toLocaleDateString('en-US', { month: 'short' })}</div>
                <div class="date-card-weekday">${dateObj.toLocaleDateString('en-US', { weekday: 'short' })}</div>
                <div class="date-card-count">${slotsCount} slot${slotsCount > 1 ? 's' : ''}</div>
            </div>
        `;
    }).join('');
    
    console.log('✅ Date calendar generated successfully');
}

// Select Buyer Date and Show Time Slots
function selectBuyerDate(dateStr, event) {
    // Update both local and window references
    window.selectedDate = dateStr;
    selectedDate = window.selectedDate;
    
    // Update selected state
    document.querySelectorAll('.date-card').forEach(card => {
        card.classList.remove('selected');
    });
    
    if (event && event.currentTarget) {
        event.currentTarget.classList.add('selected');
    } else {
        // Fallback: find the card by date
        const cards = document.querySelectorAll('.date-card');
        cards.forEach(card => {
            if (card.getAttribute('data-date') === dateStr) {
                card.classList.add('selected');
            }
        });
    }
    
    // Show time slots for this date
    showTimeSlotsForDate(dateStr);
}

// Show Time Slots for Selected Date
function showTimeSlotsForDate(dateStr) {
    const timeSlotsGrid = document.getElementById('timeSlotsGrid');
    const timeSlotSection = document.getElementById('timeSlotSection');
    const selectedDateTitle = document.getElementById('selectedDateTitle');
    
    if (!timeSlotsGrid || !timeSlotSection || !selectedDateTitle) {
        return;
    }
    
    // Get slots from global variable (already calculated in generateDateCalendar)
    const dateSlots = window.globalSlotsByDate[dateStr] || globalSlotsByDate[dateStr] || [];
    
    if (dateSlots.length === 0) {
        timeSlotSection.style.display = 'none';
        return;
    }
    
    // Sort by time
    dateSlots.sort((a, b) => a.dateTime - b.dateTime);
    
    // Update title
    const dateObj = new Date(dateStr + 'T00:00:00');
    const dateTitle = dateObj.toLocaleDateString('en-US', { 
        year: 'numeric',
        month: 'long',
        day: 'numeric',
        weekday: 'long'
    });
    selectedDateTitle.textContent = dateTitle + ' - Select Time';
    
    // Render time slots
    const slotsHTML = dateSlots.map(slot => {
        const timeStr = formatTime(slot.time);
        const fullStr = `${dateTitle} ${timeStr}`;
        
        return `<button class="slot-button" data-slot="${fullStr}" onclick="selectTimeSlot(this, '${fullStr}')">${timeStr}</button>`;
    }).join('');
    
    timeSlotsGrid.innerHTML = slotsHTML;
    
    // Show time slot section
    timeSlotSection.style.display = 'block';
}

// Select Time Slot
function selectTimeSlot(button, slotValue) {
    // Remove selected class from all buttons
    document.querySelectorAll('.slot-button').forEach(btn => {
        btn.classList.remove('selected');
    });
    
    // Add selected class to clicked button
    button.classList.add('selected');
    
    // Update both local and window references
    window.selectedSlotValue = slotValue;
    selectedSlotValue = window.selectedSlotValue;
    
    // Enable submit button
    const submitBtn = document.getElementById('submitRequestBtn');
    if (submitBtn) {
        submitBtn.disabled = false;
    }
}

// Submit Showing Request (Buyer)
async function submitShowingRequest() {
    try {
        // Use window.selectedSlotValue to ensure we have the latest value
        const currentSlotValue = window.selectedSlotValue || selectedSlotValue;
        if (!currentSlotValue) {
            alert('Please select a time slot.');
            return;
        }
        
        const buyerMessageTextarea = document.getElementById('buyerMessage');
        const message = buyerMessageTextarea ? buyerMessageTextarea.value : '';
        
        // Check if we're editing an existing request
        const isEditing = window.editingShowingRequestId;
        
        if (isEditing) {
            // Update existing request
            try {
                const apiPath = getApiPath('showing_request_api.php');
                const response = await fetch(apiPath, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        action: 'update',
                        request_id: window.editingShowingRequestId,
                        slot: currentSlotValue,
                        message: message
                    })
                });
                
                const data = await response.json();
                if (!data.success) {
                    throw new Error(data.error || 'Failed to update');
                }
            
            // Update the UI
            const messageEl = document.querySelector(`.system-message[data-request-id="${window.editingShowingRequestId}"]`);
            if (messageEl) {
                // Update slot display
                const slotEl = messageEl.querySelector('.request-slot');
                if (slotEl) {
                    slotEl.innerHTML = `<i class="far fa-clock"></i> ${currentSlotValue}`;
                }
                
                // Update message display
                const msgEl = messageEl.querySelector('.request-message');
                if (message) {
                    if (msgEl) {
                        msgEl.textContent = `"${message}"`;
                    } else {
                        // Add message element if it didn't exist
                        const bodyEl = messageEl.querySelector('.system-message-body');
                        const slotEl = bodyEl.querySelector('.request-slot');
                        const newMsgEl = document.createElement('div');
                        newMsgEl.className = 'request-message';
                        newMsgEl.textContent = `"${message}"`;
                        slotEl.insertAdjacentElement('afterend', newMsgEl);
                    }
                } else if (msgEl) {
                    msgEl.remove();
                }
                
                // Add "updated" badge
                const bodyEl = messageEl.querySelector('.system-message-body strong');
                if (bodyEl && !bodyEl.querySelector('.updated-badge')) {
                    const badge = document.createElement('span');
                    badge.className = 'updated-badge';
                    badge.style.cssText = 'background: #FFA500; color: white; font-size: 11px; padding: 2px 6px; border-radius: 4px; margin-left: 8px;';
                    badge.textContent = 'Updated';
                    bodyEl.appendChild(badge);
                }
            }
            
            alert('✓ Showing schedule has been updated!\nNew time: ' + currentSlotValue);
        } catch (error) {
            console.error('Failed to update showing request:', error);
            alert('Error updating request. Please try again.');
        }
        
        // Clear editing mode
        window.editingShowingRequestId = null;
        
        // Reset button text
        const submitBtn = document.getElementById('submitRequestBtn');
        if (submitBtn) {
            submitBtn.textContent = 'Send Request';
        }
        
        // Remove edit note
        const editNote = document.querySelector('.edit-note');
        if (editNote) editNote.remove();
        
    } else {
        // Create new showing request
        console.log('  📝 Creating new showing request...');
        
        // IMMEDIATELY check if there's already an active showing request for this property
        // Use post_id to check across all conversations for same property
        try {
            // Wait a bit to ensure any recent cancellations are processed by the server
            await new Promise(resolve => setTimeout(resolve, 200));
            
            const existingRequests = await loadShowingRequests(true); // true = use post_id
            console.log('📋 Checking for existing requests:', existingRequests);
            
            // Filter out cancelled and declined requests
            const activeRequest = existingRequests.find(req => 
                req.status === 'pending' || req.status === 'accepted'
            );
            
            if (activeRequest) {
                // Show error message and stop execution - no other actions
                const errorMsg = `⚠️ You already have a showing scheduled for this property.\n\nScheduled Time: ${activeRequest.slot}\n\nPlease cancel your existing showing before booking a new time.`;
                showEnglishAlert(errorMsg);
                console.error('❌ Duplicate booking detected:', activeRequest);
                console.error('  All requests:', existingRequests.map(r => ({ id: r.id, status: r.status, slot: r.slot })));
                
                // Set flag to prevent redirect
                window.duplicateBookingDetected = true;
                
                // Just return - don't navigate, don't switch tabs, don't throw errors
                return;
            }
            
            // Clear flag if no duplicate detected
            window.duplicateBookingDetected = false;
            console.log('✅ No active requests found, proceeding with new booking');
        } catch (error) {
            // If it's a network error, log it but continue (might be temporary)
            console.error('Error checking existing requests:', error);
            // Continue anyway - server will catch duplicate if it exists
        }
        
        const request = {
            id: null, // Will be set by server
            postId: window.postId || 0,
            buyerId: window.userId,
            buyerName: window.userName,
            sellerId: window.sellerId || 0,
            sellerName: window.sellerName || 'Seller',
            conversationId: window.conversationId,
            slot: currentSlotValue,
            message: message,
            status: 'accepted', // Auto-accepted, no seller approval needed
            createdAt: new Date().toISOString()
        };
        
        console.log('  📋 Request object:', request);
        
        // Save to server
        const saved = await saveShowingRequest(request);
        if (!saved) {
            // Error message already shown by saveShowingRequest()
            // Just return - don't navigate, don't switch tabs, don't do anything else
            return;
        }
        console.log('  ✅ Request saved to server');
        
        // Send notification message in chat (function has built-in duplicate check)
        sendShowingRequestNotification(request);
        console.log('  ✅ Notification sent to chat');
        
        alert('✅ Showing confirmed!\n\n📅 Time: ' + currentSlotValue + '\n\nNotification sent to seller.');
    }
    
    // Update notification badges
    updateScheduleNotificationBadge();
    
    // Close modal
    closeBuyerSchedule();
    
    // Clear message
    if (buyerMessageTextarea) {
        buyerMessageTextarea.value = '';
    }
    
    console.log('✅ Showing request submitted successfully!');
    } catch (error) {
        // If it's a duplicate booking error, it's already been shown - just return
        if (error.message && (error.message.includes('already have a showing') || error.message.includes('already scheduled'))) {
            console.error('❌ Duplicate booking error caught:', error);
            return;
        }
        // For other errors, show them
        console.error('❌ Error in submitShowingRequest:', error);
        alert('An error occurred: ' + error.message);
    }
}

// Save showing request to server
async function saveShowingRequest(request) {
    try {
        console.log('💾 Saving showing request to server...');
        console.log('📋 Request object:', request);
        
        const payload = {
            action: 'create',
            post_id: request.postId,
            conversation_id: request.conversationId,
            seller_id: request.sellerId,
            seller_name: request.sellerName,
            slot: request.slot,
            message: request.message
        };
        
        console.log('📤 Sending payload:', JSON.stringify(payload, null, 2));
        
        // Use helper function to get correct API path
        const apiPath = getApiPath('showing_request_api.php');
        console.log(`🔗 Using API path: ${apiPath}`);
        
        const response = await fetch(apiPath, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify(payload)
        });
        
        console.log('📥 Response status:', response.status, response.statusText);
        
        const responseText = await response.text();
        console.log('📥 Response text (first 500 chars):', responseText.substring(0, 500));
        
        // Check if response is HTML (404 page)
        if (responseText.trim().startsWith('<!') || responseText.includes('<html>') || responseText.toLowerCase().includes('404')) {
            console.error('❌ Received HTML response instead of JSON (likely 404)');
            console.error('Full response:', responseText);
            
            // Try alternative paths
            const altPaths = [
                '/user/message/showing_request_api.php',
                window.location.origin + '/user/message/showing_request_api.php',
                '../message/showing_request_api.php'
            ];
            
            for (const altPath of altPaths) {
                try {
                    console.log(`⚠️ Trying alternative path: ${altPath}`);
                    const altResponse = await fetch(altPath, {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        },
                        body: JSON.stringify(payload)
                    });
                    
                    if (altResponse.ok) {
                        const altResponseText = await altResponse.text();
                        console.log('📥 Alternative response:', altResponseText.substring(0, 200));
                        
                        // Check if alternative is also HTML
                        if (altResponseText.trim().startsWith('<!') || altResponseText.includes('<html>')) {
                            console.log('⚠️ Alternative path also returned HTML, trying next...');
                            continue;
                        }
                        
                        const altData = JSON.parse(altResponseText);
                        if (altData.success) {
                            console.log('✅ Request saved using alternative path:', altPath);
                            request.id = altData.request_id;
                            return true;
                        } else {
                            console.error('❌ Alternative path returned error:', altData.error);
                            // Continue to next alternative
                            continue;
                        }
                    }
                } catch (altError) {
                    console.error(`❌ Alternative path ${altPath} failed:`, altError);
                    continue;
                }
            }
            
            // All paths failed
            alert('Server response parsing error:\nAPI endpoint not found (404). Please check server configuration.\n\n' + responseText.substring(0, 200));
            return false;
        }
        
        let data;
        try {
            data = JSON.parse(responseText);
        } catch (e) {
            console.error('❌ Failed to parse JSON response:', e);
            console.error('Response was:', responseText);
            alert('Server response parsing error:\n' + responseText.substring(0, 200));
            return false;
        }
        
        console.log('📥 Parsed response:', data);
        
        if (data.success) {
            console.log('✅ Showing request saved to server, ID:', data.request_id);
            // Update the request object with the server-generated ID
            request.id = data.request_id;
            return true;
        } else {
            console.error('❌ Server returned error:', data.error);
            
            // If there's an existing request, show more helpful message
            if (data.existing_request) {
                // Set flag to prevent redirect
                window.duplicateBookingDetected = true;
                const errorMsg = `⚠️ You already have a showing scheduled for this property.\n\nScheduled Time: ${data.existing_request.slot}\n\nPlease cancel your existing showing before booking a new time.`;
                showEnglishAlert(errorMsg);
            } else {
                alert('Server error:\n' + data.error);
            }
            return false;
        }
    } catch (e) {
        console.error('❌ Exception saving showing request:', e);
        alert('Network error:\n' + e.message);
        return false;
    }
}

// Load all showing requests from server
// Can load by conversation_id OR by post_id + buyer_id
async function loadShowingRequests(usePostId = false) {
    try {
        const apiPath = getApiPath('showing_request_api.php');
        let url;
        if (usePostId) {
            // Load by post_id and buyer_id to check for duplicate schedules on same property
            const postId = window.postId || 0;
            const buyerId = window.userId || 0;
            if (!postId || !buyerId) {
                console.error('No post ID or buyer ID available');
                return [];
            }
            url = `${apiPath}?action=load&post_id=${postId}&buyer_id=${buyerId}`;
        } else {
            // Load by conversation_id (default behavior)
            const conversationId = window.conversationId || 0;
            if (!conversationId) {
                console.error('No conversation ID available');
                return [];
            }
            url = `${apiPath}?action=load&conversation_id=${conversationId}`;
        }
        
        const response = await fetch(url);
        const data = await response.json();
        
        if (data.success) {
            console.log(`✅ Loaded ${data.requests.length} showing requests from server`);
            return data.requests;
        } else {
            console.error('Failed to load showing requests:', data.error);
            return [];
        }
    } catch (e) {
        console.error('Exception loading showing requests:', e);
        return [];
    }
}

// Update showing request status on server
async function updateShowingRequestStatus(requestId, status) {
    try {
        console.log(`📝 Updating request ${requestId} status to: ${status}`);
        
        const apiPath = getApiPath('showing_request_api.php');
        const response = await fetch(apiPath, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                action: 'update_status',
                request_id: requestId,
                status: status
            })
        });
        
        const data = await response.json();
        
        if (data.success) {
            console.log('✅ Status updated on server');
            // Reload requests to get updated data - use post_id if conversationId is not available
            const usePostId = !window.conversationId || window.conversationId === null;
            const requests = await loadShowingRequests(usePostId);
            const updated = requests.find(r => r.id === requestId);
            return updated;
        } else {
            console.error('Failed to update status:', data.error);
            return null;
        }
    } catch (e) {
        console.error('Exception updating status:', e);
        return null;
    }
}

// Send showing request notification as a system message
function sendShowingRequestNotification(request) {
    // Ensure displayedRequestIds is initialized
    if (!window.displayedRequestIds) {
        window.displayedRequestIds = new Set();
    }
    if (!displayedRequestIds) {
        displayedRequestIds = window.displayedRequestIds;
    }
    
    // Check if already displayed using Set
    if (displayedRequestIds.has(request.id)) {
        return;
    }
    
    // Create a system message element
    const messagesContainer = document.getElementById('messagesContainer');
    if (!messagesContainer) return;
    
    // Double check in DOM
    const existing = document.querySelector(`.system-message[data-request-id="${request.id}"]`);
    if (existing) {
        displayedRequestIds.add(request.id);
        return;
    }
    
    // Requests are now auto-accepted
    const messageDiv = document.createElement('div');
    messageDiv.className = 'system-message showing-request request-accepted';
    messageDiv.dataset.requestId = request.id;
    messageDiv.dataset.timestamp = request.createdAt || new Date().toISOString();
    messageDiv.innerHTML = `
        <div class="system-message-content">
            <div class="system-message-icon">
                <i class="fas fa-calendar-check" style="color: var(--green);"></i>
            </div>
            <div class="system-message-body">
                <strong>${request.buyerName} booked a showing</strong>
                <div class="request-slot">
                    <i class="far fa-clock"></i> ${request.slot}
                </div>
                ${request.message ? `<div class="request-message">"${request.message}"</div>` : ''}
            </div>
        </div>
    `;
    
    // Insert in chronological order
    const requestTimestamp = new Date(request.createdAt || new Date()).getTime();
    const allMessages = messagesContainer.querySelectorAll('.message, .system-message');
    let inserted = false;
    
    for (let i = 0; i < allMessages.length; i++) {
        const msg = allMessages[i];
        let msgTimestamp;
        
        // Get timestamp from data attribute or time element
        if (msg.dataset.timestamp) {
            msgTimestamp = new Date(msg.dataset.timestamp).getTime();
        } else {
            const timeEl = msg.querySelector('.message-time');
            if (timeEl) {
                msgTimestamp = new Date(timeEl.getAttribute('data-timestamp')).getTime();
            }
        }
        
        // If we found a message that's newer than our request, insert before it
        if (msgTimestamp && msgTimestamp > requestTimestamp) {
            messagesContainer.insertBefore(messageDiv, msg);
            inserted = true;
            break;
        }
    }
    
    // If not inserted (it's the newest), append to end
    if (!inserted) {
        messagesContainer.appendChild(messageDiv);
    }
    
    // Scroll to bottom only if we inserted at the end
    if (!inserted) {
        messagesContainer.scrollTop = messagesContainer.scrollHeight;
    }
    
    // Mark as displayed
    displayedRequestIds.add(request.id);
}

// Approve Showing Request (from message notification)
async function approveShowingRequest(requestId) {
    const updated = updateShowingRequestStatus(requestId, 'accepted');
    
    if (updated) {
        // Update UI
        const messageEl = document.querySelector(`.system-message[data-request-id="${requestId}"]`);
        if (messageEl) {
            messageEl.classList.add('request-approved');
            const actionsEl = messageEl.querySelector('.request-actions');
            if (actionsEl) {
                actionsEl.innerHTML = '<div style="color: var(--green); font-weight: 600;"><i class="fas fa-spinner fa-spin"></i> Sending email...</div>';
            }
        }
        
        // Send calendar invite email
        try {
            const response = await fetch('send_calendar_invite.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    requestId: updated.id,
                    buyerName: window.buyerName,
                    buyerEmail: window.buyerEmail,
                    sellerName: window.sellerName,
                    sellerEmail: window.sellerEmail,
                    slot: updated.slot,
                    propertyAddress: window.propertyAddress,
                    message: updated.message
                })
            });
            
            const result = await response.json();
            
            if (result.success) {
                // Update UI to show success
                const actionsEl = messageEl?.querySelector('.request-actions');
                if (actionsEl) {
                    actionsEl.innerHTML = '<div style="color: var(--green); font-weight: 600;"><i class="fas fa-check-circle"></i> Schedule Confirmed</div>';
                }
                
                // Update the message text
                const bodyEl = messageEl?.querySelector('.system-message-body strong');
                if (bodyEl) {
                    bodyEl.innerHTML = '<i class="fas fa-calendar-check" style="color: var(--green); margin-right: 6px;"></i>Showing schedule has been confirmed';
                }
                
                alert('✅ Showing request approved!\n\n📅 Schedule: ' + updated.slot + '\n📧 Google Calendar invites have been sent to both buyer and seller.');
            } else {
                throw new Error(result.message || 'Failed to send email');
            }
        } catch (error) {
            console.error('Failed to send calendar invite:', error);
            
            // Update UI to show partial success
            const actionsEl = messageEl?.querySelector('.request-actions');
            if (actionsEl) {
                actionsEl.innerHTML = '<div style="color: var(--green); font-weight: 600;"><i class="fas fa-check-circle"></i> Approved</div>';
            }
            
            alert('⚠️ Showing request approved, but email sending failed.\n\nSchedule: ' + updated.slot + '\n\nPlease contact the other party directly.');
        }
        
        // Update confirmed showings list
        loadConfirmedShowings();
        
        // Update notification badges
        updateScheduleNotificationBadge();
        
        // Update pin section
        updatePinSection();
    }
}

// Decline Showing Request (from message notification)
function declineShowingRequest(requestId) {
    if (!confirm('Are you sure you want to decline this showing request?')) return;
    
    const updated = updateShowingRequestStatus(requestId, 'declined');
    
    if (updated) {
        // Update UI
        const messageEl = document.querySelector(`.system-message[data-request-id="${requestId}"]`);
        if (messageEl) {
            messageEl.classList.add('request-declined');
            const actionsEl = messageEl.querySelector('.request-actions');
            if (actionsEl) {
                actionsEl.innerHTML = '<div style="color: #EF4444; font-weight: 600;"><i class="fas fa-times-circle"></i> Declined</div>';
            }
            
            // Update the message text to show it's declined
            const bodyEl = messageEl.querySelector('.system-message-body strong');
            if (bodyEl && !bodyEl.querySelector('.declined-badge')) {
                bodyEl.innerHTML = `${bodyEl.textContent} <span class="declined-badge" style="background: #EF4444; color: white; font-size: 11px; padding: 2px 6px; border-radius: 4px; margin-left: 8px;">Declined</span>`;
            }
        }
        
        alert('✓ Request has been declined.');
        
        // Update confirmed showings list
        loadConfirmedShowings();
        
        // Update notification badges
        updateScheduleNotificationBadge();
    }
}

// Edit Showing Request (Buyer)
async function editShowingRequest(requestId) {
    // Find the request
    const allRequests = await loadShowingRequests();
    const request = allRequests.find(r => r.id === requestId);
    
    if (!request) {
        alert('Request not found.');
        return;
    }
    
    // Open buyer schedule modal with pre-filled data
    openBuyerSchedule();
    
    // Pre-fill the message
    setTimeout(() => {
        const messageTextarea = document.getElementById('buyerMessage');
        if (messageTextarea && request.message) {
            messageTextarea.value = request.message;
        }
        
        // Show a note that they're editing
        const modalBody = document.querySelector('#buyerScheduleModal .schedule-modal-body');
        if (modalBody) {
            const editNote = document.createElement('div');
            editNote.className = 'edit-note';
            editNote.style.cssText = 'background: #FFF9E6; border: 2px solid #FFA500; border-radius: 12px; padding: 12px; margin-bottom: 16px; color: #B45309; font-weight: 600;';
            editNote.innerHTML = '<i class="fas fa-info-circle"></i> Editing existing request. Select a new time and click "Update Schedule" to update the request.';
            modalBody.insertBefore(editNote, modalBody.firstChild);
        }
        
        // Store the editing request ID
        window.editingShowingRequestId = requestId;
        
        // Update button text
        const submitBtn = document.getElementById('submitRequestBtn');
        if (submitBtn) {
            submitBtn.textContent = 'Update Schedule';
        }
    }, 100);
}

// Cancel Showing Request (Buyer)
async function cancelShowingRequest(requestId) {
    if (!confirm('Are you sure you want to cancel this showing request?\n\nCancelled requests cannot be recovered.')) return;
    
    try {
        // Ensure displayedRequestIds is initialized
        if (!window.displayedRequestIds) {
            window.displayedRequestIds = new Set();
        }
        if (!displayedRequestIds) {
            displayedRequestIds = window.displayedRequestIds;
        }
        
        // Get request details before deletion - use post_id if conversationId is not available
        const usePostId = !window.conversationId || window.conversationId === null;
        const allRequests = await loadShowingRequests(usePostId);
        const request = allRequests.find(r => r.id === requestId);
        
        if (!request) {
            alert('Request not found.');
            return;
        }
        
        // Delete from server
        const apiPath = getApiPath('showing_request_api.php');
        const response = await fetch(apiPath, {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                action: 'delete',
                request_id: requestId
            })
        });
        
        const data = await response.json();
        if (!data.success) {
            throw new Error(data.error || 'Failed to delete');
        }
        
        // Mark original message as cancelled
        const messageEl = document.querySelector(`.system-message[data-request-id="${requestId}"]`);
        if (messageEl) {
            messageEl.classList.add('request-cancelled');
            messageEl.style.opacity = '0.6';
        }
        
        // Remove from displayed set so we can add cancellation notification
        if (displayedRequestIds && displayedRequestIds.delete) {
            displayedRequestIds.delete(requestId);
        }
        if (window.displayedRequestIds && window.displayedRequestIds.delete) {
            window.displayedRequestIds.delete(requestId);
        }
        
        // Create new cancellation notification message (only if messagesContainer exists)
        const messagesContainer = document.getElementById('messagesContainer');
        if (messagesContainer) {
            sendCancellationNotification(request, 'buyer');
        }
        
        alert('✓ Showing request has been cancelled.');
        
        // Update confirmed showings list - wait a bit to ensure server has processed the cancellation
        await new Promise(resolve => setTimeout(resolve, 500));
        loadConfirmedShowings('buyer');
        
        // Update notification badges
        updateScheduleNotificationBadge();
        
        // Update pin section
        updatePinSection();
        
        // Clear the duplicate booking flag since we just cancelled
        window.duplicateBookingDetected = false;
    } catch (error) {
        console.error('Failed to cancel showing request:', error);
        alert('An error occurred while cancelling the request.');
    }
}

// Note: Accept/Decline request functions removed
// Buyers can now freely create and modify showings without seller approval
// Showings are automatically confirmed when created (status = 'accepted')

// Update schedule notification badge
async function updateScheduleNotificationBadge() {
    // Notification badges are now managed by the backend via seller_notification_seen
    // When seller enters the message room, all notifications are marked as seen automatically
    // So we don't need to show badge here
    const sellerBadge = document.getElementById('sellerScheduleBadge');
    if (sellerBadge) {
        sellerBadge.style.display = 'none';
    }
    
    // Update buyer badge (for accepted/declined status updates)
    const buyerBadge = document.getElementById('buyerScheduleBadge');
    if (buyerBadge) {
        try {
            // Load showing requests - use post_id if conversationId is not available
            const usePostId = !window.conversationId || window.conversationId === null;
            const allRequests = await loadShowingRequests(usePostId);
            
            const statusUpdates = allRequests.filter(r => {
                // If using post_id, filter by post_id and buyer_id
                if (usePostId) {
                    const postId = window.postId || 0;
                    const buyerId = window.userId || 0;
                    return r.postId == postId && r.buyerId == buyerId &&
                           (r.status === 'accepted' || r.status === 'declined') &&
                           !r.notificationSeen;
                } else {
                    // Filter by conversationId
                    return r.conversationId === window.conversationId && 
                           r.buyerId === window.userId &&
                           (r.status === 'accepted' || r.status === 'declined') &&
                           !r.notificationSeen;
                }
            }).length;
            
            if (statusUpdates > 0) {
                buyerBadge.style.display = 'block';
                buyerBadge.textContent = ''; // Empty text - just show red dot, no number
            } else {
                buyerBadge.style.display = 'none';
            }
        } catch (error) {
            console.error('Error updating schedule notification badge:', error);
            // Hide badge on error
            if (buyerBadge) {
                buyerBadge.style.display = 'none';
            }
        }
    }
}

// Helper function to get "time ago" string
function getTimeAgo(date) {
    const now = new Date();
    const diff = now - date;
    const minutes = Math.floor(diff / 60000);
    const hours = Math.floor(diff / 3600000);
    const days = Math.floor(diff / 86400000);
    
    if (days > 0) return `${days} days ago`;
    if (hours > 0) return `${hours} hours ago`;
    if (minutes > 0) return `${minutes} minutes ago`;
    return 'Just now';
}

// Load showing requests on page load
document.addEventListener('DOMContentLoaded', async function() {
    console.log('🚀 Page loaded - initializing...');
    
    // Skip initialization if we're not on message_room.php (e.g., on post.php)
    const isMessageRoom = document.getElementById('messagesContainer') !== null;
    if (!isMessageRoom) {
        console.log('⚠️ Not on message room page, skipping message room initialization');
        return;
    }
    
    // Set up schedule button event listeners
    const sellerScheduleBtn = document.getElementById('sellerScheduleBtn');
    const buyerScheduleBtn = document.getElementById('buyerScheduleBtn');
    
    if (sellerScheduleBtn) {
        console.log('✅ Seller schedule button found - adding event listener');
        sellerScheduleBtn.addEventListener('click', async function(e) {
            e.preventDefault();
            console.log('🔘 Seller schedule button clicked');
            try {
                await openSellerSchedule();
            } catch (error) {
                console.error('❌ Error opening seller schedule:', error);
                alert('An error occurred while opening the schedule modal: ' + error.message);
            }
        });
    } else {
        console.log('⚠️ Seller schedule button not found');
    }
    
    if (buyerScheduleBtn) {
        console.log('✅ Buyer schedule button found - adding event listener');
        buyerScheduleBtn.addEventListener('click', async function(e) {
            e.preventDefault();
            console.log('🔘 Buyer schedule button clicked');
            try {
                await openBuyerSchedule();
            } catch (error) {
                console.error('❌ Error opening buyer schedule:', error);
                alert('An error occurred while opening the schedule modal: ' + error.message);
            }
        });
    } else {
        console.log('⚠️ Buyer schedule button not found');
    }
    
    // Load and display any existing showing request notifications
    const allRequests = await loadShowingRequests();
    const currentConversationRequests = allRequests.filter(r => 
        r.conversationId === window.conversationId
    );
    
    console.log(`📋 Found ${currentConversationRequests.length} requests for this conversation`);
    
    // Sort all requests by created_at (chronological order)
    currentConversationRequests.sort((a, b) => {
        const timeA = new Date(a.createdAt).getTime();
        const timeB = new Date(b.createdAt).getTime();
        return timeA - timeB;
    });
    
    // Process events in chronological order
    currentConversationRequests.forEach(request => {
        console.log(`Processing request ${request.id}, status: ${request.status}, created: ${request.createdAt}, updated: ${request.updatedAt}`);
        
        if (request.status === 'cancelled') {
            // For cancelled requests, show cancellation notification
            console.log(`  → Cancelled request ${request.id}, cancelled by: ${request.cancelledBy || 'unknown'}`);
            
            // Determine who cancelled based on cancelledBy field or user context
            let cancelledBy = 'unknown';
            if (request.cancelledBy) {
                cancelledBy = request.cancelledBy;
            } else {
                // Fallback: assume current user's opposite role cancelled it
                cancelledBy = window.userId === request.buyerId ? 'seller' : 'buyer';
            }
            
            // Show cancellation notification (will be inserted in correct chronological position)
            sendCancellationNotification(request, cancelledBy);
        } else {
            // sendShowingRequestNotification has built-in duplicate check
            sendShowingRequestNotification(request);
            
            // Update message appearance based on status
            const messageEl = document.querySelector(`.system-message[data-request-id="${request.id}"]`);
            if (messageEl && request.status !== 'pending') {
                messageEl.classList.add(`request-${request.status}`);
                const actionsEl = messageEl.querySelector('.request-actions');
                const bodyEl = messageEl.querySelector('.system-message-body strong');
                
                if (actionsEl) {
                    if (request.status === 'accepted') {
                        actionsEl.innerHTML = '<div style="color: var(--green); font-weight: 600;"><i class="fas fa-check-circle"></i> Schedule Confirmed</div>';
                        if (bodyEl) {
                            bodyEl.innerHTML = '<i class="fas fa-calendar-check" style="color: var(--green); margin-right: 6px;"></i>Showing schedule has been confirmed';
                        }
                    } else if (request.status === 'declined') {
                        actionsEl.innerHTML = '<div style="color: #EF4444; font-weight: 600;"><i class="fas fa-times-circle"></i> Declined</div>';
                    }
                }
            }
        }
    });
    
    console.log('✅ All requests processed in chronological order');
    
    // Load confirmed showings for seller view
    if (document.querySelector('#confirmedTab')) {
        loadConfirmedShowings();
    }
    
    // Initialize notification badges
    updateScheduleNotificationBadge();
    
    // Update pin section with confirmed showing
    updatePinSection();
    
    // Check for auto-schedule parameter from post.php
    if (window.autoScheduleSlot && window.conversationId) {
        console.log('🎯 Auto-schedule detected, creating showing request...');
        
        // Set selected slot value
        window.selectedSlotValue = window.autoScheduleSlot;
        selectedSlotValue = window.selectedSlotValue;
        
        // Create request object
        const request = {
            id: null, // Will be set by server
            postId: window.postId || 0,
            buyerId: window.userId,
            buyerName: window.userName,
            sellerId: window.sellerId || 0,
            sellerName: window.sellerName || 'Seller',
            conversationId: window.conversationId,
            slot: window.autoScheduleSlot,
            message: window.autoScheduleMessage || '',
            status: 'accepted', // Auto-accepted
            createdAt: new Date().toISOString()
        };
        
        // Save showing request
        const saved = await saveShowingRequest(request);
        if (saved) {
            console.log('✅ Auto-schedule request saved successfully');
            
            // Send notification message in chat
            sendShowingRequestNotification(request);
            
            // Remove auto-schedule parameters from URL
            const url = new URL(window.location);
            url.searchParams.delete('auto_schedule');
            url.searchParams.delete('slot');
            url.searchParams.delete('message');
            window.history.replaceState({}, '', url);
            
            // Show success message
            console.log('✅ Showing request created and notification sent');
        } else {
            console.error('❌ Failed to save auto-schedule request');
        }
    }
    
    console.log('✅ Initialization complete');
});

// Update pin section with confirmed showing
async function updatePinSection() {
    const pinSection = document.querySelector('.pin');
    if (!pinSection) return;
    
    const allRequests = await loadShowingRequests();
    const confirmedShowings = allRequests.filter(r => 
        r.conversationId === window.conversationId && 
        r.status === 'accepted'
    ).sort((a, b) => {
        // Sort by date (earliest first)
        return new Date(a.slot) - new Date(b.slot);
    });
    
    if (confirmedShowings.length > 0) {
        // Show the nearest confirmed showing
        const nextShowing = confirmedShowings[0];
        const showingDate = new Date(nextShowing.slot.split(' ')[0]);
        const now = new Date();
        const daysUntil = Math.ceil((showingDate - now) / (1000 * 60 * 60 * 24));
        
        let timeText = '';
        if (daysUntil === 0) {
            timeText = 'Today';
        } else if (daysUntil === 1) {
            timeText = 'Tomorrow';
        } else if (daysUntil > 0) {
            timeText = `In ${daysUntil} day${daysUntil > 1 ? 's' : ''}`;
        } else {
            timeText = 'Past';
        }
        
        pinSection.innerHTML = `
            <strong><i class="fas fa-calendar-check" style="color: var(--green); margin-right: 6px;"></i>Confirmed Showing: ${timeText}</strong>
            <div class="meta">
                <i class="far fa-clock"></i> ${nextShowing.slot}
                ${confirmedShowings.length > 1 ? `<span style="margin-left: 12px; color: var(--blue);">+${confirmedShowings.length - 1} more showing${confirmedShowings.length > 2 ? 's' : ''}</span>` : ''}
            </div>
        `;
        pinSection.style.background = '#F0FDF4';
        pinSection.style.borderColor = '#BBF7D0';
    }
}

// Load confirmed showings for buyer or seller
async function loadConfirmedShowings(role = 'buyer') {
    // If conversationId is not available (like on post.php), use post_id instead
    const usePostId = !window.conversationId || window.conversationId === null;
    const allRequests = await loadShowingRequests(usePostId);
    const now = new Date();
    
    // Ensure displayedRequestIds is initialized
    if (!window.displayedRequestIds) {
        window.displayedRequestIds = new Set();
    }
    if (!displayedRequestIds) {
        displayedRequestIds = window.displayedRequestIds;
    }
    
    const confirmedShowings = allRequests.filter(r => {
        // If using post_id, filter by post_id and buyer_id
        if (usePostId) {
            const postId = window.postId || 0;
            const buyerId = window.userId || 0;
            if (r.postId != postId || r.buyerId != buyerId) return false;
        } else {
            // Only show showings for this conversation
            if (r.conversationId !== window.conversationId) return false;
        }
        
        // Filter out declined and cancelled showings
        if (r.status === 'declined' || r.status === 'cancelled') return false;
        
        // Filter out past showings
        const showingDate = new Date(r.slot.split(' ')[0]);
        const daysUntil = Math.ceil((showingDate - now) / (1000 * 60 * 60 * 24));
        if (daysUntil < 0) return false; // Past showing
        
        return true;
    }).sort((a, b) => {
        // Sort by date (earliest first)
        return new Date(a.slot.split(' ')[0]) - new Date(b.slot.split(' ')[0]);
    });
    
    let container;
    if (role === 'seller') {
        container = document.querySelector('.confirmed-showings-list');
    } else {
        container = document.querySelector('.my-showings-list');
    }
    
    if (!container) return;
    
    const emptyState = container.querySelector('.empty-state');
    const existingItems = container.querySelectorAll('.confirmed-showing-item');
    
    if (confirmedShowings.length === 0) {
        if (emptyState) emptyState.style.display = 'block';
        existingItems.forEach(item => item.remove());
        
        // Update badge
        const badge = document.getElementById(role === 'buyer' ? 'myShowingsBadge' : 'confirmedBadge');
        if (badge) badge.textContent = '0';
        return;
    }
    
    if (emptyState) emptyState.style.display = 'none';
    existingItems.forEach(item => item.remove());
    
    // Update badge
    const badge = document.getElementById(role === 'buyer' ? 'myShowingsBadge' : 'confirmedBadge');
    if (badge) badge.textContent = confirmedShowings.length;
    
    // Add showing items
    confirmedShowings.forEach(showing => {
        const showingDate = new Date(showing.slot.split(' ')[0]);
        const now = new Date();
        const daysUntil = Math.ceil((showingDate - now) / (1000 * 60 * 60 * 24));
        const isPast = daysUntil < 0;
        
        let timeText = '';
        if (daysUntil === 0) {
            timeText = 'Today';
        } else if (daysUntil === 1) {
            timeText = 'Tomorrow';
        } else if (daysUntil > 0) {
            timeText = `In ${daysUntil} day${daysUntil > 1 ? 's' : ''}`;
        } else {
            timeText = 'Past';
        }
        
        let statusBadge = '';
        let actionButtons = '';
        
        if (showing.status === 'pending') {
            statusBadge = '<span class="showing-status-badge pending"><i class="far fa-clock"></i> Pending</span>';
            if (role === 'buyer') {
                actionButtons = `
                    <button class="btn-reschedule" onclick="rescheduleShowing(${showing.id})">
                        <i class="fas fa-edit"></i> Edit
                    </button>
                    <button class="btn-cancel-showing" onclick="cancelShowing(${showing.id})">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                `;
            }
        } else if (showing.status === 'accepted') {
            statusBadge = '<span class="showing-status-badge confirmed"><i class="fas fa-check-circle"></i> Confirmed</span>';
            if (role === 'buyer') {
                actionButtons = `
                    <button class="btn-reschedule" onclick="requestReschedule(${showing.id})">
                        <i class="fas fa-edit"></i> Edit
                    </button>
                    <button class="btn-cancel-showing" onclick="requestCancellation(${showing.id})">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                `;
            } else {
                actionButtons = `
                    <button class="btn-reschedule" onclick="sellerRequestReschedule(${showing.id})">
                        <i class="fas fa-edit"></i> Suggest Change
                    </button>
                    <button class="btn-cancel-showing" onclick="sellerCancelShowing(${showing.id})">
                        <i class="fas fa-times"></i> Cancel
                    </button>
                `;
            }
        } else if (showing.status === 'declined') {
            statusBadge = '<span class="showing-status-badge declined"><i class="fas fa-times-circle"></i> Declined</span>';
        }
        
        const itemDiv = document.createElement('div');
        itemDiv.className = `confirmed-showing-item ${isPast ? 'past' : ''} ${showing.status}`;
        itemDiv.innerHTML = `
            <div class="showing-header">
                <div>
                    <div class="showing-date">${timeText} ${statusBadge}</div>
                    <div class="showing-time">
                        <i class="far fa-clock"></i> ${showing.slot}
                    </div>
                    ${showing.message ? `<div class="showing-message">"${showing.message}"</div>` : ''}
                </div>
            </div>
            ${actionButtons && showing.status === 'accepted' && !isPast ? `<div class="showing-actions">${actionButtons}</div>` : ''}
            ${actionButtons && showing.status === 'pending' ? `<div class="showing-actions">${actionButtons}</div>` : ''}
        `;
        
        container.appendChild(itemDiv);
    });
}

// Buyer: Reschedule a pending showing (can edit directly)
async function rescheduleShowing(requestId) {
    // Get request details - use post_id if conversationId is not available
    const usePostId = !window.conversationId || window.conversationId === null;
    const allRequests = await loadShowingRequests(usePostId);
    const request = allRequests.find(r => r.id === requestId);
    
    if (!request) {
        alert('Request not found.');
        return;
    }
    
    // Close current modal and open request showing modal with edit mode
    closeBuyerSchedule();
    
    setTimeout(() => {
        // Open buyer schedule modal
        openBuyerSchedule();
        
        // Switch to request tab
        switchBuyerTab('request');
        
        // Pre-fill message
        const messageTextarea = document.getElementById('buyerMessage');
        if (messageTextarea && request.message) {
            messageTextarea.value = request.message;
        }
        
        // Set editing mode
        window.editingShowingRequestId = requestId;
        
        // Update button text
        const submitBtn = document.getElementById('submitRequestBtn');
        if (submitBtn) {
            submitBtn.textContent = 'Update Schedule';
        }
        
        // Show note
        const requestTab = document.getElementById('requestTab');
        if (requestTab) {
            const editNote = document.createElement('div');
            editNote.className = 'edit-note';
            editNote.style.cssText = 'background: #FFF9E6; border: 2px solid #FFA500; border-radius: 12px; padding: 12px; margin-bottom: 16px; color: #B45309; font-weight: 600;';
            editNote.innerHTML = '<i class="fas fa-info-circle"></i> Editing existing request. Select a new time and click "Update Schedule".';
            requestTab.insertBefore(editNote, requestTab.firstChild);
        }
    }, 100);
}

// Buyer: Cancel a pending showing
function cancelShowing(requestId) {
    if (!confirm('Are you sure you want to cancel this showing request?')) return;
    
    cancelShowingRequest(requestId);
    
    // Reload the list - use post_id if conversationId is not available
    const role = 'buyer';
    loadConfirmedShowings(role);
}

// Buyer: Request reschedule for confirmed showing (needs seller approval)
async function requestReschedule(requestId) {
    console.log('🔄 Request reschedule for confirmed showing:', requestId);
    
    // Get request details
    const allRequests = await loadShowingRequests();
    const request = allRequests.find(r => r.id === requestId);
    
    if (!request) {
        alert('Request not found.');
        return;
    }
    
    // Close current modal if open
    closeBuyerSchedule();
    
    // Open buyer schedule modal in edit mode
    setTimeout(async () => {
        await openBuyerSchedule();
        
        // Switch to request tab
        switchBuyerTab('request');
        
        // Pre-fill message
        setTimeout(() => {
            const messageTextarea = document.getElementById('buyerMessage');
            if (messageTextarea && request.message) {
                messageTextarea.value = request.message;
            }
            
            // Set editing mode
            window.editingShowingRequestId = requestId;
            
            // Update button text
            const submitBtn = document.getElementById('submitRequestBtn');
            if (submitBtn) {
                submitBtn.textContent = 'Update Schedule';
            }
            
            // Show edit note
            const requestTab = document.getElementById('requestTab');
            if (requestTab) {
                const existingNote = requestTab.querySelector('.edit-note');
                if (existingNote) existingNote.remove();
                
                const editNote = document.createElement('div');
                editNote.className = 'edit-note';
                editNote.style.cssText = 'background: #FFF9E6; border: 2px solid #FFA500; border-radius: 12px; padding: 12px; margin-bottom: 16px; color: #B45309; font-weight: 600;';
                editNote.innerHTML = `
                    <i class="fas fa-info-circle"></i> 
                    Editing confirmed schedule<br>
                    <strong>Current: ${request.slot}</strong><br>
                    Select a new time and click "Update Schedule" to change your appointment.
                `;
                requestTab.insertBefore(editNote, requestTab.firstChild);
            }
        }, 300);
    }, 100);
}

// Buyer: Cancel confirmed showing immediately
async function requestCancellation(requestId) {
    if (!confirm('Are you sure you want to cancel this appointment?\n\nA cancellation notification will be sent to the seller.')) return;
    
    try {
        // Get request details before cancellation - use post_id if conversationId is not available
        const usePostId = !window.conversationId || window.conversationId === null;
        const allRequests = await loadShowingRequests(usePostId);
        const request = allRequests.find(r => r.id === requestId);
        
        if (!request) {
            alert('Request not found.');
            return;
        }
        
        // Cancel immediately without seller approval
        const updated = await updateShowingRequestStatus(requestId, 'cancelled');
        
        if (updated) {
            // Mark original message as cancelled if visible
            const messageEl = document.querySelector(`.system-message[data-request-id="${requestId}"]`);
            if (messageEl) {
                messageEl.classList.add('request-cancelled');
                messageEl.style.opacity = '0.6';
            }
            
            // Remove from displayed set so we can add cancellation notification
            if (displayedRequestIds && displayedRequestIds.delete) {
                displayedRequestIds.delete(requestId);
            }
            if (window.displayedRequestIds && window.displayedRequestIds.delete) {
                window.displayedRequestIds.delete(requestId);
            }
            
            // Create new cancellation notification message (only if messagesContainer exists)
            const messagesContainer = document.getElementById('messagesContainer');
            if (messagesContainer) {
                sendCancellationNotification(request, 'buyer');
            }
            
            alert('✓ Showing has been cancelled.\nNotification sent to seller.');
            
            // Wait a bit to ensure server has processed the cancellation
            await new Promise(resolve => setTimeout(resolve, 500));
            
            // Update displays
            await loadConfirmedShowings('buyer');
            await updateScheduleNotificationBadge();
            
            // Clear the duplicate booking flag since we just cancelled
            window.duplicateBookingDetected = false;
        } else {
            throw new Error('Failed to cancel');
        }
    } catch (error) {
        console.error('Failed to cancel showing:', error);
        alert('An error occurred while processing the cancellation.');
    }
}

// Seller: Propose reschedule for confirmed showing
async function sellerRequestReschedule(requestId) {
    if (!confirm('Would you like to propose a schedule change to the buyer?')) return;
    
    try {
        const updated = await updateShowingRequestStatus(requestId, 'pending');
        
        if (updated) {
            alert('✓ Reschedule proposal has been sent.\nThe buyer can now request a new time.');
            
            // Update displays
            await loadConfirmedShowings('seller');
            await updateScheduleNotificationBadge();
            await updatePinSection();
        } else {
            throw new Error('Failed to update');
        }
    } catch (error) {
        console.error('Failed to propose reschedule:', error);
        alert('An error occurred while proposing reschedule.');
    }
}

// Seller: Cancel confirmed showing
async function sellerCancelShowing(requestId) {
    if (!confirm('Are you sure you want to cancel this appointment?\n\nA notification will be sent to the buyer.')) return;
    
    try {
        // Get request details before cancellation
        const allRequests = await loadShowingRequests();
        const request = allRequests.find(r => r.id === requestId);
        
        if (!request) {
            alert('Request not found.');
            return;
        }
        
        const updated = await updateShowingRequestStatus(requestId, 'cancelled');
        
        if (updated) {
            // Mark original message as cancelled
            const messageEl = document.querySelector(`.system-message[data-request-id="${requestId}"]`);
            if (messageEl) {
                messageEl.classList.add('request-cancelled');
                messageEl.style.opacity = '0.6';
            }
            
            // Remove from displayed set so we can add cancellation notification
            if (displayedRequestIds && displayedRequestIds.delete) {
                displayedRequestIds.delete(requestId);
            }
            if (window.displayedRequestIds && window.displayedRequestIds.delete) {
                window.displayedRequestIds.delete(requestId);
            }
            
            // Create new cancellation notification message (only if messagesContainer exists)
            const messagesContainer = document.getElementById('messagesContainer');
            if (messagesContainer) {
                sendCancellationNotification(request, 'seller');
            }
            
            alert('✓ Appointment has been cancelled.');
            
            // Update displays
            await loadConfirmedShowings('seller');
            await updateScheduleNotificationBadge();
            await updatePinSection();
        } else {
            throw new Error('Failed to cancel');
        }
    } catch (error) {
        console.error('Failed to cancel showing:', error);
        alert('An error occurred while cancelling.');
    }
}

// Send cancellation notification as a new system message (chronologically inserted)
function sendCancellationNotification(request, cancelledBy) {
    const messagesContainer = document.getElementById('messagesContainer');
    if (!messagesContainer) return;
    
    // Ensure displayedCancellations is initialized
    if (!window.displayedCancellations) {
        window.displayedCancellations = new Set();
    }
    if (!displayedCancellations) {
        displayedCancellations = window.displayedCancellations;
    }
    
    // Generate unique ID for cancellation notification based on request ID only
    const cancellationId = `cancel-${request.id}`;
    
    // Check if already displayed using separate Set
    if (displayedCancellations.has(cancellationId)) {
        console.log(`Cancellation notification already displayed for request ${request.id}`);
        return;
    }
    
    // Double check in DOM
    const existing = messagesContainer.querySelector(`[data-cancellation-id="${cancellationId}"]`);
    if (existing) {
        console.log(`Cancellation notification already in DOM for request ${request.id}`);
        displayedCancellations.add(cancellationId);
        return;
    }
    
    console.log(`Creating cancellation notification for request ${request.id}, cancelled by: ${cancelledBy}`);
    
    // Use updated_at for cancellation timestamp (when it was cancelled)
    const cancellationTimestamp = request.updatedAt || request.createdAt || new Date().toISOString();
    
    const messageDiv = document.createElement('div');
    messageDiv.className = 'system-message cancellation-notification';
    messageDiv.dataset.cancellationId = cancellationId;
    messageDiv.dataset.originalRequestId = request.id;
    messageDiv.dataset.timestamp = cancellationTimestamp;
    messageDiv.innerHTML = `
        <div class="system-message-content">
            <div class="system-message-icon" style="background: #F3F4F6;">
                <i class="far fa-calendar-times" style="color: #6B7280;"></i>
            </div>
            <div class="system-message-body">
                <strong>
                    <i class="fas fa-calendar-times" style="color: #6B7280; margin-right: 6px;"></i>
                    Schedule has been cancelled
                </strong>
                <div class="request-slot" style="color: #6B7280;">
                    <i class="far fa-clock"></i> ${request.slot}
                </div>
                <div class="request-actions" data-request-id="${cancellationId}">
                    <div style="color: #6B7280; font-weight: 600;">
                        <i class="fas fa-ban"></i> Cancelled by ${cancelledBy === 'seller' ? 'Seller' : 'Buyer'}
                    </div>
                </div>
            </div>
        </div>
    `;
    
    // Insert in chronological order based on cancellation timestamp
    const requestTimestamp = new Date(cancellationTimestamp).getTime();
    const allMessages = messagesContainer.querySelectorAll('.message, .system-message');
    let inserted = false;
    
    for (let i = 0; i < allMessages.length; i++) {
        const msg = allMessages[i];
        let msgTimestamp;
        
        // Get timestamp from data attribute or time element
        if (msg.dataset.timestamp) {
            msgTimestamp = new Date(msg.dataset.timestamp).getTime();
        } else {
            const timeEl = msg.querySelector('.message-time');
            if (timeEl) {
                msgTimestamp = new Date(timeEl.getAttribute('data-timestamp')).getTime();
            }
        }
        
        // If we found a message that's newer than our cancellation, insert before it
        if (msgTimestamp && msgTimestamp > requestTimestamp) {
            messagesContainer.insertBefore(messageDiv, msg);
            inserted = true;
            console.log(`  Inserted before message with timestamp ${new Date(msgTimestamp).toISOString()}`);
            break;
        }
    }
    
    // If not inserted (it's the newest), append to end
    if (!inserted) {
        messagesContainer.appendChild(messageDiv);
        console.log(`  Appended to end (newest message)`);
        messagesContainer.scrollTop = messagesContainer.scrollHeight;
    }
    
    // Mark as displayed
    displayedCancellations.add(cancellationId);
    console.log(`✅ Cancellation notification displayed for request ${request.id} at ${cancellationTimestamp}`);
}

// Quick reschedule from sidebar (Buyer)
async function quickRescheduleShowing(requestId) {
    console.log('🔄 Quick reschedule showing:', requestId);
    
    // Get request details - use post_id if conversationId is not available
    const usePostId = !window.conversationId || window.conversationId === null;
    const allRequests = await loadShowingRequests(usePostId);
    const request = allRequests.find(r => r.id === requestId);
    
    if (!request) {
        alert('Request not found.');
        return;
    }
    
    // Open buyer schedule modal in edit mode
    await openBuyerSchedule();
    
    // Switch to request tab
    switchBuyerTab('request');
    
    // Pre-fill message
    setTimeout(() => {
        const messageTextarea = document.getElementById('buyerMessage');
        if (messageTextarea && request.message) {
            messageTextarea.value = request.message;
        }
        
        // Set editing mode
        window.editingShowingRequestId = requestId;
        
        // Update button text
        const submitBtn = document.getElementById('submitRequestBtn');
        if (submitBtn) {
            submitBtn.textContent = 'Update Schedule';
        }
        
        // Show edit note
        const requestTab = document.getElementById('requestTab');
        if (requestTab) {
            const existingNote = requestTab.querySelector('.edit-note');
            if (existingNote) existingNote.remove();
            
            const editNote = document.createElement('div');
            editNote.className = 'edit-note';
            editNote.style.cssText = 'background: #FFF9E6; border: 2px solid #FFA500; border-radius: 12px; padding: 12px; margin-bottom: 16px; color: #B45309; font-weight: 600;';
            editNote.innerHTML = `
                <i class="fas fa-info-circle"></i> 
                Editing schedule<br>
                <strong>${request.slot}</strong><br>
                Select a new time and click "Update Schedule".
            `;
            requestTab.insertBefore(editNote, requestTab.firstChild);
        }
    }, 300);
}

// Quick cancel from sidebar (Buyer)
async function quickCancelShowing(requestId) {
    console.log('❌ Quick cancel showing:', requestId);
    
    if (!confirm('Are you sure you want to cancel this schedule?\n\nA cancellation notification will be sent to the seller.')) return;
    
    try {
        // Ensure displayedRequestIds is initialized
        if (!window.displayedRequestIds) {
            window.displayedRequestIds = new Set();
        }
        if (!displayedRequestIds) {
            displayedRequestIds = window.displayedRequestIds;
        }
        
        // Get request details before cancellation - use post_id if conversationId is not available
        const usePostId = !window.conversationId || window.conversationId === null;
        const allRequests = await loadShowingRequests(usePostId);
        const request = allRequests.find(r => r.id === requestId);
        
        if (!request) {
            alert('Request not found.');
            return;
        }
        
        // Cancel the request
        const updated = await updateShowingRequestStatus(requestId, 'cancelled');
        
        if (updated) {
            // Mark original message as cancelled if visible
            const messageEl = document.querySelector(`.system-message[data-request-id="${requestId}"]`);
            if (messageEl) {
                messageEl.classList.add('request-cancelled');
                messageEl.style.opacity = '0.6';
            }
            
            // Remove from displayed set so we can add cancellation notification
            if (displayedRequestIds && displayedRequestIds.delete) {
                displayedRequestIds.delete(requestId);
            }
            if (window.displayedRequestIds && window.displayedRequestIds.delete) {
                window.displayedRequestIds.delete(requestId);
            }
            
            // Create new cancellation notification message (only if messagesContainer exists)
            const messagesContainer = document.getElementById('messagesContainer');
            if (messagesContainer) {
                sendCancellationNotification(request, 'buyer');
            }
            
            alert('✓ Schedule has been cancelled.');
            
            // Wait a bit to ensure server has processed the cancellation
            await new Promise(resolve => setTimeout(resolve, 500));
            
            // Refresh the confirmed showings list instead of reloading page
            await loadConfirmedShowings('buyer');
            
            // Clear the duplicate booking flag since we just cancelled
            window.duplicateBookingDetected = false;
        } else {
            throw new Error('Failed to cancel');
        }
    } catch (error) {
        console.error('Failed to cancel showing:', error);
        alert('An error occurred while cancelling.');
    }
}

// Close modals on Escape key
document.addEventListener('keydown', function(e) {
    if (e.key === 'Escape') {
        closeSellerSchedule();
        closeBuyerSchedule();
        closeOffersModal();
    }
});

/* ========================================
   OFFERS MANAGEMENT (SELLER)
   ======================================== */

// Open Offers Modal
async function openOffersModal() {
    const modal = document.getElementById('offersModal');
    if (!modal) return;
    
    modal.style.display = 'flex';
    document.body.style.overflow = 'hidden';
    
    // Load pending offers by default
    await loadOffers('pending');
    await loadOffers('all');
}

// Close Offers Modal
function closeOffersModal() {
    const modal = document.getElementById('offersModal');
    if (!modal) return;
    
    modal.style.display = 'none';
    document.body.style.overflow = 'auto';
}

// Switch Offers Tab
function switchOffersTab(tab) {
    // Update tabs
    const tabs = document.querySelectorAll('#offersModal .schedule-tab');
    tabs.forEach(t => t.classList.remove('active'));
    event.target.closest('.schedule-tab').classList.add('active');
    
    // Show corresponding content
    const pendingTab = document.getElementById('pendingOffersTab');
    const allTab = document.getElementById('allOffersTab');
    
    if (tab === 'pending') {
        pendingTab.style.display = 'block';
        allTab.style.display = 'none';
    } else {
        pendingTab.style.display = 'none';
        allTab.style.display = 'block';
    }
}

// Load Offers from API
async function loadOffers(status = 'pending') {
    try {
        const response = await fetch(`../offer/offers_api.php?action=fetch&post_id=${window.postId}&status=${status}`);
        const data = await response.json();
        
        if (!data.success) {
            console.error('Failed to load offers:', data.error);
            return;
        }
        
        const offers = data.offers || [];
        
        // Update badges
        if (status === 'pending') {
            const pendingBadge = document.getElementById('pendingOffersBadge');
            const viewOffersBadge = document.querySelector('#viewOffersBtn .offer-badge');
            if (pendingBadge) pendingBadge.textContent = offers.length;
            if (viewOffersBadge) {
                if (offers.length > 0) {
                    viewOffersBadge.textContent = offers.length;
                    viewOffersBadge.style.display = 'flex';
                } else {
                    viewOffersBadge.style.display = 'none';
                }
            }
        } else {
            const allBadge = document.getElementById('allOffersBadge');
            if (allBadge) allBadge.textContent = offers.length;
        }
        
        // Render offers
        const listId = status === 'pending' ? 'pendingOffersList' : 'allOffersList';
        const container = document.getElementById(listId);
        
        if (!container) return;
        
        const emptyState = container.querySelector('.empty-state');
        const existingItems = container.querySelectorAll('.offer-item');
        
        if (offers.length === 0) {
            if (emptyState) emptyState.style.display = 'block';
            existingItems.forEach(item => item.remove());
            return;
        }
        
        if (emptyState) emptyState.style.display = 'none';
        existingItems.forEach(item => item.remove());
        
        // Render each offer
        offers.forEach(offer => {
            const offerEl = createOfferElement(offer);
            container.appendChild(offerEl);
        });
        
    } catch (error) {
        console.error('Error loading offers:', error);
    }
}

// Create Offer Element
function createOfferElement(offer) {
    const div = document.createElement('div');
    div.className = `offer-item status-${offer.offer_status}`;
    
    const createdDate = new Date(offer.created_at);
    const timeAgo = getTimeAgo(createdDate);
    
    let statusBadge = '';
    switch (offer.offer_status) {
        case 'pending':
            statusBadge = '<span class="offer-status-badge pending"><i class="far fa-clock"></i> Pending</span>';
            break;
        case 'accepted':
            statusBadge = '<span class="offer-status-badge accepted"><i class="fas fa-check-circle"></i> Accepted</span>';
            break;
        case 'rejected':
            statusBadge = '<span class="offer-status-badge rejected"><i class="fas fa-times-circle"></i> Rejected</span>';
            break;
        case 'countered':
            statusBadge = '<span class="offer-status-badge countered"><i class="fas fa-exchange-alt"></i> Countered</span>';
            break;
        case 'withdrawn':
            statusBadge = '<span class="offer-status-badge withdrawn"><i class="fas fa-ban"></i> Withdrawn</span>';
            break;
    }
    
    let actionButtons = '';
    if (offer.offer_status === 'pending') {
        actionButtons = `
            <div class="offer-actions">
                <button class="btn-offer-action reject" onclick="rejectOffer(${offer.offer_id})">
                    <i class="fas fa-times"></i> Reject
                </button>
                <button class="btn-offer-action counter" onclick="counterOffer(${offer.offer_id}, ${offer.offer_amount})">
                    <i class="fas fa-exchange-alt"></i> Counter
                </button>
                <button class="btn-offer-action accept" onclick="acceptOffer(${offer.offer_id})">
                    <i class="fas fa-check"></i> Accept
                </button>
            </div>
        `;
    }
    
    const avatarHtml = offer.buyer_profile_image 
        ? `<div class="avatar-sm"><img src="${offer.buyer_profile_image}" alt="${offer.buyer_name}"></div>`
        : `<div class="avatar-sm">${offer.buyer_name.substring(0, 2).toUpperCase()}</div>`;
    
    // Format offer details
    const depositAmount = offer.deposit ? `C$${Number(offer.deposit).toLocaleString()}` : 'Not specified';
    const closingDate = offer.closing_date || 'TBD';
    const expiryDate = offer.expiry_date ? new Date(offer.expiry_date).toLocaleDateString() : 'TBD';
    
    div.innerHTML = `
        <div class="offer-header">
            <div class="offer-buyer-info">
                ${avatarHtml}
                <div>
                    <strong>${offer.buyer_name}</strong>
                    <div class="offer-meta">${timeAgo}</div>
                </div>
            </div>
            ${statusBadge}
        </div>
        <div class="offer-details">
            <div class="offer-detail">
                <div class="offer-detail-label">Offer Amount</div>
                <div class="offer-detail-value">C$${Number(offer.offer_amount).toLocaleString()}</div>
            </div>
            <div class="offer-detail">
                <div class="offer-detail-label">Deposit</div>
                <div class="offer-detail-value">${depositAmount}</div>
            </div>
            <div class="offer-detail">
                <div class="offer-detail-label">Closing Date</div>
                <div class="offer-detail-value">${closingDate}</div>
            </div>
            <div class="offer-detail">
                <div class="offer-detail-label">Expires</div>
                <div class="offer-detail-value">${expiryDate}</div>
            </div>
        </div>
        ${offer.counter_amount ? `
            <div class="counter-offer-notice">
                <i class="fas fa-exchange-alt"></i>
                <span>Counter Offer: C$${Number(offer.counter_amount).toLocaleString()}</span>
            </div>
        ` : ''}
        ${actionButtons}
        <div class="offer-footer">
            <a href="../offer/offer_file.php?offer_id=${offer.offer_id}" class="btn-view-full" target="_blank">
                <i class="fas fa-file-contract"></i> View Full Document
            </a>
        </div>
    `;
    
    return div;
}

// Accept Offer
async function acceptOffer(offerId) {
    if (!confirm('Accept this offer? All other pending offers will be automatically rejected.')) return;
    
    try {
        const response = await fetch('../offer/offers_api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'accept',
                offer_id: offerId
            })
        });
        
        const data = await response.json();
        
        if (data.success) {
            alert('✓ Offer accepted successfully!');
            await loadOffers('pending');
            await loadOffers('all');
        } else {
            alert('Failed to accept offer: ' + data.error);
        }
    } catch (error) {
        console.error('Error accepting offer:', error);
        alert('An error occurred while accepting the offer.');
    }
}

// Reject Offer
async function rejectOffer(offerId) {
    if (!confirm('Reject this offer?')) return;
    
    try {
        const response = await fetch('../offer/offers_api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'reject',
                offer_id: offerId
            })
        });
        
        const data = await response.json();
        
        if (data.success) {
            alert('✓ Offer rejected.');
            await loadOffers('pending');
            await loadOffers('all');
        } else {
            alert('Failed to reject offer: ' + data.error);
        }
    } catch (error) {
        console.error('Error rejecting offer:', error);
        alert('An error occurred while rejecting the offer.');
    }
}

// Counter Offer
async function counterOffer(offerId, originalAmount) {
    const counterAmount = prompt(`Counter offer amount?\n\nOriginal offer: C$${Number(originalAmount).toLocaleString()}`, originalAmount);
    
    if (!counterAmount || counterAmount <= 0) return;
    
    try {
        const response = await fetch('../offer/offers_api.php', {
            method: 'POST',
            headers: { 'Content-Type': 'application/json' },
            body: JSON.stringify({
                action: 'counter',
                offer_id: offerId,
                counter_amount: parseFloat(counterAmount)
            })
        });
        
        const data = await response.json();
        
        if (data.success) {
            alert('✓ Counter offer sent!');
            await loadOffers('pending');
            await loadOffers('all');
        } else {
            alert('Failed to send counter offer: ' + data.error);
        }
    } catch (error) {
        console.error('Error sending counter offer:', error);
        alert('An error occurred while sending the counter offer.');
    }
}

// Helper: Get time ago
function getTimeAgo(date) {
    const now = new Date();
    const diff = now - date;
    const minutes = Math.floor(diff / 60000);
    const hours = Math.floor(minutes / 60);
    const days = Math.floor(hours / 24);
    
    if (minutes < 1) return 'Just now';
    if (minutes < 60) return `${minutes} minute${minutes > 1 ? 's' : ''} ago`;
    if (hours < 24) return `${hours} hour${hours > 1 ? 's' : ''} ago`;
    return `${days} day${days > 1 ? 's' : ''} ago`;
}



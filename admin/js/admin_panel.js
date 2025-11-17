/**
 * Admin Panel JavaScript
 * Handles search, filtering, confirmation dialogs, and interaction functionality
 */

document.addEventListener('DOMContentLoaded', function() {
    // Initialize all functionality when DOM is loaded
    
    // Search functionality
    initializeSearch();
    
    // Status filtering
    initializeFilters();
    
    // Confirmation dialogs
    initializeConfirmationDialogs();
    
    // Dropdown functionality
    initializeDropdowns();
    
    // Table interactions
    initializeTableFeatures();
    
    // Auto-refresh functionality
    initializeAutoRefresh();
});

/**
 * Search functionality for posts and users
 */
function initializeSearch() {
    const postSearch = document.getElementById('postSearch');
    const userSearch = document.getElementById('userSearch');
    
    if (postSearch) {
        postSearch.addEventListener('input', function() {
            filterTable('postsTable', this.value.toLowerCase());
        });
    }
    
    if (userSearch) {
        userSearch.addEventListener('input', function() {
            filterTable('usersTable', this.value.toLowerCase());
        });
    }
}

/**
 * Filter functionality for status dropdowns
 */
function initializeFilters() {
    const statusFilter = document.getElementById('statusFilter');
    const userStatusFilter = document.getElementById('userStatusFilter');
    
    if (statusFilter) {
        statusFilter.addEventListener('change', function() {
            filterPostsByStatus(this.value);
        });
    }
    
    if (userStatusFilter) {
        userStatusFilter.addEventListener('change', function() {
            filterUsersByStatus(this.value);
        });
    }
}

/**
 * Generic table filtering function
 */
function filterTable(tableId, searchTerm) {
    const table = document.getElementById(tableId);
    if (!table) return;
    
    const rows = table.getElementsByTagName('tr');
    
    for (let i = 1; i < rows.length; i++) {
        const row = rows[i];
        const text = row.textContent.toLowerCase();
        
        if (text.includes(searchTerm)) {
            row.style.display = '';
            row.classList.remove('filtered-out');
        } else {
            row.style.display = 'none';
            row.classList.add('filtered-out');
        }
    }
    
    // Update visible count
    updateVisibleCount(tableId);
}

/**
 * Filter posts by status
 */
function filterPostsByStatus(status) {
    const table = document.getElementById('postsTable');
    if (!table) return;
    
    const rows = table.getElementsByTagName('tr');
    
    for (let i = 1; i < rows.length; i++) {
        const row = rows[i];
        if (row.classList.contains('filtered-out')) continue;
        
        const statusCell = row.cells[5]; // Status column
        if (!statusCell) continue;
        
        const statusText = statusCell.textContent.toLowerCase().trim();
        
        if (!status || statusText.includes(status.toLowerCase())) {
            row.style.display = '';
        } else {
            row.style.display = 'none';
        }
    }
    
    updateVisibleCount('postsTable');
}

// Correct the `statusText.includes` logic — not possible for `statusText.includes` due to server-rendering of status text, so use `row.querySelector('.status-active') ? 'active' : row.querySelector('.status-pending') ? 'pending' : 'sold'` to derive status client-side

/**
 * Filter users by status
 */
function filterUsersByStatus(status) {
    const table = document.getElementById('usersTable');
    if (!table) return;
    
    const rows = table.getElementsByTagName('tr');
    
    for (let i = 1; i < rows.length; i++) {
        const row = rows[i];
        if (row.classList.contains('filtered-out')) continue;
        
        const statusCell = row.cells[3]; // Status column
        if (!statusCell) continue;
        
        const statusElements = {
            active: statusCell.querySelector('.status-active'),
            blocked: statusCell.querySelector('.status-blocked')
        };
        
        const isActive = !!statusElements.active;
        const isBlocked = !!statusElements.blocked;
        
        let shouldShow = false;
        
        if (!status) {
            shouldShow = true;
        } else if (status === 'active' && isActive) {
            shouldShow = true;
        } else if (status === 'blocked' && isBlocked) {
            shouldShow = true;
        }
        
        row.style.display = shouldShow ? '' : 'none';
    }
    
    updateVisibleCount('usersTable');
}

/**
 * Update visible count display
 */
function updateVisibleCount(tableId) {
    const table = document.getElementById(tableId);
    if (!table) return;
    
    const rows = Array.from(table.querySelectorAll('tbody tr'));
    const visibleRows = rows.filter(row => row.style.display !== 'none');
    
    // Update count in the table header or create a new counter
    let counterElement = document.getElementById(tableId + '-counter');
    if (!counterElement) {
        counterElement = document.createElement('div');
        counterElement.id = tableId + '-counter';
        counterElement.className = 'table-counter';
        counterElement.style.cssText = 'padding: 1rem; background: #f8fafc; border-radius: 6px; margin-bottom: 1rem; font-size: 0.875rem; color: #64748b;';
        
        const tableContainer = table.parentNode;
        tableContainer.insertBefore(counterElement, table);
    }
    
    const totalRows = rows.length;
    counterElement.textContent = `Showing ${visibleRows.length} of ${totalRows} entries`;
}

/**
 * Initialize confirmation dialogs
 */
function initializeConfirmationDialogs() {
    let pendingAction = null;
    let pendingUrl = null;
    
    // Confirm action function
    window.confirmAction = function(action, url = null) {
        pendingAction = action;
        pendingUrl = url;
        
        const message = `Are you sure you want to ${action}? This action cannot be undone.`;
        
        document.getElementById('confirmMessage').textContent = message;
        document.getElementById('confirmDialog').style.display = 'block';
        
        // Prevent default action
        event.preventDefault();
        return false;
    };
    
    // Dialog buttons
    document.getElementById('cancelBtn').addEventListener('click', function() {
        document.getElementById('confirmDialog').style.display = 'none';
        pendingAction = null;
        pendingUrl = null;
    });
    
    document.getElementById('confirmBtn').addEventListener('click', function() {
        if (pendingAction && pendingUrl) {
            window.location.href = pendingUrl;
        } else if (pendingAction) {
            // Extract URL from the link that was clicked
            const originalEvent = window.event;
            if (originalEvent && originalEvent.target) {
                const link = originalEvent.target.closest('a');
                if (link && link.href) {
                    window.location.href = link.href;
                }
            }
        }
    });
    
    // Add onclick handlers to action buttons
    document.addEventListener('click', function(event) {
        const actionButton = event.target.closest('.btn-action');
        if (actionButton && actionButton.href && actionButton.onclick === null) {
            const actionText = extractActionText(actionButton.textContent);
            actionButton.setAttribute('onclick', `return confirmAction('${actionText}', '${actionButton.href}')`);
            event.preventDefault();
        }
    });
}

/**
 * Extract action text from button
 */
function extractActionText(buttonText) {
    const text = buttonText.toLowerCase().trim();
    
    if (text.includes('approve')) return 'approve post';
    if (text.includes('disapprove')) return 'disapprove post';
    if (text.includes('delete')) return 'delete post';
    if (text.includes('block')) return 'block user';
    if (text.includes('unblock')) return 'unblock user';
    if (text.includes('delete user')) return 'delete user and all their posts';
    
    return text;
}

/**
 * Initialize dropdown functionality
 */
function initializeDropdowns() {
    // Toggle dropdown function
    window.toggleDropdown = function() {
        const dropdown = document.getElementById('userDropdown');
        if (!dropdown) return;
        
        if (dropdown.style.display === 'block') {
            dropdown.style.display = 'none';
        } else {
            dropdown.style.display = 'block';
        }
    };
    
    // Close dropdown when clicking outside
    document.addEventListener('click', function(event) {
        const dropdown = document.getElementById('userDropdown');
        const userInfo = document.querySelector('.user-info');
        
        if (userInfo && !userInfo.contains(event.target) && dropdown && !dropdown.contains(event.target)) {
            dropdown.style.display = 'none';
        }
    });
    
    // Close dropdown on escape key
    document.addEventListener('keydown', function(event) {
        if (event.key === 'Escape') {
            const dropdown = document.getElementById('userDropdown');
            if (dropdown && dropdown.style.display === 'block') {
                dropdown.style.display = 'none';
            }
            
            const confirmDialog = document.getElementById('confirmDialog');
            if (confirmDialog && confirmDialog.style.display === 'block') {
                confirmDialog.style.display = 'none';
            }
        }
    });
}

/**
 * Initialize table features like sorting and pagination
 */
function initializeTableFeatures() {
    // Add loading state to action buttons
    document.addEventListener('click', function(event) {
        const actionButton = event.target.closest('.btn-action');
        if (actionButton && actionButton.href && actionButton.href.includes('?')) {
            // Add loading state
            const originalText = actionButton.innerHTML;
            actionButton.innerHTML = '<span class="spinner"></span>';
            actionButton.disabled = true;
            
            // Reset after 3 seconds if no navigation occurs
            setTimeout(() => {
                actionButton.innerHTML = originalText;
                actionButton.disabled = false;
            }, 3000);
        }
    });
    
    // Add hover effects to table rows
    const tables = document.querySelectorAll('.data-table tbody tr');
    tables.forEach(row => {
        row.addEventListener('mouseenter', function() {
            this.style.backgroundColor = '#f9fafb';
        });
        
        row.addEventListener('mouseleave', function() {
            this.style.backgroundColor = '';
        });
    });
}

/**
 * Initialize auto-refresh functionality for real-time updates
 */
function initializeAutoRefresh() {
    // Auto-refresh every 5 minutes
    setInterval(function() {
        // Only refresh if no user interaction in the last 30 seconds
        const lastInteraction = parseInt(localStorage.getItem('lastInteraction') || '0');
        if (Date.now() - lastInteraction > 30000) {
            // Show refresh indicator
            showRefreshIndicator();
            
            // Reload page
            setTimeout(() => {
                window.location.reload();
            }, 1000);
        }
    }, 300000); // 5 minutes
    
    // Track user interactions
    ['click', 'keydown', 'scroll'].forEach(eventType => {
        document.addEventListener(eventType, function() {
            localStorage.setItem('lastInteraction', Date.now());
        });
    });
}

/**
 * Show refresh indicator
 */
function showRefreshIndicator() {
    const indicator = document.createElement('div');
    indicator.id = 'refresh-indicator';
    indicator.innerHTML = 'Updating data...';
    indicator.style.cssText = `
        position: fixed;
        top: 20px;
        right: 20px;
        background: #1e40af;
        color: white;
        padding: 1rem 1.5rem;
        border-radius: 8px;
        z-index: 10000;
        box-shadow: 0 4px 12px rgba(0, 0, 0, 0.15);
        display: flex;
        align-items: center;
        gap: 0.5rem;
    `;
    
    document.body.appendChild(indicator);
    
    setTimeout(() => {
        if (indicator.parentNode) {
            indicator.parentNode.removeChild(indicator);
        }
    }, 3000);
}

/**
 * Export data functionality
 */
function exportTableData(tableId, format = 'csv') {
    const table = document.getElementById(tableId);
    if (!table) return;
    
    const rows = Array.from(table.querySelectorAll('tr:not(:first-child):not([style*="display: none"])'));
    
    let data = '';
    
    if (format === 'csv') {
        rows.forEach(row => {
            const cells = Array.from(row.cells).slice(0, -1); // Exclude actions column
            const rowData = cells.map(cell => `"${cell.textContent.trim()}"`);
            data += rowData.join(',') + '\n';
        });
        
        // Add headers
        const headers = Array.from(table.querySelectorAll('th')).slice(0, -1);
        const headerRow = headers.map(header => `"${header.textContent.trim()}"`).join(',') + '\n';
        data = headerRow + data;
        
        downloadCSV(data, `${tableId}-export.csv`);
    }
}

/**
 * Download CSV file
 */
function downloadCSV(data, filename) {
    const blob = new Blob([data], { type: 'text/csv;charset=utf-8;' });
    const link = document.createElement('a');
    
    if (link.download !== undefined) {
        const url = URL.createObjectURL(blob);
        link.setAttribute('href', url);
        link.setAttribute('download', filename);
        link.style.visibility = 'hidden';
        document.body.appendChild(link);
        link.click();
        document.body.removeChild(link);
    }
}

/**
 * Utility function to format numbers
 */
function formatNumber(num) {
    return new Intl.NumberFormat().format(num);
}

/**
 * Utility function to format dates
 */
function formatDate(dateString) {
    return new Date(dateString).toLocaleDateString('en-US', {
        year: 'numeric',
        month: 'short',
        day: 'numeric'
    });
}

/**
 * Initialize keyboard shortcuts
 */
document.addEventListener('keydown', function(event) {
    // Ctrl+F or Cmd+F to focus search
    if ((event.ctrlKey || event.metaKey) && event.key === 'f') {
        const activeTab = document.querySelector('.admin-nav a.active');
        if (activeTab) {
            const href = activeTab.getAttribute('href');
            if (href.includes('posts')) {
                const searchInput = document.getElementById('postSearch');
                if (searchInput) {
                    searchInput.focus();
                    searchInput.select();
                    event.preventDefault();
                }
            } else if (href.includes('users')) {
                const searchInput = document.getElementById('userSearch');
                if (searchInput) {
                    searchInput.focus();
                    searchInput.select();
                    event.preventDefault();
                }
            }
        }
    }
    
    // Ctrl+1 or Cmd+1 to go to posts tab
    if ((event.ctrlKey || event.metaKey) && event.key === '1') {
        window.location.href = '?tab=posts';
        event.preventDefault();
    }
    
    // Ctrl+2 or Cmd+2 to go to users tab
    if ((event.ctrlKey || event.metaKey) && event.key === '2') {
        window.location.href = '?tab=users';
        event.preventDefault();
    }
});

// Console message for developers
console.log('%cAdmin Panel Loaded', 'color: #1e40af; font-weight: bold; font-size: 14px;');
console.log('%cKeyboard Shortcuts:', 'color: #6b7280; font-weight: bold;');
console.log('%c• Ctrl+F: Focus search', 'color: #6b7280;');
console.log('%c• Ctrl+1: Posts tab', 'color: #6b7280;');
console.log('%c• Ctrl+2: Users tab', 'color: #6b7280;');
console.log('%c• Escape: Close dialogs', 'color: #6b7280;');

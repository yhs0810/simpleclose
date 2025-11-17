/**
 * ListLeap - Preview & Publish JavaScript
 * Final review and publish logic
 */

document.addEventListener('DOMContentLoaded', () => {
    const publishBtn = document.getElementById('publishBtn');
    const agreeCheckbox = document.getElementById('agreeTerms');
    
    // Initially disable publish button
    updatePublishButton();
    
    // Listen to agreement checkbox
    agreeCheckbox.addEventListener('change', updatePublishButton);
    
    // Publish button click
    publishBtn.addEventListener('click', handlePublish);
});

/**
 * Update publish button state based on agreement
 */
function updatePublishButton() {
    const publishBtn = document.getElementById('publishBtn');
    const agreeCheckbox = document.getElementById('agreeTerms');
    
    if (agreeCheckbox.checked) {
        publishBtn.disabled = false;
    } else {
        publishBtn.disabled = true;
    }
}

/**
 * Handle publish action
 */
async function handlePublish() {
    const agreeCheckbox = document.getElementById('agreeTerms');
    
    if (!agreeCheckbox.checked) {
        alert('Please agree to the terms and conditions.');
        return;
    }
    
    // Confirm publication
    if (!confirm('Are you sure you want to publish this listing? Once published, it will be publicly visible.')) {
        return;
    }
    
    // Show loading state
    const publishBtn = document.getElementById('publishBtn');
    const originalText = publishBtn.textContent;
    publishBtn.textContent = 'Publishing...';
    publishBtn.disabled = true;
    
    // Update detached data before publishing if updateDetachedData function exists
    // This ensures any last-minute changes to exterior/roof/heating are saved
    if (typeof window.updateDetachedData === 'function') {
        console.log('🔄 Calling updateDetachedData before publishing');
        window.updateDetachedData();
    }
    
    // Save any pending changes before publishing
    // Check if we're on a page with the step1 form and save it
    const step1Form = document.getElementById('step1Form');
    if (step1Form && typeof window.saveDraft === 'function') {
        console.log('💾 Saving draft before publishing');
        try {
            await window.saveDraft(false);
        } catch (error) {
            console.warn('⚠️ Error saving draft before publish:', error);
        }
    }
    
    try {
        const response = await fetch('/seller_panel/listing/api/publish.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json'
            },
            body: JSON.stringify({
                post_id: postId
            })
        });
        
        const result = await response.json();
        
        if (result.success) {
            // Show success modal
            showSuccessModal();
            
            // Redirect after 2 seconds
            setTimeout(() => {
                window.location.href = '/seller_panel/my_lists.php?published=1';
            }, 2000);
        } else {
            alert('An error occurred while publishing: ' + (result.message || 'Unknown error'));
            publishBtn.textContent = originalText;
            publishBtn.disabled = false;
        }
    } catch (error) {
        console.error('Publish error:', error);
        alert('An error occurred while publishing. Please try again.');
        publishBtn.textContent = originalText;
        publishBtn.disabled = false;
    }
}

/**
 * Show success modal
 */
function showSuccessModal() {
    // Create modal if it doesn't exist
    let modal = document.querySelector('.success-modal');
    
    if (!modal) {
        modal = document.createElement('div');
        modal.className = 'success-modal';
        modal.innerHTML = `
            <div class="success-modal-content">
                <div class="success-icon">🎉</div>
                <h2>Listing Published Successfully!</h2>
                <p>Your listing is now visible to potential buyers.</p>
                <div style="font-size: 32px; margin-top: 16px;">✓</div>
            </div>
        `;
        document.body.appendChild(modal);
    }
    
    // Show modal
    setTimeout(() => {
        modal.classList.add('show');
    }, 10);
}

/**
 * Scroll to section for editing
 */
function scrollToSection(sectionId) {
    const section = document.getElementById(sectionId);
    if (section) {
        section.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
}




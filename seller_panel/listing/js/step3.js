/**
 * ListLeap - Step 3 JavaScript
 * Pricing Logic
 */

document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('step3Form');
    const priceInput = document.getElementById('priceInput');
    const saveExitBtn = document.getElementById('saveExitBtn');
    
    // Add number formatting on input
    if (priceInput) {
        priceInput.addEventListener('input', formatPriceInput);
    }
    
    // Form submission
    form.addEventListener('submit', handleFormSubmit);
    
    // Save & Exit
    saveExitBtn.addEventListener('click', () => {
        saveDraft(true);
    });
});

/**
 * Format price input (add commas for readability)
 */
function formatPriceInput(e) {
    const input = e.target;
    let value = input.value.replace(/,/g, '');
    
    // Remove non-numeric characters
    value = value.replace(/[^\d]/g, '');
    
    if (value) {
        input.value = value;
    }
}

/**
 * Handle form submission
 */
async function handleFormSubmit(e) {
    e.preventDefault();
    
    const price = parseFloat(document.getElementById('priceInput').value);
    
    // Validate price
    if (isNaN(price) || price < 10000) {
        alert('Minimum price is CA$10,000.');
        return;
    }
    
    // Show loading state
    const nextBtn = document.getElementById('nextBtn');
    const originalText = nextBtn.textContent;
    nextBtn.textContent = 'Saving...';
    nextBtn.disabled = true;
    
    try {
        const formData = new FormData(e.target);
        
        const response = await fetch('/seller_panel/listing/api/save_step3.php', {
            method: 'POST',
            body: formData
        });
        
        const result = await response.json();
        
        if (result.success) {
            // Redirect to step 5 (step4 moved to after step5)
            window.location.href = '/seller_panel/listing/step4.php?draft_id=' + (formData.get('post_id') || '');
        } else {
            alert('Error saving data: ' + (result.message || 'Unknown error'));
            nextBtn.textContent = originalText;
            nextBtn.disabled = false;
        }
    } catch (error) {
        console.error('Form submission error:', error);
        alert('Error saving data. Please try again.');
        nextBtn.textContent = originalText;
        nextBtn.disabled = false;
    }
}

/**
 * Save draft
 */
async function saveDraft(redirect = false) {
    const form = document.getElementById('step3Form');
    const formData = new FormData(form);
    formData.append('is_draft', '1');
    
    try {
        const response = await fetch('/seller_panel/listing/api/save_step3.php', {
            method: 'POST',
            body: formData
        });
        
        const result = await response.json();
        
        if (result.success && redirect) {
            window.location.href = '/seller_panel/my_lists.php';
        }
    } catch (error) {
        console.error('Draft save error:', error);
    }
}


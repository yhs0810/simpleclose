/**
 * ListLeap - Step 5 JavaScript
 * 3 Card Plan Selection + Add-ons
 */

document.addEventListener('DOMContentLoaded', function() {
    console.log('✅ Step 5 JavaScript loaded');
    
    const form = document.getElementById('step5Form');
    const planCards = document.querySelectorAll('.plan-card-three');
    const radioButtons = document.querySelectorAll('input[name="plan_type"]');
    const saveExitBtn = document.getElementById('saveExitBtn');
    const addonsSection = document.getElementById('addonsSection');
    const addonCards = document.querySelectorAll('.addon-card');
        
    // Addon prices mapping
    const addonPrices = {};
    addonCards.forEach(card => {
        const code = card.dataset.addon;
        const priceText = card.querySelector('.addon-price .price').textContent;
        const price = parseFloat(priceText.replace('C$', '').replace(',', ''));
        addonPrices[code] = price;
    });
    
    // Plan prices mapping
    const planPrices = {
        'upfront': 2499,
        'completion': 0,
        'flexi': 0
    };
    
    // Update card selection UI
    function updateCardSelection() {
        planCards.forEach(card => {
            const radio = card.querySelector('input[type="radio"]');
            const button = card.querySelector('.plan-select-button');
            const planType = radio ? radio.value : '';
            
            if (radio && radio.checked) {
                card.classList.add('selected');
                if (button) {
                    button.textContent = 'Selected';
                }
            } else {
                card.classList.remove('selected');
                if (button) {
                    // Set button text based on plan type
                    if (planType === 'completion') {
                        button.textContent = 'Start for Free';
                    } else {
                        button.textContent = 'Get Started';
                    }
                }
            }
        });
        
        // Update addons availability based on selected plan
        updateAddonsAvailability();
            }
            
    // Show/hide and enable/disable addons based on selected plan
    function updateAddonsAvailability() {
        const selectedPlan = document.querySelector('input[name="plan_type"]:checked');
        if (!selectedPlan) {
            addonsSection.style.display = 'none';
            return;
        }
        
        const planType = selectedPlan.value;
        
        // Show addons section only for flexi and completion plans
        if (planType === 'upfront') {
            addonsSection.style.display = 'none';
        } else {
            addonsSection.style.display = 'block';
        
            // Enable/disable addons based on applicable plans
            addonCards.forEach(card => {
                const applicablePlans = JSON.parse(card.dataset.plans || '[]');
                
                if (applicablePlans.includes(planType)) {
                    card.classList.remove('disabled');
                    const checkbox = card.querySelector('input[type="checkbox"]');
                    if (checkbox) {
                        checkbox.disabled = false;
                    }
                } else {
                    card.classList.add('disabled');
                    const checkbox = card.querySelector('input[type="checkbox"]');
                    if (checkbox) {
                        checkbox.disabled = true;
                        checkbox.checked = false;
            }
            }
        });
        }
        
        updateAddonsTotal();
        updateTotalPrice();
    }
    
    // Calculate and update addons total
    function updateAddonsTotal() {
        let total = 0;
        
        document.querySelectorAll('.addon-card input[type="checkbox"]:checked').forEach(checkbox => {
            const addonCode = checkbox.value;
            const price = addonPrices[addonCode] || 0;
            total += price;
        });
        
        const totalPriceEl = document.getElementById('totalAddonsPrice');
        if (totalPriceEl) {
            totalPriceEl.textContent = 'C$' + total.toLocaleString('en-CA', {
                minimumFractionDigits: 0,
                maximumFractionDigits: 0
            });
        }
    }
    
    // Calculate and update total price (plan + addons)
    function updateTotalPrice() {
        const selectedPlan = document.querySelector('input[name="plan_type"]:checked');
        if (!selectedPlan) {
            updateTotalDisplay(0);
            return;
        }
        
        const planType = selectedPlan.value;
        const planPrice = planPrices[planType] || 0;
        
        let addonsTotal = 0;
        document.querySelectorAll('.addon-card input[type="checkbox"]:checked').forEach(checkbox => {
            const addonCode = checkbox.value;
            const price = addonPrices[addonCode] || 0;
            addonsTotal += price;
        });
        
        const totalPrice = planPrice + addonsTotal;
        updateTotalDisplay(totalPrice);
    }
    
    // Update total price display
    function updateTotalDisplay(totalPrice) {
        const totalAmountEl = document.getElementById('totalAmount');
        if (totalAmountEl) {
            totalAmountEl.textContent = 'C$' + totalPrice.toLocaleString('en-CA', {
                minimumFractionDigits: 0,
                maximumFractionDigits: 0
            });
        }
    }
    
    // Addon checkbox change
    addonCards.forEach(card => {
        const checkbox = card.querySelector('input[type="checkbox"]');
        if (checkbox) {
            checkbox.addEventListener('change', function() {
                if (this.checked) {
                    card.classList.add('selected');
                } else {
                    card.classList.remove('selected');
                }
                updateAddonsTotal();
                updateTotalPrice();
            });
            
            // Initialize selected state
            if (checkbox.checked) {
                card.classList.add('selected');
            }
        }
        
        // Card click to toggle checkbox
            card.addEventListener('click', function(e) {
            // Don't toggle if clicking on the checkbox itself
            if (e.target.tagName === 'INPUT') {
                    return;
                }
                
            if (checkbox && !card.classList.contains('disabled')) {
                checkbox.checked = !checkbox.checked;
                checkbox.dispatchEvent(new Event('change'));
            }
        });
    });
    
    // Card click to select
    planCards.forEach(card => {
        card.addEventListener('click', function(e) {
            // Allow clicking anywhere on the card
            const radio = this.querySelector('input[type="radio"]');
            if (radio) {
                radio.checked = true;
                updateCardSelection();
                console.log('✅ Plan selected:', radio.value);
            }
        });
    });
    
    // Radio button change
    radioButtons.forEach(radio => {
        radio.addEventListener('change', function() {
            updateCardSelection();
        });
    });
    
    // Initialize on page load
    // Auto-select Upfront if no plan is selected
    const checkedRadio = document.querySelector('input[name="plan_type"]:checked');
    if (!checkedRadio) {
        const upfrontRadio = document.querySelector('input[name="plan_type"][value="upfront"]');
        if (upfrontRadio) {
            upfrontRadio.checked = true;
            console.log('✅ Upfront plan auto-selected');
        }
    }
    updateCardSelection();
        
    // Initialize total price display
    updateTotalPrice();
    
    // Form submission
    form.addEventListener('submit', async function(e) {
        e.preventDefault();
        console.log('📤 Form submission started');
        
        const selectedPlan = document.querySelector('input[name="plan_type"]:checked');
        if (!selectedPlan) {
            alert('Please select a plan.');
            return;
        }
        
        console.log('Selected plan:', selectedPlan.value);
        
        const nextBtn = document.getElementById('nextBtn');
        const originalText = nextBtn.textContent;
        nextBtn.textContent = 'Saving...';
        nextBtn.disabled = true;
        
        try {
            const formData = new FormData(form);
            
            const response = await fetch('/seller_panel/listing/api/save_step5.php', {
                method: 'POST',
                body: formData
            });
            
            console.log('📡 Response status:', response.status);
            
            const responseText = await response.text();
            console.log('📄 Raw response:', responseText);
            
            let result;
            try {
                result = JSON.parse(responseText);
                console.log('✅ Parsed result:', result);
            } catch (parseError) {
                console.error('❌ JSON Parse Error:', parseError);
                alert('Server response error:\n' + responseText.substring(0, 500));
                nextBtn.textContent = originalText;
                nextBtn.disabled = false;
                return;
            }
            
            if (result.success) {
                console.log('✅ Save successful! Moving to Preview');
                const draftId = document.querySelector('[name="post_id"]').value;
                window.location.href = '/seller_panel/listing/preview.php?draft_id=' + draftId;
            } else {
                console.error('❌ Save failed:', result.message);
                alert('Save failed: ' + result.message);
                nextBtn.textContent = originalText;
                nextBtn.disabled = false;
            }
        } catch (error) {
            console.error('❌ Submit error:', error);
            alert('An error occurred while saving.');
            nextBtn.textContent = originalText;
            nextBtn.disabled = false;
    }
    });
    
    // Save & Exit
    if (saveExitBtn) {
        saveExitBtn.addEventListener('click', async function() {
            console.log('💾 Save & Exit clicked');
            
            const selectedPlan = document.querySelector('input[name="plan_type"]:checked');
            if (!selectedPlan) {
                window.location.href = '/seller_panel/my_lists.php';
                return;
            }
            
            try {
                const formData = new FormData(form);
                
                const response = await fetch('/seller_panel/listing/api/save_step5.php', {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.success) {
                    window.location.href = '/seller_panel/my_lists.php';
                } else {
                    console.error('Save failed:', result.message);
                    window.location.href = '/seller_panel/my_lists.php';
                }
            } catch (error) {
                console.error('Save error:', error);
                window.location.href = '/seller_panel/my_lists.php';
        }
        });
    }
});

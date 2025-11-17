// Step 4: Legal Documents JavaScript

// Global functions that need to be available before DOMContentLoaded
window.handleCondoStatusChange = function(status) {
    const condoUploadArea = document.getElementById('condoUploadArea');
    const condoLaterBadge = document.getElementById('condoLaterBadge');
    const estoppelDoc = document.getElementById('estoppel_doc');
    
    if (status === 'upload') {
        if (condoUploadArea) {
            condoUploadArea.style.display = 'block';
            condoUploadArea.style.opacity = '1';
            condoUploadArea.style.pointerEvents = 'auto';
        }
        if (estoppelDoc) estoppelDoc.disabled = false;
        if (condoLaterBadge) condoLaterBadge.style.display = 'none';
    } else if (status === 'later') {
        if (condoUploadArea) {
            condoUploadArea.style.display = 'none';
        }
        if (estoppelDoc) estoppelDoc.disabled = true;
        if (condoLaterBadge) condoLaterBadge.style.display = 'block';
    }
};

window.handleItemsNA = function(type, checked) {
    const container = document.getElementById(`${type === 'included' ? 'unattached' : 'attached'}-goods-list`);
    const addBtn = document.getElementById(`add-${type === 'included' ? 'unattached' : 'attached'}-item-btn`);
    const quickAddBtns = document.querySelectorAll(`.quick-add-btn[data-type="${type === 'included' ? 'unattached' : 'attached'}"]`);
    const walkthroughDisclaimer = document.getElementById(`${type === 'included' ? 'unattached' : 'attached'}_walkthrough_disclaimer`);
    const naCheckbox = document.getElementById(`${type === 'included' ? 'included' : 'excluded'}_items_na`);
    const naLabel = naCheckbox ? naCheckbox.closest('.selectable-option') : null;
    
    // Get "This applies to me" toggle button and section
    const toggleBtn = document.getElementById(`toggle${type === 'included' ? 'Unattached' : 'Attached'}QuickAdd`);
    const quickAddSection = document.getElementById(`${type === 'included' ? 'unattached' : 'attached'}QuickAddSection`);
    const toggleIcon = document.getElementById(`${type === 'included' ? 'unattached' : 'attached'}ToggleIcon`);
    
    if (checked) {
        // Clear all items
        if (container) container.innerHTML = '';
        // Note: itemsData might not be available yet if called before DOMContentLoaded
        if (typeof window.itemsData !== 'undefined') {
            window.itemsData[type === 'included' ? 'unattached' : 'attached'] = [];
            if (typeof window.updateItemsJSON === 'function') {
                window.updateItemsJSON();
            }
        }
        
        // Disable add buttons
        if (addBtn) {
            addBtn.disabled = true;
            addBtn.style.display = 'none';
        }
        quickAddBtns.forEach(btn => btn.disabled = true);
        
        // Enable walk-through disclaimer checkbox
        if (walkthroughDisclaimer) {
            walkthroughDisclaimer.disabled = false;
            // Ensure pointer-events is enabled on the checkbox
            walkthroughDisclaimer.style.pointerEvents = '';
            // Also ensure the parent label is clickable
            const walkthroughLabel = walkthroughDisclaimer.closest('.selectable-option');
            if (walkthroughLabel) {
                walkthroughLabel.style.pointerEvents = '';
                walkthroughLabel.style.cursor = 'pointer';
            }
            // Use setTimeout to ensure DOM updates are complete before allowing interaction
            setTimeout(() => {
                if (walkthroughDisclaimer) {
                    walkthroughDisclaimer.disabled = false;
                    walkthroughDisclaimer.style.pointerEvents = '';
                    if (walkthroughLabel) {
                        walkthroughLabel.style.pointerEvents = '';
                        walkthroughLabel.style.cursor = 'pointer';
                    }
                }
            }, 10);
        }
        
        // Add active class for blue styling
        if (naLabel) {
            naLabel.classList.add('active');
        }
        
        // Reset "This applies to me" button - hide Quick Add section and remove active state
        if (quickAddSection) {
            quickAddSection.style.display = 'none';
        }
        if (toggleBtn) {
            toggleBtn.classList.remove('active');
        }
        if (toggleIcon) {
            toggleIcon.style.transform = 'rotate(0deg)';
        }
    } else {
        // Enable add buttons
        if (addBtn) addBtn.disabled = false;
        quickAddBtns.forEach(btn => btn.disabled = false);
        
        // Walk-through disclaimer remains enabled (or can be disabled by user)
        if (walkthroughDisclaimer) {
            walkthroughDisclaimer.disabled = false;
            // Ensure pointer-events is enabled on the checkbox
            walkthroughDisclaimer.style.pointerEvents = '';
            // Also ensure the parent label is clickable
            const walkthroughLabel = walkthroughDisclaimer.closest('.selectable-option');
            if (walkthroughLabel) {
                walkthroughLabel.style.pointerEvents = '';
                walkthroughLabel.style.cursor = 'pointer';
            }
        }
        
        // Remove active class
        if (naLabel) {
            naLabel.classList.remove('active');
        }
    }
};

    function setQuickAddActiveState(type, isActive) {
        const section = document.getElementById(`${type}QuickAddSection`);
        const icon = document.getElementById(`${type}ToggleIcon`);
        const toggleBtn = document.getElementById(`toggle${type === 'unattached' ? 'Unattached' : 'Attached'}QuickAdd`);
        const addItemBtn = document.getElementById(`add-${type === 'unattached' ? 'unattached' : 'attached'}-item-btn`);
        const quickAddBtns = document.querySelectorAll(`.quick-add-btn[data-type="${type}"]`);

        if (isActive) {
            if (section) section.style.display = 'block';
            if (toggleBtn) toggleBtn.classList.add('active');
            if (icon) icon.style.transform = 'rotate(180deg)';
            if (addItemBtn) {
                addItemBtn.style.display = 'block';
                addItemBtn.disabled = false;
            }
            quickAddBtns.forEach(btn => btn.disabled = false);
            // Only call updateQuickAddButtonStates if it's defined (after DOMContentLoaded)
            if (typeof updateQuickAddButtonStates === 'function') {
                updateQuickAddButtonStates();
            }
        } else {
            if (section) section.style.display = 'none';
            if (toggleBtn) toggleBtn.classList.remove('active');
            if (icon) icon.style.transform = 'rotate(0deg)';
        }
    }

window.toggleQuickAddSection = function(type) {
    const section = document.getElementById(`${type}QuickAddSection`);
    const icon = document.getElementById(`${type}ToggleIcon`);
    const toggleBtn = document.getElementById(`toggle${type === 'unattached' ? 'Unattached' : 'Attached'}QuickAdd`);
    const addItemBtn = document.getElementById(`add-${type === 'unattached' ? 'unattached' : 'attached'}-item-btn`);
    const naCheckbox = document.getElementById(`${type === 'unattached' ? 'included' : 'excluded'}_items_na`);
    const naLabel = naCheckbox ? naCheckbox.closest('.selectable-option') : null;
    const quickAddBtns = document.querySelectorAll(`.quick-add-btn[data-type="${type}"]`);
    
    if (section && icon && toggleBtn) {
        const isHidden = section.style.display === 'none' || section.style.display === '';
        
        // If opening the section, uncheck "Not Applicable" and enable everything
        if (isHidden) {
            // Uncheck "Not Applicable" if it's checked
            if (naCheckbox && naCheckbox.checked) {
                naCheckbox.checked = false;
                // Remove active class from NA label
                if (naLabel) {
                    naLabel.classList.remove('active');
                }
                // Call handleItemsNA to enable buttons
                if (typeof window.handleItemsNA === 'function') {
                    window.handleItemsNA(type === 'unattached' ? 'included' : 'excluded', false);
                }
            }
            
            // Show Quick Add section in active state
            setQuickAddActiveState(type, true);
            if (icon) icon.style.transition = 'transform 0.3s ease';
        } else {
            // Hide sections when closing
            section.style.display = 'none';
            
            // Hide Add Item button
            if (addItemBtn) {
                addItemBtn.style.display = 'none';
            }
            
            // Rotate icon back
            icon.style.transform = 'rotate(0deg)';
            icon.style.transition = 'transform 0.3s ease';
            // Remove active class
            toggleBtn.classList.remove('active');
        }
    }
};

// Global functions that need to be available before DOMContentLoaded
window.handleQuickCheck = function(value) {
    if (typeof disclosureState === 'undefined') {
        // If disclosureState is not initialized yet, initialize it
        window.disclosureState = {
            has_issues: false,
            categories: {}
        };
    }
    
    const step2 = document.getElementById('disclosureStep2');
    const toggleOptions = document.querySelectorAll('.toggle-option');
    
    if (value === 'none') {
        disclosureState.has_issues = false;
        if (step2) step2.style.display = 'none';
        toggleOptions.forEach(opt => {
            if (opt.querySelector('input[value="none"]')) {
                opt.classList.add('active');
            } else {
                opt.classList.remove('active');
            }
        });
        // Clear all categories
        disclosureState.categories = {};
        if (typeof updateDisclosureJson === 'function') {
            updateDisclosureJson();
        }
    } else if (value === 'issues') {
        disclosureState.has_issues = true;
        if (step2) step2.style.display = 'block';
        toggleOptions.forEach(opt => {
            if (opt.querySelector('input[value="issues"]')) {
                opt.classList.add('active');
            } else {
                opt.classList.remove('active');
            }
        });
    }
};

// Tenancy related functions - define globally (lightweight stubs before full init later)
window.handleTenancyStatusChange = function(status) {
    const detailsSection = document.getElementById('tenancyDetailsSection');
    if (detailsSection) {
        detailsSection.style.display = status === 'tenant' ? 'block' : 'none';
    }
};

window.handleHandoverTypeChange = function(type) {
    const vacantSummarySection = document.getElementById('vacantSummarySection');
    const tenancyDetailsForm = document.getElementById('tenancyDetailsForm');
    const vacantNoticeBadge = document.getElementById('vacantNoticeBadge');
    
    if (vacantSummarySection) {
        vacantSummarySection.style.display = type === 'vacant' ? 'block' : 'none';
    }
    if (tenancyDetailsForm) {
        tenancyDetailsForm.style.display = type === 'assume' ? 'block' : 'none';
    }
    if (vacantNoticeBadge) {
        vacantNoticeBadge.style.display = type === 'vacant' ? 'block' : 'none';
    }
    
    // Update required attributes based on handover type
    if (type === 'vacant') {
        // Make vacant_summary required
        const vacantSummary = document.getElementById('vacant_summary');
        if (vacantSummary) {
            vacantSummary.setAttribute('required', 'required');
        }
        // Remove required from tenancy form fields
        const tenancyFields = tenancyDetailsForm ? tenancyDetailsForm.querySelectorAll('[required]') : [];
        tenancyFields.forEach(field => {
            field.removeAttribute('required');
        });
        
        // Remove min/max constraints from number fields and clear invalid values
        const numberFields = tenancyDetailsForm ? tenancyDetailsForm.querySelectorAll('input[type="number"]') : [];
        numberFields.forEach(field => {
            field.removeAttribute('min');
            field.removeAttribute('max');
            // Clear value if it's invalid (0 or empty)
            if (field.value === '0' || field.value === '') {
                field.value = '';
            }
        });
    } else if (type === 'assume') {
        // Remove required from vacant_summary
        const vacantSummary = document.getElementById('vacant_summary');
        if (vacantSummary) {
            vacantSummary.removeAttribute('required');
        }
        // Add required back to tenancy form fields
        const leaseType = document.getElementById('lease_type');
        const tenantCount = document.getElementById('tenant_count');
        const leaseStart = document.getElementById('lease_start');
        const rentAmount = document.getElementById('rent_amount');
        const rentFrequency = document.getElementById('rent_frequency');
        const depositAmount = document.getElementById('deposit_amount');
        
        if (leaseType) leaseType.setAttribute('required', 'required');
        if (tenantCount) tenantCount.setAttribute('required', 'required');
        if (leaseStart) leaseStart.setAttribute('required', 'required');
        if (rentAmount) rentAmount.setAttribute('required', 'required');
        if (rentFrequency) rentFrequency.setAttribute('required', 'required');
        if (depositAmount) depositAmount.setAttribute('required', 'required');
    }
    
    if (typeof updateTenancyJSON === 'function') {
        updateTenancyJSON();
    }
};

window.handleNoticeServedChange = function() {
    const noticeServed = document.getElementById('notice_served');
    const noticeDateContainer = document.getElementById('noticeDateContainer');
    
    if (noticeServed && noticeDateContainer) {
        noticeDateContainer.style.display = noticeServed.checked ? 'block' : 'none';
    }
    
    if (typeof updateTenancyJSON === 'function') {
        updateTenancyJSON();
    }
};

// Toggle category - define globally for HTML onclick handlers
window.toggleCategory = function(categoryKey) {
    // Use window objects if available
    const state = window.disclosureState || {};
    const categories = window.disclosureCategories || {};
    
    // Check if DOMContentLoaded has run
    if (!state || !categories || Object.keys(categories).length === 0) {
        console.warn('toggleCategory called before initialization, waiting...');
        // Wait a bit and retry
        setTimeout(() => {
            if (typeof window.toggleCategory === 'function') {
                window.toggleCategory(categoryKey);
            }
        }, 100);
        return;
    }
    
    const chip = document.querySelector(`[data-category="${categoryKey}"]`);
    const container = document.getElementById('categoryCardsContainer');
    
    if (!chip || !container) return;
    
    const isActive = chip.classList.contains('active');
    
    if (isActive) {
        // Deactivate
        chip.classList.remove('active');
        const card = document.getElementById(`category-card-${categoryKey}`);
        if (card) card.remove();
        if (state.categories) {
            delete state.categories[categoryKey];
        }
        if (typeof updateDisclosureJson === 'function') {
            updateDisclosureJson();
        }
    } else {
        // Activate
        chip.classList.add('active');
        // Create card using global function if available
        if (typeof window.createCategoryCard === 'function') {
            window.createCategoryCard(categoryKey, container);
        } else {
            // Fallback: just set state, card will be created on DOMContentLoaded
            if (!state.categories) {
                state.categories = {};
            }
            if (!state.categories[categoryKey]) {
                state.categories[categoryKey] = [];
            }
        }
    }
};

// Handle lawyer selection mode change - make it globally accessible
window.handleLawyerSelectionChange = function(mode) {
    const dropdownContainer = document.getElementById('lawyerDropdownContainer');
    const manualContainer = document.getElementById('lawyerManualContainer');
    const lawyerIdSelect = document.getElementById('lawyer_id');
    
    if (mode === 'dropdown') {
        dropdownContainer.style.display = 'block';
        manualContainer.style.display = 'none';
        if (lawyerIdSelect) {
            lawyerIdSelect.setAttribute('required', 'required');
        }
        // Remove required from manual fields
        const manualFields = manualContainer.querySelectorAll('input[required], textarea[required]');
        manualFields.forEach(field => {
            field.removeAttribute('required');
        });
    } else if (mode === 'manual') {
        dropdownContainer.style.display = 'none';
        manualContainer.style.display = 'block';
        if (lawyerIdSelect) {
            lawyerIdSelect.removeAttribute('required');
        }
        // Add required to manual fields
        const manualFields = manualContainer.querySelectorAll('input[type="text"], input[type="email"], input[type="tel"]');
        const requiredManualFields = ['manual_lawyer_firm_name', 'manual_lawyer_name', 'manual_lawyer_email', 'manual_lawyer_phone', 'manual_lawyer_province'];
        manualFields.forEach(field => {
            if (requiredManualFields.includes(field.id)) {
                field.setAttribute('required', 'required');
            }
        });
    }
};

// Function to remove required from hidden fields
function removeRequiredFromHiddenFields() {
    const form = document.getElementById('step4Form');
    if (!form) return;
    
    // Check RPR / Title Insurance section
    const rprCard = document.getElementById('rprTitleInsuranceCard');
    if (rprCard && (rprCard.style.display === 'none' || getComputedStyle(rprCard).display === 'none' || rprCard.offsetParent === null)) {
        const rprRadios = form.querySelectorAll('input[name="rpr_selection"]');
        rprRadios.forEach(radio => {
            radio.removeAttribute('required');
            radio.disabled = true; // Also disable to prevent form submission
        });
        
        const titleInsuranceCostRadios = form.querySelectorAll('input[name="title_insurance_cost_bearer"]');
        titleInsuranceCostRadios.forEach(radio => {
            radio.removeAttribute('required');
            radio.disabled = true;
        });
        
    }
    
    // Check Land Title section
    const landTitleCards = form.querySelectorAll('.document-upload-card');
    landTitleCards.forEach(card => {
        const style = getComputedStyle(card);
        if (style.display === 'none' || card.offsetParent === null) {
            const landTitleRadios = card.querySelectorAll('input[name="land_title_status"]');
            landTitleRadios.forEach(radio => {
                radio.removeAttribute('required');
            });
            
            const landTitleDoc = card.querySelector('#land_title_doc');
            if (landTitleDoc) {
                landTitleDoc.removeAttribute('required');
            }
        }
    });
    
    // Check Legal Description section
    const legalDescSection = document.getElementById('legal-description-section');
    if (legalDescSection && (legalDescSection.style.display === 'none' || getComputedStyle(legalDescSection).display === 'none' || legalDescSection.offsetParent === null)) {
        const legalFields = ['property_legal_plan', 'property_legal_block', 'property_legal_lot'];
        legalFields.forEach(fieldName => {
            const field = form.querySelector(`[name="${fieldName}"]`);
            if (field) {
                field.removeAttribute('required');
            }
        });
    }
}

document.addEventListener('DOMContentLoaded', function() {
    console.log('🎬 Step 4 JavaScript: DOMContentLoaded started');
    
    const form = document.getElementById('step4Form');
    if (!form) {
        console.error('❌ ERROR: step4Form not found!');
        return;
    }
    console.log('✅ Form found:', form);
    
    const postIdInput = form.querySelector('[name="post_id"]');
    if (!postIdInput) {
        console.error('❌ ERROR: post_id input not found!');
        return;
    }
    const postId = postIdInput.value;
    console.log('✅ Post ID:', postId);
    
    // Remove required from hidden fields on page load
    removeRequiredFromHiddenFields();
    
    // Also remove required when property type changes (if there's a way to detect it)
    // Re-check after a short delay to ensure all elements are rendered
    setTimeout(() => {
        removeRequiredFromHiddenFields();
    }, 100);
    
    // Initialize lawyer selection mode on page load
    const lawyerModeRadios = document.querySelectorAll('input[name="lawyer_selection_mode"]');
    lawyerModeRadios.forEach(radio => {
        if (radio.checked) {
            handleLawyerSelectionChange(radio.value);
        }
    });
    
    // Initialize As-is checkbox styles for all existing items
    document.querySelectorAll('.item-as-is-input').forEach(checkbox => {
        updateAsIsCheckboxStyle(checkbox);
        checkbox.addEventListener('change', function() {
            updateAsIsCheckboxStyle(this);
        });
    });
    
    // File Upload Handlers
    const fileInputs = {
        'rpr_doc': 'rpr_title_insurance',
        'estoppel_doc': 'condo_package',
        'dower_doc': 'dower_consent',
        'city_compliance_doc': 'city_compliance', // Now used within RPR section
        'land_title_doc': 'land_title',
        'vacant_notice_doc': 'vacant_notice',
        'lease_documents': 'lease_documents',
        'rent_ledger': 'rent_ledger',
        // Condo Documents
        'condo_land_title': 'condo_land_title',
        'condo_plan': 'condo_plan',
        'condo_estoppel': 'condo_estoppel',
        'condo_bylaws': 'condo_bylaws',
        'condo_financial': 'condo_financial',
        'condo_reserve_fund': 'condo_reserve_fund',
        'condo_insurance': 'condo_insurance',
        'condo_management_agreement': 'condo_management_agreement',
        'condo_parking_storage': 'condo_parking_storage',
        'condo_parking_title': 'condo_parking_title',
        'condo_parking_lease': 'condo_parking_lease'
    };
    
    Object.keys(fileInputs).forEach(inputId => {
        const input = document.getElementById(inputId);
        if (input) {
            input.addEventListener('change', function() {
                handleFileUpload(this, fileInputs[inputId]);
            });
        }
    });
    
    // Handle multiple file uploads for estoppel_doc
    const estoppelInput = document.getElementById('estoppel_doc');
    if (estoppelInput) {
        estoppelInput.addEventListener('change', async function() {
            if (this.files.length > 0) {
                const files = Array.from(this.files);
                const uploadArea = this.closest('.upload-area');
                const uploadContent = uploadArea?.querySelector('.upload-content');
                
                // Check for duplicate files
                const estoppelCard = document.getElementById('estoppelCard');
                console.log('🔍 Checking for duplicates in estoppel docs...');
                console.log('Files to upload:', files.map(f => f.name));
                
                if (estoppelCard) {
                    // Only check VISIBLE uploaded files
                    const existingFiles = estoppelCard.querySelectorAll('.uploaded-file');
                    console.log('Total .uploaded-file elements found:', existingFiles.length);
                    
                    const existingFileNames = Array.from(existingFiles)
                        .filter(el => {
                            // Check if element is visible
                            const style = window.getComputedStyle(el);
                            const isVisible = style.display !== 'none' && 
                                            style.visibility !== 'hidden' && 
                                            el.offsetParent !== null;
                            return isVisible;
                        })
                        .map(el => {
                            const nameEl = el.querySelector('.file-name');
                            const fileName = nameEl ? nameEl.textContent.trim() : '';
                            console.log('Visible existing file:', fileName);
                            return fileName.toLowerCase();
                        })
                        .filter(name => name);
                    
                    console.log('Visible existing file names:', existingFileNames);
                    
                    const duplicates = [];
                    for (const file of files) {
                        const fileName = file.name.toLowerCase();
                        console.log(`Checking "${fileName}" against visible files...`);
                        if (existingFileNames.includes(fileName)) {
                            console.log(`⚠️ DUPLICATE FOUND: ${file.name}`);
                            duplicates.push(file.name);
                        }
                    }
                    
                    if (duplicates.length > 0) {
                        console.error('❌ Duplicates detected:', duplicates);
                        alert(`⚠️ Duplicate file(s) detected!\n\nThe following file(s) are already uploaded:\n${duplicates.map(name => `• ${name}`).join('\n')}\n\nPlease remove existing files first or select different files.`);
                        this.value = '';
                        return;
                    } else {
                        console.log('✅ No duplicates found in visible files');
                    }
                } else {
                    console.error('❌ estoppelCard element not found!');
                }
                
                // Show loading state
                if (uploadContent) {
                    const originalContent = uploadContent.innerHTML;
                    uploadContent.innerHTML = `
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="animate-spin">
                            <circle cx="12" cy="12" r="10"/>
                            <path d="M12 6v6l4 2"/>
                        </svg>
                        <span>Uploading ${files.length} file(s)...</span>
                        <small>Please wait</small>
                    `;
                    uploadArea.style.pointerEvents = 'none';
                    uploadArea.style.opacity = '0.7';
                }
                
                // Upload all files sequentially
                let allSuccess = true;
                for (const file of files) {
                    try {
                        const formData = new FormData();
                        formData.append('file', file);
                        formData.append('post_id', postId);
                        formData.append('document_type', 'condo_package');
                        
                        const response = await fetch('../legal_papers/upload_rpr_insurance_api.php', {
                            method: 'POST',
                            body: formData
                        });
                        
                        const data = await response.json();
                        
                        if (!data.success) {
                            allSuccess = false;
                            console.error('Upload failed for:', file.name, data);
                            
                            // Check if it's a duplicate error
                            if (data.message && data.message.includes('Duplicate')) {
                                alert(`⚠️ Duplicate file detected!\n\nFile "${file.name}" is already uploaded.\n\nPlease remove the existing file first.`);
                            }
                        }
                    } catch (error) {
                        allSuccess = false;
                        console.error('Upload error for:', file.name, error);
                    }
                }
                
                // Reset input
                this.value = '';
                
                // Reload page if all uploads succeeded
                if (allSuccess) {
                    location.reload();
            } else {
                    alert('Some files failed to upload. Please check for duplicate files and try again.');
                    // Restore upload area
                    if (uploadArea && uploadContent) {
                        uploadContent.innerHTML = `
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                <polyline points="14 2 14 8 20 8"/>
                                <line x1="16" y1="13" x2="8" y2="13"/>
                                <line x1="16" y1="17" x2="8" y2="17"/>
                                <polyline points="10 9 9 9 8 9"/>
                            </svg>
                            <span>Click to upload PDF</span>
                            <small>or drag and drop (multiple files allowed)</small>
                        `;
                        uploadArea.style.pointerEvents = 'auto';
                        uploadArea.style.opacity = '1';
                    }
                }
            }
        });
    }
    
    // Handle multiple file uploads for energy_equipment_docs
    const energyEquipmentDocsInput = document.getElementById('energy_equipment_docs');
    if (energyEquipmentDocsInput) {
        energyEquipmentDocsInput.addEventListener('change', async function() {
            if (this.files.length > 0) {
                const files = Array.from(this.files);
                const uploadArea = this.closest('.upload-area');
                const uploadContent = uploadArea?.querySelector('.upload-content');
                const container = document.getElementById('energyEquipmentDocsContainer');
                
                // Check for duplicate files
                if (container) {
                    const existingBadges = container.querySelectorAll('.uploaded-file-badge');
                    const existingFileNames = Array.from(existingBadges)
                        .map(badge => {
                            const nameEl = badge.querySelector('.file-name');
                            return nameEl ? nameEl.textContent.trim().toLowerCase() : '';
                        })
                        .filter(name => name);
                    
                    const duplicates = files.filter(file => 
                        existingFileNames.includes(file.name.toLowerCase())
                    );
                    
                    if (duplicates.length > 0) {
                        alert(`⚠️ Duplicate file(s) detected!\n\nThe following file(s) are already uploaded:\n${duplicates.map(f => `• ${f.name}`).join('\n')}\n\nPlease remove existing files first or select different files.`);
                        this.value = '';
                        return;
                    }
                }
                
                // Show loading state
                if (uploadContent) {
                    const originalContent = uploadContent.innerHTML;
                    uploadContent.innerHTML = `
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="animate-spin">
                            <circle cx="12" cy="12" r="10"/>
                            <path d="M12 6v6l4 2"/>
                        </svg>
                        <span>Uploading ${files.length} file(s)...</span>
                        <small>Please wait</small>
                    `;
                    uploadArea.style.pointerEvents = 'none';
                    uploadArea.style.opacity = '0.7';
                }
                
                // Upload all files sequentially
                let allSuccess = true;
                for (const file of files) {
                    try {
                        // Validate file type
                        if (file.type !== 'application/pdf') {
                            alert(`File "${file.name}" is not a PDF. Only PDF files are allowed.`);
                            allSuccess = false;
                            continue;
                        }
                        
                        // Validate file size (max 10MB)
                        if (file.size > 10 * 1024 * 1024) {
                            alert(`File "${file.name}" exceeds 10MB size limit.`);
                            allSuccess = false;
                            continue;
                        }
                        
                        const formData = new FormData();
                        formData.append('file', file);
                        formData.append('post_id', postId);
                        formData.append('document_type', 'energy_equipment_docs');
                        
                        const response = await fetch('../legal_papers/upload_rpr_insurance_api.php', {
                            method: 'POST',
                            body: formData
                        });
                        
                        const data = await response.json();
                        
                        if (data.success) {
                            const fileName = data.filename || data.original_filename || file.name;
                            const docId = data.file_id || data.id || data.document_id;
                            
                            if (docId && container) {
                                const badge = createFileBadge(docId, fileName, 'energy_equipment_docs');
                                container.appendChild(badge);
                            }
                        } else {
                            allSuccess = false;
                            console.error('Upload failed for:', file.name, data);
                            if (data.message && data.message.includes('Duplicate')) {
                                alert(`⚠️ Duplicate file detected!\n\nFile "${file.name}" is already uploaded.\n\nPlease remove the existing file first.`);
                            } else {
                                alert(`Failed to upload "${file.name}": ${data.message || 'Unknown error'}`);
                            }
                        }
                    } catch (error) {
                        allSuccess = false;
                        console.error('Upload error for:', file.name, error);
                        alert(`Error uploading "${file.name}": ${error.message}`);
                    }
                }
                
                // Reset input
                this.value = '';
                
                // Restore upload area
                if (uploadArea && uploadContent) {
                    uploadContent.innerHTML = `
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                        <polyline points="14 2 14 8 20 8"/>
                    </svg>
                    <span>Click to upload PDF documents</span>
                    <small>or drag and drop</small>
                `;
                    uploadArea.style.pointerEvents = 'auto';
                    uploadArea.style.opacity = '1';
                }
                
                if (!allSuccess) {
                    alert('Some files failed to upload. Please check for errors and try again.');
                } else {
                    // Trigger auto-save after successful upload to ensure state is saved
                    if (typeof triggerAutoSave === 'function') {
                        setTimeout(() => {
                            triggerAutoSave();
                            console.log('💾 Auto-save triggered after energy equipment document upload');
                        }, 500);
                    }
                }
            }
        });
    }
    
    // Handle multiple file uploads for lease_documents
    const leaseDocumentsInput = document.getElementById('lease_documents');
    if (leaseDocumentsInput) {
        leaseDocumentsInput.addEventListener('change', async function() {
            if (this.files.length > 0) {
                const files = Array.from(this.files);
                const uploadArea = this.closest('.upload-area');
                const uploadContent = uploadArea?.querySelector('.upload-content');
                
                // Check for duplicate files
                const leaseDocsContainer = document.getElementById('leaseDocsContainer');
                console.log('🔍 Checking for duplicates in lease documents...');
                console.log('Files to upload:', files.map(f => f.name));
                
                // Check for duplicate files in this section only (lease_documents)
                if (leaseDocsContainer) {
                    // Get all existing badges in this container
                    const existingBadges = leaseDocsContainer.querySelectorAll('.uploaded-file-badge');
                    console.log('Total .uploaded-file-badge elements found in lease_documents:', existingBadges.length);
                    
                    // Normalize file names for comparison (remove extra spaces, convert to lowercase)
                    const normalizeFileName = (name) => {
                        return name.toLowerCase().trim().replace(/\s+/g, ' ');
                    };
                    
                    const existingFileNames = Array.from(existingBadges)
                        .filter(el => {
                            // Check if element is visible
                            const style = window.getComputedStyle(el);
                            const isVisible = style.display !== 'none' && 
                                            style.visibility !== 'hidden' && 
                                            el.offsetParent !== null;
                            return isVisible;
                        })
                        .map(el => {
                            const nameEl = el.querySelector('.file-name');
                            const fileName = nameEl ? nameEl.textContent.trim() : '';
                            const normalized = normalizeFileName(fileName);
                            console.log('Visible existing file in lease_documents:', fileName, '-> normalized:', normalized);
                            return normalized;
                        })
                        .filter(name => name);
                    
                    console.log('Visible existing file names in lease_documents (normalized):', existingFileNames);
                    
                    const duplicates = [];
                    for (const file of files) {
                        const normalizedFileName = normalizeFileName(file.name);
                        console.log(`Checking "${file.name}" (normalized: "${normalizedFileName}") against lease_documents files...`);
                        if (existingFileNames.includes(normalizedFileName)) {
                            console.log(`⚠️ DUPLICATE FOUND in lease_documents: ${file.name}`);
                            duplicates.push(file.name);
                        }
                    }
                    
                    if (duplicates.length > 0) {
                        console.error('❌ Duplicates detected in lease_documents:', duplicates);
                        alert(`⚠️ Duplicate file(s) detected in Lease Documents section!\n\nThe following file(s) are already uploaded:\n${duplicates.map(name => `• ${name}`).join('\n')}\n\nPlease remove existing files first or select different files.`);
                        this.value = '';
                        return;
                    } else {
                        console.log('✅ No duplicates found in lease_documents section');
                    }
                } else {
                    console.warn('⚠️ leaseDocsContainer not found, skipping duplicate check');
                }
                
                // Show loading state
                if (uploadContent) {
                    const originalContent = uploadContent.innerHTML;
                    uploadContent.innerHTML = `
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="animate-spin">
                            <circle cx="12" cy="12" r="10"/>
                            <path d="M12 6v6l4 2"/>
                        </svg>
                        <span>Uploading ${files.length} file(s)...</span>
                        <small>Please wait</small>
                    `;
                    uploadArea.style.pointerEvents = 'none';
                    uploadArea.style.opacity = '0.7';
                }
                
                // Upload all files sequentially
                let allSuccess = true;
                const uploadedFiles = [];
                for (const file of files) {
                    try {
                        const formData = new FormData();
                        formData.append('file', file);
                        formData.append('post_id', postId);
                        formData.append('document_type', 'lease_documents');
                        
                        const response = await fetch('../legal_papers/upload_rpr_insurance_api.php', {
                            method: 'POST',
                            body: formData
                        });
                        
                        const data = await response.json();
                        console.log('📤 Upload response for', file.name, ':', data);
                        
                        if (data.success) {
                            const docId = data.doc_id || data.file_id;
                            console.log('✅ Upload successful, doc_id:', docId, 'for file:', file.name);
                            
                            uploadedFiles.push({
                                docId: docId,
                                fileName: file.name
                            });
                            
                            // Find container again in case DOM changed (refresh reference)
                            let container = document.getElementById('leaseDocsContainer');
                            if (!container) {
                                console.warn('⚠️ leaseDocsContainer not found on first try, retrying...');
                                // Wait a bit and try again
                                await new Promise(resolve => setTimeout(resolve, 100));
                                container = document.getElementById('leaseDocsContainer');
                                if (!container) {
                                    console.error('❌ leaseDocsContainer still not found after retry');
                                }
                            }
                            
                            // Check if createFileBadge function exists (try both local and global)
                            const createBadgeFn = window.createFileBadge || (typeof createFileBadge !== 'undefined' ? createFileBadge : null);
                            if (typeof createBadgeFn !== 'function') {
                                console.error('❌ createFileBadge function not found!');
                                console.log('window.createFileBadge:', typeof window.createFileBadge);
                                console.log('createFileBadge:', typeof createFileBadge);
                            }
                            
                            // Add badge immediately (real-time update)
                            if (container && typeof createBadgeFn === 'function') {
                                try {
                                    const badge = createBadgeFn(docId, file.name, 'lease_documents');
                                    if (!badge) {
                                        console.error('❌ createFileBadge returned null/undefined');
                                    } else {
                                        // Set initial state for animation
                                        badge.style.opacity = '0';
                                        badge.style.transform = 'translateY(-10px)';
                                        
                                        // Append to container
                                        container.appendChild(badge);
                                        console.log('✅ Badge element created and appended to container');
                                        
                                        // Force reflow and animate in
                                        void badge.offsetHeight; // Force reflow
                                        setTimeout(() => {
                                            badge.style.transition = 'opacity 0.3s ease, transform 0.3s ease';
                                            badge.style.opacity = '1';
                                            badge.style.transform = 'translateY(0)';
                                            console.log('✅ File badge animated in:', file.name);
                                        }, 10);
                                    }
                                } catch (badgeError) {
                                    console.error('❌ Error creating badge:', badgeError);
                                    console.error('Error stack:', badgeError.stack);
                                    // Fallback: reload page if badge creation fails
                                    console.warn('⚠️ Falling back to page reload due to badge creation error');
                                    setTimeout(() => {
                                        location.reload();
                                    }, 1000);
                                }
                            } else {
                                console.error('❌ Cannot add badge - container or function missing');
                                console.log('container:', container);
                                console.log('createBadgeFn type:', typeof createBadgeFn);
                                // Fallback: reload page if badge cannot be added
                                console.warn('⚠️ Falling back to page reload');
                                setTimeout(() => {
                                    location.reload();
                                }, 1000);
                            }
                        } else {
                            allSuccess = false;
                            console.error('Upload failed for:', file.name, data);
                            
                            // Check if it's a duplicate error from server
                            if (data.message && (data.message.includes('Duplicate') || data.message.includes('duplicate') || data.message.includes('already'))) {
                                alert(`⚠️ Duplicate file detected!\n\nFile "${file.name}" is already uploaded on the server.\n\nPlease remove the existing file first.`);
                            } else {
                                alert(`Upload failed for "${file.name}": ${data.message || 'Unknown error'}`);
                            }
                        }
                    } catch (error) {
                        allSuccess = false;
                        console.error('Upload error for:', file.name, error);
                    }
                }
                
                // Reset input
                this.value = '';
                
                // Restore upload area
                if (uploadArea && uploadContent) {
                    uploadContent.innerHTML = `
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                            <polyline points="14 2 14 8 20 8"/>
                        </svg>
                        <span>Click to upload lease documents</span>
                        <small>or drag and drop (multiple files allowed)</small>
                    `;
                    uploadArea.style.pointerEvents = 'auto';
                    uploadArea.style.opacity = '1';
                }
                
                // Trigger auto-save after successful upload
                if (allSuccess && uploadedFiles.length > 0) {
                    if (typeof triggerAutoSave === 'function') {
                        setTimeout(() => {
                            triggerAutoSave();
                            console.log('💾 Auto-save triggered after lease documents upload');
                        }, 500);
                    }
                } else if (!allSuccess) {
                    alert('Some files failed to upload. Please check for duplicate files and try again.');
                }
            }
        });
    }
    
    // Handle rent_ledger file upload
    const rentLedgerInput = document.getElementById('rent_ledger');
    if (rentLedgerInput) {
        rentLedgerInput.addEventListener('change', async function() {
            if (this.files.length > 0) {
                const file = this.files[0];
                const uploadArea = this.closest('.upload-area');
                const uploadContent = uploadArea?.querySelector('.upload-content');
                const rentLedgerContainer = document.getElementById('rentLedgerContainer');
                
                // Check for duplicate files in this section only (rent_ledger)
                if (rentLedgerContainer) {
                    const existingBadges = rentLedgerContainer.querySelectorAll('.uploaded-file-badge');
                    console.log('Total .uploaded-file-badge elements found in rent_ledger:', existingBadges.length);
                    
                    // Normalize file names for comparison (remove extra spaces, convert to lowercase)
                    const normalizeFileName = (name) => {
                        return name.toLowerCase().trim().replace(/\s+/g, ' ');
                    };
                    
                    const existingFileNames = Array.from(existingBadges)
                        .filter(el => {
                            // Check if element is visible
                            const style = window.getComputedStyle(el);
                            const isVisible = style.display !== 'none' && 
                                            style.visibility !== 'hidden' && 
                                            el.offsetParent !== null;
                            return isVisible;
                        })
                        .map(badge => {
                            const nameEl = badge.querySelector('.file-name');
                            const fileName = nameEl ? nameEl.textContent.trim() : '';
                            const normalized = normalizeFileName(fileName);
                            console.log('Visible existing file in rent_ledger:', fileName, '-> normalized:', normalized);
                            return normalized;
                        })
                        .filter(name => name);
                    
                    const normalizedFileName = normalizeFileName(file.name);
                    console.log('Checking rent ledger:', file.name, '-> normalized:', normalizedFileName);
                    console.log('Existing files in rent_ledger (normalized):', existingFileNames);
                    
                    if (existingFileNames.includes(normalizedFileName)) {
                        alert(`⚠️ Duplicate file detected in Rent Ledger section!\n\nFile "${file.name}" is already uploaded.\n\nPlease remove the existing file first.`);
                        this.value = '';
                        return;
                    } else {
                        console.log('✅ No duplicates found in rent_ledger section');
                    }
                } else {
                    console.warn('⚠️ rentLedgerContainer not found, skipping duplicate check');
                }
                
                // Validate file type
                const allowedTypes = ['application/pdf', 'image/jpeg', 'image/jpg', 'image/png'];
                if (!allowedTypes.includes(file.type)) {
                    alert('Please upload a PDF, JPG, JPEG, or PNG file.');
                    this.value = '';
                    return;
                }
                
                // Validate file size (max 10MB)
                if (file.size > 10 * 1024 * 1024) {
                    alert('File size cannot exceed 10MB.');
                    this.value = '';
                    return;
                }
                
                // Show loading state
                if (uploadContent) {
                    uploadContent.innerHTML = `
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="animate-spin">
                            <circle cx="12" cy="12" r="10"/>
                            <path d="M12 6v6l4 2"/>
                        </svg>
                        <span>Uploading...</span>
                        <small>Please wait</small>
                    `;
                    uploadArea.style.pointerEvents = 'none';
                    uploadArea.style.opacity = '0.7';
                }
                
                try {
                    const formData = new FormData();
                    formData.append('file', file);
                    formData.append('post_id', postId);
                    formData.append('document_type', 'rent_ledger');
                    
                    const response = await fetch('../legal_papers/upload_rpr_insurance_api.php', {
                        method: 'POST',
                        body: formData
                    });
                    
                    const data = await response.json();
                    
                    // Reset input
                    this.value = '';
                    
                    // Restore upload area
                    if (uploadArea && uploadContent) {
                        uploadContent.innerHTML = `
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                <polyline points="14 2 14 8 20 8"/>
                            </svg>
                            <span>Click to upload rent ledger</span>
                            <small>or drag and drop</small>
                        `;
                        uploadArea.style.pointerEvents = 'auto';
                        uploadArea.style.opacity = '1';
                    }
                    
                    if (data.success) {
                        // Add badge immediately (real-time update)
                        if (rentLedgerContainer && typeof createFileBadge === 'function') {
                            const badge = createFileBadge(data.doc_id || data.file_id, file.name, 'rent_ledger');
                            badge.style.opacity = '0';
                            badge.style.transform = 'translateY(-10px)';
                            rentLedgerContainer.appendChild(badge);
                            // Animate in
                            setTimeout(() => {
                                badge.style.transition = 'opacity 0.3s ease, transform 0.3s ease';
                                badge.style.opacity = '1';
                                badge.style.transform = 'translateY(0)';
                            }, 10);
                            console.log('✅ File badge added in real-time:', file.name);
                        }
                        
                        // Trigger auto-save after successful upload
                        if (typeof triggerAutoSave === 'function') {
                            setTimeout(() => {
                                triggerAutoSave();
                                console.log('💾 Auto-save triggered after rent ledger upload');
                            }, 500);
                        }
                    } else {
                        // Check if it's a duplicate error from server
                        if (data.message && (data.message.includes('Duplicate') || data.message.includes('duplicate') || data.message.includes('already'))) {
                            alert(`⚠️ Duplicate file detected!\n\nFile "${file.name}" is already uploaded on the server.\n\nPlease remove the existing file first.`);
                        } else {
                            alert('Upload failed: ' + (data.message || 'Unknown error'));
                        }
                    }
                } catch (error) {
                    console.error('Upload error:', error);
                    alert('An error occurred during upload.');
                    
                    // Restore upload area
                    if (uploadArea && uploadContent) {
                        uploadContent.innerHTML = `
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                <polyline points="14 2 14 8 20 8"/>
                            </svg>
                            <span>Click to upload rent ledger</span>
                            <small>or drag and drop</small>
                        `;
                        uploadArea.style.pointerEvents = 'auto';
                        uploadArea.style.opacity = '1';
                    }
                }
            }
        });
    }
    
    // Vacant Notice Document upload handler
    const vacantNoticeDocInput = document.getElementById('vacant_notice_doc');
    if (vacantNoticeDocInput) {
        vacantNoticeDocInput.addEventListener('change', async function() {
            if (this.files.length > 0) {
                const file = this.files[0];
                const uploadArea = this.closest('.upload-area');
                const uploadContent = uploadArea?.querySelector('.upload-content');
                const vacantNoticeFilesContainer = document.getElementById('vacantNoticeFilesContainer');
                
                // Check for duplicate files in this section only (vacant_notice)
                if (vacantNoticeFilesContainer) {
                    const existingBadges = vacantNoticeFilesContainer.querySelectorAll('.uploaded-file-badge');
                    console.log('Total .uploaded-file-badge elements found in vacant_notice:', existingBadges.length);
                    
                    // Normalize file names for comparison (remove extra spaces, convert to lowercase)
                    const normalizeFileName = (name) => {
                        return name.toLowerCase().trim().replace(/\s+/g, ' ');
                    };
                    
                    const existingFileNames = Array.from(existingBadges)
                        .filter(el => {
                            // Check if element is visible
                            const style = window.getComputedStyle(el);
                            const isVisible = style.display !== 'none' && 
                                            style.visibility !== 'hidden' && 
                                            el.offsetParent !== null;
                            return isVisible;
                        })
                        .map(badge => {
                            const nameEl = badge.querySelector('.file-name');
                            const fileName = nameEl ? nameEl.textContent.trim() : '';
                            const normalized = normalizeFileName(fileName);
                            console.log('Visible existing file in vacant_notice:', fileName, '-> normalized:', normalized);
                            return normalized;
                        })
                        .filter(name => name);
                    
                    const normalizedFileName = normalizeFileName(file.name);
                    console.log('Checking vacant notice:', file.name, '-> normalized:', normalizedFileName);
                    console.log('Existing files in vacant_notice (normalized):', existingFileNames);
                    
                    if (existingFileNames.includes(normalizedFileName)) {
                        alert(`⚠️ Duplicate file detected in Notice Document section!\n\nFile "${file.name}" is already uploaded.\n\nPlease remove the existing file first.`);
                        this.value = '';
                        return;
                    } else {
                        console.log('✅ No duplicates found in vacant_notice section');
                    }
                } else {
                    console.warn('⚠️ vacantNoticeFilesContainer not found, skipping duplicate check');
                }
                
                // Validate file type (PDF only for notice document)
                if (file.type !== 'application/pdf') {
                    alert('Please upload a PDF file.');
                    this.value = '';
                    return;
                }
                
                // Validate file size (max 10MB)
                if (file.size > 10 * 1024 * 1024) {
                    alert('File size cannot exceed 10MB.');
                    this.value = '';
                    return;
                }
                
                // Show loading state
                if (uploadContent) {
                    uploadContent.innerHTML = `
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="animate-spin">
                            <circle cx="12" cy="12" r="10"/>
                            <path d="M12 6v6l4 2"/>
                        </svg>
                        <span>Uploading...</span>
                        <small>Please wait</small>
                    `;
                    uploadArea.style.pointerEvents = 'none';
                    uploadArea.style.opacity = '0.7';
                }
                
                try {
                    const formData = new FormData();
                    formData.append('file', file);
                    formData.append('post_id', postId);
                    formData.append('document_type', 'vacant_notice');
                    
                    const response = await fetch('../legal_papers/upload_rpr_insurance_api.php', {
                        method: 'POST',
                        body: formData
                    });
                    
                    const data = await response.json();
                    
                    // Reset input
                    this.value = '';
                    
                    // Restore upload area
                    if (uploadArea && uploadContent) {
                        uploadContent.innerHTML = `
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                <polyline points="14 2 14 8 20 8"/>
                            </svg>
                            <span>Click to upload notice document</span>
                            <small>or drag and drop</small>
                        `;
                        uploadArea.style.pointerEvents = 'auto';
                        uploadArea.style.opacity = '1';
                    }
                    
                    if (data.success) {
                        // Add badge immediately (real-time update)
                        if (vacantNoticeFilesContainer && typeof createFileBadge === 'function') {
                            const badge = createFileBadge(data.doc_id || data.file_id, file.name, 'vacant_notice');
                            badge.style.opacity = '0';
                            badge.style.transform = 'translateY(-10px)';
                            vacantNoticeFilesContainer.appendChild(badge);
                            // Animate in
                            setTimeout(() => {
                                badge.style.transition = 'opacity 0.3s ease, transform 0.3s ease';
                                badge.style.opacity = '1';
                                badge.style.transform = 'translateY(0)';
                            }, 10);
                            console.log('✅ File badge added in real-time:', file.name);
                        }
                        
                        // Trigger auto-save after successful upload
                        if (typeof triggerAutoSave === 'function') {
                            setTimeout(() => {
                                triggerAutoSave();
                                console.log('💾 Auto-save triggered after vacant notice upload');
                            }, 500);
                        }
                    } else {
                        // Check if it's a duplicate error from server
                        if (data.message && (data.message.includes('Duplicate') || data.message.includes('duplicate') || data.message.includes('already'))) {
                            alert(`⚠️ Duplicate file detected!\n\nFile "${file.name}" is already uploaded on the server.\n\nPlease remove the existing file first.`);
                        } else {
                            alert('Upload failed: ' + (data.message || 'Unknown error'));
                        }
                    }
                } catch (error) {
                    console.error('Upload error:', error);
                    alert('An error occurred during upload.');
                    
                    // Restore upload area
                    if (uploadArea && uploadContent) {
                        uploadContent.innerHTML = `
                            <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                <polyline points="14 2 14 8 20 8"/>
                            </svg>
                            <span>Click to upload notice document</span>
                            <small>or drag and drop</small>
                        `;
                        uploadArea.style.pointerEvents = 'auto';
                        uploadArea.style.opacity = '1';
                    }
                }
            }
        });
    }
    
    // File Upload Function
    // Helper function to save form state before file upload
    async function saveFormStateBeforeUpload() {
        try {
            // Get current land_title_status if exists
            const landTitleStatusRadio = document.querySelector('input[name="land_title_status"]:checked');
            if (landTitleStatusRadio) {
                const saveData = {
                    post_id: postId,
                    land_title_status: landTitleStatusRadio.value
                };
                
                // Save only land_title_status silently
                await fetch('api/save_step4.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify(saveData)
                });
                console.log('✅ Form state saved before upload');
            }
        } catch (error) {
            // Silent fail - don't block upload if save fails
            console.warn('Could not save form state before upload:', error);
        }
    }
    
    async function handleFileUpload(input, documentType, fileParam = null) {
        const file = fileParam || input.files[0];
        if (!file) return;
        
        // Validate file type
        if (file.type !== 'application/pdf') {
            alert('PDF files only.');
            input.value = '';
            return;
        }
        
        // Validate file size (max 10MB)
        if (file.size > 10 * 1024 * 1024) {
            alert('File size cannot exceed 10MB.');
            input.value = '';
            return;
        }
        
        // Check for duplicate file names
        const fileName = file.name;
        
        // Map document types to container IDs
        const containerIdMap = {
            'rpr_title_insurance': 'rprFilesContainer',
            'city_compliance': 'cityComplianceFilesContainer',
            'land_title': 'landTitleFilesContainer',
            'condo_land_title': 'condoLandTitleFilesContainer',
            'condo_plan': 'condoPlanFilesContainer',
            'condo_estoppel': 'condoEstoppelFilesContainer',
            'condo_bylaws': 'condoBylawsFilesContainer',
            'condo_financial': 'condoFinancialFilesContainer',
            'condo_reserve_fund': 'condoReserveFundFilesContainer',
            'condo_insurance': 'condoInsuranceFilesContainer',
            'condo_management_agreement': 'condoManagementAgreementFilesContainer',
            'condo_parking_storage': 'condoParkingStorageFilesContainer',
            'condo_parking_title': 'condoParkingTitleFilesContainer',
            'condo_parking_lease': 'condoParkingLeaseFilesContainer',
            'energy_equipment_docs': 'energyEquipmentDocsContainer'
        };
        
        const containerId = containerIdMap[documentType] || null;
        
        if (containerId) {
            const container = document.getElementById(containerId);
            if (container) {
                const existingBadges = container.querySelectorAll('.uploaded-file-badge');
                for (const badge of existingBadges) {
                    const existingFileName = badge.querySelector('.file-name')?.textContent?.trim();
                    if (existingFileName && existingFileName.toLowerCase() === fileName.toLowerCase()) {
                        alert(`⚠️ Duplicate file detected!\n\nFile "${fileName}" is already uploaded.\n\nPlease select a different file or remove the existing one first.`);
                        input.value = '';
                        return;
                    }
                }
            }
        }
        
        // Save current form state (especially radio buttons) before upload
        if (documentType === 'land_title') {
            await saveFormStateBeforeUpload();
        }
        
        // Show loading
        const uploadArea = input.closest('.upload-area');
        const uploadContent = uploadArea?.querySelector('.upload-content');
        if (uploadContent) {
            const originalContent = uploadContent.innerHTML;
            uploadContent.innerHTML = `
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" class="animate-spin">
                    <circle cx="12" cy="12" r="10"/>
                    <path d="M12 6v6l4 2"/>
                </svg>
                <span>Uploading...</span>
                <small>Please wait</small>
            `;
            uploadArea.style.pointerEvents = 'none';
            uploadArea.style.opacity = '0.7';
        }
        
        // Create FormData
        const formData = new FormData();
        formData.append('file', file);
        formData.append('post_id', postId);
        formData.append('document_type', documentType);
        
        try {
            const response = await fetch('../legal_papers/upload_rpr_insurance_api.php', {
                method: 'POST',
                body: formData
            });
            
            const data = await response.json();
            
            console.log('📥 Server response:', data);
            
            if (data.success) {
                // Reset upload area
                if (uploadArea && uploadContent) {
                    uploadContent.innerHTML = `
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                            <polyline points="14 2 14 8 20 8"/>
                            <line x1="16" y1="13" x2="8" y2="13"/>
                            <line x1="16" y1="17" x2="8" y2="17"/>
                            <polyline points="10 9 9 9 8 9"/>
                        </svg>
                        <span>Click to upload PDF</span>
                        <small>or drag and drop</small>
                    `;
                    uploadArea.style.pointerEvents = 'auto';
                    uploadArea.style.opacity = '1';
                }
                
                // Verify upload was successful and add badge immediately
                const fileName = data.filename || data.original_filename || file.name;
                const docId = data.file_id || data.id || data.document_id;
                
                if (!docId) {
                    console.error('No document ID returned from server:', data);
                    alert('File uploaded but no document ID received. Please refresh the page.');
                    return;
                }
                
                // Show success message
                console.log('✅ File uploaded successfully:', fileName, 'ID:', docId);
                
                // Map document types to container IDs
                const containerIdMap = {
                    'rpr_title_insurance': 'rprFilesContainer',
                    'city_compliance': 'cityComplianceFilesContainer',
                    'land_title': 'landTitleFilesContainer',
                    'condo_land_title': 'condoLandTitleFilesContainer',
                    'condo_plan': 'condoPlanFilesContainer',
                    'condo_estoppel': 'condoEstoppelFilesContainer',
                    'condo_bylaws': 'condoBylawsFilesContainer',
                    'condo_financial': 'condoFinancialFilesContainer',
                    'condo_reserve_fund': 'condoReserveFundFilesContainer',
                    'condo_insurance': 'condoInsuranceFilesContainer',
                    'condo_management_agreement': 'condoManagementAgreementFilesContainer',
                    'condo_parking_storage': 'condoParkingStorageFilesContainer',
                    'condo_parking_title': 'condoParkingTitleFilesContainer',
                    'condo_parking_lease': 'condoParkingLeaseFilesContainer',
                    'energy_equipment_docs': 'energyEquipmentDocsContainer'
                };
                
                const containerId = containerIdMap[documentType];
                
                // Add badge immediately to show uploaded file
                if (containerId) {
                    const container = document.getElementById(containerId);
                    if (container) {
                        // Create and add badge
                        const badge = createFileBadge(docId, fileName, documentType);
                        container.appendChild(badge);
                    }
                }
                
                // Remove required attribute for required condo documents after successful upload
                if (documentType === 'condo_land_title') {
                    const input = document.getElementById('condo_land_title');
                    if (input) {
                        input.removeAttribute('required');
                    }
                } else if (documentType === 'condo_plan') {
                    const input = document.getElementById('condo_plan');
                    if (input) {
                        input.removeAttribute('required');
                    }
                } else if (documentType === 'land_title') {
                    // Remove required attribute for Land Title after successful upload
                    const landTitleDoc = document.getElementById('land_title_doc');
                    if (landTitleDoc) {
                        landTitleDoc.removeAttribute('required');
                        console.log('✅ Removed required attribute from land_title_doc after successful upload');
                    }
                }
                
                // Check and update condo document status if condo document was uploaded
                const condoDocTypes = ['condo_estoppel', 'condo_bylaws', 'condo_financial', 'condo_reserve_fund', 'condo_insurance', 'condo_management_agreement', 'condo_parking_storage'];
                if (condoDocTypes.includes(documentType)) {
                    await checkAndUpdateCondoDocumentStatus();
                }
        } else {
                let errorMsg = 'Upload failed: ' + (data.message || 'Unknown error');
                if (data.error) {
                    errorMsg += '\nDetails: ' + data.error;
                }
                if (data.file && data.line) {
                    errorMsg += '\nLocation: ' + data.file + ':' + data.line;
                }
                console.error('❌ Upload failed:', data);
                alert(errorMsg);
                if (uploadArea && uploadContent) {
                    uploadContent.innerHTML = `
                        <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                            <polyline points="14 2 14 8 20 8"/>
                            <line x1="16" y1="13" x2="8" y2="13"/>
                            <line x1="16" y1="17" x2="8" y2="17"/>
                            <polyline points="10 9 9 9 8 9"/>
                        </svg>
                        <span>Click to upload PDF</span>
                        <small>or drag and drop</small>
                    `;
                    uploadArea.style.pointerEvents = 'auto';
                    uploadArea.style.opacity = '1';
                }
            }
        } catch (error) {
            console.error('❌ Upload error:', error);
            alert('An error occurred during upload: ' + error.message);
            if (uploadArea && uploadContent) {
                uploadContent.innerHTML = `
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                        <polyline points="14 2 14 8 20 8"/>
                        <line x1="16" y1="13" x2="8" y2="13"/>
                        <line x1="16" y1="17" x2="8" y2="17"/>
                        <polyline points="10 9 9 9 8 9"/>
                    </svg>
                    <span>Click to upload PDF</span>
                    <small>or drag and drop</small>
                `;
                uploadArea.style.pointerEvents = 'auto';
                uploadArea.style.opacity = '1';
            }
        }
        
        // Reset input
        input.value = '';
    }
    
    // Delete Document Handler
    const deleteButtons = document.querySelectorAll('.btn-delete');
    deleteButtons.forEach(button => {
        button.addEventListener('click', async function() {
            if (!confirm('Delete this document?')) {
            return;
        }
        
            const docId = this.dataset.docId;
            
            try {
                const response = await fetch('../legal_papers/delete_rpr_insurance_api.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        file_id: docId
                    })
                });
                
                const data = await response.json();
                
                if (data.success) {
                    location.reload();
                } else {
                    alert('Delete failed: ' + (data.message || 'Unknown error'));
                }
            } catch (error) {
                console.error('Delete error:', error);
                alert('An error occurred during deletion.');
            }
        });
    });
    
    // Create file badge element with white background and green text (matching second image)
    // Make it globally accessible
    window.createFileBadge = function(docId, fileName, documentType) {
        const badge = document.createElement('div');
        badge.className = 'uploaded-file-badge';
        badge.setAttribute('data-doc-id', docId);
        
        // Apply white background with green text style (like second image)
        badge.style.cssText = `
            display: inline-flex;
            align-items: center;
            gap: 10px;
            padding: 10px 14px;
            background: #ffffff;
            border: none;
            border-radius: 8px;
            font-size: 14px;
            font-weight: 500;
            color: #166534;
            transition: all 0.2s ease;
            max-width: 100%;
            margin-top: 8px;
        `;
        
        // Add hover effects (subtle)
        badge.onmouseover = function() {
            this.style.background = '#f9fafb';
            this.style.transform = 'translateY(-1px)';
        };
        
        badge.onmouseout = function() {
            this.style.background = '#ffffff';
            this.style.transform = 'translateY(0)';
        };
        
        badge.innerHTML = `
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink: 0; color: #166534;">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                <polyline points="14 2 14 8 20 8"/>
            </svg>
            <span class="file-name" style="flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: #166534;">${escapeHtml(fileName)}</span>
            <button type="button" class="btn-delete-file" data-doc-id="${docId}" data-document-type="${documentType}" onclick="deleteUploadedFile(this)" style="
                display: inline-flex;
                align-items: center;
                justify-content: center;
                width: 24px;
                height: 24px;
                padding: 0;
                margin-left: 8px;
                background: transparent;
                border: none;
                border-radius: 6px;
                color: #374151;
                font-size: 18px;
                font-weight: 600;
                line-height: 1;
                cursor: pointer;
                transition: all 0.2s ease;
                flex-shrink: 0;
            " onmouseover="this.style.background='#fee2e2'; this.style.color='#dc2626'; this.style.transform='scale(1.1)';" onmouseout="this.style.background='transparent'; this.style.color='#374151'; this.style.transform='scale(1)';">
                ×
            </button>
        `;
        return badge;
    }
    
    // Escape HTML to prevent XSS
    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
    
    // Check and update condo document status
    async function checkAndUpdateCondoDocumentStatus() {
        try {
            const response = await fetch('../api/check_condo_document_status.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    post_id: postId
                })
            });
            
            const data = await response.json();
            if (data.success && data.all_required_uploaded) {
                // Update status badge if exists
                const statusBadge = document.querySelector('[data-status-badge]');
                if (statusBadge) {
                    statusBadge.textContent = '✓ Ready to Close';
                    statusBadge.style.background = '#dcfce7';
                    statusBadge.style.color = '#166534';
                }
                // Also reload to show updated status
                setTimeout(() => {
                    location.reload();
                }, 500);
            } else if (data.success && !data.all_required_uploaded) {
                // Update status badge to show pending
                const statusBadge = document.querySelector('[data-status-badge]');
                if (statusBadge) {
                    statusBadge.textContent = '⚠ Pending Documents';
                    statusBadge.style.background = '#fef3c7';
                    statusBadge.style.color = '#92400e';
                }
            }
        } catch (error) {
            console.error('Error checking condo document status:', error);
        }
    }
    
    // Global delete function for badges
    window.deleteUploadedFile = async function(button) {
        if (!confirm('Delete this document?')) {
            return;
        }
        
        const docId = button.getAttribute('data-doc-id');
        const documentType = button.getAttribute('data-document-type');
        const badge = button.closest('.uploaded-file-badge');
        
        // Disable button immediately to prevent multiple clicks
        if (button) {
            button.disabled = true;
            button.style.opacity = '0.5';
            button.style.cursor = 'not-allowed';
        }
        
        try {
            const response = await fetch('../legal_papers/delete_rpr_insurance_api.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    file_id: parseInt(docId, 10)
                })
            });
            
            const data = await response.json();
            console.log('🗑️ Delete response:', data);
            
            if (data.success && data.db_deleted) {
                // Remove badge immediately with animation (real-time update)
                if (badge && badge.parentNode) {
                    badge.style.transition = 'opacity 0.3s ease, transform 0.3s ease';
                    badge.style.opacity = '0';
                    badge.style.transform = 'translateX(-10px)';
                    setTimeout(() => {
                        badge.remove();
                        console.log('✅ File badge removed in real-time:', documentType, 'File ID:', docId);
                    }, 300);
                }
                
                // Re-add required attribute for required condo documents if no files remain
                if (documentType === 'condo_land_title') {
                    const container = document.getElementById('condoLandTitleFilesContainer');
                    const input = document.getElementById('condo_land_title');
                    if (container && input) {
                        const remainingBadges = container.querySelectorAll('.uploaded-file-badge');
                        if (remainingBadges.length === 0) {
                            input.setAttribute('required', 'required');
                        }
                    }
                } else if (documentType === 'condo_plan') {
                    const container = document.getElementById('condoPlanFilesContainer');
                    const input = document.getElementById('condo_plan');
                    if (container && input) {
                        const remainingBadges = container.querySelectorAll('.uploaded-file-badge');
                        if (remainingBadges.length === 0) {
                            input.setAttribute('required', 'required');
                        }
                    }
                } else if (documentType === 'land_title') {
                    // Re-add required attribute for Land Title if no files remain and "I have Land Title document available" is selected
                    const container = document.getElementById('landTitleFilesContainer');
                    const landTitleDoc = document.getElementById('land_title_doc');
                    const landTitleHas = document.getElementById('land_title_has');
                    
                    if (container && landTitleDoc && landTitleHas && landTitleHas.checked) {
                        const remainingBadges = container.querySelectorAll('.uploaded-file-badge');
                        if (remainingBadges.length === 0) {
                            landTitleDoc.setAttribute('required', 'required');
                            console.log('✅ Re-added required attribute to land_title_doc after file deletion');
                        }
                    }
                }
                
                // Trigger auto-save after successful deletion
                if (typeof triggerAutoSave === 'function') {
                    setTimeout(() => {
                        triggerAutoSave();
                        console.log('💾 Auto-save triggered after file deletion:', documentType);
                    }, 500);
                }
                
                // Check and update condo document status if condo document was deleted
                const condoDocTypes = ['condo_estoppel', 'condo_bylaws', 'condo_financial', 'condo_reserve_fund', 'condo_insurance', 'condo_management_agreement', 'condo_parking_storage'];
                if (documentType && condoDocTypes.includes(documentType)) {
                    await checkAndUpdateCondoDocumentStatus();
                }
                
                console.log('✅ File deleted successfully from server. File ID:', docId, 'DB deleted:', data.db_deleted, 'Physical file deleted:', data.file_deleted);
            } else {
                // Re-enable button on failure
                if (button) {
                    button.disabled = false;
                    button.style.opacity = '1';
                    button.style.cursor = 'pointer';
                }
                
                const errorMsg = data.message || 'Unknown error';
                console.error('❌ Delete failed:', errorMsg, data);
                alert('Delete failed: ' + errorMsg + '\n\nPlease refresh the page and try again.');
            }
        } catch (error) {
            console.error('❌ Delete error:', error);
            
            // Re-enable button on error
            if (button) {
                button.disabled = false;
                button.style.opacity = '1';
                button.style.cursor = 'pointer';
            }
            
            alert('An error occurred during deletion.\n\nError: ' + error.message + '\n\nPlease refresh the page and try again.');
        }
    };
    
    // Validation function
    function validateRequiredFields() {
        const errors = [];
        
        // 1. RPR / Title Insurance (Required)
        const rprRadio = document.getElementById('rpr_radio');
        const titleInsuranceRadio = document.getElementById('title_insurance_radio');
        // Only check RPR selection if RPR card is visible
        const rprCard = document.getElementById('rprTitleInsuranceCard');
        const isRprCardVisible = rprCard && 
                                 rprCard.style.display !== 'none' && 
                                 getComputedStyle(rprCard).display !== 'none' &&
                                 rprCard.offsetParent !== null;
        
        if (isRprCardVisible) {
            const rprLaterRadio = document.getElementById('rpr_later_radio');
            const rprSelected = (rprRadio && rprRadio.checked) || 
                               (titleInsuranceRadio && titleInsuranceRadio.checked) || 
                               (rprLaterRadio && rprLaterRadio.checked);
            if (!rprSelected) {
                errors.push('Please select an option for RPR / Title Insurance.');
            }
            
            // If RPR is selected (not "later" and not "title_insurance"), at least one file must be uploaded
            if (rprRadio && rprRadio.checked) {
                const rprFilesContainer = document.getElementById('rprFilesContainer');
                const cityComplianceFilesContainer = document.getElementById('cityComplianceFilesContainer');
                const rprDocInput = document.getElementById('rpr_doc');
                const cityComplianceDocInput = document.getElementById('city_compliance_doc');
                
                // Check if files are uploaded (check containers for uploaded badges)
                const hasRprFile = (rprFilesContainer && rprFilesContainer.querySelectorAll('.uploaded-file-badge').length > 0) ||
                                   (rprDocInput && rprDocInput.files.length > 0);
                const hasComplianceFile = (cityComplianceFilesContainer && cityComplianceFilesContainer.querySelectorAll('.uploaded-file-badge').length > 0) ||
                                         (cityComplianceDocInput && cityComplianceDocInput.files.length > 0);
                
                if (!hasRprFile && !hasComplianceFile) {
                    errors.push('Please upload either RPR or Municipal Compliance document (at least one is required).');
                }
            }
        }
        
        // 2. Condo Documents (Optional - required when offer is received)
        // Note: Land Title and Condominium Plan are now optional at listing creation
        // They will be required when an offer is received
        
        // 3. Estoppel/Status Documents (Condo only - check if condo and required)
        const estoppelCard = document.getElementById('estoppelCard');
        if (estoppelCard && estoppelCard.style.display !== 'none') {
            // Check if files are already uploaded (from PHP rendering)
            const uploadedEstoppelDocs = estoppelCard.querySelectorAll('.uploaded-file');
            // Check if user is selecting new files
            const estoppelInput = document.getElementById('estoppel_doc');
            const hasNewFiles = estoppelInput && estoppelInput.files.length > 0;
            // Check if files exist (either uploaded or being uploaded)
            if (uploadedEstoppelDocs.length === 0 && !hasNewFiles) {
                errors.push('Please upload Estoppel/Status Documents (required for condo properties).');
            }
        }
        
        // 4. Material Latent Defect Disclosure (Required)
        const quickCheckNone = document.querySelector('[name="quick_check"][value="none"]');
        const quickCheckIssues = document.querySelector('[name="quick_check"][value="issues"]');
        const quickCheckSelected = (quickCheckNone && quickCheckNone.checked) || 
                                   (quickCheckIssues && quickCheckIssues.checked);
        if (!quickCheckSelected) {
            errors.push('Please complete Material Latent Defect Disclosure (select "No issues" or "Add issues").');
        }
        
        // 5. Builder Information (if builder is Yes)
        const sellerIsBuilderYes = document.querySelector('[name="seller_is_builder"][value="1"]');
        if (sellerIsBuilderYes && sellerIsBuilderYes.checked) {
            const builderLegalName = document.getElementById('builder_legal_name');
            const gstBusinessNumber = document.getElementById('gst_business_number');
            
            if (!builderLegalName || !builderLegalName.value.trim()) {
                errors.push('Builder Legal Name is required when you are a registered builder.');
            }
            if (!gstBusinessNumber || !gstBusinessNumber.value.trim()) {
                errors.push('GST Business Number is required when you are a registered builder.');
            }
        }
        
        // 6. Lawyer Selection (if dropdown or manual is selected)
        const lawyerSelectionMode = document.querySelector('[name="lawyer_selection_mode"]:checked');
        if (lawyerSelectionMode) {
            if (lawyerSelectionMode.value === 'dropdown') {
                const lawyerId = document.getElementById('lawyer_id');
                if (!lawyerId || !lawyerId.value) {
                    errors.push('Please select a lawyer from the list.');
                }
            } else if (lawyerSelectionMode.value === 'manual') {
                // Check all required manual lawyer fields
                const firmName = document.getElementById('manual_lawyer_firm_name');
                const lawyerName = document.getElementById('manual_lawyer_name');
                const workEmail = document.getElementById('manual_lawyer_email');
                const phone = document.getElementById('manual_lawyer_phone');
                const province = document.getElementById('manual_lawyer_province');
                
                if (!firmName || !firmName.value.trim()) {
                    errors.push('Please enter Firm Name.');
                }
                if (!lawyerName || !lawyerName.value.trim()) {
                    errors.push('Please enter Lawyer Name.');
                }
                if (!workEmail || !workEmail.value.trim()) {
                    errors.push('Please enter Work Email.');
                }
                if (!phone || !phone.value.trim()) {
                    errors.push('Please enter Phone.');
                }
                if (!province || !province.value.trim()) {
                    errors.push('Please enter Province / Law Society.');
                }
            }
        } else {
            // No selection mode selected - lawyer is required
            errors.push('Please select a lawyer/trust holder option.');
        }
        
        // 6. Tenancy Information (if tenant-occupied is selected)
        const tenancyTenant = document.getElementById('tenancy_tenant');
        if (tenancyTenant && tenancyTenant.checked) {
            // If vacant_on_closing, skip tenancy form validation
            const handoverVacant = document.getElementById('handover_vacant');
            if (handoverVacant && handoverVacant.checked) {
                // Only check if vacant_summary is filled
                const vacantSummary = document.getElementById('vacant_summary');
                if (!vacantSummary || !vacantSummary.value.trim()) {
                    errors.push('Please provide a summary statement confirming that there are no tenants.');
                }
                // Skip all other tenancy form field validations - don't validate lease_type, tenant_count, etc.
            } else {
                // If assume_on_closing, validate all tenancy form fields
                const handoverAssume = document.getElementById('handover_assume');
                if (handoverAssume && handoverAssume.checked) {
                
                // Lease Type
                const leaseType = document.getElementById('lease_type');
                if (!leaseType || !leaseType.value) {
                    errors.push('Please select Lease Type.');
                }
                
                // Tenant Count
                const tenantCount = document.getElementById('tenant_count');
                if (!tenantCount || !tenantCount.value || parseInt(tenantCount.value) < 1) {
                    errors.push('Please enter Number of Tenants (minimum 1).');
                }
                
                // Lease Start Date
                const leaseStart = document.getElementById('lease_start');
                if (!leaseStart || !leaseStart.value) {
                    errors.push('Please enter Lease Start Date.');
                }
                
                // Rent Amount
                const rentAmount = document.getElementById('rent_amount');
                if (!rentAmount || !rentAmount.value || parseFloat(rentAmount.value) <= 0) {
                    errors.push('Please enter Monthly Rent Amount.');
                }
                
                // Payment Frequency
                const rentFrequency = document.getElementById('rent_frequency');
                if (!rentFrequency || !rentFrequency.value) {
                    errors.push('Please select Payment Frequency.');
                }
                
                // Security Deposit
                const depositAmount = document.getElementById('deposit_amount');
                if (!depositAmount || !depositAmount.value || parseFloat(depositAmount.value) < 0) {
                    errors.push('Please enter Security Deposit Amount.');
                }
                }
            }
        }
        
        // 7. Validate included/excluded items (must check items or "Not Applicable")
        // Only validate if the sections are visible (not hidden)
        const includedNA = document.getElementById('included_items_na');
        const excludedNA = document.getElementById('excluded_items_na');
        
        // Check if included unattached goods section is visible
        const unattachedGoodsList = document.getElementById('unattached-goods-list');
        const unattachedSection = unattachedGoodsList ? unattachedGoodsList.closest('.form-section') : null;
        const isUnattachedSectionVisible = unattachedSection && 
            window.getComputedStyle(unattachedSection).display !== 'none';
        
        // For included items - only validate if section is visible
        if (isUnattachedSectionVisible) {
            const unattachedItems = unattachedGoodsList ? unattachedGoodsList.querySelectorAll('.item-form-card').length : 0;
            if (!includedNA?.checked && unattachedItems === 0) {
                // Check if quick add section was opened (user acknowledged they need to add items)
                const unattachedQuickAddSection = document.getElementById('unattachedQuickAddSection');
                const toggleUnattachedBtn = document.getElementById('toggleUnattachedQuickAdd');
                const wasQuickAddOpened = (unattachedQuickAddSection && unattachedQuickAddSection.style.display !== 'none') ||
                                         (toggleUnattachedBtn && toggleUnattachedBtn.classList.contains('active'));
                
                if (!wasQuickAddOpened) {
                    // User hasn't indicated they want to add items or mark as NA
                    errors.push('Please click "This applies to me" to add included items, or check "Not Applicable" if you have no included unattached goods.');
                }
            }
        }
        
        // Check if excluded attached goods section is visible
        const attachedGoodsList = document.getElementById('attached-goods-list');
        const attachedSection = attachedGoodsList ? attachedGoodsList.closest('.form-section') : null;
        const isAttachedSectionVisible = attachedSection && 
            window.getComputedStyle(attachedSection).display !== 'none';
        
        // For excluded items - only validate if section is visible
        if (isAttachedSectionVisible) {
            const attachedItems = attachedGoodsList ? attachedGoodsList.querySelectorAll('.item-form-card').length : 0;
            if (!excludedNA?.checked && attachedItems === 0) {
                // Check if quick add section was opened
                const attachedQuickAddSection = document.getElementById('attachedQuickAddSection');
                const toggleAttachedBtn = document.getElementById('toggleAttachedQuickAdd');
                const wasQuickAddOpened = (attachedQuickAddSection && attachedQuickAddSection.style.display !== 'none') ||
                                         (toggleAttachedBtn && toggleAttachedBtn.classList.contains('active'));
                
                if (!wasQuickAddOpened) {
                    errors.push('Please click "This applies to me" to add excluded items, or check "Not Applicable" if you have no excluded attached goods.');
                }
            }
        }
        
        // 8. Legal Description validation (Plan / Block / Lot)
        const legalDescriptionSection = document.getElementById('legal-description-section');
        const isLegalDescriptionSectionVisible = legalDescriptionSection && 
                                                 legalDescriptionSection.style.display !== 'none' && 
                                                 getComputedStyle(legalDescriptionSection).display !== 'none' &&
                                                 legalDescriptionSection.offsetParent !== null;
        
        if (isLegalDescriptionSectionVisible) {
            const legalDescriptionLaterCheckbox = document.getElementById('legal_description_later');
            const planInput = document.getElementById('property_legal_plan');
            const blockInput = document.getElementById('property_legal_block');
            const lotInput = document.getElementById('property_legal_lot');
            
            // Only validate if checkbox exists (not disabled by should_disable_legal_description)
            if (legalDescriptionLaterCheckbox) {
                // If "I will provide later" is NOT checked, all fields must be filled
                if (!legalDescriptionLaterCheckbox.checked) {
                    // Check if fields are disabled (should not happen if checkbox is unchecked, but check anyway)
                    const isPlanDisabled = planInput && planInput.disabled;
                    const isBlockDisabled = blockInput && blockInput.disabled;
                    const isLotDisabled = lotInput && lotInput.disabled;
                    
                    // Only validate if fields are not disabled
                    if (!isPlanDisabled && !isBlockDisabled && !isLotDisabled) {
                        const planValue = planInput ? planInput.value.trim() : '';
                        const blockValue = blockInput ? blockInput.value.trim() : '';
                        const lotValue = lotInput ? lotInput.value.trim() : '';
                        
                        if (!planValue || !blockValue || !lotValue) {
                            errors.push('Please fill in all Legal Description fields (Plan, Block, and Lot) or check "I will provide later".');
                        }
                    }
                }
            }
        }
        
        // 9. Land Title Document validation (Required when "I have Land Title document available" is selected)
        const landTitleHas = document.getElementById('land_title_has');
        const landTitleLater = document.getElementById('land_title_later');
        const landTitleUploadArea = document.getElementById('landTitleUploadArea');
        
        // Check if Land Title section is visible
        const isLandTitleSectionVisible = landTitleUploadArea && 
                                          landTitleUploadArea.style.display !== 'none' && 
                                          getComputedStyle(landTitleUploadArea).display !== 'none' &&
                                          landTitleUploadArea.offsetParent !== null;
        
        if (isLandTitleSectionVisible && landTitleHas && landTitleHas.checked) {
            // Check if files are uploaded (check container for uploaded badges)
            const landTitleFilesContainer = document.getElementById('landTitleFilesContainer');
            const landTitleDoc = document.getElementById('land_title_doc');
            
            const hasUploadedFile = landTitleFilesContainer && 
                                   landTitleFilesContainer.querySelectorAll('.uploaded-file-badge').length > 0;
            const hasNewFile = landTitleDoc && landTitleDoc.files.length > 0;
            
            if (!hasUploadedFile && !hasNewFile) {
                errors.push('Please upload Land Title document (required when "I have Land Title document available" is selected).');
            }
        }
        
        return errors;
    }
    
    // Next Button Click Handler
    const nextBtn = document.getElementById('nextBtn');
    if (nextBtn) {
        console.log('📝 Registering Next Button Click Handler...');
        nextBtn.addEventListener('click', function() {
            console.log('🖱️ Next Button Clicked - Triggering form submit');
            // Trigger form submit event
            form.dispatchEvent(new Event('submit', { cancelable: true, bubbles: true }));
        });
    } else {
        console.error('❌ ERROR: Next button not found!');
    }
    
    // Form Submit Handler
    console.log('📝 Registering Form Submit Handler...');
    form.addEventListener('submit', async function(e) {
        console.log('🔥 FORM SUBMIT HANDLER TRIGGERED');
        e.preventDefault();
        console.log('✅ preventDefault called');
        
        // First, remove required from hidden fields (call the function)
        removeRequiredFromHiddenFields();
        
        // Remove required from all hidden TV options and other hidden fields
        let allRequiredFields = form.querySelectorAll('input[required], select[required], textarea[required]');
        const hiddenFieldsToRemove = [];
        
        allRequiredFields.forEach(field => {
            // Check if field is inside a hidden container
            let isHidden = false;
            let currentElement = field;
            
            // Check parent elements for display:none
            while (currentElement && currentElement !== form) {
                const style = window.getComputedStyle(currentElement);
                if (style.display === 'none' || style.visibility === 'hidden') {
                    isHidden = true;
                    break;
                }
                // Also check inline style
                if (currentElement.style.display === 'none' || currentElement.style.visibility === 'hidden') {
                    isHidden = true;
                    break;
                }
                currentElement = currentElement.parentElement;
            }
            
            // Also check if field itself is not visible
            if (!isHidden && field.offsetParent === null && field.type !== 'hidden') {
                isHidden = true;
            }
            
            // Special check for TV options - find parent container
            if (field.name && field.name.startsWith('tv_option_')) {
                let parent = field.parentElement;
                while (parent && parent !== form) {
                    if (parent.id && parent.id.startsWith('tv-options-')) {
                        const tvOptionsDiv = parent;
                        if (tvOptionsDiv.style.display === 'none' || 
                            getComputedStyle(tvOptionsDiv).display === 'none' ||
                            tvOptionsDiv.offsetParent === null) {
                            isHidden = true;
                        }
                        break;
                    }
                    parent = parent.parentElement;
                }
            }
            
            // Special check for RPR / Title Insurance section - if hidden, remove required
            if (field.name === 'rpr_selection' || field.name === 'title_insurance_cost_bearer') {
                const rprCard = document.getElementById('rprTitleInsuranceCard');
                if (rprCard && (rprCard.style.display === 'none' || getComputedStyle(rprCard).display === 'none' || rprCard.offsetParent === null)) {
                    isHidden = true;
                }
                // Also check if the field itself is disabled
                if (field.disabled) {
                    isHidden = true;
                }
            }
            
            // For radio buttons, if all radios in the group are disabled or hidden, remove required from all
            if (field.type === 'radio' && field.name === 'rpr_selection') {
                const rprCard = document.getElementById('rprTitleInsuranceCard');
                if (rprCard && (rprCard.style.display === 'none' || getComputedStyle(rprCard).display === 'none' || rprCard.offsetParent === null)) {
                    // Remove required from all radio buttons in this group
                    const allRprRadios = form.querySelectorAll(`input[name="${field.name}"]`);
                    allRprRadios.forEach(radio => {
                        radio.removeAttribute('required');
                    });
                    isHidden = true;
                }
            }
            
            // Special check for Land Title section - if hidden, remove required
            if (field.name === 'land_title_status' || field.id === 'land_title_doc') {
                const landTitleCard = document.querySelector('.document-upload-card[style*="display: none"]');
                if (landTitleCard && field.closest('.document-upload-card') === landTitleCard) {
                    isHidden = true;
                }
            }
            
            // Special check for Legal Description section - if hidden, remove required
            if (field.name === 'property_legal_plan' || field.name === 'property_legal_block' || field.name === 'property_legal_lot') {
                const legalDescSection = document.getElementById('legal-description-section');
                if (legalDescSection && (legalDescSection.style.display === 'none' || getComputedStyle(legalDescSection).display === 'none' || legalDescSection.offsetParent === null)) {
                    isHidden = true;
                }
            }
            
            // Special check for tenancy details section - if hidden, remove required
            if (field.id && ['lease_type', 'tenant_count', 'lease_start', 'rent_amount', 'rent_frequency', 'deposit_amount'].includes(field.id)) {
                const tenancyDetailsSection = document.getElementById('tenancyDetailsSection');
                const tenancyDetailsForm = document.getElementById('tenancyDetailsForm');
                const handoverVacant = document.getElementById('handover_vacant');
                
                // Check if tenancyDetailsSection or tenancyDetailsForm is hidden
                if (tenancyDetailsSection && (tenancyDetailsSection.style.display === 'none' || getComputedStyle(tenancyDetailsSection).display === 'none')) {
                    isHidden = true;
                }
                if (tenancyDetailsForm && (tenancyDetailsForm.style.display === 'none' || getComputedStyle(tenancyDetailsForm).display === 'none')) {
                    isHidden = true;
                }
                
                // Also check if handover type is 'vacant_on_closing'
                if (handoverVacant && handoverVacant.checked) {
                    isHidden = true;
                }
                
                // If hidden, also remove min/max constraints and clear value for number fields
                if (isHidden && field.type === 'number') {
                    field.removeAttribute('min');
                    field.removeAttribute('max');
                    if (field.value === '0' || field.value === '') {
                        field.value = '';
                    }
                }
            }
            
            if (isHidden) {
                hiddenFieldsToRemove.push(field);
                field.removeAttribute('required');
            }
        });
        
        // Check HTML5 validation after removing required from hidden fields
        console.log('🔍 Checking form validity...');
        
        // Force remove required from all RPR radio buttons if RPR card is hidden
        const rprCard = document.getElementById('rprTitleInsuranceCard');
        if (rprCard && (rprCard.style.display === 'none' || getComputedStyle(rprCard).display === 'none' || rprCard.offsetParent === null)) {
            const allRprRadios = form.querySelectorAll('input[name="rpr_selection"]');
            allRprRadios.forEach(radio => {
                radio.removeAttribute('required');
                radio.disabled = true;
            });
            console.log('✅ Removed required from all RPR radio buttons');
        }
        
        // First, check validity
        const isFormValid = form.checkValidity();
        
        // Collect invalid fields AFTER checking validity (only visible fields)
        const invalidFields = [];
        if (!isFormValid) {
            // Re-query required fields after removing hidden ones
            allRequiredFields = form.querySelectorAll('input[required], select[required], textarea[required]');
            allRequiredFields.forEach(field => {
                // Only check visible fields
                let isVisible = true;
                let currentElement = field;
                
                while (currentElement && currentElement !== form) {
                    const style = window.getComputedStyle(currentElement);
                    if (style.display === 'none' || style.visibility === 'hidden') {
                        isVisible = false;
                        break;
                    }
                    if (currentElement.style.display === 'none' || currentElement.style.visibility === 'hidden') {
                        isVisible = false;
                        break;
                    }
                    currentElement = currentElement.parentElement;
                }
                
                if (isVisible && field.offsetParent !== null && !field.validity.valid) {
                    const fieldName = field.name || field.id;
                    let fieldLabel = '';
                    
                    // Try to find label
                    const label = field.closest('.form-group')?.querySelector('label');
                    if (label) {
                        fieldLabel = label.textContent.trim().replace(/\s*\*$/, '');
                    } else {
                        // Try to find placeholder or name
                        fieldLabel = field.placeholder || fieldName;
                    }
                    
                    // Map field names to user-friendly labels
                    const fieldLabelMap = {
                        'lawyer_id': 'Please select a lawyer',
                        'manual_lawyer_firm_name': 'Firm Name',
                        'manual_lawyer_name': 'Lawyer Name',
                        'manual_lawyer_email': 'Work Email',
                        'manual_lawyer_phone': 'Phone',
                        'manual_lawyer_province': 'Province / Law Society'
                    };
                    
                    // Use mapped label if available, otherwise use found label
                    if (fieldLabelMap[fieldName]) {
                        fieldLabel = fieldLabelMap[fieldName];
                    }
                    
                    invalidFields.push({
                        field: field,
                        label: fieldLabel || fieldName,
                        message: field.validationMessage || `Please fill in ${fieldLabel || fieldName}`
                    });
                }
            });
        }
        
        // Restore required attributes
        hiddenFieldsToRemove.forEach(field => {
            field.setAttribute('required', 'required');
        });
        
        // If form is invalid, show errors
        if (!isFormValid) {
            console.warn('⚠️ Form validation failed! Invalid fields:', invalidFields.length);
            // Show detailed error message
            if (invalidFields.length > 0) {
                let errorMessage = 'Please complete the following required fields:\n\n';
                invalidFields.forEach((item, index) => {
                    errorMessage += `${index + 1}. ${item.label}\n`;
                    console.warn(`  - ${item.label}: ${item.message}`);
                });
                alert(errorMessage);
                
                // Scroll to first invalid field
                const firstInvalid = invalidFields[0].field;
                if (firstInvalid) {
                    firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    setTimeout(() => {
                        try {
                            firstInvalid.focus();
                        } catch (e) {
                            // Field might not be focusable, try to show it
                            const container = firstInvalid.closest('.form-section, .form-group, .document-upload-card');
                            if (container) {
                                container.style.display = 'block';
                                firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            }
                        }
                    }, 100);
                }
            } else {
                // No visible invalid fields found, but form.checkValidity() returned false
                // This might be due to hidden fields - try to find and show the first invalid field
                const firstInvalid = form.querySelector(':invalid');
                if (firstInvalid) {
                    // Check if it's visible
                    const style = window.getComputedStyle(firstInvalid);
                    if (style.display !== 'none' && style.visibility !== 'hidden' && firstInvalid.offsetParent !== null) {
                        firstInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        try {
                            firstInvalid.focus();
                        } catch (e) {
                            // Field might not be focusable
                        }
                        form.reportValidity();
                    } else {
                        // Field is hidden, skip HTML5 validation and proceed to custom validation
                        console.log('⚠️ Invalid field is hidden, skipping HTML5 validation');
                    }
                } else {
                    // No invalid field found, proceed to custom validation
                    console.log('⚠️ No invalid field found, proceeding to custom validation');
                }
            }
            // Only return if we have visible invalid fields
            if (invalidFields.length > 0) {
                return;
            }
        }
        
        // Then validate custom required fields
        const validationErrors = validateRequiredFields();
        if (validationErrors.length > 0) {
            alert('Please complete all required fields:\n\n' + validationErrors.join('\n'));
            // Try to scroll to first error
            // Check if RPR upload error exists
            const hasRprUploadError = validationErrors.some(error => error.includes('RPR or Municipal Compliance'));
            if (hasRprUploadError) {
                const rprUploadSection = document.getElementById('rprUploadSection');
                if (rprUploadSection) {
                    rprUploadSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
            } else if (validationErrors.some(error => error.includes('Legal Description'))) {
                // Scroll to legal description section if there's a legal description error
                const legalDescriptionSection = document.getElementById('legal-description-section');
                if (legalDescriptionSection) {
                    legalDescriptionSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    // Try to focus on the first empty field
                    const planInput = document.getElementById('property_legal_plan');
                    const blockInput = document.getElementById('property_legal_block');
                    const lotInput = document.getElementById('property_legal_lot');
                    const firstEmptyField = [planInput, blockInput, lotInput].find(input => input && !input.value.trim() && !input.disabled);
                    if (firstEmptyField) {
                        setTimeout(() => {
                            firstEmptyField.focus();
                        }, 300);
                    }
                }
            } else if (validationErrors.some(error => error.includes('Land Title'))) {
                // Scroll to Land Title section if there's a Land Title error
                const landTitleUploadArea = document.getElementById('landTitleUploadArea');
                if (landTitleUploadArea) {
                    landTitleUploadArea.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    // Try to focus on the file input
                    const landTitleDoc = document.getElementById('land_title_doc');
                    if (landTitleDoc) {
                        setTimeout(() => {
                            // Trigger click on the label to open file picker
                            const label = document.querySelector('label[for="land_title_doc"]');
                            if (label) {
                                label.style.outline = '2px solid #dc2626';
                                label.style.outlineOffset = '2px';
                                setTimeout(() => {
                                    label.style.outline = '';
                                }, 2000);
                            }
                        }, 300);
                    }
                }
            } else {
                const firstErrorField = form.querySelector('[name="rpr_selection"], [name="quick_check"], #estoppelCard, #builder_legal_name, #lawyer_id, #trust_holder_info, #handover_vacant, #lease_type');
                if (firstErrorField) {
                    firstErrorField.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    if (firstErrorField.focus) firstErrorField.focus();
                }
            }
            return;
        }
        
        const nextBtn = document.getElementById('nextBtn');
        nextBtn.disabled = true;
        nextBtn.textContent = 'Saving...';
        
        // Ensure all JSON fields are up to date before saving
        if (typeof window.updateItemsJSON === 'function') {
            window.updateItemsJSON();
        }
        if (typeof updateDisclosureJson === 'function') {
            updateDisclosureJson();
        }
        if (typeof updateTenancyJSON === 'function') {
            updateTenancyJSON();
        }
        if (typeof updateAvailabilitySchedulesJSON === 'function') {
            updateAvailabilitySchedulesJSON();
        }
        
        // Collect form data
        console.log('📋 Collecting form data from FormData...');
        const formData = new FormData(form);
        
        // Convert to JSON (handle arrays)
        const data = {};
        const arrays = {};
        let fieldCount = 0;
        formData.forEach((value, key) => {
            fieldCount++;
            if (key !== 'post_id') {
                if (key.endsWith('[]')) {
                    const arrayKey = key.replace('[]', '');
                    if (!arrays[arrayKey]) {
                        arrays[arrayKey] = [];
                    }
                    arrays[arrayKey].push(value);
                } else {
                    data[key] = value;
                }
            }
        });
        console.log(`✓ Collected ${fieldCount} fields from FormData`);
        console.log('📝 Key fields collected:', {
            rpr_selection: data['rpr_selection'] || 'NOT FOUND',
            land_title_status: data['land_title_status'] || 'NOT FOUND',
            title_insurance_cost_bearer: data['title_insurance_cost_bearer'] || 'NOT FOUND',
            lawyer_selection_mode: data['lawyer_selection_mode'] || 'NOT FOUND'
        });
        
        // Add arrays to data
        Object.keys(arrays).forEach(key => {
            data[key] = arrays[key];
        });
        
        // Get seller's conditions (new JSON format)
        const sellerConditionsJson = document.getElementById('seller_conditions_json');
        if (sellerConditionsJson) {
            data['seller_conditions'] = sellerConditionsJson.value;
            console.log('📝 Seller Conditions:', sellerConditionsJson.value ? JSON.parse(sellerConditionsJson.value).length + ' condition(s)' : '[Empty]');
        }
        
        // Backward compatibility: also save old fields if they exist
        const sellerConditionsText = document.getElementById('seller_conditions_text');
        if (sellerConditionsText) {
            data['seller_conditions_text'] = sellerConditionsText.value;
        }
        
        const sellerConditionsDeadline = document.getElementById('seller_conditions_deadline');
        if (sellerConditionsDeadline) {
            data['seller_conditions_deadline'] = sellerConditionsDeadline.value;
        }
        
        // Get JSON values from hidden inputs
        const unattachedGoodsJson = document.getElementById('unattached_goods_json');
        if (unattachedGoodsJson && unattachedGoodsJson.value) {
            data['unattached_goods_json'] = unattachedGoodsJson.value;
        }
        
        const attachedGoodsJson = document.getElementById('attached_goods_exceptions_json');
        if (attachedGoodsJson && attachedGoodsJson.value) {
            data['attached_goods_exceptions_json'] = attachedGoodsJson.value;
            try {
                const parsedData = JSON.parse(attachedGoodsJson.value);
                console.log('📤 Sending attached_goods_exceptions_json:', parsedData.length, 'items');
            } catch (e) {
                console.error('⚠️ Error parsing attached goods JSON:', e);
                console.log('📤 Sending attached_goods_exceptions_json (raw):', attachedGoodsJson.value);
            }
        } else {
            console.warn('⚠️ No attached goods data to send');
        }
        
        // Energy equipment is now handled in step2, not step4
        
        const materialLatentDefectsJson = document.getElementById('material_latent_defects_json');
        if (materialLatentDefectsJson && materialLatentDefectsJson.value) {
            data['material_latent_defects'] = materialLatentDefectsJson.value;
        }
        
        const tenancyInfoJson = document.getElementById('tenancy_info_json');
        if (tenancyInfoJson && tenancyInfoJson.value) {
            data['tenancy_info'] = tenancyInfoJson.value;
        }
        
        // Get availability schedules JSON
        const availabilitySchedulesJson = document.getElementById('availability_schedules_json');
        if (availabilitySchedulesJson && availabilitySchedulesJson.value) {
            data['availability_schedules_json'] = availabilitySchedulesJson.value;
            try {
                const parsedSchedules = JSON.parse(availabilitySchedulesJson.value);
                console.log('📤 Sending availability_schedules_json:', parsedSchedules.length, 'schedule(s)');
            } catch (e) {
                console.error('⚠️ Error parsing availability schedules JSON:', e);
            }
        }
        
        console.log('📦 Preparing to send data to API:', Object.keys(data).length, 'fields');
        console.log('📤 Data sample:', { 
            post_id: postId,
            has_attached_goods: !!data['attached_goods_exceptions_json'],
            has_unattached_goods: !!data['unattached_goods_json'],
            rpr_selection: data['rpr_selection'],
            land_title_status: data['land_title_status']
        });
        
        // Validate all JSON fields before sending
        const jsonFields = ['unattached_goods_json', 'attached_goods_exceptions_json', 'material_latent_defects', 'tenancy_info'];
        for (const field of jsonFields) {
            if (data[field]) {
                try {
                    JSON.parse(data[field]);
                } catch (e) {
                    console.error(`❌ Invalid JSON in ${field}:`, e);
                    console.error('Value:', data[field]);
                    alert(`Error: Invalid data format in ${field.replace(/_/g, ' ')}. Please try again.`);
                    nextBtn.disabled = false;
                    nextBtn.textContent = 'Next';
                    return;
                }
            }
        }
        
        try {
            console.log('🚀 Calling save_step4.php API...');
            const response = await fetch('api/save_step4.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    post_id: postId,
                    ...data
                })
            });
            
            console.log('📨 Response received:', response.status, response.statusText);
            
            // Get the response text first for debugging
            const responseText = await response.text();
            console.log('📄 Raw response text (first 200 chars):', responseText.substring(0, 200));
            console.log('📏 Response text length:', responseText.length);
            
            // Try to parse JSON
            let result;
            try {
                result = JSON.parse(responseText);
            console.log('📋 API Result:', result);
            } catch (jsonError) {
                console.error('❌ JSON Parse Error:', jsonError);
                console.error('📄 Full response text:', responseText);
                alert('Error: Invalid response from server. Please check the console for details.');
                nextBtn.disabled = false;
                nextBtn.textContent = 'Next';
                return;
            }
            
            if (result.success) {
                console.log('✅ Save successful! Redirecting to step 5...');
                // Navigate to step 5 (Choose Selling Plan)
                window.location.href = 'step5.php?draft_id=' + postId;
            } else {
                console.error('❌ Save failed:', result.message);
                alert('Save failed: ' + (result.message || 'Unknown error'));
                nextBtn.disabled = false;
                nextBtn.textContent = 'Next';
            }
        } catch (error) {
            console.error('💥 Exception during save:', error);
            alert('An error occurred while saving.');
            nextBtn.disabled = false;
            nextBtn.textContent = 'Next';
        }
    });
    
    // Save & Exit Button
    const saveExitBtn = document.getElementById('saveExitBtn');
    if (saveExitBtn) {
        saveExitBtn.addEventListener('click', async function() {
            // Ensure all JSON fields are up to date before saving
            if (typeof window.updateItemsJSON === 'function') {
                window.updateItemsJSON();
            }
            // Energy equipment is now handled in step2
            if (typeof updateDisclosureJson === 'function') {
                updateDisclosureJson();
            }
            if (typeof updateTenancyJSON === 'function') {
                updateTenancyJSON();
            }
            
            // Collect current form data
            const formData = new FormData(form);
            const data = {};
            const arrays = {};
            formData.forEach((value, key) => {
                if (key !== 'post_id') {
                    if (key.endsWith('[]')) {
                        const arrayKey = key.replace('[]', '');
                        if (!arrays[arrayKey]) {
                            arrays[arrayKey] = [];
                        }
                        arrays[arrayKey].push(value);
                    } else {
                        data[key] = value;
                    }
                }
            });
            
            // Add arrays to data
            Object.keys(arrays).forEach(key => {
                data[key] = arrays[key];
            });
            
            // Get JSON values from hidden inputs
            const unattachedGoodsJson = document.getElementById('unattached_goods_json');
            if (unattachedGoodsJson && unattachedGoodsJson.value) {
                data['unattached_goods_json'] = unattachedGoodsJson.value;
            }
            
            const attachedGoodsJson = document.getElementById('attached_goods_exceptions_json');
            if (attachedGoodsJson && attachedGoodsJson.value) {
                data['attached_goods_exceptions_json'] = attachedGoodsJson.value;
            }
            
            // Energy equipment is now handled in step2
            
            const materialLatentDefectsJson = document.getElementById('material_latent_defects_json');
            if (materialLatentDefectsJson && materialLatentDefectsJson.value) {
                data['material_latent_defects'] = materialLatentDefectsJson.value;
            }
            
            const tenancyInfoJson = document.getElementById('tenancy_info_json');
            if (tenancyInfoJson && tenancyInfoJson.value) {
                data['tenancy_info'] = tenancyInfoJson.value;
            }
            
            try {
                const response = await fetch('api/save_step4.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        post_id: postId,
                        ...data
                    })
                });
                
                // Get response text first for debugging
                const responseText = await response.text();
                
                let result;
                try {
                    result = JSON.parse(responseText);
                } catch (jsonError) {
                    console.error('❌ JSON Parse Error in Save & Exit:', jsonError);
                    console.error('📄 Response text:', responseText.substring(0, 200));
                    // Still redirect even if parse failed
                    window.location.href = '../my_lists.php';
                    return;
                }
                
                if (result.success) {
                    // Redirect to my_lists
                    window.location.href = '../my_lists.php';
                } else {
                    console.error('Save failed:', result.message);
                    // Still redirect even if save failed
                    window.location.href = '../my_lists.php';
                }
            } catch (error) {
                console.error('Save & Exit error:', error);
                // Still redirect even if error
                window.location.href = '../my_lists.php';
            }
        });
    }
    
    // Toggle builder info container based on seller_is_builder radio
    function toggleBuilderInfo(value) {
        const builderContainer = document.getElementById('builderInfoContainer');
        if (builderContainer) {
            if (value === '1') {
                builderContainer.style.display = 'block';
                // Make required fields required
                const requiredFields = ['builder_legal_name', 'gst_business_number'];
                requiredFields.forEach(fieldId => {
                    const field = document.getElementById(fieldId);
                    if (field) field.required = true;
                });
            } else {
                // When "No" is selected, clear all builder information fields
                const builderFields = [
                    'builder_legal_name',
                    'gst_business_number',
                    'authorized_officer_name',
                    'officer_title',
                    'company_address',
                    'contact_email',
                    'contact_phone'
                ];
                
                builderFields.forEach(fieldId => {
                    const field = document.getElementById(fieldId) || document.querySelector(`[name="${fieldId}"]`);
                    if (field) {
                        field.value = '';
                        if (field.required) {
                            field.required = false;
                        }
                    }
                });
                
                // Hide container
                builderContainer.style.display = 'none';
                
                // Trigger auto-save to save the cleared state
                if (typeof triggerAutoSave === 'function') {
                    setTimeout(() => {
                        triggerAutoSave();
                        console.log('💾 Auto-save triggered after clearing builder information');
                    }, 100);
                }
            }
        }
    }
    
    // Initialize builder info visibility on page load
    const sellerIsBuilderRadios = document.querySelectorAll('[name="seller_is_builder"]');
    sellerIsBuilderRadios.forEach(radio => {
        radio.addEventListener('change', function() {
            toggleBuilderInfo(this.value);
            // Trigger auto-save when builder status changes
            if (typeof triggerAutoSave === 'function') {
                setTimeout(() => triggerAutoSave(), 100);
            }
        });
    });
    
    // Set initial state
    const checkedBuilderRadio = document.querySelector('[name="seller_is_builder"]:checked');
    if (checkedBuilderRadio) {
        toggleBuilderInfo(checkedBuilderRadio.value);
    }
    
    // Handle included/excluded items changes
    function handleItemsChange(type) {
        const isIncluded = type === 'included';
        const checkboxes = document.querySelectorAll(isIncluded ? '.included-item-checkbox' : '.excluded-item-checkbox');
        const otherCheckbox = document.getElementById(isIncluded ? 'included_other_checkbox' : 'excluded_other_checkbox');
        const otherInput = document.getElementById(isIncluded ? 'included_other_input' : 'excluded_other_input');
        const hiddenInput = document.getElementById(isIncluded ? 'unattached_goods_json' : 'attached_goods_exceptions_json');
        const naCheckbox = document.getElementById(isIncluded ? 'included_items_na' : 'excluded_items_na');
        
        if (naCheckbox && naCheckbox.checked) {
            // If "Not Applicable" is checked, don't update
            return;
        }
        
        // Update checked class on card elements
        checkboxes.forEach(cb => {
            const card = cb.closest('.item-checkbox-card');
            if (card) {
                if (cb.checked) {
                    card.classList.add('checked');
                } else {
                    card.classList.remove('checked');
                }
            }
        });
        
        const selectedItems = [];
        checkboxes.forEach(cb => {
            if (cb.checked && cb !== otherCheckbox) {
                selectedItems.push(cb.value);
            }
        });
        
        // Add other items from the list
        const otherItems = otherItemsData[type === 'included' ? 'included' : 'excluded'];
        otherItems.forEach(item => {
            selectedItems.push('Other: ' + item);
        });
        
        // Update hidden input with JSON
        if (hiddenInput) {
            hiddenInput.value = JSON.stringify(selectedItems);
        }
    }
    
    // Handle "Not Applicable" for included items
    function handleIncludedNA(checked) {
        const checkboxes = document.querySelectorAll('.included-item-checkbox');
        const otherInput = document.getElementById('included_other_input');
        const hiddenInput = document.getElementById('unattached_goods_json');
        
        if (checked) {
            // Uncheck all items and disable them
            checkboxes.forEach(cb => {
                cb.checked = false;
                cb.disabled = true;
                const card = cb.closest('.item-checkbox-card');
                if (card) {
                    card.classList.remove('checked');
                    card.classList.add('disabled');
                }
            });
            if (otherInput) {
                otherInput.value = '';
                otherInput.disabled = true;
            }
            if (hiddenInput) {
                hiddenInput.value = JSON.stringify([]);
            }
        } else {
            // Enable all checkboxes
            checkboxes.forEach(cb => {
                cb.disabled = false;
                const card = cb.closest('.item-checkbox-card');
                if (card) {
                    card.classList.remove('disabled');
                }
            });
            if (otherInput) {
                otherInput.disabled = false;
            }
        }
    }
    
    // Handle "Not Applicable" for excluded items
    function handleExcludedNA(checked) {
        const checkboxes = document.querySelectorAll('.excluded-item-checkbox');
        const otherInput = document.getElementById('excluded_other_input');
        const hiddenInput = document.getElementById('attached_goods_exceptions_json');
        
        if (checked) {
            // Uncheck all items and disable them
            checkboxes.forEach(cb => {
                cb.checked = false;
                cb.disabled = true;
                const card = cb.closest('.item-checkbox-card');
                if (card) {
                    card.classList.remove('checked');
                    card.classList.add('disabled');
                }
            });
            if (otherInput) {
                otherInput.value = '';
                otherInput.disabled = true;
            }
            if (hiddenInput) {
                hiddenInput.value = JSON.stringify([]);
            }
                } else {
            // Enable all checkboxes
            checkboxes.forEach(cb => {
                cb.disabled = false;
                const card = cb.closest('.item-checkbox-card');
                if (card) {
                    card.classList.remove('disabled');
                }
            });
            if (otherInput) {
                otherInput.disabled = false;
            }
        }
    }
    
    // Setup card click handlers for all checkbox cards
    document.querySelectorAll('.item-checkbox-card').forEach(card => {
        const checkbox = card.querySelector('input[type="checkbox"]');
        
        if (checkbox) {
            // Initialize checked state on page load
            if (checkbox.checked) {
                card.classList.add('checked');
            }
            
            // Function to update card state and trigger handlers
            const updateCardState = function() {
                // Update visual state immediately
                if (checkbox.checked) {
                    card.classList.add('checked');
                } else {
                    card.classList.remove('checked');
                }
                
                // Trigger items change handler
                if (checkbox.classList.contains('included-item-checkbox')) {
                    handleItemsChange('included');
                } else if (checkbox.classList.contains('excluded-item-checkbox')) {
                    handleItemsChange('excluded');
                }
            };
            
            // Handle checkbox change (from onchange attribute or programmatic change)
            checkbox.addEventListener('change', updateCardState);
            
            // Handle card click to toggle checkbox
        card.addEventListener('click', function(e) {
                // Don't toggle if disabled
                if (checkbox.disabled || card.classList.contains('disabled')) {
                return;
            }
            
                // Prevent default label behavior
                e.preventDefault();
                
                // Toggle checkbox state immediately
                checkbox.checked = !checkbox.checked;
                
                // Update visual state immediately
                updateCardState();
            });
        }
    });
    
    // Store other items arrays
    const otherItemsData = {
        included: [],
        excluded: []
    };
    
    // Initialize other items from existing data
    function initializeOtherItems(type) {
        const hiddenInput = document.getElementById(type === 'included' ? 'unattached_goods_json' : 'attached_goods_exceptions_json');
        if (hiddenInput && hiddenInput.value) {
            try {
                const parsed = JSON.parse(hiddenInput.value);
                
                // Handle different data structures:
                // 1. New format: { items: [...], ... }
                // 2. Old format: [...]
                let items = [];
                if (Array.isArray(parsed)) {
                    items = parsed;
                } else if (parsed && typeof parsed === 'object' && Array.isArray(parsed.items)) {
                    items = parsed.items;
                } else {
                    console.warn('Unexpected data structure for other items:', parsed);
                    items = [];
                }
                
                // Filter out items that start with "Other: " and extract the actual values
                const otherItems = items.filter(item => typeof item === 'string' && item.startsWith('Other: ')).map(item => item.replace('Other: ', ''));
                otherItemsData[type] = otherItems;
                renderOtherItems(type);
            } catch (e) {
                console.error('Error parsing other items:', e);
                otherItemsData[type] = [];
            }
        }
    }
    
    // Render other items list
    function renderOtherItems(type) {
        const listContainer = document.getElementById(`${type}_other_items_list`);
        if (!listContainer) return;
        
        listContainer.innerHTML = '';
        
        otherItemsData[type].forEach((item, index) => {
            const card = document.createElement('div');
            card.className = 'other-item-card';
            card.innerHTML = `
                <span class="other-item-text">${escapeHtml(item)}</span>
                <button type="button" class="other-item-remove-btn" onclick="removeOtherItem('${type}', ${index})"></button>
            `;
            listContainer.appendChild(card);
        });
        
        // Update hidden input
        updateOtherItemsJSON(type);
    }
    
    // Add other item
    window.addOtherItem = function(type) {
        const input = document.getElementById(`${type}_other_input`);
        const checkbox = document.getElementById(`${type}_other_checkbox`);
        const addBtn = document.getElementById(`${type}_other_add_btn`);
        
        if (!input || !checkbox) return;
        
        const value = input.value.trim();
        if (!value) {
            alert('Please enter an item.');
            return;
        }
        
        // Check if already exists
        if (otherItemsData[type].includes(value)) {
            alert('This item is already added.');
            return;
        }
        
        // Add to array
        otherItemsData[type].push(value);
        
        // Clear input
        input.value = '';
        
        // Render list
        renderOtherItems(type);
        
        // Auto-check checkbox
        if (!checkbox.checked) {
            checkbox.checked = true;
            input.disabled = false;
            addBtn.disabled = false;
            const section = input.closest('.other-input-section');
            if (section) {
                section.classList.add('active');
            }
                checkbox.dispatchEvent(new Event('change'));
        }
    };
    
    // Remove other item
    window.removeOtherItem = function(type, index) {
        otherItemsData[type].splice(index, 1);
        renderOtherItems(type);
        
        // If no items left, uncheck checkbox
        const checkbox = document.getElementById(`${type}_other_checkbox`);
        const input = document.getElementById(`${type}_other_input`);
        const addBtn = document.getElementById(`${type}_other_add_btn`);
        const section = input?.closest('.other-input-section');
        
        if (otherItemsData[type].length === 0 && checkbox && checkbox.checked) {
            checkbox.checked = false;
            input.disabled = true;
            addBtn.disabled = true;
            if (section) {
                section.classList.remove('active');
            }
            checkbox.dispatchEvent(new Event('change'));
        } else {
            handleItemsChange(type);
        }
    };
    
    // Update JSON in hidden input
    function updateOtherItemsJSON(type) {
        const hiddenInput = document.getElementById(type === 'included' ? 'unattached_goods_json' : 'attached_goods_exceptions_json');
        const checkboxes = document.querySelectorAll(type === 'included' ? '.included-item-checkbox' : '.excluded-item-checkbox');
        const otherCheckbox = document.getElementById(`${type}_other_checkbox`);
        
        if (!hiddenInput) return;
        
        // Get all checked items (excluding other checkbox)
        const selectedItems = [];
        checkboxes.forEach(cb => {
            if (cb !== otherCheckbox && cb.checked) {
                selectedItems.push(cb.value);
            }
        });
        
        // Add other items with "Other: " prefix
        otherItemsData[type].forEach(item => {
            selectedItems.push('Other: ' + item);
        });
        
        hiddenInput.value = JSON.stringify(selectedItems);
    }
    
    // Escape HTML to prevent XSS
    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
    
    // Setup "Other" input sections separately
    const setupOtherInputs = function(checkboxId, inputId, type) {
        const checkbox = document.getElementById(checkboxId);
        const input = document.getElementById(inputId);
        const addBtn = document.getElementById(`${type}_other_add_btn`);
        const section = input?.closest('.other-input-section');
        
        if (checkbox && input && addBtn) {
            // Initialize disabled state and section style
            if (!checkbox.checked) {
                input.disabled = true;
                addBtn.disabled = true;
                if (section) {
                    section.classList.remove('active');
                }
            } else {
                if (section) {
                    section.classList.add('active');
                }
            }
            
            // Handle checkbox change to enable/disable input
            checkbox.addEventListener('change', function() {
                input.disabled = !this.checked;
                addBtn.disabled = !this.checked;
                if (!this.checked) {
                    input.value = '';
                    otherItemsData[type] = [];
                    renderOtherItems(type);
                    if (section) {
                        section.classList.remove('active');
                    }
                } else {
                    if (section) {
                        section.classList.add('active');
                    }
                }
                handleItemsChange(type);
            });
            
            // Handle Enter key in textarea to add item
            input.addEventListener('keydown', function(e) {
                if (e.key === 'Enter' && !e.shiftKey) {
                    e.preventDefault();
                    if (this.value.trim() && !addBtn.disabled) {
                        addOtherItem(type);
                    }
                }
            });
            
            // Handle input focus - auto-check checkbox if user starts typing
            input.addEventListener('focus', function() {
                if (!checkbox.checked) {
                    checkbox.checked = true;
                    input.disabled = false;
                    addBtn.disabled = false;
                    if (section) {
                        section.classList.add('active');
                    }
                    checkbox.dispatchEvent(new Event('change'));
                }
            });
        }
    };
    
    // Initialize other items on page load
    initializeOtherItems('included');
    initializeOtherItems('excluded');
    
    // Setup included and excluded other inputs
    setupOtherInputs('included_other_checkbox', 'included_other_input', 'included');
    setupOtherInputs('excluded_other_checkbox', 'excluded_other_input', 'excluded');
    
    // Initialize "Other" inputs disabled state
    const includedOtherInput = document.getElementById('included_other_input');
    const includedOtherCheckbox = document.getElementById('included_other_checkbox');
    if (includedOtherInput && includedOtherCheckbox && !includedOtherCheckbox.checked) {
        includedOtherInput.disabled = true;
    }
    
    const excludedOtherInput = document.getElementById('excluded_other_input');
    const excludedOtherCheckbox = document.getElementById('excluded_other_checkbox');
    if (excludedOtherInput && excludedOtherCheckbox && !excludedOtherCheckbox.checked) {
        excludedOtherInput.disabled = true;
    }
    
    // Make functions global for onchange handlers
    window.handleItemsChange = handleItemsChange;
    window.handleIncludedNA = handleIncludedNA;
    window.handleExcludedNA = handleExcludedNA;
    
    // Disable Dower Consent section if marital status is single or divorced
    const dowerConsentCard = document.querySelector('.document-upload-card[data-marital-status]');
    if (dowerConsentCard) {
        const maritalStatus = dowerConsentCard.getAttribute('data-marital-status');
        if (maritalStatus === 'single' || maritalStatus === 'divorced') {
            dowerConsentCard.classList.add('disabled-section');
            dowerConsentCard.style.opacity = '0.5';
            dowerConsentCard.style.pointerEvents = 'none';
            
            const dowerFileInput = document.getElementById('dower_doc');
            if (dowerFileInput) {
                dowerFileInput.disabled = true;
            }
            
            const noSpouseCheckbox = document.querySelector('[name="no_spouse"]');
            if (noSpouseCheckbox) {
                noSpouseCheckbox.disabled = true;
            }
        }
    }
    
    // Checkbox handler for "no spouse"
    const noSpouseCheckbox = document.querySelector('[name="no_spouse"]');
    if (noSpouseCheckbox && !noSpouseCheckbox.disabled) {
        noSpouseCheckbox.addEventListener('change', function() {
            const dowerUpload = document.getElementById('dower_doc');
            const uploadArea = dowerUpload?.closest('.upload-area');
            if (dowerUpload && uploadArea) {
                if (this.checked) {
                    dowerUpload.disabled = true;
                    uploadArea.style.opacity = '0.5';
                    uploadArea.style.pointerEvents = 'none';
                } else {
                    dowerUpload.disabled = false;
                    uploadArea.style.opacity = '1';
                    uploadArea.style.pointerEvents = 'auto';
                }
            }
        });
    }
    
    // RPR / Title Insurance Selection Handler
    const rprRadio = document.getElementById('rpr_radio');
    const titleInsuranceRadio = document.getElementById('title_insurance_radio');
    const rprLaterRadio = document.getElementById('rpr_later_radio');
    const rprBadgeContainer = document.getElementById('rprBadgeContainer');
    const titleInsuranceBadgeContainer = document.getElementById('titleInsuranceBadgeContainer');
    const rprLaterBadgeContainer = document.getElementById('rprLaterBadgeContainer');
    const titleInsuranceBadge = document.getElementById('titleInsuranceBadge');
    const titleInsuranceCostContainer = document.getElementById('titleInsuranceCostContainer');
    const titleInsuranceCostRadios = document.querySelectorAll('[name="title_insurance_cost_bearer"]');
    const rprUploadSection = document.getElementById('rprUploadSection');
    
        function handleRprSelection() {
            const isRpr = rprRadio && rprRadio.checked;
            const isTitleInsurance = titleInsuranceRadio && titleInsuranceRadio.checked;
            const isLater = rprLaterRadio && rprLaterRadio.checked;
            
            // If "I will upload later" is selected, clear all RPR-related values
            if (isLater) {
                console.log('🔄 "I will upload later" selected - clearing all RPR values');
                
                // Helper function to delete file without confirmation
                const deleteFileWithoutConfirm = async function(docId) {
                    try {
                        const response = await fetch('../legal_papers/delete_rpr_insurance_api.php', {
                            method: 'POST',
                            headers: {
                                'Content-Type': 'application/json'
                            },
                            body: JSON.stringify({
                                file_id: parseInt(docId, 10)
                            })
                        });
                        
                        const data = await response.json();
                        if (data.success) {
                            console.log('✅ File deleted:', docId);
                            return true;
                        } else {
                            console.warn('⚠️ File deletion failed:', data.message);
                            return false;
                        }
                    } catch (error) {
                        console.error('❌ Error deleting file:', error);
                        return false;
                    }
                };
                
                // Clear uploaded file badges
                const rprFilesContainer = document.getElementById('rprFilesContainer');
                const cityComplianceFilesContainer = document.getElementById('cityComplianceFilesContainer');
                
                const deletePromises = [];
                
                if (rprFilesContainer) {
                    // Delete all uploaded RPR files from server
                    const rprBadges = rprFilesContainer.querySelectorAll('.uploaded-file-badge');
                    rprBadges.forEach(badge => {
                        const deleteButton = badge.querySelector('.btn-delete-file');
                        if (deleteButton) {
                            const docId = deleteButton.getAttribute('data-doc-id');
                            if (docId) {
                                deletePromises.push(deleteFileWithoutConfirm(docId));
                            }
                        }
                    });
                    // Clear container immediately (files will be deleted in background)
                    rprFilesContainer.innerHTML = '';
                }
                
                if (cityComplianceFilesContainer) {
                    // Delete all uploaded compliance files from server
                    const complianceBadges = cityComplianceFilesContainer.querySelectorAll('.uploaded-file-badge');
                    complianceBadges.forEach(badge => {
                        const deleteButton = badge.querySelector('.btn-delete-file');
                        if (deleteButton) {
                            const docId = deleteButton.getAttribute('data-doc-id');
                            if (docId) {
                                deletePromises.push(deleteFileWithoutConfirm(docId));
                            }
                        }
                    });
                    // Clear container immediately (files will be deleted in background)
                    cityComplianceFilesContainer.innerHTML = '';
                }
                
                // Clear file input fields
                const rprDocInput = document.getElementById('rpr_doc');
                const cityComplianceDocInput = document.getElementById('city_compliance_doc');
                if (rprDocInput) {
                    rprDocInput.value = '';
                }
                if (cityComplianceDocInput) {
                    cityComplianceDocInput.value = '';
                }
                
                // Reset Title Insurance cost bearer to default (seller)
                const titleInsuranceCostRadios = document.querySelectorAll('[name="title_insurance_cost_bearer"]');
                titleInsuranceCostRadios.forEach(radio => {
                    if (radio.value === 'seller') {
                        radio.checked = true;
                    } else {
                        radio.checked = false;
                    }
                });
                
                // Wait for all deletions to complete, then trigger auto-save
                Promise.all(deletePromises).then(() => {
                    console.log('✅ All RPR files cleared');
                    // Trigger auto-save to save the cleared state
                    if (typeof triggerAutoSave === 'function') {
                        triggerAutoSave();
                    }
                }).catch(err => {
                    console.error('❌ Error during file deletion:', err);
                    // Still trigger auto-save even if some deletions failed
                    if (typeof triggerAutoSave === 'function') {
                        triggerAutoSave();
                    }
                });
            }
            
            // Show/hide badges
            if (rprBadgeContainer) {
                rprBadgeContainer.style.display = isRpr ? 'block' : 'none';
            }
            if (titleInsuranceBadgeContainer) {
                titleInsuranceBadgeContainer.style.display = isTitleInsurance ? 'block' : 'none';
            }
            if (rprLaterBadgeContainer) {
                rprLaterBadgeContainer.style.display = isLater ? 'block' : 'none';
            }
            
            // Show/hide cost bearer toggle (only when Title Insurance is selected)
            if (titleInsuranceCostContainer) {
                titleInsuranceCostContainer.style.display = isTitleInsurance ? 'block' : 'none';
            }
            
            // Show/hide RPR upload section (only when RPR is selected)
            if (rprUploadSection) {
                rprUploadSection.style.display = isRpr ? 'block' : 'none';
            }
            
            // Show/hide Title Insurance info section
            const titleInsuranceInfoSection = document.getElementById('titleInsuranceInfoSection');
            if (titleInsuranceInfoSection) {
                titleInsuranceInfoSection.style.display = isTitleInsurance ? 'block' : 'none';
            }
            
            // Update badge text when cost bearer changes
            updateTitleInsuranceBadge();
        }
    
    function updateTitleInsuranceBadge() {
        if (!titleInsuranceBadge) return;
        
        const costBearer = document.querySelector('[name="title_insurance_cost_bearer"]:checked');
        if (costBearer && titleInsuranceRadio && titleInsuranceRadio.checked) {
            const costText = costBearer.value === '50:50' ? '50:50' : costBearer.value.charAt(0).toUpperCase() + costBearer.value.slice(1);
            titleInsuranceBadge.textContent = `Title Insurance scheduled — Cost: ${costText}`;
        }
    }
    
    if (rprRadio) {
        rprRadio.addEventListener('change', () => {
            handleRprSelection();
            // Trigger auto-save when RPR selection changes
            if (typeof triggerAutoSave === 'function') {
                setTimeout(() => triggerAutoSave(), 100);
            }
        });
    }
    if (titleInsuranceRadio) {
        titleInsuranceRadio.addEventListener('change', () => {
            handleRprSelection();
            // Trigger auto-save when RPR selection changes
            if (typeof triggerAutoSave === 'function') {
                setTimeout(() => triggerAutoSave(), 100);
            }
        });
    }
    if (rprLaterRadio) {
        rprLaterRadio.addEventListener('change', () => {
            handleRprSelection();
            // Trigger auto-save when RPR selection changes
            // Note: handleRprSelection already triggers auto-save for "later" case
            // but we add it here for consistency
            if (typeof triggerAutoSave === 'function') {
                setTimeout(() => triggerAutoSave(), 100);
            }
        });
    }
    
    // Cost bearer change handler
    titleInsuranceCostRadios.forEach(radio => {
        radio.addEventListener('change', updateTitleInsuranceBadge);
    });
    
    // Initialize on page load
    if (rprRadio || titleInsuranceRadio || rprLaterRadio) {
        handleRprSelection();
    }
    
    // Land Title Status Handler
    const landTitleHas = document.getElementById('land_title_has');
    const landTitleLater = document.getElementById('land_title_later');
    const landTitleUploadArea = document.getElementById('landTitleUploadArea');
    const landTitleDoc = document.getElementById('land_title_doc');
    const landTitleLaterBadgeContainer = document.getElementById('landTitleLaterBadgeContainer');
    
    function handleLandTitleStatus() {
        if (!landTitleUploadArea || !landTitleDoc) return;
        
        const isLater = landTitleLater && landTitleLater.checked;
        const isHas = landTitleHas && landTitleHas.checked;
        
        // If "I will upload later" is selected, clear all Land Title-related values
        if (isLater) {
            console.log('🔄 "I will upload later" selected for Land Title - clearing all files');
            
            // Helper function to delete file without confirmation
            const deleteFileWithoutConfirm = async function(docId) {
                try {
                    const response = await fetch('../legal_papers/delete_rpr_insurance_api.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        },
                        body: JSON.stringify({
                            file_id: parseInt(docId, 10)
                        })
                    });
                    
                    const data = await response.json();
                    if (data.success) {
                        console.log('✅ Land Title file deleted:', docId);
                        return true;
                    } else {
                        console.warn('⚠️ Land Title file deletion failed:', data.message);
                        return false;
                    }
                } catch (error) {
                    console.error('❌ Error deleting Land Title file:', error);
                    return false;
                }
            };
            
            // Clear uploaded file badges
            const landTitleFilesContainer = document.getElementById('landTitleFilesContainer');
            
            const deletePromises = [];
            
            if (landTitleFilesContainer) {
                // Delete all uploaded Land Title files from server
                const landTitleBadges = landTitleFilesContainer.querySelectorAll('.uploaded-file-badge');
                landTitleBadges.forEach(badge => {
                    const deleteButton = badge.querySelector('.btn-delete-file');
                    if (deleteButton) {
                        const docId = deleteButton.getAttribute('data-doc-id');
                        if (docId) {
                            deletePromises.push(deleteFileWithoutConfirm(docId));
                        }
                    }
                });
                // Clear container immediately (files will be deleted in background)
                landTitleFilesContainer.innerHTML = '';
            }
            
            // Clear file input field
            if (landTitleDoc) {
                landTitleDoc.value = '';
            }
            
            // Wait for all deletions to complete, then trigger auto-save
            Promise.all(deletePromises).then(() => {
                console.log('✅ All Land Title files cleared');
                // Trigger auto-save to save the cleared state
                if (typeof triggerAutoSave === 'function') {
                    triggerAutoSave();
                }
            }).catch(err => {
                console.error('❌ Error during Land Title file deletion:', err);
                // Still trigger auto-save even if some deletions failed
                if (typeof triggerAutoSave === 'function') {
                    triggerAutoSave();
                }
            });
        }
        
        // Show/hide upload area
        if (isHas) {
            landTitleUploadArea.style.display = 'block';
            landTitleUploadArea.style.opacity = '1';
            landTitleUploadArea.style.pointerEvents = 'auto';
            landTitleDoc.disabled = false;
            
            // Check if files are already uploaded
            const landTitleFilesContainer = document.getElementById('landTitleFilesContainer');
            const hasUploadedFiles = landTitleFilesContainer && 
                                    landTitleFilesContainer.querySelectorAll('.uploaded-file-badge').length > 0;
            
            // Add required attribute only if no files are uploaded
            if (!hasUploadedFiles) {
                landTitleDoc.setAttribute('required', 'required');
                console.log('✅ Added required attribute to land_title_doc (no files uploaded)');
            } else {
                landTitleDoc.removeAttribute('required');
                console.log('✅ Removed required attribute from land_title_doc (files already uploaded)');
            }
        } else {
            landTitleUploadArea.style.display = 'none';
            landTitleUploadArea.style.opacity = '0.5';
            landTitleUploadArea.style.pointerEvents = 'none';
            landTitleDoc.disabled = true;
            // Remove required attribute when "I will upload later" is selected
            landTitleDoc.removeAttribute('required');
        }
        
        // Show/hide badge for "I will upload later"
        if (landTitleLaterBadgeContainer) {
            landTitleLaterBadgeContainer.style.display = isLater ? 'block' : 'none';
        }
    }
    
    // Initialize on page load
    if (landTitleHas || landTitleLater) {
        handleLandTitleStatus();
    }
    
    if (landTitleHas) {
        landTitleHas.addEventListener('change', () => {
            handleLandTitleStatus();
            // Trigger auto-save when Land Title status changes
            if (typeof triggerAutoSave === 'function') {
                setTimeout(() => triggerAutoSave(), 100);
            }
        });
    }
    if (landTitleLater) {
        landTitleLater.addEventListener('change', () => {
            handleLandTitleStatus();
            // Trigger auto-save when Land Title status changes
            // Note: handleLandTitleStatus already triggers auto-save for "later" case
            // but we add it here for consistency
            if (typeof triggerAutoSave === 'function') {
                setTimeout(() => triggerAutoSave(), 100);
            }
        });
    }
    
    // Lawyer Selection Mode Toggle
    const lawyerDropdownContainer = document.getElementById('lawyerDropdownContainer');
    const lawyerManualContainer = document.getElementById('lawyerManualContainer');
    const lawyerIdSelect = document.getElementById('lawyer_id');
    const trustHolderInfoInput = document.getElementById('trust_holder_info');
    
    if (lawyerModeRadios.length > 0) {
        lawyerModeRadios.forEach(radio => {
        radio.addEventListener('change', function() {
                if (this.value === 'dropdown') {
                    // Show dropdown, hide manual input
                    if (lawyerDropdownContainer) lawyerDropdownContainer.style.display = 'block';
                    if (lawyerManualContainer) lawyerManualContainer.style.display = 'none';
                    // Clear manual input
                    if (trustHolderInfoInput) trustHolderInfoInput.value = '';
                    // Make lawyer_id required, trust_holder_info not required
                    if (lawyerIdSelect) lawyerIdSelect.required = true;
                    if (trustHolderInfoInput) trustHolderInfoInput.required = false;
                } else if (this.value === 'manual') {
                    // Show manual input, hide dropdown
                    if (lawyerDropdownContainer) lawyerDropdownContainer.style.display = 'none';
                    if (lawyerManualContainer) lawyerManualContainer.style.display = 'block';
                    // Clear lawyer selection
                    if (lawyerIdSelect) {
                        lawyerIdSelect.value = '';
                        lawyerIdSelect.required = false;
                    }
                    // Make manual lawyer fields required
                    const manualFields = [
                        'manual_lawyer_firm_name',
                        'manual_lawyer_name',
                        'manual_lawyer_email',
                        'manual_lawyer_phone',
                        'manual_lawyer_province'
                    ];
                    manualFields.forEach(fieldId => {
                        const field = document.getElementById(fieldId);
                        if (field) field.required = true;
                    });
                    // Clear trust_holder_info if it exists (legacy field)
                    if (trustHolderInfoInput) trustHolderInfoInput.required = false;
                }
        });
    });
    
    // Initialize on page load
        const selectedMode = document.querySelector('[name="lawyer_selection_mode"]:checked');
        if (selectedMode) {
            selectedMode.dispatchEvent(new Event('change'));
        }
    }
    
    // ============================================
    // Material Latent Defect Disclosure Logic
    // ============================================
    
    // Category options data
    const disclosureCategories = {
        structural: {
            title: 'Structure/Exterior',
            options: [
                'Foundation/Structure cracks or settlement',
                'Roof leaks/End of life',
                'Exterior wall/siding/stucco damage',
                'Window condensation/leaks/poor sealing',
                'Balcony/deck/railing safety issues',
                'Ground settlement/retaining wall/slope instability'
            ]
        },
        moisture: {
            title: 'Moisture/Mold',
            options: [
                'Basement/crawlspace leaks',
                'Poor drainage (slope around house, swale)',
                'Mold/odor/excessive moisture',
                'Past flood history'
            ]
        },
        electrical: {
            title: 'Electrical/Gas/Plumbing',
            options: [
                'Insufficient electrical capacity/constant tripping',
                'Aluminum wiring / knob and tube',
                'Panel/circuit breaker problems',
                'Gas leaks/abnormalities',
                'Boiler/furnace/HVAC failure or aging',
                'Plumbing leaks/water pressure problems',
                'Poly-B/recalled materials present',
                'Hot water tank leaks/rental equipment'
            ]
        },
        hazardous: {
            title: 'Hazardous Materials',
            options: [
                'Asbestos (ceiling tiles/duct tape etc.)',
                'High radon levels',
                'Oil tank (underground/aboveground) present/disposal incomplete',
                'UFFI (foam insulation)',
                'Lead paint/lead pipe suspected',
                'Soil contamination/suspected contamination',
                'Nearby noise/odor/vibration frequent'
            ]
        },
        pest: {
            title: 'Pest/Animals',
            options: [
                'Ants/termites/cockroaches etc.',
                'Rodents (rats/squirrels) intrusion/droppings',
                'Wildlife damage (skunks, bats etc.)'
            ]
        },
        illegal: {
            title: 'Illegal/Unpermitted',
            options: [
                'Construction/regulation violations',
                'Structural changes/completion without permit',
                'Illegal suite/use violations',
                'Fire/safety code non-compliance',
                'Inspection failed/defects notified'
            ]
        },
        legal: {
            title: 'Legal/Rights',
            options: [
                'Boundary encroachment/adjacent structure interference',
                'Lien/unpaid construction costs unresolved',
                'Insurance claims/damage history',
                'Litigation/disputes/complaints in progress',
                'Use restrictions/accessory agreements (easement, right of way, restrictive covenant)'
            ]
        },
        condo: {
            title: 'Condo/Strata',
            options: [
                'Special assessment (approved/pending)',
                'Common area defects (exterior/roof/elevator etc.)',
                'Unit leaks/noise dispute history',
                'Unpaid maintenance fees/fines',
                'Parking/locker right issues',
                'Short-term rental/pets/smoking regulation violations',
                'Ongoing litigation/large-scale repair plans',
                'Items noted in Estoppel/Status'
            ]
        },
        other: {
            title: 'Other Material Facts',
            options: [
                'Grow-op/meth lab etc. use history',
                'Suicide/death/accident etc. psychological defect (disclosure required per local practice)'
            ]
        }
    };
    
    // Disclosure state - store on window for global access
    let disclosureState = {
        has_issues: false,
        categories: {}
    };
    window.disclosureState = disclosureState;
    window.disclosureCategories = disclosureCategories;
    
    // Initialize disclosure state from hidden input
    const disclosureJsonInput = document.getElementById('material_latent_defects_json');
    if (disclosureJsonInput && disclosureJsonInput.value) {
        try {
            const parsed = JSON.parse(disclosureJsonInput.value);
            if (parsed.has_issues !== undefined) {
                disclosureState.has_issues = parsed.has_issues;
            }
            if (parsed.categories) {
                disclosureState.categories = parsed.categories;
            }
        } catch (e) {
            console.error('Error parsing disclosure data:', e);
        }
    }
    
    // handleQuickCheck is already defined globally, update it to use local disclosureState if available
    const originalHandleQuickCheck = window.handleQuickCheck;
    window.handleQuickCheck = function(value) {
        if (originalHandleQuickCheck) {
            originalHandleQuickCheck(value);
        }
        // Update local disclosureState if it exists
        if (typeof disclosureState !== 'undefined') {
            if (value === 'none') {
                disclosureState.has_issues = false;
                disclosureState.categories = {};
                updateDisclosureJson();
            } else if (value === 'issues') {
                disclosureState.has_issues = true;
            }
        }
    };
    
    // Update global toggleCategory to use local functions and state
    const originalToggleCategory = window.toggleCategory;
    window.toggleCategory = function(categoryKey) {
        // Call original if it exists and DOM isn't ready
        if (originalToggleCategory && (typeof disclosureState === 'undefined' || typeof disclosureCategories === 'undefined')) {
            return originalToggleCategory(categoryKey);
        }
        
        // Use local implementation
        const chip = document.querySelector(`[data-category="${categoryKey}"]`);
        const container = document.getElementById('categoryCardsContainer');
        
        if (!chip || !container) return;
        
        const isActive = chip.classList.contains('active');
        
        if (isActive) {
            // Deactivate
            chip.classList.remove('active');
            removeCategoryCard(categoryKey);
            delete disclosureState.categories[categoryKey];
        } else {
            // Activate
            chip.classList.add('active');
            createCategoryCard(categoryKey, container);
            if (!disclosureState.categories[categoryKey]) {
                disclosureState.categories[categoryKey] = [];
            }
        }
        
        updateDisclosureJson();
    };
    
    // Create category card - make it globally accessible
    window.createCategoryCard = function(categoryKey, container) {
        // Check if card already exists
        if (document.getElementById(`category-card-${categoryKey}`)) {
            return;
        }
        
        const category = disclosureCategories ? disclosureCategories[categoryKey] : null;
        if (!category) {
            console.warn('Category not found:', categoryKey);
            return;
        }
        
        const card = document.createElement('div');
        card.className = 'category-card expanded';
        card.id = `category-card-${categoryKey}`;
        
        const existingIssues = disclosureState.categories[categoryKey] || [];
        
        card.innerHTML = `
            <div class="category-card-header" onclick="toggleCategoryCard('${categoryKey}')" style="display: flex; align-items: center; justify-content: space-between; cursor: pointer;">
                <span class="category-card-title">${category.title}</span>
                <div style="display: flex; align-items: center; gap: 8px;">
                    <button type="button" 
                            class="btn-remove-category" 
                            onclick="event.stopPropagation(); removeCategory('${categoryKey}')" 
                            style="display: inline-flex; align-items: center; justify-content: center; width: 20px; height: 20px; padding: 0; background: transparent; border: none; color: #dc2626; cursor: pointer; transition: all 0.2s; border-radius: 4px;"
                            onmouseover="this.style.background='#fee2e2'; this.style.transform='scale(1.1)'"
                            onmouseout="this.style.background='transparent'; this.style.transform='scale(1)'"
                            title="Remove category">
                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.5" style="display: block;">
                            <line x1="18" y1="6" x2="6" y2="18"></line>
                            <line x1="6" y1="6" x2="18" y2="18"></line>
                        </svg>
                    </button>
                    <svg class="category-card-toggle" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <polyline points="6 9 12 15 18 9"></polyline>
                    </svg>
                </div>
            </div>
            <div class="category-card-content">
                <div id="issues-container-${categoryKey}">
                    ${existingIssues.map((issue, index) => createIssueItemHTML(categoryKey, index, issue)).join('')}
                </div>
                <button type="button" class="btn-add-issue" onclick="addIssue('${categoryKey}')" style="margin-top: 16px; padding: 10px 16px; background: #1e5aff; color: white; border: none; border-radius: 8px; font-size: 14px; font-weight: 500; cursor: pointer; transition: all 0.2s;">
                    <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="display: inline-block; vertical-align: middle; margin-right: 6px;">
                        <line x1="12" y1="5" x2="12" y2="19"></line>
                        <line x1="5" y1="12" x2="19" y2="12"></line>
                    </svg>
                    Add Issue
                </button>
            </div>
        `;
        
        // Insert before the end (to maintain order)
        container.appendChild(card);
    }
    
    // Remove category card
    function removeCategoryCard(categoryKey) {
        const card = document.getElementById(`category-card-${categoryKey}`);
        if (card) {
            card.remove();
        }
    }
    
    // Remove category - called by X button
    window.removeCategory = function(categoryKey) {
        const state = window.disclosureState || {};
        const chip = document.querySelector(`[data-category="${categoryKey}"]`);
        const card = document.getElementById(`category-card-${categoryKey}`);
        
        // Remove card
        if (card) {
            card.remove();
        }
        
        // Deactivate chip
        if (chip) {
            chip.classList.remove('active');
        }
        
        // Remove from state
        if (state.categories) {
            delete state.categories[categoryKey];
        }
        
        // Update JSON
        if (typeof updateDisclosureJson === 'function') {
            updateDisclosureJson();
        }
    };
    
    // Toggle category card expand/collapse
    window.toggleCategoryCard = function(categoryKey) {
        const card = document.getElementById(`category-card-${categoryKey}`);
        if (card) {
            card.classList.toggle('expanded');
        }
    };
    
    // Helper function to check if issue has any details data
    function hasDetailsData(issueData) {
        return !!(issueData.discovered_date || 
                  issueData.remedy_history || 
                  issueData.buyer_note || 
                  (issueData.files && issueData.files.length > 0));
    }
    
    // Create issue item HTML
    function createIssueItemHTML(categoryKey, index, issueData = {}) {
        const category = disclosureCategories[categoryKey];
        const issueId = `issue-${categoryKey}-${index}`;
        
        return `
            <div class="issue-item" id="${issueId}">
                <div class="issue-item-header">
                    <span class="issue-item-title">Issue ${index + 1}</span>
                    <button type="button" class="btn-remove-issue" onclick="removeIssue('${categoryKey}', ${index})">×</button>
                </div>
                <div class="issue-form-fields">
                    <div class="issue-form-group">
                        <label>What is the issue?</label>
                        <select name="disclosure_${categoryKey}_${index}_type" 
                                onchange="updateDisclosureIssue('${categoryKey}', ${index}, 'type', this.value)">
                            <option value="">Please select</option>
                            ${category.options.map(opt => 
                                `<option value="${escapeHtml(opt)}" ${issueData.type === opt ? 'selected' : ''}>${opt}</option>`
                            ).join('')}
                            <option value="custom">Custom input</option>
                        </select>
                        ${issueData.type === 'custom' || (!category.options.includes(issueData.type) && issueData.type) ? 
                            `<input type="text" name="disclosure_${categoryKey}_${index}_custom" 
                                    placeholder="Please describe the issue"
                                    value="${escapeHtml(issueData.custom || '')}"
                                    onchange="updateDisclosureIssue('${categoryKey}', ${index}, 'custom', this.value)"
                                    style="margin-top: 8px;">` : ''}
                    </div>
                    <div class="issue-form-group">
                        <label>Location</label>
                        <input type="text" name="disclosure_${categoryKey}_${index}_location"
                               placeholder="e.g., South wall of basement, kitchen ceiling"
                               value="${escapeHtml(issueData.location || '')}"
                               onchange="updateDisclosureIssue('${categoryKey}', ${index}, 'location', this.value)">
                    </div>
                    <div class="issue-form-group">
                        <label>Current Status</label>
                        <select name="disclosure_${categoryKey}_${index}_status"
                                onchange="updateDisclosureIssue('${categoryKey}', ${index}, 'status', this.value)">
                            <option value="">Please select</option>
                            <option value="unresolved" ${issueData.status === 'unresolved' ? 'selected' : ''}>Unresolved</option>
                            <option value="monitoring" ${issueData.status === 'monitoring' ? 'selected' : ''}>Monitoring</option>
                            <option value="resolved" ${issueData.status === 'resolved' ? 'selected' : ''}>Resolved</option>
                        </select>
                    </div>
                    <div class="issue-detail-section">
                        <button type="button" class="btn-toggle-details" onclick="toggleIssueDetails('${categoryKey}', ${index})">
                            <span>Add details</span>
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <polyline points="6 9 12 15 18 9"></polyline>
                            </svg>
                        </button>
                        <div class="issue-detail-fields ${hasDetailsData(issueData) ? 'expanded' : ''}" id="details-${categoryKey}-${index}">
                            <div class="issue-form-group">
                                <label>Discovery Date</label>
                                <input type="date" name="disclosure_${categoryKey}_${index}_discovered_date"
                                       value="${issueData.discovered_date || ''}"
                                       onchange="updateDisclosureIssue('${categoryKey}', ${index}, 'discovered_date', this.value)">
                            </div>
                            <div class="issue-form-group">
                                <label>Remedy History (Contractor/Date)</label>
                                <textarea name="disclosure_${categoryKey}_${index}_remedy_history"
                                          placeholder="e.g., May 2023 - ABC Company - Basement waterproofing completed"
                                          onchange="updateDisclosureIssue('${categoryKey}', ${index}, 'remedy_history', this.value)">${escapeHtml(issueData.remedy_history || '')}</textarea>
                            </div>
                            <div class="issue-form-group">
                                <label>Seller Notes</label>
                                <textarea name="disclosure_${categoryKey}_${index}_buyer_note"
                                          placeholder="Additional information buyers should know"
                                          onchange="updateDisclosureIssue('${categoryKey}', ${index}, 'buyer_note', this.value)">${escapeHtml(issueData.buyer_note || '')}</textarea>
                            </div>
                            <div class="issue-form-group">
                                <label>File Attachments (Photos/Receipts/Reports)</label>
                                <div class="file-upload-mini">
                                    <input type="file" id="file-${categoryKey}-${index}" 
                                           accept="image/*,.pdf" 
                                           multiple
                                           onchange="handleIssueFileUpload('${categoryKey}', ${index}, this.files)">
                                    <label for="file-${categoryKey}-${index}">
                                        <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                            <polyline points="14 2 14 8 20 8"/>
                                            <line x1="16" y1="13" x2="8" y2="13"/>
                                            <line x1="16" y1="17" x2="8" y2="17"/>
                                        </svg>
                                        Select file(s)
                                    </label>
                                </div>
                                <div id="files-list-${categoryKey}-${index}" style="margin-top: 8px;">
                                    ${issueData.files && issueData.files.length > 0 ? 
                                        issueData.files.map((file, fileIndex) => `
                                            <div class="uploaded-file-item" style="display: flex; align-items: center; justify-content: space-between; padding: 6px 10px; background: #f3f4f6; border-radius: 6px; margin-bottom: 6px; font-size: 13px;">
                                                <div style="display: flex; align-items: center; gap: 8px; flex: 1; min-width: 0;">
                                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink: 0;">
                                                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                                        <polyline points="14 2 14 8 20 8"/>
                                                    </svg>
                                                    <span style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="${escapeHtml(file.name)}">${escapeHtml(file.name)}</span>
                                                </div>
                                                <button type="button" 
                                                        class="btn-remove-file" 
                                                        onclick="removeIssueFile('${categoryKey}', ${index}, ${fileIndex})"
                                                        style="color: #dc2626; padding: 4px 8px; cursor: pointer; background: none; border: none; font-size: 16px; line-height: 1;"
                                                        title="Remove file">×</button>
                                            </div>
                                        `).join('') : ''}
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        `;
    }
    
    // Add issue
    window.addIssue = function(categoryKey) {
        if (!disclosureState.categories[categoryKey]) {
            disclosureState.categories[categoryKey] = [];
        }
        
        const newIssue = {
            type: '',
            location: '',
            status: ''
        };
        
        disclosureState.categories[categoryKey].push(newIssue);
        
        const container = document.getElementById(`issues-container-${categoryKey}`);
        if (container) {
            const index = disclosureState.categories[categoryKey].length - 1;
            const issueDiv = document.createElement('div');
            issueDiv.innerHTML = createIssueItemHTML(categoryKey, index, newIssue);
            container.appendChild(issueDiv.firstElementChild);
        }
        
        updateDisclosureJson();
    };
    
    // Remove issue
    window.removeIssue = function(categoryKey, index) {
        if (disclosureState.categories[categoryKey] && disclosureState.categories[categoryKey][index]) {
            disclosureState.categories[categoryKey].splice(index, 1);
            
            if (disclosureState.categories[categoryKey].length === 0) {
                delete disclosureState.categories[categoryKey];
                toggleCategory(categoryKey); // This will remove the card
                } else {
                // Re-render issues
                const container = document.getElementById(`issues-container-${categoryKey}`);
                if (container) {
                    container.innerHTML = disclosureState.categories[categoryKey]
                        .map((issue, idx) => createIssueItemHTML(categoryKey, idx, issue))
                        .join('');
                }
            }
            
            updateDisclosureJson();
        }
    };
    
    // Update disclosure issue
    window.updateDisclosureIssue = function(categoryKey, index, field, value) {
        if (!disclosureState.categories[categoryKey]) {
            disclosureState.categories[categoryKey] = [];
        }
        if (!disclosureState.categories[categoryKey][index]) {
            disclosureState.categories[categoryKey][index] = {};
        }
        
        if (field === 'type' && value === 'custom') {
            disclosureState.categories[categoryKey][index].type = 'custom';
            // Show custom input
            const issueItem = document.getElementById(`issue-${categoryKey}-${index}`);
            if (issueItem) {
                const select = issueItem.querySelector('select[name*="_type"]');
                if (select && select.value === 'custom') {
                    const input = issueItem.querySelector('input[name*="_custom"]');
                    if (!input) {
                        const formGroup = select.closest('.issue-form-group');
                        if (formGroup) {
                            const customInput = document.createElement('input');
                            customInput.type = 'text';
                            customInput.name = `disclosure_${categoryKey}_${index}_custom`;
                            customInput.placeholder = 'Please describe the issue';
                            customInput.style.marginTop = '8px';
                            customInput.onchange = function() {
                                updateDisclosureIssue(categoryKey, index, 'custom', this.value);
                            };
                            formGroup.appendChild(customInput);
                        }
                    }
                }
            }
        } else {
            disclosureState.categories[categoryKey][index][field] = value;
        }
        
        updateDisclosureJson();
    };
    
    // Toggle issue details
    window.toggleIssueDetails = function(categoryKey, index) {
        const detailsDiv = document.getElementById(`details-${categoryKey}-${index}`);
        if (detailsDiv) {
            detailsDiv.classList.toggle('expanded');
        }
    };
    
    // Handle issue file upload
    window.handleIssueFileUpload = async function(categoryKey, index, files) {
        // Get post ID
        const form = document.getElementById('step4Form');
        if (!form) {
            console.error('Form not found');
            alert('Form not found');
            return;
        }
        
        const postIdInput = form.querySelector('[name="post_id"]');
        if (!postIdInput) {
            console.error('Post ID input not found');
            alert('Post ID not found');
            return;
        }
        
        const postId = postIdInput.value;
        if (!postId) {
            console.error('Post ID is empty');
            alert('Post ID is required');
            return;
        }
        
        console.log('Uploading file for category:', categoryKey, 'index:', index, 'post_id:', postId);
        
        // Initialize files array if needed
        if (!disclosureState.categories[categoryKey]) {
            disclosureState.categories[categoryKey] = [];
        }
        if (!disclosureState.categories[categoryKey][index]) {
            disclosureState.categories[categoryKey][index] = {};
        }
        
        if (!disclosureState.categories[categoryKey][index].files) {
            disclosureState.categories[categoryKey][index].files = [];
        }
        
        // Get files list element for updating UI
        const filesList = document.getElementById(`files-list-${categoryKey}-${index}`);
        
        // Upload each file
        for (const file of Array.from(files)) {
            // Determine file type (photo or document)
            const isImage = file.type.startsWith('image/');
            const fileType = isImage ? 'photo' : 'document';
            
            const formData = new FormData();
            formData.append('file', file);
            formData.append('post_id', postId);
            formData.append('category', categoryKey);
            formData.append('index', index);
            formData.append('file_type', fileType);
            
            try {
                // Show uploading indicator
                if (filesList) {
                    const tempItem = document.createElement('div');
                    tempItem.className = 'uploading-file-item';
                    tempItem.style.cssText = 'display: flex; align-items: center; gap: 8px; padding: 6px 10px; background: #fef3c7; border-radius: 6px; margin-bottom: 6px; font-size: 13px;';
                    tempItem.innerHTML = `
                        <span>Uploading ${file.name}...</span>
                    `;
                    filesList.appendChild(tempItem);
                }
                
                const response = await fetch('api/upload_material_defect_file.php', {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.success && result.file_info) {
                    // Add file info to issue files array
                    const fileInfo = {
                        name: result.file_info.original_filename,
                        original_filename: result.file_info.original_filename,
                        file_path: result.file_info.file_path,
                        file_size: result.file_info.file_size,
                        type: result.file_info.type,
                        upload_date: result.file_info.upload_date,
                        legal_papers_id: result.legal_papers_id
                    };
                    
                    disclosureState.categories[categoryKey][index].files.push(fileInfo);
                    
                    // Update JSON
                    updateDisclosureJson();
                    
                    // Remove uploading indicator
                    if (filesList) {
                        const uploadingItems = filesList.querySelectorAll('.uploading-file-item');
                        uploadingItems.forEach(item => item.remove());
                    }
                    
                    // Re-render files list
                    if (filesList && disclosureState.categories[categoryKey][index].files) {
                        const issueFiles = disclosureState.categories[categoryKey][index].files;
                        filesList.innerHTML = issueFiles.map((f, fileIndex) => `
                            <div class="uploaded-file-item" style="display: flex; align-items: center; justify-content: space-between; padding: 6px 10px; background: #f3f4f6; border-radius: 6px; margin-bottom: 6px; font-size: 13px;">
                                <div style="display: flex; align-items: center; gap: 8px; flex: 1; min-width: 0;">
                                    <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink: 0;">
                                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                        <polyline points="14 2 14 8 20 8"/>
                                    </svg>
                                    <span style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="${f.name || f.original_filename}">${f.name || f.original_filename}</span>
                                </div>
                                <button type="button" 
                                        class="btn-remove-file" 
                                        onclick="removeIssueFile('${categoryKey}', ${index}, ${fileIndex})"
                                        style="color: #dc2626; padding: 4px 8px; cursor: pointer; background: none; border: none; font-size: 16px; line-height: 1;"
                                        title="Remove file">×</button>
                            </div>
                        `).join('');
                    }
                } else {
                    // Remove uploading indicator
                    if (filesList) {
                        const uploadingItems = filesList.querySelectorAll('.uploading-file-item');
                        uploadingItems.forEach(item => item.remove());
                    }
                    
                    const errorMsg = result.message || 'Unknown error';
                    console.error('Upload failed:', result);
                    alert('Upload failed: ' + errorMsg);
                }
            } catch (error) {
                // Remove uploading indicator
                if (filesList) {
                    const uploadingItems = filesList.querySelectorAll('.uploading-file-item');
                    uploadingItems.forEach(item => item.remove());
                }
                
                console.error('Upload error:', error);
                alert('Upload error: ' + error.message);
            }
        }
        
        // Clear file input
        const fileInput = document.getElementById(`file-${categoryKey}-${index}`);
        if (fileInput) {
            fileInput.value = '';
        }
    };
    
    // Remove issue file
    window.removeIssueFile = function(categoryKey, index, fileIndex) {
        if (!disclosureState.categories[categoryKey] || 
            !disclosureState.categories[categoryKey][index] || 
            !disclosureState.categories[categoryKey][index].files) {
            return;
        }
        
        // Remove file from array
        disclosureState.categories[categoryKey][index].files.splice(fileIndex, 1);
        
        updateDisclosureJson();
        
        // Re-render files list
        const filesList = document.getElementById(`files-list-${categoryKey}-${index}`);
        if (filesList) {
            const files = disclosureState.categories[categoryKey][index].files || [];
            if (files.length > 0) {
                filesList.innerHTML = files.map((file, fIdx) => `
                    <div class="uploaded-file-item" style="display: flex; align-items: center; justify-content: space-between; padding: 6px 10px; background: #f3f4f6; border-radius: 6px; margin-bottom: 6px; font-size: 13px;">
                        <div style="display: flex; align-items: center; gap: 8px; flex: 1; min-width: 0;">
                            <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink: 0;">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                <polyline points="14 2 14 8 20 8"/>
                            </svg>
                            <span style="overflow: hidden; text-overflow: ellipsis; white-space: nowrap;" title="${file.name}">${file.name}</span>
                        </div>
                        <button type="button" 
                                class="btn-remove-file" 
                                onclick="removeIssueFile('${categoryKey}', ${index}, ${fIdx})"
                                style="color: #dc2626; padding: 4px 8px; cursor: pointer; background: none; border: none; font-size: 16px; line-height: 1;"
                                title="Remove file">×</button>
                    </div>
                `).join('');
            } else {
                filesList.innerHTML = '';
            }
        }
    };
    
    // Update disclosure JSON
    function updateDisclosureJson() {
        if (disclosureJsonInput) {
            disclosureJsonInput.value = JSON.stringify(disclosureState);
        }
    }
    
    // Initialize disclosure UI from saved data
    function initializeDisclosureUI() {
        // Show step 2 if has issues
        if (disclosureState.has_issues) {
            const step2 = document.getElementById('disclosureStep2');
            if (step2) step2.style.display = 'block';
        }
        
        // Activate chips and create cards for existing categories
        Object.keys(disclosureState.categories).forEach(categoryKey => {
            const chip = document.querySelector(`[data-category="${categoryKey}"]`);
            if (chip) {
                chip.classList.add('active');
            }
            
            const container = document.getElementById('categoryCardsContainer');
            if (container) {
                createCategoryCard(categoryKey, container);
                
                // Render existing issues
                const issuesContainer = document.getElementById(`issues-container-${categoryKey}`);
                if (issuesContainer && disclosureState.categories[categoryKey]) {
                    issuesContainer.innerHTML = disclosureState.categories[categoryKey]
                        .map((issue, index) => createIssueItemHTML(categoryKey, index, issue))
                        .join('');
                }
            }
        });
    }
    
    // Initialize on page load
    initializeDisclosureUI();
    
    // ============================================
    // Detailed Items Management (Attached/Unattached Goods)
    // ============================================
    
    let itemCounter = { unattached: 0, attached: 0 };
    // Make itemsData globally accessible for window.handleItemsNA function
    window.itemsData = {
        unattached: [],
        attached: []
    };
    const itemsData = window.itemsData; // Local reference for convenience
    
    // Load existing items from hidden inputs
    function loadExistingItems() {
        const unattachedJson = document.getElementById('unattached_goods_json');
        const attachedJson = document.getElementById('attached_goods_exceptions_json');

        // Snapshot original values before any addItem calls mutate them via updateItemsJSON
        const unattachedInitial = unattachedJson ? unattachedJson.value : '';
        const attachedInitial = attachedJson ? attachedJson.value : '';

        console.log('📥 Loading existing items...');
        console.log('   • unattached_goods_json default:', unattachedInitial || 'EMPTY');
        console.log('   • attached_goods_exceptions_json default:', attachedInitial || 'EMPTY');
        console.log('   • itemsData before load:', JSON.stringify(window.itemsData));
        
        if (unattachedInitial) {
            try {
                const data = JSON.parse(unattachedInitial);
                console.log('   → Parsed unattached goods:', data);
                
                // Check if it's new format with metadata
                let items = [];
                let thisAppliesToMe = false;
                let notApplicable = false;
                let walkthroughDisclaimer = false;
                
                if (data && typeof data === 'object' && !Array.isArray(data) && data.items) {
                    // New format with metadata
                    items = data.items || [];
                    thisAppliesToMe = data.this_applies_to_me || false;
                    notApplicable = data.not_applicable || false;
                    walkthroughDisclaimer = data.walkthrough_disclaimer || false;
                } else if (Array.isArray(data)) {
                    // Old format (array)
                    items = data;
                }
                
                // Restore UI states
                const toggleBtn = document.getElementById('toggleUnattachedQuickAdd');
                const naCheckbox = document.getElementById('included_items_na');
                const walkthroughCheckbox = document.getElementById('unattached_walkthrough_disclaimer');
                
                if (thisAppliesToMe && toggleBtn) {
                    toggleBtn.classList.add('active');
                    const quickAddSection = document.getElementById('unattachedQuickAddSection');
                    if (quickAddSection) quickAddSection.style.display = 'block';
                    const toggleIcon = document.getElementById('unattachedToggleIcon');
                    if (toggleIcon) toggleIcon.style.transform = 'rotate(180deg)';
                }
                
                if (notApplicable && naCheckbox) {
                    naCheckbox.checked = true;
                    handleItemsNA('included', true);
                }
                
                if (walkthroughCheckbox) {
                    walkthroughCheckbox.checked = walkthroughDisclaimer;
                    // If "Not Applicable" is checked, the walkthrough disclaimer should always be enabled
                    if (notApplicable) {
                        walkthroughCheckbox.disabled = false;
                        walkthroughCheckbox.style.pointerEvents = '';
                        const walkthroughLabel = walkthroughCheckbox.closest('.selectable-option');
                        if (walkthroughLabel) {
                            walkthroughLabel.style.pointerEvents = '';
                            walkthroughLabel.style.cursor = 'pointer';
                        }
                        if (walkthroughDisclaimer) {
                            toggleWalkthroughDisclaimer('unattached', true);
                        } else {
                            toggleWalkthroughDisclaimer('unattached', false);
                        }
                    } else if (walkthroughDisclaimer) {
                        walkthroughCheckbox.disabled = false;
                        walkthroughCheckbox.style.pointerEvents = '';
                        const walkthroughLabel = walkthroughCheckbox.closest('.selectable-option');
                        if (walkthroughLabel) {
                            walkthroughLabel.style.pointerEvents = '';
                            walkthroughLabel.style.cursor = 'pointer';
                        }
                        toggleWalkthroughDisclaimer('unattached', true);
                    }
                }
                
                // Load items
                if (items.length > 0) {
                    if (typeof items[0] === 'string') {
                        // Old format - convert to new format
                        items.forEach(item => {
                            const cleanItem = item.replace(/^Other: /, '');
                            window.addItem('unattached', {
                                name: cleanItem,
                                brand: '',
                                location: '',
                                condition: '',
                                power_type: '',
                                ownership: 'owned',
                                rental_provider: '',
                                rental_assumption: '',
                                notes: '',
                                as_is: true,
                                tv_option: '',
                                tv_restore_wall: true,
                                restore_option: '',
                                photos: [],
                                receipts: []
                            });
                        });
                    } else {
                        // New format - load as is
                        items.forEach(item => {
                            window.addItem('unattached', item);
                        });
                    }
                }
            } catch (e) {
                console.error('Error parsing unattached goods:', e);
            }
        }
        
        let attachedLoaded = false;
        if (attachedInitial) {
            try {
                const data = JSON.parse(attachedInitial);
                console.log('   → Parsed attached goods:', data);
                
                // Check if it's new format with metadata
                let items = [];
                let thisAppliesToMe = false;
                let notApplicable = false;
                let walkthroughDisclaimer = false;
                
                if (data && typeof data === 'object' && !Array.isArray(data) && data.items) {
                    // New format with metadata
                    items = data.items || [];
                    thisAppliesToMe = data.this_applies_to_me || false;
                    notApplicable = data.not_applicable || false;
                    walkthroughDisclaimer = data.walkthrough_disclaimer || false;
                } else if (Array.isArray(data)) {
                    // Old format (array)
                    items = data;
                }
                
                // Restore UI states
                const toggleBtn = document.getElementById('toggleAttachedQuickAdd');
                const naCheckbox = document.getElementById('excluded_items_na');
                const walkthroughCheckbox = document.getElementById('attached_walkthrough_disclaimer');
                
                if (thisAppliesToMe && toggleBtn) {
                    toggleBtn.classList.add('active');
                    const quickAddSection = document.getElementById('attachedQuickAddSection');
                    if (quickAddSection) quickAddSection.style.display = 'block';
                    const toggleIcon = document.getElementById('attachedToggleIcon');
                    if (toggleIcon) toggleIcon.style.transform = 'rotate(180deg)';
                }
                
                if (notApplicable && naCheckbox) {
                    naCheckbox.checked = true;
                    handleItemsNA('excluded', true);
                }
                
                if (walkthroughCheckbox) {
                    walkthroughCheckbox.checked = walkthroughDisclaimer;
                    // If "Not Applicable" is checked, the walkthrough disclaimer should always be enabled
                    if (notApplicable) {
                        walkthroughCheckbox.disabled = false;
                        walkthroughCheckbox.style.pointerEvents = '';
                        const walkthroughLabel = walkthroughCheckbox.closest('.selectable-option');
                        if (walkthroughLabel) {
                            walkthroughLabel.style.pointerEvents = '';
                            walkthroughLabel.style.cursor = 'pointer';
                        }
                        if (walkthroughDisclaimer) {
                            toggleWalkthroughDisclaimer('attached', true);
                        } else {
                            toggleWalkthroughDisclaimer('attached', false);
                        }
                    } else if (walkthroughDisclaimer) {
                        walkthroughCheckbox.disabled = false;
                        walkthroughCheckbox.style.pointerEvents = '';
                        const walkthroughLabel = walkthroughCheckbox.closest('.selectable-option');
                        if (walkthroughLabel) {
                            walkthroughLabel.style.pointerEvents = '';
                            walkthroughLabel.style.cursor = 'pointer';
                        }
                        toggleWalkthroughDisclaimer('attached', true);
                    }
                }
                
                // Load items
                if (items.length > 0) {
                    if (typeof items[0] === 'string') {
                        // Old format
                        items.forEach(item => {
                            const cleanItem = item.replace(/^Other: /, '');
                            window.addItem('attached', {
                                name: cleanItem,
                                brand: '',
                                location: '',
                                condition: '',
                                power_type: 'hardwired',
                                ownership: 'owned',
                                rental_provider: '',
                                rental_assumption: '',
                                notes: '',
                                as_is: true, // Default: checked
                                tv_option: '',
                                tv_restore_wall: true,
                                restore_option: 'patch_paint',
                                photos: [],
                                receipts: []
                            });
                        });
                    } else {
                        // New format - load as is
                        items.forEach(item => {
                            window.addItem('attached', item);
                        });
                        attachedLoaded = items.length > 0;
                    }
                }
            } catch (e) {
                console.error('Error parsing attached goods:', e);
            }
        }

        // Auto-open quick add for sections that already have items
        if (window.itemsData.unattached.length > 0) {
            setQuickAddActiveState('unattached', true);
        }
        if (attachedLoaded || window.itemsData.attached.length > 0) {
            setQuickAddActiveState('attached', true);
        }
        
        // Final check: Ensure walkthrough disclaimer is enabled if "Not Applicable" is checked
        // This handles cases where state might not be properly restored
        setTimeout(() => {
            ['unattached', 'attached'].forEach(type => {
                const naCheckboxId = type === 'unattached' ? 'included_items_na' : 'excluded_items_na';
                const naCheckbox = document.getElementById(naCheckboxId);
                const walkthroughDisclaimer = document.getElementById(`${type}_walkthrough_disclaimer`);
                
                if (naCheckbox && naCheckbox.checked && walkthroughDisclaimer) {
                    // Ensure checkbox is enabled and clickable
                    walkthroughDisclaimer.disabled = false;
                    walkthroughDisclaimer.style.pointerEvents = '';
                    const walkthroughLabel = walkthroughDisclaimer.closest('.selectable-option');
                    if (walkthroughLabel) {
                        walkthroughLabel.style.pointerEvents = '';
                        walkthroughLabel.style.cursor = 'pointer';
                    }
                }
            });
        }, 100);
    }
    
    // Generate unique item ID
    function getItemId(type) {
        itemCounter[type] = (itemCounter[type] || 0) + 1;
        return `${type}_${itemCounter[type]}_${Date.now()}`;
    }
    
    // Add item form
    // Make addItem globally accessible
    window.addItem = function(type, data = {}) {
        const container = document.getElementById(`${type}-goods-list`);
        if (!container) return;
        
        const itemId = data.item_id || getItemId(type);
        const template = document.getElementById('item-form-template');
        if (!template) return;
        
        console.log('➕ Adding item:', type, data.name || 'New Item');
        
        let html = template.innerHTML;
        
        // Replace template variables
        const replacements = {
            '{{ITEM_ID}}': itemId,
            '{{NAME}}': data.name || '',
            '{{BRAND}}': data.brand || '',
            '{{LOCATION}}': data.location || '',
            '{{NOTES}}': data.notes || '',
            '{{RENTAL_PROVIDER}}': data.rental_provider || '',
            '{{CONDITION_NEW}}': data.condition === 'New' ? 'selected' : '',
            '{{CONDITION_GOOD}}': data.condition === 'Good' ? 'selected' : '',
            '{{CONDITION_FAIR}}': data.condition === 'Fair' ? 'selected' : '',
            '{{CONDITION_REPAIR}}': data.condition === 'Needs repair' ? 'selected' : '',
            '{{POWER_HARDWIRED}}': data.power_type === 'hardwired' ? 'checked' : '',
            '{{POWER_PLUGIN}}': data.power_type === 'plug-in' ? 'checked' : '',
            '{{POWER_BATTERY}}': data.power_type === 'battery' ? 'checked' : '',
            '{{OWNERSHIP_OWNED}}': (data.ownership || 'owned') === 'owned' ? 'checked' : '',
            '{{OWNERSHIP_RENTED}}': data.ownership === 'rented' ? 'checked' : '',
            '{{RENTAL_BUYER}}': data.rental_assumption === 'buyer_assumes' ? 'checked' : '',
            '{{RENTAL_SELLER}}': data.rental_assumption === 'seller_buys_out' ? 'checked' : '',
            '{{TV_TV_ONLY}}': data.tv_option === 'tv_only' ? 'checked' : '',
            '{{TV_BOTH}}': data.tv_option === 'tv_and_bracket' ? 'checked' : '',
            '{{TV_TAKE_ALL}}': data.tv_option === 'take_all' ? 'checked' : '',
            '{{TV_RESTORE_WALL}}': (data.tv_restore_wall !== false) ? 'checked' : '',
            '{{RESTORE_REPLACE}}': data.restore_option === 'replace_equivalent' ? 'checked' : '',
            '{{RESTORE_PATCH}}': data.restore_option === 'patch_paint' ? 'checked' : '',
            '{{RESTORE_NONE}}': data.restore_option === 'none' ? 'checked' : '',
            '{{AS_IS_CHECKED}}': data.as_is === false ? '' : 'checked'
        };
        
        Object.keys(replacements).forEach(key => {
            html = html.replace(new RegExp(key, 'g'), replacements[key]);
        });
        
        const itemDiv = document.createElement('div');
        itemDiv.innerHTML = html;
        container.appendChild(itemDiv.firstElementChild);
        
        // Add to itemsData FIRST before setting up listeners
        // This ensures attachments can be loaded when setupItemListeners is called
        // Ensure photos and receipts arrays exist
        const itemDataForStorage = {
            item_id: itemId,
            ...data,
            photos: data.photos || [],
            receipts: data.receipts || []
        };
        window.itemsData[type].push(itemDataForStorage);
        
        // Setup event listeners for this item (now itemsData has the item)
        setupItemListeners(itemId, type);
        
        // Show/hide special sections based on item type
        if (data.name && data.name.toLowerCase().includes('tv')) {
            showTVOptions(itemId);
            // Initialize restore section visibility based on TV option
            setTimeout(() => updateTVRestoreVisibility(itemId), 0);
        } else {
            // If not TV, ensure TV options are hidden and not required
            hideTVOptions(itemId);
        }
        if (type === 'attached') {
            showRestoreOptions(itemId);
        }
        if (data.ownership === 'rented') {
            showRentalDetails(itemId);
        }
        
        console.log('💾 Current items data:', type, '=', window.itemsData[type].length, 'items');
        window.updateItemsJSON();
        
        // Preserve Quick Add section state before updating disclaimer
        const quickAddSection = document.getElementById(`${type}QuickAddSection`);
        const toggleBtn = document.getElementById(`toggle${type === 'unattached' ? 'Unattached' : 'Attached'}QuickAdd`);
        const toggleIcon = document.getElementById(`${type}ToggleIcon`);
        const wasQuickAddOpen = quickAddSection && (quickAddSection.style.display !== 'none' && quickAddSection.style.display !== '');
        
        // Update walk-through disclaimer states after adding item
        updateWalkthroughDisclaimerStates();
        
        // Restore Quick Add section if it was open (disclaimer update might have closed it)
        if (wasQuickAddOpen) {
            setTimeout(() => {
                if (quickAddSection) {
                    quickAddSection.style.display = 'block';
                }
                if (toggleBtn) {
                    toggleBtn.classList.add('active');
                }
                if (toggleIcon) {
                    toggleIcon.style.transform = 'rotate(180deg)';
                }
            }, 10);
        }
        
        // Ensure hidden TV options don't have required attribute
        setTimeout(() => {
            removeRequiredFromHiddenTVOptions();
        }, 50);
    }
    
    // Setup event listeners for item
    function setupItemListeners(itemId, type) {
        const card = document.querySelector(`[data-item-id="${itemId}"]`);
        if (!card) return;
        
        // Name change - check if TV
        const nameInput = card.querySelector('.item-name-input');
        if (nameInput) {
            nameInput.addEventListener('input', function() {
                const isTV = this.value.toLowerCase().includes('tv');
                if (isTV && type === 'unattached') {
                    showTVOptions(itemId);
                    // Update restore section visibility based on current TV option
                    updateTVRestoreVisibility(itemId);
                } else {
                    hideTVOptions(itemId);
                    hideTVRestoreOptions(itemId);
                }
                updateItemData(itemId, type);
                updateSchedulePreview(itemId, type);
            });
        }
        
        // TV option change - show/hide restore section
        const tvOptionRadios = card.querySelectorAll(`input[name="tv_option_${itemId}"]`);
        tvOptionRadios.forEach(radio => {
            radio.addEventListener('change', function() {
                updateTVRestoreVisibility(itemId);
                updateItemData(itemId, type);
                updateSchedulePreview(itemId, type);
            });
        });
        
        // Initialize TV restore visibility if TV option is already set
        if (tvOptionRadios.length > 0) {
            updateTVRestoreVisibility(itemId);
        }
        
        // Ownership change
        const ownershipRadios = card.querySelectorAll(`input[name="ownership_${itemId}"]`);
        ownershipRadios.forEach(radio => {
            radio.addEventListener('change', function() {
                if (this.value === 'rented') {
                    showRentalDetails(itemId);
                } else {
                    hideRentalDetails(itemId);
                }
                updateItemData(itemId, type);
            });
        });
        
        // As-is checkbox - update style
        const asIsCheckbox = card.querySelector('.item-as-is-input');
        if (asIsCheckbox) {
            asIsCheckbox.addEventListener('change', function() {
                updateAsIsCheckboxStyle(this);
                updateItemData(itemId, type);
            });
            // Initialize style on page load
            updateAsIsCheckboxStyle(asIsCheckbox);
        }
        
        // All inputs - update data
        card.querySelectorAll('input, select, textarea').forEach(input => {
            if (input.type === 'file') return;
            input.addEventListener('change', function() {
                updateItemData(itemId, type);
                updateSchedulePreview(itemId, type);
            });
            input.addEventListener('input', function() {
                updateItemData(itemId, type);
                updateSchedulePreview(itemId, type);
            });
        });
        
        // File upload handlers
        const photoInput = card.querySelector('.item-photo-input');
        const receiptInput = card.querySelector('.item-receipt-input');
        const photosPreview = card.querySelector('.item-photos-preview');
        const receiptPreview = card.querySelector('.item-receipt-preview');
        
        if (photoInput) {
            photoInput.addEventListener('change', function() {
                handleItemFileUpload(this, itemId, type, 'photo', photosPreview);
            });
        }
        
        if (receiptInput) {
            receiptInput.addEventListener('change', function() {
                handleItemFileUpload(this, itemId, type, 'receipt', receiptPreview);
            });
        }
        
        // Load existing attachments if any
        const itemData = window.itemsData[type].find(i => i.item_id === itemId);
        if (itemData) {
            console.log(`📎 Loading attachments for item ${itemId} (${type}):`, {
                photos: itemData.photos?.length || 0,
                receipts: itemData.receipts?.length || 0,
                itemData: itemData
            });
            
            if (itemData.photos && itemData.photos.length > 0 && photosPreview) {
                console.log(`   → Displaying ${itemData.photos.length} photo(s)`);
                displayItemAttachments(itemData.photos, photosPreview, itemId, type, 'photo');
            }
            if (itemData.receipts && itemData.receipts.length > 0 && receiptPreview) {
                console.log(`   → Displaying ${itemData.receipts.length} receipt(s)`);
                displayItemAttachments(itemData.receipts, receiptPreview, itemId, type, 'receipt');
            }
        } else {
            console.warn(`⚠️ Item data not found for item ${itemId} (${type}). Available items:`, window.itemsData[type].map(i => i.item_id));
        }
    }
    
    // Update item data
    function updateItemData(itemId, type) {
        const card = document.querySelector(`[data-item-id="${itemId}"]`);
        if (!card) return;
        
        // Preserve existing attachments
        const existingItem = window.itemsData[type].find(i => i.item_id === itemId);
        const existingPhotos = existingItem?.photos || [];
        const existingReceipts = existingItem?.receipts || [];
        
        const item = {
            item_id: itemId,
            name: card.querySelector('.item-name-input')?.value || '',
            brand: card.querySelector('.item-brand-input')?.value || '',
            location: card.querySelector('.item-location-input')?.value || '',
            condition: card.querySelector('.item-condition-input')?.value || '',
            power_type: card.querySelector(`input[name="power_type_${itemId}"]:checked`)?.value || '',
            ownership: card.querySelector(`input[name="ownership_${itemId}"]:checked`)?.value || 'owned',
            rental_provider: card.querySelector('.item-rental-provider')?.value || '',
            rental_assumption: card.querySelector(`input[name="rental_assumption_${itemId}"]:checked`)?.value || '',
            notes: card.querySelector('.item-notes-input')?.value || '',
            as_is: card.querySelector('.item-as-is-input')?.checked ?? true, // Default: true (checked)
            tv_option: card.querySelector(`input[name="tv_option_${itemId}"]:checked`)?.value || '',
            tv_restore_wall: card.querySelector(`#tv_restore_wall_${itemId}`)?.checked ?? true, // Default true
            restore_option: card.querySelector(`input[name="restore_option_${itemId}"]:checked`)?.value || '',
            photos: existingPhotos,
            receipts: existingReceipts
        };
        
        const index = window.itemsData[type].findIndex(i => i.item_id === itemId);
        if (index >= 0) {
            window.itemsData[type][index] = item;
        } else {
            window.itemsData[type].push(item);
        }
        
        window.updateItemsJSON();
        
        // Update walk-through disclaimer states when item data changes
        // (especially important for ownership/restore_option changes)
        // Only update if not disabled (to avoid unnecessary updates)
        setTimeout(() => {
            updateWalkthroughDisclaimerStates();
        }, 50);
    }
    
    // Update JSON hidden inputs
    // Make updateItemsJSON globally accessible
    window.updateItemsJSON = function() {
        const unattachedInput = document.getElementById('unattached_goods_json');
        const attachedInput = document.getElementById('attached_goods_exceptions_json');
        
        if (unattachedInput) {
            try {
                // Clean the data before stringifying
                const cleanData = window.itemsData.unattached.map(item => {
                    const cleaned = { ...item };
                    // Remove any circular references or functions
                    Object.keys(cleaned).forEach(key => {
                        if (typeof cleaned[key] === 'function') {
                            delete cleaned[key];
                        }
                    });
                    return cleaned;
                });
                
                // Get state information
                const toggleBtn = document.getElementById('toggleUnattachedQuickAdd');
                const naCheckbox = document.getElementById('included_items_na');
                const walkthroughDisclaimer = document.getElementById('unattached_walkthrough_disclaimer');
                
                // Create JSON object with items and metadata
                const jsonData = {
                    items: cleanData,
                    this_applies_to_me: toggleBtn ? toggleBtn.classList.contains('active') : false,
                    not_applicable: naCheckbox ? naCheckbox.checked : false,
                    walkthrough_disclaimer: walkthroughDisclaimer ? walkthroughDisclaimer.checked : false
                };
                
                unattachedInput.value = JSON.stringify(jsonData);
                console.log('✅ Updated unattached_goods_json:', cleanData.length, 'items, NA:', jsonData.not_applicable, 'Disclaimer:', jsonData.walkthrough_disclaimer);
            } catch (e) {
                console.error('❌ Error stringifying unattached goods:', e);
                unattachedInput.value = JSON.stringify({ items: [], this_applies_to_me: false, not_applicable: false, walkthrough_disclaimer: false });
            }
        }
        if (attachedInput) {
            try {
                // Clean the data before stringifying
                const cleanData = window.itemsData.attached.map(item => {
                    const cleaned = { ...item };
                    // Remove any circular references or functions
                    Object.keys(cleaned).forEach(key => {
                        if (typeof cleaned[key] === 'function') {
                            delete cleaned[key];
                        }
                    });
                    return cleaned;
                });
                
                // Get state information
                const toggleBtn = document.getElementById('toggleAttachedQuickAdd');
                const naCheckbox = document.getElementById('excluded_items_na');
                const walkthroughDisclaimer = document.getElementById('attached_walkthrough_disclaimer');
                
                // Create JSON object with items and metadata
                const jsonData = {
                    items: cleanData,
                    this_applies_to_me: toggleBtn ? toggleBtn.classList.contains('active') : false,
                    not_applicable: naCheckbox ? naCheckbox.checked : false,
                    walkthrough_disclaimer: walkthroughDisclaimer ? walkthroughDisclaimer.checked : false
                };
                
                attachedInput.value = JSON.stringify(jsonData);
                console.log('✅ Updated attached_goods_exceptions_json:', cleanData.length, 'items, NA:', jsonData.not_applicable, 'Disclaimer:', jsonData.walkthrough_disclaimer);
            } catch (e) {
                console.error('❌ Error stringifying attached goods:', e);
                attachedInput.value = JSON.stringify({ items: [], this_applies_to_me: false, not_applicable: false, walkthrough_disclaimer: false });
            }
        }
        
        // Update quick-add button states
        updateQuickAddButtonStates();
    }
    
    // Check if there are items that require walk-through inspection
    function hasWalkthroughItems(type) {
        if (!window.itemsData[type] || window.itemsData[type].length === 0) {
            return false;
        }
        
        if (type === 'unattached') {
            // For unattached: if any item exists, needs walk-through
            return window.itemsData[type].length > 0;
        } else if (type === 'attached') {
            // For attached: check if any item has:
            // 1. restore_option (replace_equivalent or patch_paint)
            // 2. rental_assumption = 'buyer_assumes'
            return window.itemsData[type].some(item => {
                // Check for restore/remove operations
                if (item.restore_option && 
                    (item.restore_option === 'replace_equivalent' || 
                     item.restore_option === 'patch_paint')) {
                    return true;
                }
                // Check for rental equipment assumption
                if (item.ownership === 'rented' && 
                    item.rental_assumption === 'buyer_assumes') {
                    return true;
                }
                // Any attached item listed means it's being removed/restored
                return true;
            });
        }
        
        return false;
    }
    
    // Update walk-through disclaimer states based on items
    function updateWalkthroughDisclaimerStates() {
        ['unattached', 'attached'].forEach(type => {
            const walkthroughDisclaimer = document.getElementById(`${type}_walkthrough_disclaimer`);
            if (!walkthroughDisclaimer) return;
            
            // Check if "Not Applicable" is checked - if so, checkbox should always be enabled
            const naCheckboxId = type === 'unattached' ? 'included_items_na' : 'excluded_items_na';
            const naCheckbox = document.getElementById(naCheckboxId);
            const isNotApplicable = naCheckbox && naCheckbox.checked;
            
            const hasItems = hasWalkthroughItems(type);
            
            // If "Not Applicable" is checked, always enable the checkbox
            if (isNotApplicable) {
                walkthroughDisclaimer.disabled = false;
                walkthroughDisclaimer.style.pointerEvents = '';
                const walkthroughLabel = walkthroughDisclaimer.closest('.selectable-option');
                if (walkthroughLabel) {
                    walkthroughLabel.style.pointerEvents = '';
                    walkthroughLabel.style.cursor = 'pointer';
                }
                // Don't auto-check it, just ensure it's enabled
                return;
            }
            
            if (hasItems) {
                // Enable the checkbox
                walkthroughDisclaimer.disabled = false;
                // Ensure pointer-events is enabled on the checkbox
                walkthroughDisclaimer.style.pointerEvents = '';
                // Also ensure the parent label is clickable
                const walkthroughLabel = walkthroughDisclaimer.closest('.selectable-option');
                if (walkthroughLabel) {
                    walkthroughLabel.style.pointerEvents = '';
                    walkthroughLabel.style.cursor = 'pointer';
                }
                // Set to checked by default if not already checked by user
                if (!walkthroughDisclaimer.hasAttribute('data-user-toggled')) {
                    walkthroughDisclaimer.checked = true;
                    toggleWalkthroughDisclaimer(type, true);
                }
            } else {
                // Disable the checkbox and uncheck
                walkthroughDisclaimer.disabled = true;
                walkthroughDisclaimer.checked = false;
                walkthroughDisclaimer.removeAttribute('data-user-toggled');
                // Set pointer-events to none when disabled
                walkthroughDisclaimer.style.pointerEvents = 'none';
                const walkthroughLabel = walkthroughDisclaimer.closest('.selectable-option');
                if (walkthroughLabel) {
                    walkthroughLabel.style.pointerEvents = 'none';
                    walkthroughLabel.style.cursor = 'not-allowed';
                }
                toggleWalkthroughDisclaimer(type, false);
            }
        });
    }
    
    // Remove item
    window.removeItem = function(button) {
        const card = button.closest('.item-form-card');
        if (!card) return;
        
        const itemId = card.dataset.itemId;
        const type = itemId.startsWith('unattached_') ? 'unattached' : 'attached';
        
        window.itemsData[type] = window.itemsData[type].filter(i => i.item_id !== itemId);
        card.remove();
        window.updateItemsJSON();
        
        // Update quick-add button states after removing
        updateQuickAddButtonStates();
        
        // Update walk-through disclaimer states after removing item
        setTimeout(() => {
            updateWalkthroughDisclaimerStates();
            // Ensure hidden TV options don't have required attribute
            removeRequiredFromHiddenTVOptions();
        }, 50);
    };
    
    // Function to update quick-add button states
    function updateQuickAddButtonStates() {
        document.querySelectorAll('.quick-add-btn').forEach(btn => {
            const itemName = btn.dataset.item;
            const type = btn.dataset.type === 'unattached' ? 'unattached' : 'attached';
            
            // Check if this item exists in the itemsData
            const itemExists = window.itemsData[type].some(item => item.name === itemName);
            
            if (itemExists) {
                btn.classList.add('active');
            } else {
                btn.classList.remove('active');
            }
        });
    }
    
    // Quick add button handler
    document.querySelectorAll('.quick-add-btn').forEach(btn => {
        btn.addEventListener('click', function() {
            const itemName = this.dataset.item;
            const type = this.dataset.type;
            const isTV = this.dataset.isTv === 'true';
            const isTVBracket = this.dataset.isTvBracket === 'true';
            
            // Ensure Quick Add section stays open
            const quickAddSection = document.getElementById(`${type}QuickAddSection`);
            const toggleBtn = document.getElementById(`toggle${type === 'unattached' ? 'Unattached' : 'Attached'}QuickAdd`);
            const toggleIcon = document.getElementById(`${type}ToggleIcon`);
            
            const itemData = {
                name: itemName,
                brand: '',
                location: '',
                condition: '',
                power_type: type === 'attached' ? 'hardwired' : 'plug-in',
                ownership: 'owned',
                notes: '',
                as_is: true, // Default: checked
                tv_option: isTV ? 'tv_and_bracket' : '',
                tv_restore_wall: true,
                restore_option: type === 'attached' ? 'patch_paint' : ''
            };
            
            window.addItem(type, itemData);
            
            // Update button states after adding
            updateQuickAddButtonStates();
            
            // Keep Quick Add section visible after adding item
            if (quickAddSection) {
                quickAddSection.style.display = 'block';
            }
            if (toggleBtn) {
                toggleBtn.classList.add('active');
            }
            if (toggleIcon) {
                toggleIcon.style.transform = 'rotate(180deg)';
            }
            
            // Update walk-through disclaimer states (called inside addItem via updateItemsJSON)
            
            // Scroll to the new item
            setTimeout(() => {
                const container = document.getElementById(`${type}-goods-list`);
                if (container && container.lastElementChild) {
                    container.lastElementChild.scrollIntoView({ behavior: 'smooth', block: 'nearest' });
                }
            }, 100);
        });
    });
    
    // Add item button handlers
    document.getElementById('add-unattached-item-btn')?.addEventListener('click', function() {
        window.addItem('unattached', { name: '', as_is: true }); // Default: checked
        // Walk-through disclaimer update is handled in addItem via updateItemsJSON
    });
    
    document.getElementById('add-attached-item-btn')?.addEventListener('click', function() {
        window.addItem('attached', { name: '', power_type: 'hardwired', restore_option: 'patch_paint', as_is: true }); // Default: checked
        // Walk-through disclaimer update is handled in addItem via updateItemsJSON
    });
    
    // Helper functions
    function showTVOptions(itemId) {
        const tvDiv = document.getElementById(`tv-options-${itemId}`);
        if (tvDiv) {
            tvDiv.style.display = 'block';
            // Add required to TV option radios when shown
            const tvRadios = tvDiv.querySelectorAll('input[type="radio"][name^="tv_option_"]');
            tvRadios.forEach(radio => {
                radio.setAttribute('required', 'required');
            });
        }
    }
    
    function hideTVOptions(itemId) {
        const tvDiv = document.getElementById(`tv-options-${itemId}`);
        if (tvDiv) {
            tvDiv.style.display = 'none';
            // Remove required from TV option radios when hidden
            const tvRadios = tvDiv.querySelectorAll('input[type="radio"][required]');
            tvRadios.forEach(radio => {
                radio.removeAttribute('required');
            });
        }
    }
    
    function showRestoreOptions(itemId) {
        const restoreDiv = document.getElementById(`restore-options-${itemId}`);
        if (restoreDiv) restoreDiv.style.display = 'block';
    }
    
    function showRentalDetails(itemId) {
        const rentalDiv = document.getElementById(`rental-details-${itemId}`);
        if (rentalDiv) rentalDiv.style.display = 'block';
    }
    
    function hideRentalDetails(itemId) {
        const rentalDiv = document.getElementById(`rental-details-${itemId}`);
        if (rentalDiv) rentalDiv.style.display = 'none';
    }
    
    function updateTVRestoreVisibility(itemId) {
        const tvRestoreDiv = document.getElementById(`tv-restore-options-${itemId}`);
        if (!tvRestoreDiv) return;
        
        const selectedOption = document.querySelector(`input[name="tv_option_${itemId}"]:checked`)?.value;
        
        // Show restore section only for options A (tv_only) and C (take_all)
        // Hide for option B (tv_and_bracket)
        if (selectedOption === 'tv_and_bracket') {
            tvRestoreDiv.style.display = 'none';
        } else if (selectedOption === 'tv_only' || selectedOption === 'take_all') {
            tvRestoreDiv.style.display = 'block';
            // Set default to checked if not already set
            const restoreCheckbox = document.getElementById(`tv_restore_wall_${itemId}`);
            if (restoreCheckbox && !restoreCheckbox.hasAttribute('checked')) {
                restoreCheckbox.checked = true;
            }
        } else {
            tvRestoreDiv.style.display = 'none';
        }
    }
    
    function hideTVRestoreOptions(itemId) {
        const tvRestoreDiv = document.getElementById(`tv-restore-options-${itemId}`);
        if (tvRestoreDiv) tvRestoreDiv.style.display = 'none';
    }
    
    // Generate schedule text
    function generateScheduleText(item, type) {
        let parts = [];
        
        // Name
        if (item.brand) {
            parts.push(`${item.name} (${item.brand})`);
        } else {
            parts.push(item.name);
        }
        
        // Location
        if (item.location) {
            parts.push(`(${item.location})`);
        }
        
        // Notes
        if (item.notes) {
            parts.push(`— ${item.notes}`);
        }
        
        // Rental
        if (item.ownership === 'rented' && item.rental_provider) {
            if (item.rental_assumption === 'buyer_assumes') {
                parts.push(`— Buyer to assume rental agreement with ${item.rental_provider}`);
            } else {
                parts.push(`— Seller to buy out ${item.rental_provider} rental prior to closing`);
            }
        }
        
        // Restoration (for attached)
        if (type === 'attached' && item.restore_option) {
            if (item.restore_option === 'patch_paint') {
                parts.push(`— Seller to patch/paint mounting holes, colour match to adjacent wall`);
            } else if (item.restore_option === 'replace_equivalent') {
                parts.push(`— Seller to replace with equivalent alternative`);
            }
        }
        
        // TV special handling
        if (item.tv_option === 'tv_only') {
            const restoreText = item.tv_restore_wall ? 'patch/paint mounting holes to reasonably match adjacent surfaces' : '';
            parts.push(`— Seller to remove the wall-mount bracket${restoreText ? ' and ' + restoreText : ''}. TV remains; bracket excluded.`);
        } else if (item.tv_option === 'tv_and_bracket') {
            parts.push(`— TV and wall-mount bracket to remain and convey with the Property.`);
        } else if (item.tv_option === 'take_all') {
            const restoreText = item.tv_restore_wall ? 'patch/paint mounting holes to reasonably match adjacent surfaces' : '';
            parts.push(`— Seller to remove TV and wall-mount bracket${restoreText ? ' and ' + restoreText : ''}.`);
        }
        
        // As-is
        if (item.as_is) {
            parts.push(`— as-is, no value consideration`);
        }
        
        return parts.join(' ');
    }
    
    // Update schedule preview
    function updateSchedulePreview(itemId, type) {
        const card = document.querySelector(`[data-item-id="${itemId}"]`);
        if (!card) return;
        
        const previewDiv = card.querySelector('.schedule-preview');
        const previewText = card.querySelector('.schedule-text-preview');
        if (!previewDiv || !previewText) return;
        
        const item = window.itemsData[type].find(i => i.item_id === itemId);
        if (!item || !item.name) {
            previewDiv.style.display = 'none';
                return;
            }
            
        const scheduleText = generateScheduleText(item, type);
        previewText.textContent = scheduleText;
        previewDiv.style.display = 'block';
    }
    
    // Handle NA checkbox - update the global function to use itemsData if available
    const originalHandleItemsNA = window.handleItemsNA;
    window.handleItemsNA = function(type, checked) {
        // Call original function first
        if (originalHandleItemsNA) {
            originalHandleItemsNA(type, checked);
        }
        
        // Additional logic that requires itemsData (only after DOMContentLoaded)
        if (typeof window.itemsData !== 'undefined') {
            const container = document.getElementById(`${type === 'included' ? 'unattached' : 'attached'}-goods-list`);
            if (checked && container) {
            window.itemsData[type === 'included' ? 'unattached' : 'attached'] = [];
            window.updateItemsJSON();
            }
        }
    };
    
    // Walk-through disclaimer toggle
    window.toggleWalkthroughDisclaimer = function(type, checked) {
        const disclaimerDiv = document.getElementById(`${type}_disclaimer_text`);
        const disclaimerCheckbox = document.getElementById(`${type}_walkthrough_disclaimer`);
        const disclaimerLabel = disclaimerCheckbox ? disclaimerCheckbox.closest('.selectable-option') : null;
        
        // Get "This applies to me" toggle button and section
        const toggleBtn = document.getElementById(`toggle${type === 'unattached' ? 'Unattached' : 'Attached'}QuickAdd`);
        const quickAddSection = document.getElementById(`${type}QuickAddSection`);
        const toggleIcon = document.getElementById(`${type}ToggleIcon`);
        const addBtn = document.getElementById(`add-${type}-item-btn`);
        
        if (disclaimerDiv) {
            disclaimerDiv.style.display = checked ? 'block' : 'none';
        }
        
        // Add/remove active class for blue styling
        if (disclaimerLabel) {
            if (checked) {
                disclaimerLabel.classList.add('active');
                // Do NOT hide Quick Add section - it should remain visible when user is adding items
                // User may want to add more items after enabling disclaimer
            } else {
                disclaimerLabel.classList.remove('active');
            }
        }
        
        // Track user interaction (allow them to toggle it off even if items exist)
        if (disclaimerCheckbox && !disclaimerCheckbox.disabled) {
            disclaimerCheckbox.setAttribute('data-user-toggled', 'true');
        }
    };
    
    // toggleQuickAddSection is already defined globally, no need to redefine
    
    // Load existing items on page load
    loadExistingItems();
    
    // Remove required from all hidden TV options after loading items
    function removeRequiredFromHiddenTVOptions() {
        // Method 1: Check all TV options containers directly
        document.querySelectorAll('[id^="tv-options-"]').forEach(tvDiv => {
            const isHidden = tvDiv.style.display === 'none' || 
                           getComputedStyle(tvDiv).display === 'none' ||
                           tvDiv.offsetParent === null;
            
            if (isHidden) {
                const radios = tvDiv.querySelectorAll('input[type="radio"]');
                radios.forEach(radio => {
                    radio.removeAttribute('required');
                });
            }
        });
        
        // Method 2: Find all TV option radio buttons and check their containers
        form.querySelectorAll('input[type="radio"][name^="tv_option_"]').forEach(radio => {
            // Find parent container with tv-options- id
            let parent = radio.parentElement;
            let tvOptionsDiv = null;
            while (parent && parent !== form) {
                if (parent.id && parent.id.startsWith('tv-options-')) {
                    tvOptionsDiv = parent;
                    break;
                }
                parent = parent.parentElement;
            }
            
            if (tvOptionsDiv) {
                const isHidden = tvOptionsDiv.style.display === 'none' || 
                               getComputedStyle(tvOptionsDiv).display === 'none' ||
                               tvOptionsDiv.offsetParent === null;
                
                if (isHidden) {
                    radio.removeAttribute('required');
            }
            } else if (radio.offsetParent === null) {
                // If we can't find the container but radio is not visible, remove required
                radio.removeAttribute('required');
            }
        });
    }
    
    // Update quick-add button states after loading existing items
    setTimeout(() => {
        updateQuickAddButtonStates();
        removeRequiredFromHiddenTVOptions();
    }, 100);
    
    // Initialize selectable option states on page load
    function initializeSelectableStates() {
        // Check "Not Applicable" states
        ['included', 'excluded'].forEach(type => {
            const naCheckbox = document.getElementById(`${type === 'included' ? 'included' : 'excluded'}_items_na`);
            if (naCheckbox && naCheckbox.checked) {
                const naLabel = naCheckbox.closest('.selectable-option');
                if (naLabel) naLabel.classList.add('active');
            }
            
            const disclaimerCheckbox = document.getElementById(`${type === 'included' ? 'unattached' : 'attached'}_walkthrough_disclaimer`);
            if (disclaimerCheckbox && disclaimerCheckbox.checked) {
                const disclaimerLabel = disclaimerCheckbox.closest('.selectable-option');
                if (disclaimerLabel) disclaimerLabel.classList.add('active');
                // Show disclaimer text if checked
                const disclaimerText = document.getElementById(`${type === 'included' ? 'unattached' : 'attached'}_disclaimer_text`);
                if (disclaimerText) {
                    disclaimerText.style.display = 'block';
                }
            }
        });
        
        // Check "This applies to me" button states (if Quick Add section is visible)
        ['unattached', 'attached'].forEach(type => {
            const section = document.getElementById(`${type}QuickAddSection`);
            const toggleBtn = document.getElementById(`toggle${type === 'unattached' ? 'Unattached' : 'Attached'}QuickAdd`);
            if (section && toggleBtn && section.style.display !== 'none') {
                toggleBtn.classList.add('active');
                // Show Add Item button if section is visible
                const addItemBtn = document.getElementById(`add-${type}-item-btn`);
                if (addItemBtn) {
                    addItemBtn.style.display = 'block';
                }
            }
        });
        
        // Update walk-through disclaimer states on page load
        updateWalkthroughDisclaimerStates();
    }
    
    // Initialize states after page load
    setTimeout(() => {
        initializeSelectableStates();
        // Remove required from hidden TV options after initialization
        removeRequiredFromHiddenTVOptions();
    }, 300);
    
    // Also run after a longer delay to catch any dynamically loaded items
    setTimeout(() => {
        removeRequiredFromHiddenTVOptions();
    }, 500);
    
    // ============================================
    // Tenancy Information Management
    // ============================================
    
    const tenancyDetailFieldIds = ['lease_type', 'tenant_count', 'lease_start', 'rent_amount', 'rent_frequency', 'deposit_amount'];

    function setTenancyFieldState(isTenant) {
        tenancyDetailFieldIds.forEach(fieldId => {
            const field = document.getElementById(fieldId);
            if (!field) return;

            if (isTenant) {
                field.disabled = false;
                field.required = true;
            } else {
                field.required = false;
                field.removeAttribute('required');
                field.disabled = true;
                if (field.tagName === 'SELECT') {
                    field.selectedIndex = 0;
                } else if (field.tagName === 'INPUT' && (field.type === 'number' || field.type === 'date' || field.type === 'text')) {
                    field.value = '';
                }
            }
        });
    }

    // Handle tenancy status change
    window.handleTenancyStatusChange = function(status) {
        const detailsSection = document.getElementById('tenancyDetailsSection');
        const isTenant = status === 'tenant';
        
        if (detailsSection) {
            detailsSection.style.display = isTenant ? 'block' : 'none';
        }

        setTenancyFieldState(isTenant);
        updateTenancyJSON();
        
        // Trigger auto-save to ensure radio button state is saved
        if (typeof triggerAutoSave === 'function') {
            triggerAutoSave();
        }
    };
    
    // Helper function to delete file from server without confirmation
    async function deleteFileFromServer(docId) {
        try {
            const response = await fetch('../legal_papers/delete_rpr_insurance_api.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify({
                    file_id: parseInt(docId, 10)
                })
            });
            
            const data = await response.json();
            if (data.success && data.db_deleted) {
                console.log('✅ File deleted from server:', docId);
                return true;
            } else {
                console.warn('⚠️ File deletion failed:', data.message);
                return false;
            }
        } catch (error) {
            console.error('❌ Error deleting file:', error);
            return false;
        }
    }
    
    // Handle handover type change
    window.handleHandoverTypeChange = async function(type) {
        const vacantSummarySection = document.getElementById('vacantSummarySection');
        const tenancyDetailsForm = document.getElementById('tenancyDetailsForm');
        const vacantNoticeBadge = document.getElementById('vacantNoticeBadge');
        const vacantNoticeSection = document.getElementById('vacantNoticeSection');
        
        // Clear fields when switching between types
        if (type === 'vacant') {
            // Clear all assume-related fields (tenancyDetailsForm)
            if (tenancyDetailsForm) {
                // Delete lease_documents files from server and remove badges
                const leaseDocsContainer = document.getElementById('leaseDocsContainer');
                if (leaseDocsContainer) {
                    const leaseDocBadges = leaseDocsContainer.querySelectorAll('.uploaded-file-badge');
                    const deletePromises = [];
                    leaseDocBadges.forEach(badge => {
                        const docId = badge.getAttribute('data-doc-id');
                        if (docId) {
                            deletePromises.push(deleteFileFromServer(docId));
                        }
                    });
                    // Wait for all deletions to complete
                    await Promise.all(deletePromises);
                    // Remove all badges
                    leaseDocBadges.forEach(badge => {
                        badge.remove();
                    });
                }
                
                // Delete rent_ledger files from server and remove badges
                const rentLedgerContainer = document.getElementById('rentLedgerContainer');
                if (rentLedgerContainer) {
                    const rentLedgerBadges = rentLedgerContainer.querySelectorAll('.uploaded-file-badge');
                    const deletePromises = [];
                    rentLedgerBadges.forEach(badge => {
                        const docId = badge.getAttribute('data-doc-id');
                        if (docId) {
                            deletePromises.push(deleteFileFromServer(docId));
                        }
                    });
                    // Wait for all deletions to complete
                    await Promise.all(deletePromises);
                    // Remove all badges
                    rentLedgerBadges.forEach(badge => {
                        badge.remove();
                    });
                }
                
                // Clear all text inputs
                const textInputs = tenancyDetailsForm.querySelectorAll('input[type="text"], input[type="number"], input[type="date"]');
                textInputs.forEach(input => {
                    input.value = '';
                });
                
                // Clear all select dropdowns
                const selects = tenancyDetailsForm.querySelectorAll('select');
                selects.forEach(select => {
                    select.selectedIndex = 0; // Reset to first option (empty/default)
                });
                
                // Clear all textareas
                const textareas = tenancyDetailsForm.querySelectorAll('textarea');
                textareas.forEach(textarea => {
                    textarea.value = '';
                });
                
                // Uncheck all utility checkboxes and update button styles
                const utilityCheckboxes = tenancyDetailsForm.querySelectorAll('input[type="checkbox"][name="utilities[]"]');
                utilityCheckboxes.forEach(checkbox => {
                    checkbox.checked = false;
                    const button = checkbox.closest('.utility-button');
                    if (button && typeof window.updateUtilityButtonStyle === 'function') {
                        window.updateUtilityButtonStyle(button);
                    }
                });
                
                // Uncheck condo_manager_notified checkbox
                const condoManagerNotified = document.getElementById('condo_manager_notified');
                if (condoManagerNotified) {
                    condoManagerNotified.checked = false;
                }
                
                // Clear file inputs
                const fileInputs = tenancyDetailsForm.querySelectorAll('input[type="file"]');
                fileInputs.forEach(input => {
                    input.value = '';
                });
            }
        } else if (type === 'assume') {
            // Clear all vacant-related fields
            // Clear vacant_summary
            const vacantSummary = document.getElementById('vacant_summary');
            if (vacantSummary) {
                vacantSummary.value = '';
            }
            
            // Clear vacant notice section fields
            if (vacantNoticeSection) {
                // Delete vacant_notice files from server and remove badges
                const vacantNoticeFiles = vacantNoticeSection.querySelectorAll('.uploaded-file');
                const deletePromises = [];
                vacantNoticeFiles.forEach(fileDiv => {
                    const deleteBtn = fileDiv.querySelector('.btn-delete');
                    if (deleteBtn) {
                        const docId = deleteBtn.getAttribute('data-doc-id');
                        if (docId) {
                            deletePromises.push(deleteFileFromServer(docId));
                        }
                    }
                });
                // Wait for all deletions to complete
                await Promise.all(deletePromises);
                // Remove all file divs
                vacantNoticeFiles.forEach(fileDiv => {
                    fileDiv.remove();
                });
                
                // Uncheck notice_served checkbox
                const noticeServed = document.getElementById('notice_served');
                if (noticeServed) {
                    noticeServed.checked = false;
                }
                
                // Clear notice_served_on date
                const noticeServedOn = document.getElementById('notice_served_on');
                if (noticeServedOn) {
                    noticeServedOn.value = '';
                }
                
                // Hide notice date container
                const noticeDateContainer = document.getElementById('noticeDateContainer');
                if (noticeDateContainer) {
                    noticeDateContainer.style.display = 'none';
                }
                
                // Clear vacant_notice file input
                const vacantNoticeDoc = document.getElementById('vacant_notice_doc');
                if (vacantNoticeDoc) {
                    vacantNoticeDoc.value = '';
                }
            }
        }
        
        if (vacantSummarySection) {
            vacantSummarySection.style.display = type === 'vacant' ? 'block' : 'none';
        }
        if (tenancyDetailsForm) {
            tenancyDetailsForm.style.display = type === 'assume' ? 'block' : 'none';
        }
        if (vacantNoticeBadge) {
            vacantNoticeBadge.style.display = type === 'vacant' ? 'block' : 'none';
        }
        // Explicitly control vacantNoticeSection display
        if (vacantNoticeSection) {
            vacantNoticeSection.style.display = type === 'vacant' ? 'block' : 'none';
        }
        
        updateTenancyJSON();
        
        // Trigger auto-save to ensure radio button state is saved
        if (typeof triggerAutoSave === 'function') {
            triggerAutoSave();
        }
        
        // Update required attributes based on handover type
        if (type === 'vacant') {
            // Make vacant_summary required
            const vacantSummary = document.getElementById('vacant_summary');
            if (vacantSummary) {
                vacantSummary.setAttribute('required', 'required');
            }
            // Remove required from tenancy form fields
            const tenancyFields = tenancyDetailsForm ? tenancyDetailsForm.querySelectorAll('[required]') : [];
            tenancyFields.forEach(field => {
                field.removeAttribute('required');
            });
            
            // Remove min/max constraints from number fields
            const numberFields = tenancyDetailsForm ? tenancyDetailsForm.querySelectorAll('input[type="number"]') : [];
            numberFields.forEach(field => {
                field.removeAttribute('min');
                field.removeAttribute('max');
            });
        } else if (type === 'assume') {
            // Remove required from vacant_summary
            const vacantSummary = document.getElementById('vacant_summary');
            if (vacantSummary) {
                vacantSummary.removeAttribute('required');
            }
            // Add required back to tenancy form fields
            const leaseType = document.getElementById('lease_type');
            const tenantCount = document.getElementById('tenant_count');
            const leaseStart = document.getElementById('lease_start');
            const rentAmount = document.getElementById('rent_amount');
            const rentFrequency = document.getElementById('rent_frequency');
            const depositAmount = document.getElementById('deposit_amount');
            const depositHeldBy = document.getElementById('deposit_held_by');
            
            if (leaseType) leaseType.setAttribute('required', 'required');
            if (tenantCount) {
                tenantCount.setAttribute('required', 'required');
                tenantCount.setAttribute('min', '1'); // Restore min constraint
            }
            if (leaseStart) leaseStart.setAttribute('required', 'required');
            if (rentAmount) {
                rentAmount.setAttribute('required', 'required');
                rentAmount.setAttribute('min', '0'); // Restore min constraint
            }
            if (rentFrequency) rentFrequency.setAttribute('required', 'required');
            if (depositAmount) {
                depositAmount.setAttribute('required', 'required');
                depositAmount.setAttribute('min', '0'); // Restore min constraint
            }
            if (depositHeldBy) depositHeldBy.setAttribute('required', 'required');
        }
        
        updateTenancyJSON();
    };
    
    // Handle notice served change
    window.handleNoticeServedChange = function() {
        const noticeServed = document.getElementById('notice_served');
        const noticeDateContainer = document.getElementById('noticeDateContainer');
        
        if (noticeServed && noticeDateContainer) {
            noticeDateContainer.style.display = noticeServed.checked ? 'block' : 'none';
        }
        
        updateTenancyJSON();
    };
    
    // Handle vacant notice status change
    window.handleVacantNoticeStatusChange = function(status) {
        const vacantNoticeUploadArea = document.getElementById('vacantNoticeUploadArea');
        const vacantNoticeLaterBadgeContainer = document.getElementById('vacantNoticeLaterBadgeContainer');
        const vacantNoticeDoc = document.getElementById('vacant_notice_doc');
        const vacantNoticeFilesContainer = document.getElementById('vacantNoticeFilesContainer');
        
        if (status === 'later') {
            console.log('🔄 "I will upload later" selected for Vacant Notice - clearing all files');
            
            // Helper function to delete file without confirmation
            const deleteFileWithoutConfirm = async function(docId) {
                try {
                    const response = await fetch('../legal_papers/delete_rpr_insurance_api.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json'
                        },
                        body: JSON.stringify({
                            file_id: parseInt(docId, 10)
                        })
                    });
                    
                    const data = await response.json();
                    if (data.success) {
                        console.log('✅ Vacant Notice file deleted:', docId);
                        return true;
                    } else {
                        console.warn('⚠️ Vacant Notice file deletion failed:', data.message);
                        return false;
                    }
                } catch (error) {
                    console.error('❌ Error deleting Vacant Notice file:', error);
                    return false;
                }
            };
            
            const deletePromises = [];
            
            if (vacantNoticeFilesContainer) {
                // Delete all uploaded Vacant Notice files from server
                const vacantNoticeBadges = vacantNoticeFilesContainer.querySelectorAll('.uploaded-file-badge');
                vacantNoticeBadges.forEach(badge => {
                    const deleteButton = badge.querySelector('.btn-delete-file');
                    if (deleteButton) {
                        const docId = deleteButton.getAttribute('data-doc-id');
                        if (docId) {
                            deletePromises.push(deleteFileWithoutConfirm(docId));
                        }
                    }
                });
                // Clear container immediately (files will be deleted in background)
                vacantNoticeFilesContainer.innerHTML = '';
            }
            
            // Clear file input field
            if (vacantNoticeDoc) {
                vacantNoticeDoc.value = '';
            }
            
            // Wait for all deletions to complete, then trigger auto-save
            Promise.all(deletePromises).then(() => {
                console.log('✅ All Vacant Notice files cleared');
                // Trigger auto-save to save the cleared state
                if (typeof triggerAutoSave === 'function') {
                    triggerAutoSave();
                }
            }).catch(err => {
                console.error('❌ Error during Vacant Notice file deletion:', err);
                // Still trigger auto-save even if some deletions failed
                if (typeof triggerAutoSave === 'function') {
                    triggerAutoSave();
                }
            });
        }
        
        // Show/hide upload area
        if (vacantNoticeUploadArea) {
            if (status === 'has') {
                vacantNoticeUploadArea.style.display = 'block';
            } else {
                vacantNoticeUploadArea.style.display = 'none';
            }
        }
        
        // Show/hide badge for "I will upload later"
        if (vacantNoticeLaterBadgeContainer) {
            vacantNoticeLaterBadgeContainer.style.display = status === 'later' ? 'block' : 'none';
        }
        
        // Update tenancy JSON and trigger auto-save
        updateTenancyJSON();
        if (typeof triggerAutoSave === 'function') {
            setTimeout(() => triggerAutoSave(), 100);
        }
    };
    
    // Update tenancy JSON
    function updateTenancyJSON() {
        const jsonInput = document.getElementById('tenancy_info_json');
        if (!jsonInput) return;
        
        const tenancyStatus = document.querySelector('[name="tenancy_status"]:checked')?.value || 'owner';
        
        const tenancyData = {
            status: tenancyStatus
        };
        
        if (tenancyStatus === 'tenant') {
            const handover = document.querySelector('[name="tenancy_handover"]:checked')?.value || 'vacant_on_closing';
            tenancyData.handover = handover;
            
            const utilities = Array.from(document.querySelectorAll('[name="utilities[]"]:checked')).map(cb => cb.value);
            
            const lease = {
                type: document.getElementById('lease_type')?.value || '',
                tenant_count: parseInt(document.getElementById('tenant_count')?.value || 0),
                start: document.getElementById('lease_start')?.value || '',
                end: document.getElementById('lease_end')?.value || '',
                rent_amount: parseFloat(document.getElementById('rent_amount')?.value || 0),
                frequency: document.getElementById('rent_frequency')?.value || '',
                includes: utilities,
                deposit: parseFloat(document.getElementById('deposit_amount')?.value || 0),
                deposit_held_by: document.getElementById('deposit_held_by')?.value || '',
                parking: {
                    stall: document.getElementById('parking_info')?.value || ''
                },
                storage: {
                    locker: document.getElementById('storage_info')?.value || ''
                },
                pets: document.getElementById('pets_policy')?.value || '',
                smoking: document.getElementById('smoking_policy')?.value || ''
            };
            
            tenancyData.lease = lease;
            
            if (handover === 'vacant_on_closing') {
                const vacantSummary = document.getElementById('vacant_summary')?.value || '';
                tenancyData.vacant_summary = vacantSummary;
                
                // Vacant notice information
                const vacantNotice = {
                    status: document.querySelector('[name="vacant_notice_status"]:checked')?.value || 'later',
                    served: document.getElementById('notice_served')?.checked || false,
                    served_on: document.getElementById('notice_served_on')?.value || ''
                };
                tenancyData.vacant_notice = vacantNotice;
            }
            
            const disputes = document.getElementById('tenancy_disputes')?.value || '';
            if (disputes) {
                tenancyData.disputes = disputes;
            }
            
            const condoManagerNotified = document.getElementById('condo_manager_notified');
            if (condoManagerNotified) {
                tenancyData.condo_manager_notified = condoManagerNotified.checked;
            }
        }
        
        jsonInput.value = JSON.stringify(tenancyData);
    }
    
    // Add event listeners to tenancy form fields
    const tenancyFields = [
        'tenancy_status', 'tenancy_handover', 'lease_type', 'tenant_count', 'lease_start', 
        'lease_end', 'rent_amount', 'rent_frequency', 'deposit_amount', 'deposit_held_by',
        'parking_info', 'storage_info', 'pets_policy', 'smoking_policy', 'tenancy_disputes', 
        'condo_manager_notified', 'vacant_summary'
    ];
    
    tenancyFields.forEach(fieldName => {
        const field = document.getElementById(fieldName) || document.querySelector(`[name="${fieldName}"]`);
        if (field) {
            field.addEventListener('change', updateTenancyJSON);
            field.addEventListener('input', updateTenancyJSON);
        }
    });
    
    // Utilities checkboxes
    document.querySelectorAll('[name="utilities[]"]').forEach(cb => {
        cb.addEventListener('change', function() {
            updateTenancyJSON();
            // Trigger auto-save when utilities change
            if (typeof triggerAutoSave === 'function') {
                setTimeout(() => triggerAutoSave(), 100);
            }
        });
    });
    
    // Load tenancy data from hidden input on page load
    function loadTenancyData() {
        const tenancyInfoJson = document.getElementById('tenancy_info_json');
        if (!tenancyInfoJson || !tenancyInfoJson.value) return;
        
        try {
            const tenancyData = JSON.parse(tenancyInfoJson.value);
            
            // Load utilities if they exist in lease.includes
            if (tenancyData.lease && Array.isArray(tenancyData.lease.includes)) {
                const savedUtilities = tenancyData.lease.includes;
                console.log('🔍 Loading utilities from tenancy_info:', savedUtilities);
                
                // Check/uncheck utilities checkboxes based on saved data
                document.querySelectorAll('[name="utilities[]"]').forEach(checkbox => {
                    const utilityValue = checkbox.value;
                    if (savedUtilities.includes(utilityValue)) {
                        checkbox.checked = true;
                    } else {
                        checkbox.checked = false;
                    }
                    // Update button style (function is defined in step4.php inline script)
                    const button = checkbox.closest('.utility-button');
                    if (button) {
                        // Try to call updateUtilityButtonStyle if it exists (defined in step4.php)
                        if (typeof window.updateUtilityButtonStyle === 'function') {
                            window.updateUtilityButtonStyle(button);
                        } else if (typeof updateUtilityButtonStyle === 'function') {
                            updateUtilityButtonStyle(button);
                        } else {
                            // Fallback: manually update style
                            if (checkbox.checked) {
                                button.style.background = '#3b82f6';
                                button.style.borderColor = '#2563eb';
                                button.style.color = '#ffffff';
                            } else {
                                button.style.background = '#ffffff';
                                button.style.borderColor = '#d1d5db';
                                button.style.color = '#374151';
                            }
                        }
                    }
                });
                
                console.log('✅ Utilities loaded from tenancy_info');
            }
        } catch (e) {
            console.error('Error loading tenancy data:', e);
        }
    }
    
    // Initialize tenancy status on page load
    const initialTenancyStatus = document.querySelector('[name="tenancy_status"]:checked')?.value || 'owner';
    if (initialTenancyStatus) {
        handleTenancyStatusChange(initialTenancyStatus);
    }
    
    const initialHandoverType = document.querySelector('[name="tenancy_handover"]:checked')?.value || 'vacant_on_closing';
    if (initialHandoverType) {
        handleHandoverTypeChange(initialHandoverType === 'vacant_on_closing' ? 'vacant' : 'assume');
    }
    
    // Load tenancy data (including utilities) after a short delay to ensure DOM is ready
    setTimeout(() => {
        loadTenancyData();
    }, 300);
    
    // ============================================
    // Energy Equipment Management
    // ============================================
    
    let energyEquipmentCounter = 0;
    // Energy Equipment functionality has been moved to step2
    // The following functions are kept for backward compatibility but are no longer used in step4
    
    /*
    let energyEquipmentData = [];
    
    // Load existing energy equipment
    function loadEnergyEquipment() {
        // Moved to step2
    }
    
    // Generate unique equipment ID
    function getEnergyEquipmentId() {
        return `energy_${++energyEquipmentCounter}_${Date.now()}`;
    }
    
    // Add energy equipment form
    function addEnergyEquipment(data = {}) {
        // Moved to step2 - function body commented out
        return;
        /*
        const container = document.getElementById('energy-equipment-list');
        if (!container) return;
        
        const equipmentId = data.equipment_id || getEnergyEquipmentId();
        const template = document.getElementById('energy-equipment-template');
        if (!template) return;
        
        let html = template.innerHTML;
        
        // Replace template variables
        const replacements = {
            '{{EQUIPMENT_ID}}': equipmentId,
            '{{TYPE_SOLAR}}': data.type === 'solar' ? 'selected' : '',
            '{{TYPE_HEAT_PUMP}}': data.type === 'heat_pump' ? 'selected' : '',
            '{{TYPE_BATTERY}}': data.type === 'battery' ? 'selected' : '',
            '{{TYPE_EV_CHARGER}}': data.type === 'ev_charger' ? 'selected' : '',
            '{{TYPE_OTHER}}': data.type === 'other' ? 'selected' : '',
            '{{OTHER_TYPE}}': data.type === 'other' ? (data.other_type || '') : '',
            '{{INSTALLED_YEAR}}': data.installed_year || '',
            '{{INSTALLER}}': data.installer || '',
            '{{MODEL_CAPACITY}}': data.model_capacity || '',
            '{{WARRANTY_EXPIRY}}': data.warranty_expiry || '',
            '{{OWNERSHIP_OWNED}}': (data.ownership || 'owned') === 'owned' ? 'checked' : '',
            '{{OWNERSHIP_LOAN}}': data.ownership === 'personal_loan' ? 'checked' : '',
            '{{OWNERSHIP_TAX}}': data.ownership === 'property_tax_program' ? 'checked' : '',
            '{{OWNERSHIP_LEASE}}': data.ownership === 'lease_service' ? 'checked' : '',
            '{{OWNERSHIP_PAID_OFF}}': data.ownership === 'paid_off' ? 'checked' : '',
            '{{LOAN_LENDER}}': data.loan_lender || '',
            '{{LOAN_ACCOUNT}}': data.loan_account || '',
            '{{LOAN_BALANCE}}': data.loan_balance || '',
            '{{LOAN_PAYOUT_CHECKED}}': data.loan_payout_request ? 'checked' : '',
            '{{PROGRAM_NAME}}': data.program_name || '',
            '{{PROGRAM_ENTITY}}': data.program_entity || '',
            '{{PROGRAM_ANNUAL}}': data.program_annual_amount || '',
            '{{PROGRAM_YEARS}}': data.program_years_remaining || '',
            '{{LEASE_PROVIDER}}': data.lease_provider || '',
            '{{LEASE_MONTHLY}}': data.lease_monthly_payment || '',
            '{{LEASE_EXPIRY}}': data.lease_expiry || '',
            '{{LEASE_REQUIREMENTS}}': data.lease_transfer_requirements || '',
            '{{EXISTING_KEPT}}': data.existing_equipment === 'kept' ? 'checked' : '',
            '{{EXISTING_REMOVED}}': data.existing_equipment === 'removed' ? 'checked' : '',
            '{{BACKUP_YES}}': data.backup_heat === 'yes' ? 'checked' : '',
            '{{BACKUP_NO}}': data.backup_heat === 'no' ? 'checked' : '',
            '{{PANEL_UPGRADE_CHECKED}}': data.panel_upgrade ? 'checked' : '',
            '{{PANEL_AMPS}}': data.panel_amps || '',
            '{{MONITORING_CHECKED}}': data.monitoring_transfer_required ? 'checked' : '',
            '{{MONITORING_GUIDE}}': data.monitoring_guide_url || ''
        };
        
        Object.keys(replacements).forEach(key => {
            html = html.replace(new RegExp(key, 'g'), replacements[key]);
        });
        
        const equipmentDiv = document.createElement('div');
        equipmentDiv.innerHTML = html;
        container.appendChild(equipmentDiv.firstElementChild);
        
        // Update data FIRST before setting up listeners (so documents can be loaded)
        energyEquipmentData.push({
            equipment_id: equipmentId,
            ...data
        });
        
        // Make all fields required when equipment is added
        makeEnergyEquipmentFieldsRequired(equipmentId);
        
        // Setup event listeners (now energyEquipmentData has the equipment data)
        setupEnergyEquipmentListeners(equipmentId);
        
        // Show/hide conditional fields
        const typeSelect = container.querySelector(`[data-equipment-id="${equipmentId}"] .equipment-type-select`);
        if (typeSelect) {
            handleEquipmentTypeChange(equipmentId, data.type || '');
            if (data.type === 'other') {
                const otherInput = container.querySelector(`[data-equipment-id="${equipmentId}"] .equipment-other-type-input`);
                if (otherInput) otherInput.style.display = 'block';
            }
        }
        
        const ownershipRadios = container.querySelectorAll(`[data-equipment-id="${equipmentId}"] input[name="ownership_${equipmentId}"]`);
        ownershipRadios.forEach(radio => {
            if (radio.checked) {
                handleOwnershipChange(equipmentId, radio.value);
            }
        });
        
        updateEnergyEquipmentJSON();
    }
    
    // Make all fields required for energy equipment
    function makeEnergyEquipmentFieldsRequired(equipmentId) {
        const card = document.querySelector(`[data-equipment-id="${equipmentId}"]`);
        if (!card) return;
        
        // Make all visible input fields required (except checkboxes)
        const inputs = card.querySelectorAll('input[type="text"], input[type="number"], input[type="date"], input[type="file"], select');
        inputs.forEach(input => {
            // Skip if it's a checkbox or already has required
            if (input.type === 'checkbox' || input.hasAttribute('required')) {
                return;
            }
            // Skip if it's hidden or not visible (check both style and computed style)
            const computedStyle = window.getComputedStyle(input);
            const parentComputedStyle = window.getComputedStyle(input.parentElement);
            if (input.style.display === 'none' || 
                computedStyle.display === 'none' || 
                parentComputedStyle.display === 'none' ||
                input.closest('[style*="display: none"]')) {
                return;
            }
            input.setAttribute('required', 'required');
        });
        
        // Update labels to show required indicator (only for visible fields)
        const labels = card.querySelectorAll('label.form-label');
        labels.forEach(label => {
            const text = label.textContent.trim();
            if (!text.includes('*') && !text.includes('Optional')) {
                // Check if this label is for a required field
                const input = label.parentElement.querySelector('input, select');
                if (input && input.hasAttribute('required')) {
                    const computedStyle = window.getComputedStyle(input);
                    if (computedStyle.display !== 'none') {
                        label.innerHTML = text.replace(/\s*\*$/, '') + ' *';
                    }
                }
            }
        });
    }
    
    // Setup event listeners for equipment
    function setupEnergyEquipmentListeners(equipmentId) {
        const card = document.querySelector(`[data-equipment-id="${equipmentId}"]`);
        if (!card) return;
        
        // Equipment type change
        const typeSelect = card.querySelector('.equipment-type-select');
        if (typeSelect) {
            typeSelect.addEventListener('change', function() {
                handleEquipmentTypeChange(equipmentId, this.value);
                updateEnergyEquipmentData(equipmentId);
            });
        }
        
        // Ownership change
        const ownershipRadios = card.querySelectorAll(`input[name="ownership_${equipmentId}"]`);
        ownershipRadios.forEach(radio => {
            radio.addEventListener('change', function() {
                handleOwnershipChange(equipmentId, this.value);
                updateEnergyEquipmentData(equipmentId);
            });
        });
        
        // Panel upgrade checkbox
        const panelCheckbox = card.querySelector('.panel-upgrade-checkbox');
        if (panelCheckbox) {
            panelCheckbox.addEventListener('change', function() {
                const ampsInput = card.querySelector('.panel-upgrade-amps');
                if (ampsInput) {
                    ampsInput.style.display = this.checked ? 'block' : 'none';
                }
                updateEnergyEquipmentData(equipmentId);
            });
            // Initialize display
            if (panelCheckbox.checked) {
                const ampsInput = card.querySelector('.panel-upgrade-amps');
                if (ampsInput) ampsInput.style.display = 'block';
            }
        }
        
        // Monitoring transfer checkbox
        const monitoringCheckbox = card.querySelector('.monitoring-transfer-required');
        if (monitoringCheckbox) {
            monitoringCheckbox.addEventListener('change', function() {
                const guideInput = card.querySelector('.monitoring-guide-url');
                if (guideInput) {
                    guideInput.style.display = this.checked ? 'block' : 'none';
                }
                updateEnergyEquipmentData(equipmentId);
            });
            // Initialize display
            if (monitoringCheckbox.checked) {
                const guideInput = card.querySelector('.monitoring-guide-url');
                if (guideInput) guideInput.style.display = 'block';
            }
        }
        
        // All inputs - update data
        card.querySelectorAll('input, select, textarea').forEach(input => {
            if (input.type === 'file') return;
            input.addEventListener('change', function() {
                updateEnergyEquipmentData(equipmentId);
            });
            input.addEventListener('input', function() {
                updateEnergyEquipmentData(equipmentId);
            });
        });
        
        // Equipment documents file upload
        const docsInput = card.querySelector(`#equipment-docs-input-${equipmentId}`);
        const docsPreview = card.querySelector('.equipment-docs-preview');
        const docsNoFile = card.querySelector('.equipment-docs-no-file');
        
        if (docsInput && docsPreview && docsNoFile) {
            // Load existing documents from equipment data
            let equipmentData = energyEquipmentData.find(e => e.equipment_id === equipmentId);
            if (equipmentData && equipmentData.documents && equipmentData.documents.length > 0) {
                docsNoFile.style.display = 'none';
                docsPreview.style.display = 'block';
                equipmentData.documents.forEach((doc, index) => {
                    displayEquipmentDocument(doc, docsPreview, equipmentId, index);
                });
            }
            
            docsInput.addEventListener('change', async function(e) {
                const files = Array.from(e.target.files);
                if (files.length === 0) {
                    equipmentData = energyEquipmentData.find(e => e.equipment_id === equipmentId);
                    if (!equipmentData || !equipmentData.documents || equipmentData.documents.length === 0) {
                        docsPreview.style.display = 'none';
                        docsNoFile.style.display = 'inline';
                    }
                    return;
                }
                
                docsNoFile.style.display = 'none';
                docsPreview.style.display = 'block';
                
                // Upload files to server
                for (let i = 0; i < files.length; i++) {
                    const file = files[i];
                    try {
                        const uploadedDoc = await uploadEquipmentDocument(file, equipmentId);
                        if (uploadedDoc) {
                            // Get or create equipment data
                            let eqIndex = energyEquipmentData.findIndex(e => e.equipment_id === equipmentId);
                            if (eqIndex < 0) {
                                energyEquipmentData.push({
                                    equipment_id: equipmentId,
                                    documents: []
                                });
                                eqIndex = energyEquipmentData.length - 1;
                            }
                            
                            if (!energyEquipmentData[eqIndex].documents) {
                                energyEquipmentData[eqIndex].documents = [];
                            }
                            energyEquipmentData[eqIndex].documents.push(uploadedDoc);
                            
                            // Display uploaded file
                            displayEquipmentDocument(uploadedDoc, docsPreview, equipmentId, energyEquipmentData[eqIndex].documents.length - 1);
                            
                            // Save to localStorage immediately after each file upload
                            updateEnergyEquipmentJSON();
                        }
                    } catch (error) {
                        console.error('Error uploading file:', error);
                        alert(`파일 "${file.name}" 업로드 중 오류가 발생했습니다.`);
                    }
                }
                
                // Clear input
                docsInput.value = '';
                // Final update (in case any files failed)
                updateEnergyEquipmentJSON();
            });
            
            // Function to display a document
            function displayEquipmentDocument(doc, container, eqId, docIndex) {
                const fileItem = document.createElement('div');
                fileItem.style.cssText = 'display: flex; align-items: center; padding: 6px 12px; margin-bottom: 8px; background: #F0F4F8; border: 1px solid #C0D0E0; border-radius: 7px; font-size: 13px;';
                fileItem.dataset.docIndex = docIndex;
                
                // File icon (SVG document icon)
                const fileIcon = document.createElement('span');
                fileIcon.innerHTML = '<svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="#4285F4" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"><path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path><polyline points="14 2 14 8 20 8"></polyline></svg>';
                fileIcon.style.cssText = 'margin-right: 6px; display: flex; align-items: center; flex-shrink: 0;';
                
                // File name
                const fileName = document.createElement('span');
                fileName.textContent = doc.original_filename || doc.file_name || 'Unknown';
                fileName.style.cssText = 'color: #34A853; font-size: 13px; font-weight: normal; font-family: sans-serif; flex-shrink: 0;';
                
                // Remove button
                const removeBtn = document.createElement('button');
                removeBtn.type = 'button';
                removeBtn.innerHTML = '<svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="#606060" stroke-width="2.5" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>';
                removeBtn.style.cssText = 'width: 20px; height: 20px; border-radius: 4px; border: none; background: #F0F0F0; color: #606060; cursor: pointer; display: flex; align-items: center; justify-content: center; flex-shrink: 0; margin-left: 8px; padding: 0;';
                removeBtn.onclick = async function() {
                    // Get current doc index from dataset
                    const currentDocIndex = parseInt(fileItem.dataset.docIndex);
                    
                    // Get document info before removal
                    const eqIndex = energyEquipmentData.findIndex(e => e.equipment_id === eqId);
                    let docToRemove = null;
                    
                    if (eqIndex >= 0 && energyEquipmentData[eqIndex].documents) {
                        docToRemove = energyEquipmentData[eqIndex].documents[currentDocIndex];
                    }
                    
                    // Delete from server if legal_papers_id exists
                    if (docToRemove && docToRemove.legal_papers_id) {
                        try {
                            const response = await fetch('../legal_papers/delete_rpr_insurance_api.php', {
                                method: 'POST',
                                headers: {
                                    'Content-Type': 'application/json'
                                },
                                body: JSON.stringify({
                                    file_id: parseInt(docToRemove.legal_papers_id, 10)
                                })
                            });
                            
                            const result = await response.json();
                            if (!result.success) {
                                console.error('Failed to delete file from server:', result.message);
                                alert('파일 삭제 중 오류가 발생했습니다: ' + (result.message || 'Unknown error'));
                                return;
                            }
                        } catch (error) {
                            console.error('Error deleting file:', error);
                            alert('파일 삭제 중 오류가 발생했습니다.');
                            return;
                        }
                    }
                    
                    // Remove from equipment data
                    if (eqIndex >= 0 && energyEquipmentData[eqIndex].documents) {
                        energyEquipmentData[eqIndex].documents.splice(currentDocIndex, 1);
                        if (energyEquipmentData[eqIndex].documents.length === 0) {
                            delete energyEquipmentData[eqIndex].documents;
                        }
                    }
                    
                    // Remove from preview
                    fileItem.remove();
                    
                    // Update all file item indices after removal
                    const allFileItems = container.querySelectorAll('[data-doc-index]');
                    allFileItems.forEach((item, idx) => {
                        item.dataset.docIndex = idx;
                        // Update the remove button's closure to use the new index
                        const removeBtn = item.querySelector('button');
                        if (removeBtn) {
                            const oldOnclick = removeBtn.onclick;
                            removeBtn.onclick = async function() {
                                const itemIndex = parseInt(item.dataset.docIndex);
                                const eqIdx = energyEquipmentData.findIndex(e => e.equipment_id === eqId);
                                let docToDel = null;
                                
                                if (eqIdx >= 0 && energyEquipmentData[eqIdx].documents) {
                                    docToDel = energyEquipmentData[eqIdx].documents[itemIndex];
                                }
                                
                                // Delete from server if legal_papers_id exists
                                if (docToDel && docToDel.legal_papers_id) {
                                    try {
                                        const response = await fetch('../legal_papers/delete_rpr_insurance_api.php', {
                                            method: 'POST',
                                            headers: {
                                                'Content-Type': 'application/json'
                                            },
                                            body: JSON.stringify({
                                                file_id: parseInt(docToDel.legal_papers_id, 10)
                                            })
                                        });
                                        
                                        const result = await response.json();
                                        if (!result.success) {
                                            console.error('Failed to delete file from server:', result.message);
                                            alert('파일 삭제 중 오류가 발생했습니다: ' + (result.message || 'Unknown error'));
                                            return;
                                        }
                                    } catch (error) {
                                        console.error('Error deleting file:', error);
                                        alert('파일 삭제 중 오류가 발생했습니다.');
                                        return;
                                    }
                                }
                                
                                if (eqIdx >= 0 && energyEquipmentData[eqIdx].documents) {
                                    energyEquipmentData[eqIdx].documents.splice(itemIndex, 1);
                                    if (energyEquipmentData[eqIdx].documents.length === 0) {
                                        delete energyEquipmentData[eqIdx].documents;
                                    }
                                }
                                item.remove();
                                const remainingItems = container.querySelectorAll('[data-doc-index]');
                                remainingItems.forEach((remainingItem, remainingIdx) => {
                                    remainingItem.dataset.docIndex = remainingIdx;
                                });
                                const eqData = energyEquipmentData.find(e => e.equipment_id === eqId);
                                if (!eqData || !eqData.documents || eqData.documents.length === 0) {
                                    docsPreview.style.display = 'none';
                                    docsNoFile.style.display = 'inline';
                                }
                                updateEnergyEquipmentJSON();
                            };
                        }
                    });
                    
                    // Update display
                    const eqData = energyEquipmentData.find(e => e.equipment_id === eqId);
                    if (!eqData || !eqData.documents || eqData.documents.length === 0) {
                        docsPreview.style.display = 'none';
                        docsNoFile.style.display = 'inline';
                    }
                    
                    updateEnergyEquipmentJSON();
                };
                
                fileItem.appendChild(fileIcon);
                fileItem.appendChild(fileName);
                fileItem.appendChild(removeBtn);
                container.appendChild(fileItem);
            }
        }
        
    }
    
    // Function to upload equipment document (global)
    async function uploadEquipmentDocument(file, equipmentId) {
        const postIdInput = document.querySelector('[name="post_id"]');
        if (!postIdInput) {
            throw new Error('Post ID not found');
        }
        const postId = postIdInput.value;
        
        const formData = new FormData();
        formData.append('file', file);
        formData.append('post_id', postId);
        formData.append('equipment_id', equipmentId);
        formData.append('attachment_type', 'equipment_document');
        
        const response = await fetch('api/upload_equipment_document.php', {
            method: 'POST',
            body: formData
        });
        
        const result = await response.json();
        if (result.success) {
            return result.file_info;
        } else {
            throw new Error(result.message || 'Upload failed');
        }
    }
    
    // Handle equipment type change
    function handleEquipmentTypeChange(equipmentId, type) {
        const card = document.querySelector(`[data-equipment-id="${equipmentId}"]`);
        if (!card) return;
        
        const heatPumpFields = card.querySelector(`#heat-pump-fields-${equipmentId}`);
        const otherTypeInput = card.querySelector('.equipment-other-type-input');
        
        if (type === 'heat_pump') {
            if (heatPumpFields) {
                heatPumpFields.style.display = 'block';
                // Make heat pump fields required when visible
                heatPumpFields.querySelectorAll('input[type="text"], input[type="number"], select').forEach(input => {
                    if (input.type !== 'checkbox' && input.type !== 'radio') {
                        input.setAttribute('required', 'required');
                    }
                });
            }
        } else {
            if (heatPumpFields) {
                heatPumpFields.style.display = 'none';
                // Remove required from hidden fields
                heatPumpFields.querySelectorAll('input, select').forEach(input => {
                    input.removeAttribute('required');
                });
            }
        }
        
        if (type === 'other') {
            if (otherTypeInput) {
                otherTypeInput.style.display = 'block';
                otherTypeInput.setAttribute('required', 'required');
            }
        } else {
            if (otherTypeInput) {
                otherTypeInput.style.display = 'none';
                otherTypeInput.removeAttribute('required');
            }
        }
    }
    
    // Handle ownership change
    function handleOwnershipChange(equipmentId, ownership) {
        const card = document.querySelector(`[data-equipment-id="${equipmentId}"]`);
        if (!card) return;
        
        // Hide all ownership detail sections and remove required attributes
        const loanDetails = card.querySelector(`#loan-details-${equipmentId}`);
        const taxDetails = card.querySelector(`#tax-program-details-${equipmentId}`);
        const leaseDetails = card.querySelector(`#lease-details-${equipmentId}`);
        const paidOffDetails = card.querySelector(`#paid-off-details-${equipmentId}`);
        
        [loanDetails, taxDetails, leaseDetails, paidOffDetails].forEach(el => {
            if (el) {
                el.style.display = 'none';
                // Remove required from all inputs in hidden sections
                el.querySelectorAll('input, select').forEach(input => {
                    input.removeAttribute('required');
                });
            }
        });
        
        // Show relevant section and make fields required
        let activeSection = null;
        if (ownership === 'personal_loan' && loanDetails) {
            loanDetails.style.display = 'block';
            activeSection = loanDetails;
        } else if (ownership === 'property_tax_program' && taxDetails) {
            taxDetails.style.display = 'block';
            activeSection = taxDetails;
        } else if (ownership === 'lease_service' && leaseDetails) {
            leaseDetails.style.display = 'block';
            activeSection = leaseDetails;
        } else if (ownership === 'paid_off' && paidOffDetails) {
            paidOffDetails.style.display = 'block';
            activeSection = paidOffDetails;
        }
        
        // Make all visible inputs in active section required
        if (activeSection) {
            activeSection.querySelectorAll('input[type="text"], input[type="number"], input[type="date"], input[type="file"], select').forEach(input => {
                if (input.type !== 'checkbox') {
                    input.setAttribute('required', 'required');
                }
            });
        }
    }
    
    // Update equipment data
    function updateEnergyEquipmentData(equipmentId) {
        const card = document.querySelector(`[data-equipment-id="${equipmentId}"]`);
        if (!card) return;
        
        // Preserve existing documents
        const existingEquipment = energyEquipmentData.find(e => e.equipment_id === equipmentId);
        const existingDocuments = existingEquipment?.documents || [];
        
        const equipment = {
            equipment_id: equipmentId,
            type: card.querySelector('.equipment-type-select')?.value || '',
            other_type: card.querySelector('.equipment-other-type-input')?.value || '',
            installed_year: card.querySelector('.equipment-installed-year')?.value || '',
            installer: card.querySelector('.equipment-installer')?.value || '',
            model_capacity: card.querySelector('.equipment-model-capacity')?.value || '',
            warranty_expiry: card.querySelector('.equipment-warranty-expiry')?.value || '',
            ownership: card.querySelector(`input[name="ownership_${equipmentId}"]:checked`)?.value || 'owned',
            loan_lender: card.querySelector('.loan-lender')?.value || '',
            loan_account: card.querySelector('.loan-account')?.value || '',
            loan_balance: card.querySelector('.loan-balance')?.value || '',
            loan_payout_request: card.querySelector('.loan-payout-request')?.checked || false,
            program_name: card.querySelector('.program-name')?.value || '',
            program_entity: card.querySelector('.program-entity')?.value || '',
            program_annual_amount: card.querySelector('.program-annual-amount')?.value || '',
            program_years_remaining: card.querySelector('.program-years-remaining')?.value || '',
            lease_provider: card.querySelector('.lease-provider')?.value || '',
            lease_monthly_payment: card.querySelector('.lease-monthly-payment')?.value || '',
            lease_expiry: card.querySelector('.lease-expiry')?.value || '',
            lease_transfer_requirements: card.querySelector('.lease-transfer-requirements')?.value || '',
            existing_equipment: card.querySelector(`input[name="existing_equipment_${equipmentId}"]:checked`)?.value || '',
            backup_heat: card.querySelector(`input[name="backup_heat_${equipmentId}"]:checked`)?.value || '',
            panel_upgrade: card.querySelector('.panel-upgrade-checkbox')?.checked || false,
            panel_amps: card.querySelector('.panel-upgrade-amps')?.value || '',
            monitoring_transfer_required: card.querySelector('.monitoring-transfer-required')?.checked || false,
            monitoring_guide_url: card.querySelector('.monitoring-guide-url')?.value || ''
        };
        
        // Preserve documents if they exist
        if (existingDocuments.length > 0) {
            equipment.documents = existingDocuments;
        }
        
        const index = energyEquipmentData.findIndex(e => e.equipment_id === equipmentId);
        if (index >= 0) {
            energyEquipmentData[index] = equipment;
        } else {
            energyEquipmentData.push(equipment);
        }
        
        updateEnergyEquipmentJSON();
    }
    */
    
    // Stub functions to prevent errors if called
    function updateEnergyEquipmentJSON() {
        // Moved to step2 - no-op
    }
    
    window.removeEnergyEquipment = function(button) {
        // Moved to step2 - no-op
    };
    
    // Energy equipment initialization removed - now handled in step2
    
    // Item Attachment File Upload Handler
    async function handleItemFileUpload(input, itemId, itemType, attachmentType, previewContainer) {
        const files = Array.from(input.files);
        if (files.length === 0) return;
        
        const postIdInput = document.querySelector('[name="post_id"]');
        if (!postIdInput) {
            alert('Post ID not found');
            return;
        }
        const postId = postIdInput.value;
        
        // Find the item in itemsData
        const itemIndex = window.itemsData[itemType].findIndex(i => i.item_id === itemId);
        if (itemIndex === -1) {
            alert('Item not found');
            return;
        }
        
        // Initialize attachments arrays if they don't exist
        if (!window.itemsData[itemType][itemIndex].photos) {
            window.itemsData[itemType][itemIndex].photos = [];
        }
        if (!window.itemsData[itemType][itemIndex].receipts) {
            window.itemsData[itemType][itemIndex].receipts = [];
        }
        
        // Check for duplicate files
        console.log(`🔍 Checking for duplicates in ${attachmentType} for item ${itemId}...`);
        console.log('Files to upload:', files.map(f => f.name));
        
        const existingAttachments = attachmentType === 'photo' ? 
            window.itemsData[itemType][itemIndex].photos : 
            window.itemsData[itemType][itemIndex].receipts;
        
        console.log('Existing attachments:', existingAttachments.length);
        
        const existingFileNames = existingAttachments.map(att => {
            const fileName = att.original_filename ? att.original_filename : att.file_name || '';
            console.log('Existing file:', fileName);
            return fileName.toLowerCase();
        }).filter(name => name);
        
        console.log('Existing file names:', existingFileNames);
        
        const duplicates = [];
        for (const file of files) {
            const fileName = file.name.toLowerCase();
            console.log(`Checking "${fileName}" against existing files...`);
            if (existingFileNames.includes(fileName)) {
                console.log(`⚠️ DUPLICATE FOUND: ${file.name}`);
                duplicates.push(file.name);
            }
        }
        
        if (duplicates.length > 0) {
            const fileType = attachmentType === 'photo' ? 'photo(s)' : 'receipt(s)';
            console.error('❌ Duplicates detected:', duplicates);
            alert(`⚠️ Duplicate ${fileType} detected!\n\nThe following file(s) are already uploaded:\n${duplicates.map(name => `• ${name}`).join('\n')}\n\nPlease remove existing files first or select different files.`);
            input.value = '';
            return;
        } else {
            console.log('✅ No duplicates found');
        }
        
        // Upload each file
        for (const file of files) {
            const formData = new FormData();
            formData.append('file', file);
            formData.append('post_id', postId);
            formData.append('item_id', itemId);
            formData.append('attachment_type', attachmentType);
            formData.append('item_type', itemType);
            
            try {
                const response = await fetch('api/upload_item_attachment.php', {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                
                if (result.success && result.file_info) {
                    // Add file info to item data
                    const attachmentArray = attachmentType === 'photo' ? 
                        window.itemsData[itemType][itemIndex].photos : 
                        window.itemsData[itemType][itemIndex].receipts;
                    
                    // Include legal_papers_id if available
                    const fileInfo = {
                        ...result.file_info,
                        legal_papers_id: result.legal_papers_id || result.file_info.legal_papers_id
                    };
                    
                    attachmentArray.push(fileInfo);
                    
                    // Update JSON
                    window.updateItemsJSON();
                    
                    // Display attachment badge
                    displayItemAttachmentBadge(fileInfo, previewContainer, itemId, itemType, attachmentType);
                } else {
                    const errorMsg = result.message || 'Unknown error';
                    const debugInfo = result.debug ? '\n\nDebug: ' + JSON.stringify(result.debug, null, 2) : '';
                    console.error('Upload failed:', result);
                    alert('Upload failed: ' + errorMsg + debugInfo);
                }
            } catch (error) {
                console.error('Upload error:', error);
                console.error('Error details:', {
                    message: error.message,
                    stack: error.stack,
                    file: file.name,
                    size: file.size
                });
                alert('An error occurred during upload. Please check the browser console for details.\n\nError: ' + error.message);
            }
        }
        
        // Reset input
        input.value = '';
    }
    
    // Display attachment badge
    function displayItemAttachmentBadge(fileInfo, container, itemId, itemType, attachmentType) {
        if (!container) return;
        
        const badge = document.createElement('div');
        badge.className = 'item-attachment-badge';
        badge.style.cssText = `
            display: inline-flex;
            align-items: center;
            gap: 8px;
            padding: 8px 12px;
            background: #f0f9ff;
            border: 1px solid #bfdbfe;
            border-radius: 8px;
            font-size: 13px;
            font-weight: 500;
            color: #1e3a8a;
            margin: 4px;
            transition: all 0.2s ease;
        `;
        
        badge.innerHTML = `
            <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                <polyline points="14 2 14 8 20 8"/>
            </svg>
            <span class="file-name">${escapeHtml(fileInfo.original_filename)}</span>
            <button type="button" class="btn-delete-attachment" 
                    data-file-path="${escapeHtml(fileInfo.file_path)}"
                    data-item-id="${itemId}"
                    data-item-type="${itemType}"
                    data-attachment-type="${attachmentType}"
                    data-legal-papers-id="${fileInfo.legal_papers_id || ''}"
                    style="
                        background: transparent;
                        border: 1px solid #e5e7eb;
                        border-radius: 6px;
                        color: #6b7280;
                        font-size: 16px;
                        font-weight: 600;
                        line-height: 1;
                        cursor: pointer;
                        padding: 2px 6px;
                        transition: all 0.2s ease;
                    "
                    onmouseover="this.style.background='#fee2e2'; this.style.borderColor='#fecaca'; this.style.color='#dc2626';"
                    onmouseout="this.style.background='transparent'; this.style.borderColor='#e5e7eb'; this.style.color='#6b7280';"
                    onclick="deleteItemAttachment(this)">
                ×
            </button>
        `;
        
        container.appendChild(badge);
    }
    
    // Display existing attachments
    function displayItemAttachments(attachments, container, itemId, itemType, attachmentType) {
        if (!container || !attachments || attachments.length === 0) return;
        
        attachments.forEach(fileInfo => {
            displayItemAttachmentBadge(fileInfo, container, itemId, itemType, attachmentType);
        });
    }
    
    // Delete item attachment
    window.deleteItemAttachment = async function(button) {
        if (!confirm('Delete this attachment?')) {
            return;
        }
        
        const filePath = button.getAttribute('data-file-path');
        const itemId = button.getAttribute('data-item-id');
        const itemType = button.getAttribute('data-item-type');
        const attachmentType = button.getAttribute('data-attachment-type');
        const legalPapersId = button.getAttribute('data-legal-papers-id');
        
        console.log('🗑️ Deleting attachment:', {
            filePath,
            itemId,
            itemType,
            attachmentType,
            legalPapersId
        });
        
        const postIdInput = document.querySelector('[name="post_id"]');
        if (!postIdInput) {
            alert('Post ID not found');
            return;
        }
        const postId = postIdInput.value;
        
        try {
            const response = await fetch('api/delete_item_attachment.php', {
                method: 'POST',
                headers: { 'Content-Type': 'application/json' },
                body: JSON.stringify({
                    post_id: parseInt(postId, 10),
                    file_path: filePath,
                    legal_papers_id: legalPapersId ? parseInt(legalPapersId, 10) : null
                })
            });
            
            const result = await response.json();
            
            console.log('Delete API response:', result);
            
            if (result.success) {
                console.log('✅ File deleted successfully from server');
                
                // Remove from itemsData
                const itemIndex = window.itemsData[itemType].findIndex(i => i.item_id === itemId);
                if (itemIndex !== -1) {
                    const attachmentArray = attachmentType === 'photo' ? 
                        window.itemsData[itemType][itemIndex].photos : 
                        window.itemsData[itemType][itemIndex].receipts;
                    
                    // Remove by legal_papers_id if available, otherwise by file_path
                    let fileIndex = -1;
                    if (legalPapersId) {
                        fileIndex = attachmentArray.findIndex(f => f.legal_papers_id == legalPapersId || f.legal_papers_id === legalPapersId);
                    }
                    if (fileIndex === -1) {
                        fileIndex = attachmentArray.findIndex(f => f.file_path === filePath);
                    }
                    
                    if (fileIndex !== -1) {
                        console.log(`Removing attachment from itemsData[${itemType}][${itemIndex}].${attachmentType}[${fileIndex}]`);
                        attachmentArray.splice(fileIndex, 1);
                    } else {
                        console.warn('⚠️ Attachment not found in itemsData array');
                    }
                    
                    // Update JSON
                    window.updateItemsJSON();
                } else {
                    console.warn('⚠️ Item not found in itemsData:', itemId, itemType);
                }
                
                // Remove badge from UI
                const badge = button.closest('.item-attachment-badge');
                if (badge) {
                    badge.style.opacity = '0';
                    badge.style.transform = 'translateX(-10px)';
                    setTimeout(() => { badge.remove(); }, 200);
                }
            } else {
                console.error('❌ Delete failed:', result.message, result.debug);
                alert('Delete failed: ' + (result.message || 'Unknown error'));
            }
        } catch (error) {
            console.error('Delete error:', error);
            alert('An error occurred during deletion.');
        }
    };
    
    // Escape HTML helper
    function escapeHtml(text) {
        const div = document.createElement('div');
        div.textContent = text;
        return div.innerHTML;
    }
    
    // NOTE: Form submit handler is registered earlier in the file (line ~838)
    // which already includes all JSON updates and API calls
    
    // Initialize availability schedules on page load
    initializeAvailabilitySchedules();
    
    // ===================================================================
    // MANUFACTURED/MOBILE HOME FEE SIMPLE FILE UPLOAD HANDLERS
    // ===================================================================
    
    // MH RPR File Upload
    const mhRprFileInput = document.getElementById('mh_rpr_file');
    const mhRprFileContainer = document.getElementById('mh-rpr-file-container');
    
    if (mhRprFileInput) {
        mhRprFileInput.addEventListener('change', async function(e) {
            const file = e.target.files[0];
            if (!file) return;
            
            if (file.type !== 'application/pdf') {
                alert('Please select a PDF file.');
                e.target.value = '';
                return;
            }
            
            if (file.size > 10 * 1024 * 1024) {
                alert('File size cannot exceed 10MB.');
                e.target.value = '';
                return;
            }
            
            try {
                const formData = new FormData();
                formData.append('file', file);
                formData.append('post_id', document.querySelector('[name="post_id"]').value);
                formData.append('document_type', 'mh_rpr');
                
                const response = await fetch('../legal_papers/upload_rpr_insurance_api.php', {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                if (result.success) {
                    // Save to localStorage for draft persistence
                    localStorage.setItem('step4_mh_rpr_file', JSON.stringify({
                        id: result.id || result.file_id,
                        original_filename: result.original_filename || result.filename,
                        file_name: result.file_name || result.original_filename || result.filename
                    }));
                    displayMhRprFile(result);
                } else {
                    alert('Upload failed: ' + (result.message || 'Unknown error'));
                    e.target.value = '';
                }
            } catch (error) {
                console.error('Upload error:', error);
                alert('Upload error: ' + error.message);
                e.target.value = '';
            }
        });
    }
    
    function displayMhRprFile(fileInfo) {
        if (!mhRprFileContainer) return;
        mhRprFileContainer.innerHTML = `
            <div style="display: inline-flex; align-items: center; gap: 10px; padding: 10px 14px; background: #dcfce7; border: 1px solid #86efac; border-radius: 8px; font-size: 14px; font-weight: 500; color: #166534;">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink: 0;">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                    <polyline points="14 2 14 8 20 8"/>
                </svg>
                <span style="flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">${fileInfo.original_filename || fileInfo.file_name || 'Unknown'}</span>
                <button type="button" onclick="removeMhRprFile(${fileInfo.id})" style="display: inline-flex; align-items: center; justify-content: center; width: 24px; height: 24px; padding: 0; margin-left: 8px; background: #fee2e2; border: none; border-radius: 6px; color: #dc2626; font-size: 18px; font-weight: 600; line-height: 1; cursor: pointer; transition: all 0.2s ease; flex-shrink: 0;" onmouseover="this.style.background='#fecaca'; this.style.transform='scale(1.1)';" onmouseout="this.style.background='#fee2e2'; this.style.transform='scale(1)';">
                    ×
                </button>
            </div>
        `;
    }
    
    window.removeMhRprFile = async function(fileId) {
        if (!confirm('Are you sure you want to remove this file?')) return;
        
        try {
            const response = await fetch('../legal_papers/delete_rpr_insurance_api.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    file_id: fileId
                })
            });
            
            const result = await response.json();
            if (result.success) {
                // Remove from localStorage
                localStorage.removeItem('step4_mh_rpr_file');
                if (mhRprFileContainer) {
                    mhRprFileContainer.innerHTML = '';
                }
                if (mhRprFileInput) {
                    mhRprFileInput.value = '';
                }
            } else {
                alert('Failed to remove file: ' + (result.message || 'Unknown error'));
            }
        } catch (error) {
            console.error('Delete error:', error);
            alert('Error removing file: ' + error.message);
        }
    };
    
    // MH Land Title File Upload
    const mhLandTitleFileInput = document.getElementById('mh_land_title_file');
    const mhLandTitleFileContainer = document.getElementById('mh-land-title-file-container');
    
    if (mhLandTitleFileInput) {
        mhLandTitleFileInput.addEventListener('change', async function(e) {
            const file = e.target.files[0];
            if (!file) return;
            
            if (file.type !== 'application/pdf') {
                alert('Please select a PDF file.');
                e.target.value = '';
                return;
            }
            
            if (file.size > 10 * 1024 * 1024) {
                alert('File size cannot exceed 10MB.');
                e.target.value = '';
                return;
            }
            
            try {
                const formData = new FormData();
                formData.append('file', file);
                formData.append('post_id', document.querySelector('[name="post_id"]').value);
                formData.append('document_type', 'mh_land_title');
                
                const response = await fetch('../legal_papers/upload_rpr_insurance_api.php', {
                    method: 'POST',
                    body: formData
                });
                
                const result = await response.json();
                if (result.success) {
                    // Save to localStorage for draft persistence
                    localStorage.setItem('step4_mh_land_title_file', JSON.stringify({
                        id: result.id || result.file_id,
                        original_filename: result.original_filename || result.filename,
                        file_name: result.file_name || result.original_filename || result.filename
                    }));
                    displayMhLandTitleFile(result);
                } else {
                    alert('Upload failed: ' + (result.message || 'Unknown error'));
                    e.target.value = '';
                }
            } catch (error) {
                console.error('Upload error:', error);
                alert('Upload error: ' + error.message);
                e.target.value = '';
            }
        });
    }
    
    function displayMhLandTitleFile(fileInfo) {
        if (!mhLandTitleFileContainer) return;
        mhLandTitleFileContainer.innerHTML = `
            <div style="display: inline-flex; align-items: center; gap: 10px; padding: 10px 14px; background: #dcfce7; border: 1px solid #86efac; border-radius: 8px; font-size: 14px; font-weight: 500; color: #166534;">
                <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink: 0;">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                    <polyline points="14 2 14 8 20 8"/>
                </svg>
                <span style="flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap;">${fileInfo.original_filename || fileInfo.file_name || 'Unknown'}</span>
                <button type="button" onclick="removeMhLandTitleFile(${fileInfo.id})" style="display: inline-flex; align-items: center; justify-content: center; width: 24px; height: 24px; padding: 0; margin-left: 8px; background: #fee2e2; border: none; border-radius: 6px; color: #dc2626; font-size: 18px; font-weight: 600; line-height: 1; cursor: pointer; transition: all 0.2s ease; flex-shrink: 0;" onmouseover="this.style.background='#fecaca'; this.style.transform='scale(1.1)';" onmouseout="this.style.background='#fee2e2'; this.style.transform='scale(1)';">
                    ×
                </button>
            </div>
        `;
    }
    
    window.removeMhLandTitleFile = async function(fileId) {
        if (!confirm('Are you sure you want to remove this file?')) return;
        
        try {
            const response = await fetch('../legal_papers/delete_rpr_insurance_api.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                },
                body: JSON.stringify({
                    file_id: fileId
                })
            });
            
            const result = await response.json();
            if (result.success) {
                // Remove from localStorage
                localStorage.removeItem('step4_mh_land_title_file');
                if (mhLandTitleFileContainer) {
                    mhLandTitleFileContainer.innerHTML = '';
                }
                if (mhLandTitleFileInput) {
                    mhLandTitleFileInput.value = '';
                }
            } else {
                alert('Failed to remove file: ' + (result.message || 'Unknown error'));
            }
        } catch (error) {
            console.error('Delete error:', error);
            alert('Error removing file: ' + error.message);
        }
    };
    
    // Load and display existing files on page load
    function loadExistingMhFiles() {
        console.log('Loading existing MH files...', {
            mhRprFileContainer: !!mhRprFileContainer,
            mhLandTitleFileContainer: !!mhLandTitleFileContainer,
            mhRprDocData: window.mhRprDocData,
            mhLandTitleDocData: window.mhLandTitleDocData
        });
        
        if (mhRprFileContainer) {
            if (typeof window.mhRprDocData !== 'undefined' && window.mhRprDocData) {
                console.log('Displaying RPR file:', window.mhRprDocData);
                displayMhRprFile(window.mhRprDocData);
            } else {
                // Try to load from localStorage as fallback
                const savedRpr = localStorage.getItem('step4_mh_rpr_file');
                if (savedRpr) {
                    try {
                        const rprData = JSON.parse(savedRpr);
                        console.log('Loading RPR from localStorage:', rprData);
                        displayMhRprFile(rprData);
                    } catch (e) {
                        console.error('Error parsing saved RPR data:', e);
                    }
                }
            }
        }
        
        if (mhLandTitleFileContainer) {
            if (typeof window.mhLandTitleDocData !== 'undefined' && window.mhLandTitleDocData) {
                console.log('Displaying Land Title file:', window.mhLandTitleDocData);
                displayMhLandTitleFile(window.mhLandTitleDocData);
            } else {
                // Try to load from localStorage as fallback
                const savedLandTitle = localStorage.getItem('step4_mh_land_title_file');
                if (savedLandTitle) {
                    try {
                        const landTitleData = JSON.parse(savedLandTitle);
                        console.log('Loading Land Title from localStorage:', landTitleData);
                        displayMhLandTitleFile(landTitleData);
                    } catch (e) {
                        console.error('Error parsing saved Land Title data:', e);
                    }
                }
            }
        }
    }
    
    // Load existing files after a short delay to ensure DOM is ready
    setTimeout(loadExistingMhFiles, 200);
    
    // Auto-select "Married/AIP" if owners_relationship is "spouses" (from step1)
    // Also show spouse-info-section if "Married/AIP" is already checked (from PHP default)
    // Disable "Single" and "Divorced" options if owners_relationship is "spouses"
    function autoSelectMarriedAIP() {
        const marriedRadio = document.getElementById('marital_status_married');
        const isSpouses = typeof window.ownersRelationship !== 'undefined' && window.ownersRelationship === 'spouses';
        
        if (marriedRadio) {
            // Disable "Single" and "Divorced" if owners_relationship is "spouses"
            if (isSpouses) {
                const singleRadio = document.querySelector('input[name="marital_status"][value="single"]');
                const divorcedRadio = document.querySelector('input[name="marital_status"][value="divorced"]');
                
                if (singleRadio) {
                    singleRadio.disabled = true;
                    const singleCard = singleRadio.closest('.radio-card');
                    if (singleCard) {
                        singleCard.style.opacity = '0.5';
                        singleCard.style.pointerEvents = 'none';
                        singleCard.style.cursor = 'not-allowed';
                    }
                }
                
                if (divorcedRadio) {
                    divorcedRadio.disabled = true;
                    const divorcedCard = divorcedRadio.closest('.radio-card');
                    if (divorcedCard) {
                        divorcedCard.style.opacity = '0.5';
                        divorcedCard.style.pointerEvents = 'none';
                        divorcedCard.style.cursor = 'not-allowed';
                    }
                }
            }
            
            // Check if owners_relationship is "spouses" OR if "Married/AIP" is already checked
            const shouldBeMarried = isSpouses || marriedRadio.checked;
            
            if (shouldBeMarried && !marriedRadio.checked) {
                // Uncheck other marital status radios first
                const allMaritalRadios = document.querySelectorAll('input[name="marital_status"]');
                allMaritalRadios.forEach(radio => {
                    if (!radio.disabled) {
                        radio.checked = false;
                    }
                });
                
                // Check "Married/AIP"
                marriedRadio.checked = true;
            }
            
            // Show spouse-info-section if "Married/AIP" is checked
            if (marriedRadio.checked) {
                const spouseInfoSection = document.getElementById('spouse-info-section');
                if (spouseInfoSection) {
                    spouseInfoSection.style.display = 'block';
                    
                    // Set required on spouse fields
                    const spouseFields = spouseInfoSection.querySelectorAll('#spouse_first_name, #spouse_last_name, #spouse_email, #spouse_phone');
                    spouseFields.forEach(field => {
                        if (field) {
                            field.setAttribute('required', 'required');
                        }
                    });
                }
                
                // Trigger change event to ensure all handlers are called
                const changeEvent = new Event('change', { bubbles: true });
                marriedRadio.dispatchEvent(changeEvent);
                
                console.log('✅ "Married/AIP" is selected and spouse-info-section is shown');
                if (isSpouses) {
                    console.log('✅ "Single" and "Divorced" options are disabled because owners_relationship is "spouses"');
                }
                return true;
            }
        } else {
            console.warn('⚠️ marital_status_married radio button not found, will retry...');
            return false;
        }
        return false;
    }
    
    // Try immediately
    if (!autoSelectMarriedAIP()) {
        // Try after 100ms
        setTimeout(function() {
            if (!autoSelectMarriedAIP()) {
                // Try after 300ms
                setTimeout(function() {
                    if (!autoSelectMarriedAIP()) {
                        // Try after 500ms
                        setTimeout(function() {
                            if (!autoSelectMarriedAIP()) {
                                // Try after 1000ms (last attempt)
                                setTimeout(autoSelectMarriedAIP, 1000);
                            }
                        }, 500);
                    }
                }, 300);
            }
        }, 100);
    }
    
    // Initialize Legal Description checkbox state on page load
    // Function definition (must be before the call)
    function initializeLegalDescriptionCheckbox() {
        const legalDescriptionLaterCheckbox = document.getElementById('legal_description_later');
        if (legalDescriptionLaterCheckbox) {
            // Log current checkbox state for debugging
            console.log('🔍 Initializing Legal Description checkbox. Current state:', {
                checked: legalDescriptionLaterCheckbox.checked,
                value: legalDescriptionLaterCheckbox.value,
                hasCheckedAttribute: legalDescriptionLaterCheckbox.hasAttribute('checked')
            });
            
            // Ensure checkbox state is properly set based on saved value
            // PHP should have set the checked attribute, but we verify it here
            const planInput = document.getElementById('property_legal_plan');
            const blockInput = document.getElementById('property_legal_block');
            const lotInput = document.getElementById('property_legal_lot');
            
            // Check if fields are disabled (indicates checkbox should be checked)
            if (planInput && blockInput && lotInput) {
                const fieldsAreDisabled = planInput.disabled && blockInput.disabled && lotInput.disabled;
                // If fields are disabled but checkbox is not checked, or vice versa, sync them
                if (fieldsAreDisabled !== legalDescriptionLaterCheckbox.checked) {
                    console.log('⚠️ Checkbox state mismatch detected. Syncing...', {
                        fieldsDisabled: fieldsAreDisabled,
                        checkboxChecked: legalDescriptionLaterCheckbox.checked
                    });
                    // Sync checkbox to match field state
                    legalDescriptionLaterCheckbox.checked = fieldsAreDisabled;
                }
            }
            
            // Initialize the state based on checkbox checked status
            // This ensures fields are properly disabled/enabled based on saved state
            handleLegalDescriptionLaterChange(legalDescriptionLaterCheckbox);
            
            // Add explicit change event listener to ensure auto-save is triggered
            // This is in addition to the form's change event listener for extra reliability
            legalDescriptionLaterCheckbox.addEventListener('change', function() {
                console.log('🔄 Legal Description checkbox changed:', this.checked);
                handleLegalDescriptionLaterChange(this);
                // triggerAutoSave is already called in handleLegalDescriptionLaterChange,
                // but we can also call it here for extra safety
                if (typeof triggerAutoSave === 'function') {
                    triggerAutoSave();
                }
            });
            
            // Add click event listeners to Plan/Block/Lot fields
            // If user clicks on these fields while checkbox is checked, uncheck the checkbox
            // Note: Only trigger when field is disabled, not when user is typing
            const legalFields = [
                { field: planInput, id: 'property_legal_plan' },
                { field: blockInput, id: 'property_legal_block' },
                { field: lotInput, id: 'property_legal_lot' }
            ].filter(item => item.field !== null);
            
            // Track if user is currently typing in any field (prevent checkbox from being re-checked)
            let isTypingInLegalField = false;
            
            // Function to uncheck checkbox and enable fields
            const uncheckAndEnableFields = function(fieldId) {
                // Don't uncheck if user is already typing
                if (isTypingInLegalField) {
                    return;
                }
                
                if (legalDescriptionLaterCheckbox.checked) {
                    console.log('🖱️ Legal Description field (' + fieldId + ') interaction detected. Unchecking checkbox...');
                    legalDescriptionLaterCheckbox.checked = false;
                    handleLegalDescriptionLaterChange(legalDescriptionLaterCheckbox);
                    // Focus the field after a short delay to ensure it's enabled
                    setTimeout(() => {
                        const targetField = document.getElementById(fieldId);
                        if (targetField && !targetField.disabled) {
                            targetField.focus();
                        }
                    }, 50);
                }
            };
            
            legalFields.forEach(item => {
                const field = item.field;
                const fieldId = item.id;
                
                // Track when user starts typing
                field.addEventListener('input', function() {
                    isTypingInLegalField = true;
                    // Reset flag after user stops typing (500ms delay)
                    clearTimeout(field.typingTimeout);
                    field.typingTimeout = setTimeout(() => {
                        isTypingInLegalField = false;
                    }, 500);
                });
                
                // Track when user focuses on field (but only if it's disabled)
                field.addEventListener('focus', function() {
                    // Only uncheck if field is disabled and checkbox is checked
                    if (legalDescriptionLaterCheckbox.checked && this.disabled) {
                        console.log('⌨️ Legal Description field (' + fieldId + ') focused while checkbox is checked. Unchecking checkbox...');
                        uncheckAndEnableFields(fieldId);
                    }
                });
                
                // Find the label for this field
                const label = document.querySelector(`label[for="${fieldId}"]`) || field.closest('.form-group')?.querySelector('label');
                
                // Add click event to label (only when field is disabled)
                if (label) {
                    label.addEventListener('click', function(e) {
                        // Only trigger if field is disabled and checkbox is checked
                        if (legalDescriptionLaterCheckbox.checked && field.disabled) {
                            e.preventDefault();
                            e.stopPropagation();
                            uncheckAndEnableFields(fieldId);
                        }
                    });
                    // Make label cursor pointer to indicate it's clickable when disabled
                    if (field.disabled) {
                        label.style.cursor = 'pointer';
                    }
                }
                
                // Add mousedown event to field (only when disabled)
                field.addEventListener('mousedown', function(e) {
                    // Only trigger if field is disabled and checkbox is checked
                    if (legalDescriptionLaterCheckbox.checked && this.disabled) {
                        e.preventDefault();
                        e.stopPropagation();
                        uncheckAndEnableFields(fieldId);
                    }
                });
                
                // Add pointer-events CSS workaround for disabled fields
                // This allows clicks to pass through to parent elements
                if (field.disabled) {
                    field.style.pointerEvents = 'none';
                    // Add click handler to parent form-group
                    const formGroup = field.closest('.form-group');
                    if (formGroup) {
                        formGroup.addEventListener('click', function(e) {
                            // Only trigger if clicking directly on the input area and field is disabled
                            const rect = field.getBoundingClientRect();
                            const clickX = e.clientX;
                            const clickY = e.clientY;
                            if (clickX >= rect.left && clickX <= rect.right && 
                                clickY >= rect.top && clickY <= rect.bottom &&
                                field.disabled && legalDescriptionLaterCheckbox.checked) {
                                e.preventDefault();
                                e.stopPropagation();
                                uncheckAndEnableFields(fieldId);
                            }
                        });
                    }
                }
            });
            
            console.log('✅ Legal Description checkbox initialized');
        } else {
            console.warn('⚠️ Legal Description checkbox not found');
        }
    }
    
    // Initialize Legal Description checkbox state
    initializeLegalDescriptionCheckbox();
    
    // Verify that energy equipment documents are preserved after page load
    const energyDocsContainer = document.getElementById('energyEquipmentDocsContainer');
    if (energyDocsContainer) {
        const existingBadges = energyDocsContainer.querySelectorAll('.uploaded-file-badge');
        console.log('🔍 Energy Equipment Documents on page load:', existingBadges.length, 'files');
        if (existingBadges.length > 0) {
            existingBadges.forEach((badge, index) => {
                const fileName = badge.querySelector('.file-name')?.textContent?.trim();
                const docId = badge.getAttribute('data-doc-id');
                console.log(`  ${index + 1}. ${fileName} (ID: ${docId})`);
            });
        } else {
            console.warn('⚠️ No energy equipment documents found in container on page load');
        }
    } else {
        console.warn('⚠️ energyEquipmentDocsContainer not found');
    }
    
    console.log('✅ Step 4 JavaScript: DOMContentLoaded completed successfully');
    console.log('📊 Final status:', {
        formFound: !!form,
        itemsDataAvailable: typeof window.itemsData !== 'undefined',
        updateItemsJSONAvailable: typeof window.updateItemsJSON === 'function',
        addItemAvailable: typeof window.addItem === 'function'
    });
});

// ============================================
// Availability Schedule Management
// ============================================

let availabilityScheduleCounter = 0;

// Add new availability schedule
window.addAvailabilitySchedule = function() {
    const container = document.getElementById('availability-schedules-list');
    if (!container) return;
    
    availabilityScheduleCounter++;
    const scheduleId = 'schedule_' + availabilityScheduleCounter;
    const scheduleNumber = container.querySelectorAll('.availability-schedule-card').length + 1;
    
    const template = document.getElementById('availability-schedule-template').innerHTML;
    const html = template
        .replace(/\{\{SCHEDULE_ID\}\}/g, scheduleId)
        .replace(/\{\{SCHEDULE_NUMBER\}\}/g, scheduleNumber)
        .replace(/\{\{TYPE_WEEKDAY\}\}/g, 'checked')
        .replace(/\{\{TYPE_SPECIFIC\}\}/g, '')
        .replace(/\{\{START_DATE\}\}/g, '')
        .replace(/\{\{END_DATE\}\}/g, '')
        .replace(/\{\{START_TIME\}\}/g, '09:00')
        .replace(/\{\{END_TIME\}\}/g, '17:00')
        .replace(/\{\{WEEKDAY_DISPLAY\}\}/g, 'block')
        .replace(/\{\{SPECIFIC_DISPLAY\}\}/g, 'none')
        .replace(/\{\{SPECIFIC_DATE\}\}/g, '')
        .replace(/\{\{SUN_BG\}\}/g, '#ffffff')
        .replace(/\{\{SUN_BORDER\}\}/g, '#d1d5db')
        .replace(/\{\{SUN_CHECKED\}\}/g, '')
        .replace(/\{\{MON_BG\}\}/g, '#ffffff')
        .replace(/\{\{MON_BORDER\}\}/g, '#d1d5db')
        .replace(/\{\{MON_CHECKED\}\}/g, 'checked')
        .replace(/\{\{TUE_BG\}\}/g, '#ffffff')
        .replace(/\{\{TUE_BORDER\}\}/g, '#d1d5db')
        .replace(/\{\{TUE_CHECKED\}\}/g, 'checked')
        .replace(/\{\{WED_BG\}\}/g, '#ffffff')
        .replace(/\{\{WED_BORDER\}\}/g, '#d1d5db')
        .replace(/\{\{WED_CHECKED\}\}/g, 'checked')
        .replace(/\{\{THU_BG\}\}/g, '#ffffff')
        .replace(/\{\{THU_BORDER\}\}/g, '#d1d5db')
        .replace(/\{\{THU_CHECKED\}\}/g, 'checked')
        .replace(/\{\{FRI_BG\}\}/g, '#ffffff')
        .replace(/\{\{FRI_BORDER\}\}/g, '#d1d5db')
        .replace(/\{\{FRI_CHECKED\}\}/g, 'checked')
        .replace(/\{\{SAT_BG\}\}/g, '#ffffff')
        .replace(/\{\{SAT_BORDER\}\}/g, '#d1d5db')
        .replace(/\{\{SAT_CHECKED\}\}/g, '');
    
    const div = document.createElement('div');
    div.innerHTML = html;
    container.appendChild(div.firstElementChild);
    
    // Add event listeners
    const newCard = container.lastElementChild;
    setupScheduleEventListeners(newCard);
    
    updateScheduleNumbers();
    updateAvailabilitySchedulesJSON();
};

// Remove availability schedule
window.removeAvailabilitySchedule = function(button) {
    const card = button.closest('.availability-schedule-card');
    card.remove();
    updateScheduleNumbers();
    updateAvailabilitySchedulesJSON();
};

// Handle schedule type change
window.handleScheduleTypeChange = function(scheduleId, type) {
    const card = document.querySelector(`[data-schedule-id="${scheduleId}"]`);
    if (!card) return;
    
    const weekdaySelection = card.querySelector(`#weekday-selection-${scheduleId}`);
    const specificSelection = card.querySelector(`#specific-date-selection-${scheduleId}`);
    
    if (type === 'weekday') {
        if (weekdaySelection) weekdaySelection.style.display = 'block';
        if (specificSelection) specificSelection.style.display = 'none';
    } else {
        if (weekdaySelection) weekdaySelection.style.display = 'none';
        if (specificSelection) specificSelection.style.display = 'block';
    }
    
    updateAvailabilitySchedulesJSON();
};

// Update schedule numbers
function updateScheduleNumbers() {
    const container = document.getElementById('availability-schedules-list');
    if (!container) return;
    
    const cards = container.querySelectorAll('.availability-schedule-card');
    cards.forEach((card, index) => {
        const header = card.querySelector('h4');
        if (header) {
            header.textContent = 'Schedule #' + (index + 1);
        }
    });
}

// Setup event listeners for a schedule card
function setupScheduleEventListeners(card) {
    const inputs = card.querySelectorAll('input, select');
    inputs.forEach(input => {
        input.addEventListener('change', function() {
            updateAvailabilitySchedulesJSON();
        });
        input.addEventListener('input', function() {
            updateAvailabilitySchedulesJSON();
        });
    });
    
    // Update weekday checkbox styles
    const weekdayCheckboxes = card.querySelectorAll('.weekday-checkbox');
    weekdayCheckboxes.forEach(checkbox => {
        checkbox.addEventListener('change', function() {
            updateWeekdayCheckboxStyle(checkbox);
            updateAvailabilitySchedulesJSON();
        });
        updateWeekdayCheckboxStyle(checkbox);
    });
}

// Update weekday checkbox style
function updateWeekdayCheckboxStyle(checkbox) {
    const label = checkbox.closest('label');
    if (!label) return;
    
    if (checkbox.checked) {
        label.style.background = '#3b82f6';
        label.style.borderColor = '#2563eb';
        label.style.color = '#ffffff';
    } else {
        label.style.background = '#ffffff';
        label.style.borderColor = '#d1d5db';
        label.style.color = '#374151';
    }
}

// Update As-is checkbox style
function updateAsIsCheckboxStyle(checkbox) {
    const label = checkbox.closest('label.checkbox-label');
    if (!label) return;
    
    if (checkbox.checked) {
        label.style.background = '#3b82f6';
        label.style.borderColor = '#2563eb';
        label.style.color = '#ffffff';
        label.style.padding = '8px 12px';
        label.style.borderRadius = '6px';
        label.style.border = '1px solid #2563eb';
    } else {
        label.style.background = '#ffffff';
        label.style.borderColor = '#d1d5db';
        label.style.color = '#374151';
        label.style.padding = '';
        label.style.borderRadius = '';
        label.style.border = '';
    }
}

// Update availability schedules JSON
function updateAvailabilitySchedulesJSON() {
    const container = document.getElementById('availability-schedules-list');
    const jsonInput = document.getElementById('availability_schedules_json');
    if (!container || !jsonInput) return;
    
    const cards = container.querySelectorAll('.availability-schedule-card');
    const schedules = [];
    
    cards.forEach(card => {
        const ruleType = card.querySelector('input[name^="schedule_type_"]:checked')?.value;
        if (!ruleType) return;
        
        const startDate = card.querySelector('.schedule-start-date')?.value;
        const endDate = card.querySelector('.schedule-end-date')?.value;
        const startTime = card.querySelector('.schedule-start-time')?.value;
        const endTime = card.querySelector('.schedule-end-time')?.value;
        
        if (!startDate || !endDate || !startTime || !endTime) return;
        
        const schedule = {
            rule_type: ruleType,
            start_date: startDate,
            end_date: endDate,
            start_time: startTime,
            end_time: endTime
        };
        
        if (ruleType === 'weekday') {
            const weekdays = Array.from(card.querySelectorAll('.weekday-checkbox:checked'))
                .map(cb => parseInt(cb.value));
            schedule.weekdays = weekdays;
        } else if (ruleType === 'specific') {
            const specificDate = card.querySelector('.schedule-specific-date')?.value;
            if (specificDate) {
                schedule.specific_date = specificDate;
            }
        }
        
        schedules.push(schedule);
    });
    
    jsonInput.value = JSON.stringify(schedules);
}

// Initialize availability schedules on page load
function initializeAvailabilitySchedules() {
    const jsonInput = document.getElementById('availability_schedules_json');
    if (!jsonInput || !jsonInput.value) return;
    
    try {
        const schedules = JSON.parse(jsonInput.value);
        if (Array.isArray(schedules) && schedules.length > 0) {
            schedules.forEach((schedule, index) => {
                availabilityScheduleCounter++;
                const scheduleId = 'schedule_' + availabilityScheduleCounter;
                
                const template = document.getElementById('availability-schedule-template').innerHTML;
                
                // Parse weekdays
                const weekdays = schedule.weekdays || [];
                const weekdayChecked = (day) => weekdays.includes(day) ? 'checked' : '';
                const weekdayStyle = (day) => weekdays.includes(day) 
                    ? { bg: '#3b82f6', border: '#2563eb' }
                    : { bg: '#ffffff', border: '#d1d5db' };
                
                const isWeekday = schedule.rule_type === 'weekday';
                const isSpecific = schedule.rule_type === 'specific';
                
                const html = template
                    .replace(/\{\{SCHEDULE_ID\}\}/g, scheduleId)
                    .replace(/\{\{SCHEDULE_NUMBER\}\}/g, index + 1)
                    .replace(/\{\{TYPE_WEEKDAY\}\}/g, isWeekday ? 'checked' : '')
                    .replace(/\{\{TYPE_SPECIFIC\}\}/g, isSpecific ? 'checked' : '')
                    .replace(/\{\{START_DATE\}\}/g, schedule.start_date || '')
                    .replace(/\{\{END_DATE\}\}/g, schedule.end_date || '')
                    .replace(/\{\{START_TIME\}\}/g, schedule.start_time || '09:00')
                    .replace(/\{\{END_TIME\}\}/g, schedule.end_time || '17:00')
                    .replace(/\{\{WEEKDAY_DISPLAY\}\}/g, isWeekday ? 'block' : 'none')
                    .replace(/\{\{SPECIFIC_DISPLAY\}\}/g, isSpecific ? 'block' : 'none')
                    .replace(/\{\{SPECIFIC_DATE\}\}/g, schedule.specific_date || '')
                    .replace(/\{\{SUN_BG\}\}/g, weekdayStyle(0).bg)
                    .replace(/\{\{SUN_BORDER\}\}/g, weekdayStyle(0).border)
                    .replace(/\{\{SUN_CHECKED\}\}/g, weekdayChecked(0))
                    .replace(/\{\{MON_BG\}\}/g, weekdayStyle(1).bg)
                    .replace(/\{\{MON_BORDER\}\}/g, weekdayStyle(1).border)
                    .replace(/\{\{MON_CHECKED\}\}/g, weekdayChecked(1))
                    .replace(/\{\{TUE_BG\}\}/g, weekdayStyle(2).bg)
                    .replace(/\{\{TUE_BORDER\}\}/g, weekdayStyle(2).border)
                    .replace(/\{\{TUE_CHECKED\}\}/g, weekdayChecked(2))
                    .replace(/\{\{WED_BG\}\}/g, weekdayStyle(3).bg)
                    .replace(/\{\{WED_BORDER\}\}/g, weekdayStyle(3).border)
                    .replace(/\{\{WED_CHECKED\}\}/g, weekdayChecked(3))
                    .replace(/\{\{THU_BG\}\}/g, weekdayStyle(4).bg)
                    .replace(/\{\{THU_BORDER\}\}/g, weekdayStyle(4).border)
                    .replace(/\{\{THU_CHECKED\}\}/g, weekdayChecked(4))
                    .replace(/\{\{FRI_BG\}\}/g, weekdayStyle(5).bg)
                    .replace(/\{\{FRI_BORDER\}\}/g, weekdayStyle(5).border)
                    .replace(/\{\{FRI_CHECKED\}\}/g, weekdayChecked(5))
                    .replace(/\{\{SAT_BG\}\}/g, weekdayStyle(6).bg)
                    .replace(/\{\{SAT_BORDER\}\}/g, weekdayStyle(6).border)
                    .replace(/\{\{SAT_CHECKED\}\}/g, weekdayChecked(6));
                
                const div = document.createElement('div');
                div.innerHTML = html;
                const container = document.getElementById('availability-schedules-list');
                if (container) {
                    container.appendChild(div.firstElementChild);
                    
                    // Setup event listeners
                    const loadedCard = container.lastElementChild;
                    setupScheduleEventListeners(loadedCard);
                }
            });
        }
    } catch (e) {
        console.error('Error loading availability schedules:', e);
    }
}

/**
 * Step 4 Auto-Save Functionality
 * Automatically saves form data when navigating away
 */

(function() {
    'use strict';
    
    // Flag to track if save is in progress
    let isSaving = false;
    let saveTimer = null;
    
    /**
     * Save current form data as draft
     */
    async function saveDraft(showMessage = false) {
        if (isSaving) {
            console.log('⏳ Save already in progress, skipping...');
            return false;
        }
        
        isSaving = true;
        const form = document.getElementById('step4Form');
        
        if (!form) {
            console.error('Form not found');
            isSaving = false;
            return false;
        }
        
        try {
            // Update all JSON fields
            if (typeof window.updateItemsJSON === 'function') {
                window.updateItemsJSON();
            }
            if (typeof updateEnergyEquipmentJSON === 'function') {
                updateEnergyEquipmentJSON();
            }
            if (typeof updateDisclosureJson === 'function') {
                updateDisclosureJson();
            }
            if (typeof updateTenancyJSON === 'function') {
                updateTenancyJSON();
            }
            
            // Collect form data
            const formData = new FormData(form);
            const data = {};
            const arrays = {};
            
            formData.forEach((value, key) => {
                if (key !== 'post_id') {
                    if (key.endsWith('[]')) {
                        const arrayKey = key.replace('[]', '');
                        if (!arrays[arrayKey]) {
                            arrays[arrayKey] = [];
                        }
                        arrays[arrayKey].push(value);
                    } else {
                        data[key] = value;
                    }
                }
            });
            
            // Add arrays to data
            Object.keys(arrays).forEach(key => {
                data[key] = arrays[key];
            });
            
            // Get JSON values from hidden inputs
            const unattachedGoodsJson = document.getElementById('unattached_goods_json');
            if (unattachedGoodsJson && unattachedGoodsJson.value) {
                data['unattached_goods_json'] = unattachedGoodsJson.value;
            }
            
            const attachedGoodsJson = document.getElementById('attached_goods_exceptions_json');
            if (attachedGoodsJson && attachedGoodsJson.value) {
                data['attached_goods_exceptions_json'] = attachedGoodsJson.value;
            }
            
            const energyEquipmentJson = document.getElementById('energy_equipment_json');
            if (energyEquipmentJson && energyEquipmentJson.value) {
                data['energy_equipment_json'] = energyEquipmentJson.value;
            }
            
            const materialLatentDefectsJson = document.getElementById('material_latent_defects_json');
            if (materialLatentDefectsJson && materialLatentDefectsJson.value) {
                data['material_latent_defects'] = materialLatentDefectsJson.value;
            }
            
            const tenancyInfoJson = document.getElementById('tenancy_info_json');
            if (tenancyInfoJson && tenancyInfoJson.value) {
                data['tenancy_info'] = tenancyInfoJson.value;
            }
            
            // Get Energy Equipment Legal Conditions
            const energyLegalTextarea = document.getElementById('energy_equipment_legal_conditions');
            if (energyLegalTextarea) {
                data['energy_equipment_legal_conditions'] = energyLegalTextarea.value;
            }
            
            // Get Legal Description "I will provide later" checkbox
            // IMPORTANT: Always explicitly set checkbox value (checked or unchecked)
            // FormData only includes checked checkboxes, so we need to explicitly handle unchecked state
            const legalDescriptionLaterCheckbox = document.getElementById('legal_description_later');
            if (legalDescriptionLaterCheckbox) {
                // Always set the value explicitly, even if unchecked (to save '0' state)
                const checkboxValue = legalDescriptionLaterCheckbox.checked ? '1' : '0';
                data['legal_description_later'] = checkboxValue;
                console.log('💾 Saving Legal Description checkbox state:', {
                    checked: legalDescriptionLaterCheckbox.checked,
                    value: checkboxValue
                });
                
                // IMPORTANT: If checkbox is checked, explicitly set Plan/Block/Lot to empty strings
                // This ensures values are cleared in the database when "I will provide later" is checked
                if (legalDescriptionLaterCheckbox.checked) {
                    data['property_legal_plan'] = '';
                    data['property_legal_block'] = '';
                    data['property_legal_lot'] = '';
                    console.log('💾 Clearing Legal Description fields because checkbox is checked');
                }
            } else {
                // If checkbox doesn't exist, default to '0' (not checked)
                data['legal_description_later'] = '0';
                console.warn('⚠️ Legal Description checkbox not found, defaulting to 0');
            }
            
            // Explicitly get Plan/Block/Lot values (even if fields are disabled)
            // This ensures current values are saved when checkbox is not checked
            const planInput = document.getElementById('property_legal_plan');
            const blockInput = document.getElementById('property_legal_block');
            const lotInput = document.getElementById('property_legal_lot');
            
            // Only set values if checkbox is NOT checked (if checked, we already set them to empty above)
            if (legalDescriptionLaterCheckbox && !legalDescriptionLaterCheckbox.checked) {
                if (planInput) {
                    data['property_legal_plan'] = planInput.value || '';
                }
                if (blockInput) {
                    data['property_legal_block'] = blockInput.value || '';
                }
                if (lotInput) {
                    data['property_legal_lot'] = lotInput.value || '';
                }
            }
            
            // Explicitly collect all radio button values to ensure they are saved
            // FormData should include them, but this ensures they are captured
            const radioButtonGroups = [
                'marital_status',
                'seller_is_builder',
                'lawyer_selection_mode',
                'tenancy_status',
                'tenancy_handover',
                'rpr_selection',
                'title_insurance_cost_bearer',
                'land_title_status',
                'quick_check'
            ];
            
            radioButtonGroups.forEach(groupName => {
                const radio = document.querySelector(`[name="${groupName}"]:checked`);
                if (radio) {
                    data[groupName] = radio.value;
                }
            });
            
            // IMPORTANT: If "I will upload later" is selected for RPR, clear title_insurance_cost_bearer
            // This ensures that when user switches back to Title Insurance, it starts fresh
            const rprSelection = data['rpr_selection'];
            if (rprSelection === 'later') {
                // Clear title_insurance_cost_bearer when "I will upload later" is selected
                // It will be reset to default (seller) when Title Insurance is selected again
                data['title_insurance_cost_bearer'] = '';
                console.log('💾 Clearing title_insurance_cost_bearer because "I will upload later" is selected');
            }
            
            // Get post ID
            const postIdInput = document.querySelector('[name="post_id"]');
            if (postIdInput) {
                data['post_id'] = postIdInput.value;
            }
            
            // Always save as draft when autosaving
            data['is_draft'] = '1';
            
            console.log('💾 Auto-saving draft...');
            
            // Send to server
            const response = await fetch('api/save_step4.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json'
                },
                body: JSON.stringify(data)
            });
            
            const result = await response.json();
            
            if (result.success) {
                console.log('✅ Draft saved successfully');
                if (showMessage) {
                    // Show temporary success message
                    showSaveNotification('Draft saved');
                }
                return true;
            } else {
                console.error('❌ Save failed:', result.message);
                return false;
            }
        } catch (error) {
            console.error('❌ Auto-save error:', error);
            return false;
        } finally {
            isSaving = false;
        }
    }
    
    /**
     * Show save notification
     */
    function showSaveNotification(message) {
        let notification = document.getElementById('saveNotification');
        
        if (!notification) {
            notification = document.createElement('div');
            notification.id = 'saveNotification';
            notification.style.cssText = `
                position: fixed;
                top: 20px;
                right: 20px;
                background: #10b981;
                color: white;
                padding: 12px 24px;
                border-radius: 8px;
                box-shadow: 0 4px 12px rgba(0,0,0,0.15);
                z-index: 10000;
                font-size: 14px;
                font-weight: 500;
                transition: all 0.3s ease;
                opacity: 0;
                transform: translateY(-10px);
            `;
            document.body.appendChild(notification);
        }
        
        notification.textContent = message;
        notification.style.opacity = '1';
        notification.style.transform = 'translateY(0)';
        
        setTimeout(() => {
            notification.style.opacity = '0';
            notification.style.transform = 'translateY(-10px)';
        }, 2000);
    }
    
    /**
     * Auto-save with debounce
     */
    function triggerAutoSave() {
        clearTimeout(saveTimer);
        saveTimer = setTimeout(() => {
            saveDraft(true);
        }, 3000); // Save 3 seconds after user stops typing
    }
    
    // Initialize after DOM is loaded
    document.addEventListener('DOMContentLoaded', function() {
        const form = document.getElementById('step4Form');
        
        if (!form) {
            console.error('Form not found for auto-save');
            return;
        }
        
        console.log('🔄 Auto-save functionality initialized');
        
        // Add change event listeners for auto-save
        form.addEventListener('input', triggerAutoSave);
        form.addEventListener('change', triggerAutoSave);
        
        // Add listeners for checkboxes and buttons that might not trigger form events
        const naCheckboxes = ['included_items_na', 'excluded_items_na', 'unattached_walkthrough_disclaimer', 'attached_walkthrough_disclaimer'];
        naCheckboxes.forEach(id => {
            const checkbox = document.getElementById(id);
            if (checkbox) {
                checkbox.addEventListener('change', function() {
                    // Update JSON immediately when these checkboxes change
                    if (typeof window.updateItemsJSON === 'function') {
                        window.updateItemsJSON();
                    }
                    triggerAutoSave();
                });
            }
        });
        
        // Add listeners for "This applies to me" toggle buttons
        const toggleButtons = ['toggleUnattachedQuickAdd', 'toggleAttachedQuickAdd'];
        toggleButtons.forEach(id => {
            const button = document.getElementById(id);
            if (button) {
                button.addEventListener('click', function() {
                    // Update JSON after a short delay to allow UI to update
                    setTimeout(() => {
                        if (typeof window.updateItemsJSON === 'function') {
                            window.updateItemsJSON();
                        }
                        triggerAutoSave();
                    }, 100);
                });
            }
        });
        
        // Add listener for Energy Equipment Legal Conditions textarea
        const energyLegalTextarea = document.getElementById('energy_equipment_legal_conditions');
        if (energyLegalTextarea) {
            energyLegalTextarea.addEventListener('input', triggerAutoSave);
            energyLegalTextarea.addEventListener('change', triggerAutoSave);
        }
        
        // Handle Back button - only target the footer navigation back button
        const backBtn = document.querySelector('.footer-nav .btn-secondary, button[onclick*="step3.php"]');
        if (backBtn) {
            // Remove onclick attribute if exists
            backBtn.removeAttribute('onclick');
            
            backBtn.addEventListener('click', async function(e) {
                e.preventDefault();
                
                // Show loading state
                const originalText = this.textContent;
                this.disabled = true;
                this.textContent = 'Saving...';
                
                // Save draft
                const saved = await saveDraft(false);
                
                // Navigate regardless of save result
                const postId = document.querySelector('[name="post_id"]').value;
                window.location.href = `step3.php?draft_id=${postId}`;
            });
            
            console.log('✅ Back button handler registered');
        }
        
        // Handle beforeunload (when user closes tab or navigates away)
        window.addEventListener('beforeunload', function(e) {
            // Try to save (may not complete before navigation)
            saveDraft(false);
            saveSpouseDataToLocalStorage();
        });
        
        // Initialize spouse data LocalStorage
        initializeSpouseDataLocalStorage();
        
        // Handle marital_status radio button changes
        const maritalStatusRadios = document.querySelectorAll('input[name="marital_status"]');
        maritalStatusRadios.forEach(radio => {
            radio.addEventListener('change', function() {
                const spouseInfoSection = document.getElementById('spouse-info-section');
                if (spouseInfoSection) {
                    if (this.value === 'married') {
                        spouseInfoSection.style.display = 'block';
                        // Set required on spouse fields
                        const spouseFields = spouseInfoSection.querySelectorAll('#spouse_first_name, #spouse_last_name, #spouse_email, #spouse_phone');
                        spouseFields.forEach(field => {
                            if (field) {
                                field.setAttribute('required', 'required');
                            }
                        });
                    } else {
                        spouseInfoSection.style.display = 'none';
                        // Remove required from spouse fields
                        spouseInfoSection.querySelectorAll('input[required], select[required]').forEach(field => {
                            field.removeAttribute('required');
                        });
                    }
                }
            });
        });
    });
    
    // Handle Legal Description "I will provide later" checkbox
    window.handleLegalDescriptionLaterChange = function(checkbox) {
        const planInput = document.getElementById('property_legal_plan');
        const blockInput = document.getElementById('property_legal_block');
        const lotInput = document.getElementById('property_legal_lot');
        
        if (planInput && blockInput && lotInput) {
            if (checkbox.checked) {
                // Disable all inputs and clear values
                planInput.disabled = true;
                blockInput.disabled = true;
                lotInput.disabled = true;
                planInput.value = '';
                blockInput.value = '';
                lotInput.value = '';
                // Update pointer-events for disabled fields
                planInput.style.pointerEvents = 'none';
                blockInput.style.pointerEvents = 'none';
                lotInput.style.pointerEvents = 'none';
            } else {
                // Enable all inputs
                planInput.disabled = false;
                blockInput.disabled = false;
                lotInput.disabled = false;
                // Remove pointer-events restriction for enabled fields
                planInput.style.pointerEvents = '';
                blockInput.style.pointerEvents = '';
                lotInput.style.pointerEvents = '';
            }
        }
        
        // Trigger auto-save (with a small delay to ensure fields are properly enabled/disabled)
        if (typeof triggerAutoSave === 'function') {
            setTimeout(() => {
                triggerAutoSave();
            }, 100);
        }
    };
    
    /**
     * Save spouse information to LocalStorage
     */
    function saveSpouseDataToLocalStorage() {
        try {
            const userId = document.getElementById('step4_user_id')?.value || '';
            const postId = document.querySelector('[name="post_id"]')?.value || '';
            
            if (!userId || !postId) {
                console.log('⚠️ Cannot save spouse data: missing user_id or post_id');
                return;
            }
            
            const spouseData = {
                spouse_last_name: document.getElementById('spouse_last_name')?.value || '',
                spouse_first_name: document.getElementById('spouse_first_name')?.value || '',
                spouse_middle_name: document.getElementById('spouse_middle_name')?.value || '',
                spouse_email: document.getElementById('spouse_email')?.value || '',
                spouse_phone: document.getElementById('spouse_phone')?.value || '',
                spouse_timezone: document.getElementById('spouse_timezone')?.value || '',
                spouse_availability: document.getElementById('spouse_availability')?.value || ''
            };
            
            const key = `step4_spouse_data_${userId}_${postId}`;
            localStorage.setItem(key, JSON.stringify(spouseData));
            console.log('💾 Spouse data saved to LocalStorage:', key);
        } catch (error) {
            console.error('❌ Error saving spouse data to LocalStorage:', error);
        }
    }
    
    /**
     * Restore spouse information from LocalStorage
     */
    function restoreSpouseDataFromLocalStorage() {
        try {
            const userId = document.getElementById('step4_user_id')?.value || '';
            const postId = document.querySelector('[name="post_id"]')?.value || '';
            
            if (!userId || !postId) {
                console.log('⚠️ Cannot restore spouse data: missing user_id or post_id');
                return;
            }
            
            // Try multiple key formats for backward compatibility
            const keys = [
                `step4_spouse_data_${userId}_${postId}`,
                `step4_spouse_data_${userId}_new`,
                `step4_spouse_data_${postId}`,
                'step4_spouse_data'
            ];
            
            let spouseData = null;
            for (const key of keys) {
                const stored = localStorage.getItem(key);
                if (stored) {
                    try {
                        spouseData = JSON.parse(stored);
                        console.log('📦 Restored spouse data from LocalStorage:', key);
                        break;
                    } catch (e) {
                        console.error('Error parsing stored spouse data:', e);
                    }
                }
            }
            
            if (!spouseData) {
                console.log('ℹ️ No spouse data found in LocalStorage');
                return;
            }
            
            // Restore field values
            if (spouseData.spouse_last_name) {
                const field = document.getElementById('spouse_last_name');
                if (field) field.value = spouseData.spouse_last_name;
            }
            
            if (spouseData.spouse_first_name) {
                const field = document.getElementById('spouse_first_name');
                if (field) field.value = spouseData.spouse_first_name;
            }
            
            if (spouseData.spouse_middle_name) {
                const field = document.getElementById('spouse_middle_name');
                if (field) field.value = spouseData.spouse_middle_name;
            }
            
            if (spouseData.spouse_email) {
                const field = document.getElementById('spouse_email');
                if (field) field.value = spouseData.spouse_email;
            }
            
            if (spouseData.spouse_phone) {
                const field = document.getElementById('spouse_phone');
                if (field) field.value = spouseData.spouse_phone;
            }
            
            if (spouseData.spouse_timezone) {
                const field = document.getElementById('spouse_timezone');
                if (field) field.value = spouseData.spouse_timezone;
            }
            
            if (spouseData.spouse_availability) {
                const field = document.getElementById('spouse_availability');
                if (field) field.value = spouseData.spouse_availability;
            }
            
            console.log('✅ Spouse data restored from LocalStorage');
        } catch (error) {
            console.error('❌ Error restoring spouse data from LocalStorage:', error);
        }
    }
    
    /**
     * Initialize spouse data LocalStorage functionality
     */
    function initializeSpouseDataLocalStorage() {
        // Restore data on page load
        restoreSpouseDataFromLocalStorage();
        
        // Add event listeners to spouse fields
        const spouseFields = [
            'spouse_last_name',
            'spouse_first_name',
            'spouse_middle_name',
            'spouse_email',
            'spouse_phone',
            'spouse_timezone',
            'spouse_availability'
        ];
        
        spouseFields.forEach(fieldId => {
            const field = document.getElementById(fieldId);
            if (field) {
                field.addEventListener('input', saveSpouseDataToLocalStorage);
                field.addEventListener('change', saveSpouseDataToLocalStorage);
            }
        });
        
        console.log('✅ Spouse data LocalStorage initialized');
    }
    
    // Expose saveDraft function globally
    window.saveDraft = saveDraft;
})();


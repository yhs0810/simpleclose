/**
 * ListLeap - Step 2 JavaScript (Simplified)
 * 간단하고 확실한 사진 업로드
 */

let selectedFiles = [];
const MAX_HIGHLIGHTS = 10;
const MIN_PHOTOS = 5;
const MAX_PHOTO_SIZE = 5 * 1024 * 1024; // 5MB per file
const MAX_TOTAL_SIZE = 30 * 1024 * 1024; // 30MB total

// DOM이 완전히 로드된 후 실행
document.addEventListener('DOMContentLoaded', function() {
    console.log('✅ Step 2 JavaScript 로드 완료');
    
    // 요소 가져오기
    const form = document.getElementById('step2Form');
    const uploadArea = document.getElementById('uploadArea');
    const fileInput = document.getElementById('fileInput');
    const saveExitBtn = document.getElementById('saveExitBtn');
    const previewGrid = document.getElementById('imagePreviewGrid');
    
    // 요소 확인
    console.log('📋 Form:', form ? '✅' : '❌');
    console.log('📤 Upload Area:', uploadArea ? '✅' : '❌');
    console.log('📁 File Input:', fileInput ? '✅' : '❌');
    console.log('🖼️ Preview Grid:', previewGrid ? '✅' : '❌');
    
    if (!uploadArea || !fileInput) {
        console.error('❌ Required elements not found!');
        alert('Page load error! Please contact support.');
        return;
    }
    
    // 1. 업로드 영역 클릭 (인라인 onclick과 중복 방지 - 제거)
    // uploadArea에 이미 onclick이 있으므로 여기서는 추가하지 않음
    
    // 2. File selection
    fileInput.addEventListener('change', function(e) {
        console.log('📷 Files selected:', e.target.files.length);
        console.log('Selected files:');
        for (let i = 0; i < e.target.files.length; i++) {
            console.log('  - ' + e.target.files[i].name + ' (' + (e.target.files[i].size / 1024).toFixed(1) + ' KB)');
        }
        
        if (e.target.files.length > 0) {
            handleFiles(e.target.files);
        } else {
            console.warn('⚠️ No files selected');
        }
        
        // Allow same file to be selected again
    setTimeout(() => {
            e.target.value = '';
    }, 100);
});

    // 3. 드래그 앤 드롭
    uploadArea.addEventListener('dragover', function(e) {
        e.preventDefault();
        e.stopPropagation();
        uploadArea.style.background = '#e0e0e0';
    });
    
    uploadArea.addEventListener('dragleave', function(e) {
        e.preventDefault();
        e.stopPropagation();
        uploadArea.style.background = '';
    });
    
    uploadArea.addEventListener('drop', function(e) {
        e.preventDefault();
        e.stopPropagation();
        uploadArea.style.background = '';
        console.log('드롭됨:', e.dataTransfer.files.length, '개');
        if (e.dataTransfer.files.length > 0) {
            handleFiles(e.dataTransfer.files);
        }
    });
    
    // 4. Initialize photo count on page load
    console.log('📸 Initializing photo count...');
    updatePhotoCount();
    
    // 5. Highlights 제한
    initializeHighlights();
    
    // 6. Renovations toggle functionality
    initializeRenovations();
    
    // 7. Energy Equipment management
    initializeEnergyEquipment();
    
    // 7b. Condo Energy Equipment management (if condo)
    initializeCondoEnergyEquipment();
    
    // 8. 글자 수 카운터
    initializeCounters();
    
    // 8. 기존 이미지 삭제 버튼
    setupRemoveButtons();
    
    // 9. 폼 제출
    if (form) {
        form.addEventListener('submit', handleSubmit);
    }
    
    // 10. Save & Exit
    if (saveExitBtn) {
        saveExitBtn.addEventListener('click', function() {
            console.log('Save & Exit 클릭');
            saveDraft(true);
        });
    }
});

/**
 * 파일 처리
 */
function handleFiles(files) {
    console.log('🎯 handleFiles 시작:', files.length, '개');
    console.log('파일 객체 타입:', typeof files, files);
    
    if (!files || files.length === 0) {
        console.warn('⚠️ No files!');
        alert('No files selected.');
        return;
    }
    
    const fileArray = Array.from(files);
    console.log('✅ 파일 배열 변환 완료:', fileArray.length, '개');
    
    let addedCount = 0;
    
    for (let i = 0; i < fileArray.length; i++) {
        const file = fileArray[i];
        console.log(`\n처리 중 [${i+1}/${fileArray.length}]: ${file.name}`);
        console.log('  타입:', file.type);
        console.log('  크기:', (file.size / 1024).toFixed(1), 'KB');
        
        // 이미지 파일 확인
        if (!file.type.startsWith('image/')) {
            console.warn('  ❌ Not an image file');
            alert('Only image files can be uploaded: ' + file.name);
            continue;
        }
        
        // 파일 크기 확인
        if (file.size > MAX_PHOTO_SIZE) {
            console.warn('  ❌ File too large');
            alert(`File size must not exceed 5MB: ${file.name}\nCurrent size: ${(file.size / 1024 / 1024).toFixed(2)}MB`);
            continue;
        }
        
        // 중복 확인
        const isDuplicate = selectedFiles.some(f => f.name === file.name && f.size === file.size);
        if (isDuplicate) {
            console.warn('  ⚠️ Duplicate file');
            alert('This file has already been added: ' + file.name);
            continue;
        }
        
        console.log('  ✅ 유효한 파일 - 추가!');
        selectedFiles.push(file);
        previewImage(file);
        addedCount++;
    }
    
    console.log(`\n📊 처리 완료: ${addedCount}개 추가됨 (전체: ${selectedFiles.length}개)`);
    
    // Check total file size (including existing photos in DOM)
    const allPhotoElements = document.querySelectorAll('.image-preview-item');
    console.log(`📦 Total photos in preview: ${allPhotoElements.length}`);
    
    const newFilesSize = selectedFiles.reduce((sum, file) => sum + file.size, 0);
    console.log(`📦 New files size: ${(newFilesSize / 1024 / 1024).toFixed(2)}MB`);
    
    if (newFilesSize > MAX_TOTAL_SIZE) {
        const message = `⚠️ UPLOAD SIZE WARNING\n\n` +
                       `Total file size exceeds limit!\n\n` +
                       `Current total: ${(newFilesSize / 1024 / 1024).toFixed(2)}MB\n` +
                       `Maximum allowed: ${(MAX_TOTAL_SIZE / 1024 / 1024).toFixed(0)}MB\n\n` +
                       `Please:\n` +
                       `• Remove some photos, or\n` +
                       `• Use smaller/compressed images\n\n` +
                       `Tip: Resize images to max 2000x2000px before uploading`;
        alert(message);
        console.error('❌ Total file size exceeds limit');
    }
    
    updatePhotoCount();
}

/**
 * Image preview
 */
function previewImage(file) {
    console.log('Starting preview for:', file.name);
    
    const reader = new FileReader();
    
    reader.onload = function(e) {
        console.log('Image loaded:', file.name);
        
        const previewGrid = document.getElementById('imagePreviewGrid');
        if (!previewGrid) {
            console.error('imagePreviewGrid not found!');
            return;
        }
        
        // Create preview item
        const div = document.createElement('div');
        div.className = 'image-preview-item new-photo';
        div.setAttribute('data-file-name', file.name);
        
        const img = document.createElement('img');
        img.src = e.target.result;
        img.alt = file.name;
        img.style.width = '100%';
        img.style.height = '100%';
        img.style.objectFit = 'cover';
        
        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'remove-image-btn';
        btn.textContent = '✕';
        btn.onclick = function(event) {
            event.preventDefault();
            event.stopPropagation();
            removeNewImage(file.name);
        };
        
        div.appendChild(img);
        div.appendChild(btn);
        previewGrid.appendChild(div);
        
        console.log('✅ Preview added successfully. Total new photos:', document.querySelectorAll('.new-photo').length);
        updatePhotoCount();
    };
    
    reader.onerror = function() {
        console.error('File read failed:', file.name);
        alert('Cannot read file: ' + file.name);
    };
    
    reader.readAsDataURL(file);
}

/**
 * Remove new image
 */
function removeNewImage(fileName) {
    console.log('Removing image:', fileName);
    
    // Remove from array
    const beforeCount = selectedFiles.length;
    selectedFiles = selectedFiles.filter(f => f.name !== fileName);
    console.log('Removed from array. Before:', beforeCount, 'After:', selectedFiles.length);
    
    // Remove from DOM
    const item = document.querySelector('.image-preview-item.new-photo[data-file-name="' + fileName + '"]');
    if (item) {
        item.remove();
        console.log('✅ Preview removed successfully');
    } else {
        console.warn('⚠️ Item not found:', fileName);
    }
    
    updatePhotoCount();
}

/**
 * 기존 이미지 삭제 버튼 설정
 */
function setupRemoveButtons() {
    const buttons = document.querySelectorAll('.remove-image-btn[data-image-id]');
    console.log('기존 이미지 삭제 버튼:', buttons.length, '개');
    
    buttons.forEach(function(btn) {
        btn.addEventListener('click', async function() {
            const imageId = btn.getAttribute('data-image-id');
            
            if (!confirm('Delete this photo?')) {
                return;
            }
            
            try {
                const response = await fetch('/seller_panel/listing/api/delete_image.php', {
                    method: 'POST',
                    headers: { 'Content-Type': 'application/json' },
                    body: JSON.stringify({ image_id: imageId })
                });
                
                const result = await response.json();
                
                if (result.success) {
                    const item = btn.closest('.image-preview-item');
                    if (item) {
                        item.remove();
                        updatePhotoCount();
                    }
                } else {
                    alert('Delete failed: ' + result.message);
                }
            } catch (error) {
                console.error('Delete error:', error);
                alert('An error occurred while deleting.');
            }
        });
    });
}

/**
 * Update photo count
 */
function updatePhotoCount() {
    // Count existing + new photos
    const existingPhotos = document.querySelectorAll('.image-preview-item:not(.new-photo)').length;
    const newPhotos = document.querySelectorAll('.image-preview-item.new-photo').length;
    const totalCount = existingPhotos + newPhotos;
    
    console.log('Photo count - Existing:', existingPhotos, 'New:', newPhotos, 'Total:', totalCount);
    
    const counter = document.getElementById('photoCount');
    if (counter) {
        counter.textContent = 'Uploaded photos: ' + totalCount + '/' + MIN_PHOTOS;
        
        if (totalCount < MIN_PHOTOS) {
            counter.style.color = '#C13515'; // Red
        } else {
            counter.style.color = '#00A699'; // Green
        }
    }
}

/**
 * Energy Equipment 초기화
 */
let energyEquipmentData = [];
let energyEquipmentCounter = 0;

function initializeEnergyEquipment() {
    // Load existing equipment
    const energyJson = document.getElementById('energy_equipment_json');
    let applicable = 'yes'; // Default
    
    if (energyJson && energyJson.value) {
        try {
            const data = JSON.parse(energyJson.value);
            // Check if it's the new format (object with applicable) or old format (array)
            if (data && typeof data === 'object' && !Array.isArray(data)) {
                // New format with applicable field
                applicable = data.applicable || 'yes';
                if (Array.isArray(data.equipment) && data.equipment.length > 0) {
                    energyEquipmentData = data.equipment;
                    data.equipment.forEach(item => {
                        addEnergyEquipmentCard(item);
                    });
                    updateEnergyEquipmentBadges();
                }
            } else if (Array.isArray(data) && data.length > 0) {
                // Old format - array of equipment
                energyEquipmentData = data;
                applicable = 'yes';
                data.forEach(item => {
                    addEnergyEquipmentCard(item);
                });
                updateEnergyEquipmentBadges();
            }
        } catch (e) {
            console.error('Error parsing energy equipment:', e);
        }
    }
    
    // Toggle: This applies to my unit / Not applicable
    const applicableYes = document.getElementById('energy_yes');
    const applicableNo = document.getElementById('energy_no');
    const detailsDiv = document.getElementById('energy-equipment-details');
    
    if (applicableYes && applicableNo && detailsDiv) {
        // Set initial state
        const updateDetailsVisibility = () => {
            const isApplicable = applicableYes.checked;
            detailsDiv.style.display = isApplicable ? 'block' : 'none';
            
            // Remove required from fields when section is hidden
            if (!isApplicable) {
                const requiredFields = detailsDiv.querySelectorAll('[required]');
                requiredFields.forEach(field => {
                    field.removeAttribute('required');
                    field.dataset.wasRequired = 'true';
                });
    } else {
                // Restore required attributes when section is shown
                const fieldsWithWasRequired = detailsDiv.querySelectorAll('[data-was-required="true"]');
                fieldsWithWasRequired.forEach(field => {
                    field.setAttribute('required', 'required');
                });
            }
            
            updateEnergyEquipmentData();
            // Auto-save on change
            autoSaveDraft();
        };
        
        applicableYes.addEventListener('change', updateDetailsVisibility);
        applicableNo.addEventListener('change', updateDetailsVisibility);
        
        // Set initial checked state
        if (applicable === 'yes') {
            applicableYes.checked = true;
        } else {
            applicableNo.checked = true;
            // If starting with "Not applicable", remove required from hidden fields immediately
            const requiredFields = detailsDiv.querySelectorAll('[required]');
            requiredFields.forEach(field => {
                field.removeAttribute('required');
                field.dataset.wasRequired = 'true';
            });
        }
        
        // Initial update
        updateDetailsVisibility();
    }
    
    // Add equipment button
    const addBtn = document.getElementById('add-energy-equipment-btn');
    if (addBtn) {
        addBtn.addEventListener('click', function() {
            addEnergyEquipmentCard({});
            // Auto-save after adding equipment
            setTimeout(() => {
                updateEnergyEquipmentData();
                autoSaveDraft();
            }, 100);
        });
    }
    
    // Update JSON on any change
    setupEnergyEquipmentListeners();
}

function addEnergyEquipmentCard(data) {
    const equipmentId = data.equipment_id || `energy_${++energyEquipmentCounter}_${Date.now()}`;
    const template = document.getElementById('energy-equipment-template');
    if (!template) return;
    
    let html = template.innerHTML;
    
    // Replace template variables
    html = html.replace(/\{\{EQUIPMENT_ID\}\}/g, equipmentId);
    html = html.replace(/\{\{TYPE_SOLAR\}\}/g, (data.type === 'solar_pv' ? 'selected' : ''));
    html = html.replace(/\{\{TYPE_BATTERY\}\}/g, (data.type === 'battery' ? 'selected' : ''));
    html = html.replace(/\{\{TYPE_HEAT_PUMP\}\}/g, (data.type === 'heat_pump' ? 'selected' : ''));
    html = html.replace(/\{\{TYPE_EV_CHARGER\}\}/g, (data.type === 'ev_charger' ? 'selected' : ''));
    html = html.replace(/\{\{TYPE_BOILER\}\}/g, (data.type === 'boiler' ? 'selected' : ''));
    html = html.replace(/\{\{TYPE_AC\}\}/g, (data.type === 'ac' ? 'selected' : ''));
    html = html.replace(/\{\{TYPE_WATER_HEATER\}\}/g, (data.type === 'water_heater' ? 'selected' : ''));
    html = html.replace(/\{\{TYPE_OTHER\}\}/g, (data.type === 'other' ? 'selected' : ''));
    html = html.replace(/\{\{OTHER_TYPE\}\}/g, (data.other_type || ''));
    html = html.replace(/\{\{INSTALLED_YEAR\}\}/g, (data.installed_year || ''));
    html = html.replace(/\{\{MODEL_CAPACITY\}\}/g, (data.model_capacity || ''));
    html = html.replace(/\{\{INSTALLER\}\}/g, (data.installer || ''));
    html = html.replace(/\{\{OWNERSHIP_OWNED\}\}/g, (data.ownership === 'owned' ? 'checked' : ''));
    html = html.replace(/\{\{OWNERSHIP_FINANCED\}\}/g, (data.ownership === 'financed' ? 'checked' : ''));
    html = html.replace(/\{\{OWNERSHIP_LEASE\}\}/g, (data.ownership === 'lease_ppa' ? 'checked' : ''));
    html = html.replace(/\{\{MONITORING_CHECKED\}\}/g, (data.monitoring_transfer ? 'checked' : ''));
    html = html.replace(/\{\{MEMO\}\}/g, (data.memo || ''));
    
    const container = document.getElementById('energy-equipment-list');
    if (container) {
        const div = document.createElement('div');
        div.innerHTML = html;
        container.appendChild(div.firstElementChild);
        
        // Setup event listeners for this card
        setupEnergyEquipmentCardListeners(equipmentId);
        
        // Show/hide other type input
        const typeSelect = div.querySelector('.equipment-type-select');
        const otherInput = div.querySelector('.equipment-other-type-input');
        if (typeSelect && otherInput) {
            if (typeSelect.value === 'other') {
                otherInput.style.display = 'block';
                otherInput.setAttribute('required', 'required');
            } else {
                otherInput.style.display = 'none';
                otherInput.removeAttribute('required');
            }
            typeSelect.addEventListener('change', function() {
                if (this.value === 'other') {
                    otherInput.style.display = 'block';
                    otherInput.setAttribute('required', 'required');
                } else {
                    otherInput.style.display = 'none';
                    otherInput.removeAttribute('required');
                }
                updateEnergyEquipmentData();
            });
        }
    }
    
    // Add to data array if new
    if (!data.equipment_id) {
        const newItem = {
            equipment_id: equipmentId,
            type: '',
            installed_year: '',
            model_capacity: '',
            ownership: 'owned',
            monitoring_transfer: false
        };
        energyEquipmentData.push(newItem);
    }
    
    updateEnergyEquipmentData();
}

function setupEnergyEquipmentCardListeners(equipmentId) {
    const card = document.querySelector(`[data-equipment-id="${equipmentId}"]`);
    if (!card) return;
    
    // Remove button
    const removeBtn = card.querySelector('.btn-remove-energy-equipment');
    if (removeBtn) {
        removeBtn.addEventListener('click', function() {
            if (confirm('Remove this equipment?')) {
                energyEquipmentData = energyEquipmentData.filter(e => e.equipment_id !== equipmentId);
                card.remove();
                updateEnergyEquipmentData();
                updateEnergyEquipmentBadges();
                // Auto-save after removal
                autoSaveDraft();
            }
        });
    }
    
    // All input listeners
    const inputs = card.querySelectorAll('input, select, textarea');
    inputs.forEach(input => {
        input.addEventListener('change', updateEnergyEquipmentData);
        input.addEventListener('input', updateEnergyEquipmentData);
    });
}

function setupEnergyEquipmentListeners() {
    // This will be called for dynamically added cards
    document.addEventListener('change', function(e) {
        if (e.target.closest('.energy-equipment-card')) {
            updateEnergyEquipmentData();
        }
    });
    
    document.addEventListener('input', function(e) {
        if (e.target.closest('.energy-equipment-card')) {
            updateEnergyEquipmentData();
        }
    });
}

function updateEnergyEquipmentData() {
    const cards = document.querySelectorAll('.energy-equipment-card');
    energyEquipmentData = [];
    
    cards.forEach(card => {
        const equipmentId = card.dataset.equipmentId;
        const typeSelect = card.querySelector('.equipment-type-select');
        const otherInput = card.querySelector('.equipment-other-type-input');
        const installedYear = card.querySelector('.equipment-installed-year');
        const modelCapacity = card.querySelector('.equipment-model-capacity');
        const installer = card.querySelector('.equipment-installer');
        const ownershipRadios = card.querySelectorAll(`input[name="ownership_${equipmentId}"]`);
        const monitoringCheckbox = card.querySelector('.monitoring-transfer-checkbox');
        const memo = card.querySelector('.equipment-memo');
        
        const item = {
            equipment_id: equipmentId,
            type: typeSelect ? typeSelect.value : '',
            other_type: (typeSelect && typeSelect.value === 'other' && otherInput) ? otherInput.value : '',
            installed_year: installedYear ? installedYear.value : '',
            model_capacity: modelCapacity ? modelCapacity.value : '',
            installer: installer ? installer.value : '',
            ownership: Array.from(ownershipRadios).find(r => r.checked)?.value || 'owned',
            monitoring_transfer: monitoringCheckbox ? monitoringCheckbox.checked : false,
            memo: memo ? memo.value : ''
        };
        
        energyEquipmentData.push(item);
    });
    
    // Get applicable status
    const applicableYes = document.getElementById('energy_yes');
    const applicable = (applicableYes && applicableYes.checked) ? 'yes' : 'no';
    
    // Update hidden input with new format (object with applicable and equipment array)
    const energyJson = document.getElementById('energy_equipment_json');
    if (energyJson) {
        const data = {
            applicable: applicable,
            equipment: energyEquipmentData
        };
        energyJson.value = JSON.stringify(data);
    }
    
    updateEnergyEquipmentBadges();
    
    // Auto-save on data change
    autoSaveDraft();
}

function updateEnergyEquipmentBadges() {
    const badgesContainer = document.getElementById('energy-equipment-badges');
    if (!badgesContainer) return;
    
    badgesContainer.innerHTML = '';
    
    if (energyEquipmentData.length === 0) {
        badgesContainer.style.display = 'none';
        return;
    }
    
    badgesContainer.style.display = 'flex';
    
    energyEquipmentData.forEach(item => {
        if (!item.type || !item.model_capacity || !item.installed_year) return;
        
        const typeLabels = {
            'solar_pv': 'Solar',
            'battery': 'Battery',
            'heat_pump': 'Heat Pump',
            'ev_charger': 'EV Charger',
            'boiler': 'Boiler',
            'ac': 'AC',
            'water_heater': 'Water Heater',
            'other': item.other_type || 'Other'
        };
        
        const ownershipLabels = {
            'owned': 'Owned',
            'financed': 'Financed',
            'lease_ppa': 'Lease/PPA'
        };
        
        const typeLabel = typeLabels[item.type] || 'Equipment';
        const ownershipLabel = ownershipLabels[item.ownership] || 'Owned';
        const badgeText = `${typeLabel} ${item.model_capacity} (${item.installed_year}, ${ownershipLabel})`;
        
        const badge = document.createElement('div');
        badge.style.cssText = 'padding: 6px 12px; background: #eff6ff; border: 1px solid #3b82f6; border-radius: 6px; font-size: 13px; color: #1e40af; font-weight: 500; cursor: pointer;';
        badge.textContent = badgeText;
        badge.addEventListener('click', function() {
            const card = document.querySelector(`[data-equipment-id="${item.equipment_id}"]`);
            if (card) {
                card.scrollIntoView({ behavior: 'smooth', block: 'center' });
                card.style.boxShadow = '0 0 0 3px rgba(59, 130, 246, 0.3)';
                setTimeout(() => {
                    card.style.boxShadow = '';
                }, 2000);
            }
        });
        
        badgesContainer.appendChild(badge);
    });
}

/**
 * Condo Energy Equipment 초기화
 */
function initializeCondoEnergyEquipment() {
    const condoEnergySection = document.getElementById('condo-energy-section');
    if (!condoEnergySection) {
        // Not a condo, skip
        return;
    }
    
    // Function to update required attributes based on visibility (defined at function scope)
    const updateRequiredAttributes = () => {
        const applicableYes = document.getElementById('condo_energy_yes');
        const detailsDiv = document.getElementById('condo-energy-details');
        const evRequiredFields = condoEnergySection.querySelectorAll('.condo-ev-required');
        const hpRequiredFields = condoEnergySection.querySelectorAll('.condo-hp-required');
        
        const isDetailsVisible = detailsDiv && detailsDiv.style.display !== 'none' && applicableYes && applicableYes.checked;
        
        // EV Charger fields
        const evCheckbox = document.getElementById('condo_equip_ev_charger');
        const evDetailsDiv = document.getElementById('condo-ev-charger-details');
        const isEvVisible = isDetailsVisible && evCheckbox && evCheckbox.checked && evDetailsDiv && evDetailsDiv.style.display !== 'none';
        
        evRequiredFields.forEach(field => {
            if (isEvVisible) {
                field.setAttribute('required', 'required');
            } else {
                field.removeAttribute('required');
            }
        });
        
        // Heat Pump fields
        const hpCheckbox = document.getElementById('condo_equip_heat_pump');
        const hpDetailsDiv = document.getElementById('condo-heat-pump-details');
        const isHpVisible = isDetailsVisible && hpCheckbox && hpCheckbox.checked && hpDetailsDiv && hpDetailsDiv.style.display !== 'none';
        
        hpRequiredFields.forEach(field => {
            if (isHpVisible) {
                field.setAttribute('required', 'required');
            } else {
                field.removeAttribute('required');
            }
        });
    };
    
    // Toggle: This applies to my unit / Not applicable
    const applicableYes = document.getElementById('condo_energy_yes');
    const applicableNo = document.getElementById('condo_energy_no');
    const detailsDiv = document.getElementById('condo-energy-details');
    
    if (applicableYes && applicableNo && detailsDiv) {
        // Set initial state
        const updateDetailsVisibility = () => {
            detailsDiv.style.display = applicableYes.checked ? 'block' : 'none';
            updateRequiredAttributes();
            updateCondoEnergyEquipmentData();
        };
        
        applicableYes.addEventListener('change', updateDetailsVisibility);
        applicableNo.addEventListener('change', updateDetailsVisibility);
        
        // Initial update
        updateDetailsVisibility();
    }
    
    // Equipment type checkboxes - show/hide details
    const equipmentCheckboxes = {
        'condo_equip_ev_charger': 'condo-ev-charger-details',
        'condo_equip_heat_pump': 'condo-heat-pump-details'
    };
    
    Object.keys(equipmentCheckboxes).forEach(checkboxId => {
        const checkbox = document.getElementById(checkboxId);
        const detailsDiv = document.getElementById(equipmentCheckboxes[checkboxId]);
        
        if (checkbox && detailsDiv) {
            // Set initial state
            detailsDiv.style.display = checkbox.checked ? 'block' : 'none';
            
            // Add event listener
            checkbox.addEventListener('change', function() {
                detailsDiv.style.display = this.checked ? 'block' : 'none';
                updateRequiredAttributes();
                updateCondoEnergyEquipmentData();
            });
        }
    });
    
    // Permit/Approval radio buttons - show/hide upload fields
    const permitRadios = {
        'condo_ev_permit_yes': 'condo-ev-permit-upload',
        'condo_hp_permit_yes': 'condo-hp-permit-upload'
    };
    
    Object.keys(permitRadios).forEach(radioId => {
        const radio = document.getElementById(radioId);
        const uploadDiv = document.getElementById(permitRadios[radioId]);
        
        if (radio && uploadDiv) {
            const updateUploadVisibility = () => {
                uploadDiv.style.display = radio.checked ? 'block' : 'none';
                updateCondoEnergyEquipmentData();
            };
            
            radio.addEventListener('change', updateUploadVisibility);
            
            // Also listen to the "no" radio
            const noRadio = document.querySelector(`input[name="${radio.name}"][value="no"]`);
            if (noRadio) {
                noRadio.addEventListener('change', updateUploadVisibility);
            }
        }
    });
    
    // Update data on any input change
    const condoEnergyInputs = condoEnergySection.querySelectorAll('input, select, textarea');
    condoEnergyInputs.forEach(input => {
        input.addEventListener('change', function() {
            updateRequiredAttributes();
            updateCondoEnergyEquipmentData();
        });
        input.addEventListener('input', updateCondoEnergyEquipmentData);
    });
    
    // Initial data update
    updateRequiredAttributes();
    updateCondoEnergyEquipmentData();
}

/**
 * Update Condo Energy Equipment Data
 */
function updateCondoEnergyEquipmentData() {
    const condoEnergySection = document.getElementById('condo-energy-section');
    if (!condoEnergySection) return;
    
    const applicableYes = document.getElementById('condo_energy_yes');
    const applicable = applicableYes && applicableYes.checked ? 'yes' : 'no';
    
    const data = {
        applicable: applicable
    };
    
    if (applicable === 'yes') {
        // Get equipment types
        const equipmentCheckboxes = condoEnergySection.querySelectorAll('input[name="condo_equipment[]"]:checked');
        data.equipment_types = Array.from(equipmentCheckboxes).map(cb => cb.value);
        
        // EV Charger details
        if (data.equipment_types.includes('ev_charger')) {
            const evStallType = condoEnergySection.querySelector('select[name="condo_ev_stall_type"]');
            const evStallId = condoEnergySection.querySelector('input[name="condo_ev_stall_id"]');
            const evOwnership = condoEnergySection.querySelector('select[name="condo_ev_ownership"]');
            const evMetering = condoEnergySection.querySelector('select[name="condo_ev_metering"]');
            const evPermitYes = document.getElementById('condo_ev_permit_yes');
            
            if (evStallType) data.ev_stall_type = evStallType.value;
            if (evStallId) data.ev_stall_id = evStallId.value;
            if (evOwnership) data.ev_ownership = evOwnership.value;
            if (evMetering) data.ev_metering = evMetering.value;
            if (evPermitYes) data.ev_permit = evPermitYes.checked ? 'yes' : 'no';
            
            // Note: File uploads are handled separately in form submission
            const evPermitFile = condoEnergySection.querySelector('input[name="condo_ev_permit_file"]');
            if (evPermitFile && evPermitFile.files.length > 0) {
                data.ev_permit_file_uploaded = true;
            }
        }
        
        // Heat Pump details
        if (data.equipment_types.includes('heat_pump')) {
            const hpInstalledYear = condoEnergySection.querySelector('input[name="condo_hp_installed_year"]');
            const hpBylawYes = document.getElementById('condo_hp_bylaw_yes');
            const hpCapacity = condoEnergySection.querySelector('input[name="condo_hp_capacity"]');
            const hpPermitYes = document.getElementById('condo_hp_permit_yes');
            
            if (hpInstalledYear) data.hp_installed_year = hpInstalledYear.value;
            if (hpBylawYes) data.hp_bylaw = hpBylawYes.checked ? 'yes' : 'no';
            if (hpCapacity) data.hp_capacity = hpCapacity.value;
            if (hpPermitYes) data.hp_permit = hpPermitYes.checked ? 'yes' : 'no';
            
            // Note: File uploads are handled separately in form submission
            const hpPermitFile = condoEnergySection.querySelector('input[name="condo_hp_permit_file"]');
            if (hpPermitFile && hpPermitFile.files.length > 0) {
                data.hp_permit_file_uploaded = true;
            }
        }
        
        // Common fields
        const warrantyExpiry = condoEnergySection.querySelector('input[name="condo_warranty_expiry"]');
        const notesBuyers = condoEnergySection.querySelector('textarea[name="condo_notes_buyers"]');
        
        if (warrantyExpiry) data.warranty_expiry = warrantyExpiry.value;
        if (notesBuyers) data.notes_buyers = notesBuyers.value;
    }
    
    // Update hidden input
    const condoEnergyJson = document.getElementById('condo_energy_equipment_json');
    if (condoEnergyJson) {
        condoEnergyJson.value = JSON.stringify(data);
    }
}

/**
 * Renovations toggle 초기화
 */
function initializeRenovations() {
    const renovationCheckboxes = {
        'renovation_kitchen': {
            details: 'kitchen_details',
            yearField: 'kitchen_year',
            notesField: 'kitchen_notes'
        },
        'renovation_bathroom': {
            details: 'bathroom_details',
            yearField: 'bathroom_year',
            notesField: 'bathroom_notes'
        },
        'renovation_flooring': {
            details: 'flooring_details',
            yearField: 'flooring_year',
            notesField: 'flooring_notes'
        },
        'renovation_windows': {
            details: 'windows_details',
            yearField: 'windows_year',
            notesField: 'windows_notes'
        },
        'renovation_roof': {
            details: 'roof_details',
            yearField: 'roof_year',
            notesField: 'roof_notes'
        },
        'renovation_siding': {
            details: 'siding_details',
            yearField: 'siding_year',
            notesField: 'siding_notes'
        }
    };
    
    Object.keys(renovationCheckboxes).forEach(function(checkboxId) {
        const checkbox = document.getElementById(checkboxId);
        const config = renovationCheckboxes[checkboxId];
        const detailsDiv = document.getElementById(config.details);
        const yearField = document.querySelector(`[name="${config.yearField}"]`);
        const notesField = document.querySelector(`[name="${config.notesField}"]`);
        
        // Function to update required attributes
        function updateRequiredFields() {
            if (checkbox && detailsDiv) {
                const isChecked = checkbox.checked;
                
                // Show/hide details
                detailsDiv.style.display = isChecked ? 'block' : 'none';
                
                // Set required attributes
                if (yearField) {
                    if (isChecked) {
                        yearField.setAttribute('required', 'required');
                    } else {
                        yearField.removeAttribute('required');
                        yearField.value = ''; // Clear value when unchecked
                    }
                }
                
                if (notesField) {
                    if (isChecked) {
                        notesField.setAttribute('required', 'required');
                    } else {
                        notesField.removeAttribute('required');
                        notesField.value = ''; // Clear value when unchecked
                    }
                }
            }
        }
        
        if (checkbox && detailsDiv) {
            // Set initial state
            updateRequiredFields();
            
            // Add event listener for toggle
            checkbox.addEventListener('change', function() {
                updateRequiredFields();
                // Auto-save when checkbox state changes
                autoSaveDraft();
            });
        }
    });
    
    // Add autosave for all renovation input fields
    const renovationFields = [
        'kitchen_year', 'kitchen_changes', 'kitchen_notes',
        'bathroom_year', 'bathroom_notes',
        'flooring_year', 'flooring_material', 'flooring_notes',
        'windows_year', 'windows_glass', 'windows_notes',
        'roof_year', 'roof_notes',
        'siding_year', 'siding_notes'
    ];
    
    renovationFields.forEach(function(fieldName) {
        const field = document.querySelector(`[name="${fieldName}"]`);
        if (field) {
            field.addEventListener('input', function() {
                autoSaveDraft();
            });
            field.addEventListener('change', function() {
                autoSaveDraft();
            });
        }
    });
    
    console.log('✅ Renovations autosave initialized');
}

/**
 * Highlights 초기화
 */
function initializeHighlights() {
    const checkboxes = document.querySelectorAll('input[name="highlights[]"]');
    const counter = document.getElementById('highlightsCount');
    
    function updateCounter() {
        const checked = document.querySelectorAll('input[name="highlights[]"]:checked').length;
        if (counter) {
            counter.textContent = 'Selected: ' + checked + '/' + MAX_HIGHLIGHTS;
        }
        
        if (checked >= MAX_HIGHLIGHTS) {
            checkboxes.forEach(function(cb) {
                if (!cb.checked) {
                    cb.disabled = true;
                }
            });
    } else {
            checkboxes.forEach(function(cb) {
                cb.disabled = false;
            });
        }
    }
    
    checkboxes.forEach(function(cb) {
        cb.addEventListener('change', updateCounter);
    });
    
    updateCounter();
}

/**
 * 글자 수 카운터
 */
function initializeCounters() {
    // Title (Property Title)
    const titleInput = document.querySelector('input[name="title"]');
    const titleCounter = document.getElementById('titleCount');
    
    if (titleInput && titleCounter) {
        titleInput.addEventListener('input', function() {
            const length = titleInput.value.length;
            titleCounter.textContent = length + '/100';
        });
        // Set initial value
        const initialLength = titleInput.value.length;
        titleCounter.textContent = initialLength + '/100';
        console.log('📝 Title counter initialized:', initialLength + '/100');
    }
    
    // Description
    const descInput = document.querySelector('textarea[name="description"]');
    const descCounter = document.getElementById('descriptionCount');
    
    if (descInput && descCounter) {
        descInput.addEventListener('input', function() {
            const length = descInput.value.length;
            descCounter.textContent = length + '/500';
            // Auto-save on description change
            autoSaveDraft();
        });
        // Set initial value
        const initialLength = descInput.value.length;
        descCounter.textContent = initialLength + '/500';
        console.log('📝 Description counter initialized:', initialLength + '/500');
    }
    
    // Add autosave for title and other form fields
    if (titleInput) {
        titleInput.addEventListener('change', () => {
            autoSaveDraft();
        });
    }
    
    // Add autosave for other form fields (excluding file inputs and energy equipment)
    const form = document.getElementById('step2Form');
    if (form) {
        const formFields = form.querySelectorAll('input[type="text"], input[type="number"], textarea, select');
        formFields.forEach(field => {
            // Skip file inputs and energy equipment fields (handled separately)
            if (field.type === 'file' || field.closest('.energy-equipment-card') || field.id === 'energy_equipment_json' || field.id === 'condo_energy_equipment_json' || field.name === 'description' || field.name === 'title') {
                return;
            }
            
            field.addEventListener('change', () => {
                autoSaveDraft();
            });
        });
    }
}

/**
 * Remove required attribute from hidden fields to prevent validation errors
 */
function removeRequiredFromHiddenFields() {
    const form = document.getElementById('step2Form');
    if (!form) return;
    
    // Find all required fields
    const requiredFields = form.querySelectorAll('[required]');
    
    requiredFields.forEach(field => {
        // Check if field is inside a hidden container
        const parent = field.closest('[style*="display: none"], [style*="display:none"]');
        const computedStyle = window.getComputedStyle(field);
        const isHidden = computedStyle.display === 'none' || 
                        computedStyle.visibility === 'hidden' ||
                        field.offsetParent === null;
        
        // Check if field is inside energy-equipment-details when "Not applicable" is selected
        const energyDetailsDiv = document.getElementById('energy-equipment-details');
        const energyNo = document.getElementById('energy_no');
        const isInHiddenEnergySection = energyDetailsDiv && 
                                       energyNo && 
                                       energyNo.checked && 
                                       energyDetailsDiv.contains(field);
        
        // Check if field is inside condo-energy-details when "Not applicable" is selected
        const condoDetailsDiv = document.getElementById('condo-energy-details');
        const condoNo = document.getElementById('condo_energy_no');
        const isInHiddenCondoSection = condoDetailsDiv && 
                                      condoNo && 
                                      condoNo.checked && 
                                      condoDetailsDiv.contains(field);
        
        // Remove required if field is hidden
        if (parent || isHidden || isInHiddenEnergySection || isInHiddenCondoSection) {
            field.removeAttribute('required');
            field.dataset.wasRequired = 'true'; // Store flag to restore later if needed
        }
    });
}

/**
 * Form submission
 */
async function handleSubmit(e) {
    e.preventDefault();
    console.log('Form submission started');
    
    // Remove required from hidden fields before validation
    removeRequiredFromHiddenFields();
    
    // Count ALL photos in the preview grid (most accurate)
    const totalPhotos = document.querySelectorAll('.image-preview-item').length;
    const existingPhotos = document.querySelectorAll('.image-preview-item:not(.new-photo)').length;
    const newPhotos = document.querySelectorAll('.image-preview-item.new-photo').length;
    
    console.log('📊 Photo Count:');
    console.log('  - Existing (DB):', existingPhotos);
    console.log('  - New (Selected):', newPhotos);
    console.log('  - Total:', totalPhotos);
    console.log('  - MIN_PHOTOS required:', MIN_PHOTOS);
    
    // Strict validation: Must have at least MIN_PHOTOS
    if (totalPhotos < MIN_PHOTOS) {
        alert(`At least ${MIN_PHOTOS} photos are required.\nCurrent: ${totalPhotos} photos\n\nPlease add ${MIN_PHOTOS - totalPhotos} more photo(s).`);
        console.error('❌ Validation failed: Not enough photos');
        return false; // Explicitly return false to prevent form submission
    }
    
    console.log('✅ Photo validation passed');
    
    // Validate Energy Equipment: If "This applies to my unit" is selected, at least one equipment must be added
    const energyYes = document.getElementById('energy_yes');
    const condoEnergyYes = document.getElementById('condo_energy_yes');
    
    if (energyYes && energyYes.checked) {
        // Check if at least one equipment is added
        const energyCards = document.querySelectorAll('.energy-equipment-card');
        if (energyCards.length === 0) {
            alert('Please add at least one energy equipment item.\n\nIf this does not apply to your unit, please select "Not applicable" instead.');
            console.error('❌ Validation failed: No energy equipment added');
            
            // Scroll to energy equipment section
            const energySection = document.getElementById('energy-equipment-details');
            if (energySection) {
                energySection.scrollIntoView({ behavior: 'smooth', block: 'center' });
                // Highlight the section
                energySection.style.boxShadow = '0 0 0 3px rgba(239, 68, 68, 0.3)';
                setTimeout(() => {
                    energySection.style.boxShadow = '';
                }, 3000);
            }
            
            return false;
        }
        
        // Check if at least one equipment has required fields filled
        let hasValidEquipment = false;
        energyCards.forEach(card => {
            const typeSelect = card.querySelector('.equipment-type-select');
            const modelCapacity = card.querySelector('.equipment-model-capacity');
            const installedYear = card.querySelector('.equipment-installed-year');
            
            if (typeSelect && typeSelect.value && 
                modelCapacity && modelCapacity.value.trim() && 
                installedYear && installedYear.value.trim()) {
                hasValidEquipment = true;
            }
        });
        
        if (!hasValidEquipment) {
            alert('Please complete at least one energy equipment item with:\n- Equipment Type\n- Model/Capacity\n- Installed Year\n\nOr select "Not applicable" if this does not apply to your unit.');
            console.error('❌ Validation failed: No valid energy equipment');
            
            // Scroll to energy equipment section
            const energySection = document.getElementById('energy-equipment-details');
            if (energySection) {
                energySection.scrollIntoView({ behavior: 'smooth', block: 'center' });
                energySection.style.boxShadow = '0 0 0 3px rgba(239, 68, 68, 0.3)';
                setTimeout(() => {
                    energySection.style.boxShadow = '';
                }, 3000);
            }
            
            return false;
        }
    }
    
    // Validate Condo Energy Equipment: If "This applies to my unit" is selected, at least one equipment type must be selected
    if (condoEnergyYes && condoEnergyYes.checked) {
        const condoEnergySection = document.getElementById('condo-energy-section');
        if (condoEnergySection) {
            const equipmentCheckboxes = condoEnergySection.querySelectorAll('input[name="condo_equipment[]"]:checked');
            if (equipmentCheckboxes.length === 0) {
                alert('Please select at least one energy equipment type (EV Charger or Heat Pump).\n\nIf this does not apply to your unit, please select "Not applicable" instead.');
                console.error('❌ Validation failed: No condo energy equipment selected');
                
                // Scroll to condo energy section
                const condoDetailsDiv = document.getElementById('condo-energy-details');
                if (condoDetailsDiv) {
                    condoDetailsDiv.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    condoDetailsDiv.style.boxShadow = '0 0 0 3px rgba(239, 68, 68, 0.3)';
                    setTimeout(() => {
                        condoDetailsDiv.style.boxShadow = '';
                    }, 3000);
                }
                
                return false;
            }
        }
    }
    
    console.log('✅ Energy equipment validation passed');
    
    const nextBtn = document.getElementById('nextBtn');
    const originalText = nextBtn.textContent;
    nextBtn.textContent = 'Uploading...';
    nextBtn.disabled = true;
    
    try {
        const formData = new FormData(e.target);
        formData.append('is_draft', '0');
        
        // Add energy equipment JSON (regular or condo)
        const energyJson = document.getElementById('energy_equipment_json');
        const condoEnergyJson = document.getElementById('condo_energy_equipment_json');
        
        if (condoEnergyJson && condoEnergyJson.value) {
            // Update condo energy data before submission
            updateCondoEnergyEquipmentData();
            formData.append('condo_energy_equipment_json', condoEnergyJson.value);
        } else if (energyJson && energyJson.value) {
            formData.append('energy_equipment_json', energyJson.value);
        }
        
        // Add new photos to formData
        console.log('📤 Adding new photos to upload:');
        console.log('  - selectedFiles array length:', selectedFiles.length);
        console.log('  - DOM new photos count:', newPhotos);
        
        if (selectedFiles.length !== newPhotos) {
            console.warn('⚠️ WARNING: selectedFiles array and DOM .new-photo count mismatch!');
            console.warn('  This might cause upload issues.');
        }
        
        selectedFiles.forEach(function(file, index) {
            console.log(`  ${index + 1}. ${file.name} (${(file.size / 1024).toFixed(1)}KB)`);
            formData.append('new_photos[]', file);
        });
        
        const response = await fetch('/seller_panel/listing/api/save_step2.php', {
            method: 'POST',
            body: formData
        });
        
        console.log('📡 Response status:', response.status);
        console.log('📡 Response ok:', response.ok);
        
        // Read response as text first for debugging
        const responseText = await response.text();
        console.log('📄 Raw response:', responseText);
        
        let result;
        try {
            result = JSON.parse(responseText);
            console.log('✅ Parsed result:', result);
        } catch (parseError) {
            console.error('❌ JSON Parse Error:', parseError);
            console.error('Response was:', responseText);
            alert('Server response error:\n' + responseText.substring(0, 500));
            nextBtn.textContent = originalText;
            nextBtn.disabled = false;
            return;
        }
        
        if (result.success) {
            console.log('✅ Save successful! Moving to Step 3');
            window.location.href = '/seller_panel/listing/step3.php';
        } else {
            console.error('❌ Save failed:', result.message);
            alert('Save failed: ' + result.message);
            nextBtn.textContent = originalText;
            nextBtn.disabled = false;
        }
    } catch (error) {
        console.error('Submit error:', error);
        alert('An error occurred while saving.');
        nextBtn.textContent = originalText;
        nextBtn.disabled = false;
    }
}

// Auto-save debounce timer
let autoSaveTimer = null;
const AUTO_SAVE_DELAY = 100; // 100ms delay for near-instant saving

/**
 * Auto-save draft (debounced)
 */
function autoSaveDraft() {
    // Clear existing timer
    if (autoSaveTimer) {
        clearTimeout(autoSaveTimer);
    }
    
    // Set new timer
    autoSaveTimer = setTimeout(() => {
        saveDraft(false);
    }, AUTO_SAVE_DELAY);
}

/**
 * Save draft
 */
async function saveDraft(redirect) {
    console.log('Starting draft save');
    
    const form = document.getElementById('step2Form');
    if (!form) {
        console.warn('Form not found, skipping save');
        return;
    }
    
    const formData = new FormData(form);
    formData.append('is_draft', '1');
    
    // Add energy equipment JSON (regular or condo)
    const energyJson = document.getElementById('energy_equipment_json');
    const condoEnergyJson = document.getElementById('condo_energy_equipment_json');
    
    if (condoEnergyJson && condoEnergyJson.value) {
        // Update condo energy data before submission
        if (typeof updateCondoEnergyEquipmentData === 'function') {
            updateCondoEnergyEquipmentData();
        }
        formData.append('condo_energy_equipment_json', condoEnergyJson.value);
    } else if (energyJson && energyJson.value) {
        formData.append('energy_equipment_json', energyJson.value);
    }
    
    // Note: We don't include selectedFiles in auto-save to avoid large payloads
    // Photos will be saved when user explicitly submits or clicks "Save & Exit"
    
    try {
        const response = await fetch('/seller_panel/listing/api/save_step2.php', {
            method: 'POST',
            body: formData
        });
        
        const result = await response.json();
        
        if (result.success) {
            if (redirect) {
            window.location.href = '/seller_panel/my_lists.php';
            } else {
                console.log('✅ Draft auto-saved successfully');
            }
        } else {
            console.warn('Draft save warning:', result.message);
        }
    } catch (error) {
        console.error('Draft save error:', error);
    }
}

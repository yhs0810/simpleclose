/**
 * ListLeap - Step 1 JavaScript
 * Property Basics Form Logic
 */

document.addEventListener('DOMContentLoaded', () => {
    const form = document.getElementById('step1Form');
    const saveExitBtn = document.getElementById('saveExitBtn');
    const nextBtn = document.getElementById('nextBtn');
    
    if (!form) {
        console.error('step1Form not found!');
        return;
    }
    
    // Counter buttons
    initializeCounters();
    
    // Initialize address preview
    initializeAddressPreview();
    
    // Initialize address parser
    initializeAddressParser();
    
    // Form submission
    form.addEventListener('submit', handleFormSubmit);
    
    // Handle Next button click - ensure it works reliably
    if (nextBtn) {
        console.log('Next button found, setting up click handler');
        
        // Use capture phase to catch event early and prevent other handlers
        nextBtn.addEventListener('click', function(e) {
            console.log('Next button clicked - event captured');
            e.preventDefault();
            e.stopPropagation();
            e.stopImmediatePropagation();
            
            // Call submitFormManually directly (it has its own duplicate prevention)
            submitFormManually();
        }, true); // Capture phase - this will run before other handlers
    } else {
        console.error('Next button not found!');
    }
    
    // Flag to prevent duplicate submissions
    let isSubmitting = false;
    
    // Function to manually submit form
    function submitFormManually() {
        console.log('=== submitFormManually called ===');
        
        // Prevent duplicate submissions
        if (isSubmitting) {
            console.log('Form is already being submitted, ignoring duplicate call');
            return;
        }
        
        // Get form reference
        let formRef = document.getElementById('step1Form');
        if (!formRef) {
            console.error('Form not found!');
            alert('Form not found. Please refresh the page.');
            return;
        }
        
        console.log('Form found:', formRef.id);
        
        // Remove required from all hidden fields before validation (do this multiple times to be sure)
        // This prevents "An invalid form control is not focusable" errors
        function removeRequiredFromHiddenFields() {
            const allRequiredFields = formRef.querySelectorAll('input[required], select[required], textarea[required]');
            let removedCount = 0;
            
            allRequiredFields.forEach(field => {
                // Check if field or any parent is hidden
                let element = field;
                let isHidden = false;
                
                while (element && element !== document.body) {
                    const computedStyle = window.getComputedStyle(element);
                    if (element.style.display === 'none' || 
                        computedStyle.display === 'none' ||
                        computedStyle.visibility === 'hidden' ||
                        computedStyle.opacity === '0') {
                        isHidden = true;
                        break;
                    }
                    element = element.parentElement;
                }
                
                if (isHidden) {
                    field.removeAttribute('required');
                    removedCount++;
                    console.log('Removed required from hidden field:', field.name || field.id);
                }
            });
            
            // Specifically handle 'area' field for manufactured/mobile homes
            const areaField = document.getElementById('area');
            const interiorAreaSection = document.getElementById('interior-area-section');
            if (areaField && interiorAreaSection) {
                const areaSectionStyle = window.getComputedStyle(interiorAreaSection);
                if (interiorAreaSection.style.display === 'none' || areaSectionStyle.display === 'none') {
                    areaField.removeAttribute('required');
                    console.log('Removed required from area field (section is hidden)');
                }
            }
            
            return removedCount;
        }
        
        // Remove required from hidden fields multiple times to catch all cases
        let totalRemoved = 0;
        for (let i = 0; i < 5; i++) {
            const removed = removeRequiredFromHiddenFields();
            totalRemoved += removed;
            if (removed === 0) break; // No more to remove
        }
        
        if (totalRemoved > 0) {
            console.log(`Removed required from ${totalRemoved} hidden field(s) total`);
        }
        
        // First, trigger validation
        console.log('Checking form validity...');
        const isValid = formRef.checkValidity();
        console.log('Form validity:', isValid);
        
        if (!isValid) {
            console.log('Form validation failed');
            
            // Find all invalid fields and remove required from hidden ones
            const invalidFields = formRef.querySelectorAll(':invalid');
            let hasVisibleInvalid = false;
            let firstVisibleInvalid = null;
            
            invalidFields.forEach(field => {
                // Check if field is hidden
                let element = field;
                let isHidden = false;
                
                while (element && element !== document.body) {
                    const computedStyle = window.getComputedStyle(element);
                    if (element.style.display === 'none' || 
                        computedStyle.display === 'none' ||
                        computedStyle.visibility === 'hidden') {
                        isHidden = true;
                        break;
                    }
                    element = element.parentElement;
                }
                
                if (isHidden) {
                    // Remove required from hidden invalid field
                    field.removeAttribute('required');
                    console.log('Removed required from hidden invalid field:', field.name || field.id);
                } else {
                    // Track first visible invalid field
                    if (!hasVisibleInvalid) {
                        hasVisibleInvalid = true;
                        firstVisibleInvalid = field;
                    }
                }
            });
            
            // Re-check validity after removing required from hidden fields
            const isValidAfterCleanup = formRef.checkValidity();
            
            if (isValidAfterCleanup) {
                console.log('Form is now valid after removing required from hidden fields');
                // Continue with submission
            } else if (firstVisibleInvalid) {
                console.log('First visible invalid field:', firstVisibleInvalid.name || firstVisibleInvalid.id);
                
                // Get field label for better error message
                const fieldName = firstVisibleInvalid.name || firstVisibleInvalid.id;
                const fieldLabel = getFieldLabel(fieldName) || fieldName;
                
                // Show custom alert with field name
                alert(`Please fill in the required field: ${fieldLabel}\n\nThe page will scroll to this field.`);
                
                firstVisibleInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
                setTimeout(() => {
                    try {
                        firstVisibleInvalid.focus();
                        formRef.reportValidity();
                    } catch (e) {
                        console.warn('Could not focus invalid field:', e);
                        // Just show validation message without focusing
                        try {
                            formRef.reportValidity();
                        } catch (e2) {
                            console.error('Could not report validity:', e2);
                        }
                    }
                }, 300);
                return;
            } else {
                // All invalid fields are hidden - remove required from ALL hidden required fields
                console.warn('Form validation failed but no visible invalid field found');
                console.log('Removing required from all hidden required fields...');
                
                const allRequiredFields = formRef.querySelectorAll('input[required], select[required], textarea[required]');
                let removedCount = 0;
                
                allRequiredFields.forEach(field => {
                    let element = field;
                    let isHidden = false;
                    
                    while (element && element !== document.body) {
                        const computedStyle = window.getComputedStyle(element);
                        if (element.style.display === 'none' || 
                            computedStyle.display === 'none' ||
                            computedStyle.visibility === 'hidden') {
                            isHidden = true;
                            break;
                        }
                        element = element.parentElement;
                    }
                    
                    if (isHidden) {
                        field.removeAttribute('required');
                        removedCount++;
                        console.log('Removed required from hidden field:', field.name || field.id);
                    }
                });
                
                console.log(`Removed required from ${removedCount} hidden field(s)`);
                
                // Final validation check
                const finalValidity = formRef.checkValidity();
                if (finalValidity) {
                    console.log('Form is now valid after removing all hidden required fields');
                    // Continue with submission
                } else {
                    // Still invalid but all fields are hidden - proceed anyway
                    console.warn('Form still invalid but all invalid fields are hidden. Proceeding with submission...');
                    // Continue with submission - we'll let the server handle validation
                }
            }
        }
        
        // Set submitting flag
        isSubmitting = true;
        console.log('Form validation passed, calling handleFormSubmit...');
        
        // Create submit event object
        const submitEvent = {
            preventDefault: function() {
                this.defaultPrevented = true;
            },
            target: formRef,
            currentTarget: formRef,
            type: 'submit',
            bubbles: true,
            cancelable: true,
            defaultPrevented: false,
            stopPropagation: function() {},
            stopImmediatePropagation: function() {}
        };
        
        // Call handleFormSubmit directly
        try {
            console.log('Calling handleFormSubmit...');
            const submitPromise = handleFormSubmit(submitEvent);
            
            // Handle promise if it returns one
            if (submitPromise && typeof submitPromise.then === 'function') {
                submitPromise.then(() => {
                    console.log('handleFormSubmit completed successfully');
                    // Reset flag after a delay (in case of redirect)
                    setTimeout(() => {
                        isSubmitting = false;
                    }, 3000);
                }).catch((error) => {
                    console.error('Error in handleFormSubmit promise:', error);
                    isSubmitting = false;
                });
            } else {
                // If not a promise, reset flag after a short delay
                setTimeout(() => {
                    isSubmitting = false;
                }, 1000);
            }
        } catch (error) {
            console.error('Error calling handleFormSubmit:', error);
            console.error('Error stack:', error.stack);
            isSubmitting = false;
            alert('An error occurred while submitting the form. Please try again.\n\nError: ' + error.message);
        }
    }
    
    // Make submitFormManually available globally for debugging
    window.submitFormManually = submitFormManually;
    window.form = form; // Also expose form for debugging
    
    // Save & Exit
    if (saveExitBtn) {
        saveExitBtn.addEventListener('click', () => {
            saveDraft(true);
        });
    }
    
    // Auto-save every 30 seconds
    setInterval(() => {
        saveDraft(false);
    }, 30000);
});

/**
 * Initialize counter controls for bedrooms/bathrooms
 */
function initializeCounters() {
    const counterBtns = document.querySelectorAll('.counter-btn');
    
    counterBtns.forEach(btn => {
        btn.addEventListener('click', (e) => {
            e.preventDefault();
            const action = btn.dataset.action;
            const targetId = btn.dataset.target;
            const input = document.getElementById(targetId);
            const currentValue = parseInt(input.value) || 0;
            const min = parseInt(input.min) || 0;
            const max = parseInt(input.max) || 99;
            
            if (action === 'increase' && currentValue < max) {
                input.value = currentValue + 1;
            } else if (action === 'decrease' && currentValue > min) {
                input.value = currentValue - 1;
            }
            
            // Trigger change event
            input.dispatchEvent(new Event('change'));
        });
    });
}

/**
 * Initialize Address Preview
 * Updates the address preview as user types
 */
function initializeAddressPreview() {
    const unitNumberInput = document.getElementById('unit_number');
    const houseNumberInput = document.getElementById('house_number');
    const streetNameInput = document.getElementById('street_name');
    const streetTypeInput = document.getElementById('street_type');
    const cityInput = document.getElementById('city');
    const stateSelect = document.getElementById('state');
    const postalCodeInput = document.getElementById('postal_code');
    const addressPreview = document.getElementById('addressPreview');
    const addressHidden = document.getElementById('address');
    const geocodeStatus = document.getElementById('geocodeStatus');
    
    let map = null;
    let marker = null;
    let geocodeTimeout = null;
    
    if (!houseNumberInput || !addressPreview) {
        console.warn('Address inputs or preview not found');
        return;
    }
    
    // Initialize map (hidden by default)
    const mapContainer = document.getElementById('mapContainer');
    const mapElement = document.getElementById('map');
    
    // Canadian postal code auto-formatting
    postalCodeInput.addEventListener('input', function(e) {
        let value = e.target.value.toUpperCase().replace(/\s/g, ''); // Remove spaces and uppercase
        
        // Only allow alphanumeric characters
        value = value.replace(/[^A-Z0-9]/g, '');
        
        // Limit to 6 characters
        if (value.length > 6) {
            value = value.substring(0, 6);
        }
        
        // Auto-format: A1A 1A1
        if (value.length > 3) {
            value = value.substring(0, 3) + ' ' + value.substring(3);
        }
        
        e.target.value = value;
        updatePreview();
    });
    
    // Validate Canadian postal code format on blur
    postalCodeInput.addEventListener('blur', function(e) {
        const value = e.target.value.trim();
        const canadianPostalCodePattern = /^[A-Z]\d[A-Z]\s?\d[A-Z]\d$/;
        
        if (value && !canadianPostalCodePattern.test(value)) {
            e.target.style.borderColor = '#e74c3c';
        } else {
            e.target.style.borderColor = '';
        }
    });
    
    // Geocode address and show on map (Mapbox Geocoding API - 구글 Places API와 유사)
    async function geocodeAddress(fullAddress) {
        if (!fullAddress || fullAddress === 'Enter address details above to see preview') {
            return;
        }
        
        geocodeStatus.textContent = 'Searching location...';
        geocodeStatus.style.color = '#3498db';
        
        const mapboxKey = window.MAPBOX_API_KEY || '';
        if (!mapboxKey) {
            console.warn('Mapbox API key not found. Please set MAPBOX_API_KEY in .env file.');
            geocodeStatus.textContent = 'API key not configured';
            geocodeStatus.style.color = '#e67e22';
            return;
        }
        
        try {
            // Mapbox Geocoding API (구글 Places API와 유사한 정확도)
            const url = `https://api.mapbox.com/geocoding/v5/mapbox.places/${encodeURIComponent(fullAddress)}.json?` +
                `access_token=${mapboxKey}&` +
                `country=CA&` +  // 캐나다만 검색
                `limit=1`;
            
            const response = await fetch(url);
            
            if (!response.ok) {
                throw new Error('Geocoding API request failed');
            }
            
            const data = await response.json();
            
            if (data.features && data.features.length > 0) {
                const location = data.features[0];
                const coordinates = location.center; // [longitude, latitude]
                const lat = parseFloat(coordinates[1]);
                const lon = parseFloat(coordinates[0]);
                
                // Update hidden fields
                document.getElementById('latitude').value = lat;
                document.getElementById('longitude').value = lon;
                
                // Show success status
                geocodeStatus.textContent = 'Location found!';
                geocodeStatus.style.color = '#27ae60';
                
                // Show map
                showLocationOnMap(lat, lon, fullAddress);
                
            } else {
                geocodeStatus.textContent = 'Location not found. Please verify the address.';
                geocodeStatus.style.color = '#e67e22';
                mapContainer.style.display = 'none';
            }
            
        } catch (error) {
            console.error('Geocoding error:', error);
            geocodeStatus.textContent = 'Unable to find location. Please check the address.';
            geocodeStatus.style.color = '#e74c3c';
            mapContainer.style.display = 'none';
        }
    }
    
    // Show location on map
    function showLocationOnMap(lat, lon, address) {
        // Show map container
        mapContainer.style.display = 'block';
        
        // Initialize map if not already done
        if (!map) {
            map = L.map('map').setView([lat, lon], 15);
            
            // Leaflet 기본 attribution prefix 제거 (MapTiler와 OpenStreetMap만 표시)
            map.attributionControl.setPrefix('');
            
            // MapTiler Streets 타일 레이어 (Google Maps 스타일)
            const maptilerKey = window.MAPTILER_API_KEY || '';
            if (maptilerKey) {
                L.tileLayer(`https://api.maptiler.com/maps/streets-v2/{z}/{x}/{y}.png?key=${maptilerKey}`, {
                    attribution: '© <a href="https://www.maptiler.com/copyright/" target="_blank">MapTiler</a> © <a href="https://www.openstreetmap.org/copyright" target="_blank">OpenStreetMap</a> contributors',
                    maxZoom: 22
                }).addTo(map);
            } else {
                // Fallback to OpenStreetMap if API key not set
            L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
                attribution: '© OpenStreetMap contributors',
                maxZoom: 19
            }).addTo(map);
            }
        } else {
            // Update map view and center on new location
            map.setView([lat, lon], 15);
        }
        
        // Remove existing marker
        if (marker) {
            map.removeLayer(marker);
        }
        
        // Add new marker
        marker = L.marker([lat, lon]).addTo(map);
        marker.bindPopup(`<b>Property Location</b><br>${address}`).openPopup();
        
        // Force map to resize properly and ensure it's visible
        setTimeout(() => {
            map.invalidateSize();
            // Ensure the map container is visible
            mapContainer.style.display = 'block';
        }, 100);
    }
    
    // Update address preview on any input change
    const updatePreview = () => {
        const unitNumber = unitNumberInput.value.trim();
        const houseNumber = houseNumberInput.value.trim();
        const streetName = streetNameInput.value.trim();
        const streetType = streetTypeInput.value.trim();
        const city = cityInput.value.trim();
        const state = stateSelect.value;
        const postalCode = postalCodeInput.value.trim();
        
        // Build address: [Unit Number] [House Number] [Street Name] [Street Type], [City], [State] [Postal Code]
        let fullAddress = '';
        
        // Add unit number if provided
        if (unitNumber) {
            fullAddress += 'Unit ' + unitNumber;
        }
        
        if (houseNumber || streetName || streetType) {
            if (fullAddress) fullAddress += ' ';
            fullAddress += (houseNumber + ' ' + streetName + ' ' + streetType).trim();
        }
        
        if (city) {
            if (fullAddress) fullAddress += ', ';
            fullAddress += city;
        }
        
        if (state) {
            if (fullAddress && !fullAddress.endsWith(',')) fullAddress += ',';
            // Convert state abbreviation to full name for display
            const stateName = getStateFullName(state);
            fullAddress += ' ' + stateName;
        }
        
        if (postalCode) {
            fullAddress += ' ' + postalCode;
        }
        
        // Update preview
        if (fullAddress) {
            addressPreview.textContent = fullAddress;
            addressPreview.style.fontWeight = '500';
            addressPreview.style.color = '#333';
            
            // Debounce geocoding (wait 1 second after user stops typing)
            clearTimeout(geocodeTimeout);
            
            // Geocode if we have minimum required information (city + state OR postal code)
            const hasMinimumInfo = (city && state) || postalCode;
            
            if (hasMinimumInfo) {
                geocodeStatus.textContent = 'Preparing to search location...';
                geocodeStatus.style.color = '#95a5a6';
                
                geocodeTimeout = setTimeout(() => {
                    geocodeAddress(fullAddress);
                }, 1000);
            } else {
                geocodeStatus.textContent = 'Enter at least City + Province or Postal Code to see location';
                geocodeStatus.style.color = '#95a5a6';
                mapContainer.style.display = 'none';
                // Clear coordinates when insufficient info
                document.getElementById('latitude').value = '';
                document.getElementById('longitude').value = '';
            }
        } else {
            addressPreview.textContent = 'Enter address details above to see preview';
            addressPreview.style.fontWeight = 'normal';
            addressPreview.style.color = '#999';
            geocodeStatus.textContent = '';
            mapContainer.style.display = 'none';
        }
        
        // Update hidden input
        addressHidden.value = fullAddress;
    };
    
    // Attach event listeners
    unitNumberInput.addEventListener('input', updatePreview);
    houseNumberInput.addEventListener('input', updatePreview);
    streetNameInput.addEventListener('input', updatePreview);
    streetTypeInput.addEventListener('input', updatePreview);
    cityInput.addEventListener('input', updatePreview);
    stateSelect.addEventListener('change', updatePreview);
    postalCodeInput.addEventListener('input', updatePreview);
    
    // Initial update
    updatePreview();
    
    // Check if we already have coordinates and address (from draft data)
    setTimeout(() => {
        const existingLat = document.getElementById('latitude').value;
        const existingLon = document.getElementById('longitude').value;
        const currentAddress = addressHidden.value;
        
        if (existingLat && existingLon && currentAddress && currentAddress !== 'Enter address details above to see preview') {
            // Show map immediately with existing coordinates
            geocodeStatus.textContent = 'Location loaded from saved data';
            geocodeStatus.style.color = '#27ae60';
            showLocationOnMap(parseFloat(existingLat), parseFloat(existingLon), currentAddress);
        } else if (currentAddress && currentAddress !== 'Enter address details above to see preview') {
            // We have address but no coordinates, try geocoding
            const city = cityInput.value.trim();
            const state = stateSelect.value;
            const postalCode = postalCodeInput.value.trim();
            const hasMinimumInfo = (city && state) || postalCode;
            
            if (hasMinimumInfo) {
                geocodeStatus.textContent = 'Loading location...';
                geocodeStatus.style.color = '#3498db';
                geocodeAddress(currentAddress);
            }
        }
    }, 500);
    
    // Additional check for page refresh - ensure map updates
    window.addEventListener('load', () => {
        setTimeout(() => {
            const currentAddress = addressHidden.value;
            if (currentAddress && currentAddress !== 'Enter address details above to see preview') {
                const city = cityInput.value.trim();
                const state = stateSelect.value;
                const postalCode = postalCodeInput.value.trim();
                const hasMinimumInfo = (city && state) || postalCode;
                
                if (hasMinimumInfo) {
                    // Force geocoding to update map on page refresh
                    geocodeAddress(currentAddress);
                }
            }
        }, 1000);
    });
    
    console.info('Address preview initialized with geocoding and map display');
}

/**
 * Initialize Address Parser
 * Handles parsing of full addresses from Google Maps, Apple Maps, etc.
 */
function initializeAddressParser() {
    const addressParser = document.getElementById('addressParser');
    const parseBtn = document.getElementById('parseAddressBtn');
    const clearBtn = document.getElementById('clearAddressBtn');
    
    if (!addressParser || !parseBtn || !clearBtn) {
        console.warn('Address parser elements not found');
        return;
    }
    
    // Parse button click
    parseBtn.addEventListener('click', () => {
        const fullAddress = addressParser.value.trim();
        if (fullAddress) {
            parseAndFillAddress(fullAddress);
        } else {
            alert('Please enter an address to parse.');
        }
    });
    
    // Clear button click
    clearBtn.addEventListener('click', () => {
        addressParser.value = '';
        clearAddressFields();
    });
    
    // Auto-parse on paste (with slight delay)
    addressParser.addEventListener('paste', (e) => {
        setTimeout(() => {
            const fullAddress = addressParser.value.trim();
            if (fullAddress) {
                parseAndFillAddress(fullAddress);
            }
        }, 100);
    });
    
    // Auto-parse on Enter key
    addressParser.addEventListener('keydown', (e) => {
        if (e.key === 'Enter' && e.ctrlKey) {
            e.preventDefault();
            const fullAddress = addressParser.value.trim();
            if (fullAddress) {
                parseAndFillAddress(fullAddress);
            }
        }
    });
    
    console.info('Address parser initialized');
}

/**
 * Parse full address and fill individual fields
 */
function parseAndFillAddress(fullAddress) {
    console.log('Parsing address:', fullAddress);
    
    try {
        const parsed = parseCanadianAddress(fullAddress);
        
        if (parsed.success) {
            // Fill the form fields
            fillAddressFields(parsed);
            
            // Show success message
            showParseStatus('Address parsed successfully!', 'success');
            
            // Update address preview
            if (typeof updatePreview === 'function') {
                updatePreview();
            }
            
        } else {
            showParseStatus('Could not parse address. Please check the format.', 'error');
        }
        
    } catch (error) {
        console.error('Address parsing error:', error);
        showParseStatus('Error parsing address. Please try again.', 'error');
    }
}

/**
 * Parse Canadian address format
 */
function parseCanadianAddress(address) {
    // Clean up the address
    let cleanAddress = address.trim()
        .replace(/\s+/g, ' ')  // Multiple spaces to single
        .replace(/,\s*,/g, ',') // Multiple commas to single
        .replace(/,$/, '');     // Remove trailing comma
    
    console.log('Cleaned address:', cleanAddress);
    
    // Canadian postal code pattern: A1A 1A1 or A1A1A1
    const postalCodePattern = /([A-Z]\d[A-Z]\s?\d[A-Z]\d)/i;
    const postalCodeMatch = cleanAddress.match(postalCodePattern);
    
    let postalCode = '';
    if (postalCodeMatch) {
        postalCode = postalCodeMatch[1].toUpperCase();
        // Format as A1A 1A1
        if (postalCode.length === 6) {
            postalCode = postalCode.substring(0, 3) + ' ' + postalCode.substring(3);
        }
        // Remove postal code from address for further parsing
        cleanAddress = cleanAddress.replace(postalCodePattern, '').trim();
    }
    
    // Canadian province abbreviations
    const provinces = {
        'AB': 'Alberta', 'BC': 'British Columbia', 'MB': 'Manitoba', 'NB': 'New Brunswick',
        'NL': 'Newfoundland and Labrador', 'NS': 'Nova Scotia', 'NT': 'Northwest Territories',
        'NU': 'Nunavut', 'ON': 'Ontario', 'PE': 'Prince Edward Island', 'QC': 'Quebec',
        'SK': 'Saskatchewan', 'YT': 'Yukon'
    };
    
    // Find province
    let state = '';
    let stateName = '';
    for (const [abbr, name] of Object.entries(provinces)) {
        if (cleanAddress.includes(abbr) || cleanAddress.includes(name)) {
            state = abbr;
            stateName = name;
            break;
        }
    }
    
    // Remove province from address
    if (state) {
        cleanAddress = cleanAddress.replace(new RegExp(`\\b${state}\\b|\\b${stateName}\\b`, 'gi'), '').trim();
    }
    
    // Split by commas to get parts
    const parts = cleanAddress.split(',').map(part => part.trim()).filter(part => part);
    
    if (parts.length < 2) {
        return { success: false, error: 'Address format not recognized' };
    }
    
    // Last part is usually city
    const city = parts[parts.length - 1];
    
    // Everything before city is street address
    const streetParts = parts.slice(0, -1).join(' ').trim();
    
    // Parse street address
    const streetMatch = streetParts.match(/^(\d+)\s+(.+?)(?:\s+(St|Street|Ave|Avenue|Rd|Road|Blvd|Boulevard|Dr|Drive|Way|Lane|Ln|Crescent|Cres|Place|Pl|Court|Ct|Circle|Cir|Close|Grove|Grv|Heights|Hts|Manor|Mnr|Park|Pk|Terrace|Terr|Trail|Trl|View|Vw|Woods|Wd|Bay|By|Cove|Cv|Harbour|Hbr|Island|Isl|Meadow|Md|Mountain|Mtn|Ridge|Rdg|Valley|Vly|Village|Vlg|Gardens|Gdns|Estates|Est|Heights|Hts|Manor|Mnr|Park|Pk|Terrace|Terr|Trail|Trl|View|Vw|Woods|Wd|Bay|By|Cove|Cv|Harbour|Hbr|Island|Isl|Meadow|Md|Mountain|Mtn|Ridge|Rdg|Valley|Vly|Village|Vlg|Gardens|Gdns|Estates|Est))$/i);
    
    let houseNumber = '';
    let streetName = '';
    let streetType = '';
    
    if (streetMatch) {
        houseNumber = streetMatch[1];
        streetName = streetMatch[2].trim();
        streetType = streetMatch[3];
    } else {
        // Fallback: try to extract number and rest
        const numberMatch = streetParts.match(/^(\d+)\s+(.+)$/);
        if (numberMatch) {
            houseNumber = numberMatch[1];
            const rest = numberMatch[2].trim();
            // Try to split street name and type
            const typeMatch = rest.match(/^(.+?)\s+(St|Street|Ave|Avenue|Rd|Road|Blvd|Boulevard|Dr|Drive|Way|Lane|Ln|Crescent|Cres|Place|Pl|Court|Ct|Circle|Cir|Close|Grove|Grv|Heights|Hts|Manor|Mnr|Park|Pk|Terrace|Terr|Trail|Trl|View|Vw|Woods|Wd|Bay|By|Cove|Cv|Harbour|Hbr|Island|Isl|Meadow|Md|Mountain|Mtn|Ridge|Rdg|Valley|Vly|Village|Vlg|Gardens|Gdns|Estates|Est)$/i);
            if (typeMatch) {
                streetName = typeMatch[1].trim();
                streetType = typeMatch[2];
            } else {
                streetName = rest;
                streetType = 'St'; // Default
            }
        } else {
            // No number found, treat as street name
            streetName = streetParts;
            streetType = 'St'; // Default
        }
    }
    
    // Check for unit number (Unit X, Apt X, #X, etc.)
    let unitNumber = '';
    const unitMatch = streetName.match(/^(Unit|Apt|Apartment|#)\s*(\d+[A-Za-z]?)\s+(.+)$/i);
    if (unitMatch) {
        unitNumber = unitMatch[2];
        streetName = unitMatch[3].trim();
    }
    
    return {
        success: true,
        data: {
            unitNumber: unitNumber,
            houseNumber: houseNumber,
            streetName: streetName,
            streetType: streetType,
            city: city,
            state: state,
            postalCode: postalCode
        }
    };
}

/**
 * Fill address fields with parsed data
 */
function fillAddressFields(parsed) {
    const fields = {
        'unit_number': parsed.data.unitNumber,
        'house_number': parsed.data.houseNumber,
        'street_name': parsed.data.streetName,
        'street_type': parsed.data.streetType,
        'city': parsed.data.city,
        'state': parsed.data.state,
        'postal_code': parsed.data.postalCode
    };
    
    for (const [fieldId, value] of Object.entries(fields)) {
        const field = document.getElementById(fieldId);
        if (field) {
            field.value = value || '';
            // Trigger change event to update preview
            field.dispatchEvent(new Event('change'));
        }
    }
    
    // Force address preview update and geocoding
    setTimeout(() => {
        if (typeof updatePreview === 'function') {
            updatePreview();
        }
    }, 100);
}

/**
 * Clear all address fields
 */
function clearAddressFields() {
    const fields = ['unit_number', 'house_number', 'street_name', 'street_type', 'city', 'state', 'postal_code'];
    
    fields.forEach(fieldId => {
        const field = document.getElementById(fieldId);
        if (field) {
            field.value = '';
            field.dispatchEvent(new Event('change'));
        }
    });
    
    // Clear address preview
    const addressPreview = document.getElementById('addressPreview');
    if (addressPreview) {
        addressPreview.textContent = 'Enter address details above to see preview';
        addressPreview.style.fontWeight = 'normal';
        addressPreview.style.color = '#999';
    }
    
    // Clear geocode status
    const geocodeStatus = document.getElementById('geocodeStatus');
    if (geocodeStatus) {
        geocodeStatus.textContent = '';
    }
    
    // Hide map
    const mapContainer = document.getElementById('mapContainer');
    if (mapContainer) {
        mapContainer.style.display = 'none';
    }
}

/**
 * Show parse status message
 */
function showParseStatus(message, type) {
    // Remove existing status
    const existingStatus = document.querySelector('.parse-status');
    if (existingStatus) {
        existingStatus.remove();
    }
    
    // Create status element
    const status = document.createElement('div');
    status.className = 'parse-status';
    status.style.cssText = `
        margin-top: 8px;
        padding: 8px 12px;
        border-radius: 4px;
        font-size: 14px;
        font-weight: 500;
        ${type === 'success' ? 'background: #d4edda; color: #155724; border: 1px solid #c3e6cb;' : 'background: #f8d7da; color: #721c24; border: 1px solid #f5c6cb;'}
    `;
    status.textContent = message;
    
    // Insert after parse button
    const parseBtn = document.getElementById('parseAddressBtn');
    if (parseBtn && parseBtn.parentNode) {
        parseBtn.parentNode.appendChild(status);
        
        // Auto-remove after 3 seconds
        setTimeout(() => {
            if (status.parentNode) {
                status.remove();
            }
        }, 3000);
    }
}

/**
 * Handle form submission
 */
async function handleFormSubmit(e) {
    e.preventDefault();
    
    console.log('Form submit triggered');
    
    // Get form from event target or directly from DOM
    let form = e.target || e.currentTarget;
    if (!form || form.tagName !== 'FORM') {
        form = document.getElementById('step1Form');
    }
    
    if (!form) {
        console.error('Form not found in handleFormSubmit');
        alert('Form not found. Please refresh the page and try again.');
        return;
    }
    
    console.log('Form found:', form.id);
    
    // Remove required attribute from hidden/disabled sections to prevent validation errors
    // This includes fields in sections that are not currently active
    const ownershipRadio = document.querySelector('input[name="ownership_type"]:checked');
    
    if (ownershipRadio) {
        if (ownershipRadio.value === 'sole') {
            // Single Owner selected - remove required from joint owner section
            const jointOwnerSection = document.getElementById('joint-owner-section');
            if (jointOwnerSection) {
                jointOwnerSection.querySelectorAll('input[required], select[required]').forEach(field => {
                    field.removeAttribute('required');
                });
            }
        } else if (ownershipRadio.value === 'joint') {
            // Joint Ownership selected - remove required from single owner section
            const singleOwnerSection = document.getElementById('single-owner-section');
            if (singleOwnerSection) {
                singleOwnerSection.querySelectorAll('input[required], select[required]').forEach(field => {
                    field.removeAttribute('required');
                });
            }
            
            // Keep relationship field required (if joint ownership is selected)
            // Relationship required is already set in PHP inline script when ownership changes
            
            // Handle additional owners - remove required if empty
            const ownerCards = document.querySelectorAll('.owner-card');
            ownerCards.forEach((card, index) => {
                if (index > 0) {
                    const firstName = card.querySelector('.owner-first-name')?.value?.trim() || '';
                    const lastName = card.querySelector('.owner-last-name')?.value?.trim() || '';
                    
                    if (!firstName && !lastName) {
                        card.querySelectorAll('input[required], select[required]').forEach(field => {
                            field.removeAttribute('required');
                        });
                    }
                }
            });
            
            // Remove required from hidden spouse sections within owner cards
            const hiddenOwnerSpouseSections = document.querySelectorAll('.owner-spouse-section[style*="display: none"]');
            hiddenOwnerSpouseSections.forEach(section => {
                section.querySelectorAll('input[required], select[required]').forEach(field => {
                    field.removeAttribute('required');
                });
            });
        }
    }
    
    // Remove required from hidden spouse sections (both single owner and joint owner sections)
    const hiddenSpouseSections = [
        document.getElementById('spouse-info-section'),
        ...Array.from(document.querySelectorAll('.owner-spouse-section[style*="display: none"]'))
    ];
    
    hiddenSpouseSections.forEach(section => {
        if (section && section.style.display === 'none') {
            section.querySelectorAll('input[required], select[required]').forEach(field => {
                field.removeAttribute('required');
            });
        }
    });
    
    // Handle manufactured home section - remove required if section is hidden
    const manufacturedHomeSection = document.getElementById('manufactured-home-section');
    const modularContainerSection = document.getElementById('modular-container-section');
    const selectedPropertyType = document.querySelector('input[name="property_type"]:checked')?.value;
    
    if (manufacturedHomeSection) {
        if (selectedPropertyType !== 'manufactured_mobile') {
            // Not manufactured home - remove all required attributes
            manufacturedHomeSection.querySelectorAll('input[required], select[required]').forEach(field => {
                field.removeAttribute('required');
            });
        } else {
            // Manufactured home selected - handle ownership type specific requirements
            const mhOwnershipType = document.querySelector('input[name="mh_ownership_type"]:checked')?.value;
            
            if (mhOwnershipType === 'fee_simple') {
                // Remove required from park lease fields
                const parkLeaseSection = document.getElementById('mh-park-lease-section');
                if (parkLeaseSection) {
                    parkLeaseSection.querySelectorAll('input[required]').forEach(field => {
                        field.removeAttribute('required');
                    });
                }
            } else if (mhOwnershipType === 'park_lease') {
                // Remove required from fee simple fields
                const feeSimpleSection = document.getElementById('mh-fee-simple-section');
                if (feeSimpleSection) {
                    feeSimpleSection.querySelectorAll('input[required]').forEach(field => {
                        field.removeAttribute('required');
                    });
                }
            } else {
                // No ownership type selected - remove all required
                manufacturedHomeSection.querySelectorAll('input[required], select[required]').forEach(field => {
                    field.removeAttribute('required');
                });
            }
        }
    }
    
    // Handle modular/container home section - remove required if section is hidden
    if (modularContainerSection) {
        if (selectedPropertyType !== 'modular_container') {
            // Not modular/container home - remove all required attributes
            modularContainerSection.querySelectorAll('input[required], select[required]').forEach(field => {
                field.removeAttribute('required');
            });
        }
    }
    
    // Remove required from all hidden fields before validation
    // This prevents "An invalid form control is not focusable" errors
    const allRequiredFields = form.querySelectorAll('input[required], select[required], textarea[required]');
    let removedCount = 0;
    
    allRequiredFields.forEach(field => {
        // Check if field or any parent is hidden
        let element = field;
        let isHidden = false;
        
        while (element && element !== document.body) {
            const computedStyle = window.getComputedStyle(element);
            if (element.style.display === 'none' || 
                computedStyle.display === 'none' ||
                computedStyle.visibility === 'hidden') {
                isHidden = true;
                break;
            }
            element = element.parentElement;
        }
        
        if (isHidden) {
            field.removeAttribute('required');
            removedCount++;
            console.log('Removed required from hidden field:', field.name || field.id);
        }
    });
    
    // Specifically handle 'area' field for manufactured/mobile homes
    const areaField = document.getElementById('area');
    const interiorAreaSection = document.getElementById('interior-area-section');
    if (areaField && interiorAreaSection) {
        const areaSectionStyle = window.getComputedStyle(interiorAreaSection);
        if (interiorAreaSection.style.display === 'none' || areaSectionStyle.display === 'none') {
            areaField.removeAttribute('required');
            console.log('Removed required from area field (section is hidden)');
        }
    }
    
    if (removedCount > 0) {
        console.log(`Removed required from ${removedCount} hidden field(s) before validation`);
    }
    
    // Check HTML5 form validation
    if (!form.checkValidity()) {
        console.log('Form validation failed');
        
        // Find all invalid fields and remove required from hidden ones
        const invalidFields = form.querySelectorAll(':invalid');
        let hasVisibleInvalid = false;
        let firstVisibleInvalid = null;
        
        invalidFields.forEach(field => {
            // Check if field is hidden
            let element = field;
            let isHidden = false;
            
            while (element && element !== document.body) {
                const computedStyle = window.getComputedStyle(element);
                if (element.style.display === 'none' || 
                    computedStyle.display === 'none' ||
                    computedStyle.visibility === 'hidden') {
                    isHidden = true;
                    break;
                }
                element = element.parentElement;
            }
            
            if (isHidden) {
                // Remove required from hidden invalid field
                field.removeAttribute('required');
                console.log('Removed required from hidden invalid field:', field.name || field.id);
            } else {
                // Track first visible invalid field
                if (!hasVisibleInvalid) {
                    hasVisibleInvalid = true;
                    firstVisibleInvalid = field;
                }
            }
        });
        
        // Re-check validity after removing required from hidden fields
        const isValidAfterCleanup = form.checkValidity();
        
        if (isValidAfterCleanup) {
            console.log('Form is now valid after removing required from hidden fields');
            // Continue with submission
        } else if (firstVisibleInvalid) {
            console.log('First visible invalid field:', firstVisibleInvalid.name || firstVisibleInvalid.id);
            
            // Get field label for better error message
            const fieldName = firstVisibleInvalid.name || firstVisibleInvalid.id;
            const fieldLabel = getFieldLabel(fieldName) || fieldName;
            
            // Show custom alert with field name
            alert(`Please fill in the required field: ${fieldLabel}\n\nThe page will scroll to this field.`);
            
            firstVisibleInvalid.scrollIntoView({ behavior: 'smooth', block: 'center' });
            setTimeout(() => {
                try {
                    firstVisibleInvalid.focus();
                    form.reportValidity();
                } catch (e) {
                    console.warn('Could not focus invalid field:', e);
                    // Just show validation message without focusing
                    try {
                        form.reportValidity();
                    } catch (e2) {
                        console.error('Could not report validity:', e2);
                    }
                }
            }, 300);
            return;
        } else {
            // All invalid fields are hidden - remove required from ALL hidden required fields
            console.warn('Form validation failed but no visible invalid field found');
            console.log('Removing required from all hidden required fields...');
            
            const allRequiredFields = form.querySelectorAll('input[required], select[required], textarea[required]');
            let removedCount = 0;
            
            allRequiredFields.forEach(field => {
                let element = field;
                let isHidden = false;
                
                while (element && element !== document.body) {
                    const computedStyle = window.getComputedStyle(element);
                    if (element.style.display === 'none' || 
                        computedStyle.display === 'none' ||
                        computedStyle.visibility === 'hidden') {
                        isHidden = true;
                        break;
                    }
                    element = element.parentElement;
                }
                
                if (isHidden) {
                    field.removeAttribute('required');
                    removedCount++;
                    console.log('Removed required from hidden field:', field.name || field.id);
                }
            });
            
            console.log(`Removed required from ${removedCount} hidden field(s)`);
            
            // Final validation check
            const finalValidity = form.checkValidity();
            if (finalValidity) {
                console.log('Form is now valid after removing all hidden required fields');
                // Continue with submission
            } else {
                // Still invalid but all fields are hidden - proceed anyway
                console.warn('Form still invalid but all invalid fields are hidden. Proceeding with submission...');
                // Continue with submission - we'll let the server handle validation
            }
        }
    }
    
    console.log('Form validation passed');
    
    // Update manufactured home data before submitting
    if (typeof updateManufacturedHomeData === 'function') {
        console.log('Calling updateManufacturedHomeData before form submit...');
        updateManufacturedHomeData();
        
        // Verify the data was set
        const mhDataInput = document.getElementById('manufactured_home_data');
        if (mhDataInput) {
            console.log('manufactured_home_data input value length:', mhDataInput.value.length);
            console.log('manufactured_home_data input value:', mhDataInput.value.substring(0, 200));
        } else {
            console.warn('manufactured_home_data input not found!');
        }
    } else {
        console.warn('updateManufacturedHomeData function not found!');
    }
    
    // Update condo data before submitting
    if (typeof updateCondoData === 'function') {
        console.log('Calling updateCondoData before form submit...');
        updateCondoData();
        
        // Verify the data was set
        const condoDataInput = document.getElementById('condo_data');
        if (condoDataInput) {
            console.log('condo_data input value length:', condoDataInput.value.length);
            console.log('condo_data input value:', condoDataInput.value.substring(0, 200));
        } else {
            console.warn('condo_data input not found!');
        }
    } else {
        console.warn('updateCondoData function not found!');
    }
    
    // Update detached data before submitting
    if (typeof updateDetachedData === 'function') {
        console.log('Calling updateDetachedData before form submit...');
        updateDetachedData();
        
        // Verify the data was set
        const detachedDataInput = document.getElementById('detached_data');
        if (detachedDataInput) {
            console.log('detached_data input value length:', detachedDataInput.value.length);
            console.log('detached_data input value:', detachedDataInput.value.substring(0, 200));
        } else {
            console.warn('detached_data input not found!');
        }
    } else {
        console.warn('updateDetachedData function not found!');
    }
    
    // Update semi-detached data before submitting
    if (typeof updateSemiDetachedData === 'function') {
        console.log('Calling updateSemiDetachedData before form submit...');
        updateSemiDetachedData();
        
        // Verify the data was set
        const semiDetachedDataInput = document.getElementById('semi_detached_data');
        if (semiDetachedDataInput) {
            console.log('semi_detached_data input value length:', semiDetachedDataInput.value.length);
            console.log('semi_detached_data input value:', semiDetachedDataInput.value.substring(0, 200));
        } else {
            console.warn('semi_detached_data input not found!');
        }
    } else {
        console.warn('updateSemiDetachedData function not found!');
    }
    
    const formData = new FormData(form);
    
    // Ensure basement_type is in FormData (get from visible select)
    const propertyType = document.querySelector('input[name="property_type"]:checked')?.value;
    let basementTypeValue = '';
    if (propertyType === 'detached_single_family' || propertyType === 'house' || propertyType === 'single_family') {
        const detachedBasementType = document.getElementById('detached-basement-type');
        if (detachedBasementType) {
            basementTypeValue = detachedBasementType.value || '';
        }
    } else if (propertyType === 'semi_detached_duplex') {
        const semiDetachedBasementType = document.getElementById('semi-detached-basement-type');
        if (semiDetachedBasementType) {
            basementTypeValue = semiDetachedBasementType.value || '';
        }
    } else if (propertyType === 'townhouse_rowhouse') {
        const townhouseBasementType = document.getElementById('townhouse-basement-type');
        if (townhouseBasementType) {
            basementTypeValue = townhouseBasementType.value || '';
        }
    } else {
        // Fallback: try to get from any visible basement_type select
        const allBasementTypes = document.querySelectorAll('[id$="-basement-type"]');
        for (let select of allBasementTypes) {
            const computedStyle = window.getComputedStyle(select);
            if (computedStyle.display !== 'none' && computedStyle.visibility !== 'hidden') {
                basementTypeValue = select.value || '';
                break;
            }
        }
    }
    
    // Set basement_type in FormData explicitly
    console.log('🔍 Getting basement_type value:', {
        propertyType: propertyType,
        basementTypeValue: basementTypeValue,
        detachedBasementType: document.getElementById('detached-basement-type')?.value,
        semiDetachedBasementType: document.getElementById('semi-detached-basement-type')?.value,
        townhouseBasementType: document.getElementById('townhouse-basement-type')?.value
    });
    
    if (basementTypeValue) {
        formData.set('basement_type', basementTypeValue);
        console.log('✅ Set basement_type in FormData:', basementTypeValue);
    } else {
        console.warn('⚠️ basement_type is empty, but setting anyway to avoid server error');
        formData.set('basement_type', '');
    }
    
    // Debug: Verify basement_type is in FormData
    const basementTypeInFormData = formData.get('basement_type');
    console.log('🔍 basement_type in FormData:', basementTypeInFormData);
    
    // Debug: Log if semi_detached_data is in FormData
    if (formData.has('semi_detached_data')) {
        const semiDetachedData = formData.get('semi_detached_data');
        console.log('semi_detached_data in FormData:', semiDetachedData ? semiDetachedData.substring(0, 200) : 'empty');
        console.log('semi_detached_data length:', semiDetachedData ? semiDetachedData.length : 0);
    } else {
        console.warn('semi_detached_data NOT in FormData!');
        // Check if the input exists and add it manually
        const semiDetachedDataInput = document.getElementById('semi_detached_data');
        if (semiDetachedDataInput && semiDetachedDataInput.value) {
            console.warn('semi_detached_data input exists but not in FormData. Adding manually...');
            formData.set('semi_detached_data', semiDetachedDataInput.value);
            console.log('✅ Added semi_detached_data to FormData manually');
        } else {
            console.error('semi_detached_data input element not found or empty!');
        }
    }
    
    // Debug: Log if manufactured_home_data is in FormData
    if (formData.has('manufactured_home_data')) {
        const mhData = formData.get('manufactured_home_data');
        console.log('manufactured_home_data in FormData:', mhData ? mhData.substring(0, 200) : 'empty');
    } else {
        console.warn('manufactured_home_data NOT in FormData!');
    }
    
    // Debug: Log if condo_data is in FormData
    if (formData.has('condo_data')) {
        const condoData = formData.get('condo_data');
        console.log('condo_data in FormData:', condoData ? condoData.substring(0, 200) : 'empty');
        console.log('condo_data length:', condoData ? condoData.length : 0);
    } else {
        console.warn('condo_data NOT in FormData!');
        // Check if the input exists and add it manually
        const condoDataInput = document.getElementById('condo_data');
        if (condoDataInput && condoDataInput.value) {
            console.warn('condo_data input exists but not in FormData. Adding manually...');
            formData.set('condo_data', condoDataInput.value);
            console.log('✅ Added condo_data to FormData manually (length:', condoDataInput.value.length, ')');
        } else if (condoDataInput) {
            console.warn('condo_data input exists but value is empty');
        } else {
            console.error('condo_data input element not found!');
        }
    }
    
    // Validate required fields (custom validation)
    if (!validateForm(formData)) {
        return;
    }
    
    // Clean up empty numeric fields (convert to null on backend)
    // Ensure latitude/longitude are not sent as empty strings
    const latitude = formData.get('latitude');
    const longitude = formData.get('longitude');
    if (!latitude || latitude.trim() === '') {
        formData.delete('latitude');
    }
    if (!longitude || longitude.trim() === '') {
        formData.delete('longitude');
    }
    
    // Show loading state
    const nextBtn = document.getElementById('nextBtn');
    if (!nextBtn) {
        console.error('Next button not found');
        return;
    }
    
    const originalText = nextBtn.textContent;
    nextBtn.textContent = 'Saving...';
    nextBtn.disabled = true;
    
    try {
        console.log('Sending form data to server...');
        const response = await fetch('/seller_panel/listing/api/save_step1.php', {
            method: 'POST',
            body: formData
        });
        
        console.log('Response received:', response.status, response.statusText);
        
        if (!response.ok) {
            // Try to get error message from response
            let errorMessage = `HTTP error! status: ${response.status}`;
            try {
                const errorData = await response.json();
                errorMessage = errorData.message || errorData.error || errorMessage;
                console.error('❌ Server error response:', errorData);
            } catch (e) {
                const errorText = await response.text();
                console.error('❌ Server error text:', errorText);
                errorMessage = errorText || errorMessage;
            }
            throw new Error(errorMessage);
        }
        
        const result = await response.json();
        console.log('Response data:', result);
        
        if (result.success) {
            // Store draft ID in session
            if (result.post_id) {
                sessionStorage.setItem('draft_post_id', result.post_id);
            }
            
            console.log('Form saved successfully, redirecting to step 2...');
            // Redirect to step 2
            window.location.href = '/seller_panel/listing/step2.php';
        } else {
            console.error('Server returned error:', result);
            alert('An error occurred while saving: ' + (result.message || 'Unknown error'));
            nextBtn.textContent = originalText;
            nextBtn.disabled = false;
        }
    } catch (error) {
        console.error('Form submission error:', error);
        alert('An error occurred while saving. Please try again.\n\nError: ' + error.message);
        nextBtn.textContent = originalText;
        nextBtn.disabled = false;
    }
}

/**
 * Validate form data
 */
function validateForm(formData) {
    console.log('Validating form data...');
    
    // PRIORITY 1: Check Detached Services FIRST (highest priority validation)
    // Get property type from both formData and DOM to be sure
    const selectedPropertyType = formData.get('property_type');
    const propertyTypeRadio = document.querySelector('input[name="property_type"]:checked');
    const actualPropertyType = propertyTypeRadio ? propertyTypeRadio.value : selectedPropertyType;
    
    if (actualPropertyType === 'detached_single_family' || actualPropertyType === 'house' || actualPropertyType === 'single_family') {
        // Check if detached services section exists in the DOM
        const detachedServicesSection = document.getElementById('detached-services-section');
        const detachedServicesContainer = document.getElementById('detached-services-container');
        
        // If section exists, validate services (regardless of visibility - we check if it exists in DOM)
        if (detachedServicesSection || detachedServicesContainer) {
            const detachedServicesChecked = document.querySelectorAll('input[name="detached_services[]"]:checked');
            console.log('Detached Services Validation (PRIORITY 1):', {
                propertyType: actualPropertyType,
                sectionExists: !!detachedServicesSection,
                containerExists: !!detachedServicesContainer,
                checkedCount: detachedServicesChecked.length
            });
            
            if (detachedServicesChecked.length === 0) {
                alert('Please select at least one Service option.');
                // Scroll to detached services section
                const targetSection = detachedServicesSection || detachedServicesContainer;
                if (targetSection) {
                    targetSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                return false;
            }
        }
    }
    
    // PRIORITY 2: Check Cooling (required if section is visible) - Check after Services
    // Get the correct cooling section based on property type
    let coolingSection = null;
    if (actualPropertyType === 'detached_single_family' || actualPropertyType === 'house' || actualPropertyType === 'single_family') {
        coolingSection = document.getElementById('detached-cooling-section');
    } else if (actualPropertyType === 'semi_detached_duplex') {
        coolingSection = document.getElementById('semi-detached-cooling-section');
    } else {
        // Fallback: try to find any visible cooling section
        coolingSection = document.getElementById('cooling-section') || 
                        document.getElementById('detached-cooling-section') || 
                        document.getElementById('semi-detached-cooling-section');
    }
    
    // Only validate if the section exists and is visible within the selected property type's section
    if (coolingSection) {
        const computedStyle = window.getComputedStyle(coolingSection);
        const isVisible = coolingSection.style.display !== 'none' && computedStyle.display !== 'none' && computedStyle.visibility !== 'hidden';
        
        // Also check if the parent property type section is visible
        let parentSectionVisible = true;
        if (actualPropertyType === 'detached_single_family' || actualPropertyType === 'house' || actualPropertyType === 'single_family') {
            const detachedSection = document.getElementById('detached-single-family-section');
            parentSectionVisible = detachedSection && detachedSection.style.display !== 'none' && window.getComputedStyle(detachedSection).display !== 'none';
        } else if (actualPropertyType === 'semi_detached_duplex') {
            const semiDetachedSection = document.getElementById('semi-detached-duplex-section');
            parentSectionVisible = semiDetachedSection && semiDetachedSection.style.display !== 'none' && window.getComputedStyle(semiDetachedSection).display !== 'none';
        }
        
        if (isVisible && parentSectionVisible) {
            // Find cooling checkboxes within this specific section
            const coolingChecked = coolingSection.querySelectorAll('input[name="cooling[]"]:checked');
            console.log('Cooling Validation (PRIORITY 2):', {
                propertyType: actualPropertyType,
                sectionExists: !!coolingSection,
                sectionId: coolingSection.id,
                isVisible: isVisible,
                parentSectionVisible: parentSectionVisible,
                checkedCount: coolingChecked.length
            });
            
            if (coolingChecked.length === 0) {
                alert('Please select at least one Cooling option.');
                // Scroll to cooling section
                coolingSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return false;
            }
        }
    }
    
    // PRIORITY 3: Check Parking (required if section is visible) - Check after Cooling
    // Get the correct parking section based on property type
    let parkingSection = null;
    let parentSectionVisible = false;
    
    if (actualPropertyType === 'detached_single_family' || actualPropertyType === 'house' || actualPropertyType === 'single_family') {
        const detachedSection = document.getElementById('detached-single-family-section');
        parentSectionVisible = detachedSection && detachedSection.style.display !== 'none' && window.getComputedStyle(detachedSection).display !== 'none';
        if (parentSectionVisible) {
            parkingSection = detachedSection.querySelector('#detached-parking-section');
        }
    } else if (actualPropertyType === 'semi_detached_duplex') {
        const semiDetachedSection = document.getElementById('semi-detached-duplex-section');
        parentSectionVisible = semiDetachedSection && semiDetachedSection.style.display !== 'none' && window.getComputedStyle(semiDetachedSection).display !== 'none';
        if (parentSectionVisible) {
            parkingSection = semiDetachedSection.querySelector('#semi-detached-parking-section');
        }
    }
    
    // Only validate parking if the section exists and is visible within the selected property type's section
    if (parkingSection && parentSectionVisible) {
        const computedStyle = window.getComputedStyle(parkingSection);
        const isVisible = parkingSection.style.display !== 'none' && computedStyle.display !== 'none' && computedStyle.visibility !== 'hidden';
        
        if (isVisible) {
            // Find parking checkboxes within this specific section - use correct name based on property type
            let parkingChecked = null;
            if (actualPropertyType === 'detached_single_family' || actualPropertyType === 'house' || actualPropertyType === 'single_family') {
                parkingChecked = parkingSection.querySelectorAll('input[name="detached_parking[]"]:checked');
            } else {
                parkingChecked = parkingSection.querySelectorAll('input[name="semi_detached_parking[]"]:checked');
            }
            
            console.log('Parking Validation (PRIORITY 3):', {
                propertyType: actualPropertyType,
                sectionExists: !!parkingSection,
                isVisible: isVisible,
                parentSectionVisible: parentSectionVisible,
                checkedCount: parkingChecked.length
            });
            
            if (parkingChecked.length === 0) {
                alert('Please select at least one Parking option.');
                // Scroll to parking section
                parkingSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
                return false;
            }
            
            // Validate parking detail fields based on selected options (within this section)
            let garageChecked, drivewayChecked, carportChecked, streetChecked;
            if (actualPropertyType === 'detached_single_family' || actualPropertyType === 'house' || actualPropertyType === 'single_family') {
                garageChecked = parkingSection.querySelector('#detached_parking_garage')?.checked;
                drivewayChecked = parkingSection.querySelector('#detached_parking_driveway')?.checked;
                carportChecked = parkingSection.querySelector('#detached_parking_carport')?.checked;
                streetChecked = parkingSection.querySelector('#detached_parking_street')?.checked;
            } else {
                garageChecked = parkingSection.querySelector('#semi_detached_parking_garage')?.checked;
                drivewayChecked = parkingSection.querySelector('#semi_detached_parking_driveway')?.checked;
                carportChecked = parkingSection.querySelector('#semi_detached_parking_carport')?.checked;
                streetChecked = parkingSection.querySelector('#semi_detached_parking_street')?.checked;
            }
        
            // Validate Garage fields (within this parking section)
            if (garageChecked) {
                let garageFields, garageSpaces, garageType, garageAttached;
                if (actualPropertyType === 'detached_single_family' || actualPropertyType === 'house' || actualPropertyType === 'single_family') {
                    garageFields = parkingSection.querySelector('#detached-parking-garage-fields');
                    if (garageFields) {
                        garageSpaces = garageFields.querySelector('#detached_garage_spaces');
                        garageType = garageFields.querySelector('input[name="detached_garage_type"]:checked');
                        garageAttached = garageFields.querySelector('input[name="detached_garage_attached"]:checked');
                    }
                } else {
                    garageFields = parkingSection.querySelector('#semi-detached-parking-garage-fields');
                    if (garageFields) {
                        garageSpaces = garageFields.querySelector('#semi_detached_garage_spaces');
                        garageType = garageFields.querySelector('input[name="semi_detached_garage_type"]:checked');
                        garageAttached = garageFields.querySelector('input[name="semi_detached_garage_attached"]:checked');
                    }
                }
                
                if (garageFields) {
                    if (!garageSpaces || !garageSpaces.value || garageSpaces.value.trim() === '') {
                        alert('Please enter the number of Garage Spaces.');
                        if (garageSpaces) {
                            garageSpaces.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            garageSpaces.focus();
                        }
                        return false;
                    }
                    if (!garageType) {
                        alert('Please select a Garage Type.');
                        garageFields.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        return false;
                    }
                    if (!garageAttached) {
                        alert('Please select whether the Garage is Attached or Detached.');
                        garageFields.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        return false;
                    }
                }
            }
            
            // Validate Driveway fields (within this parking section)
            if (drivewayChecked) {
                let drivewayFields, drivewayStalls, drivewaySurface, drivewayFitsRv;
                if (actualPropertyType === 'detached_single_family' || actualPropertyType === 'house' || actualPropertyType === 'single_family') {
                    drivewayFields = parkingSection.querySelector('#detached-parking-driveway-fields');
                    if (drivewayFields) {
                        drivewayStalls = drivewayFields.querySelector('#detached_driveway_stalls');
                        drivewaySurface = drivewayFields.querySelector('#detached_driveway_surface');
                        drivewayFitsRv = drivewayFields.querySelector('input[name="detached_driveway_fits_rv"]:checked');
                    }
                } else {
                    drivewayFields = parkingSection.querySelector('#semi-detached-parking-driveway-fields');
                    if (drivewayFields) {
                        drivewayStalls = drivewayFields.querySelector('#semi_detached_driveway_stalls');
                        drivewaySurface = drivewayFields.querySelector('#semi_detached_driveway_surface');
                        drivewayFitsRv = drivewayFields.querySelector('input[name="semi_detached_driveway_fits_rv"]:checked');
                    }
                }
                
                if (drivewayFields) {
                    if (!drivewayStalls || !drivewayStalls.value || drivewayStalls.value.trim() === '') {
                        alert('Please enter the number of Driveway Stalls.');
                        if (drivewayStalls) {
                            drivewayStalls.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            drivewayStalls.focus();
                        }
                        return false;
                    }
                    if (!drivewaySurface || !drivewaySurface.value || drivewaySurface.value.trim() === '') {
                        alert('Please select a Driveway Surface type.');
                        if (drivewaySurface) {
                            drivewaySurface.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            drivewaySurface.focus();
                        }
                        return false;
                    }
                    if (!drivewayFitsRv) {
                        alert('Please select whether the Driveway fits an RV.');
                        drivewayFields.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        return false;
                    }
                }
            }
            
            // Validate Carport fields (within this parking section)
            if (carportChecked) {
                let carportFields, carportStalls;
                if (actualPropertyType === 'detached_single_family' || actualPropertyType === 'house' || actualPropertyType === 'single_family') {
                    carportFields = parkingSection.querySelector('#detached-parking-carport-fields');
                    if (carportFields) {
                        carportStalls = carportFields.querySelector('#detached_carport_stalls');
                    }
                } else {
                    carportFields = parkingSection.querySelector('#semi-detached-parking-carport-fields');
                    if (carportFields) {
                        carportStalls = carportFields.querySelector('#semi_detached_carport_stalls');
                    }
                }
                
                if (carportFields) {
                    if (!carportStalls || !carportStalls.value || carportStalls.value.trim() === '') {
                        alert('Please enter the number of Carport Stalls.');
                        if (carportStalls) {
                            carportStalls.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            carportStalls.focus();
                        }
                        return false;
                    }
                }
            }
            
            // Validate Street Parking fields (within this parking section)
            if (streetChecked) {
                let streetFields, streetPermit;
                if (actualPropertyType === 'detached_single_family' || actualPropertyType === 'house' || actualPropertyType === 'single_family') {
                    streetFields = parkingSection.querySelector('#detached-parking-street-fields');
                    if (streetFields) {
                        streetPermit = streetFields.querySelector('input[name="detached_street_permit_required"]:checked');
                    }
                } else {
                    streetFields = parkingSection.querySelector('#semi-detached-parking-street-fields');
                    if (streetFields) {
                        streetPermit = streetFields.querySelector('input[name="semi_detached_street_permit_required"]:checked');
                    }
                }
                
                if (streetFields) {
                    if (!streetPermit) {
                        alert('Please select whether a Permit is Required for Street Parking.');
                        streetFields.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        return false;
                    }
                }
            }
        }
    }
    
    // PRIORITY 4: Check Basement (required if section is visible) - Check after Parking
    // Check all basement sections (there might be multiple for different property types)
    const basementSections = document.querySelectorAll('[id$="-basement-section"]');
    let basementSection = null;
    let basementSelect = null;
    let basementType = '';
    
    // Get selected property type to determine if basement should be visible
    const currentPropertyType = document.querySelector('input[name="property_type"]:checked')?.value;
    const hideBasementTypes = ['condo_apartment', 'manufactured_mobile', 'modular_container'];
    const shouldHideBasement = hideBasementTypes.includes(currentPropertyType);
    
    // Only validate basement if it should be visible for this property type
    if (!shouldHideBasement) {
        // Get basement section and select based on property type
        if (currentPropertyType === 'detached_single_family' || currentPropertyType === 'house' || currentPropertyType === 'single_family') {
            basementSection = document.getElementById('detached-basement-section');
            basementSelect = document.getElementById('detached-basement-type');
        } else if (currentPropertyType === 'semi_detached_duplex') {
            basementSection = document.getElementById('semi-detached-basement-section');
            basementSelect = document.getElementById('semi-detached-basement-type');
        } else if (currentPropertyType === 'townhouse_rowhouse') {
            basementSection = document.getElementById('townhouse-basement-section');
            basementSelect = document.getElementById('townhouse-basement-type');
        } else {
            // Fallback: find the visible basement section
            for (let section of basementSections) {
                const computedStyle = window.getComputedStyle(section);
                if (section.style.display !== 'none' && computedStyle.display !== 'none' && computedStyle.visibility !== 'hidden') {
                    basementSection = section;
                    basementSelect = section.querySelector('[id$="-basement-type"]');
                    break;
                }
            }
        }
        
        if (basementSelect) {
            basementType = basementSelect.value || '';
        }
        
        if (basementSection && basementSelect) {
            console.log('Basement Validation (PRIORITY 4):', {
                propertyType: currentPropertyType,
                shouldHideBasement: shouldHideBasement,
                sectionExists: !!basementSection,
                sectionDisplay: basementSection.style.display,
                sectionComputedDisplay: window.getComputedStyle(basementSection).display,
                basementSelectExists: !!basementSelect,
                basementSelectValue: basementSelect.value,
                basementSelectDisabled: basementSelect.disabled,
                basementSelectRequired: basementSelect.hasAttribute('required'),
                basementType: basementType,
                basementTypeLength: basementType ? basementType.length : 0,
                basementTypeFromFormData: formData.get('basement_type'),
                allOptions: Array.from(basementSelect.options).map(opt => ({ value: opt.value, selected: opt.selected, text: opt.text }))
            });
            
            // Check if basement type is selected (not empty and not the default empty option)
            if (!basementType || basementType.trim() === '' || basementType === '') {
                console.error('❌ Basement validation failed:', {
                    basementType: basementType,
                    isEmpty: !basementType,
                    isTrimEmpty: basementType ? basementType.trim() === '' : 'N/A',
                    isEqualEmpty: basementType === '',
                    selectDisabled: basementSelect.disabled,
                    selectRequired: basementSelect.hasAttribute('required')
                });
                alert('Please select a Basement type.');
                // Scroll to basement section
                basementSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
                setTimeout(() => {
                    try {
                        basementSelect.focus();
                    } catch (e) {
                        console.warn('Could not focus basement field:', e);
                    }
                }, 300);
                return false;
            } else {
                console.log('✅ Basement validation passed:', basementType);
            }
        } else {
            console.log('Basement Validation (PRIORITY 4): Skipped - section not visible or not found', {
                propertyType: currentPropertyType,
                shouldHideBasement: shouldHideBasement,
                basementSectionFound: !!basementSection,
                basementSelectFound: !!basementSelect
            });
        }
    }
    
    // Check if area field is visible (not hidden for manufactured/mobile homes)
    const interiorAreaSection = document.getElementById('interior-area-section');
    const isAreaVisible = interiorAreaSection && 
                         interiorAreaSection.style.display !== 'none' && 
                         window.getComputedStyle(interiorAreaSection).display !== 'none';
    
    const requiredFields = ['property_type', 'bedrooms', 'bathrooms', 'house_number', 'street_name', 'street_type', 'city', 'state', 'postal_code'];
    
    // Add area to required fields only if it's visible
    if (isAreaVisible) {
        requiredFields.push('area');
    }
    
    const missingFields = [];
    
    for (const field of requiredFields) {
        const value = formData.get(field);
        if (!value || value.trim() === '') {
            console.error('Validation failed: Missing required field:', field);
            missingFields.push(getFieldLabel(field));
        }
    }
    
    // If there are missing fields, show alert and scroll to first one
    if (missingFields.length > 0) {
        const missingFieldsText = missingFields.join(', ');
        alert(`Please fill in the following required fields:\n\n${missingFieldsText}\n\nThe page will scroll to the first missing field.`);
        
        // Find and scroll to first missing field
        for (const field of requiredFields) {
            const value = formData.get(field);
            if (!value || value.trim() === '') {
                const fieldElement = document.querySelector(`[name="${field}"], #${field}`);
                if (fieldElement) {
                    fieldElement.scrollIntoView({ behavior: 'smooth', block: 'center' });
                    setTimeout(() => {
                        try {
                            fieldElement.focus();
                        } catch (e) {
                            console.warn('Could not focus field:', e);
                        }
                    }, 300);
                }
                break;
            }
        }
        return false;
    }
    
    // PRIORITY 5: Check Exterior, Roof, Heating (required if sections are visible) - Check after Basement
    // Only validate for the selected property type
    if (actualPropertyType === 'detached_single_family' || actualPropertyType === 'house' || actualPropertyType === 'single_family') {
        const detachedSection = document.getElementById('detached-single-family-section');
        const isDetachedSectionVisible = detachedSection && detachedSection.style.display !== 'none' && window.getComputedStyle(detachedSection).display !== 'none';
        
        if (isDetachedSectionVisible) {
            // Validate Exterior
            const exteriorSection = document.getElementById('detached-exterior-section');
            if (exteriorSection) {
                const computedStyle = window.getComputedStyle(exteriorSection);
                const isVisible = exteriorSection.style.display !== 'none' && computedStyle.display !== 'none' && computedStyle.visibility !== 'hidden';
                if (isVisible) {
                    const exteriorChecked = exteriorSection.querySelectorAll('input[name="exterior[]"]:checked');
                    const exteriorOther = exteriorSection.querySelector('#detached-exterior-other-input')?.value || '';
                    if (exteriorChecked.length === 0 && !exteriorOther.trim()) {
                        alert('Please select at least one Exterior option.');
                        exteriorSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        return false;
                    }
                }
            }
            
            // Validate Roof
            const roofSection = document.getElementById('detached-roof-section');
            if (roofSection) {
                const computedStyle = window.getComputedStyle(roofSection);
                const isVisible = roofSection.style.display !== 'none' && computedStyle.display !== 'none' && computedStyle.visibility !== 'hidden';
                if (isVisible) {
                    const roofChecked = roofSection.querySelectorAll('input[name="roof[]"]:checked');
                    const roofOther = roofSection.querySelector('#detached-roof-other-input')?.value || '';
                    if (roofChecked.length === 0 && !roofOther.trim()) {
                        alert('Please select at least one Roof option.');
                        roofSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        return false;
                    }
                }
            }
            
            // Validate Heating
            const heatingSection = document.getElementById('detached-heating-section');
            if (heatingSection) {
                const computedStyle = window.getComputedStyle(heatingSection);
                const isVisible = heatingSection.style.display !== 'none' && computedStyle.display !== 'none' && computedStyle.visibility !== 'hidden';
                if (isVisible) {
                    const heatingChecked = heatingSection.querySelectorAll('input[name="heating[]"]:checked');
                    const heatingOther = heatingSection.querySelector('#detached-heating-other-input')?.value || '';
                    if (heatingChecked.length === 0 && !heatingOther.trim()) {
                        alert('Please select at least one Heating option.');
                        heatingSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        return false;
                    }
                }
            }
        }
    } else if (actualPropertyType === 'semi_detached_duplex') {
        const semiDetachedSection = document.getElementById('semi-detached-duplex-section');
        const isSemiDetachedSectionVisible = semiDetachedSection && semiDetachedSection.style.display !== 'none' && window.getComputedStyle(semiDetachedSection).display !== 'none';
        
        if (isSemiDetachedSectionVisible) {
            // Validate Exterior
            const exteriorSection = document.getElementById('semi-detached-exterior-section');
            if (exteriorSection) {
                const computedStyle = window.getComputedStyle(exteriorSection);
                const isVisible = exteriorSection.style.display !== 'none' && computedStyle.display !== 'none' && computedStyle.visibility !== 'hidden';
                if (isVisible) {
                    const exteriorChecked = exteriorSection.querySelectorAll('input[name="exterior[]"]:checked');
                    const exteriorOther = exteriorSection.querySelector('#semi-detached-exterior-other-input')?.value || '';
                    if (exteriorChecked.length === 0 && !exteriorOther.trim()) {
                        alert('Please select at least one Exterior option.');
                        exteriorSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        return false;
                    }
                }
            }
            
            // Validate Roof
            const roofSection = document.getElementById('semi-detached-roof-section');
            if (roofSection) {
                const computedStyle = window.getComputedStyle(roofSection);
                const isVisible = roofSection.style.display !== 'none' && computedStyle.display !== 'none' && computedStyle.visibility !== 'hidden';
                if (isVisible) {
                    const roofChecked = roofSection.querySelectorAll('input[name="roof[]"]:checked');
                    const roofOther = roofSection.querySelector('#semi-detached-roof-other-input')?.value || '';
                    if (roofChecked.length === 0 && !roofOther.trim()) {
                        alert('Please select at least one Roof option.');
                        roofSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        return false;
                    }
                }
            }
            
            // Validate Heating
            const heatingSection = document.getElementById('semi-detached-heating-section');
            if (heatingSection) {
                const computedStyle = window.getComputedStyle(heatingSection);
                const isVisible = heatingSection.style.display !== 'none' && computedStyle.display !== 'none' && computedStyle.visibility !== 'hidden';
                if (isVisible) {
                    const heatingChecked = heatingSection.querySelectorAll('input[name="heating[]"]:checked');
                    const heatingOther = heatingSection.querySelector('#semi-detached-heating-other-input')?.value || '';
                    if (heatingChecked.length === 0 && !heatingOther.trim()) {
                        alert('Please select at least one Heating option.');
                        heatingSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        return false;
                    }
                }
            }
        }
    }
    
    console.log('All required fields present');
    
    // Validate area (only if visible)
    if (isAreaVisible) {
        const area = parseFloat(formData.get('area'));
        if (isNaN(area) || area < 100) {
            alert('Interior Area must be at least 100 sqft.');
            const areaField = document.getElementById('area');
            if (areaField) {
                areaField.scrollIntoView({ behavior: 'smooth', block: 'center' });
                setTimeout(() => {
                    try {
                        areaField.focus();
                    } catch (e) {
                        console.warn('Could not focus area field:', e);
                    }
                }, 300);
            }
            return false;
        }
    }
    
    // Validate bedrooms/bathrooms
    const bedrooms = parseInt(formData.get('bedrooms'));
    const bathrooms = parseInt(formData.get('bathrooms'));
    if (isNaN(bedrooms) || bedrooms < 0 || isNaN(bathrooms) || bathrooms < 0) {
        alert('Please enter valid numbers for bedrooms and bathrooms.');
        return false;
    }
    
    // Validate state/province (should be selected)
    const state = formData.get('state');
    if (!state || state.trim() === '') {
        alert('Please select a Province/State.');
        return false;
    }
    
    // Validate Canadian postal code format
    const postalCode = formData.get('postal_code');
    const canadianPostalCodePattern = /^[A-Z]\d[A-Z]\s?\d[A-Z]\d$/;
    if (postalCode && !canadianPostalCodePattern.test(postalCode.toUpperCase())) {
        alert('Please enter a valid Canadian postal code format: A1A 1A1 (e.g., T2P 1J9)');
        return false;
    }
    
    // Validate Tie-down / Permits / Compliance - check if sections are visible
    // Only validate if property type matches
    const propertyType = formData.get('property_type');
    
    // Check MH Tie-down (only if property type is manufactured_mobile AND fee simple section is visible)
    if (propertyType === 'manufactured_mobile') {
        const mhFeeSimpleSection = document.getElementById('mh-fee-simple-section');
        if (mhFeeSimpleSection && mhFeeSimpleSection.style.display !== 'none' && window.getComputedStyle(mhFeeSimpleSection).display !== 'none') {
            const mhTiedownChecked = document.querySelector('input[name="mh_tiedown_status"]:checked');
            if (!mhTiedownChecked) {
                alert('Please select a Tie-down / Permits / Compliance option.');
                // Find the tiedown section within fee simple section
                const tiedownGroup = mhFeeSimpleSection.querySelector('.form-group');
                if (tiedownGroup) {
                    tiedownGroup.scrollIntoView({ behavior: 'smooth', block: 'center' });
                } else {
                    mhFeeSimpleSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                return false;
            }
        }
        
        // Check MH Park Tie-down (only if park lease section is visible)
        const mhParkLeaseSection = document.getElementById('mh-park-lease-section');
        if (mhParkLeaseSection && mhParkLeaseSection.style.display !== 'none' && window.getComputedStyle(mhParkLeaseSection).display !== 'none') {
            const mhParkTiedownChecked = document.querySelector('input[name="mh_park_tiedown_status"]:checked');
            if (!mhParkTiedownChecked) {
                alert('Please select a Tie-down / Permits / Compliance option.');
                // Find the tiedown section within park lease section
                const tiedownGroup = mhParkLeaseSection.querySelector('.form-group');
                if (tiedownGroup) {
                    tiedownGroup.scrollIntoView({ behavior: 'smooth', block: 'center' });
                } else {
                    mhParkLeaseSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                return false;
            }
        }
    }
    
    // Check MC Permit (only if property type is modular_container AND section is visible)
    if (propertyType === 'modular_container') {
        const modularContainerSection = document.getElementById('modular-container-section');
        if (modularContainerSection && modularContainerSection.style.display !== 'none' && window.getComputedStyle(modularContainerSection).display !== 'none') {
            const mcPermitChecked = document.querySelector('input[name="mc_permit_status"]:checked');
            if (!mcPermitChecked) {
                alert('Please select a Permit / Compliance option.');
                // Find the permit section within modular container section
                const permitGroup = modularContainerSection.querySelector('.form-group');
                if (permitGroup) {
                    permitGroup.scrollIntoView({ behavior: 'smooth', block: 'center' });
                } else {
                    modularContainerSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                return false;
            }
        }
    }
    
    // Check MH Ownership Type (only if property type is manufactured_mobile AND section is visible)
    if (propertyType === 'manufactured_mobile') {
        const manufacturedHomeSection = document.getElementById('manufactured-home-section');
        if (manufacturedHomeSection && manufacturedHomeSection.style.display !== 'none' && window.getComputedStyle(manufacturedHomeSection).display !== 'none') {
            const mhOwnershipChecked = document.querySelector('input[name="mh_ownership_type"]:checked');
            if (!mhOwnershipChecked) {
                alert('Please select an Ownership Type (Home + Land or Home Only on Park/Pad Lease).');
                // Find the ownership type section
                const ownershipSection = manufacturedHomeSection.querySelector('.form-section');
                if (ownershipSection) {
                    ownershipSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
                } else {
                    manufacturedHomeSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                return false;
            }
        }
    }
    
    // Check MC Ownership Type (only if property type is modular_container AND section is visible)
    if (propertyType === 'modular_container') {
        const modularContainerSection = document.getElementById('modular-container-section');
        if (modularContainerSection && modularContainerSection.style.display !== 'none' && window.getComputedStyle(modularContainerSection).display !== 'none') {
            const mcOwnershipChecked = document.querySelector('input[name="mc_ownership_type"]:checked');
            if (!mcOwnershipChecked) {
                alert('Please select an Ownership Type (Home + Land or Home Only on Park/Pad Lease).');
                // Find the ownership type section
                const ownershipSection = modularContainerSection.querySelector('.form-section');
                if (ownershipSection) {
                    ownershipSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
                } else {
                    modularContainerSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
                }
                return false;
            }
            
            // Validate Fee Simple fields if selected
            if (mcOwnershipChecked.value === 'fee_simple') {
                const feeSimpleSection = document.getElementById('mc-fee-simple-section');
                if (feeSimpleSection && feeSimpleSection.style.display !== 'none' && window.getComputedStyle(feeSimpleSection).display !== 'none') {
                    // Legal Description is now optional - no validation needed
                    
                    const tiedownChecked = document.querySelector('input[name="mc_tiedown_status"]:checked');
                    if (!tiedownChecked) {
                        alert('Please select an Anchoring / Foundation / Compliance option.');
                        const tiedownSection = feeSimpleSection.querySelector('.form-group');
                        if (tiedownSection) {
                            tiedownSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        }
                        return false;
                    }
                }
            }
            
            // Validate Park/Pad Lease fields if selected
            if (mcOwnershipChecked.value === 'park_lease') {
                const parkLeaseSection = document.getElementById('mc-park-lease-section');
                if (parkLeaseSection && parkLeaseSection.style.display !== 'none' && window.getComputedStyle(parkLeaseSection).display !== 'none') {
                    const parkName = document.getElementById('mc_park_name')?.value?.trim();
                    const lotNumber = document.getElementById('mc_lot_number')?.value?.trim();
                    const padRent = document.getElementById('mc_pad_rent')?.value?.trim();
                    
                    if (!parkName) {
                        alert('Please enter a Park Name.');
                        document.getElementById('mc_park_name')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        return false;
                    }
                    if (!lotNumber) {
                        alert('Please enter a Lot #.');
                        document.getElementById('mc_lot_number')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        return false;
                    }
                    if (!padRent) {
                        alert('Please enter Pad Rent.');
                        document.getElementById('mc_pad_rent')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        return false;
                    }
                    
                    const leaseTypeChecked = document.querySelector('input[name="mc_lease_type"]:checked');
                    if (!leaseTypeChecked) {
                        alert('Please select a Lease Type.');
                        const leaseTypeSection = parkLeaseSection.querySelector('.form-group');
                        if (leaseTypeSection) {
                            leaseTypeSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        }
                        return false;
                    }
                    
                    if (leaseTypeChecked.value === 'fixed_term') {
                        const leaseEndDate = document.getElementById('mc_lease_end_date')?.value?.trim();
                        if (!leaseEndDate) {
                            alert('Please enter a Lease End Date for Fixed Term lease.');
                            document.getElementById('mc_lease_end_date')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
                            return false;
                        }
                    }
                    
                    const approvalChecked = document.querySelector('input[name="mc_park_approval_required"]:checked');
                    if (!approvalChecked) {
                        alert('Please indicate if Park Management Approval is Required.');
                        const approvalSection = parkLeaseSection.querySelector('.form-group');
                        if (approvalSection) {
                            approvalSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        }
                        return false;
                    }
                    
                    const parkServices = document.querySelectorAll('input[name="mc_park_services[]"]:checked');
                    if (parkServices.length === 0) {
                        alert('Please select at least one Service for Park/Pad Lease.');
                        const servicesSection = parkLeaseSection.querySelector('.form-group');
                        if (servicesSection) {
                            servicesSection.scrollIntoView({ behavior: 'smooth', block: 'center' });
                        }
                        return false;
                    }
                }
            }
        }
    }
    
    return true;
}

/**
 * Get field label for validation messages
 */
function getFieldLabel(fieldName) {
    const labels = {
        'property_type': 'Property Type',
        'area': 'Interior Area',
        'bedrooms': 'Bedrooms',
        'bathrooms': 'Bathrooms',
        'house_number': 'House Number',
        'street_name': 'Street Name',
        'street_type': 'Street Type',
        'city': 'City',
        'state': 'Province/State',
        'postal_code': 'Postal Code',
        'exterior': 'Exterior',
        'roof': 'Roof',
        'heating': 'Heating',
        'mh_tiedown_status': 'Tie-down / Permits / Compliance',
        'mh_park_tiedown_status': 'Tie-down / Permits / Compliance',
        'mc_permit_status': 'Permit / Compliance'
    };
    return labels[fieldName] || fieldName.replace(/_/g, ' ').replace(/\b\w/g, l => l.toUpperCase());
}

/**
 * Convert state abbreviation to full name
 */
function getStateFullName(abbreviation) {
    const states = {
        'AB': 'Alberta',
        'BC': 'British Columbia',
        'MB': 'Manitoba',
        'NB': 'New Brunswick',
        'NL': 'Newfoundland and Labrador',
        'NS': 'Nova Scotia',
        'NT': 'Northwest Territories',
        'NU': 'Nunavut',
        'ON': 'Ontario',
        'PE': 'Prince Edward Island',
        'QC': 'Quebec',
        'SK': 'Saskatchewan',
        'YT': 'Yukon'
    };
    return states[abbreviation] || abbreviation;
}

/**
 * Save draft (auto-save or manual)
 */
async function saveDraft(redirect = false) {
    console.log('🚀 saveDraft called with redirect:', redirect);
    const form = document.getElementById('step1Form');
    if (!form) {
        console.warn('❌ Form not found, skipping save');
        return;
    }
    
    // Update detached_data before saving if updateDetachedData function exists
    if (typeof window.updateDetachedData === 'function') {
        console.log('🔄 Calling updateDetachedData from saveDraft');
        window.updateDetachedData();
    } else if (typeof updateDetachedData === 'function') {
        console.log('🔄 Calling updateDetachedData from saveDraft (local scope)');
        updateDetachedData();
    } else {
        console.warn('⚠️ updateDetachedData function not found');
    }
    
    // Update semi_detached_data before saving if updateSemiDetachedData function exists
    if (typeof updateSemiDetachedData === 'function') {
        console.log('🔄 Calling updateSemiDetachedData from saveDraft');
        updateSemiDetachedData();
    } else {
        console.warn('⚠️ updateSemiDetachedData function not found');
    }
    
    // Update condo_data before saving if updateCondoData function exists
    if (typeof updateCondoData === 'function') {
        updateCondoData();
    }
    
    const formData = new FormData(form);
    formData.append('is_draft', '1');
    
    // Debug: Log semi_detached_data value
    const semiDetachedDataInput = document.getElementById('semi_detached_data');
    if (semiDetachedDataInput) {
        const semiDetachedDataValue = semiDetachedDataInput.value;
        console.log('💾 saveDraft: semi_detached_data value', {
            hasValue: !!semiDetachedDataValue,
            length: semiDetachedDataValue ? semiDetachedDataValue.length : 0,
            preview: semiDetachedDataValue ? semiDetachedDataValue.substring(0, 200) : 'empty'
        });
        // Ensure it's in FormData
        if (semiDetachedDataValue) {
            formData.set('semi_detached_data', semiDetachedDataValue);
        }
    } else {
        console.warn('⚠️ semi_detached_data input not found');
    }
    
    // Debug: Log detached_data value and ALWAYS add it to FormData
    const detachedDataInput = document.getElementById('detached_data');
    if (detachedDataInput) {
        const detachedDataValue = detachedDataInput.value;
        console.log('💾 saveDraft: detached_data value', {
            hasValue: !!detachedDataValue,
            length: detachedDataValue ? detachedDataValue.length : 0,
            preview: detachedDataValue ? detachedDataValue.substring(0, 150) : 'empty'
        });
        
        // ALWAYS remove and re-add to ensure it's the latest value
        if (formData.has('detached_data')) {
            // Remove existing value
            formData.delete('detached_data');
            console.log('🔄 Removed existing detached_data from FormData');
        }
        // Always add the current value
        formData.append('detached_data', detachedDataValue);
        console.log('✅ Added detached_data to FormData (length: ' + detachedDataValue.length + ')');
        
        // Verify it's in FormData
        if (formData.has('detached_data')) {
            const verifyValue = formData.get('detached_data');
            console.log('✅ Verified detached_data in FormData (length: ' + (verifyValue ? verifyValue.length : 0) + ')');
        } else {
            console.error('❌ CRITICAL: detached_data still NOT in FormData after adding!');
        }
    } else {
        console.error('❌ detached_data input element not found');
    }
    
    try {
        console.log('📤 Sending saveDraft request to /seller_panel/listing/api/save_step1.php...');
        const response = await fetch('/seller_panel/listing/api/save_step1.php', {
            method: 'POST',
            body: formData
        });
        
        console.log('📡 Response status:', response.status, response.statusText);
        
        if (!response.ok) {
            const errorText = await response.text();
            console.error('❌ HTTP error:', response.status, errorText);
            throw new Error(`HTTP error! status: ${response.status}`);
        }
        
        const result = await response.json();
        console.log('📥 saveDraft response:', result);
        
        if (result.success) {
            if (result.post_id) {
                sessionStorage.setItem('draft_post_id', result.post_id);
                console.log('✅ Draft saved successfully, post_id:', result.post_id);
                
                // Update form data attribute for file uploads
                const form = document.getElementById('step1Form');
                if (form) {
                    form.dataset.postId = result.post_id;
                }
                
                // Update URL with post_id if not already present
                const urlParams = new URLSearchParams(window.location.search);
                if (!urlParams.has('post_id')) {
                    const newUrl = new URL(window.location.href);
                    newUrl.searchParams.set('post_id', result.post_id);
                    window.history.replaceState({}, '', newUrl);
                }
                
                // Reload parking documents after post_id is set
                setTimeout(() => {
                    loadParkingDocuments();
                }, 500);
            }
            
            if (redirect) {
                window.location.href = '/seller_panel/my_lists.php';
            } else {
                console.log('✅ Draft auto-saved successfully');
            }
        } else {
            console.error('❌ Draft save failed:', result.message || 'Unknown error');
        }
    } catch (error) {
        console.error('❌ Draft save error:', error);
        console.error('Error details:', error.stack);
    }
}

// Make saveDraft globally accessible
window.saveDraft = saveDraft;

/**
 * Animate form elements on load
 */
function animateFormElements() {
    const sections = document.querySelectorAll('.form-section');
    sections.forEach((section, index) => {
        section.style.opacity = '0';
        section.style.transform = 'translateY(20px)';
        
        setTimeout(() => {
            section.style.transition = 'all 0.4s ease';
            section.style.opacity = '1';
            section.style.transform = 'translateY(0)';
        }, 50 * index);
    });
}

// Run animations
setTimeout(animateFormElements, 100);

/**
 * Save Modular/Container form data to localStorage
 */
function saveModularContainerFormData() {
    const mcSection = document.getElementById('modular-container-section');
    if (!mcSection) return;
    
    const selectedPropertyType = document.querySelector('input[name="property_type"]:checked')?.value;
    if (selectedPropertyType !== 'modular_container') {
        return; // Only save if modular_container is selected
    }
    
    const formData = {
        // Text and number inputs
        mc_year_built: document.getElementById('mc_year_built')?.value || '',
        mc_make_model: document.getElementById('mc_make_model')?.value || '',
        mc_width: document.getElementById('mc_width')?.value || '',
        mc_length: document.getElementById('mc_length')?.value || '',
        mc_height: document.getElementById('mc_height')?.value || '',
        mc_legal_description: document.getElementById('mc_legal_description')?.value || '',
        mc_foundation_type: document.getElementById('mc_foundation_type')?.value || '',
        
        // Ownership type specific fields
        mc_legal_description_fee: document.getElementById('mc_legal_description_fee')?.value || '',
        mc_park_name: document.getElementById('mc_park_name')?.value || '',
        mc_lot_number: document.getElementById('mc_lot_number')?.value || '',
        mc_pad_rent: document.getElementById('mc_pad_rent')?.value || '',
        
        // Fee Simple additional fields
        mc_engineer_csa_serial: document.getElementById('mc_engineer_csa_serial')?.value || '',
        mc_relocation_history: document.getElementById('mc_relocation_history')?.value || '',
        mc_fee_services: Array.from(document.querySelectorAll('input[name="mc_fee_services[]"]:checked')).map(cb => cb.value),
        mc_fee_inclusions: Array.from(document.querySelectorAll('input[name="mc_fee_inclusions[]"]:checked')).map(cb => cb.value),
        mc_tiedown_status: document.querySelector('input[name="mc_tiedown_status"]:checked')?.value || '',
        
        // Park/Pad Lease additional fields
        mc_lease_type: document.querySelector('input[name="mc_lease_type"]:checked')?.value || '',
        mc_lease_end_date: document.getElementById('mc_lease_end_date')?.value || '',
        mc_park_approval_required: document.querySelector('input[name="mc_park_approval_required"]:checked')?.value || '',
        mc_park_csa_serial: document.getElementById('mc_park_csa_serial')?.value || '',
        mc_park_services: Array.from(document.querySelectorAll('input[name="mc_park_services[]"]:checked')).map(cb => cb.value),
        mc_park_inclusions: Array.from(document.querySelectorAll('input[name="mc_park_inclusions[]"]:checked')).map(cb => cb.value),
        
        // Radio buttons
        mc_permit_status: document.querySelector('input[name="mc_permit_status"]:checked')?.value || '',
        mc_ownership_type: document.querySelector('input[name="mc_ownership_type"]:checked')?.value || '',
        
        // Checkboxes (services) - get all checked services including custom ones
        mc_services: Array.from(document.querySelectorAll('input[name="mc_services[]"]:checked')).map(cb => cb.value),
        
        // Custom services - get from custom service buttons
        custom_mc_services: [],
        
        // File uploads - save file names only (File objects cannot be stored)
        mc_rpr_file_name: '',
        mc_rpr_file_fee_name: '',
        mc_land_title_file_name: '',
        mc_park_lease_agreement_name: '',
        mc_permit_file_names: [],
        mc_tiedown_file_names: []
    };
    
    // Get custom services from buttons marked as custom
    const customServiceButtons = document.querySelectorAll('.mc-service-button[data-custom="true"]');
    customServiceButtons.forEach(button => {
        const checkbox = button.querySelector('input[type="checkbox"]');
        if (checkbox && checkbox.checked) {
            const serviceName = button.querySelector('span')?.textContent?.trim();
            if (serviceName) {
                formData.custom_mc_services.push(serviceName);
            }
        }
    });
    
    // Save RPR file name if file is selected
    const mcRprFileInput = document.getElementById('mc_rpr_file');
    if (mcRprFileInput && mcRprFileInput.files && mcRprFileInput.files.length > 0) {
        formData.mc_rpr_file_name = mcRprFileInput.files[0].name;
    } else {
        // Check if file is displayed in container (from localStorage restore)
        const mcRprContainer = document.getElementById('mc-rpr-file-container');
        if (mcRprContainer) {
            const fileNameSpan = mcRprContainer.querySelector('.file-name');
            if (fileNameSpan) {
                formData.mc_rpr_file_name = fileNameSpan.textContent.trim();
            }
        }
    }
    
    // Save MC Fee Simple RPR file name
    const mcRprFileFeeInput = document.getElementById('mc_rpr_file_fee');
    if (mcRprFileFeeInput && mcRprFileFeeInput.files && mcRprFileFeeInput.files.length > 0) {
        formData.mc_rpr_file_fee_name = mcRprFileFeeInput.files[0].name;
    } else {
        const mcRprFeeContainer = document.getElementById('mc-rpr-file-fee-container');
        if (mcRprFeeContainer) {
            const fileNameSpan = mcRprFeeContainer.querySelector('.file-name');
            if (fileNameSpan) {
                formData.mc_rpr_file_fee_name = fileNameSpan.textContent.trim();
            }
        }
    }
    
    // Save MC Fee Simple Land Title file name
    const mcLandTitleFileInput = document.getElementById('mc_land_title_file');
    if (mcLandTitleFileInput && mcLandTitleFileInput.files && mcLandTitleFileInput.files.length > 0) {
        formData.mc_land_title_file_name = mcLandTitleFileInput.files[0].name;
    } else {
        const mcLandTitleContainer = document.getElementById('mc-land-title-file-container');
        if (mcLandTitleContainer) {
            const fileNameSpan = mcLandTitleContainer.querySelector('.file-name');
            if (fileNameSpan) {
                formData.mc_land_title_file_name = fileNameSpan.textContent.trim();
            }
        }
    }
    
    // Save MC Park Lease Agreement file name
    const mcParkLeaseAgreementInput = document.getElementById('mc_park_lease_agreement');
    if (mcParkLeaseAgreementInput && mcParkLeaseAgreementInput.files && mcParkLeaseAgreementInput.files.length > 0) {
        formData.mc_park_lease_agreement_name = mcParkLeaseAgreementInput.files[0].name;
    } else {
        const mcParkLeaseContainer = document.getElementById('mc-park-lease-agreement-container');
        if (mcParkLeaseContainer) {
            const fileNameSpan = mcParkLeaseContainer.querySelector('.file-name');
            if (fileNameSpan) {
                formData.mc_park_lease_agreement_name = fileNameSpan.textContent.trim();
            }
        }
    }
    
    // Save MC Tie-down file names
    const mcTiedownFileInput = document.getElementById('mc_tiedown_files');
    if (mcTiedownFileInput && mcTiedownFileInput.files && mcTiedownFileInput.files.length > 0) {
        formData.mc_tiedown_file_names = Array.from(mcTiedownFileInput.files).map(file => file.name);
    } else {
        const mcTiedownContainer = document.getElementById('mc-tiedown-files-container');
        if (mcTiedownContainer) {
            const fileNames = Array.from(mcTiedownContainer.querySelectorAll('.file-name')).map(span => span.textContent.trim());
            formData.mc_tiedown_file_names = fileNames.filter(name => name);
        }
    }
    
    // Save permit file names if files are selected
    const mcPermitFileInput = document.getElementById('mc_permit_files');
    if (mcPermitFileInput && mcPermitFileInput.files && mcPermitFileInput.files.length > 0) {
        formData.mc_permit_file_names = Array.from(mcPermitFileInput.files).map(f => f.name);
    } else {
        // Check if files are displayed in container (from localStorage restore)
        const mcPermitContainer = document.getElementById('mc-permit-files-container');
        if (mcPermitContainer) {
            const fileNameSpans = mcPermitContainer.querySelectorAll('.file-name');
            formData.mc_permit_file_names = Array.from(fileNameSpans).map(span => span.textContent.trim());
        }
    }
    
    // Save to localStorage
    try {
        localStorage.setItem('mc_form_data', JSON.stringify(formData));
        console.log('MC form data saved to localStorage');
    } catch (e) {
        console.error('Error saving MC form data to localStorage:', e);
    }
}

/**
 * Restore Modular/Container form data from localStorage
 */
function restoreModularContainerFormData() {
    const mcSection = document.getElementById('modular-container-section');
    if (!mcSection) return;
    
    const selectedPropertyType = document.querySelector('input[name="property_type"]:checked')?.value;
    if (selectedPropertyType !== 'modular_container') {
        return; // Only restore if modular_container is selected
    }
    
    const savedData = localStorage.getItem('mc_form_data');
    if (!savedData) return;
    
    try {
        const formData = JSON.parse(savedData);
        
        // Restore text and number inputs
        const mcYearBuilt = document.getElementById('mc_year_built');
        if (mcYearBuilt && formData.hasOwnProperty('mc_year_built')) {
            mcYearBuilt.value = formData.mc_year_built || '';
        }
        
        const mcMakeModel = document.getElementById('mc_make_model');
        if (mcMakeModel && formData.hasOwnProperty('mc_make_model')) {
            mcMakeModel.value = formData.mc_make_model || '';
        }
        
        const mcWidth = document.getElementById('mc_width');
        if (mcWidth && formData.hasOwnProperty('mc_width')) {
            mcWidth.value = formData.mc_width || '';
        }
        
        const mcLength = document.getElementById('mc_length');
        if (mcLength && formData.hasOwnProperty('mc_length')) {
            mcLength.value = formData.mc_length || '';
        }
        
        const mcHeight = document.getElementById('mc_height');
        if (mcHeight && formData.hasOwnProperty('mc_height')) {
            mcHeight.value = formData.mc_height || '';
        }
        
        const mcLegalDesc = document.getElementById('mc_legal_description');
        if (mcLegalDesc && formData.hasOwnProperty('mc_legal_description')) {
            mcLegalDesc.value = formData.mc_legal_description || '';
        }
        
        const mcFoundationType = document.getElementById('mc_foundation_type');
        if (mcFoundationType && formData.hasOwnProperty('mc_foundation_type')) {
            mcFoundationType.value = formData.mc_foundation_type || '';
        }
        
        // Restore radio buttons
        if (formData.mc_permit_status) {
            const radio = document.querySelector(`input[name="mc_permit_status"][value="${formData.mc_permit_status}"]`);
            if (radio) {
                radio.checked = true;
                // Trigger change event to show/hide permit upload section
                radio.dispatchEvent(new Event('change'));
            }
        }
        
        // Restore ownership type
        if (formData.mc_ownership_type) {
            const ownershipRadio = document.querySelector(`input[name="mc_ownership_type"][value="${formData.mc_ownership_type}"]`);
            if (ownershipRadio) {
                ownershipRadio.checked = true;
                // Trigger change event to show/hide ownership sections
                if (typeof toggleMCOwnershipSections === 'function') {
                    ownershipRadio.dispatchEvent(new Event('change'));
                }
            }
        }
        
        // Restore ownership-specific fields
        if (formData.mc_legal_description_fee) {
            const field = document.getElementById('mc_legal_description_fee');
            if (field) field.value = formData.mc_legal_description_fee || '';
        }
        
        if (formData.mc_park_name) {
            const field = document.getElementById('mc_park_name');
            if (field) field.value = formData.mc_park_name || '';
        }
        
        if (formData.mc_lot_number) {
            const field = document.getElementById('mc_lot_number');
            if (field) field.value = formData.mc_lot_number || '';
        }
        
        if (formData.mc_pad_rent) {
            const field = document.getElementById('mc_pad_rent');
            if (field) field.value = formData.mc_pad_rent || '';
        }
        
        // Restore Fee Simple additional fields
        if (formData.mc_engineer_csa_serial) {
            const field = document.getElementById('mc_engineer_csa_serial');
            if (field) field.value = formData.mc_engineer_csa_serial || '';
        }
        
        if (formData.mc_relocation_history) {
            const field = document.getElementById('mc_relocation_history');
            if (field) field.value = formData.mc_relocation_history || '';
        }
        
        // Restore Park/Pad Lease additional fields
        if (formData.mc_lease_type) {
            const leaseRadio = document.querySelector(`input[name="mc_lease_type"][value="${formData.mc_lease_type}"]`);
            if (leaseRadio) {
                leaseRadio.checked = true;
                leaseRadio.dispatchEvent(new Event('change'));
            }
        }
        
        if (formData.mc_lease_end_date) {
            const field = document.getElementById('mc_lease_end_date');
            if (field) field.value = formData.mc_lease_end_date || '';
        }
        
        if (formData.mc_park_approval_required) {
            const approvalRadio = document.querySelector(`input[name="mc_park_approval_required"][value="${formData.mc_park_approval_required}"]`);
            if (approvalRadio) {
                approvalRadio.checked = true;
            }
        }
        
        if (formData.mc_park_csa_serial) {
            const field = document.getElementById('mc_park_csa_serial');
            if (field) field.value = formData.mc_park_csa_serial || '';
        }
        
        // Restore MC Fee services and inclusions
        if (formData.mc_fee_services && Array.isArray(formData.mc_fee_services)) {
            formData.mc_fee_services.forEach(service => {
                const checkbox = document.querySelector(`input[name="mc_fee_services[]"][value="${service}"]`);
                if (checkbox) {
                    checkbox.checked = true;
                    const button = checkbox.closest('.mc-fee-service-button');
                    if (button && typeof updateServiceButtonStyle === 'function') {
                        updateServiceButtonStyle(button);
                    }
                }
            });
        }
        
        if (formData.mc_fee_inclusions && Array.isArray(formData.mc_fee_inclusions)) {
            formData.mc_fee_inclusions.forEach(inclusion => {
                const checkbox = document.querySelector(`input[name="mc_fee_inclusions[]"][value="${inclusion}"]`);
                if (checkbox) {
                    checkbox.checked = true;
                    const button = checkbox.closest('.mc-fee-inclusion-button');
                    if (button && typeof updateInclusionButtonStyle === 'function') {
                        updateInclusionButtonStyle(button);
                    }
                }
            });
        }
        
        // Restore MC Park services and inclusions
        if (formData.mc_park_services && Array.isArray(formData.mc_park_services)) {
            formData.mc_park_services.forEach(service => {
                const checkbox = document.querySelector(`input[name="mc_park_services[]"][value="${service}"]`);
                if (checkbox) {
                    checkbox.checked = true;
                    const button = checkbox.closest('.mc-park-service-button');
                    if (button && typeof updateServiceButtonStyle === 'function') {
                        updateServiceButtonStyle(button);
                    }
                }
            });
        }
        
        if (formData.mc_park_inclusions && Array.isArray(formData.mc_park_inclusions)) {
            formData.mc_park_inclusions.forEach(inclusion => {
                const checkbox = document.querySelector(`input[name="mc_park_inclusions[]"][value="${inclusion}"]`);
                if (checkbox) {
                    checkbox.checked = true;
                    const button = checkbox.closest('.mc-park-inclusion-button');
                    if (button && typeof updateInclusionButtonStyle === 'function') {
                        updateInclusionButtonStyle(button);
                    }
                }
            });
        }
        
        // Restore MC Tie-down status
        if (formData.mc_tiedown_status) {
            const tiedownRadio = document.querySelector(`input[name="mc_tiedown_status"][value="${formData.mc_tiedown_status}"]`);
            if (tiedownRadio) {
                tiedownRadio.checked = true;
                tiedownRadio.dispatchEvent(new Event('change'));
            }
        }
        
        // Restore custom services first (they need to be created before standard checkboxes)
        if (formData.custom_mc_services && Array.isArray(formData.custom_mc_services)) {
            formData.custom_mc_services.forEach(serviceName => {
                if (serviceName && typeof addCustomMcService === 'function') {
                    addCustomMcService(serviceName, 'mc-services-container', 'mc-service-other-input', 'mc_services[]');
                }
            });
        }
        
        // Restore checkboxes (services) - including custom ones that were just created
        if (formData.mc_services && Array.isArray(formData.mc_services)) {
            formData.mc_services.forEach(serviceValue => {
                const checkbox = document.querySelector(`input[name="mc_services[]"][value="${serviceValue}"]`);
                if (checkbox) {
                    checkbox.checked = true;
                    // Update visual state using existing function
                    const button = checkbox.closest('.mc-service-button');
                    if (button && typeof updateServiceButtonStyle === 'function') {
                        updateServiceButtonStyle(button);
                    }
                }
            });
        }
        
        // Restore RPR file display (file name only, user will need to re-select file)
        if (formData.mc_rpr_file_name) {
            const mcRprContainer = document.getElementById('mc-rpr-file-container');
            if (mcRprContainer && !mcRprContainer.querySelector('.file-name')) {
                // Create a file-like object for display purposes
                const fileInfo = {
                    name: formData.mc_rpr_file_name
                };
                if (typeof displayMcRprFile === 'function') {
                    displayMcRprFile(fileInfo);
                } else {
                    // Fallback: create display manually
                    const fileBadge = document.createElement('div');
                    fileBadge.style.cssText = `
                        display: inline-flex;
                        align-items: center;
                        gap: 10px;
                        padding: 10px 14px;
                        background: #dcfce7;
                        border: 1px solid #86efac;
                        border-radius: 8px;
                        font-size: 14px;
                        font-weight: 500;
                        color: #166534;
                        transition: all 0.2s ease;
                        max-width: 100%;
                    `;
                    fileBadge.innerHTML = `
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink: 0;">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                            <polyline points="14 2 14 8 20 8"/>
                        </svg>
                        <span class="file-name" style="flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: #166534;">${escapeHtml(formData.mc_rpr_file_name)}</span>
                        <button type="button" class="mc-rpr-delete-btn" style="
                            display: inline-flex;
                            align-items: center;
                            justify-content: center;
                            width: 24px;
                            height: 24px;
                            padding: 0;
                            margin-left: 8px;
                            background: #fee2e2;
                            border: none;
                            border-radius: 6px;
                            color: #dc2626;
                            font-size: 18px;
                            font-weight: 600;
                            line-height: 1;
                            cursor: pointer;
                            transition: all 0.2s ease;
                            flex-shrink: 0;
                        " onmouseover="this.style.background='#fecaca'; this.style.transform='scale(1.1)';" onmouseout="this.style.background='#fee2e2'; this.style.transform='scale(1)';" onclick="if (typeof removeMcRprFile === 'function') removeMcRprFile(); else { this.closest('div').remove(); saveModularContainerFormData(); }">
                            ×
                        </button>
                    `;
                    mcRprContainer.appendChild(fileBadge);
                }
            }
        }
        
        // Restore MC Fee Simple RPR file display
        if (formData.mc_rpr_file_fee_name) {
            const mcRprFeeContainer = document.getElementById('mc-rpr-file-fee-container');
            if (mcRprFeeContainer && !mcRprFeeContainer.querySelector('.file-name')) {
                const fileInfo = { name: formData.mc_rpr_file_fee_name };
                if (typeof displayMcRprFileFee === 'function') {
                    displayMcRprFileFee(fileInfo);
                } else {
                    // Fallback display
                    const fileBadge = document.createElement('div');
                    fileBadge.style.cssText = `
                        display: inline-flex;
                        align-items: center;
                        gap: 10px;
                        padding: 10px 14px;
                        background: #dcfce7;
                        border: 1px solid #86efac;
                        border-radius: 8px;
                        font-size: 14px;
                        font-weight: 500;
                        color: #166534;
                    `;
                    fileBadge.innerHTML = `
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                            <polyline points="14 2 14 8 20 8"/>
                        </svg>
                        <span class="file-name">${escapeHtml(formData.mc_rpr_file_fee_name)}</span>
                        <button type="button" onclick="if (typeof removeMcRprFileFee === 'function') removeMcRprFileFee(); else { this.closest('div').remove(); saveModularContainerFormData(); }" style="background: #fee2e2; border: none; border-radius: 6px; color: #dc2626; width: 24px; height: 24px; cursor: pointer;">×</button>
                    `;
                    mcRprFeeContainer.appendChild(fileBadge);
                }
            }
        }
        
        // Restore MC Fee Simple Land Title file display
        if (formData.mc_land_title_file_name) {
            const mcLandTitleContainer = document.getElementById('mc-land-title-file-container');
            if (mcLandTitleContainer && !mcLandTitleContainer.querySelector('.file-name')) {
                const fileInfo = { name: formData.mc_land_title_file_name };
                if (typeof displayMcLandTitleFile === 'function') {
                    displayMcLandTitleFile(fileInfo);
                } else {
                    // Fallback display
                    const fileBadge = document.createElement('div');
                    fileBadge.style.cssText = `
                        display: inline-flex;
                        align-items: center;
                        gap: 10px;
                        padding: 10px 14px;
                        background: #dcfce7;
                        border: 1px solid #86efac;
                        border-radius: 8px;
                        font-size: 14px;
                        font-weight: 500;
                        color: #166534;
                    `;
                    fileBadge.innerHTML = `
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                            <polyline points="14 2 14 8 20 8"/>
                        </svg>
                        <span class="file-name">${escapeHtml(formData.mc_land_title_file_name)}</span>
                        <button type="button" onclick="if (typeof removeMcLandTitleFile === 'function') removeMcLandTitleFile(); else { this.closest('div').remove(); saveModularContainerFormData(); }" style="background: #fee2e2; border: none; border-radius: 6px; color: #dc2626; width: 24px; height: 24px; cursor: pointer;">×</button>
                    `;
                    mcLandTitleContainer.appendChild(fileBadge);
                }
            }
        }
        
        // Restore MC Park Lease Agreement file display
        if (formData.mc_park_lease_agreement_name) {
            const mcParkLeaseContainer = document.getElementById('mc-park-lease-agreement-container');
            if (mcParkLeaseContainer && !mcParkLeaseContainer.querySelector('.file-name')) {
                const fileInfo = { name: formData.mc_park_lease_agreement_name };
                if (typeof displayMcParkLeaseAgreement === 'function') {
                    displayMcParkLeaseAgreement(fileInfo);
                } else {
                    // Fallback display
                    const fileBadge = document.createElement('div');
                    fileBadge.style.cssText = `
                        display: inline-flex;
                        align-items: center;
                        gap: 10px;
                        padding: 10px 14px;
                        background: #dcfce7;
                        border: 1px solid #86efac;
                        border-radius: 8px;
                        font-size: 14px;
                        font-weight: 500;
                        color: #166534;
                    `;
                    fileBadge.innerHTML = `
                        <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                            <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                            <polyline points="14 2 14 8 20 8"/>
                        </svg>
                        <span class="file-name">${escapeHtml(formData.mc_park_lease_agreement_name)}</span>
                        <button type="button" onclick="if (typeof removeMcParkLeaseAgreement === 'function') removeMcParkLeaseAgreement(); else { this.closest('div').remove(); saveModularContainerFormData(); }" style="background: #fee2e2; border: none; border-radius: 6px; color: #dc2626; width: 24px; height: 24px; cursor: pointer;">×</button>
                    `;
                    mcParkLeaseContainer.appendChild(fileBadge);
                }
            }
        }
        
        // Restore MC Tie-down files display
        if (formData.mc_tiedown_file_names && Array.isArray(formData.mc_tiedown_file_names) && formData.mc_tiedown_file_names.length > 0) {
            const mcTiedownContainer = document.getElementById('mc-tiedown-files-container');
            if (mcTiedownContainer && mcTiedownContainer.children.length === 0) {
                if (typeof window.tiedownFiles !== 'undefined' && window.tiedownFiles.mc) {
                    window.tiedownFiles.mc = [];
                    formData.mc_tiedown_file_names.forEach(fileName => {
                        const fileInfo = { name: fileName };
                        if (typeof updateTiedownFilesDisplay === 'function') {
                            // Add to tiedownFiles array for display
                            window.tiedownFiles.mc.push(fileInfo);
                        }
                    });
                    if (typeof updateTiedownFilesDisplay === 'function') {
                        updateTiedownFilesDisplay('mc-tiedown-files-container', window.tiedownFiles.mc);
                    }
                }
            }
        }
        
        // Restore permit files display (file names only, user will need to re-select files)
        if (formData.mc_permit_file_names && Array.isArray(formData.mc_permit_file_names) && formData.mc_permit_file_names.length > 0) {
            const mcPermitContainer = document.getElementById('mc-permit-files-container');
            if (mcPermitContainer && mcPermitContainer.children.length === 0) {
                // Check if tiedownFiles.mc exists (from step1.php)
                if (typeof window.tiedownFiles !== 'undefined' && window.tiedownFiles.mc) {
                    // Clear existing and restore file names
                    window.tiedownFiles.mc = [];
                    formData.mc_permit_file_names.forEach(fileName => {
                        const fileInfo = { name: fileName };
                        window.tiedownFiles.mc.push(fileInfo);
                    });
                    if (typeof updateTiedownFilesDisplay === 'function') {
                        updateTiedownFilesDisplay('mc-permit-files-container', window.tiedownFiles.mc);
                    }
                } else {
                    // Fallback: create display manually
                    formData.mc_permit_file_names.forEach((fileName, index) => {
                        const fileBadge = document.createElement('div');
                        fileBadge.style.cssText = `
                            display: inline-flex;
                            align-items: center;
                            gap: 10px;
                            padding: 10px 14px;
                            background: #dcfce7;
                            border: 1px solid #86efac;
                            border-radius: 8px;
                            font-size: 14px;
                            font-weight: 500;
                            color: #166534;
                            transition: all 0.2s ease;
                            max-width: 100%;
                        `;
                        fileBadge.innerHTML = `
                            <svg width="18" height="18" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" style="flex-shrink: 0;">
                                <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                                <polyline points="14 2 14 8 20 8"/>
                            </svg>
                            <span class="file-name" style="flex: 1; overflow: hidden; text-overflow: ellipsis; white-space: nowrap; color: #166534;">${escapeHtml(fileName)}</span>
                            <button type="button" class="tiedown-file-delete-btn" data-file-index="${index}" style="
                                display: inline-flex;
                                align-items: center;
                                justify-content: center;
                                width: 24px;
                                height: 24px;
                                padding: 0;
                                margin-left: 8px;
                                background: #fee2e2;
                                border: none;
                                border-radius: 6px;
                                color: #dc2626;
                                font-size: 18px;
                                font-weight: 600;
                                line-height: 1;
                                cursor: pointer;
                                transition: all 0.2s ease;
                                flex-shrink: 0;
                            " onmouseover="this.style.background='#fecaca'; this.style.transform='scale(1.1)';" onmouseout="this.style.background='#fee2e2'; this.style.transform='scale(1)';" onclick="this.closest('div').remove(); saveModularContainerFormData();">
                                ×
                            </button>
                        `;
                        mcPermitContainer.appendChild(fileBadge);
                    });
                }
            }
        }
        
        // Update modular container data after restoration
        if (typeof updateModularContainerData === 'function') {
            setTimeout(() => updateModularContainerData(), 100);
        }
        
        console.log('MC form data restored from localStorage');
    } catch (error) {
        console.error('Error restoring MC form data:', error);
    }
}

// Helper function to escape HTML
function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}

/**
 * Initialize Modular/Container form localStorage functionality
 */
function initializeModularContainerLocalStorage() {
    const mcSection = document.getElementById('modular-container-section');
    if (!mcSection) return;
    
    // Get all form fields
    const fields = [
        'mc_year_built',
        'mc_make_model',
        'mc_width',
        'mc_length',
        'mc_height',
        'mc_legal_description',
        'mc_foundation_type',
        'mc_legal_description_fee',
        'mc_park_name',
        'mc_lot_number',
        'mc_pad_rent',
        'mc_engineer_csa_serial',
        'mc_relocation_history',
        'mc_lease_end_date',
        'mc_park_csa_serial'
    ];
    
    // Add event listeners to text/number inputs
    fields.forEach(fieldId => {
        const field = document.getElementById(fieldId);
        if (field) {
            // Use a wrapper to avoid duplicate listeners
            const saveHandler = () => {
                saveModularContainerFormData();
                // Also call updateModularContainerData if it exists
                if (typeof updateModularContainerData === 'function') {
                    updateModularContainerData();
                }
            };
            field.addEventListener('input', saveHandler);
            field.addEventListener('change', saveHandler);
        }
    });
    
    // Add event listeners to radio buttons
    const permitRadios = document.querySelectorAll('input[name="mc_permit_status"]');
    permitRadios.forEach(radio => {
        radio.addEventListener('change', () => {
            saveModularContainerFormData();
            if (typeof updateModularContainerData === 'function') {
                updateModularContainerData();
            }
        });
    });
    
    // Add event listeners to MC ownership type radio buttons
    const mcOwnershipRadios = document.querySelectorAll('input[name="mc_ownership_type"]');
    mcOwnershipRadios.forEach(radio => {
        radio.addEventListener('change', () => {
            saveModularContainerFormData();
            if (typeof updateModularContainerData === 'function') {
                updateModularContainerData();
            }
        });
    });
    
    // Add event listeners to MC lease type radio buttons
    const mcLeaseTypeRadios = document.querySelectorAll('input[name="mc_lease_type"]');
    mcLeaseTypeRadios.forEach(radio => {
        radio.addEventListener('change', () => {
            saveModularContainerFormData();
            if (typeof updateModularContainerData === 'function') {
                updateModularContainerData();
            }
        });
    });
    
    // Add event listeners to MC park approval radio buttons
    const mcApprovalRadios = document.querySelectorAll('input[name="mc_park_approval_required"]');
    mcApprovalRadios.forEach(radio => {
        radio.addEventListener('change', () => {
            saveModularContainerFormData();
            if (typeof updateModularContainerData === 'function') {
                updateModularContainerData();
            }
        });
    });
    
    // Add event listeners to MC tiedown status radio buttons
    const mcTiedownRadios = document.querySelectorAll('input[name="mc_tiedown_status"]');
    mcTiedownRadios.forEach(radio => {
        radio.addEventListener('change', () => {
            saveModularContainerFormData();
            if (typeof updateModularContainerData === 'function') {
                updateModularContainerData();
            }
        });
    });
    
    // Add event listeners to checkboxes (use event delegation to catch dynamically added ones)
    const mcServicesContainer = document.getElementById('mc-services-container');
    if (mcServicesContainer) {
        // Use MutationObserver to catch dynamically added checkboxes
        const observer = new MutationObserver(() => {
            const serviceCheckboxes = document.querySelectorAll('input[name="mc_services[]"]');
            serviceCheckboxes.forEach(checkbox => {
                if (!checkbox.hasAttribute('data-save-listener')) {
                    checkbox.setAttribute('data-save-listener', 'true');
                    checkbox.addEventListener('change', () => {
                        saveModularContainerFormData();
                        if (typeof updateModularContainerData === 'function') {
                            updateModularContainerData();
                        }
                    });
                }
            });
        });
        
        observer.observe(mcServicesContainer, { childList: true, subtree: true });
        
        // Also add listeners to existing checkboxes
        document.querySelectorAll('input[name="mc_services[]"]').forEach(checkbox => {
            if (!checkbox.hasAttribute('data-save-listener')) {
                checkbox.setAttribute('data-save-listener', 'true');
                checkbox.addEventListener('change', () => {
                    saveModularContainerFormData();
                    if (typeof updateModularContainerData === 'function') {
                        updateModularContainerData();
                    }
                });
            }
        });
    }
    
    // Add event listeners to MC Fee Simple services and inclusions
    const mcFeeServicesContainer = document.getElementById('mc-fee-services-container');
    if (mcFeeServicesContainer) {
        const feeServiceObserver = new MutationObserver(() => {
            const feeServiceCheckboxes = document.querySelectorAll('input[name="mc_fee_services[]"]');
            feeServiceCheckboxes.forEach(checkbox => {
                if (!checkbox.hasAttribute('data-save-listener')) {
                    checkbox.setAttribute('data-save-listener', 'true');
                    checkbox.addEventListener('change', () => {
                        saveModularContainerFormData();
                        if (typeof updateModularContainerData === 'function') {
                            updateModularContainerData();
                        }
                    });
                }
            });
        });
        feeServiceObserver.observe(mcFeeServicesContainer, { childList: true, subtree: true });
        
        document.querySelectorAll('input[name="mc_fee_services[]"]').forEach(checkbox => {
            if (!checkbox.hasAttribute('data-save-listener')) {
                checkbox.setAttribute('data-save-listener', 'true');
                checkbox.addEventListener('change', () => {
                    saveModularContainerFormData();
                    if (typeof updateModularContainerData === 'function') {
                        updateModularContainerData();
                    }
                });
            }
        });
    }
    
    const mcFeeInclusionsContainer = document.getElementById('mc-fee-inclusions-container');
    if (mcFeeInclusionsContainer) {
        const feeInclusionObserver = new MutationObserver(() => {
            const feeInclusionCheckboxes = document.querySelectorAll('input[name="mc_fee_inclusions[]"]');
            feeInclusionCheckboxes.forEach(checkbox => {
                if (!checkbox.hasAttribute('data-save-listener')) {
                    checkbox.setAttribute('data-save-listener', 'true');
                    checkbox.addEventListener('change', () => {
                        saveModularContainerFormData();
                        if (typeof updateModularContainerData === 'function') {
                            updateModularContainerData();
                        }
                    });
                }
            });
        });
        feeInclusionObserver.observe(mcFeeInclusionsContainer, { childList: true, subtree: true });
        
        document.querySelectorAll('input[name="mc_fee_inclusions[]"]').forEach(checkbox => {
            if (!checkbox.hasAttribute('data-save-listener')) {
                checkbox.setAttribute('data-save-listener', 'true');
                checkbox.addEventListener('change', () => {
                    saveModularContainerFormData();
                    if (typeof updateModularContainerData === 'function') {
                        updateModularContainerData();
                    }
                });
            }
        });
    }
    
    // Add event listeners to MC Park services and inclusions
    const mcParkServicesContainer = document.getElementById('mc-park-services-container');
    if (mcParkServicesContainer) {
        const parkServiceObserver = new MutationObserver(() => {
            const parkServiceCheckboxes = document.querySelectorAll('input[name="mc_park_services[]"]');
            parkServiceCheckboxes.forEach(checkbox => {
                if (!checkbox.hasAttribute('data-save-listener')) {
                    checkbox.setAttribute('data-save-listener', 'true');
                    checkbox.addEventListener('change', () => {
                        saveModularContainerFormData();
                        if (typeof updateModularContainerData === 'function') {
                            updateModularContainerData();
                        }
                    });
                }
            });
        });
        parkServiceObserver.observe(mcParkServicesContainer, { childList: true, subtree: true });
        
        document.querySelectorAll('input[name="mc_park_services[]"]').forEach(checkbox => {
            if (!checkbox.hasAttribute('data-save-listener')) {
                checkbox.setAttribute('data-save-listener', 'true');
                checkbox.addEventListener('change', () => {
                    saveModularContainerFormData();
                    if (typeof updateModularContainerData === 'function') {
                        updateModularContainerData();
                    }
                });
            }
        });
    }
    
    const mcParkInclusionsContainer = document.getElementById('mc-park-inclusions-container');
    if (mcParkInclusionsContainer) {
        const parkInclusionObserver = new MutationObserver(() => {
            const parkInclusionCheckboxes = document.querySelectorAll('input[name="mc_park_inclusions[]"]');
            parkInclusionCheckboxes.forEach(checkbox => {
                if (!checkbox.hasAttribute('data-save-listener')) {
                    checkbox.setAttribute('data-save-listener', 'true');
                    checkbox.addEventListener('change', () => {
                        saveModularContainerFormData();
                        if (typeof updateModularContainerData === 'function') {
                            updateModularContainerData();
                        }
                    });
                }
            });
        });
        parkInclusionObserver.observe(mcParkInclusionsContainer, { childList: true, subtree: true });
        
        document.querySelectorAll('input[name="mc_park_inclusions[]"]').forEach(checkbox => {
            if (!checkbox.hasAttribute('data-save-listener')) {
                checkbox.setAttribute('data-save-listener', 'true');
                checkbox.addEventListener('change', () => {
                    saveModularContainerFormData();
                    if (typeof updateModularContainerData === 'function') {
                        updateModularContainerData();
                    }
                });
            }
        });
    }
    
    // Add event listeners to file inputs
    const mcRprFileInput = document.getElementById('mc_rpr_file');
    if (mcRprFileInput) {
        mcRprFileInput.addEventListener('change', () => {
            saveModularContainerFormData();
        });
    }
    
    const mcPermitFileInput = document.getElementById('mc_permit_files');
    if (mcPermitFileInput) {
        mcPermitFileInput.addEventListener('change', () => {
            saveModularContainerFormData();
        });
    }
    
    // Add event listeners to MC Fee Simple file inputs
    const mcRprFileFeeInput = document.getElementById('mc_rpr_file_fee');
    if (mcRprFileFeeInput) {
        mcRprFileFeeInput.addEventListener('change', () => {
            saveModularContainerFormData();
        });
    }
    
    const mcLandTitleFileInput = document.getElementById('mc_land_title_file');
    if (mcLandTitleFileInput) {
        mcLandTitleFileInput.addEventListener('change', () => {
            saveModularContainerFormData();
        });
    }
    
    const mcTiedownFileInput = document.getElementById('mc_tiedown_files');
    if (mcTiedownFileInput) {
        mcTiedownFileInput.addEventListener('change', () => {
            saveModularContainerFormData();
        });
    }
    
    // Add event listeners to MC Park file inputs
    const mcParkLeaseAgreementInput = document.getElementById('mc_park_lease_agreement');
    if (mcParkLeaseAgreementInput) {
        mcParkLeaseAgreementInput.addEventListener('change', () => {
            saveModularContainerFormData();
        });
    }
    
    // Watch for file deletions in containers
    const mcRprContainer = document.getElementById('mc-rpr-file-container');
    if (mcRprContainer) {
        const rprObserver = new MutationObserver(() => {
            saveModularContainerFormData();
        });
        rprObserver.observe(mcRprContainer, { childList: true });
    }
    
    const mcPermitContainer = document.getElementById('mc-permit-files-container');
    if (mcPermitContainer) {
        const permitObserver = new MutationObserver(() => {
            saveModularContainerFormData();
        });
        permitObserver.observe(mcPermitContainer, { childList: true });
    }
    
    // Watch for property type changes to restore data when modular_container is selected
    const propertyTypeRadios = document.querySelectorAll('input[name="property_type"]');
    propertyTypeRadios.forEach(radio => {
        radio.addEventListener('change', () => {
            const selectedType = document.querySelector('input[name="property_type"]:checked')?.value;
            if (selectedType === 'modular_container') {
                // Wait a bit for the section to be shown
                setTimeout(() => {
                    restoreModularContainerFormData();
                }, 100);
            }
        });
    });
    
    // Restore data on page load if modular_container is already selected
    const selectedPropertyType = document.querySelector('input[name="property_type"]:checked')?.value;
    if (selectedPropertyType === 'modular_container') {
        setTimeout(() => {
            restoreModularContainerFormData();
        }, 500);
    }
}

// Initialize when DOM is ready
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', initializeModularContainerLocalStorage);
} else {
    // DOM is already loaded
    setTimeout(initializeModularContainerLocalStorage, 500);
}

// File upload functionality for parking documents
document.addEventListener('DOMContentLoaded', function() {
    // Initialize file upload handlers for parking documents
    // Note: There may be multiple inputs with same ID (one in Condo section, one in Townhouse section)
    // So we use querySelectorAll to get all of them
    const parkingTitleDocs = document.querySelectorAll('input[id="condo_parking_title_doc"]');
    const parkingLeaseDocs = document.querySelectorAll('input[id="condo_parking_lease_doc"]');
    
    parkingTitleDocs.forEach(input => {
        input.addEventListener('change', function() {
            handleParkingFileUpload(this, 'condo_parking_title');
        });
    });
    
    parkingLeaseDocs.forEach(input => {
        input.addEventListener('change', function() {
            handleParkingFileUpload(this, 'condo_parking_lease');
        });
    });
    
    // Load existing files on page load (with delay to ensure post_id is available)
    setTimeout(() => {
        loadParkingDocuments();
    }, 1000);
    
    // Also try loading after a longer delay in case post_id is set later
    setTimeout(() => {
        loadParkingDocuments();
    }, 3000);
});

// Handle parking file upload
async function handleParkingFileUpload(input, documentType) {
    const file = input.files[0];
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
    
    // Get post_id from URL or form
    const urlParams = new URLSearchParams(window.location.search);
    let postId = urlParams.get('post_id');
    if (!postId) {
        // Try to get from form data attribute
        const form = document.getElementById('step1Form');
        if (form && form.dataset.postId) {
            postId = form.dataset.postId;
        }
    }
    if (!postId) {
        // Try to get from sessionStorage
        postId = sessionStorage.getItem('draft_post_id');
    }
    
    if (!postId) {
        alert('Please save the form first before uploading files.');
        input.value = '';
        return;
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
                    </svg>
                    <span>Click to upload PDF</span>
                    <small>or drag and drop</small>
                `;
                uploadArea.style.pointerEvents = 'auto';
                uploadArea.style.opacity = '1';
            }
            
            // Add badge
            const fileName = data.filename || data.original_filename || file.name;
            const docId = data.file_id || data.id || data.document_id;
            
            if (docId) {
                const containerIdMap = {
                    'condo_parking_title': 'condoParkingTitleFilesContainer',
                    'condo_parking_lease': 'condoParkingLeaseFilesContainer'
                };
                
                const containerId = containerIdMap[documentType];
                if (containerId) {
                    // Add to all containers with this ID (Condo section and Townhouse section)
                    const containers = document.querySelectorAll(`#${containerId}`);
                    containers.forEach(container => {
                        // Check if badge already exists (prevent duplicates)
                        const existingBadge = container.querySelector(`[data-doc-id="${docId}"]`);
                        if (!existingBadge) {
                            const badge = createParkingFileBadge(docId, fileName, documentType);
                            container.appendChild(badge);
                        }
                    });
                }
            }
        } else {
            let errorMsg = 'Upload failed: ' + (data.message || 'Unknown error');
            alert(errorMsg);
            if (uploadArea && uploadContent) {
                uploadContent.innerHTML = `
                    <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                        <polyline points="14 2 14 8 20 8"/>
                    </svg>
                    <span>Click to upload PDF</span>
                    <small>or drag and drop</small>
                `;
                uploadArea.style.pointerEvents = 'auto';
                uploadArea.style.opacity = '1';
            }
        }
    } catch (error) {
        console.error('Upload error:', error);
        alert('An error occurred during upload.');
        if (uploadArea && uploadContent) {
            uploadContent.innerHTML = `
                <svg width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"/>
                    <polyline points="14 2 14 8 20 8"/>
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

// Create file badge for parking documents
function createParkingFileBadge(docId, fileName, documentType) {
    const badge = document.createElement('div');
    badge.className = 'uploaded-file-badge';
    badge.setAttribute('data-doc-id', docId);
    
    badge.style.cssText = `
        display: inline-flex;
        align-items: center;
        gap: 10px;
        padding: 10px 14px;
        background: #ffffff;
        border: 1px solid #e5e7eb;
        border-radius: 8px;
        font-size: 14px;
        font-weight: 500;
        color: #166534;
        transition: all 0.2s ease;
        max-width: 100%;
        margin-top: 8px;
    `;
    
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
        <button type="button" class="btn-delete-file" data-doc-id="${docId}" data-document-type="${documentType}" onclick="deleteParkingFile(this)" style="
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 24px;
            height: 24px;
            padding: 0;
            margin-left: 8px;
            background: #fee2e2;
            border: none;
            border-radius: 4px;
            color: #dc2626;
            cursor: pointer;
            font-size: 18px;
            line-height: 1;
            transition: all 0.2s;
        " onmouseover="this.style.background='#fecaca'; this.style.color='#991b1b';" onmouseout="this.style.background='#fee2e2'; this.style.color='#dc2626';" title="Delete file">×</button>
    `;
    
    return badge;
}

// Delete parking file
async function deleteParkingFile(button) {
    if (!confirm('Delete this document?')) {
        return;
    }
    
    const docId = button.getAttribute('data-doc-id');
    const documentType = button.getAttribute('data-document-type');
    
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
            // Remove badge from DOM
            const badge = button.closest('.uploaded-file-badge');
            if (badge) {
                badge.remove();
            }
        } else {
            alert('Delete failed: ' + (data.message || 'Unknown error'));
        }
    } catch (error) {
        console.error('Delete error:', error);
        alert('An error occurred during deletion.');
    }
}

// Load existing parking documents
async function loadParkingDocuments() {
    const urlParams = new URLSearchParams(window.location.search);
    let postId = urlParams.get('post_id');
    if (!postId) {
        const form = document.getElementById('step1Form');
        if (form && form.dataset.postId) {
            postId = form.dataset.postId;
        }
    }
    if (!postId) {
        postId = sessionStorage.getItem('draft_post_id');
    }
    
    if (!postId) {
        console.log('⚠️ loadParkingDocuments: No post_id found, skipping file load');
        return;
    }
    
    console.log('📂 loadParkingDocuments: Loading files for post_id:', postId);
    
    try {
        // Get all legal papers (without document_type filter to get all parking documents)
        const response = await fetch(`../legal_papers/get_rpr_title_insurance_api.php?post_id=${postId}`);
        const data = await response.json();
        
        console.log('📥 loadParkingDocuments: API response:', data);
        
        if (data.success && data.documents) {
            console.log('📄 loadParkingDocuments: Found', data.documents.length, 'documents');
            
            data.documents.forEach(doc => {
                console.log('📄 Processing document:', doc.document_type, 'ID:', doc.id, 'Filename:', doc.original_filename);
                
                if (doc.document_type === 'condo_parking_title') {
                    // Add to all containers with this ID (Condo section and Townhouse section)
                    const containers = document.querySelectorAll('#condoParkingTitleFilesContainer');
                    console.log('📦 Found', containers.length, 'condoParkingTitleFilesContainer(s)');
                    
                    containers.forEach(container => {
                        // Check if badge already exists (prevent duplicates)
                        const existingBadge = container.querySelector(`[data-doc-id="${doc.id}"]`);
                        if (!existingBadge) {
                            const fileName = doc.original_filename || doc.filename || 'Document';
                            const badge = createParkingFileBadge(doc.id, fileName, 'condo_parking_title');
                            container.appendChild(badge);
                            console.log('✅ Added parking title badge:', fileName);
                        } else {
                            console.log('⏭️ Badge already exists for doc_id:', doc.id);
                        }
                    });
                } else if (doc.document_type === 'condo_parking_lease') {
                    // Add to all containers with this ID (Condo section and Townhouse section)
                    const containers = document.querySelectorAll('#condoParkingLeaseFilesContainer');
                    console.log('📦 Found', containers.length, 'condoParkingLeaseFilesContainer(s)');
                    
                    containers.forEach(container => {
                        // Check if badge already exists (prevent duplicates)
                        const existingBadge = container.querySelector(`[data-doc-id="${doc.id}"]`);
                        if (!existingBadge) {
                            const fileName = doc.original_filename || doc.filename || 'Document';
                            const badge = createParkingFileBadge(doc.id, fileName, 'condo_parking_lease');
                            container.appendChild(badge);
                            console.log('✅ Added parking lease badge:', fileName);
                        } else {
                            console.log('⏭️ Badge already exists for doc_id:', doc.id);
                        }
                    });
                }
            });
        } else {
            console.log('⚠️ loadParkingDocuments: No documents found or API returned error');
        }
    } catch (error) {
        console.error('❌ Error loading parking documents:', error);
    }
}

// Escape HTML helper
function escapeHtml(text) {
    const div = document.createElement('div');
    div.textContent = text;
    return div.innerHTML;
}


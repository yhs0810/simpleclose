// Edit Post JavaScript
document.addEventListener('DOMContentLoaded', function() {
    // Initialize Address Autocomplete
    initializeAddressAutocomplete();
    
    // Dropdown menu toggle
    window.toggleDropdown = function() {
        const dropdown = document.getElementById('userDropdown');
        if (dropdown) {
            dropdown.classList.toggle('show');
        }
    };

    // Image deletion functionality
    window.deleteImage = function(imageId) {
        const imageItem = document.querySelector(`[data-image-id="${imageId}"]`);
        
        // Check if image is already marked for deletion
        const isMarkedForDeletion = imageItem && imageItem.style.opacity === '0.5';
        
        if (isMarkedForDeletion) {
            // Undo deletion
            if (confirm('Undo deletion of this image?')) {
                // Remove the hidden input
                const hiddenInputs = document.querySelectorAll('input[name="delete_images[]"]');
                hiddenInputs.forEach(input => {
                    if (input.value === imageId) {
                        input.remove();
                    }
                });
                
                // Restore image display
                imageItem.style.opacity = '1';
                imageItem.style.pointerEvents = 'auto';
                const badge = imageItem.querySelector('div[style*="Will be deleted"]');
                if (badge) {
                    badge.remove();
                }
            }
            return;
        }
        
        // Count current images
        const currentImageCount = document.querySelectorAll('.current-image-item').length;
        const newImageCount = window.allSelectedFiles ? window.allSelectedFiles.length : 0;
        const deletedImageCount = document.querySelectorAll('input[name="delete_images[]"]').length;
        
        // Calculate final count after this deletion
        const finalCount = currentImageCount - deletedImageCount - 1 + newImageCount;
        
        if (finalCount < 5) {
            alert(`Cannot delete image. A minimum of 5 images is required.\n\nCurrent: ${currentImageCount} images\nNew: ${newImageCount} images\nAlready marked for deletion: ${deletedImageCount}\nFinal after deletion: ${finalCount}`);
            return;
        }
        
        if (confirm('Are you sure you want to delete this image?')) {
            // Add hidden input for deleted image
            const form = document.querySelector('form');
            const hiddenInput = document.createElement('input');
            hiddenInput.type = 'hidden';
            hiddenInput.name = 'delete_images[]';
            hiddenInput.value = imageId;
            hiddenInput.setAttribute('data-image-id', imageId);
            form.appendChild(hiddenInput);
            
            // Mark image for deletion
            if (imageItem) {
                imageItem.style.opacity = '0.5';
                imageItem.style.pointerEvents = 'auto';
                imageItem.style.cursor = 'pointer';
                const badge = document.createElement('div');
                badge.style.cssText = 'position: absolute; top: 50%; left: 50%; transform: translate(-50%, -50%); background: rgba(220, 53, 69, 0.9); color: white; padding: 8px 16px; border-radius: 4px; font-weight: bold; z-index: 10; cursor: pointer;';
                badge.textContent = 'Will be deleted (Click to undo)';
                imageItem.style.position = 'relative';
                imageItem.appendChild(badge);
            }
        }
    };

    // Set main image functionality
    window.setMainImage = function(imageId, postId) {
        if (confirm('Set this image as the main image?')) {
            const formData = new FormData();
            formData.append('action', 'set_main_image');
            formData.append('image_id', imageId);
            formData.append('post_id', postId);

            fetch('edit_post.php?id=' + postId, {
                method: 'POST',
                body: formData
            })
            .then(response => response.json())
            .then(data => {
                if (data.success) {
                    // Update UI to show new main image
                    updateMainImageUI(imageId);
                    alert('Main image updated successfully!');
                } else {
                    alert('Error: ' + data.message);
                }
            })
            .catch(error => {
                console.error('Error:', error);
                alert('An error occurred while updating the main image.');
            });
        }
    };

    // Update UI after setting main image
    function updateMainImageUI(newMainImageId) {
        // Remove "Main Image" badge from all existing images
        document.querySelectorAll('.current-image-item .main-image-badge').forEach(badge => {
            badge.remove();
        });
        
        // Add "Set as Main" buttons to all existing images
        document.querySelectorAll('.current-image-item').forEach(item => {
            const imageContainer = item.querySelector('.image-container');
            const existingBtn = imageContainer.querySelector('.set-main-image-btn');
            if (!existingBtn) {
                const imageId = item.getAttribute('data-image-id');
                const postId = item.getAttribute('data-post-id');
                const setMainBtn = document.createElement('button');
                setMainBtn.type = 'button';
                setMainBtn.className = 'set-main-image-btn';
                setMainBtn.onclick = () => setMainImage(imageId, postId);
                setMainBtn.textContent = 'Set as Main';
                imageContainer.appendChild(setMainBtn);
            }
        });
        
        // Remove new image main selection
        const newMainImageInput = document.querySelector('input[name="new_main_image"]');
        if (newMainImageInput) {
            newMainImageInput.remove();
        }
        mainImageFileName = null;
        
        // Refresh new images preview to remove "Main Image (New)" badge
        if (window.allSelectedFiles && window.allSelectedFiles.length > 0 && typeof window.showAllImagePreviews === 'function') {
            window.showAllImagePreviews(window.allSelectedFiles);
        }
        
        // Add "Main Image" badge to the new main image (existing image)
        const newMainImageItem = document.querySelector(`[data-image-id="${newMainImageId}"]`);
        if (newMainImageItem) {
            const imageContainer = newMainImageItem.querySelector('.image-container');
            const setMainBtn = imageContainer.querySelector('.set-main-image-btn');
            if (setMainBtn) {
                setMainBtn.remove();
            }
            const mainBadge = document.createElement('div');
            mainBadge.className = 'main-image-badge';
            mainBadge.textContent = 'Main Image';
            imageContainer.appendChild(mainBadge);
        }
    }

    // Close dropdown when clicking outside
    document.addEventListener('click', function(event) {
        const dropdown = document.getElementById('userDropdown');
        const userInfo = document.querySelector('.user-info');
        
        if (dropdown && userInfo && !userInfo.contains(event.target)) {
            dropdown.classList.remove('show');
        }
    });

    // Image preview functionality
    const imageInput = document.getElementById('property_images');
    const previewContainer = document.getElementById('image-preview-container');
    const previewGrid = document.getElementById('image-preview-grid');
    
    // Store all selected files
    let allSelectedFiles = [];
    
    if (imageInput && previewContainer && previewGrid) {
        
        imageInput.addEventListener('change', function(e) {
            const newFiles = Array.from(e.target.files);
            
            // Validate new files
            for (let i = 0; i < newFiles.length; i++) {
                const file = newFiles[i];
                const maxSize = 100 * 1024 * 1024; // 100MB
                
                if (file.size > maxSize) {
                    alert(`파일 "${file.name}"이 너무 큽니다. 최대 100MB까지 업로드 가능합니다.`);
                    e.target.value = '';
                    return;
                }
                
                if (!file.type.startsWith('image/')) {
                    alert(`파일 "${file.name}"은 이미지 파일이 아닙니다.`);
                    e.target.value = '';
                    return;
                }
                
                // Check if filename contains 'icon' (prevent icon files)
                const lowerFileName = file.name.toLowerCase();
                if (lowerFileName.includes('icon')) {
                    alert(`Cannot upload icon files as property images.\nFile: "${file.name}"\n\nPlease rename the file or select a different image.`);
                    e.target.value = '';
                    return;
                }
            }
            
            // Add new files to existing ones
            window.allSelectedFiles = allSelectedFiles = [...allSelectedFiles, ...newFiles];
            
            // Check total file count
            if (allSelectedFiles.length > 10) {
                alert('최대 10개의 이미지만 선택할 수 있습니다.');
                window.allSelectedFiles = allSelectedFiles = allSelectedFiles.slice(0, 10);
            }
            
            // Update file input with all files
            const dt = new DataTransfer();
            allSelectedFiles.forEach(file => dt.items.add(file));
            imageInput.files = dt.files;
            
            // Show all image previews
            showAllImagePreviews(allSelectedFiles);
        });
        
        // Make function global for access from other functions
        window.showAllImagePreviews = function(files) {
            // Clear previous previews
            previewGrid.innerHTML = '';
            
            if (files.length > 0) {
                // Show preview container
                previewContainer.style.display = 'block';
                previewContainer.style.visibility = 'visible';
                
                // Process each file
                files.forEach((file, index) => {
                    // Create preview item
                    const previewItem = document.createElement('div');
                    previewItem.className = 'image-preview-item';
                    previewItem.setAttribute('data-file-name', file.name);
                    
                    // Calculate display order (1-based)
                    const displayOrder = index + 1;
                    
                    const reader = new FileReader();
                    reader.onload = function(e) {
                        // Check if this is set as main
                        const isMain = (file.name === mainImageFileName);
                        
                        previewItem.innerHTML = `
                            <div class="preview-image-container">
                                <img src="${e.target.result}" alt="Preview ${displayOrder}" class="preview-image">
                                <div class="preview-overlay">
                                    <span class="preview-index">${displayOrder}</span>
                                </div>
                                ${isMain ? 
                                    '<div class="main-image-badge">Main Image (New)</div>' : 
                                    `<button type="button" class="set-main-image-btn" onclick="setNewImageAsMain('${file.name.replace(/'/g, "\\'")}')">Set as Main</button>`
                                }
                                <button type="button" class="remove-image-btn" onclick="removeImagePreviewByName('${file.name.replace(/'/g, "\\'")}')">×</button>
                            </div>
                            <div class="preview-info">
                                <div class="preview-filename">${file.name}</div>
                                <div class="preview-size">${formatFileSize(file.size)}</div>
                            </div>
                        `;
                        
                        previewGrid.appendChild(previewItem);
                    };
                    
                    reader.readAsDataURL(file);
                });
            } else {
                previewContainer.style.display = 'none';
            }
        }
    }
    
    // Store which file is set as main
    let mainImageFileName = null;

    // Set new image as main
    window.setNewImageAsMain = function(fileName) {
        // Remove existing hidden input for new main image
        const existingInput = document.querySelector('input[name="new_main_image"]');
        if (existingInput) {
            existingInput.remove();
        }
        
        // Add hidden input to indicate which new image should be main
        const form = document.querySelector('form');
        const hiddenInput = document.createElement('input');
        hiddenInput.type = 'hidden';
        hiddenInput.name = 'new_main_image';
        hiddenInput.value = fileName;
        form.appendChild(hiddenInput);
        
        // Store main image file name
        mainImageFileName = fileName;
        
        // Remove "Main Image" badge from all existing images and add "Set as Main" buttons
        document.querySelectorAll('.current-image-item').forEach(item => {
            const imageContainer = item.querySelector('.image-container');
            if (!imageContainer) return;
            
            // Remove existing badge
            const existingBadge = imageContainer.querySelector('.main-image-badge');
            if (existingBadge) {
                existingBadge.remove();
            }
            
            // Add "Set as Main" button if it doesn't exist
            const existingBtn = imageContainer.querySelector('.set-main-image-btn');
            if (!existingBtn) {
                const imageId = item.getAttribute('data-image-id');
                const postId = item.getAttribute('data-post-id');
                if (imageId && postId) {
                    const setMainBtn = document.createElement('button');
                    setMainBtn.type = 'button';
                    setMainBtn.className = 'set-main-image-btn';
                    setMainBtn.onclick = () => setMainImage(imageId, postId);
                    setMainBtn.textContent = 'Set as Main';
                    imageContainer.appendChild(setMainBtn);
                }
            }
        });
        
        // Refresh preview to show badge on new images
        if (typeof window.showAllImagePreviews === 'function') {
            window.showAllImagePreviews(window.allSelectedFiles || allSelectedFiles);
        }
        
        alert('This new image will be set as the main image when you save.');
    };

    // Remove image preview by name
    window.removeImagePreviewByName = function(fileName) {
        // Count current images to validate minimum requirement
        const currentImageCount = document.querySelectorAll('.current-image-item').length;
        const deletedImageCount = document.querySelectorAll('input[name="delete_images[]"]').length;
        const newImageCount = window.allSelectedFiles ? window.allSelectedFiles.length : 0;
        
        // Calculate final count after removing this new image
        const finalCount = currentImageCount - deletedImageCount + (newImageCount - 1);
        
        if (finalCount < 5) {
            alert(`Cannot remove image. A minimum of 5 images is required.\n\nCurrent: ${currentImageCount} images\nMarked for deletion: ${deletedImageCount}\nNew images: ${newImageCount}\nFinal after removal: ${finalCount}`);
            return;
        }
        
        // Check if this was set as main
        if (fileName === mainImageFileName) {
            // Remove the hidden input
            const mainImageInput = document.querySelector('input[name="new_main_image"]');
            if (mainImageInput) {
                mainImageInput.remove();
            }
            // Clear main image file name
            mainImageFileName = null;
        }
        
        // Update the allSelectedFiles array
        if (window.allSelectedFiles) {
            window.allSelectedFiles = window.allSelectedFiles.filter(file => file.name !== fileName);
            allSelectedFiles = window.allSelectedFiles;
        } else {
            allSelectedFiles = allSelectedFiles.filter(file => file.name !== fileName);
        }
        
        // Update file input
        const fileInput = document.getElementById('property_images');
        const dt = new DataTransfer();
        allSelectedFiles.forEach(file => dt.items.add(file));
        fileInput.files = dt.files;
        
        // Refresh preview with remaining files
        if (typeof window.showAllImagePreviews === 'function') {
            window.showAllImagePreviews(allSelectedFiles);
        }
    };
    
    // Format file size
    function formatFileSize(bytes) {
        if (bytes === 0) return '0 Bytes';
        
        const k = 1024;
        const sizes = ['Bytes', 'KB', 'MB', 'GB'];
        const i = Math.floor(Math.log(bytes) / Math.log(k));
        
        return parseFloat((bytes / Math.pow(k, i)).toFixed(2)) + ' ' + sizes[i];
    }
    
    // Form validation
    const form = document.querySelector('.edit-post-form');
    if (form) {
        form.addEventListener('submit', function(e) {
            const title = document.getElementById('title').value.trim();
            const description = document.getElementById('description').value.trim();
            const price = document.getElementById('price').value;
            const bedrooms = document.getElementById('bedrooms').value;
            const bathrooms = document.getElementById('bathrooms').value;
            const area = document.getElementById('area').value;
            const address = document.getElementById('address').value.trim();
            const propertyType = document.getElementById('property_type').value;
            
            // Basic validation
            if (!title || !description || !price || !bedrooms || !bathrooms || !area || !address || !propertyType) {
                e.preventDefault();
                alert('모든 필드를 입력해주세요.');
                return;
            }
            
            // Numeric validation
            if (price <= 0 || bedrooms < 0 || bathrooms < 0 || area <= 0) {
                e.preventDefault();
                alert('가격, 침실 수, 화장실 수, 면적은 0보다 큰 값을 입력해주세요.');
                return;
            }
            
            // Image count validation - minimum 5 images required
            const currentImageCount = document.querySelectorAll('.current-image-item').length;
            const deletedImageCount = document.querySelectorAll('input[name="delete_images[]"]').length;
            const newImageCount = window.allSelectedFiles ? window.allSelectedFiles.length : 0;
            const finalImageCount = currentImageCount - deletedImageCount + newImageCount;
            
            if (finalImageCount < 5) {
                e.preventDefault();
                alert(`A minimum of 5 images is required.\n\nCurrent images: ${currentImageCount}\nMarked for deletion: ${deletedImageCount}\nNew images: ${newImageCount}\nFinal count: ${finalImageCount}\n\nPlease add more images or undo some deletions.`);
                return;
            }
            
            // Show loading state
            const submitBtn = form.querySelector('button[type="submit"]');
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.textContent = 'Updating...';
            }
        });
    }
    
    // Auto-resize textarea
    const textarea = document.getElementById('description');
    if (textarea) {
        textarea.addEventListener('input', function() {
            this.style.height = 'auto';
            this.style.height = this.scrollHeight + 'px';
        });
    }
});

/**
 * Initialize Address Autocomplete using OpenStreetMap Nominatim API
 * Only searches for Canadian addresses
 */
function initializeAddressAutocomplete() {
    const addressInput = document.getElementById('address');
    const suggestionsBox = document.getElementById('addressSuggestions');
    
    if (!addressInput || !suggestionsBox) {
        console.warn('Address input or suggestions box not found');
        return;
    }
    
    let searchTimeout;
    let currentSuggestions = [];
    
    // Listen for input events
    addressInput.addEventListener('input', function(e) {
        const query = e.target.value.trim();
        
        // Clear previous timeout
        clearTimeout(searchTimeout);
        
        // Hide suggestions if query is too short
        if (query.length < 3) {
            hideSuggestions();
            return;
        }
        
        // Debounce: wait 300ms after user stops typing
        searchTimeout = setTimeout(() => {
            searchAddress(query);
        }, 300);
    });
    
    // Hide suggestions when clicking outside
    document.addEventListener('click', function(e) {
        if (!addressInput.contains(e.target) && !suggestionsBox.contains(e.target)) {
            hideSuggestions();
        }
    });
    
    // Handle keyboard navigation
    addressInput.addEventListener('keydown', function(e) {
        const suggestions = suggestionsBox.querySelectorAll('.suggestion-item');
        const activeIndex = Array.from(suggestions).findIndex(s => s.classList.contains('active'));
        
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            if (activeIndex < suggestions.length - 1) {
                suggestions[activeIndex]?.classList.remove('active');
                suggestions[activeIndex + 1]?.classList.add('active');
                suggestions[activeIndex + 1]?.scrollIntoView({ block: 'nearest' });
            }
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            if (activeIndex > 0) {
                suggestions[activeIndex]?.classList.remove('active');
                suggestions[activeIndex - 1]?.classList.add('active');
                suggestions[activeIndex - 1]?.scrollIntoView({ block: 'nearest' });
            }
        } else if (e.key === 'Enter' && activeIndex >= 0) {
            e.preventDefault();
            suggestions[activeIndex]?.click();
        } else if (e.key === 'Escape') {
            hideSuggestions();
        }
    });
    
    /**
     * Calculate string similarity (Levenshtein-based)
     */
    function stringSimilarity(str1, str2) {
        const s1 = str1.toLowerCase().trim();
        const s2 = str2.toLowerCase().trim();
        
        // Exact match
        if (s1 === s2) return 1;
        
        // Check if one contains the other
        if (s1.includes(s2) || s2.includes(s1)) return 0.9;
        
        // Simple word overlap scoring
        const words1 = s1.split(/\s+/);
        const words2 = s2.split(/\s+/);
        let matchCount = 0;
        
        words1.forEach(w1 => {
            if (words2.some(w2 => w2.includes(w1) || w1.includes(w2))) {
                matchCount++;
            }
        });
        
        return matchCount / Math.max(words1.length, words2.length);
    }
    
    /**
     * Search for addresses using Nominatim API
     */
    async function searchAddress(query) {
        // Show loading state
        suggestionsBox.innerHTML = '<div class="suggestion-loading">주소 검색 중...</div>';
        suggestionsBox.classList.add('visible');
        
        try {
            // Clean up the query - more aggressive cleaning for Google Maps addresses
            let cleanedQuery = query
                .replace(/\s+/g, ' ')
                .replace(/,\s*,/g, ',') // Remove double commas
                .trim();
            
            // Remove "Canada" if it's at the end (Nominatim already filters by countrycode)
            cleanedQuery = cleanedQuery.replace(/,?\s*Canada\s*$/i, '');
            
            // Mapbox Geocoding API (구글 Places API와 유사한 정확도)
            const mapboxKey = window.MAPBOX_API_KEY || '';
            if (!mapboxKey) {
                console.warn('Mapbox API key not found. Please set MAPBOX_API_KEY in .env file.');
                suggestionsBox.innerHTML = '<div class="suggestion-error">API key가 설정되지 않았습니다.</div>';
                return;
            }
            
            const url = `https://api.mapbox.com/geocoding/v5/mapbox.places/${encodeURIComponent(cleanedQuery)}.json?` +
                `access_token=${mapboxKey}&` +
                `country=CA&` +  // 캐나다만 검색
                `limit=25` +
                `&autocomplete=true`;  // 자동완성 기능 활성화
            
            const response = await fetch(url);
            
            if (!response.ok) {
                throw new Error('주소 검색 실패');
            }
            
            const data = await response.json();
            
            if (!data.features || data.features.length === 0) {
                suggestionsBox.innerHTML = '<div class="suggestion-empty">검색 결과가 없습니다. 다른 주소를 입력해보세요.</div>';
                return;
            }
            
            // Mapbox 결과를 Nominatim 형식으로 변환하여 기존 코드와 호환성 유지
            const convertedResults = data.features.map(feature => {
                const [lon, lat] = feature.center;
                const context = feature.context || [];
                const placeName = feature.place_name || '';
                const properties = feature.properties || {};
                
                // 주소 구성 요소 추출
                const address = {};
                context.forEach(ctx => {
                    if (ctx.id.startsWith('postcode')) address.postcode = ctx.text;
                    else if (ctx.id.startsWith('place')) address.city = address.city || ctx.text;
                    else if (ctx.id.startsWith('region')) address.state = ctx.text;
                });
                
                // road 추출
                if (feature.text) {
                    address.road = feature.text;
                }
                
                // house_number 추출 (place_name에서)
                const houseNumberMatch = placeName.match(/^(\d+)\s/);
                if (houseNumberMatch) {
                    address.house_number = houseNumberMatch[1];
                }
                
                return {
                    lat: lat.toString(),
                    lon: lon.toString(),
                    display_name: placeName,
                    address: address,
                    importance: feature.relevance || 0.5
                };
            });
            
            // Enhanced sorting by relevance with similarity scoring
            const queryLower = cleanedQuery.toLowerCase();
            const sortedResults = convertedResults.map(result => {
                // Calculate similarity score
                const displayNameSimilarity = stringSimilarity(queryLower, result.display_name);
                
                // Check for exact component matches
                const addr = result.address || {};
                const hasHouseNumber = !!addr.house_number;
                const hasRoad = !!addr.road;
                const hasCity = !!addr.city;
                const hasPostcode = !!addr.postcode;
                
                // Calculate match score
                let matchScore = 0;
                matchScore += hasHouseNumber ? 40 : 0;
                matchScore += hasRoad ? 30 : 0;
                matchScore += hasCity ? 20 : 0;
                matchScore += hasPostcode ? 10 : 0;
                matchScore += displayNameSimilarity * 50; // Similarity weight
                matchScore += (parseFloat(result.importance) || 0) * 10; // Importance weight
                
                return { ...result, matchScore };
            }).sort((a, b) => b.matchScore - a.matchScore);
            
            currentSuggestions = sortedResults;
            displaySuggestions(sortedResults);
            
        } catch (error) {
            console.error('Address search error:', error);
            suggestionsBox.innerHTML = '<div class="suggestion-error">주소 검색 중 오류가 발생했습니다.</div>';
        }
    }
    
    /**
     * Display address suggestions
     */
    function displaySuggestions(results) {
        suggestionsBox.innerHTML = '';
        
        // Limit to top 10 results for better UX
        const topResults = results.slice(0, 10);
        
        topResults.forEach((result, index) => {
            const item = document.createElement('div');
            item.className = 'suggestion-item';
            if (index === 0) item.classList.add('active');
            
            // Add exact match indicator
            if (result.address?.house_number) {
                item.classList.add('exact-match');
            }
            
            // Format display name
            const displayName = result.display_name;
            const address = result.address || {};
            
            // Create icon based on type
            let icon = '📍';
            if (result.type === 'house' || result.type === 'residential' || result.class === 'place' && result.type === 'house') {
                icon = '🏠';
            } else if (result.type === 'building' || result.class === 'building') {
                icon = '🏢';
            } else if (result.type === 'road' || result.class === 'highway') {
                icon = '🛣️';
            } else if (result.type === 'suburb' || result.type === 'neighbourhood') {
                icon = '🏘️';
            }
            
            item.innerHTML = `
                <div class="suggestion-icon">${icon}</div>
                <div class="suggestion-content">
                    <div class="suggestion-main">${formatAddressMain(result)}</div>
                    <div class="suggestion-sub">${formatAddressSub(result)}</div>
                </div>
            `;
            
            item.addEventListener('click', () => {
                selectAddress(result);
            });
            
            item.addEventListener('mouseenter', () => {
                document.querySelectorAll('.suggestion-item').forEach(s => s.classList.remove('active'));
                item.classList.add('active');
            });
            
            suggestionsBox.appendChild(item);
        });
        
        suggestionsBox.classList.add('visible');
    }
    
    /**
     * Format main address line
     */
    function formatAddressMain(result) {
        const addr = result.address || {};
        const parts = [];
        
        // Build street address
        if (addr.house_number) parts.push(addr.house_number);
        if (addr.road) parts.push(addr.road);
        
        // If no street address, try other identifiers
        if (parts.length === 0) {
            if (addr.amenity) parts.push(addr.amenity);
            else if (addr.building) parts.push(addr.building);
            else if (addr.suburb) parts.push(addr.suburb);
            else if (addr.neighbourhood) parts.push(addr.neighbourhood);
            else if (result.name && result.name !== addr.city) parts.push(result.name);
        }
        
        // Add unit/apartment if available
        if (addr.unit) parts.push(`Unit ${addr.unit}`);
        
        const mainAddress = parts.join(' ');
        return mainAddress || result.display_name.split(',')[0];
    }
    
    /**
     * Format sub address line - Full detailed address
     */
    function formatAddressSub(result) {
        const addr = result.address || {};
        const parts = [];
        
        // Add suburb/neighbourhood if not already in main
        if (addr.suburb && !formatAddressMain(result).includes(addr.suburb)) {
            parts.push(addr.suburb);
        }
        if (addr.neighbourhood && !formatAddressMain(result).includes(addr.neighbourhood)) {
            parts.push(addr.neighbourhood);
        }
        
        // Add city
        if (addr.city) {
            parts.push(addr.city);
        } else if (addr.town) {
            parts.push(addr.town);
        } else if (addr.village) {
            parts.push(addr.village);
        } else if (addr.municipality) {
            parts.push(addr.municipality);
        }
        
        // Add province/state
        if (addr.state) {
            parts.push(addr.state);
        } else if (addr.province) {
            parts.push(addr.province);
        }
        
        // Add postal code
        if (addr.postcode) {
            parts.push(addr.postcode);
        }
        
        // Always add country for clarity
        if (addr.country) {
            parts.push(addr.country);
        }
        
        return parts.join(', ');
    }
    
    /**
     * Select an address from suggestions
     */
    function selectAddress(result) {
        const fullAddress = result.display_name;
        
        // Set address input value
        addressInput.value = fullAddress;
        
        // Set latitude and longitude
        document.getElementById('latitude').value = result.lat;
        document.getElementById('longitude').value = result.lon;
        
        // Hide suggestions
        hideSuggestions();
        
        // Visual feedback
        addressInput.classList.add('address-selected');
        setTimeout(() => {
            addressInput.classList.remove('address-selected');
        }, 1000);
        
        console.log('Address selected:', fullAddress, 'Lat:', result.lat, 'Lon:', result.lon);
    }
    
    /**
     * Hide suggestions box
     */
    function hideSuggestions() {
        suggestionsBox.classList.remove('visible');
        suggestionsBox.innerHTML = '';
    }
    
    console.info('Address autocomplete initialized (OpenStreetMap Nominatim)');
}

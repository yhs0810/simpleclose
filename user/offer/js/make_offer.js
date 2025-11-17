/**
 * Make Offer - Residential Purchase Contract
 * 7단계 오퍼 시스템 JavaScript
 */

// Global variables
let currentStep = 1;
const totalSteps = 7;
let signaturePad = null;
let formData = {};

/**
 * Format price input with commas (thousand separators)
 * @param {HTMLElement} input - The input element to format
 * @param {string} rawInputId - Optional ID of hidden input to store raw value (default: 'purchasePriceRaw')
 */
function formatPriceInput(input, rawInputId = 'purchasePriceRaw') {
  if (!input) return;
  
  // Save cursor position
  const cursorPosition = input.selectionStart;
  const originalLength = input.value.length;
  
  // Remove all non-digit characters
  let value = input.value.replace(/[^\d]/g, '');
  
  // Add commas for thousand separators
  if (value) {
    value = parseInt(value, 10).toLocaleString('en-US');
  }
  
  input.value = value;
  
  // Update hidden raw value (without commas)
  const rawInput = document.getElementById(rawInputId);
  if (rawInput) {
    rawInput.value = value.replace(/,/g, '');
  }
  
  // Restore cursor position (adjust for added commas)
  const newLength = input.value.length;
  const lengthDiff = newLength - originalLength;
  const newCursorPosition = Math.max(0, Math.min(cursorPosition + lengthDiff, newLength));
  input.setSelectionRange(newCursorPosition, newCursorPosition);
}

/**
 * Format phone number input as (XXX) XXX-XXXX
 * @param {HTMLElement} input - The input element to format
 */
function formatPhoneInput(input) {
  if (!input) return;
  
  // Save cursor position and count digits before cursor
  const cursorPosition = input.selectionStart;
  const valueBeforeCursor = input.value.substring(0, cursorPosition);
  const digitsBeforeCursor = valueBeforeCursor.replace(/[^\d]/g, '').length;
  
  // Remove all non-digit characters
  let value = input.value.replace(/[^\d]/g, '');
  
  // Limit to 10 digits
  if (value.length > 10) {
    value = value.substring(0, 10);
  }
  
  // Format based on length
  let formattedValue = '';
  if (value.length === 0) {
    formattedValue = '';
  } else if (value.length <= 3) {
    formattedValue = `(${value}`;
  } else if (value.length <= 6) {
    formattedValue = `(${value.substring(0, 3)}) ${value.substring(3)}`;
  } else {
    formattedValue = `(${value.substring(0, 3)}) ${value.substring(3, 6)}-${value.substring(6)}`;
  }
  
  input.value = formattedValue;
  
  // Restore cursor position based on digit count
  let newCursorPosition = formattedValue.length;
  if (digitsBeforeCursor > 0) {
    let digitCount = 0;
    for (let i = 0; i < formattedValue.length; i++) {
      if (formattedValue[i].match(/\d/)) {
        digitCount++;
        if (digitCount === digitsBeforeCursor) {
          newCursorPosition = i + 1;
          break;
        }
      }
    }
  } else if (formattedValue.length > 0) {
    // If no digits before cursor but there's formatted value, place cursor at start
    newCursorPosition = formattedValue.indexOf('(') + 1;
  }
  
  input.setSelectionRange(newCursorPosition, newCursorPosition);
}

// 페이지 식별자 (post_id 기반)
const getPageKey = () => {
  const postIdInput = document.querySelector('input[name="post_id"]');
  const postId = postIdInput ? postIdInput.value : 'default';
  return `offer_form_step_${postId}`;
};

// Initialize
console.log('make_offer.js loaded successfully');

document.addEventListener('DOMContentLoaded', function() {
  console.log('DOM Content Loaded - Initializing make_offer.js');
  
  // 저장된 단계 복원
  restoreCurrentStep();
  
  initializeSignaturePad();
  initializeAddressPreview(); // 주소 미리보기 및 지오코딩 초기화
  loadDraftData();
  setupEventListeners();
  setupRealtimeValidation(); // 실시간 검증 설정
  updateStepDisplay(); // 초기 단계 표시 및 required 속성 관리
  updateProgress();
  updateReviewSummary();
  console.log('Initialization complete - Current Step:', currentStep);
});

/**
 * 현재 단계 저장 (localStorage)
 */
function saveCurrentStep() {
  try {
    localStorage.setItem(getPageKey(), currentStep.toString());
    console.log('Saved current step:', currentStep);
  } catch (error) {
    console.error('Failed to save current step:', error);
  }
}

/**
 * 현재 단계 복원 (localStorage)
 */
function restoreCurrentStep() {
  try {
    const savedStep = localStorage.getItem(getPageKey());
    if (savedStep) {
      const stepNum = parseInt(savedStep);
      if (stepNum >= 1 && stepNum <= totalSteps) {
        currentStep = stepNum;
        console.log('Restored current step:', currentStep);
      }
    }
  } catch (error) {
    console.error('Failed to restore current step:', error);
  }
}

/**
 * 현재 단계 저장 삭제 (제출 완료 시)
 */
function clearSavedStep() {
  try {
    localStorage.removeItem(getPageKey());
    console.log('Cleared saved step');
  } catch (error) {
    console.error('Failed to clear saved step:', error);
  }
}

/**
 * 서명 패드 초기화
 */
function initializeSignaturePad() {
  const canvas = document.getElementById('signatureCanvas');
  if (!canvas) {
    console.warn('Signature canvas not found');
    return;
  }

  const ctx = canvas.getContext('2d');
  let isDrawing = false;
  let lastX = 0;
  let lastY = 0;

  // 캔버스 크기를 HTML 속성값으로 명시적으로 설정
  if (!canvas.hasAttribute('data-initialized')) {
    canvas.width = 600;
    canvas.height = 200;
    canvas.setAttribute('data-initialized', 'true');
  }

  // 배경색 설정 (흰색)
  ctx.fillStyle = '#FFFFFF';
  ctx.fillRect(0, 0, canvas.width, canvas.height);

  // 그리기 설정
  ctx.strokeStyle = '#0F172A';
  ctx.lineWidth = 2.5;
  ctx.lineCap = 'round';
  ctx.lineJoin = 'round';

  // 마우스 이벤트
  canvas.addEventListener('mousedown', startDrawing);
  canvas.addEventListener('mousemove', draw);
  canvas.addEventListener('mouseup', stopDrawing);
  canvas.addEventListener('mouseout', stopDrawing);
  canvas.addEventListener('mouseleave', stopDrawing);

  // 터치 이벤트 (모바일)
  canvas.addEventListener('touchstart', function(e) {
    e.preventDefault();
    const touch = e.touches[0];
    const rect = canvas.getBoundingClientRect();
    const mouseEvent = new MouseEvent('mousedown', {
      clientX: touch.clientX,
      clientY: touch.clientY
    });
    canvas.dispatchEvent(mouseEvent);
  }, { passive: false });

  canvas.addEventListener('touchmove', function(e) {
    e.preventDefault();
    const touch = e.touches[0];
    const mouseEvent = new MouseEvent('mousemove', {
      clientX: touch.clientX,
      clientY: touch.clientY
    });
    canvas.dispatchEvent(mouseEvent);
  }, { passive: false });

  canvas.addEventListener('touchend', function(e) {
    e.preventDefault();
    const mouseEvent = new MouseEvent('mouseup', {});
    canvas.dispatchEvent(mouseEvent);
  }, { passive: false });

  function startDrawing(e) {
    isDrawing = true;
    const rect = canvas.getBoundingClientRect();
    const scaleX = canvas.width / rect.width;
    const scaleY = canvas.height / rect.height;
    lastX = (e.clientX - rect.left) * scaleX;
    lastY = (e.clientY - rect.top) * scaleY;
    
    // 점 찍기 (클릭만 해도 점이 찍히도록)
    ctx.beginPath();
    ctx.arc(lastX, lastY, ctx.lineWidth / 2, 0, Math.PI * 2);
    ctx.fill();
  }

  function draw(e) {
    if (!isDrawing) return;

    const rect = canvas.getBoundingClientRect();
    const scaleX = canvas.width / rect.width;
    const scaleY = canvas.height / rect.height;
    const currentX = (e.clientX - rect.left) * scaleX;
    const currentY = (e.clientY - rect.top) * scaleY;

    ctx.beginPath();
    ctx.moveTo(lastX, lastY);
    ctx.lineTo(currentX, currentY);
    ctx.stroke();

    lastX = currentX;
    lastY = currentY;
  }

  function stopDrawing() {
    if (isDrawing) {
      isDrawing = false;
      // 서명이 그려졌으므로 hidden input에 데이터 저장
      saveSignature();
    }
  }

  signaturePad = { canvas, ctx };
  console.log('Signature pad initialized successfully');
}

/**
 * 서명 저장
 */
function saveSignature() {
  const canvas = document.getElementById('signatureCanvas');
  if (!canvas) {
    console.warn('Cannot save signature: canvas not found');
    return;
  }

  try {
    const dataURL = canvas.toDataURL('image/png');
    const signatureDataInput = document.getElementById('signatureData');
    if (signatureDataInput) {
      signatureDataInput.value = dataURL;
      console.log('Signature saved successfully');
    }
  } catch (error) {
    console.error('Error saving signature:', error);
  }
}

/**
 * 서명 지우기
 */
function clearSignature() {
  const canvas = document.getElementById('signatureCanvas');
  if (!canvas) {
    console.warn('Cannot clear signature: canvas not found');
    return;
  }

  try {
    const ctx = canvas.getContext('2d');
    
    // 전체 캔버스 지우기
    ctx.clearRect(0, 0, canvas.width, canvas.height);
    
    // 배경색 다시 그리기 (흰색)
    ctx.fillStyle = '#FFFFFF';
    ctx.fillRect(0, 0, canvas.width, canvas.height);
    
    // 그리기 설정 복원
    ctx.strokeStyle = '#0F172A';
    ctx.lineWidth = 2.5;
    ctx.lineCap = 'round';
    ctx.lineJoin = 'round';
    
    // Hidden input 지우기
    const signatureDataInput = document.getElementById('signatureData');
    if (signatureDataInput) {
      signatureDataInput.value = '';
    }
    
    console.log('Signature cleared successfully');
    showNotification('Signature cleared', 'success');
  } catch (error) {
    console.error('Error clearing signature:', error);
    showNotification('Failed to clear signature', 'error');
  }
}

/**
 * 주소 미리보기 및 지오코딩 초기화
 */
function initializeAddressPreview() {
  const houseNumber = document.getElementById('house_number_offer');
  const streetName = document.getElementById('street_name_offer');
  const streetType = document.getElementById('street_type_offer');
  const city = document.getElementById('city_offer');
  const state = document.getElementById('state_offer');
  const postalCode = document.getElementById('postal_code_offer');
  
  if (!houseNumber || !streetName || !city) {
    console.log('Address fields not found in current step');
    return;
  }
  
  let geocodeTimeout;
  
  // 주소 미리보기 업데이트 함수
  function updateAddressPreview() {
    const fullAddress = [
      houseNumber.value.trim(),
      streetName.value.trim(),
      streetType.value.trim()
    ].filter(v => v).join(' ') + (city.value.trim() ? ', ' + city.value.trim() : '') +
    (state.value ? ', ' + state.value : '') + (postalCode.value.trim() ? ' ' + postalCode.value.trim() : '');
    
    const addressPreview = document.getElementById('addressPreviewOffer');
    if (addressPreview) {
      addressPreview.textContent = fullAddress || 'Enter address details above to see preview';
    }
    
    // Hidden field 업데이트
    const hiddenAddress = document.getElementById('property_municipal_address');
    if (hiddenAddress) hiddenAddress.value = fullAddress;
    
    const hiddenMunicipality = document.getElementById('property_municipality');
    if (hiddenMunicipality) hiddenMunicipality.value = city.value.trim();
    
    const hiddenPostalCode = document.getElementById('property_postal_code_hidden');
    if (hiddenPostalCode) hiddenPostalCode.value = postalCode.value.trim();
    
    // 지오코딩 트리거 (최소 city + state 또는 postal code 필요)
    if ((city.value.trim() && state.value) || postalCode.value.trim()) {
      clearTimeout(geocodeTimeout);
      geocodeTimeout = setTimeout(() => geocodeAddress(fullAddress), 1000);
    }
  }
  
  // 지오코딩 함수 (Mapbox Geocoding API 사용 - 구글 Places API와 유사)
  async function geocodeAddress(address) {
    if (!address) return;
    
    const geocodeStatus = document.getElementById('geocodeStatusOffer');
    if (geocodeStatus) geocodeStatus.textContent = '🔍 Searching for location...';
    
    const mapboxKey = window.MAPBOX_API_KEY || '';
    if (!mapboxKey) {
      console.warn('Mapbox API key not found. Please set MAPBOX_API_KEY in .env file.');
      if (geocodeStatus) {
        geocodeStatus.innerHTML = '⚠️ API key not configured';
        geocodeStatus.style.color = '#f59e0b';
      }
      return;
    }
    
    try {
      // Mapbox Geocoding API (구글 Places API와 유사한 정확도)
      const response = await fetch(
        `https://api.mapbox.com/geocoding/v5/mapbox.places/${encodeURIComponent(address)}.json?` +
        `access_token=${mapboxKey}&` +
        `country=CA&` +  // 캐나다만 검색
        `limit=1`
      );
      
      if (!response.ok) {
        throw new Error('Geocoding API request failed');
      }
      
      const data = await response.json();
      
      if (data.features && data.features.length > 0) {
        const location = data.features[0];
        const coordinates = location.center; // [longitude, latitude]
        const lat = parseFloat(coordinates[1]);
        const lon = parseFloat(coordinates[0]);
        
        document.getElementById('latitude_offer').value = lat;
        document.getElementById('longitude_offer').value = lon;
        
        if (geocodeStatus) {
          geocodeStatus.innerHTML = '✅ Location found';
          geocodeStatus.style.color = '#10b981';
        }
        
        showMapOffer(lat, lon, address);
      } else {
        if (geocodeStatus) {
          geocodeStatus.innerHTML = '⚠️ Location not found';
          geocodeStatus.style.color = '#f59e0b';
        }
      }
    } catch (error) {
      console.error('Geocoding error:', error);
      if (geocodeStatus) {
        geocodeStatus.innerHTML = '❌ Error finding location';
        geocodeStatus.style.color = '#ef4444';
      }
    }
  }
  
  // 지도 표시 함수 (MapTiler 사용 - 구글맵 스타일)
  function showMapOffer(lat, lon, address) {
    const mapContainer = document.getElementById('mapContainerOffer');
    const mapDiv = document.getElementById('mapOffer');
    
    if (!mapContainer || !mapDiv) {
      console.warn('Map container or div not found');
      return;
    }
    
    // Leaflet이 로드되었는지 확인
    if (typeof L === 'undefined') {
      console.error('Leaflet library not loaded');
      return;
    }
    
    // 지도 컨테이너 표시
    mapContainer.style.display = 'block';
    
    const maptilerKey = window.MAPTILER_API_KEY || '';
    
    // 전역 변수에서 지도 참조 가져오기
    if (!window.mapOfferInstance) {
      // 지도 초기화 전에 컨테이너 크기 확인
      // 지도가 숨겨진 상태에서 초기화되면 크기가 0이 될 수 있음
      const containerStyle = window.getComputedStyle(mapContainer);
      if (containerStyle.display === 'none') {
        mapContainer.style.display = 'block';
        mapContainer.style.visibility = 'hidden';
      }
      
      window.mapOfferInstance = L.map('mapOffer', {
        center: [lat, lon],
        zoom: 15,
        zoomControl: true
      });
      
      // Leaflet 기본 attribution prefix 제거 (MapTiler와 OpenStreetMap만 표시)
      window.mapOfferInstance.attributionControl.setPrefix('');
      
      // MapTiler Basic 스타일 (밝고 깔끔한 Google Maps 스타일 - 눈에 잘 들어오는 색상)
      if (maptilerKey) {
        L.tileLayer(`https://api.maptiler.com/maps/basic-v2/{z}/{x}/{y}.png?key=${maptilerKey}`, {
          attribution: '© <a href="https://www.maptiler.com/copyright/" target="_blank">MapTiler</a> © <a href="https://www.openstreetmap.org/copyright" target="_blank">OpenStreetMap</a> contributors',
          maxZoom: 22
        }).addTo(window.mapOfferInstance);
      } else {
        // Fallback to Stadia Maps Alidade Smooth (밝고 현대적인 스타일, API 키 불필요, Google Maps와 유사)
        L.tileLayer('https://tiles.stadiamaps.com/tiles/alidade_smooth/{z}/{x}/{y}{r}.png', {
          attribution: '© <a href="https://stadiamaps.com/" target="_blank">Stadia Maps</a> © <a href="https://openmaptiles.org/" target="_blank">OpenMapTiles</a> © <a href="https://www.openstreetmap.org/copyright" target="_blank">OpenStreetMap</a> contributors',
          maxZoom: 20
        }).addTo(window.mapOfferInstance);
      }
      
      // 마커 추가
      window.markerOfferInstance = L.marker([lat, lon]).addTo(window.mapOfferInstance).bindPopup(address).openPopup();
      
      // 지도가 표시되면 크기 재조정
      if (containerStyle.display === 'none') {
        mapContainer.style.visibility = 'visible';
        setTimeout(() => {
          window.mapOfferInstance.invalidateSize();
        }, 100);
      }
    } else {
      // 기존 지도 업데이트
      window.mapOfferInstance.setView([lat, lon], 15);
      if (window.markerOfferInstance) {
        window.markerOfferInstance.setLatLng([lat, lon]).bindPopup(address).openPopup();
      } else {
        window.markerOfferInstance = L.marker([lat, lon]).addTo(window.mapOfferInstance).bindPopup(address).openPopup();
      }
      // 지도 크기 재조정 (Step이 변경되었을 수 있음)
      setTimeout(() => {
        window.mapOfferInstance.invalidateSize();
      }, 100);
    }
  }
  
  // 캐나다 우편번호 자동 포맷팅
  if (postalCode) {
    postalCode.addEventListener('input', function(e) {
      let value = e.target.value.toUpperCase().replace(/[^A-Z0-9]/g, '');
      if (value.length > 3) {
        value = value.slice(0, 3) + ' ' + value.slice(3, 6);
      }
      e.target.value = value;
    });
  }
  
  // 이벤트 리스너 추가 (readonly 필드가 아니면)
  [houseNumber, streetName, streetType, city, state, postalCode].forEach(field => {
    if (field && !field.hasAttribute('readonly')) {
      field.addEventListener('input', updateAddressPreview);
      field.addEventListener('change', updateAddressPreview);
    }
  });
  
  // 초기 미리보기 업데이트
  updateAddressPreview();
  
  // 페이지 로드 시 post 데이터에서 지도 정보가 있으면 자동으로 지도 표시
  if (typeof postData !== 'undefined' && postData) {
    const lat = parseFloat(postData.latitude);
    const lon = parseFloat(postData.longitude);
    
    if (lat && lon && !isNaN(lat) && !isNaN(lon)) {
      // 주소 문자열 생성
      const addressParts = [
        postData.house_number || '',
        postData.street_name || '',
        postData.street_type || ''
      ].filter(v => v).join(' ');
      
      const fullAddress = addressParts + 
        (postData.city ? ', ' + postData.city : '') +
        (postData.state ? ', ' + postData.state : '') +
        (postData.postal_code ? ' ' + postData.postal_code : '');
      
      // 약간의 지연을 두고 지도 표시 (DOM이 완전히 로드된 후)
      setTimeout(() => {
        showMapOffer(lat, lon, fullAddress || postData.address || 'Property Location');
      }, 500);
    }
  }
}

/**
 * 이벤트 리스너 설정
 */
function setupEventListeners() {
  // 폼 제출
  const form = document.getElementById('offerForm');
  if (form) {
    console.log('Form found, attaching submit handler');
    form.addEventListener('submit', handleSubmit);
  } else {
    console.error('Form #offerForm not found!');
  }

  // 모든 input/select/textarea 변경 시 자동 저장 준비
  if (form) {
    const formElements = form.querySelectorAll('input, select, textarea');
    formElements.forEach(element => {
      element.addEventListener('change', function() {
        collectFormData();
        updateReviewSummary();
      });
    });
  }

  // 가격 입력 시 실시간 포맷팅
  const priceInput = document.getElementById('purchasePrice');
  if (priceInput) {
    priceInput.addEventListener('input', function() {
      updateReviewSummary();
    });
  }

  // 주소에서 우편번호 자동 추출
  extractPostalCodeFromAddress();

  // $ 기호가 있는 모든 숫자 입력 필드에 숫자만 입력 가능하도록 제한
  restrictNumberInputs();

  // 모든 날짜/시간 입력 필드에 과거 시간 선택 불가 설정
  restrictPastDates();

  // Deposit percentage 버튼 초기화
  initDepositPercentageButtons();
  
  // Financing Percentage 자동 계산 초기화
  initFinancingPercentageCalculation();
  
  // Buyer Lawyer Selection Mode Toggle
  initializeBuyerLawyerSelection();
  
  // Phone number formatting
  initializePhoneFormatting();
}

/**
 * Initialize phone number formatting
 */
function initializePhoneFormatting() {
  // Buyer phone
  const buyerPhoneInput = document.querySelector('input[name="buyer_phone"]');
  if (buyerPhoneInput) {
    buyerPhoneInput.addEventListener('input', function(e) {
      formatPhoneInput(e.target);
    });
    buyerPhoneInput.addEventListener('blur', function(e) {
      formatPhoneInput(e.target);
    });
    
    // Format on load if value exists
    if (buyerPhoneInput.value) {
      formatPhoneInput(buyerPhoneInput);
    }
  }
  
  // Lawyer phone
  const lawyerPhoneInput = document.querySelector('input[name="buyer_lawyer_phone"]');
  if (lawyerPhoneInput) {
    lawyerPhoneInput.addEventListener('input', function(e) {
      formatPhoneInput(e.target);
    });
    lawyerPhoneInput.addEventListener('blur', function(e) {
      formatPhoneInput(e.target);
    });
    
    // Format on load if value exists
    if (lawyerPhoneInput.value) {
      formatPhoneInput(lawyerPhoneInput);
    }
  }
}

/**
 * Buyer Lawyer Selection Mode Toggle 초기화
 */
function initializeBuyerLawyerSelection() {
  const lawyerModeRadios = document.querySelectorAll('[name="buyer_lawyer_selection_mode"]');
  const lawyerDropdownContainer = document.getElementById('buyerLawyerDropdownContainer');
  const lawyerManualContainer = document.getElementById('buyerLawyerManualContainer');
  const lawyerIdSelect = document.getElementById('buyer_lawyer_id');
  
  if (lawyerModeRadios.length > 0 && lawyerDropdownContainer && lawyerManualContainer) {
    lawyerModeRadios.forEach(radio => {
      radio.addEventListener('change', function() {
        if (this.value === 'dropdown') {
          // Show dropdown, hide manual input
          lawyerDropdownContainer.style.display = 'block';
          lawyerManualContainer.style.display = 'none';
          // Clear manual input fields
          document.getElementById('buyer_lawyer_name').value = '';
          document.getElementById('buyer_lawyer_firm').value = '';
          document.getElementById('buyer_lawyer_phone').value = '';
          document.getElementById('buyer_lawyer_email').value = '';
          document.getElementById('buyer_lawyer_address').value = '';
          // Make lawyer_id required
          if (lawyerIdSelect) lawyerIdSelect.required = true;
        } else if (this.value === 'manual') {
          // Show manual input, hide dropdown
          lawyerDropdownContainer.style.display = 'none';
          lawyerManualContainer.style.display = 'block';
          // Clear lawyer selection
          if (lawyerIdSelect) {
            lawyerIdSelect.value = '';
            lawyerIdSelect.required = false;
          }
        } else if (this.value === 'none') {
          // Hide both dropdown and manual input
          lawyerDropdownContainer.style.display = 'none';
          lawyerManualContainer.style.display = 'none';
          // Clear all fields
          if (lawyerIdSelect) {
            lawyerIdSelect.value = '';
            lawyerIdSelect.required = false;
          }
          document.getElementById('buyer_lawyer_name').value = '';
          document.getElementById('buyer_lawyer_firm').value = '';
          document.getElementById('buyer_lawyer_phone').value = '';
          document.getElementById('buyer_lawyer_email').value = '';
          document.getElementById('buyer_lawyer_address').value = '';
        }
        // Trigger form data collection
        collectFormData();
        updateReviewSummary();
      });
    });
    
    // Initialize on page load
    const selectedMode = document.querySelector('[name="buyer_lawyer_selection_mode"]:checked');
    if (selectedMode) {
      selectedMode.dispatchEvent(new Event('change'));
    }
    
    // When lawyer is selected from dropdown, auto-fill info (optional - can show selected info)
    if (lawyerIdSelect) {
      lawyerIdSelect.addEventListener('change', function() {
        const selectedOption = this.options[this.selectedIndex];
        if (selectedOption && selectedOption.value) {
          // Info is already displayed below dropdown, just trigger data collection
          collectFormData();
          updateReviewSummary();
        }
      });
    }
  }
}

/**
 * 모든 날짜/시간 입력 필드에 과거 시간 선택 불가 설정
 */
function restrictPastDates() {
  updateMinDates();
  
  // 이벤트 리스너는 한 번만 등록
  if (!window.dateRestrictionsInitialized) {
    // 모든 date 타입 input 찾기
    const dateInputs = document.querySelectorAll('input[type="date"]');
    dateInputs.forEach(input => {
      // 날짜 선택 시 유효성 검사
      input.addEventListener('change', function() {
        if (this.value) {
          const selectedDate = new Date(this.value + 'T00:00:00');
          const today = new Date();
          today.setHours(0, 0, 0, 0);
          
          if (selectedDate < today) {
            this.value = '';
            showNotification('Cannot select a past date', 'error');
          }
        }
      });
    });
    
    // 모든 datetime-local 타입 input 찾기
    const datetimeInputs = document.querySelectorAll('input[type="datetime-local"]');
    datetimeInputs.forEach(input => {
      // 날짜시간 선택 시 유효성 검사
      input.addEventListener('change', function() {
        if (this.value) {
          const selectedDateTime = new Date(this.value);
          const nowTime = new Date();
          
          if (selectedDateTime < nowTime) {
            this.value = '';
            showNotification('Cannot select a past date and time', 'error');
          }
        }
      });
    });
    
    // 페이지가 포커스를 다시 받을 때 최소 날짜/시간만 업데이트
    window.addEventListener('focus', updateMinDates);
    
    window.dateRestrictionsInitialized = true;
  }
}

/**
 * 최소 날짜/시간 속성 업데이트
 */
function updateMinDates() {
  // 현재 날짜와 시간 가져오기
  const now = new Date();
  
  // 현재 날짜 (YYYY-MM-DD 형식)
  const currentDate = now.toISOString().split('T')[0];
  
  // 현재 날짜시간 (YYYY-MM-DDTHH:MM 형식)
  const year = now.getFullYear();
  const month = String(now.getMonth() + 1).padStart(2, '0');
  const day = String(now.getDate()).padStart(2, '0');
  const hours = String(now.getHours()).padStart(2, '0');
  const minutes = String(now.getMinutes()).padStart(2, '0');
  const currentDateTime = `${year}-${month}-${day}T${hours}:${minutes}`;
  
  // 모든 date 타입 input 업데이트
  const dateInputs = document.querySelectorAll('input[type="date"]');
  dateInputs.forEach(input => {
    if (!input.hasAttribute('readonly')) {
      const existingMin = input.getAttribute('min');
      // 기존 min이 없거나 현재 날짜보다 이전이면 업데이트
      if (!existingMin || existingMin < currentDate) {
        input.setAttribute('min', currentDate);
      }
    }
  });
  
  // 모든 datetime-local 타입 input 업데이트
  const datetimeInputs = document.querySelectorAll('input[type="datetime-local"]');
  datetimeInputs.forEach(input => {
    if (!input.hasAttribute('readonly')) {
      const existingMin = input.getAttribute('min');
      // 기존 min이 없거나 현재 시간보다 이전이면 업데이트
      if (!existingMin || existingMin < currentDateTime) {
        input.setAttribute('min', currentDateTime);
      }
    }
  });
}

/**
 * $ 기호가 있는 input 필드에 숫자만 입력 가능하도록 제한
 */
function restrictNumberInputs() {
  // .input-with-prefix 안의 모든 number input 찾기
  const numberInputs = document.querySelectorAll('.input-with-prefix input[type="number"]');
  
  numberInputs.forEach(input => {
    // keypress 이벤트로 숫자와 소수점만 허용
    input.addEventListener('keypress', function(e) {
      const char = String.fromCharCode(e.which);
      
      // 숫자(0-9)와 소수점(.)만 허용
      if (!/[0-9.]/.test(char)) {
        e.preventDefault();
        return false;
      }
      
      // 소수점이 이미 있으면 추가 소수점 입력 방지
      if (char === '.' && this.value.indexOf('.') !== -1) {
        e.preventDefault();
        return false;
      }
    });
    
    // paste 이벤트 처리 - 붙여넣기 시에도 숫자만 허용
    input.addEventListener('paste', function(e) {
      e.preventDefault();
      const pastedText = (e.clipboardData || window.clipboardData).getData('text');
      
      // 숫자와 소수점만 추출
      const cleanedText = pastedText.replace(/[^0-9.]/g, '');
      
      // 소수점이 여러 개 있으면 첫 번째만 유지
      const parts = cleanedText.split('.');
      const finalText = parts.length > 1 ? parts[0] + '.' + parts.slice(1).join('') : cleanedText;
      
      // 현재 커서 위치에 삽입
      const start = this.selectionStart;
      const end = this.selectionEnd;
      const currentValue = this.value;
      
      this.value = currentValue.substring(0, start) + finalText + currentValue.substring(end);
      
      // 커서 위치 조정
      const newPosition = start + finalText.length;
      this.setSelectionRange(newPosition, newPosition);
      
      // input 이벤트 트리거
      this.dispatchEvent(new Event('input', { bubbles: true }));
    });
    
    // input 이벤트로 잘못된 문자 제거
    input.addEventListener('input', function(e) {
      // e, E, +, - 등의 문자 제거
      const value = this.value;
      const cleaned = value.replace(/[eE+\-]/g, '');
      
      if (value !== cleaned) {
        this.value = cleaned;
      }
    });
  });
}

/**
 * 주소에서 우편번호와 도시 이름 자동 추출 (비활성화)
 */
function extractPostalCodeFromAddress() {
  // 이 기능을 비활성화하여 자동으로 채워지지 않도록 함
  console.log('Address auto-extraction disabled - users must enter manually');
  return;
  
  /**
   * 주소에서 도시 이름만 추출
   * 스트리트 이름, 우편번호, 주(Province)는 제외
   */
  function extractCityName(address) {
    if (!address || address.trim() === '') return null;
    
    // 캐나다 주요 도시 목록 (Alberta 주 위주)
    const majorCities = [
      'Calgary', 'Edmonton', 'Red Deer', 'Lethbridge', 'Medicine Hat',
      'Grande Prairie', 'Airdrie', 'Spruce Grove', 'Okotoks', 'Fort McMurray',
      'Chestermere', 'Leduc', 'Cochrane', 'Camrose', 'Lloydminster',
      'Brooks', 'Cold Lake', 'Wetaskiwin', 'Lacombe', 'Stony Plain',
      'Canmore', 'Banff', 'Jasper', 'Sylvan Lake', 'Hinton',
      'St. Albert', 'Beaumont', 'Fort Saskatchewan', 'Strathmore', 'Olds'
    ];
    
    let cleanAddress = address.trim();
    
    // 1. 먼저 알려진 도시 이름과 직접 매칭 시도 (대소문자 무시)
    for (const city of majorCities) {
      const regex = new RegExp(`\\b${city}\\b`, 'i');
      if (regex.test(cleanAddress)) {
        return city; // 정확한 케이스로 반환
      }
    }
    
    // 2. 알려진 도시를 찾지 못한 경우, 패턴으로 추출
    // 우편번호 제거 (A1A 1A1 또는 A1A1A1 패턴)
    cleanAddress = cleanAddress.replace(/\b[A-Z]\d[A-Z]\s*\d[A-Z]\d\b/gi, '');
    
    // 주 이름 제거 (Alberta, AB 등)
    cleanAddress = cleanAddress.replace(/\b(Alberta|AB)\b/gi, '');
    
    // 캐나다 다른 주 코드 제거
    cleanAddress = cleanAddress.replace(/\b(BC|ON|QC|MB|SK|NS|NB|PE|NL|NT|YT|NU)\b/g, '');
    
    // 쉼표로 분리
    const parts = cleanAddress.split(',').map(part => part.trim()).filter(part => part.length > 0);
    
    if (parts.length === 0) return null;
    
    // 3. 각 파트를 검사하여 도시 이름 찾기
    let cityPart = null;
    
    for (let i = 0; i < parts.length; i++) {
      const part = parts[i].trim();
      
      // 빈 문자열 건너뜀
      if (part.length === 0) continue;
      
      // 숫자로 시작하면 스트리트 주소일 가능성이 높으므로 건너뜀
      if (/^\d+/.test(part)) {
        continue;
      }
      
      // Street, Avenue, Road, Drive 등의 키워드가 있으면 스트리트 주소이므로 건너뜀
      if (/\b(street|st|avenue|ave|road|rd|drive|dr|boulevard|blvd|lane|ln|way|court|ct|circle|cir|place|pl|crescent|cres|parkway|pkwy|trail|terrace|heights|close)\b/i.test(part)) {
        continue;
      }
      
      // North, South, East, West, NE, NW, SE, SW 같은 방향 표시만 있으면 건너뜀
      if (/^(north|south|east|west|ne|nw|se|sw)$/i.test(part)) {
        continue;
      }
      
      // 너무 짧으면 (2글자 이하) 건너뜀
      if (part.length <= 2) {
        continue;
      }
      
      // 조건을 통과한 첫 번째 파트가 도시 이름
      cityPart = part;
      break;
    }
    
    // 4. 도시를 찾지 못한 경우, 숫자와 스트리트 키워드를 제거한 후 가장 의미있는 단어 찾기
    if (!cityPart) {
      const wordsOnly = cleanAddress
        .replace(/\d+/g, '') // 모든 숫자 제거
        .replace(/\b(street|st|avenue|ave|road|rd|drive|dr|boulevard|blvd|lane|ln|way|court|ct|circle|cir|place|pl|crescent|cres|parkway|pkwy|trail|terrace|heights|close)\b/gi, '') // 스트리트 키워드 제거
        .replace(/\b(north|south|east|west|ne|nw|se|sw)\b/gi, '') // 방향 제거
        .split(/[\s,]+/) // 공백과 쉼표로 분리
        .filter(word => word.length > 2) // 2글자 이하 제거
        .map(word => word.trim())
        .filter(word => word.length > 0);
      
      // 가장 긴 단어를 도시 이름으로 추정
      if (wordsOnly.length > 0) {
        cityPart = wordsOnly.reduce((longest, current) => 
          current.length > longest.length ? current : longest
        );
      }
    }
    
    // 5. 도시 이름의 첫 글자를 대문자로 (여러 단어인 경우 각 단어마다)
    if (cityPart) {
      // St. 같은 약어 처리
      if (cityPart.toLowerCase().startsWith('st.') || cityPart.toLowerCase().startsWith('st ')) {
        cityPart = 'St. ' + cityPart.substring(cityPart.indexOf(' ') + 1);
      }
      
      cityPart = cityPart.split(' ')
        .map(word => {
          if (word.length === 0) return word;
          // 특수 케이스: St., Dr. 등은 그대로 유지
          if (word.endsWith('.')) {
            return word.charAt(0).toUpperCase() + word.slice(1).toLowerCase();
          }
          return word.charAt(0).toUpperCase() + word.slice(1).toLowerCase();
        })
        .join(' ');
    }
    
    return cityPart;
  }
}

/**
 * 폼 데이터 수집
 */
function collectFormData() {
  const form = document.getElementById('offerForm');
  if (!form) return {};

  const data = {};
  const formElements = new FormData(form);

  for (let [key, value] of formElements.entries()) {
    // Handle array fields (checkboxes with same name)
    if (key.endsWith('[]')) {
      const baseKey = key.slice(0, -2);
      if (!data[baseKey]) {
        data[baseKey] = [];
      }
      data[baseKey].push(value);
    } else {
      data[key] = value;
    }
  }

  // Handle financing_schedule_type array (convert to single value or comma-separated)
  if (data['financing_schedule_type[]']) {
    const types = data['financing_schedule_type[]'];
    if (Array.isArray(types) && types.length > 0) {
      data['financing_schedule_type'] = types.length === 1 ? types[0] : types.join(',');
    }
    delete data['financing_schedule_type[]'];
  }

  // Handle financing_schedule_security array
  if (data['financing_schedule_security[]']) {
    const securities = data['financing_schedule_security[]'];
    if (Array.isArray(securities)) {
      data['financing_schedule_security'] = JSON.stringify(securities);
    }
    delete data['financing_schedule_security[]'];
  }

  // Handle financing_schedule_documents_provided array
  if (data['financing_schedule_documents_provided[]']) {
    const documents = data['financing_schedule_documents_provided[]'];
    if (Array.isArray(documents)) {
      data['financing_schedule_documents_provided'] = JSON.stringify(documents);
    }
    delete data['financing_schedule_documents_provided[]'];
  }

  // Handle documents_provided_other field name
  if (data['financing_schedule_documents_provided_other']) {
    data['financing_schedule_documents_provided_other'] = data['financing_schedule_documents_provided_other'];
  }

  // Remove commas from purchase_price and deposit amounts for data collection
  if (data['purchase_price']) {
    data['purchase_price'] = data['purchase_price'].replace(/,/g, '');
  }
  if (data['deposit_amount_1']) {
    data['deposit_amount_1'] = data['deposit_amount_1'].replace(/,/g, '');
  }
  if (data['deposit_amount_2']) {
    data['deposit_amount_2'] = data['deposit_amount_2'].replace(/,/g, '');
  }

  // 체크박스 처리 (unchecked checkboxes)
  const checkboxes = form.querySelectorAll('input[type="checkbox"]');
  checkboxes.forEach(cb => {
    const name = cb.name.replace('[]', '');
    if (!cb.checked && !data[name] && !name.endsWith('[]')) {
      // Only set 'no' for single checkboxes, not arrays
      if (!cb.name.endsWith('[]')) {
        data[name] = 'no';
      }
    }
  });

  formData = data;
  return data;
}

/**
 * 드래프트 데이터 로드
 */
function loadDraftData() {
  if (typeof draftData !== 'undefined' && Object.keys(draftData).length > 0) {
    // 자동으로 채우지 않을 필드들 (주소 관련 필드만)
    const excludeFields = [
      'house_number', 'street_name', 'street_type', 'city', 'state', 'postal_code',
      'property_municipal_address', 'property_municipality', 'property_postal_code',
      'latitude', 'longitude'
    ];
    
    // Legal Description 필드들은 셀러가 입력한 정보가 있으면 자동으로 채워짐
    const legalDescriptionFields = [
      'property_legal_plan', 'property_legal_block', 'property_legal_lot', 'property_legal_other'
    ];
    
    // 드래프트 데이터가 있으면 폼에 채우기 (제외 필드 제외)
    for (let key in draftData) {
      if (excludeFields.includes(key)) {
        continue; // 주소 관련 필드는 자동으로 채우지 않음
      }
      
      // Handle financing_schedule_type (can be string or array)
      if (key === 'financing_schedule_type') {
        const typeValue = draftData[key];
        if (typeof typeValue === 'string' && typeValue.includes(',')) {
          // Comma-separated string
          const types = typeValue.split(',').map(t => t.trim());
          types.forEach(type => {
            const checkbox = document.querySelector(`input[name="financing_schedule_type[]"][value="${type}"]`);
            if (checkbox) checkbox.checked = true;
          });
        } else if (typeof typeValue === 'string') {
          // Single value
          const checkbox = document.querySelector(`input[name="financing_schedule_type[]"][value="${typeValue}"]`);
          if (checkbox) checkbox.checked = true;
        } else if (Array.isArray(typeValue)) {
          // Array
          typeValue.forEach(type => {
            const checkbox = document.querySelector(`input[name="financing_schedule_type[]"][value="${type}"]`);
            if (checkbox) checkbox.checked = true;
          });
        }
        continue;
      }

      // Handle financing_schedule_security (JSON array)
      if (key === 'financing_schedule_security') {
        let securities = [];
        if (typeof draftData[key] === 'string') {
          try {
            securities = JSON.parse(draftData[key]);
          } catch (e) {
            securities = [draftData[key]];
          }
        } else if (Array.isArray(draftData[key])) {
          securities = draftData[key];
        }
        securities.forEach(security => {
          const checkbox = document.querySelector(`input[name="financing_schedule_security[]"][value="${security}"]`);
          if (checkbox) checkbox.checked = true;
        });
        continue;
      }

      // Handle financing_schedule_documents_provided (JSON array)
      if (key === 'financing_schedule_documents_provided') {
        let documents = [];
        if (typeof draftData[key] === 'string') {
          try {
            documents = JSON.parse(draftData[key]);
          } catch (e) {
            documents = [draftData[key]];
          }
        } else if (Array.isArray(draftData[key])) {
          documents = draftData[key];
        }
        documents.forEach(doc => {
          const checkbox = document.querySelector(`input[name="financing_schedule_documents_provided[]"][value="${doc}"]`);
          if (checkbox) checkbox.checked = true;
        });
        continue;
      }

      
      const element = document.querySelector(`[name="${key}"]`);
      if (element) {
        if (element.type === 'checkbox') {
          element.checked = draftData[key] === 'yes' || draftData[key] === true;
        } else if (element.type === 'radio') {
          if (element.value === draftData[key]) {
            element.checked = true;
          }
        } else {
          // Format phone numbers on load
          if ((key === 'buyer_phone' || key === 'buyer_lawyer_phone') && draftData[key]) {
            element.value = draftData[key];
            // Format the phone number
            formatPhoneInput(element);
          }
          // Format purchase_price with commas on load
          else if (key === 'purchase_price' && draftData[key]) {
            const priceValue = parseFloat(draftData[key]) || 0;
            if (priceValue > 0) {
              element.value = priceValue.toLocaleString('en-US');
              // Update hidden raw value
              const rawInput = document.getElementById('purchasePriceRaw');
              if (rawInput) {
                rawInput.value = priceValue.toString();
              }
            } else {
              element.value = '';
            }
          } else {
            element.value = draftData[key] || '';
          }
        }
      }
    }
    
    // Legal Description 필드들은 셀러 데이터에서도 가져와서 채우기
    if (typeof postData !== 'undefined' && postData) {
      legalDescriptionFields.forEach(fieldName => {
        if (postData[fieldName]) {
          const element = document.querySelector(`[name="${fieldName}"]`);
          if (element) {
            element.value = postData[fieldName];
          }
        }
      });
    }

    // 조건부 필드 표시
    if (draftData.condition_financing === 'yes') {
      toggleConditionDetails('financing', true);
    }
    if (draftData.condition_inspection === 'yes') {
      toggleConditionDetails('inspection', true);
    }
    if (draftData.condition_sale_buyer_property === 'yes') {
      toggleConditionDetails('sale', true);
      // 초기 로드 시 attachment도 설정
      const attachmentField = document.getElementById('attachment_sale_buyer_property');
      if (attachmentField) {
        attachmentField.value = 'yes';
      }
    }
    // Attachment schedules - Mark saved schedules and check checkboxes
    const checkboxMap = {
      'financing': 'attachment_financing_checkbox',
      'manufactured_home': 'attachment_manufactured_home_checkbox',
      'addendum': 'attachment_addendum_checkbox'
    };
    
    if (draftData.attachment_financing === 'yes') {
      savedSchedules.add('financing');
      const checkbox = document.getElementById(checkboxMap['financing']);
      if (checkbox) {
        checkbox.checked = true;
        toggleAttachmentSchedule('financing', true);
      }
    }
    if (draftData.attachment_manufactured_home === 'yes') {
      savedSchedules.add('manufactured_home');
      const checkbox = document.getElementById(checkboxMap['manufactured_home']);
      if (checkbox) {
        checkbox.checked = true;
        toggleAttachmentSchedule('manufactured_home', true);
      }
    }
    if (draftData.attachment_addendum === 'yes') {
      savedSchedules.add('addendum');
      const checkbox = document.getElementById(checkboxMap['addendum']);
      if (checkbox) {
        checkbox.checked = true;
        toggleAttachmentSchedule('addendum', true);
      }
    }
    // Handle dower rights (may be auto-set and disabled)
    const dowerRightsSelect = document.getElementById('dowerRightsApply');
    if (dowerRightsSelect) {
      const dowerValue = draftData.dower_rights_apply || dowerRightsSelect.value || 'no';
      // If select is disabled, it means it's auto-set by seller's marital status
      if (dowerRightsSelect.disabled) {
        // Ensure the correct value is set
        dowerRightsSelect.value = dowerValue;
        // Trigger toggle to show/hide details
        toggleDowerDetails(dowerValue);
      } else if (draftData.dower_rights_apply === 'yes') {
      toggleDowerDetails('yes');
      }
    }
    
    // Handle tenancy response and remedies
    if (draftData.tenancy_buyer_response === 'vacant') {
      setTimeout(() => {
        const vacantSection = document.getElementById('tenancy_vacant_details_section');
        if (vacantSection) {
          vacantSection.style.display = 'block';
          // Initialize remedies checkboxes and details visibility
          const extendCheckbox = document.getElementById('tenancy_remedy_extend');
          const holdbackCheckbox = document.getElementById('tenancy_remedy_holdback');
          if (extendCheckbox && extendCheckbox.checked) {
            toggleRemedyExtendDetails(true);
          }
          if (holdbackCheckbox && holdbackCheckbox.checked) {
            toggleRemedyHoldbackDetails(true);
          }
          // Update defaults if completion_date is available
          if (typeof initializeVacantDefaults === 'function') {
            initializeVacantDefaults();
          }
        }
      }, 100);
    } else if (draftData.tenancy_buyer_response === 'agree') {
      setTimeout(() => {
        const deadlineSection = document.getElementById('tenancy_seller_docs_deadline_section');
        if (deadlineSection) {
          deadlineSection.style.display = 'block';
        }
      }, 100);
    }
  }

  // Setup financing schedule listeners after draft data is loaded
  const financingCheckbox = document.getElementById('attachment_financing_checkbox');
  if (financingCheckbox && financingCheckbox.checked) {
    setTimeout(() => {
      setupFinancingScheduleListeners();
    }, 100);
  }

}

/**
 * 다음 단계로 이동
 */
function nextStep() {
  // 현재 단계 유효성 검사
  if (!validateCurrentStep()) {
    return;
  }

  if (currentStep < totalSteps) {
    currentStep++;
    saveCurrentStep(); // 단계 저장
    updateStepDisplay();
    updateProgress();
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }
}

// Make functions globally available for onclick handlers
window.nextStep = nextStep;

/**
 * 이전 단계로 이동
 */
function prevStep() {
  if (currentStep > 1) {
    currentStep--;
    saveCurrentStep(); // 단계 저장
    updateStepDisplay();
    updateProgress();
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }
}

/**
 * 특정 단계로 이동
 */
function goToStep(step) {
  if (step >= 1 && step <= totalSteps) {
    currentStep = step;
    saveCurrentStep(); // 단계 저장
    updateStepDisplay();
    updateProgress();
    window.scrollTo({ top: 0, behavior: 'smooth' });
  }
}

/**
 * 단계 표시 업데이트
 */
function updateStepDisplay() {
  console.log('updateStepDisplay called, currentStep:', currentStep);
  
  // 먼저 모든 단계의 required 속성을 제거
  const allFields = document.querySelectorAll('.step-content [required]');
  allFields.forEach(field => {
    field.setAttribute('data-was-required', 'true');
    field.removeAttribute('required');
  });
  console.log(`Removed required from ${allFields.length} fields`);
  
  // 모든 step-content 처리
  const stepContents = document.querySelectorAll('.step-content');
  stepContents.forEach((content, index) => {
    const stepNumber = parseInt(content.getAttribute('data-step'));
    
    if (stepNumber === currentStep) {
      // 현재 단계: 표시하고 required 복원
      content.classList.add('active');
      content.style.display = 'block';
      
      const fields = content.querySelectorAll('[data-was-required="true"]');
      fields.forEach(field => {
        field.setAttribute('required', 'required');
      });
      console.log(`Step ${stepNumber}: Active, restored ${fields.length} required fields`);
      
      // Step 1이고 지도가 있으면 지도 크기 재조정
      if (stepNumber === 1 && window.mapOfferInstance) {
        setTimeout(() => {
          window.mapOfferInstance.invalidateSize();
        }, 300);
      }
    } else {
      // 다른 단계: 숨기기
      content.classList.remove('active');
      content.style.display = 'none';
      console.log(`Step ${stepNumber}: Hidden`);
    }
  });

  // currentStep hidden input 업데이트
  const currentStepInput = document.getElementById('currentStep');
  if (currentStepInput) {
    currentStepInput.value = currentStep;
  }
  
  console.log('updateStepDisplay complete - Current visible step:', currentStep);
}

/**
 * 프로그레스 바 업데이트
 */
function updateProgress() {
  // Progress steps 업데이트
  const progressSteps = document.querySelectorAll('.progress-step');
  progressSteps.forEach((step, index) => {
    const stepNum = index + 1;
    if (stepNum < currentStep) {
      step.classList.add('completed');
      step.classList.remove('active');
    } else if (stepNum === currentStep) {
      step.classList.add('active');
      step.classList.remove('completed');
    } else {
      step.classList.remove('active', 'completed');
    }

    // 클릭 이벤트 제거 - 오직 Next 버튼으로만 이동 가능
    step.style.cursor = 'default';
  });

  // Progress line fill 업데이트
  const progressFill = document.querySelector('.progress-line-fill');
  if (progressFill) {
    const percent = ((currentStep - 1) / (totalSteps - 1)) * 100;
    progressFill.style.width = percent + '%';
  }

  // 사이드바 프로그레스 업데이트
  const sidebarProgress = document.querySelectorAll('.progress-status');
  sidebarProgress.forEach((status, index) => {
    const stepNum = index + 1;
    if (stepNum < currentStep) {
      status.textContent = '✓';
      status.classList.add('completed');
      status.classList.remove('active');
    } else if (stepNum === currentStep) {
      status.textContent = '●';
      status.classList.add('active');
      status.classList.remove('completed');
    } else {
      status.textContent = '○';
      status.classList.remove('active', 'completed');
    }
  });
}

/**
 * Setup realtime validation for all form fields
 */
function setupRealtimeValidation() {
  const form = document.getElementById('offerForm');
  if (!form) return;
  
  // 모든 input, select, textarea 필드에 실시간 검증 추가
  const fields = form.querySelectorAll('input, select, textarea');
  
  fields.forEach(field => {
    // readonly나 disabled 필드는 제외
    if (field.readOnly || field.disabled) return;
    
    const validateField = () => {
      let isFieldValid = true;
      
      // 필드 타입에 따라 검증
      if (field.type === 'checkbox' || field.type === 'radio') {
        isFieldValid = field.checked;
      } else if (field.type === 'email') {
        isFieldValid = field.value && /^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(field.value);
      } else if (field.type === 'number') {
        isFieldValid = field.value && parseFloat(field.value) > 0;
      } else if (field.type === 'date' || field.type === 'datetime-local') {
        isFieldValid = !!field.value;
      } else if (field.tagName === 'SELECT') {
        isFieldValid = field.value && field.value !== '';
      } else if (field.tagName === 'TEXTAREA') {
        isFieldValid = field.value && field.value.trim() !== '';
      } else {
        isFieldValid = field.value && field.value.trim() !== '';
      }
      
      // 유효하면 에러 제거
      if (isFieldValid) {
        field.classList.remove('error');
        
        // 에러 메시지 찾아서 제거
        // 1. form-group에서 찾기
        const formGroup = field.closest('.form-group');
        if (formGroup) {
          const errorMessage = formGroup.querySelector('.error-message');
          if (errorMessage) {
            errorMessage.remove();
          }
        } else {
          // 2. 직접 부모에서 찾기
          let parentToCheck = field.parentNode;
          if (parentToCheck.classList.contains('input-with-prefix') || 
              parentToCheck.classList.contains('input-with-suffix')) {
            parentToCheck = parentToCheck.parentNode;
          }
          
          const errorMessage = parentToCheck.querySelector('.error-message');
          if (errorMessage) {
            errorMessage.remove();
          }
        }
      }
    };
    
    // input과 change 이벤트에 리스너 추가
    field.addEventListener('input', validateField);
    field.addEventListener('change', validateField);
  });
  
  console.log('Realtime validation setup complete for', fields.length, 'fields');
}

/**
 * 현재 단계 유효성 검사
 */
function validateCurrentStep() {
  const currentContent = document.querySelector(`.step-content[data-step="${currentStep}"]`);
  if (!currentContent) return true;

  // 기존 에러 메시지 모두 제거
  const existingErrors = currentContent.querySelectorAll('.error-message');
  existingErrors.forEach(err => err.remove());
  const errorFields = currentContent.querySelectorAll('.error');
  errorFields.forEach(field => field.classList.remove('error'));

  let isValid = true;
  let firstInvalidField = null;
  let errorMessages = [];

  // Step 3: Seller's Conditions 체크박스 검증
  if (currentStep === 3) {
    const sellerConditionsCheckbox = document.getElementById('acknowledge_seller_conditions');
    if (sellerConditionsCheckbox) {
      // 셀러 조건이 있는 경우에만 체크박스가 존재함
      if (!sellerConditionsCheckbox.checked) {
        isValid = false;
        sellerConditionsCheckbox.classList.add('error');
        
        // 에러 메시지 표시
        const errorMessage = document.createElement('div');
        errorMessage.className = 'error-message';
        errorMessage.style.cssText = 'color: #dc2626; font-size: 14px; margin-top: 8px; font-weight: 500; padding-left: 30px;';
        errorMessage.textContent = 'Please acknowledge that you have read and understood the seller\'s conditions before proceeding.';
        
        // 체크박스 라벨 다음에 에러 메시지 추가
        const checkboxLabel = sellerConditionsCheckbox.closest('label');
        if (checkboxLabel) {
          checkboxLabel.parentNode.insertBefore(errorMessage, checkboxLabel.nextSibling);
        } else {
          sellerConditionsCheckbox.parentNode.appendChild(errorMessage);
        }
        
        // 알림 표시
        showNotification('Please acknowledge that you have read and understood the seller\'s conditions before proceeding.', 'error');
        
        // 체크박스로 스크롤
        setTimeout(() => {
          sellerConditionsCheckbox.scrollIntoView({ behavior: 'smooth', block: 'center' });
          sellerConditionsCheckbox.focus();
        }, 100);
        
        return false;
      }
    }
  }

  // Step 4: Land Title 체크박스 검증
  if (currentStep === 4) {
    // Land Title 섹션의 문서 확인
    const acknowledgeCheckbox = document.getElementById('acknowledge_standard_encumbrances');
    if (acknowledgeCheckbox) {
      const landTitleSectionBox = acknowledgeCheckbox.closest('.form-section-box');
      if (landTitleSectionBox) {
        const landTitleBadges = landTitleSectionBox.querySelectorAll('.document-badge');
        if (landTitleBadges.length > 0 && !acknowledgeCheckbox.checked) {
          isValid = false;
          acknowledgeCheckbox.classList.add('error');
          
          // 에러 메시지 표시
          const errorMessage = document.createElement('div');
          errorMessage.className = 'error-message';
          errorMessage.style.cssText = 'color: #dc2626; font-size: 14px; margin-top: 8px; font-weight: 500;';
          errorMessage.textContent = 'Please check "I acknowledge and agree to assume standard encumbrances" before proceeding.';
          
          // 체크박스 라벨 다음에 에러 메시지 추가
          const checkboxLabel = acknowledgeCheckbox.closest('label');
          if (checkboxLabel) {
            checkboxLabel.parentNode.insertBefore(errorMessage, checkboxLabel.nextSibling);
          } else {
            acknowledgeCheckbox.parentNode.appendChild(errorMessage);
          }
          
          // 알림 표시
          showNotification('Please acknowledge and agree to assume standard encumbrances before proceeding.', 'error');
          
          // 체크박스로 스크롤
          setTimeout(() => {
            acknowledgeCheckbox.scrollIntoView({ behavior: 'smooth', block: 'center' });
            acknowledgeCheckbox.focus();
          }, 100);
          
          return false;
        }
      }
    }
  }

  // Step 4: RPR 체크박스 검증
  if (currentStep === 4) {
    // RPR 섹션의 문서 확인
    const rprCheckbox = document.getElementById('acknowledge_rpr');
    if (rprCheckbox) {
      const rprSectionBox = rprCheckbox.closest('.form-section-box');
      if (rprSectionBox) {
        const rprBadgesInSection = rprSectionBox.querySelectorAll('.document-badge');
        if (rprBadgesInSection.length > 0 && !rprCheckbox.checked) {
          isValid = false;
          rprCheckbox.classList.add('error');
          
          // 에러 메시지 표시
          const errorMessage = document.createElement('div');
          errorMessage.className = 'error-message';
          errorMessage.style.cssText = 'color: #dc2626; font-size: 14px; margin-top: 8px; font-weight: 500;';
          errorMessage.textContent = 'Please check "I acknowledge that I have reviewed the Real Property Report (RPR)" before proceeding.';
          
          // 체크박스 라벨 다음에 에러 메시지 추가
          const checkboxLabel = rprCheckbox.closest('label');
          if (checkboxLabel) {
            checkboxLabel.parentNode.insertBefore(errorMessage, checkboxLabel.nextSibling);
          } else {
            rprCheckbox.parentNode.appendChild(errorMessage);
          }
          
          // 알림 표시
          showNotification('Please acknowledge that you have reviewed the Real Property Report (RPR) before proceeding.', 'error');
          
          // 체크박스로 스크롤
          setTimeout(() => {
            rprCheckbox.scrollIntoView({ behavior: 'smooth', block: 'center' });
            rprCheckbox.focus();
          }, 100);
          
          return false;
        }
      }
    }
  }

  const requiredFields = currentContent.querySelectorAll('[required]');

  requiredFields.forEach(field => {
    let fieldValid = true;
    let errorText = 'This field is required';

    // 필드 타입별 검증
    if (field.type === 'checkbox') {
      if (!field.checked) {
        fieldValid = false;
        errorText = 'Please check this box';
      }
    } else if (field.type === 'email') {
      if (!field.value) {
        fieldValid = false;
      } else if (!/^[^\s@]+@[^\s@]+\.[^\s@]+$/.test(field.value)) {
        fieldValid = false;
        errorText = 'Please enter a valid email address';
      }
    } else if (field.type === 'tel') {
      if (!field.value) {
        fieldValid = false;
      }
    } else if (field.type === 'number') {
      if (!field.value || parseFloat(field.value) <= 0) {
        fieldValid = false;
        errorText = 'Please enter a valid number greater than 0';
      }
    } else if (field.type === 'date' || field.type === 'datetime-local') {
      if (!field.value) {
        fieldValid = false;
        errorText = 'Please select a date';
      }
    } else if (field.tagName === 'SELECT') {
      if (!field.value || field.value === '') {
        fieldValid = false;
        errorText = 'Please select an option';
      }
    } else if (field.tagName === 'TEXTAREA') {
      if (!field.value || field.value.trim() === '') {
        fieldValid = false;
      }
    } else {
      // 일반 텍스트 입력
      if (!field.value || field.value.trim() === '') {
        fieldValid = false;
      }
    }

    if (!fieldValid) {
      isValid = false;
      field.classList.add('error');
      if (!firstInvalidField) {
        firstInvalidField = field;
      }

      // 에러 메시지 표시
      const errorMsg = document.createElement('span');
      errorMsg.className = 'error-message';
      errorMsg.textContent = errorText;
      errorMsg.style.display = 'block';
      errorMsg.style.color = '#EF4444';
      errorMsg.style.fontSize = '0.8125rem';
      errorMsg.style.marginTop = '0.25rem';
      errorMsg.style.fontWeight = '500';
      
      // 적절한 위치에 에러 메시지 삽입
      let targetParent = field.parentNode;
      
      // input-with-prefix나 input-with-suffix 래퍼가 있는 경우, 그 부모를 찾음
      if (targetParent.classList.contains('input-with-prefix') || 
          targetParent.classList.contains('input-with-suffix')) {
        targetParent = targetParent.parentNode;
      }
      
      if (targetParent.classList.contains('form-group') || 
          targetParent.classList.contains('checkbox-label')) {
        targetParent.appendChild(errorMsg);
      } else {
        targetParent.insertBefore(errorMsg, field.nextSibling);
      }

      // 필드 라벨 추출
      const label = field.parentNode.querySelector('label');
      const fieldName = label ? label.textContent.replace('*', '').trim() : 'Field';
      errorMessages.push(fieldName);
    }
  });

  // Step별 추가 검증
  if (currentStep === 1) {
    // Step 1: 부동산 정보 - 주소와 municipality 필수
    const municipality = currentContent.querySelector('[name="property_municipality"]');
    const postalCode = currentContent.querySelector('[name="property_postal_code"]');
    
    if (!municipality || !municipality.value) {
      showNotification('Please enter the Municipality', 'error');
      isValid = false;
    }
    if (!postalCode || !postalCode.value) {
      showNotification('Please enter the Postal Code', 'error');
      isValid = false;
    }
  } else if (currentStep === 2) {
    // Step 2: 가격 & 계약금 검증
    const purchasePrice = currentContent.querySelector('[name="purchase_price"]');
    const completionDate = currentContent.querySelector('[name="completion_date"]');
    const depositAmount = currentContent.querySelector('[name="deposit_amount_1"]');
    const depositMethod = currentContent.querySelector('[name="deposit_method_1"]');
    const trustee = currentContent.querySelector('[name="trustee_name"]');
    
    if (!purchasePrice) {
      showNotification('Please enter a valid offer amount', 'error');
      isValid = false;
    } else {
      // Remove commas from price value for validation
      const priceValue = purchasePrice.value.replace(/,/g, '');
      if (!priceValue || parseFloat(priceValue) <= 0) {
        showNotification('Please enter a valid offer amount', 'error');
        isValid = false;
      }
    }
    if (!completionDate || !completionDate.value) {
      showNotification('Please select a completion date', 'error');
      isValid = false;
    }
    if (!depositAmount) {
      showNotification('Please enter a deposit amount', 'error');
      isValid = false;
    } else {
      // Remove commas from deposit value for validation
      const depositValue = depositAmount.value.replace(/,/g, '');
      if (!depositValue || parseFloat(depositValue) <= 0) {
        showNotification('Please enter a deposit amount', 'error');
        isValid = false;
      }
    }
    if (!depositMethod || !depositMethod.value) {
      showNotification('Please select a payment method', 'error');
      isValid = false;
    }
    if (!trustee || !trustee.value.trim()) {
      showNotification('Please enter a trustee name', 'error');
      isValid = false;
    }
  } else if (currentStep === 6) {
    // Step 6: 구매자 정보 검증
    const buyerName = currentContent.querySelector('[name="buyer_full_name"]');
    const buyerPhone = currentContent.querySelector('[name="buyer_phone"]');
    const buyerEmail = currentContent.querySelector('[name="buyer_email"]');
    const buyerAddress = currentContent.querySelector('[name="buyer_address"]');
    const offerValidUntil = currentContent.querySelector('[name="offer_open_until"]');
    
    if (!buyerName || !buyerName.value.trim()) {
      showNotification('Please enter your full name', 'error');
      isValid = false;
    }
    if (!buyerPhone || !buyerPhone.value.trim()) {
      showNotification('Please enter your phone number', 'error');
      isValid = false;
    }
    if (!buyerEmail || !buyerEmail.value.trim()) {
      showNotification('Please enter your email address', 'error');
      isValid = false;
    }
    if (!buyerAddress || !buyerAddress.value.trim()) {
      showNotification('Please enter your current address', 'error');
      isValid = false;
    }
    if (!offerValidUntil || !offerValidUntil.value) {
      showNotification('Please select when the offer is valid until', 'error');
      isValid = false;
    }
  } else if (currentStep === 7) {
    // Step 7: 서명 및 최종 확인
    console.log('Validating Step 7 (Signature and Final Review)');
    
    const signatureData = document.getElementById('signatureData');
    console.log('Signature data:', signatureData ? (signatureData.value ? 'Present' : 'Empty') : 'Not found');
    if (!signatureData || !signatureData.value) {
      console.log('Validation failed: Missing signature');
      showNotification('Please complete your signature', 'error');
      alert('Please complete your electronic signature before submitting.');
      isValid = false;
    }

    const agreedToTerms = document.getElementById('agreedToTerms');
    console.log('Agreed to terms:', agreedToTerms ? (agreedToTerms.checked ? 'Yes' : 'No') : 'Not found');
    if (!agreedToTerms || !agreedToTerms.checked) {
      console.log('Validation failed: Terms not agreed');
      showNotification('Please agree to the contract terms', 'error');
      alert('Please agree to the contract terms before submitting.');
      isValid = false;
    }

    const entireAgreement = currentContent.querySelector('[name="entire_agreement_confirmed"]');
    console.log('Entire agreement:', entireAgreement ? (entireAgreement.checked ? 'Yes' : 'No') : 'Not found');
    if (!entireAgreement || !entireAgreement.checked) {
      console.log('Validation failed: Entire agreement not confirmed');
      showNotification('Please confirm the entire agreement', 'error');
      alert('Please confirm that you have read and agree to the entire agreement.');
      isValid = false;
    }

    const buyerInitials = currentContent.querySelector('[name="buyer_initials_text"]');
    console.log('Buyer initials:', buyerInitials ? (buyerInitials.value ? buyerInitials.value : 'Empty') : 'Not found');
    if (!buyerInitials || !buyerInitials.value.trim()) {
      console.log('Validation failed: Missing initials');
      showNotification('Please enter your initials', 'error');
      alert('Please enter your initials before submitting.');
      isValid = false;
    }

    const signedLocation = currentContent.querySelector('[name="buyer_signed_location"]');
    console.log('Signed location:', signedLocation ? (signedLocation.value ? signedLocation.value : 'Empty') : 'Not found');
    if (!signedLocation || !signedLocation.value.trim()) {
      console.log('Validation failed: Missing signing location');
      showNotification('Please enter the signing location', 'error');
      alert('Please enter the location where you are signing this contract.');
      isValid = false;
    }
    
    console.log('Step 7 validation result:', isValid);
  }

  // 에러가 있으면 알림 표시 및 포커스
  if (!isValid) {
    if (errorMessages.length > 0) {
      const fieldList = errorMessages.slice(0, 3).join(', ');
      const additionalFields = errorMessages.length > 3 ? ` and ${errorMessages.length - 3} more` : '';
      showNotification(`Please complete: ${fieldList}${additionalFields}`, 'error');
    }
    
    if (firstInvalidField) {
      setTimeout(() => {
        firstInvalidField.scrollIntoView({ behavior: 'smooth', block: 'center' });
        firstInvalidField.focus();
      }, 100);
    }
  }

  return isValid;
}

// Global variables for attachment schedules
let currentOpenSchedule = null;
let savedSchedules = new Set([]); // Track saved schedules

/**
 * Toggle attachment schedule visibility (checkbox-based)
 */
function toggleAttachmentSchedule(scheduleType, show) {
  const scheduleMap = {
    'financing': 'financing_schedule_details',
    'manufactured_home': 'manufactured_home_schedule_details',
    'addendum': 'addendum_schedule_details'
  };

  const checkboxMap = {
    'financing': 'attachment_financing_checkbox',
    'manufactured_home': 'attachment_manufactured_home_checkbox',
    'addendum': 'attachment_addendum_checkbox'
  };

  // If trying to open a new schedule and current schedule is not saved
  if (show && currentOpenSchedule && currentOpenSchedule !== scheduleType && !savedSchedules.has(currentOpenSchedule)) {
    // Block the action - don't allow opening new schedule
    const checkbox = document.getElementById(checkboxMap[scheduleType]);
    if (checkbox) {
      checkbox.checked = false;
    }
    showNotification('Please save the current schedule before opening another one.', 'warning');
    return;
  }

  const detailsId = scheduleMap[scheduleType];
  if (!detailsId) return;

  const details = document.getElementById(detailsId);
  if (details) {
    details.style.display = show ? 'block' : 'none';
    
    // 필드 required 속성 토글
    const inputs = details.querySelectorAll('input, select, textarea');
    inputs.forEach(input => {
      if (show && input.hasAttribute('data-required')) {
        input.setAttribute('required', 'required');
      } else {
        input.removeAttribute('required');
      }
    });
  }

  // Update current open schedule
  if (show) {
    currentOpenSchedule = scheduleType;
    // Disable other navigation buttons if this schedule is not saved
    if (!savedSchedules.has(scheduleType)) {
      disableOtherNavigationButtons(scheduleType);
    } else {
      enableAllNavigationButtons();
      // If this schedule is saved, show saved state
      setTimeout(() => {
        const saveBtn = document.getElementById(`${scheduleType}_save_btn`);
        const statusIndicator = document.getElementById(`${scheduleType}_status_indicator`);
        const details = document.getElementById(detailsId);
        
        if (saveBtn) {
          saveBtn.classList.add('saved-state');
          const primaryText = saveBtn.querySelector('.btn-text-primary');
          const secondaryText = saveBtn.querySelector('.btn-text-secondary');
          if (primaryText) primaryText.style.display = 'none';
          if (secondaryText) secondaryText.style.display = 'inline';
        }
        if (statusIndicator) statusIndicator.style.display = 'flex';
        if (details) {
          details.classList.add('saved-state');
          enableScheduleFields(scheduleType);
          addScheduleEditListeners(scheduleType);
        }
      }, 50);
    }
  } else {
    // If closing current schedule
    if (currentOpenSchedule === scheduleType) {
      // If it's saved, just close it
      if (savedSchedules.has(scheduleType)) {
        enableAllNavigationButtons();
      } else {
        // If not saved, enable all buttons (user unchecked it)
        enableAllNavigationButtons();
        // Clear financing schedule fields if not saved
        if (scheduleType === 'financing') {
          clearFinancingScheduleFields();
        }
      }
    }
    currentOpenSchedule = null;
    
    // Set attachment field to 'no' when unchecked
    const attachmentFieldMap = {
      'financing': 'attachment_financing',
      'manufactured_home': 'attachment_manufactured_home',
      'addendum': 'attachment_addendum'
    };
    
    const attachmentField = document.querySelector(`input[name="${attachmentFieldMap[scheduleType]}"]`);
    if (attachmentField) {
      attachmentField.value = 'no';
    }
  }

  // Set attachment field to 'yes' when checked
  if (show) {
    const attachmentFieldMap = {
      'financing': 'attachment_financing',
      'manufactured_home': 'attachment_manufactured_home',
      'addendum': 'attachment_addendum'
    };
    
    const attachmentField = document.querySelector(`input[name="${attachmentFieldMap[scheduleType]}"]`);
    if (attachmentField) {
      attachmentField.value = 'yes';
    }
  }

  // Schedule-specific handlers
  if (scheduleType === 'financing' && show) {
    setupFinancingScheduleListeners();
  }
}

/**
 * Disable other navigation buttons except the current one
 */
function disableOtherNavigationButtons(currentScheduleType) {
  const allSchedules = ['financing', 'manufactured_home', 'addendum'];
  const checkboxMap = {
    'financing': 'attachment_financing_checkbox',
    'manufactured_home': 'attachment_manufactured_home_checkbox',
    'addendum': 'attachment_addendum_checkbox'
  };
  
  allSchedules.forEach(type => {
    if (type !== currentScheduleType) {
      const checkbox = document.getElementById(checkboxMap[type]);
      if (checkbox) {
        const label = checkbox.closest('.attachment-nav-btn');
        if (label && !label.classList.contains('disabled')) {
          label.classList.add('disabled');
          checkbox.disabled = true;
        }
      }
    }
  });
}

/**
 * Enable all navigation buttons
 */
function enableAllNavigationButtons() {
  const allCheckboxes = [
    'attachment_financing_checkbox',
    'attachment_manufactured_home_checkbox',
    'attachment_addendum_checkbox'
  ];
  
  allCheckboxes.forEach(checkboxId => {
    const checkbox = document.getElementById(checkboxId);
    if (checkbox) {
      const label = checkbox.closest('.attachment-nav-btn');
      if (label) {
        label.classList.remove('disabled');
        checkbox.disabled = false;
      }
    }
  });
}

/**
 * Save attachment schedule
 */
async function saveAttachmentSchedule(scheduleType) {
  const data = collectFormData();
  data.form_step_completed = currentStep;
  data.form_data_json = JSON.stringify(data);
  data.offer_status = 'draft';

  try {
    const response = await fetch('offers_api.php?action=save_draft', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json'
      },
      body: JSON.stringify(data)
    });

    const result = await response.json();

    if (result.success) {
      // Mark schedule as saved
      savedSchedules.add(scheduleType);
      
      // Enable all navigation buttons
      enableAllNavigationButtons();
      
      // Update button state
      const saveBtn = document.getElementById(`${scheduleType}_save_btn`);
      const statusIndicator = document.getElementById(`${scheduleType}_status_indicator`);
      const details = document.getElementById(`${scheduleType === 'financing' ? 'financing_schedule_details' : scheduleType === 'manufactured_home' ? 'manufactured_home_schedule_details' : 'addendum_schedule_details'}`);
      
      if (saveBtn) {
        saveBtn.classList.add('saved-state');
        const primaryText = saveBtn.querySelector('.btn-text-primary');
        const secondaryText = saveBtn.querySelector('.btn-text-secondary');
        if (primaryText) primaryText.style.display = 'none';
        if (secondaryText) secondaryText.style.display = 'inline';
      }
      
      if (statusIndicator) {
        statusIndicator.style.display = 'flex';
      }
      
      if (details) {
        details.classList.add('saved-state');
        // Make fields editable but keep visual indication they're saved
        enableScheduleFields(scheduleType);
        // Add click listeners to enable immediate editing
        addScheduleEditListeners(scheduleType);
      }
      
      // Update formData
      formData = data;
      updateReviewSummary();
      
      showNotification(`${scheduleType.charAt(0).toUpperCase() + scheduleType.slice(1).replace('_', ' ')} schedule saved successfully`, 'success');

      // offer_id가 새로 생성되었으면 업데이트
      if (result.offer_id) {
        const offerIdInput = document.querySelector('input[name="offer_id"]');
        if (offerIdInput) {
          offerIdInput.value = result.offer_id;
        }
      }
    } else {
      showNotification('Failed to save schedule: ' + (result.message || result.error), 'error');
    }
  } catch (error) {
    console.error('Error saving schedule:', error);
    showNotification('An error occurred while saving. Please try again.', 'error');
  }
}

/**
 * Add edit listeners to schedule fields (enable editing when clicking on saved fields)
 */
function addScheduleEditListeners(scheduleType) {
  const scheduleMap = {
    'financing': 'financing_schedule_details',
    'manufactured_home': 'manufactured_home_schedule_details',
    'addendum': 'addendum_schedule_details'
  };

  const detailsId = scheduleMap[scheduleType];
  if (!detailsId) return;

  const details = document.getElementById(detailsId);
  if (!details) return;
  
  // Mark that listeners have been added
  if (details.hasAttribute('data-edit-listeners-added')) return;
  details.setAttribute('data-edit-listeners-added', 'true');
  
  // Add click listener to enable editing mode
  const inputs = details.querySelectorAll('input, select, textarea');
  inputs.forEach(input => {
    input.addEventListener('focus', function() {
      // Remove saved state when user starts editing
      if (savedSchedules.has(scheduleType)) {
        details.classList.remove('saved-state');
        const saveBtn = document.getElementById(`${scheduleType}_save_btn`);
        if (saveBtn) {
          saveBtn.classList.remove('saved-state');
          const primaryText = saveBtn.querySelector('.btn-text-primary');
          const secondaryText = saveBtn.querySelector('.btn-text-secondary');
          if (primaryText) primaryText.style.display = 'inline';
          if (secondaryText) secondaryText.style.display = 'none';
        }
        const statusIndicator = document.getElementById(`${scheduleType}_status_indicator`);
        if (statusIndicator) statusIndicator.style.display = 'none';
        
        // Mark as unsaved and disable other navigation buttons
        savedSchedules.delete(scheduleType);
        disableOtherNavigationButtons(scheduleType);
      }
    }, { once: false });
  });
}

/**
 * Edit attachment schedule (enable editing mode)
 */
function editAttachmentSchedule(scheduleType) {
  const scheduleMap = {
    'financing': 'financing_schedule_details',
    'manufactured_home': 'manufactured_home_schedule_details',
    'addendum': 'addendum_schedule_details'
  };

  const detailsId = scheduleMap[scheduleType];
  if (!detailsId) return;

  const details = document.getElementById(detailsId);
  if (details) {
    // Enable all form fields
    enableScheduleFields(scheduleType);
    
    // Remove saved state
    details.classList.remove('saved-state');
    
    // Update button state
    const saveBtn = document.getElementById(`${scheduleType}_save_btn`);
    const statusIndicator = document.getElementById(`${scheduleType}_status_indicator`);
    if (saveBtn) {
      saveBtn.classList.remove('saved-state');
      const primaryText = saveBtn.querySelector('.btn-text-primary');
      const secondaryText = saveBtn.querySelector('.btn-text-secondary');
      if (primaryText) primaryText.style.display = 'inline';
      if (secondaryText) secondaryText.style.display = 'none';
    }
    if (statusIndicator) statusIndicator.style.display = 'none';
    
    // Remove from saved schedules (mark as unsaved)
    savedSchedules.delete(scheduleType);
    
    // Disable other navigation buttons while editing
    disableOtherNavigationButtons(scheduleType);
    
    // Setup financing schedule listeners if needed
    if (scheduleType === 'financing') {
      setupFinancingScheduleListeners();
    }
  }
}

/**
 * Disable schedule form fields
 */
function disableScheduleFields(scheduleType) {
  const scheduleMap = {
    'financing': 'financing_schedule_details',
    'manufactured_home': 'manufactured_home_schedule_details',
    'addendum': 'addendum_schedule_details'
  };

  const detailsId = scheduleMap[scheduleType];
  if (!detailsId) return;

  const details = document.getElementById(detailsId);
  if (details) {
    const inputs = details.querySelectorAll('input, select, textarea');
    inputs.forEach(input => {
      input.disabled = true;
      // Only set readonly for text inputs, not checkboxes/radios
      if (input.type !== 'checkbox' && input.type !== 'radio') {
        input.setAttribute('readonly', 'readonly');
      }
    });
  }
}

/**
 * Enable schedule form fields
 */
function enableScheduleFields(scheduleType) {
  const scheduleMap = {
    'financing': 'financing_schedule_details',
    'manufactured_home': 'manufactured_home_schedule_details',
    'addendum': 'addendum_schedule_details'
  };

  const detailsId = scheduleMap[scheduleType];
  if (!detailsId) return;

  const details = document.getElementById(detailsId);
  if (details) {
    const inputs = details.querySelectorAll('input, select, textarea');
    inputs.forEach(input => {
      input.disabled = false;
      input.removeAttribute('readonly');
    });
  }
}

/**
 * Financing Schedule 토글 함수 (backward compatibility)
 */
function toggleFinancingSchedule(show) {
  toggleAttachmentSchedule('financing', show);
}

/**
 * Financing Schedule 필드 초기화 및 드래프트에서 삭제
 */
async function clearFinancingScheduleFields() {
  // Financing Schedule 관련 필드들 초기화
  const financingFields = [
    'financing_schedule_type[]',
    'financing_schedule_type_other_desc',
    'financing_schedule_principal',
    'financing_schedule_interest_rate',
    'financing_schedule_interest_rate_type',
    'financing_schedule_interest_rate_basis',
    'financing_schedule_amortization_years',
    'financing_schedule_term',
    'financing_schedule_term_unit',
    'financing_schedule_payment_schedule',
    'financing_schedule_payment_schedule_other',
    'financing_schedule_first_payment_date',
    'financing_schedule_prepayment_privilege',
    'financing_schedule_prepayment_percent',
    'financing_schedule_prepayment_other',
    'financing_schedule_security[]',
    'financing_schedule_security_other',
    'financing_schedule_due_on_sale',
    'financing_schedule_current_lender',
    'financing_schedule_current_rate_term',
    'financing_schedule_lender_consent_deadline',
    'financing_schedule_conditions_precedent_date',
    'financing_schedule_documents_provided[]',
    'financing_schedule_documents_provided_other'
  ];

  // 모든 필드 초기화
  financingFields.forEach(fieldName => {
    const elements = document.querySelectorAll(`[name="${fieldName}"]`);
    elements.forEach(element => {
      if (element.type === 'checkbox' || element.type === 'radio') {
        element.checked = false;
      } else {
        element.value = '';
      }
    });
  });

  // Conditional wrapper 숨기기
  const conditionalWrappers = [
    'financing_type_other_desc_wrapper',
    'payment_schedule_other_wrapper',
    'prepayment_other_wrapper',
    'security_other_wrapper',
    'documents_other_wrapper'
  ];
  conditionalWrappers.forEach(wrapperId => {
    const wrapper = document.getElementById(wrapperId);
    if (wrapper) {
      wrapper.style.display = 'none';
    }
  });

  // 드래프트 데이터 업데이트 및 저장
  const data = collectFormData();
  data.attachment_financing = 'no';
  
  // Financing schedule 관련 필드들을 null로 설정
  const financingScheduleFields = [
    'financing_schedule_type',
    'financing_schedule_type_other_desc',
    'financing_schedule_principal',
    'financing_schedule_interest_rate',
    'financing_schedule_interest_rate_type',
    'financing_schedule_interest_rate_basis',
    'financing_schedule_amortization_years',
    'financing_schedule_term',
    'financing_schedule_term_unit',
    'financing_schedule_payment_schedule',
    'financing_schedule_payment_schedule_other',
    'financing_schedule_first_payment_date',
    'financing_schedule_prepayment_privilege',
    'financing_schedule_prepayment_percent',
    'financing_schedule_prepayment_other',
    'financing_schedule_security',
    'financing_schedule_security_other',
    'financing_schedule_due_on_sale',
    'financing_schedule_current_lender',
    'financing_schedule_current_rate_term',
    'financing_schedule_lender_consent_deadline',
    'financing_schedule_conditions_precedent_date',
    'financing_schedule_documents_provided',
    'financing_schedule_documents_provided_other'
  ];

  financingScheduleFields.forEach(field => {
    data[field] = null;
  });

  data.form_step_completed = currentStep;
  data.form_data_json = JSON.stringify(data);
  data.offer_status = 'draft';

  try {
    const response = await fetch('offers_api.php?action=save_draft', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json'
      },
      body: JSON.stringify(data)
    });

    const result = await response.json();
    if (result.success) {
      console.log('Financing schedule draft data cleared successfully');
      // formData도 업데이트
      formData = data;
      updateReviewSummary();
    } else {
      console.error('Failed to clear financing schedule draft:', result.message || result.error);
    }
  } catch (error) {
    console.error('Error clearing financing schedule draft:', error);
  }
}

/**
 * Setup event listeners for financing schedule conditional fields
 */
function setupFinancingScheduleListeners() {
  // Financing Type Other
  const financingTypeOther = document.getElementById('financing_type_other');
  const financingTypeOtherWrapper = document.getElementById('financing_type_other_desc_wrapper');
  if (financingTypeOther && financingTypeOtherWrapper) {
    financingTypeOther.addEventListener('change', function() {
      financingTypeOtherWrapper.style.display = this.checked ? 'block' : 'none';
    });
    // Initialize on load
    financingTypeOtherWrapper.style.display = financingTypeOther.checked ? 'block' : 'none';
  }

  // Payment Schedule Other
  const paymentScheduleOther = document.getElementById('payment_schedule_other');
  const paymentScheduleOtherWrapper = document.getElementById('payment_schedule_other_wrapper');
  if (paymentScheduleOther && paymentScheduleOtherWrapper) {
    paymentScheduleOther.addEventListener('change', function() {
      paymentScheduleOtherWrapper.style.display = this.checked ? 'block' : 'none';
    });
    // Initialize on load
    const paymentScheduleRadios = document.querySelectorAll('input[name="financing_schedule_payment_schedule"]');
    paymentScheduleRadios.forEach(radio => {
      radio.addEventListener('change', function() {
        paymentScheduleOtherWrapper.style.display = (this.value === 'other' && this.checked) ? 'block' : 'none';
      });
    });
    paymentScheduleOtherWrapper.style.display = (paymentScheduleOther.checked) ? 'block' : 'none';
  }

  // Prepayment Privilege Other
  const prepaymentOther = document.getElementById('prepayment_other');
  const prepaymentOtherWrapper = document.getElementById('prepayment_other_wrapper');
  if (prepaymentOther && prepaymentOtherWrapper) {
    const prepaymentRadios = document.querySelectorAll('input[name="financing_schedule_prepayment_privilege"]');
    prepaymentRadios.forEach(radio => {
      radio.addEventListener('change', function() {
        prepaymentOtherWrapper.style.display = (this.value === 'other' && this.checked) ? 'block' : 'none';
      });
    });
    prepaymentOtherWrapper.style.display = (prepaymentOther.checked) ? 'block' : 'none';
  }

  // Security Other
  const securityOther = document.getElementById('security_other');
  const securityOtherWrapper = document.getElementById('security_other_wrapper');
  if (securityOther && securityOtherWrapper) {
    securityOther.addEventListener('change', function() {
      securityOtherWrapper.style.display = this.checked ? 'block' : 'none';
    });
    securityOtherWrapper.style.display = securityOther.checked ? 'block' : 'none';
  }

  // Documents Other
  const documentsOther = document.getElementById('documents_other');
  const documentsOtherWrapper = document.getElementById('documents_other_wrapper');
  if (documentsOther && documentsOtherWrapper) {
    documentsOther.addEventListener('change', function() {
      documentsOtherWrapper.style.display = this.checked ? 'block' : 'none';
    });
    documentsOtherWrapper.style.display = documentsOther.checked ? 'block' : 'none';
  }
}

/**
 * 조건부 상세 정보 토글
 */
function toggleConditionDetails(conditionType, show) {
  const details = document.getElementById(`${conditionType}-details`);
  if (details) {
    details.style.display = show ? 'block' : 'none';

    // Sale of Buyer's Property 조건의 경우 자동으로 attachment 설정
    if (conditionType === 'sale') {
      const attachmentField = document.getElementById('attachment_sale_buyer_property');
      if (attachmentField) {
        attachmentField.value = show ? 'yes' : 'no';
      }
    }

    // 필드 required 속성 토글
    const inputs = details.querySelectorAll('input, select, textarea');
    inputs.forEach(input => {
      if (show && input.hasAttribute('data-required')) {
        input.setAttribute('required', 'required');
      } else {
        input.removeAttribute('required');
      }
    });
  }
}

/**
 * Dower Rights 상세 정보 토글
 */
function toggleDowerDetails(value) {
  const details = document.getElementById('dower-details');
  if (details) {
    details.style.display = value === 'yes' ? 'block' : 'none';

    const inputs = details.querySelectorAll('input');
    inputs.forEach(input => {
      if (value === 'yes') {
        input.setAttribute('required', 'required');
      } else {
        input.removeAttribute('required');
      }
    });
  }
}

/**
 * 리뷰 요약 업데이트
 */
function updateReviewSummary() {
  collectFormData();

  // 주소
  const address = formData.property_municipal_address || '-';
  const municipality = formData.property_municipality || '-';
  document.getElementById('review-address').textContent = address;
  document.getElementById('review-municipality').textContent = municipality;

  // 가격 (콤마 제거 후 포맷팅)
  const price = (formData.purchase_price || '0').toString().replace(/,/g, '');
  document.getElementById('review-price').textContent = '$' + formatNumber(parseFloat(price) || 0);

  // 계약금
  const deposit1 = formData.deposit_amount_1 || 0;
  document.getElementById('review-deposit1').textContent = '$' + formatNumber(deposit1);

  // 완료일
  const completionDate = formData.completion_date || '-';
  document.getElementById('review-completion').textContent = completionDate;

  // 조건부 조항
  const conditionsDiv = document.getElementById('review-conditions');
  let conditionsHtml = '';

  if (formData.condition_financing === 'yes') {
    conditionsHtml += '<div class="condition-item">✓ Financing Condition</div>';
  }
  if (formData.condition_inspection === 'yes') {
    conditionsHtml += '<div class="condition-item">✓ Property Inspection</div>';
  }
  if (formData.condition_sale_buyer_property === 'yes') {
    conditionsHtml += '<div class="condition-item">✓ Sale of Buyer\'s Property</div>';
  }
  if (formData.condition_additional) {
    conditionsHtml += '<div class="condition-item">✓ Additional Conditions</div>';
  }

  if (conditionsHtml === '') {
    conditionsHtml = '<p class="text-muted">No conditions</p>';
  }

  conditionsDiv.innerHTML = conditionsHtml;
}

/**
 * 숫자 포맷팅
 */
function formatNumber(num) {
  return parseFloat(num).toLocaleString('en-US', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2
  });
}

/**
 * 임시저장
 */
async function saveDraft() {
  const data = collectFormData();
  data.form_step_completed = currentStep;
  data.form_data_json = JSON.stringify(data);
  data.offer_status = 'draft';

  try {
    const response = await fetch('offers_api.php?action=save_draft', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json'
      },
      body: JSON.stringify(data)
    });

    const result = await response.json();

    if (result.success) {
      // 성공 메시지 표시
      showNotification('Draft saved successfully', 'success');

      // offer_id가 새로 생성되었으면 업데이트
      if (result.offer_id) {
        document.querySelector('input[name="offer_id"]').value = result.offer_id;
      }
      
      // 현재 단계 저장
      saveCurrentStep();
    } else {
      showNotification('Failed to save draft: ' + (result.message || result.error), 'error');
    }
  } catch (error) {
    console.error('Save draft error:', error);
    showNotification('An error occurred while saving draft', 'error');
  }
}

// Make functions globally available for onclick handlers
window.saveDraft = saveDraft;

/**
 * 폼 제출
 */
async function handleSubmit(e) {
  console.log('handleSubmit called');
  e.preventDefault();

  // Step 7(최종 단계)에서만 제출 가능
  if (currentStep !== totalSteps) {
    showNotification('Please complete all steps before submitting', 'error');
    return;
  }

  // 제출 전 숨겨진 단계의 required 속성을 강제로 제거
  console.log('Cleaning up hidden step required attributes...');
  document.querySelectorAll('.step-content:not(.active) [required]').forEach(field => {
    console.log('Removing required from hidden field:', field.name);
    field.setAttribute('data-was-required', 'true');
    field.removeAttribute('required');
  });

  // 최종 유효성 검사
  console.log('Validating current step...');
  if (!validateCurrentStep()) {
    console.log('Validation failed');
    return;
  }
  
  // Sale of Buyer's Property 조건 특별 검증
  const saleCondition = document.querySelector('input[name="condition_sale_buyer_property"]:checked');
  if (saleCondition && saleCondition.value === 'yes') {
    const propertyAddress = document.querySelector('input[name="buyer_property_address"]').value.trim();
    const saleDeadline = document.querySelector('input[name="condition_sale_date"]').value;
    
    if (!propertyAddress) {
      showNotification('Please enter the property address to be sold', 'error');
      // Step 3로 이동
      goToStep(3);
      document.querySelector('input[name="buyer_property_address"]').focus();
      return;
    }
    
    if (!saleDeadline) {
      showNotification('Please enter the sale deadline for your property', 'error');
      goToStep(3);
      document.querySelector('input[name="condition_sale_date"]').focus();
      return;
    }
  }
  
  console.log('Validation passed');

  // 확인 대화상자
  if (!confirm('Are you sure you want to submit this contract? Once submitted, it cannot be modified.')) {
    console.log('User cancelled submission');
    return;
  }
  console.log('User confirmed submission');

  const submitBtn = document.getElementById('submitBtn');
  submitBtn.disabled = true;
  submitBtn.textContent = 'Submitting...';

  // 폼 데이터 수집 전에 모든 필드의 required 속성 임시 복원
  const allStepContents = document.querySelectorAll('.step-content');
  allStepContents.forEach(content => {
    const fields = content.querySelectorAll('[data-was-required="true"]');
    fields.forEach(field => {
      field.setAttribute('required', 'required');
    });
  });

  const data = collectFormData();
  data.form_step_completed = totalSteps;
  data.form_data_json = JSON.stringify(data);
  data.offer_status = 'pending';
  
  console.log('Submitting data:', data);

  try {
    console.log('Sending request to offers_api.php...');
    const response = await fetch('offers_api.php?action=create_full', {
      method: 'POST',
      headers: {
        'Content-Type': 'application/json'
      },
      body: JSON.stringify(data)
    });

    console.log('Response status:', response.status);
    
    // Get response text once (can only be read once)
    const responseText = await response.text();
    
    // Check if response is actually JSON
    const contentType = response.headers.get('content-type');
    if (!contentType || !contentType.includes('application/json')) {
      console.error('Non-JSON response received:', responseText.substring(0, 500));
      showNotification('An error occurred during submission: Server returned invalid response. Please try again.', 'error');
      submitBtn.disabled = false;
      submitBtn.textContent = 'Submit Offer';
      return;
    }
    
    let result;
    try {
      if (!responseText || responseText.trim() === '') {
        throw new Error('Empty response received');
      }
      result = JSON.parse(responseText);
      console.log('Response data:', result);
    } catch (parseError) {
      console.error('JSON parse error:', parseError);
      console.error('Response text:', responseText.substring(0, 500));
      showNotification('An error occurred during submission: Failed to parse server response. Please try again.', 'error');
      submitBtn.disabled = false;
      submitBtn.textContent = 'Submit Offer';
      return;
    }

    if (result.success) {
      showNotification('Contract submitted successfully! Redirecting to document view...', 'success');
      console.log('Offer ID:', result.offer_id);
      
      // 저장된 단계 정보 삭제
      clearSavedStep();
      
      // 1초 후 문서 페이지로 이동 (PDF 형식)
      setTimeout(() => {
        // offer_id가 있으면 해당 오퍼 문서로 이동
        if (result.offer_id) {
          const redirectUrl = 'offer_file.php?offer_id=' + result.offer_id;
          console.log('Redirecting to:', redirectUrl);
          window.location.href = redirectUrl;
        } else {
          console.log('No offer_id, redirecting to offers.php');
          window.location.href = 'offers.php';
        }
      }, 1000);
    } else {
      console.error('Submission failed:', result);
      const errorMessage = result.message || result.error || 'Unknown error occurred';
      
      // Show alert for duplicate offer or other critical errors
      alert(errorMessage);
      
      showNotification('Submission failed: ' + errorMessage, 'error');
      submitBtn.disabled = false;
      submitBtn.textContent = 'Submit Contract →';
      
      // 실패 시 required 속성 관리 복원
      updateStepDisplay();
      
      // If it's a duplicate offer error, redirect to view lists
      if (errorMessage.includes('already submitted') || errorMessage.includes('already have')) {
        setTimeout(() => {
          window.location.href = '../view_lists.php';
        }, 2000);
      }
    }
  } catch (error) {
    console.error('Submit error:', error);
    showNotification('An error occurred during submission: ' + error.message, 'error');
    submitBtn.disabled = false;
    submitBtn.textContent = 'Submit Contract →';
    
    // 오류 시 required 속성 관리 복원
    updateStepDisplay();
  }
}

/**
 * 알림 표시
 */
function showNotification(message, type = 'info') {
  // 기존 알림 제거
  const existing = document.querySelector('.notification');
  if (existing) {
    existing.remove();
  }

  // 새 알림 생성
  const notification = document.createElement('div');
  notification.className = 'notification notification-' + type;
  notification.textContent = message;

  // 스타일
  notification.style.position = 'fixed';
  notification.style.top = '100px';
  notification.style.right = '2rem';
  notification.style.padding = '1rem 1.5rem';
  notification.style.borderRadius = '8px';
  notification.style.boxShadow = '0 4px 6px rgba(0,0,0,0.1)';
  notification.style.zIndex = '9999';
  notification.style.fontWeight = '600';
  notification.style.fontSize = '0.9375rem';
  notification.style.animation = 'slideIn 0.3s ease';

  if (type === 'success') {
    notification.style.background = '#10B981';
    notification.style.color = 'white';
  } else if (type === 'error') {
    notification.style.background = '#EF4444';
    notification.style.color = 'white';
  } else {
    notification.style.background = '#3B82F6';
    notification.style.color = 'white';
  }

  document.body.appendChild(notification);

  // 3초 후 자동 제거
  setTimeout(() => {
    notification.style.animation = 'slideOut 0.3s ease';
    setTimeout(() => {
      notification.remove();
    }, 300);
  }, 3000);
}

// CSS 애니메이션 추가
const style = document.createElement('style');
style.textContent = `
  @keyframes slideIn {
    from {
      transform: translateX(400px);
      opacity: 0;
    }
    to {
      transform: translateX(0);
      opacity: 1;
    }
  }
  
  @keyframes slideOut {
    from {
      transform: translateX(0);
      opacity: 1;
    }
    to {
      transform: translateX(400px);
      opacity: 0;
    }
  }

  .error {
    border-color: #EF4444 !important;
  }
`;
document.head.appendChild(style);

// 자동 저장 (5분마다)
setInterval(() => {
  if (currentStep > 1 && currentStep < totalSteps) {
    saveDraft();
  }
}, 300000); // 5분

/**
 * Deposit percentage 버튼 초기화 및 이벤트 리스너 등록
 */
function initDepositPercentageButtons() {
  const percentageButtons = document.querySelectorAll('.percentage-btn');
  
  percentageButtons.forEach(button => {
    button.addEventListener('click', function() {
      const percentage = parseFloat(this.getAttribute('data-percentage'));
      const targetId = this.getAttribute('data-target');
      const targetInput = document.getElementById(targetId);
      const purchasePriceInput = document.getElementById('purchasePrice');
      
      if (!purchasePriceInput || !targetInput) {
        showNotification('Please enter the offer amount first', 'error');
        return;
      }
      
      // Remove commas from price value
      const priceValue = purchasePriceInput.value.replace(/,/g, '');
      const purchasePrice = parseFloat(priceValue);
      
      if (!purchasePrice || purchasePrice <= 0) {
        showNotification('Please enter a valid offer amount', 'error');
        return;
      }
      
      // 퍼센티지에 따라 deposit amount 계산
      const depositAmount = Math.round(purchasePrice * (percentage / 100));
      
      // Format deposit amount with commas
      const formattedAmount = depositAmount.toLocaleString('en-US');
      targetInput.value = formattedAmount;
      
      // Update hidden raw value if exists
      const rawInputId = targetId === 'depositAmount1' ? 'depositAmount1Raw' : 'depositAmount2Raw';
      const rawInput = document.getElementById(rawInputId);
      if (rawInput) {
        rawInput.value = depositAmount.toString();
      }
      
      // 에러 클래스 제거
      targetInput.classList.remove('error');
      
      // 에러 메시지 제거
      const formGroup = targetInput.closest('.form-group');
      if (formGroup) {
        const errorMessage = formGroup.querySelector('.error-message');
        if (errorMessage) {
          errorMessage.remove();
        }
      }
      
      // 에러 제거를 위한 이벤트 트리거
      const inputEvent = new Event('input', { bubbles: true });
      targetInput.dispatchEvent(inputEvent);
      
      // Second Deposit의 경우 Payment Method와 Date를 필수로 설정
      if (targetId === 'depositAmount2' && depositAmount > 0) {
        const depositMethod2 = document.querySelector('[name="deposit_method_2"]');
        const depositDate2 = document.querySelector('[name="deposit_date_2"]');
        
        if (depositMethod2) {
          depositMethod2.setAttribute('required', 'required');
          const label = depositMethod2.closest('.form-group')?.querySelector('label');
          if (label && !label.textContent.includes('*')) {
            label.innerHTML = label.innerHTML.replace('Payment Method', 'Payment Method *');
          }
        }
        if (depositDate2) {
          depositDate2.setAttribute('required', 'required');
          const label = depositDate2.closest('.form-group')?.querySelector('label');
          if (label && !label.textContent.includes('*')) {
            label.innerHTML = label.innerHTML.replace('Due Date', 'Due Date *');
          }
        }
      }
      
      // 같은 그룹의 다른 버튼에서 active 클래스 제거
      const parentSection = this.closest('.deposit-input-section');
      if (parentSection) {
        parentSection.querySelectorAll('.percentage-btn').forEach(btn => {
          btn.classList.remove('active');
        });
      }
      
      // 현재 버튼에 active 클래스 추가
      this.classList.add('active');
      
      // 성공 알림
      showNotification(`Deposit amount set to $${depositAmount.toLocaleString()} (${percentage}%)`, 'success');
    });
  });
  
  // 사용자가 직접 amount를 입력하면 active 클래스 제거
  const depositInputs = document.querySelectorAll('#depositAmount1, #depositAmount2');
  depositInputs.forEach(input => {
    input.addEventListener('input', function() {
      const parentSection = this.closest('.deposit-input-section');
      if (parentSection) {
        parentSection.querySelectorAll('.percentage-btn').forEach(btn => {
          btn.classList.remove('active');
        });
      }
    });
  });
  
  // Second Deposit Amount 변경 시 Payment Method와 Date 필수 여부 업데이트
  const depositAmount2 = document.getElementById('depositAmount2');
  if (depositAmount2) {
    const updateSecondDepositRequired = () => {
      const amount = parseFloat(depositAmount2.value) || 0;
      const depositMethod2 = document.querySelector('[name="deposit_method_2"]');
      const depositDate2 = document.querySelector('[name="deposit_date_2"]');
      
      if (amount > 0) {
        // Amount가 입력되면 Payment Method와 Date를 필수로 설정
        if (depositMethod2) {
          depositMethod2.setAttribute('required', 'required');
          const label = depositMethod2.closest('.form-group')?.querySelector('label');
          if (label && !label.textContent.includes('*')) {
            label.innerHTML = label.innerHTML.replace('Payment Method', 'Payment Method *');
          }
        }
        if (depositDate2) {
          depositDate2.setAttribute('required', 'required');
          const label = depositDate2.closest('.form-group')?.querySelector('label');
          if (label && !label.textContent.includes('*')) {
            label.innerHTML = label.innerHTML.replace('Due Date', 'Due Date *');
          }
        }
      } else {
        // Amount가 0이거나 비어있으면 required 제거
        if (depositMethod2) {
          depositMethod2.removeAttribute('required');
          const label = depositMethod2.closest('.form-group')?.querySelector('label');
          if (label) {
            label.innerHTML = label.innerHTML.replace('Payment Method *', 'Payment Method');
          }
        }
        if (depositDate2) {
          depositDate2.removeAttribute('required');
          const label = depositDate2.closest('.form-group')?.querySelector('label');
          if (label) {
            label.innerHTML = label.innerHTML.replace('Due Date *', 'Due Date');
          }
        }
      }
    };
    
    // input과 change 이벤트에 리스너 추가
    depositAmount2.addEventListener('input', updateSecondDepositRequired);
    depositAmount2.addEventListener('change', updateSecondDepositRequired);
    
    // 초기 로드 시에도 체크
    updateSecondDepositRequired();
  }
}

/**
 * Financing Percentage 자동 계산 초기화
 * Step 2의 Purchase Price와 Deposits를 기반으로 Step 3의 Financing Percentage를 자동 계산
 */
function initFinancingPercentageCalculation() {
  const purchasePriceInput = document.getElementById('purchasePrice');
  const depositAmount1Input = document.getElementById('depositAmount1');
  const depositAmount2Input = document.getElementById('depositAmount2');
  const financingPercentInput = document.querySelector('[name="condition_financing_percent"]');
  
  if (!purchasePriceInput || !depositAmount1Input || !depositAmount2Input || !financingPercentInput) {
    console.warn('Financing percentage calculation: Required inputs not found');
    return;
  }
  
  /**
   * Financing Percentage 계산 함수
   * 공식: ((Purchase Price - Total Deposit) / Purchase Price) × 100
   */
  const calculateFinancingPercentage = () => {
    // Remove commas from price and deposit values
    const priceValue = purchasePriceInput.value.replace(/,/g, '');
    const purchasePrice = parseFloat(priceValue) || 0;
    const deposit1Value = depositAmount1Input.value.replace(/,/g, '');
    const deposit2Value = depositAmount2Input.value.replace(/,/g, '');
    const deposit1 = parseFloat(deposit1Value) || 0;
    const deposit2 = parseFloat(deposit2Value) || 0;
    
    // Purchase Price가 비어있거나 0이면 계산하지 않음
    if (!purchasePrice || purchasePrice <= 0) {
      return;
    }
    
    // Total Deposit 계산
    const totalDeposit = deposit1 + deposit2;
    
    // Financing Percentage 계산
    const financingAmount = purchasePrice - totalDeposit;
    const financingPercentage = (financingAmount / purchasePrice) * 100;
    
    // 반올림하여 표시 (소수점 없이)
    const roundedPercentage = Math.round(financingPercentage);
    
    // Financing Percentage 필드에 자동으로 값 설정
    financingPercentInput.value = roundedPercentage;
    
    console.log(`Financing Percentage Auto-calculated: ${roundedPercentage}% (Purchase: $${purchasePrice}, Total Deposit: $${totalDeposit})`);
  };
  
  // Purchase Price 변경 시 자동 계산
  purchasePriceInput.addEventListener('input', calculateFinancingPercentage);
  purchasePriceInput.addEventListener('change', calculateFinancingPercentage);
  
  // Format price input with commas
  if (purchasePriceInput) {
    // Format on input
    purchasePriceInput.addEventListener('input', function(e) {
      formatPriceInput(e.target);
    });
    
    // Format on blur (when user leaves the field)
    purchasePriceInput.addEventListener('blur', function(e) {
      formatPriceInput(e.target);
    });
  }
  
  // Format deposit amount inputs with commas (reuse already declared variables)
  if (depositAmount1Input) {
    depositAmount1Input.addEventListener('input', function(e) {
      formatPriceInput(e.target, 'depositAmount1Raw');
    });
    depositAmount1Input.addEventListener('blur', function(e) {
      formatPriceInput(e.target, 'depositAmount1Raw');
    });
    // First Deposit 변경 시 자동 계산
    depositAmount1Input.addEventListener('input', calculateFinancingPercentage);
    depositAmount1Input.addEventListener('change', calculateFinancingPercentage);
  }
  
  if (depositAmount2Input) {
    depositAmount2Input.addEventListener('input', function(e) {
      formatPriceInput(e.target, 'depositAmount2Raw');
    });
    depositAmount2Input.addEventListener('blur', function(e) {
      formatPriceInput(e.target, 'depositAmount2Raw');
    });
    // Second Deposit 변경 시 자동 계산
    depositAmount2Input.addEventListener('input', calculateFinancingPercentage);
    depositAmount2Input.addEventListener('change', calculateFinancingPercentage);
  }
  
  // 초기 로드 시에도 계산 (draft data가 있는 경우)
  calculateFinancingPercentage();
  
  console.log('Financing Percentage auto-calculation initialized');
}



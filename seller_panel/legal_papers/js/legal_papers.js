/**
 * Title Insurance JavaScript
 * 파일 업로드 및 드래그 앤 드롭 기능
 */

document.addEventListener('DOMContentLoaded', function() {
  const uploadForm = document.getElementById('uploadForm');
  const fileInput = document.getElementById('fileInput');
  const uploadArea = document.getElementById('uploadArea');
  const selectedFile = document.getElementById('selectedFile');
  const fileName = document.getElementById('fileName');
  const uploadBtn = document.getElementById('uploadBtn');

  if (!uploadForm) {
    return; // 업로드 폼이 없으면 종료 (이미 업로드된 경우)
  }

  // 파일 선택 처리
  fileInput.addEventListener('change', function(e) {
    const file = e.target.files[0];
    if (file) {
      displaySelectedFile(file);
    }
  });

  // 드래그 앤 드롭 이벤트
  uploadArea.addEventListener('click', function(e) {
    // 버튼 클릭은 제외 (중복 방지)
    if (e.target.closest('.btn-select')) {
      return;
    }
    fileInput.click();
  });

  uploadArea.addEventListener('dragover', function(e) {
    e.preventDefault();
    e.stopPropagation();
    uploadArea.classList.add('drag-over');
  });

  uploadArea.addEventListener('dragleave', function(e) {
    e.preventDefault();
    e.stopPropagation();
    uploadArea.classList.remove('drag-over');
  });

  uploadArea.addEventListener('drop', function(e) {
    e.preventDefault();
    e.stopPropagation();
    uploadArea.classList.remove('drag-over');

    const files = e.dataTransfer.files;
    if (files.length > 0) {
      const file = files[0];
      
      // PDF 파일만 허용
      if (file.type === 'application/pdf') {
        fileInput.files = files;
        displaySelectedFile(file);
      } else {
        alert('PDF 파일만 업로드할 수 있습니다.');
      }
    }
  });

  // 선택된 파일 표시
  function displaySelectedFile(file) {
    fileName.textContent = file.name;
    selectedFile.style.display = 'flex';
    uploadBtn.disabled = false;
  }

  // 파일 선택 취소
  window.clearFileSelection = function() {
    fileInput.value = '';
    selectedFile.style.display = 'none';
    uploadBtn.disabled = true;
  };

  // 폼 제출 처리
  uploadForm.addEventListener('submit', async function(e) {
    e.preventDefault();

    const file = fileInput.files[0];
    if (!file) {
      alert('파일을 선택해주세요.');
      return;
    }

    // 파일 크기 확인 (10MB)
    const maxSize = 10 * 1024 * 1024;
    if (file.size > maxSize) {
      alert('파일 크기는 10MB를 초과할 수 없습니다.');
      return;
    }

    // PDF 파일인지 확인
    if (file.type !== 'application/pdf') {
      alert('PDF 파일만 업로드할 수 있습니다.');
      return;
    }

    // FormData 생성
    const formData = new FormData(uploadForm);

    // 버튼 비활성화 및 로딩 표시
    uploadBtn.disabled = true;
    uploadBtn.innerHTML = '<span class="spinner"></span> 업로드 중...';

    try {
      console.log('📤 업로드 시작:', file.name);
      
      const response = await fetch('upload_rpr_insurance_api.php', {
        method: 'POST',
        body: formData
      });

      console.log('📥 서버 응답 상태:', response.status);
      
      const responseText = await response.text();
      console.log('📥 서버 응답 내용:', responseText);
      
      let result;
      try {
        result = JSON.parse(responseText);
      } catch (e) {
        console.error('❌ JSON 파싱 오류:', e);
        alert('❌ 서버 응답 오류: ' + responseText.substring(0, 200));
        uploadBtn.disabled = false;
        uploadBtn.innerHTML = '<i class="fas fa-upload"></i> 업로드';
        return;
      }

      if (result.success) {
        alert('✅ ' + result.message);
        // 페이지 새로고침하여 업로드된 파일 목록 갱신
        location.reload();
      } else {
        console.error('❌ 업로드 실패:', result);
        alert('❌ 업로드 실패: ' + result.message);
        uploadBtn.disabled = false;
        uploadBtn.innerHTML = '<i class="fas fa-upload"></i> 업로드';
      }
    } catch (error) {
      console.error('❌ 업로드 에러:', error);
      alert('❌ 업로드 중 오류가 발생했습니다. 콘솔을 확인하세요.');
      uploadBtn.disabled = false;
      uploadBtn.innerHTML = '<i class="fas fa-upload"></i> 업로드';
    }
  });
});

// 파일 삭제 함수
window.deleteFile = async function(fileId, filename) {
  if (!confirm(`"${filename}" 파일을 정말 삭제하시겠습니까?\n\n이 작업은 되돌릴 수 없습니다.`)) {
    return;
  }
  
  try {
    console.log('🗑️ 파일 삭제 시작:', fileId);
    
    const formData = new FormData();
    formData.append('file_id', fileId);
    
    const response = await fetch('delete_rpr_insurance_api.php', {
      method: 'POST',
      body: formData
    });
    
    console.log('📥 서버 응답 상태:', response.status);
    
    const responseText = await response.text();
    console.log('📥 서버 응답 내용:', responseText);
    
    let result;
    try {
      result = JSON.parse(responseText);
    } catch (e) {
      console.error('❌ JSON 파싱 오류:', e);
      alert('❌ 서버 응답 오류: ' + responseText.substring(0, 200));
      return;
    }
    
    if (result.success) {
      alert('✅ ' + result.message);
      // 페이지 새로고침하여 파일 목록 갱신
      location.reload();
    } else {
      console.error('❌ 삭제 실패:', result);
      alert('❌ 삭제 실패: ' + result.message);
    }
  } catch (error) {
    console.error('❌ 삭제 에러:', error);
    alert('❌ 삭제 중 오류가 발생했습니다. 콘솔을 확인하세요.');
  }
};


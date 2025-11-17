document.addEventListener('DOMContentLoaded', function () {
  // Success 메시지 자동 숨김 처리
  const alertSuccess = document.querySelector('.alert-success');
  if (alertSuccess) {
    setTimeout(function() {
      alertSuccess.style.transition = 'opacity 0.5s ease';
      alertSuccess.style.opacity = '0';
      setTimeout(function() {
        alertSuccess.remove();
        // URL에서 success 파라미터 제거
        const url = new URL(window.location);
        url.searchParams.delete('success');
        window.history.replaceState({}, '', url);
      }, 500);
    }, 5000); // 5초 후 사라짐
  }

  // 카드 전체 클릭 시 상세보기로 이동 (버튼 클릭은 제외)
  document.querySelectorAll('.listing-card').forEach(function(card){
    card.addEventListener('click', function(e){
      const isButton = e.target.closest('.btn-primary, .btn-secondary, .btn-resubmit, a, button');
      if (isButton) return; // 버튼/링크 클릭은 기본 동작 유지
      const href = card.getAttribute('data-view-href');
      if (href) {
        window.location.href = href;
      }
    });
  });

  // 삭제 버튼 연결
  document.querySelectorAll('.btn-delete').forEach(function(btn){
    btn.addEventListener('click', function(e){
      e.stopPropagation();
      const postId = btn.getAttribute('data-post-id');
      if (!postId) return;

      if (!confirm('Are you sure you want to delete this listing? This action cannot be undone.')) {
        return;
      }

      const form = new URLSearchParams();
      form.append('action', 'delete');
      form.append('post_id', postId);

      fetch('my_lists.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
        body: form.toString()
      }).then(function(r){ return r.json(); })
        .then(function(d){
          if (d && d.success) {
            // 카드 제거
            const card = btn.closest('.listing-card');
            if (card) card.remove();
          } else {
            alert(d && d.message ? d.message : '삭제에 실패했습니다.');
          }
        })
        .catch(function(){
          alert('서버 통신에 실패했습니다. 잠시 후 다시 시도해주세요.');
        });
    });
  });

  // 재제출 버튼 연결
  document.querySelectorAll('.btn-resubmit').forEach(function(btn){
    btn.addEventListener('click', function(e){
      e.stopPropagation();
      const postId = btn.getAttribute('data-post-id');
      if (!postId) return;

      // 먼저 수정했는지 확인
      if (!confirm('⚠️ Have you edited your listing to address the rejection reasons?\n\nIf not, please click "Edit First" button to make changes before resubmitting.\n\nDo you want to resubmit now?')) {
        return;
      }

      // Disable button and show loading
      btn.disabled = true;
      btn.textContent = 'Submitting...';

      fetch('listing/api/resubmit_for_review.php', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json' },
        body: JSON.stringify({ post_id: postId })
      }).then(function(r){ return r.json(); })
        .then(function(d){
          if (d && d.success) {
            alert('✅ Listing resubmitted successfully! It will be reviewed by our admin team.');
            // Reload page to show updated status
            window.location.reload();
          } else {
            alert('❌ ' + (d && d.message ? d.message : 'Resubmission failed. Please make sure all required fields are complete.'));
            btn.disabled = false;
            btn.textContent = '🔄 Resubmit';
          }
        })
        .catch(function(){
          alert('Connection error. Please try again.');
          btn.disabled = false;
          btn.textContent = '🔄 Resubmit';
        });
    });
  });
});



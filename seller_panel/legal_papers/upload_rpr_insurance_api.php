<?php
/**
 * RPR/Title Insurance 업로드 API
 * Under Review 상태의 매물에 대해 RPR 또는 Title Insurance PDF를 업로드합니다.
 */

// 최상단에서 에러 캐치 시작
ob_start();

// 에러 로깅 활성화
error_reporting(E_ALL);
ini_set('display_errors', 1); // 임시로 에러 표시
ini_set('log_errors', 1);

try {
    session_start();
    require_once '../../config/env_loader.php';

    header('Content-Type: application/json');

    // 로그인 확인
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['username'])) {
        ob_clean();
        echo json_encode(['success' => false, 'message' => '로그인이 필요합니다.']);
        exit;
    }

    $user_id = (int)$_SESSION['user_id'];

    // POST 요청인지 확인
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        ob_clean();
        echo json_encode(['success' => false, 'message' => 'Invalid request method']);
        exit;
    }

    $pdo = getDBConnection();
    
    // POST 데이터 확인
    $post_id = filter_input(INPUT_POST, 'post_id', FILTER_VALIDATE_INT);
    $document_type = $_POST['document_type'] ?? 'rpr_title_insurance';
    
    // 문서 타입 검증
    $allowed_types = ['rpr_title_insurance', 'city_compliance', 'condo_package', 'material_defect_disclosure', 'dower_consent', 'land_title', 'vacant_notice', 'lease_documents', 'rent_ledger', 'condo_land_title', 'condo_plan', 'condo_estoppel', 'condo_bylaws', 'condo_financial', 'condo_reserve_fund', 'condo_insurance', 'condo_management_agreement', 'condo_parking_storage', 'condo_parking_title', 'condo_parking_lease', 'mh_rpr', 'mh_land_title', 'energy_equipment_docs'];
    if (!in_array($document_type, $allowed_types)) {
        $document_type = 'rpr_title_insurance';
    }
    
    if (!$post_id) {
        ob_clean();
        echo json_encode(['success' => false, 'message' => 'Invalid post ID']);
        exit;
    }
    
    // 게시물 소유자 및 상태 확인
    $stmt = $pdo->prepare('SELECT user_id, listing_status FROM post WHERE post_id = ?');
    $stmt->execute([$post_id]);
    $post = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$post) {
        ob_clean();
        echo json_encode(['success' => false, 'message' => '게시물을 찾을 수 없습니다.']);
        exit;
    }
    
    if ((int)$post['user_id'] !== $user_id) {
        ob_clean();
        echo json_encode(['success' => false, 'message' => '권한이 없습니다.']);
        exit;
    }
    
    // 리스팅 생성 중(draft) 또는 심사 중(under_review) 상태에서만 업로드 가능
    $allowed_statuses = ['draft', 'under_review'];
    if (!in_array($post['listing_status'], $allowed_statuses)) {
        ob_clean();
        echo json_encode(['success' => false, 'message' => '리스팅 생성 중 또는 심사 중인 매물만 업로드할 수 있습니다.']);
        exit;
    }
    
    // 파일 업로드 확인 (두 가지 필드명 모두 허용)
    $file_field_name = isset($_FILES['file']) ? 'file' : 'title_insurance_file';
    
    if (!isset($_FILES[$file_field_name])) {
        ob_clean();
        echo json_encode([
            'success' => false, 
            'message' => '파일이 업로드되지 않았습니다.',
            'debug' => array_keys($_FILES)
        ]);
        exit;
    }
    
    if ($_FILES[$file_field_name]['error'] !== UPLOAD_ERR_OK) {
        $errorMsg = 'File upload error code: ' . $_FILES[$file_field_name]['error'];
        ob_clean();
        echo json_encode(['success' => false, 'message' => $errorMsg]);
        exit;
    }
    
    $file = $_FILES[$file_field_name];
    
    // 원본 파일명
    $original_filename = basename($file['name']);
    
    // 파일 검증
    $max_file_size = 10 * 1024 * 1024; // 10MB
    
    // 파일 확장자 확인
    $file_extension = strtolower(pathinfo($original_filename, PATHINFO_EXTENSION));
    if ($file_extension !== 'pdf') {
        ob_clean();
        echo json_encode(['success' => false, 'message' => 'PDF 파일만 업로드할 수 있습니다. (확장자: .' . $file_extension . ')']);
        exit;
    }
    
    // MIME 타입 확인 (fileinfo 확장이 있는 경우에만)
    if (function_exists('finfo_open')) {
        $finfo = finfo_open(FILEINFO_MIME_TYPE);
        $mime_type = finfo_file($finfo, $file['tmp_name']);
        finfo_close($finfo);
        
        $allowed_mime_types = ['application/pdf', 'application/x-pdf'];
        if (!in_array($mime_type, $allowed_mime_types)) {
            ob_clean();
            echo json_encode(['success' => false, 'message' => 'PDF 파일만 업로드할 수 있습니다. (MIME: ' . $mime_type . ')']);
            exit;
        }
    }
    
    // 파일 내용 간단 검증 (PDF 매직 넘버 확인)
    $handle = fopen($file['tmp_name'], 'rb');
    $header = fread($handle, 5);
    fclose($handle);
    
    if (substr($header, 0, 4) !== '%PDF') {
        ob_clean();
        echo json_encode(['success' => false, 'message' => '유효한 PDF 파일이 아닙니다.']);
        exit;
    }
    
    // 파일 크기 확인
    if ($file['size'] > $max_file_size) {
        ob_clean();
        echo json_encode(['success' => false, 'message' => '파일 크기는 10MB를 초과할 수 없습니다.']);
        exit;
    }
    
    // 파일명 생성 (보안을 위해 고유한 이름 생성)
    $file_extension = strtolower(pathinfo($original_filename, PATHINFO_EXTENSION));
    $prefix_map = [
        'condo_package' => 'condo_',
        'condo_land_title' => 'condo_land_title_',
        'condo_plan' => 'condo_plan_',
        'condo_estoppel' => 'condo_estoppel_',
        'condo_bylaws' => 'condo_bylaws_',
        'condo_financial' => 'condo_financial_',
        'condo_reserve_fund' => 'condo_reserve_fund_',
        'condo_insurance' => 'condo_insurance_',
        'condo_management_agreement' => 'condo_mgmt_',
        'condo_parking_storage' => 'condo_parking_',
        'condo_parking_title' => 'condo_parking_title_',
        'condo_parking_lease' => 'condo_parking_lease_',
        'material_defect_disclosure' => 'defect_',
        'dower_consent' => 'dower_',
        'rpr_title_insurance' => 'legal_paper_',
        'city_compliance' => 'compliance_',
        'land_title' => 'land_title_',
        'mh_rpr' => 'mh_rpr_',
        'mh_land_title' => 'mh_land_title_',
        'vacant_notice' => 'vacant_',
        'lease_documents' => 'lease_',
        'rent_ledger' => 'rent_',
        'energy_equipment_docs' => 'energy_equipment_'
    ];
    $prefix = $prefix_map[$document_type] ?? 'legal_paper_';
    $new_filename = $prefix . $post_id . '_' . time() . '_' . uniqid() . '.' . $file_extension;
    
    // 업로드 디렉토리 경로
    $upload_dir = __DIR__ . '/uploads/';
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }
    
    $upload_path = $upload_dir . $new_filename;
    $relative_path = 'seller_panel/legal_papers/uploads/' . $new_filename;
    
    // 파일 이동
    if (!move_uploaded_file($file['tmp_name'], $upload_path)) {
        ob_clean();
        echo json_encode([
            'success' => false, 
            'message' => '파일 업로드 중 오류가 발생했습니다.',
            'debug' => [
                'tmp_name' => $file['tmp_name'],
                'upload_path' => $upload_path,
                'upload_dir_exists' => file_exists($upload_dir),
                'upload_dir_writable' => is_writable($upload_dir)
            ]
        ]);
        exit;
    }
    
    // 파일이 실제로 저장되었는지 확인
    if (!file_exists($upload_path)) {
        ob_clean();
        echo json_encode([
            'success' => false, 
            'message' => '파일이 저장되지 않았습니다.',
            'debug' => [
                'upload_path' => $upload_path,
                'file_exists' => file_exists($upload_path)
            ]
        ]);
        exit;
    }
    
    // 데이터베이스에 저장
    $pdo->beginTransaction();
    
    try {
        // legal_papers 테이블 존재 확인
        $stmt = $pdo->query("SHOW TABLES LIKE 'legal_papers'");
        if ($stmt->rowCount() === 0) {
            throw new Exception('legal_papers 테이블이 존재하지 않습니다. setup/add_legal_papers_table.sql을 실행하세요.');
        }
        
        // Note: Duplicate checking is handled on the client-side per section (Tenancy Information)
        // Server-side duplicate check is removed - each section handles its own duplicate checking
        // This allows the same file name in different sections if needed
        
        // 여러 파일 업로드 지원 - 기존 파일 삭제하지 않고 새 파일 추가
        // 새 레코드 삽입
        $stmt = $pdo->prepare(
            'INSERT INTO legal_papers (post_id, user_id, document_type, file_path, original_filename, file_size, status) 
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $post_id,
            $user_id,
            $document_type,
            $relative_path,
            $original_filename,
            $file['size'],
            'uploaded'
        ]);
        
        // INSERT 직후에 ID 가져오기 (트랜잭션 내에서, commit 전에)
        $inserted_id = $pdo->lastInsertId();
        
        if (!$inserted_id || $inserted_id == 0) {
            $pdo->rollBack();
            throw new Exception('Failed to get inserted record ID from lastInsertId()');
        }
        
        // 트랜잭션 커밋
        $pdo->commit();
        
        // 최종 검증: 파일이 실제로 존재하는지 확인
        if (!file_exists($upload_path)) {
            // DB는 저장되었지만 파일이 없는 경우 롤백할 수 없으므로 로그만 남김
            error_log("WARNING: File uploaded to DB but physical file missing: " . $upload_path);
            ob_clean();
            echo json_encode([
                'success' => false,
                'message' => '파일이 데이터베이스에 저장되었지만 실제 파일이 없습니다.',
                'debug' => [
                    'upload_path' => $upload_path,
                    'file_exists' => file_exists($upload_path),
                    'inserted_id' => $inserted_id
                ]
            ]);
            exit;
        }
        
        // 파일 크기 확인 (0 바이트 파일 체크)
        $actual_file_size = filesize($upload_path);
        if ($actual_file_size === 0 || $actual_file_size !== $file['size']) {
            error_log("WARNING: File size mismatch. Expected: " . $file['size'] . ", Actual: " . $actual_file_size);
        }
        
        $success_messages = [
            'condo_package' => '콘도 문서 패키지가 성공적으로 업로드되었습니다.',
            'condo_land_title' => 'Land Title이 성공적으로 업로드되었습니다.',
            'condo_plan' => 'Condominium Plan이 성공적으로 업로드되었습니다.',
            'condo_estoppel' => 'Estoppel Certificate가 성공적으로 업로드되었습니다.',
            'condo_bylaws' => 'Bylaws가 성공적으로 업로드되었습니다.',
            'condo_financial' => 'Financial Statements가 성공적으로 업로드되었습니다.',
            'condo_reserve_fund' => 'Reserve Fund Study가 성공적으로 업로드되었습니다.',
            'condo_insurance' => 'Insurance Certificate가 성공적으로 업로드되었습니다.',
            'condo_management_agreement' => 'Management Agreement가 성공적으로 업로드되었습니다.',
            'condo_parking_storage' => 'Parking / Storage Proof가 성공적으로 업로드되었습니다.',
            'condo_parking_title' => 'Parking Title이 성공적으로 업로드되었습니다.',
            'condo_parking_lease' => 'Parking Lease Agreement가 성공적으로 업로드되었습니다.',
            'material_defect_disclosure' => 'Material Defect Disclosure가 성공적으로 업로드되었습니다.',
            'dower_consent' => 'Dower 동의서가 성공적으로 업로드되었습니다.',
            'rpr_title_insurance' => 'RPR 또는 Title Insurance가 성공적으로 업로드되었습니다.',
            'city_compliance' => 'Municipal Compliance가 성공적으로 업로드되었습니다.',
            'land_title' => 'Land Title이 성공적으로 업로드되었습니다.',
            'mh_rpr' => 'RPR이 성공적으로 업로드되었습니다.',
            'mh_land_title' => 'Land Title이 성공적으로 업로드되었습니다.',
            'vacant_notice' => 'Vacant Notice가 성공적으로 업로드되었습니다.',
            'lease_documents' => 'Lease Documents가 성공적으로 업로드되었습니다.',
            'rent_ledger' => 'Rent Ledger가 성공적으로 업로드되었습니다.',
            'energy_equipment_docs' => 'Energy Equipment Documents가 성공적으로 업로드되었습니다.'
        ];
        $success_message = $success_messages[$document_type] ?? 'RPR 또는 Title Insurance가 성공적으로 업로드되었습니다.';
        
        // DB에서 저장된 레코드 확인 (검증 목적, 실패해도 파일은 저장되었으므로 성공 처리)
        $saved_record = null;
        try {
            $stmt = $pdo->prepare('SELECT * FROM legal_papers WHERE id = ?');
            $stmt->execute([$inserted_id]);
            $saved_record = $stmt->fetch(PDO::FETCH_ASSOC);
        } catch (Exception $e) {
            error_log("Warning: Could not verify saved record: " . $e->getMessage());
            // 파일은 저장되었으므로 계속 진행
        }
        
        ob_clean();
        echo json_encode([
            'success' => true,
            'message' => $success_message,
            'file_id' => $inserted_id,
            'id' => $inserted_id, // For compatibility
            'document_id' => $inserted_id, // For compatibility
            'filename' => $original_filename,
            'original_filename' => $original_filename, // For compatibility
            'file_path' => $saved_record['file_path'] ?? $relative_path,
            'file_size' => $actual_file_size,
            'verified' => ($saved_record !== null) // 파일과 DB 모두 저장되었음을 확인
        ]);
        
    } catch (Exception $e) {
        $pdo->rollBack();
        
        // 업로드된 파일 삭제
        if (file_exists($upload_path)) {
            @unlink($upload_path);
        }
        
        throw $e;
    }
    
} catch (Exception $e) {
    error_log('RPR/Title Insurance Upload Error: ' . $e->getMessage());
    error_log('Stack trace: ' . $e->getTraceAsString());
    
    // 출력 버퍼 비우기
    ob_clean();
    
    echo json_encode([
        'success' => false, 
        'message' => '서버 오류가 발생했습니다.',
        'error' => $e->getMessage(),
        'file' => basename($e->getFile()),
        'line' => $e->getLine()
    ]);
} catch (Throwable $e) {
    // PHP 7+ 치명적 오류 캐치
    ob_clean();
    
    echo json_encode([
        'success' => false, 
        'message' => 'PHP 치명적 오류',
        'error' => $e->getMessage(),
        'file' => basename($e->getFile()),
        'line' => $e->getLine()
    ]);
}

// 출력 버퍼 플러시
ob_end_flush();

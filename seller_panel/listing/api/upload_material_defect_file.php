<?php
/**
 * Material Defect Issue File Upload API
 * Uploads files for material defect disclosure issues
 */

ob_start();
error_reporting(E_ALL);
ini_set('display_errors', 0);
ini_set('log_errors', 1);

try {
    session_start();
    require_once __DIR__ . '/api_helper.php';
    require_once __DIR__ . '/../../../config/env_loader.php';

    header('Content-Type: application/json');

    // Check authentication
    if (!isset($_SESSION['user_id']) || !isset($_SESSION['username'])) {
        ob_clean();
        echo json_encode(['success' => false, 'message' => '로그인이 필요합니다.']);
        exit;
    }

    $user_id = (int)$_SESSION['user_id'];

    // Check POST request
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        ob_clean();
        echo json_encode(['success' => false, 'message' => 'Invalid request method']);
        exit;
    }

    $pdo = getDBConnection();

    // Get POST data
    $post_id = filter_input(INPUT_POST, 'post_id', FILTER_VALIDATE_INT);
    $category = filter_input(INPUT_POST, 'category', FILTER_SANITIZE_STRING);
    $index = filter_input(INPUT_POST, 'index', FILTER_VALIDATE_INT);
    $file_type = $_POST['file_type'] ?? 'photo'; // 'photo' or 'document'

    if (!$post_id || $category === false || $index === false) {
        ob_clean();
        echo json_encode(['success' => false, 'message' => 'Invalid post ID, category, or index']);
        exit;
    }

    // Verify post ownership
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

    // File upload check
    if (!isset($_FILES['file'])) {
        ob_clean();
        echo json_encode([
            'success' => false,
            'message' => '파일이 업로드되지 않았습니다.'
        ]);
        exit;
    }

    if ($_FILES['file']['error'] !== UPLOAD_ERR_OK) {
        $errorMsg = 'File upload error code: ' . $_FILES['file']['error'];
        ob_clean();
        echo json_encode(['success' => false, 'message' => $errorMsg]);
        exit;
    }

    $file = $_FILES['file'];
    $original_filename = $file['name'];
    $file_size = $file['size'];
    $tmp_name = $file['tmp_name'];

    // Validate file type and extension
    $file_extension = strtolower(pathinfo($original_filename, PATHINFO_EXTENSION));
    $allowed_extensions = ['jpg', 'jpeg', 'png', 'gif', 'pdf', 'doc', 'docx'];
    
    if (!in_array($file_extension, $allowed_extensions)) {
        ob_clean();
        echo json_encode([
            'success' => false,
            'message' => '허용되지 않은 파일 형식입니다. (jpg, jpeg, png, gif, pdf, doc, docx만 허용)'
        ]);
        exit;
    }

    // Check file size (50MB limit)
    $max_size = 50 * 1024 * 1024; // 50MB
    if ($file_size > $max_size) {
        ob_clean();
        echo json_encode([
            'success' => false,
            'message' => '파일 크기가 너무 큽니다. (최대 50MB)'
        ]);
        exit;
    }

    // Create upload directory
    $upload_dir = __DIR__ . '/../file_upload/';
    if (!file_exists($upload_dir)) {
        mkdir($upload_dir, 0777, true);
    }

    // Generate unique filename (same format as existing file_upload files)
    $unique_filename = uniqid() . '_' . time() . '_' . bin2hex(random_bytes(4)) . '.' . $file_extension;
    $upload_path = $upload_dir . $unique_filename;

    // Move uploaded file
    if (!move_uploaded_file($tmp_name, $upload_path)) {
        ob_clean();
        echo json_encode(['success' => false, 'message' => '파일 업로드 중 오류가 발생했습니다.']);
        exit;
    }

    // Verify file was saved
    if (!file_exists($upload_path)) {
        ob_clean();
        echo json_encode(['success' => false, 'message' => '파일이 저장되지 않았습니다.']);
        exit;
    }

    // Get relative path for database storage
    $relative_path = 'seller_panel/listing/file_upload/' . $unique_filename;

    // Prepare file info for JSON storage
    $file_info = [
        'original_filename' => $original_filename,
        'file_path' => $relative_path,
        'file_size' => $file_size,
        'upload_date' => date('Y-m-d H:i:s'),
        'type' => $file['type'] ?? 'application/octet-stream'
    ];

    // Save to legal_papers table
    $pdo->beginTransaction();
    
    try {
        // Check if legal_papers table exists
        $stmt = $pdo->query("SHOW TABLES LIKE 'legal_papers'");
        if ($stmt->rowCount() === 0) {
            throw new Exception('legal_papers 테이블이 존재하지 않습니다.');
        }
        
        // Determine document_type based on file_type
        $document_type = $file_type === 'photo' ? 'material_defect_photo' : 'material_defect_document';
        
        // Store metadata in notes field (JSON format)
        $notes_data = [
            'category' => $category,
            'index' => $index,
            'file_type' => $file_type
        ];
        
        $notes_json = json_encode($notes_data);
        
        // Insert into legal_papers table
        $stmt = $pdo->prepare(
            'INSERT INTO legal_papers (post_id, user_id, document_type, file_path, original_filename, file_size, status, notes) 
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $stmt->execute([
            $post_id,
            $user_id,
            $document_type,
            $relative_path,
            $original_filename,
            $file_size,
            'uploaded',
            $notes_json
        ]);
        
        // Get inserted ID
        $inserted_id = $pdo->lastInsertId();
        
        if (!$inserted_id || $inserted_id == 0) {
            $pdo->rollBack();
            throw new Exception('Failed to get inserted record ID from lastInsertId()');
        }
        
        // Commit transaction
        $pdo->commit();
        
        // Add legal_papers_id to file_info for reference
        $file_info['legal_papers_id'] = $inserted_id;
        
        ob_clean();
        echo json_encode([
            'success' => true,
            'message' => '파일이 성공적으로 업로드되었습니다.',
            'file_info' => $file_info,
            'legal_papers_id' => $inserted_id
        ]);

    } catch (Exception $e) {
        $pdo->rollBack();
        
        // Delete uploaded file if DB insert failed
        if (file_exists($upload_path)) {
            @unlink($upload_path);
        }
        
        error_log("Material defect file upload error: " . $e->getMessage());
        ob_clean();
        echo json_encode([
            'success' => false,
            'message' => '파일 저장 중 오류가 발생했습니다: ' . $e->getMessage()
        ]);
    }

} catch (Exception $e) {
    error_log("Material defect file upload error: " . $e->getMessage());
    ob_clean();
    echo json_encode([
        'success' => false,
        'message' => '서버 오류가 발생했습니다: ' . $e->getMessage()
    ]);
}


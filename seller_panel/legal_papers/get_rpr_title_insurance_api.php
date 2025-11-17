<?php
/**
 * Title Insurance 정보 조회 API
 * 특정 매물의 Title Insurance 정보를 가져옵니다.
 */

session_start();
require_once '../../config/env_loader.php';

header('Content-Type: application/json');

// 로그인 확인
if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => '로그인이 필요합니다.']);
    exit;
}

$user_id = (int)$_SESSION['user_id'];

// GET 요청인지 확인
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    echo json_encode(['success' => false, 'message' => 'Invalid request method']);
    exit;
}

try {
    $pdo = getDBConnection();
    
    $post_id = filter_input(INPUT_GET, 'post_id', FILTER_VALIDATE_INT);
    
    if (!$post_id) {
        echo json_encode(['success' => false, 'message' => 'Invalid post ID']);
        exit;
    }
    
    // 게시물 소유자 확인
    $stmt = $pdo->prepare('SELECT user_id FROM post WHERE post_id = ?');
    $stmt->execute([$post_id]);
    $post = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$post) {
        echo json_encode(['success' => false, 'message' => '게시물을 찾을 수 없습니다.']);
        exit;
    }
    
    if ((int)$post['user_id'] !== $user_id) {
        echo json_encode(['success' => false, 'message' => '권한이 없습니다.']);
        exit;
    }
    
    // Check if document_type is specified (for parking documents)
    $document_type = filter_input(INPUT_GET, 'document_type', FILTER_SANITIZE_STRING);
    
    if ($document_type) {
        // Get specific document type
        $stmt = $pdo->prepare(
            'SELECT id, post_id, file_path, original_filename, file_size, upload_date, status, notes, document_type
             FROM legal_papers 
             WHERE post_id = ? AND user_id = ? AND document_type = ?
             ORDER BY upload_date DESC'
        );
        $stmt->execute([$post_id, $user_id, $document_type]);
        $documents = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        echo json_encode([
            'success' => true,
            'documents' => $documents
        ]);
    } else {
        // Get all legal papers (for backward compatibility)
        $stmt = $pdo->prepare(
            'SELECT id, post_id, file_path, original_filename, file_size, upload_date, status, notes, document_type
             FROM legal_papers 
             WHERE post_id = ? AND user_id = ?
             ORDER BY upload_date DESC'
        );
        $stmt->execute([$post_id, $user_id]);
        $documents = $stmt->fetchAll(PDO::FETCH_ASSOC);
        
        // For backward compatibility, also return single insurance if exists
        $insurance = null;
        foreach ($documents as $doc) {
            if ($doc['document_type'] === 'rpr_title_insurance') {
                $insurance = $doc;
                break;
            }
        }
        
        echo json_encode([
            'success' => true,
            'documents' => $documents,
            'insurance' => $insurance
        ]);
    }
    
} catch (Exception $e) {
    error_log('Get Title Insurance Error: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => '서버 오류가 발생했습니다.']);
}


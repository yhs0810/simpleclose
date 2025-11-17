<?php
/**
 * Item Attachment Delete API
 * Deletes photos and receipts for included/excluded items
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

    // Get JSON data
    $json_data = json_decode(file_get_contents('php://input'), true);
    $post_id = filter_var($json_data['post_id'] ?? null, FILTER_VALIDATE_INT);
    $file_path = $json_data['file_path'] ?? null;
    $legal_papers_id = filter_var($json_data['legal_papers_id'] ?? null, FILTER_VALIDATE_INT);

    if (!$post_id || (!$file_path && !$legal_papers_id)) {
        ob_clean();
        echo json_encode(['success' => false, 'message' => 'Invalid post ID or file path/ID']);
        exit;
    }

    // Verify post ownership
    $stmt = $pdo->prepare('SELECT user_id FROM post WHERE post_id = ?');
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

    // Start transaction
    $pdo->beginTransaction();
    
    try {
        // Find the record in legal_papers table
        // Note: We already verified post ownership above, so we can search by post_id only
        // Include document_type check to ensure we're deleting item attachments only
        $legal_papers_record = null;
        if ($legal_papers_id) {
            // Try with user_id first (preferred)
            $stmt = $pdo->prepare('SELECT * FROM legal_papers 
                                   WHERE id = ? AND post_id = ? AND user_id = ?
                                   AND document_type IN (\'item_attachment_photo\', \'item_attachment_receipt\')');
            $stmt->execute([$legal_papers_id, $post_id, $user_id]);
            $legal_papers_record = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // If not found, try without user_id (in case user_id doesn't match but post_id does)
            if (!$legal_papers_record) {
                $stmt = $pdo->prepare('SELECT * FROM legal_papers 
                                       WHERE id = ? AND post_id = ?
                                       AND document_type IN (\'item_attachment_photo\', \'item_attachment_receipt\')');
                $stmt->execute([$legal_papers_id, $post_id]);
                $legal_papers_record = $stmt->fetch(PDO::FETCH_ASSOC);
            }
        } else if ($file_path) {
            // Normalize file_path: remove leading/trailing slashes and spaces
            $normalized_file_path = trim($file_path, '/ ');
            
            // Try with user_id first (preferred) - exact match
            $stmt = $pdo->prepare('SELECT * FROM legal_papers 
                                   WHERE (file_path = ? OR file_path LIKE ?) 
                                   AND post_id = ? AND user_id = ?
                                   AND document_type IN (\'item_attachment_photo\', \'item_attachment_receipt\')');
            $stmt->execute([$file_path, '%' . $normalized_file_path . '%', $post_id, $user_id]);
            $legal_papers_record = $stmt->fetch(PDO::FETCH_ASSOC);
            
            // If not found, try without user_id (in case user_id doesn't match but post_id does)
            if (!$legal_papers_record) {
                $stmt = $pdo->prepare('SELECT * FROM legal_papers 
                                       WHERE (file_path = ? OR file_path LIKE ?) 
                                       AND post_id = ?
                                       AND document_type IN (\'item_attachment_photo\', \'item_attachment_receipt\')');
                $stmt->execute([$file_path, '%' . $normalized_file_path . '%', $post_id]);
                $legal_papers_record = $stmt->fetch(PDO::FETCH_ASSOC);
            }
            
            // If still not found, try with just the filename (last resort)
            if (!$legal_papers_record) {
                $filename = basename($file_path);
                $stmt = $pdo->prepare('SELECT * FROM legal_papers 
                                       WHERE (original_filename = ? OR file_path LIKE ?) 
                                       AND post_id = ?
                                       AND document_type IN (\'item_attachment_photo\', \'item_attachment_receipt\')');
                $stmt->execute([$filename, '%' . $filename, $post_id]);
                $legal_papers_record = $stmt->fetch(PDO::FETCH_ASSOC);
            }
        }
        
        if (!$legal_papers_record) {
            $pdo->rollBack();
            ob_clean();
            
            // Debug information
            $debug_info = [
                'legal_papers_id' => $legal_papers_id,
                'file_path' => $file_path,
                'post_id' => $post_id,
                'user_id' => $user_id
            ];
            
            // Try to find any matching records for debugging
            $debug_stmt = $pdo->prepare('SELECT id, file_path, original_filename, document_type, user_id 
                                        FROM legal_papers 
                                        WHERE post_id = ? 
                                        AND document_type IN (\'item_attachment_photo\', \'item_attachment_receipt\')
                                        LIMIT 10');
            $debug_stmt->execute([$post_id]);
            $debug_records = $debug_stmt->fetchAll(PDO::FETCH_ASSOC);
            $debug_info['available_records'] = $debug_records;
            
            error_log("Item attachment delete failed - Record not found: " . json_encode($debug_info));
            
            echo json_encode([
                'success' => false, 
                'message' => '데이터베이스 레코드를 찾을 수 없습니다.',
                'debug' => $debug_info
            ]);
            exit;
        }
        
        // Verify the record belongs to this post (double-check security)
        if ((int)$legal_papers_record['post_id'] !== (int)$post_id) {
            $pdo->rollBack();
            ob_clean();
            echo json_encode(['success' => false, 'message' => '레코드가 게시물과 일치하지 않습니다.']);
            exit;
        }
        
        // Use file_path from database record if not provided
        $actual_file_path = $legal_papers_record['file_path'];
        
        // Convert relative path to absolute path
        // Handle both old format (item_attachments) and new format (file_upload)
        $relative_path = str_replace('seller_panel/listing/', '', $actual_file_path);
        $absolute_path = __DIR__ . '/../' . $relative_path;

        // Delete file if exists
        if (file_exists($absolute_path)) {
            if (!unlink($absolute_path)) {
                $pdo->rollBack();
                ob_clean();
                echo json_encode(['success' => false, 'message' => '파일 삭제에 실패했습니다.']);
                exit;
            }
        }

        // Delete from legal_papers table
        // Use post_id for security (already verified above)
        $stmt = $pdo->prepare('DELETE FROM legal_papers WHERE id = ? AND post_id = ?');
        $stmt->execute([$legal_papers_record['id'], $post_id]);
        
        // Verify deletion was successful
        $deleted_rows = $stmt->rowCount();
        if ($deleted_rows === 0) {
            $pdo->rollBack();
            ob_clean();
            error_log("Failed to delete legal_papers record. ID: {$legal_papers_record['id']}, Post ID: {$post_id}");
            echo json_encode([
                'success' => false,
                'message' => '데이터베이스 레코드 삭제에 실패했습니다.'
            ]);
            exit;
        }
        
        // Commit transaction
        $pdo->commit();
        
        // Log successful deletion
        error_log("Successfully deleted item attachment: ID {$legal_papers_record['id']}, File: {$actual_file_path}, Post ID: {$post_id}");

        ob_clean();
        echo json_encode([
            'success' => true,
            'message' => '파일이 성공적으로 삭제되었습니다.',
            'deleted_id' => $legal_papers_record['id']
        ]);

    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("Item attachment delete error: " . $e->getMessage());
        ob_clean();
        echo json_encode([
            'success' => false,
            'message' => '파일 삭제 중 오류가 발생했습니다: ' . $e->getMessage()
        ]);
        exit;
    }

} catch (Exception $e) {
    ob_clean();
    error_log("Item attachment delete error: " . $e->getMessage());
    echo json_encode([
        'success' => false,
        'message' => '파일 삭제 중 오류가 발생했습니다: ' . $e->getMessage()
    ]);
}


<?php
/**
 * RPR/Title Insurance 삭제 API
 * 업로드된 RPR 또는 Title Insurance PDF를 삭제합니다.
 */

// 최상단에서 에러 캐치 시작
ob_start();

// 에러 로깅 활성화
error_reporting(E_ALL);
ini_set('display_errors', 1);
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
    $user_type = $_SESSION['user_type'] ?? 'user';

    // POST 요청인지 확인
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        ob_clean();
        echo json_encode(['success' => false, 'message' => 'Invalid request method']);
        exit;
    }

    $pdo = getDBConnection();
    
    // POST 데이터 확인 (JSON 또는 FormData 모두 지원)
    $file_id = null;
    
    // JSON body에서 읽기 시도
    $json_data = json_decode(file_get_contents('php://input'), true);
    if (isset($json_data['file_id'])) {
        $file_id = filter_var($json_data['file_id'], FILTER_VALIDATE_INT);
    }
    
    // JSON에서 찾지 못한 경우 일반 POST에서 읽기
    if (!$file_id) {
        $file_id = filter_input(INPUT_POST, 'file_id', FILTER_VALIDATE_INT);
    }
    
    if (!$file_id) {
        ob_clean();
        echo json_encode(['success' => false, 'message' => 'Invalid file ID']);
        exit;
    }
    
    // 파일 정보 조회
    $stmt = $pdo->prepare('SELECT lp.*, p.user_id as post_owner_id FROM legal_papers lp LEFT JOIN post p ON lp.post_id = p.post_id WHERE lp.id = ?');
    $stmt->execute([$file_id]);
    $file = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$file) {
        ob_clean();
        echo json_encode(['success' => false, 'message' => '파일을 찾을 수 없습니다.']);
        exit;
    }
    
    // 권한 확인 (파일 업로더 또는 게시물 소유자 또는 관리자만 삭제 가능)
    if ((int)$file['user_id'] !== $user_id && (int)$file['post_owner_id'] !== $user_id && $user_type !== 'admin') {
        ob_clean();
        echo json_encode(['success' => false, 'message' => '권한이 없습니다.']);
        exit;
    }
    
    // 중복 파일 찾기: 같은 post_id + document_type + original_filename 조합의 모든 레코드
    $post_id = (int)$file['post_id'];
    $document_type = $file['document_type'];
    $original_filename = $file['original_filename'];
    
    $stmt_duplicates = $pdo->prepare('SELECT id, file_path FROM legal_papers WHERE post_id = ? AND document_type = ? AND original_filename = ?');
    $stmt_duplicates->execute([$post_id, $document_type, $original_filename]);
    $duplicate_files = $stmt_duplicates->fetchAll(PDO::FETCH_ASSOC);
    
    error_log("🔍 Found " . count($duplicate_files) . " duplicate file(s) with same name: " . $original_filename);
    
    // 데이터베이스에서 삭제 (즉시 반영) - 모든 중복 레코드 삭제
    $pdo->beginTransaction();
    
    try {
        // 실제 파일 삭제 먼저 시도 (여러 경로 시도) - 첫 번째 파일만 삭제
        $file_deleted = false;
        $file_paths_to_try = [];
        
        // file_path가 상대 경로인 경우 (seller_panel/legal_papers/uploads/filename.pdf)
        if (strpos($file['file_path'], 'seller_panel/') === 0) {
            // 프로젝트 루트 기준 절대 경로
            $file_paths_to_try[] = __DIR__ . '/../../' . $file['file_path'];
            // 현재 디렉토리 기준
            $file_paths_to_try[] = __DIR__ . '/../' . str_replace('seller_panel/legal_papers/', '', $file['file_path']);
        } else {
            // 이미 상대 경로인 경우
            $file_paths_to_try[] = __DIR__ . '/../' . $file['file_path'];
            $file_paths_to_try[] = __DIR__ . '/../../' . $file['file_path'];
        }
        
        // uploads 디렉토리 기준 직접 경로
        $filename = basename($file['file_path']);
        $file_paths_to_try[] = __DIR__ . '/uploads/' . $filename;
        
        // 각 경로 시도하여 파일 삭제
        foreach ($file_paths_to_try as $path) {
            if (file_exists($path)) {
                if (@unlink($path)) {
                    $file_deleted = true;
                    error_log("✅ Physical file deleted successfully: " . $path);
                    break;
                } else {
                    error_log("⚠️ Failed to delete file (unlink failed): " . $path);
                }
            }
        }
        
        // 중복 파일들의 물리적 파일도 삭제 시도
        foreach ($duplicate_files as $dup_file) {
            if ($dup_file['id'] == $file_id) continue; // 이미 삭제 시도한 파일은 스킵
            
            $dup_file_paths = [];
            if (strpos($dup_file['file_path'], 'seller_panel/') === 0) {
                $dup_file_paths[] = __DIR__ . '/../../' . $dup_file['file_path'];
                $dup_file_paths[] = __DIR__ . '/../' . str_replace('seller_panel/legal_papers/', '', $dup_file['file_path']);
            } else {
                $dup_file_paths[] = __DIR__ . '/../' . $dup_file['file_path'];
                $dup_file_paths[] = __DIR__ . '/../../' . $dup_file['file_path'];
            }
            $dup_filename = basename($dup_file['file_path']);
            $dup_file_paths[] = __DIR__ . '/uploads/' . $dup_filename;
            
            foreach ($dup_file_paths as $path) {
                if (file_exists($path)) {
                    @unlink($path);
                    error_log("🗑️ Deleted duplicate physical file: " . $path);
                }
            }
        }
        
        // 모든 중복 레코드 삭제 (같은 post_id + document_type + original_filename)
        $stmt_delete_all = $pdo->prepare('DELETE FROM legal_papers WHERE post_id = ? AND document_type = ? AND original_filename = ?');
        $stmt_delete_all->execute([$post_id, $document_type, $original_filename]);
        
        $deleted_rows = $stmt_delete_all->rowCount();
        
        if ($deleted_rows < 1) {
            $pdo->rollBack();
            throw new Exception('파일 레코드를 데이터베이스에서 삭제할 수 없습니다. 레코드가 존재하지 않거나 이미 삭제되었습니다.');
        }
        
        error_log("✅ Deleted " . $deleted_rows . " duplicate record(s) from database");
        
        // 트랜잭션 커밋 (즉시 반영)
        $pdo->commit();
        
        // 즉시 검증: DB에서 완전히 삭제되었는지 확인
        $stmt_verify = $pdo->prepare('SELECT id FROM legal_papers WHERE post_id = ? AND document_type = ? AND original_filename = ?');
        $stmt_verify->execute([$post_id, $document_type, $original_filename]);
        $still_exists = $stmt_verify->fetch(PDO::FETCH_ASSOC);
        
        if ($still_exists) {
            error_log("❌ CRITICAL: File record(s) still exist in database after commit!");
            // 강제로 다시 삭제 시도 (트랜잭션 없이)
            $stmt_force = $pdo->prepare('DELETE FROM legal_papers WHERE post_id = ? AND document_type = ? AND original_filename = ?');
            $stmt_force->execute([$post_id, $document_type, $original_filename]);
            $force_deleted = $stmt_force->rowCount();
            error_log("🔄 Force deleted " . $force_deleted . " remaining record(s)");
            
            if ($force_deleted < 1) {
                throw new Exception('파일 레코드 삭제에 실패했습니다. 데이터베이스 오류가 발생했을 수 있습니다.');
            }
        }
        
        // 파일 삭제 실패 시 로그만 남김 (DB는 삭제되었으므로 성공으로 처리)
        if (!$file_deleted) {
            error_log("⚠️ Physical file not found or could not be deleted. File path from DB: " . $file['file_path']);
            error_log("⚠️ Tried paths: " . implode(', ', $file_paths_to_try));
        }
        
        ob_clean();
        echo json_encode([
            'success' => true,
            'message' => '파일이 성공적으로 삭제되었습니다.',
            'file_id' => $file_id,
            'file_deleted' => $file_deleted,
            'db_deleted' => true,
            'deleted_rows' => $deleted_rows
        ]);
        
    } catch (Exception $e) {
        $pdo->rollBack();
        error_log("❌ Delete transaction rolled back: " . $e->getMessage());
        throw $e;
    }
    
} catch (Exception $e) {
    error_log('RPR/Title Insurance Delete Error: ' . $e->getMessage());
    error_log('Stack trace: ' . $e->getTraceAsString());
    
    ob_clean();
    
    echo json_encode([
        'success' => false, 
        'message' => '서버 오류가 발생했습니다.',
        'error' => $e->getMessage(),
        'file' => basename($e->getFile()),
        'line' => $e->getLine()
    ]);
} catch (Throwable $e) {
    ob_clean();
    
    echo json_encode([
        'success' => false, 
        'message' => 'PHP 치명적 오류',
        'error' => $e->getMessage(),
        'file' => basename($e->getFile()),
        'line' => $e->getLine()
    ]);
}

ob_end_flush();


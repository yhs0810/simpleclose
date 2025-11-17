<?php
/**
 * Debug tool to check if a file exists in database
 */
session_start();
require_once __DIR__ . '/../../../config/env_loader.php';

header('Content-Type: application/json');

if (!isset($_SESSION['user_id'])) {
    echo json_encode(['success' => false, 'message' => 'Not logged in']);
    exit;
}

$pdo = getDBConnection();

// Get parameters
$filename = $_GET['filename'] ?? '';
$post_id = $_GET['post_id'] ?? '';

if (empty($filename)) {
    echo json_encode(['success' => false, 'message' => 'Filename required']);
    exit;
}

// Search for this filename in database
$stmt = $pdo->prepare(
    'SELECT id, post_id, document_type, original_filename, file_path, upload_date 
     FROM legal_papers 
     WHERE original_filename = ?
     ORDER BY upload_date DESC'
);
$stmt->execute([$filename]);
$results = $stmt->fetchAll(PDO::FETCH_ASSOC);

echo json_encode([
    'success' => true,
    'filename' => $filename,
    'found_count' => count($results),
    'records' => $results
], JSON_PRETTY_PRINT);


<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

// Get file ID from URL parameter
$file_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($file_id <= 0) {
    header('Location: dashboard.php');
    exit();
}

try {
    $database = new Database();
    $db = $database->getConnection();
    
    // Get file information
    $query = "SELECT * FROM files WHERE id = :id";
    $stmt = $db->prepare($query);
    $stmt->bindParam(':id', $file_id);
    $stmt->execute();
    
    $file = $stmt->fetch(PDO::FETCH_ASSOC);
    
    if (!$file) {
        header('Location: dashboard.php?error=File not found');
        exit();
    }
    
    // Check if file exists on disk
    if (!file_exists($file['file_path'])) {
        header('Location: dashboard.php?error=File not found on disk');
        exit();
    }
    
    // Set headers for file download
    header('Content-Type: application/octet-stream');
    header('Content-Disposition: attachment; filename="' . $file['original_name'] . '"');
    header('Content-Length: ' . $file['file_size']);
    header('Cache-Control: must-revalidate');
    header('Pragma: public');
    
    // Clear any output buffering
    if (ob_get_level()) {
        ob_end_clean();
    }
    
    // Read and output the file
    readfile($file['file_path']);
    exit();
    
} catch (Exception $e) {
    header('Location: dashboard.php?error=Download failed');
    exit();
}
?>

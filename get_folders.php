<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'Unauthorized']);
    exit();
}

// Set content type to JSON
header('Content-Type: application/json');

try {
    // Initialize database connection
    $database = new Database();
    $db = $database->getConnection();
    
    // Get all folders for the user
    $query = "SELECT id, folder_name, parent_folder_id FROM folders ORDER BY folder_name";
    $stmt = $db->prepare($query);
    $stmt->execute();
    $folders = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    echo json_encode($folders);
    
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['error' => 'Database error: ' . $e->getMessage()]);
}
?>

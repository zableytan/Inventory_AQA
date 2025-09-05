<?php
session_start();
require_once 'config/database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

$itemId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($itemId <= 0) {
    http_response_code(400);
    echo 'Invalid request';
    exit();
}

$database = new Database();
$db = $database->getConnection();

$stmt = $db->prepare("SELECT receipt_path, item_name FROM inventory_items WHERE id = :id AND created_by = :user");
$stmt->bindParam(':id', $itemId);
$stmt->bindParam(':user', $_SESSION['user_id']);
$stmt->execute();
$row = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$row || empty($row['receipt_path']) || !file_exists($row['receipt_path'])) {
    http_response_code(404);
    echo 'Receipt not found';
    exit();
}

$path = $row['receipt_path'];
$filename = basename($path);
$mime = mime_content_type($path) ?: 'application/octet-stream';

header('Content-Description: File Transfer');
header('Content-Type: ' . $mime);
header('Content-Disposition: attachment; filename="' . $filename . '"');
header('Expires: 0');
header('Cache-Control: must-revalidate');
header('Pragma: public');
header('Content-Length: ' . filesize($path));
readfile($path);
exit();

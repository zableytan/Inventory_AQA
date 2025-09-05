<?php
session_start();
require_once 'config/database.php';

if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

$itemId = isset($_GET['id']) ? (int)$_GET['id'] : 0;
if ($itemId <= 0) {
    header('Location: inventory.php?error=' . urlencode('Invalid receipt id'));
    exit();
}

$database = new Database();
$db = $database->getConnection();

$stmt = $db->prepare("SELECT item_name, receipt_path, purchased_on FROM inventory_items WHERE id = :id AND created_by = :user");
$stmt->bindParam(':id', $itemId);
$stmt->bindParam(':user', $_SESSION['user_id']);
$stmt->execute();
$row = $stmt->fetch(PDO::FETCH_ASSOC);

if (!$row || empty($row['receipt_path']) || !file_exists($row['receipt_path'])) {
    header('Location: inventory.php?error=' . urlencode('Receipt not found'));
    exit();
}

$path = $row['receipt_path'];
$ext = strtolower(pathinfo($path, PATHINFO_EXTENSION));
$mime = mime_content_type($path) ?: 'application/octet-stream';

function formatSize($bytes) {
    if ($bytes === 0) return '0 Bytes';
    $k = 1024; $sizes = ['Bytes','KB','MB','GB'];
    $i = floor(log($bytes, $k));
    return number_format($bytes / pow($k, $i), 2) . ' ' . $sizes[$i];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>View Receipt - <?php echo htmlspecialchars($row['item_name']); ?></title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f8f9fa; margin: 0; }
        .header { background: #186098; color: #fff; padding: 1rem 2rem; display: flex; justify-content: space-between; align-items: center; }
        .header a { color: #fff; text-decoration: none; }
        .container { max-width: 1100px; margin: 0 auto; padding: 2rem; }
        .card { background: #fff; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); padding: 1.5rem; }
        .meta { color: #555; font-size: 0.9rem; margin-bottom: 1rem; }
        .btn { padding: 0.5rem 1rem; border: none; border-radius: 6px; cursor: pointer; font-size: 0.9rem; text-decoration: none; display: inline-block; }
        .btn-secondary { background: #6c757d; color: #fff; }
        .preview { background: #fff; border: 1px solid #e0e0e0; border-radius: 8px; padding: 10px; }
        .preview img { max-width: 100%; max-height: 75vh; object-fit: contain; display: block; margin: 0 auto; }
        .preview iframe { width: 100%; height: 75vh; border: none; }
        .unsupported { text-align: center; color: #666; padding: 2rem; }
    </style>
</head>
<body>
    <div class="header">
        <a href="inventory.php">← Back to Inventory</a>
        <div>View Receipt</div>
        <div>
            <a class="btn btn-secondary" href="download_receipt.php?id=<?php echo $itemId; ?>">⬇️ Download</a>
        </div>
    </div>
    <div class="container">
        <div class="card">
            <div class="meta">
                <strong>Item:</strong> <?php echo htmlspecialchars($row['item_name']); ?>
                &nbsp; | &nbsp; <strong>Date:</strong> <?php echo htmlspecialchars(date('M j, Y', strtotime($row['purchased_on']))); ?>
                &nbsp; | &nbsp; <strong>Size:</strong> <?php echo formatSize(filesize($path)); ?>
                &nbsp; | &nbsp; <strong>Type:</strong> <?php echo htmlspecialchars($mime); ?>
            </div>
            <div class="preview">
                <?php if (in_array($ext, ['png','jpg','jpeg','gif','bmp','webp','svg'])): ?>
                    <img src="<?php echo htmlspecialchars($path); ?>" alt="Receipt">
                <?php elseif ($ext === 'pdf'): ?>
                    <iframe src="<?php echo htmlspecialchars($path); ?>"></iframe>
                <?php else: ?>
                    <div class="unsupported">
                        <div style="font-size:3rem">📄</div>
                        <p>Preview not available for this file type. Use the download button above.</p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</body>
</html>

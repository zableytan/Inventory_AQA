<?php
session_start();
require_once 'config/database.php';

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    header('Location: index.php');
    exit();
}

$database = new Database();
$db = $database->getConnection();

// Ensure uploads folder exists
$receiptsDir = 'uploads/receipts/';
$photosDir = 'uploads/item_photos/';
if (!file_exists($receiptsDir)) {
    mkdir($receiptsDir, 0777, true);
}
if (!file_exists($photosDir)) {
    mkdir($photosDir, 0777, true);
}

// Ensure table exists (minimal migration safety)
try {
    $db->exec("CREATE TABLE IF NOT EXISTS inventory_items (
        id INT AUTO_INCREMENT PRIMARY KEY,
        item_name VARCHAR(255) NOT NULL,
        item_type VARCHAR(100) NOT NULL DEFAULT 'General',
        purchased_on DATE NOT NULL,
        receipt_path VARCHAR(500),
        item_image_path VARCHAR(500),
        notes TEXT,
        created_by INT NOT NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
        FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
    )");
    // Try to add columns if table already existed
    try { $db->exec("ALTER TABLE inventory_items ADD COLUMN item_image_path VARCHAR(500)"); } catch (Exception $e) { /* ignore if exists */ }
    try { $db->exec("ALTER TABLE inventory_items ADD COLUMN item_type VARCHAR(100) NOT NULL DEFAULT 'General'"); } catch (Exception $e) { /* ignore if exists */ }
} catch (Exception $e) {
    // ignore table creation errors here; page will show message if needed
}

$success_message = '';
$error_message = '';

// Handle form submission (add item)
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'add_item') {
    $itemName = trim($_POST['item_name'] ?? '');
    $itemType = trim($_POST['item_type'] ?? 'General');
    $purchasedOn = trim($_POST['purchased_on'] ?? '');
    $notes = trim($_POST['notes'] ?? '');

    if ($itemName === '' || $purchasedOn === '') {
        $error_message = 'Item name and purchase date are required.';
    } else {
        // Handle receipt upload (optional)
        $receiptPath = null;
        $photoPath = null;
        if (!empty($_FILES['receipt']['name'])) {
            $file = $_FILES['receipt'];
            if ($file['error'] === UPLOAD_ERR_OK) {
                $ext = pathinfo($file['name'], PATHINFO_EXTENSION);
                $unique = uniqid('rcpt_', true) . '_' . time() . ($ext ? ('.' . $ext) : '');
                $destPath = $receiptsDir . $unique;
                if (move_uploaded_file($file['tmp_name'], $destPath)) {
                    $receiptPath = $destPath;
                } else {
                    $error_message = 'Failed to upload receipt.';
                }
            } else {
                $error_message = 'Receipt upload error code: ' . $file['error'];
            }
        }

        // Handle item photo upload (optional)
        if ($error_message === '' && !empty($_FILES['item_photo']['name'])) {
            $pfile = $_FILES['item_photo'];
            if ($pfile['error'] === UPLOAD_ERR_OK) {
                $pext = pathinfo($pfile['name'], PATHINFO_EXTENSION);
                $punique = uniqid('photo_', true) . '_' . time() . ($pext ? ('.' . $pext) : '');
                $pdest = $photosDir . $punique;
                if (move_uploaded_file($pfile['tmp_name'], $pdest)) {
                    $photoPath = $pdest;
                } else {
                    $error_message = 'Failed to upload item photo.';
                }
            } else {
                $error_message = 'Item photo upload error code: ' . $pfile['error'];
            }
        }

        if ($error_message === '') {
            try {
                $stmt = $db->prepare("INSERT INTO inventory_items (item_name, item_type, purchased_on, receipt_path, item_image_path, notes, created_by) VALUES (:name, :type, :date, :rcpt, :img, :notes, :user)");
                $stmt->bindParam(':name', $itemName);
                $stmt->bindParam(':type', $itemType);
                $stmt->bindParam(':date', $purchasedOn);
                $stmt->bindParam(':rcpt', $receiptPath);
                $stmt->bindParam(':img', $photoPath);
                $stmt->bindParam(':notes', $notes);
                $stmt->bindParam(':user', $_SESSION['user_id']);
                if ($stmt->execute()) {
                    $success_message = 'Inventory item added successfully!';
                } else {
                    $error_message = 'Failed to save inventory item.';
                }
            } catch (Exception $e) {
                $error_message = 'Database error: ' . $e->getMessage();
            }
        }
    }
}

// Handle delete item
if ($_SERVER['REQUEST_METHOD'] === 'POST' && isset($_POST['action']) && $_POST['action'] === 'delete_item') {
    $deleteId = isset($_POST['item_id']) ? (int)$_POST['item_id'] : 0;
    if ($deleteId > 0) {
        try {
            // Fetch item to verify ownership and get receipt path
            $stmt = $db->prepare("SELECT receipt_path, item_image_path FROM inventory_items WHERE id = :id AND created_by = :user");
            $stmt->bindParam(':id', $deleteId);
            $stmt->bindParam(':user', $_SESSION['user_id']);
            $stmt->execute();
            $item = $stmt->fetch(PDO::FETCH_ASSOC);

            if ($item) {
                // Delete receipt file if present
                if (!empty($item['receipt_path']) && file_exists($item['receipt_path'])) {
                    @unlink($item['receipt_path']);
                }

                // Delete item photo if present
                if (!empty($item['item_image_path']) && file_exists($item['item_image_path'])) {
                    @unlink($item['item_image_path']);
                }

                // Delete DB row
                $del = $db->prepare("DELETE FROM inventory_items WHERE id = :id AND created_by = :user");
                $del->bindParam(':id', $deleteId);
                $del->bindParam(':user', $_SESSION['user_id']);
                if ($del->execute()) {
                    $success_message = 'Item deleted successfully.';
                } else {
                    $error_message = 'Failed to delete item.';
                }
            } else {
                $error_message = 'Item not found or access denied.';
            }
        } catch (Exception $e) {
            $error_message = 'Database error: ' . $e->getMessage();
        }
    } else {
        $error_message = 'Invalid item id.';
    }
}

// Fetch items
// Handle filtering
$filter_type = $_GET['filter_type'] ?? '';
$filter_year = $_GET['filter_year'] ?? '';
$filter_month = $_GET['filter_month'] ?? '';
$items = [];
try {
    $where_clauses = ["created_by = :user"];
    $params = [':user' => $_SESSION['user_id']];
    
    // Add type filter if selected
    if ($filter_type && $filter_type !== 'all') {
        $where_clauses[] = "item_type = :type";
        $params[':type'] = $filter_type;
    }
    
    // Add date filters if selected
    if ($filter_year && $filter_year !== 'all') {
        $where_clauses[] = "YEAR(purchased_on) = :year";
        $params[':year'] = $filter_year;
    }
    
    if ($filter_month && $filter_month !== 'all') {
        $where_clauses[] = "MONTH(purchased_on) = :month";
        $params[':month'] = $filter_month;
    }
    
    // Build the query
    $where_clause = implode(" AND ", $where_clauses);
    $query = "SELECT * FROM inventory_items WHERE $where_clause ORDER BY purchased_on DESC, id DESC";
    
    $stmt = $db->prepare($query);
    foreach ($params as $key => $value) {
        $stmt->bindValue($key, $value);
    }
    $stmt->execute();
    $items = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (Exception $e) {
    $error_message = $error_message ?: 'Failed to load inventory items.';
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Equipment Inventory - AQA Office</title>
    <style>
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f8f9fa; margin: 0; }
        .header { background: #186098; color: #fff; padding: 1rem 2rem; display: flex; justify-content: space-between; align-items: center; }
        .header a { color: #fff; text-decoration: none; }
        .container { max-width: 1200px; margin: 0 auto; padding: 2rem; }
        .actions { display: flex; gap: 1rem; align-items: center; }
        .btn { 
            padding: 0.5rem 1rem; 
            border: none; 
            border-radius: 6px; 
            cursor: pointer; 
            font-size: 0.9rem; 
            min-height: 44px; 
            min-width: 44px; 
            display: flex;
            align-items: center;
            justify-content: center;
        }
        .btn:focus { outline: 2px solid #186098; outline-offset: 2px; }
        .btn:focus-visible { outline: 2px solid #186098; outline-offset: 2px; }
        .btn-primary { background: #186098; color: #fff; }
        .btn-secondary { background: #6c757d; color: #fff; text-decoration: none; display: inline-block; }
        .logout-btn {
            background: rgba(255,255,255,0.2);
            color: white;
            border: 1px solid rgba(255,255,255,0.3);
            padding: 8px 16px;
            border-radius: 5px;
            text-decoration: none;
            transition: background 0.3s ease;
            min-width: 80px;
            height: 36px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 0.9rem;
            box-sizing: border-box;
        }
        .logout-btn:hover {
            background: rgba(255,255,255,0.3);
        }
        .card { background: #fff; border-radius: 8px; box-shadow: 0 2px 8px rgba(0,0,0,0.1); padding: 1.5rem; margin-bottom: 1.5rem; }
        .row { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 1.5rem; }
        .form-row { display: grid; grid-template-columns: 1fr 1fr; gap: 1.5rem; margin-bottom: 1.5rem; }
        .form-row.full { grid-template-columns: 1fr; }
        .form-group { margin-bottom: 1rem; }
        .form-group label { display: block; font-weight: 600; margin-bottom: 0.5rem; }
        .form-group input, .form-group textarea, .form-group select { 
            width: 100%; 
            padding: 0.75rem; 
            border: 1px solid #ddd; 
            border-radius: 6px; 
            font-size: 0.95rem; 
            box-sizing: border-box;
            transition: border-color 0.2s;
        }
        .form-group input:focus, .form-group textarea:focus, .form-group select:focus {
            outline: none;
            border-color: #186098;
            box-shadow: 0 0 0 2px rgba(24, 96, 152, 0.1);
        }
        .toolbar { 
            display: flex; 
            justify-content: space-between; 
            align-items: center; 
            margin-bottom: 1.5rem; 
            padding: 1rem 0;
            border-bottom: 1px solid #eee;
            flex-wrap: wrap;
            gap: 10px;
        }
        
        .filter-select {
            padding: 6px 10px;
            border: 1px solid #ddd;
            border-radius: 4px;
            background-color: white;
            font-size: 14px;
            margin-right: 5px;
        }
        .item-list { display: flex; flex-direction: column; gap: 0.75rem; }
        .item { background: #fff; border: 1px solid #eee; border-radius: 8px; padding: 12px 14px; display: flex; gap: 1rem; align-items: center; justify-content: space-between; transition: all 0.2s; }
        .item:hover { box-shadow: 0 2px 8px rgba(0,0,0,0.1); }
        .item:focus { outline: 2px solid #186098; outline-offset: 2px; }
        .item:focus-visible { outline: 2px solid #186098; outline-offset: 2px; }
        .item-main { display: flex; flex-direction: column; }
        .item-title { font-weight: 600; color: #333; }
        .item-meta { color: #666; font-size: 0.85rem; margin-top: 2px; }
        .item-actions { display: flex; gap: 0.5rem; align-items: center; }
        .item-actions .btn { 
            width: 70px !important; 
            height: 32px !important; 
            display: flex !important; 
            align-items: center !important; 
            justify-content: center !important;
            font-size: 0.8rem !important;
            padding: 0.3rem 0.5rem !important;
            min-width: 70px !important;
            max-width: 70px !important;
            box-sizing: border-box !important;
        }
        .badge { 
            background: #e9ecef; 
            padding: 4px 8px; 
            border-radius: 10px; 
            font-size: 0.8rem; 
            height: 32px;
            display: flex;
            align-items: center;
            justify-content: center;
            width: 70px;
        }
        .item-type-badge {
            background: #186098;
            color: white;
            padding: 2px 8px;
            border-radius: 12px;
            font-size: 0.75rem;
            font-weight: 500;
            margin-right: 8px;
            display: inline-block;
        }
        .filter-select {
            padding: 0.5rem 0.75rem;
            border: 1px solid #ddd;
            border-radius: 6px;
            font-size: 0.9rem;
            background: white;
            min-width: 150px;
            transition: border-color 0.2s;
        }
        .filter-select:focus {
            outline: none;
            border-color: #186098;
            box-shadow: 0 0 0 2px rgba(24, 96, 152, 0.1);
        }
        .message { padding: 10px; border-left: 4px solid; border-radius: 6px; margin-bottom: 1rem; }
        .success { background: #eef9f0; color: #20744a; border-color: #20744a; }
        .error { background: #fdecea; color: #b02a37; border-color: #b02a37; }
        
        /* Responsive Design */
        @media (max-width: 768px) {
            .header {
                padding: 1rem;
                flex-direction: column;
                gap: 1rem;
                text-align: center;
            }
            
            .logout-btn {
                min-width: 70px;
                height: 32px;
                font-size: 0.8rem;
                padding: 6px 12px;
            }
            
            .actions {
                flex-direction: column;
                gap: 0.5rem;
            }
            
            .container {
                padding: 1rem;
            }
            
            .toolbar {
                flex-direction: column;
                gap: 1rem;
                text-align: center;
            }
            
            .toolbar h2 {
                font-size: 1.5rem;
            }
            
            .toolbar > div {
                flex-direction: column;
                gap: 0.5rem;
                align-items: stretch;
            }
            
            .filter-select {
                width: 100%;
                max-width: 200px;
                min-width: 120px;
            }
            
            .form-row {
                grid-template-columns: 1fr;
                gap: 1rem;
            }
            
            .btn {
                padding: 0.6rem 1rem;
                font-size: 0.9rem;
                min-width: 120px;
                height: 44px;
            }
            
            .row {
                grid-template-columns: 1fr;
                gap: 1rem;
            }
            
            .item {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.75rem;
                padding: 1rem;
            }
            
            .item-main {
                width: 100%;
            }
            
            .item-title {
                flex-direction: column;
                align-items: flex-start;
                gap: 0.5rem;
            }
            
            .item-title img {
                width: 40px;
                height: 40px;
            }
            
            .item-actions {
                width: 100%;
                justify-content: space-between;
            }
            
            .item-actions .btn {
                flex: 1;
                max-width: 65px !important;
                width: 65px !important;
                height: 30px !important;
                font-size: 0.75rem !important;
                min-width: 65px !important;
                box-sizing: border-box !important;
            }
            
            .card {
                padding: 1rem;
            }
            
            .form-group input,
            .form-group textarea {
                padding: 0.6rem;
                font-size: 0.9rem;
            }
        }
        
        @media (max-width: 480px) {
            .header {
                padding: 0.75rem;
            }
            
            .container {
                padding: 0.75rem;
            }
            
            .toolbar h2 {
                font-size: 1.3rem;
            }
            
            .btn {
                padding: 0.5rem 0.75rem;
                font-size: 0.8rem;
                min-width: 100px;
                height: 36px;
                display: flex;
                align-items: center;
                justify-content: center;
            }
            
            .item {
                padding: 0.75rem;
            }
            
            .item-title img {
                width: 36px;
                height: 36px;
            }
            
            .item-meta {
                font-size: 0.8rem;
            }
            
            .card {
                padding: 0.75rem;
            }
            
            .form-group input,
            .form-group textarea {
                padding: 0.5rem;
                font-size: 0.85rem;
            }
            
            .badge {
                font-size: 0.75rem;
                padding: 3px 6px;
                height: 30px;
                width: 65px;
            }
        }
    </style>
</head>
<body>
    <div class="header">
        <div class="actions">
            <a href="dashboard.php">← Back to Files</a>
        </div>
        <div>
            Equipment Inventory
        </div>
        <div class="actions">
            <span>Welcome, <?php echo htmlspecialchars($_SESSION['username']); ?>!</span>
            <a href="?logout=1" class="logout-btn" onclick="event.preventDefault(); window.location='dashboard.php?logout=1'">Logout</a>
        </div>
    </div>

    <div class="container">
        <?php if (!empty($success_message)): ?>
            <div class="message success"><?php echo htmlspecialchars($success_message); ?></div>
        <?php endif; ?>
        <?php if (!empty($error_message)): ?>
            <div class="message error"><?php echo htmlspecialchars($error_message); ?></div>
        <?php endif; ?>

        <div class="toolbar">
            <h2 style="margin:0">Items</h2>
            <div style="display: flex; gap: 1rem; align-items: center; flex-wrap: wrap;">
                <select id="filterType" onchange="filterItems()" class="filter-select">
                    <option value="all" <?php echo $filter_type === '' || $filter_type === 'all' ? 'selected' : ''; ?>>All Types</option>
                    <option value="General" <?php echo $filter_type === 'General' ? 'selected' : ''; ?>>General</option>
                    <option value="Electronics" <?php echo $filter_type === 'Electronics' ? 'selected' : ''; ?>>Electronics</option>
                    <option value="Furniture" <?php echo $filter_type === 'Furniture' ? 'selected' : ''; ?>>Furniture</option>
                    <option value="Office Supplies" <?php echo $filter_type === 'Office Supplies' ? 'selected' : ''; ?>>Office Supplies</option>
                    <option value="Equipment" <?php echo $filter_type === 'Equipment' ? 'selected' : ''; ?>>Equipment</option>
                    <option value="Software" <?php echo $filter_type === 'Software' ? 'selected' : ''; ?>>Software</option>
                    <option value="Tools" <?php echo $filter_type === 'Tools' ? 'selected' : ''; ?>>Tools</option>
                    <option value="Other" <?php echo $filter_type === 'Other' ? 'selected' : ''; ?>>Other</option>
                </select>
                
                <select id="filterYear" onchange="filterItems()" class="filter-select">
                    <option value="all" <?php echo $filter_year === '' || $filter_year === 'all' ? 'selected' : ''; ?>>All Years</option>
                    <?php 
                    // Get available years from database
                    $years_query = $db->prepare("SELECT DISTINCT YEAR(purchased_on) as year FROM inventory_items WHERE created_by = :user ORDER BY year DESC");
                    $years_query->bindParam(':user', $_SESSION['user_id']);
                    $years_query->execute();
                    $years = $years_query->fetchAll(PDO::FETCH_COLUMN);
                    
                    // Add current year if not in results
                    $current_year = date('Y');
                    if (!in_array($current_year, $years)) {
                        array_unshift($years, $current_year);
                    }
                    
                    foreach ($years as $year): ?>
                        <option value="<?php echo $year; ?>" <?php echo $filter_year === (string)$year ? 'selected' : ''; ?>><?php echo $year; ?></option>
                    <?php endforeach; ?>
                </select>
                
                <select id="filterMonth" onchange="filterItems()" class="filter-select">
                    <option value="all" <?php echo $filter_month === '' || $filter_month === 'all' ? 'selected' : ''; ?>>All Months</option>
                    <option value="1" <?php echo $filter_month === '1' ? 'selected' : ''; ?>>January</option>
                    <option value="2" <?php echo $filter_month === '2' ? 'selected' : ''; ?>>February</option>
                    <option value="3" <?php echo $filter_month === '3' ? 'selected' : ''; ?>>March</option>
                    <option value="4" <?php echo $filter_month === '4' ? 'selected' : ''; ?>>April</option>
                    <option value="5" <?php echo $filter_month === '5' ? 'selected' : ''; ?>>May</option>
                    <option value="6" <?php echo $filter_month === '6' ? 'selected' : ''; ?>>June</option>
                    <option value="7" <?php echo $filter_month === '7' ? 'selected' : ''; ?>>July</option>
                    <option value="8" <?php echo $filter_month === '8' ? 'selected' : ''; ?>>August</option>
                    <option value="9" <?php echo $filter_month === '9' ? 'selected' : ''; ?>>September</option>
                    <option value="10" <?php echo $filter_month === '10' ? 'selected' : ''; ?>>October</option>
                    <option value="11" <?php echo $filter_month === '11' ? 'selected' : ''; ?>>November</option>
                    <option value="12" <?php echo $filter_month === '12' ? 'selected' : ''; ?>>December</option>
                </select>
                
                <button class="btn btn-primary" onclick="toggleAdd()" aria-label="Add new inventory item">➕ Add Item</button>
            </div>
        </div>

        <div class="card" id="addCard" style="display:none">
            <h3 style="margin-top:0">Add Inventory Item</h3>
            <form method="POST" action="" enctype="multipart/form-data">
                <input type="hidden" name="action" value="add_item">
                <div class="form-row">
                    <div class="form-group">
                        <label for="item_name">Item Name</label>
                        <input type="text" id="item_name" name="item_name" required placeholder="e.g., Projector, Laptop">
                    </div>
                    <div class="form-group">
                        <label for="item_type">Item Type</label>
                        <select id="item_type" name="item_type" required>
                            <option value="General">General</option>
                            <option value="Electronics">Electronics</option>
                            <option value="Furniture">Furniture</option>
                            <option value="Office Supplies">Office Supplies</option>
                            <option value="Equipment">Equipment</option>
                            <option value="Software">Software</option>
                            <option value="Tools">Tools</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="purchased_on">Purchase Date</label>
                        <input type="date" id="purchased_on" name="purchased_on" required>
                    </div>
                    <div class="form-group">
                        <label for="receipt">Receipt (Required)</label>
                        <input type="file" id="receipt" name="receipt" accept="image/*,application/pdf" required>
                    </div>
                </div>
                
                <div class="form-row">
                    <div class="form-group">
                        <label for="item_photo">Item Photo (optional)</label>
                        <input type="file" id="item_photo" name="item_photo" accept="image/*">
                    </div>
                    <div class="form-group">
                        <label for="notes">Notes (optional)</label>
                        <textarea id="notes" name="notes" rows="3" placeholder="Optional notes…"></textarea>
                    </div>
                </div>
                
                <div style="margin-top: 1.5rem; text-align: right;">
                    <button type="submit" class="btn btn-primary">Add Item</button>
                </div>
            </form>
        </div>

        <div class="card">
            <?php if (empty($items)): ?>
                <div class="badge">No items</div>
            <?php else: ?>
                <div class="item-list">
                    <?php foreach ($items as $it): ?>
                        <div class="item">
                            <div class="item-main">
                                <div class="item-title" style="display:flex; align-items:center; gap:10px;">
                                    <?php if (!empty($it['item_image_path']) && file_exists($it['item_image_path'])): ?>
                                        <img src="<?php echo htmlspecialchars($it['item_image_path']); ?>" alt="photo" style="width:48px;height:48px;object-fit:cover;border-radius:6px;border:1px solid #eee;">
                                    <?php endif; ?>
                                    <span><?php echo htmlspecialchars($it['item_name']); ?></span>
                                </div>
                                <div class="item-meta">
                                    <span class="item-type-badge"><?php echo htmlspecialchars($it['item_type'] ?? 'General'); ?></span>
                                    Purchased: <?php echo htmlspecialchars(date('M j, Y', strtotime($it['purchased_on']))); ?>
                                    <?php if (!empty($it['notes'])): ?> · Notes: <?php echo htmlspecialchars($it['notes']); ?><?php endif; ?>
                                </div>
                            </div>
                            <div class="item-actions">
                                <?php if (!empty($it['receipt_path'])): ?>
                                    <a class="btn btn-secondary" href="receipt_view.php?id=<?php echo $it['id']; ?>">View</a>
                                <?php else: ?>
                                    <span class="badge">No receipt</span>
                                <?php endif; ?>
                                <form method="POST" action="" onsubmit="return confirm('Delete this item? This cannot be undone.');" style="display:inline">
                                    <input type="hidden" name="action" value="delete_item">
                                    <input type="hidden" name="item_id" value="<?php echo $it['id']; ?>">
                                    <button type="submit" class="btn btn-secondary" style="background:#dc3545" aria-label="Delete item: <?php echo htmlspecialchars($it['item_name']); ?>">Delete</button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</body>
</html>
<script>
    function toggleAdd() {
        var card = document.getElementById('addCard');
        if (card.style.display === 'none' || card.style.display === '') {
            card.style.display = 'block';
            window.scrollTo({ top: card.offsetTop - 20, behavior: 'smooth' });
        } else {
            card.style.display = 'none';
        }
    }
    
    function filterItems() {
        var filterType = document.getElementById('filterType').value;
        var filterYear = document.getElementById('filterYear').value;
        var filterMonth = document.getElementById('filterMonth').value;
        var url = new URL(window.location);
        
        if (filterType === 'all') {
            url.searchParams.delete('filter_type');
        } else {
            url.searchParams.set('filter_type', filterType);
        }
        
        if (filterYear === 'all') {
            url.searchParams.delete('filter_year');
        } else {
            url.searchParams.set('filter_year', filterYear);
        }
        
        if (filterMonth === 'all') {
            url.searchParams.delete('filter_month');
        } else {
            url.searchParams.set('filter_month', filterMonth);
        }
        
        window.location.href = url.toString();
    }
</script>

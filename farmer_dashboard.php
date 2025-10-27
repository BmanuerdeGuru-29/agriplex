<?php
require_once 'config.php';
/** @var PDO $pdo */
if (!isset($pdo) || !($pdo instanceof PDO)) {
    // Try to create a PDO from common config constants or environment variables if available, otherwise fail early with a clear message.
    $dsn = defined('DB_DSN') ? DB_DSN : (getenv('DB_DSN') ?: null);
    $dbUser = defined('DB_USER') ? DB_USER : (getenv('DB_USER') ?: null);
    $dbPass = defined('DB_PASS') ? DB_PASS : (getenv('DB_PASS') ?: null);

    if (!empty($dsn) && !empty($dbUser)) {
        try {
            $pdo = new PDO(
                $dsn,
                $dbUser,
                $dbPass,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                ]
            );
        } catch (Exception $e) {
            // Fail early to avoid "Expected type 'object'. Found 'null'." and provide actionable info.
            die('Database connection could not be established: ' . htmlspecialchars($e->getMessage()));
        }
    } else {
        die('Database connection ($pdo) is not initialized. Please check config.php or set DB_DSN and DB_USER (via constants or environment variables).');
    }
}

/**
 * Upload and validate a product image.
 * Returns ['success' => true, 'filename' => string] on success,
 * or ['success' => false, 'error' => string] on failure.
 */
function uploadProductImage($file) {
    if (!isset($file) || !is_array($file) || $file['error'] !== UPLOAD_ERR_OK) {
        return ['success' => false, 'error' => 'No file uploaded or upload error.'];
    }

    // Max 5MB
    if ($file['size'] > 5 * 1024 * 1024) {
        return ['success' => false, 'error' => 'File exceeds maximum size of 5MB.'];
    }

    // Use finfo to determine MIME type
    $finfo = new finfo(FILEINFO_MIME_TYPE);
    $mime = $finfo->file($file['tmp_name']);
    $allowed = [
        'image/jpeg' => 'jpg',
        'image/png'  => 'png',
        'image/gif'  => 'gif',
        'image/webp' => 'webp'
    ];

    if (!isset($allowed[$mime])) {
        return ['success' => false, 'error' => 'Unsupported image format.'];
    }

    $ext = $allowed[$mime];
    $uploadDir = __DIR__ . '/uploads/products';

    if (!is_dir($uploadDir)) {
        if (!mkdir($uploadDir, 0755, true)) {
            return ['success' => false, 'error' => 'Failed to create upload directory.'];
        }
    }

    // Generate a secure unique filename
    try {
        $filename = bin2hex(random_bytes(16)) . '.' . $ext;
    } catch (Exception $e) {
        $filename = uniqid('img_', true) . '.' . $ext;
    }

    $destination = $uploadDir . '/' . $filename;

    if (!move_uploaded_file($file['tmp_name'], $destination)) {
        return ['success' => false, 'error' => 'Failed to move uploaded file.'];
    }

    return ['success' => true, 'filename' => $filename];
}

/**
 * Send a message from one user to another and persist it to the database.
 * Returns true on success, false on failure.
 */
function sendMessage($sender_id, $receiver_id, $message, $product_id = null) {
    // Basic validation
    if (empty($sender_id) || empty($receiver_id) || trim($message) === '') {
        return false;
    }

    global $pdo;
    /** @var PDO $pdo */

    // Ensure $pdo is initialized and is a PDO instance before using it
    if (!isset($pdo) || !($pdo instanceof PDO)) {
        // Try to create a PDO from common config constants if available
        if (defined('DB_DSN') && defined('DB_USER')) {
            try {
                $pdo = new PDO(
                    DB_DSN,
                    DB_USER,
                    defined('DB_PASS') ? DB_PASS : null,
                    [
                        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    ]
                );
            } catch (Exception $e) {
                if (session_status() === PHP_SESSION_NONE) {
                    @session_start();
                }
                $_SESSION['error'] = 'Database connection is not available.';
                return false;
            }
        } else {
            if (session_status() === PHP_SESSION_NONE) {
                @session_start();
            }
            $_SESSION['error'] = 'Database connection is not available.';
            return false;
        }
    }

    try {
        $stmt = $pdo->prepare("INSERT INTO messages (sender_id, receiver_id, product_id, message, created_at) VALUES (?, ?, ?, ?, NOW())");
        $stmt->execute([$sender_id, $receiver_id, $product_id, $message]);
        return true;
    } catch (PDOException $e) {
        // Ensure session is started before setting an error
        if (session_status() === PHP_SESSION_NONE) {
            @session_start();
        }
        $_SESSION['error'] = 'Failed to send message: ' . $e->getMessage();
        return false;
    }
}

// Check if user is logged in and is a farmer
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'farmer') {
    header("Location: login.php");
    exit();
}

$farmer_id = $_SESSION['user_id'];

// Handle product upload
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_product'])) {
    $name = trim($_POST['name']);
    $description = trim($_POST['description']);
    $price = floatval($_POST['price']);
    $quantity = intval($_POST['quantity']);
    $category = $_POST['category'];
    
    $image_url = null;
    
    // Handle image upload
    if (isset($_FILES['product_image']) && $_FILES['product_image']['error'] == 0) {
        $upload_result = uploadProductImage($_FILES['product_image']);
        if ($upload_result['success']) {
            $image_url = $upload_result['filename'];
        } else {
            $_SESSION['error'] = "Image upload failed: " . $upload_result['error'];
        }
    }
    
    try {
        $stmt = $pdo->prepare("INSERT INTO products (farmer_id, name, description, price, quantity, category, image_url) VALUES (?, ?, ?, ?, ?, ?, ?)");
        $stmt->execute([$farmer_id, $name, $description, $price, $quantity, $category, $image_url]);
        $_SESSION['success'] = "Product added successfully!";
        header("Location: farmer_dashboard.php");
        exit();
    } catch (PDOException $e) {
        $_SESSION['error'] = "Error adding product: " . $e->getMessage();
    }
}

// Handle product update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_product'])) {
    $product_id = $_POST['product_id'];
    $name = trim($_POST['name']);
    $description = trim($_POST['description']);
    $price = floatval($_POST['price']);
    $quantity = intval($_POST['quantity']);
    $category = $_POST['category'];
    
    // Handle image upload for update
    $image_url = $_POST['current_image'] ?? null;
    if (isset($_FILES['product_image']) && $_FILES['product_image']['error'] == 0) {
        $upload_result = uploadProductImage($_FILES['product_image']);
        if ($upload_result['success']) {
            $image_url = $upload_result['filename'];
            // Delete old image if exists
            if (!empty($_POST['current_image'])) {
                $old_image_path = "uploads/products/" . $_POST['current_image'];
                if (file_exists($old_image_path)) {
                    unlink($old_image_path);
                }
            }
        } else {
            $_SESSION['error'] = "Image upload failed: " . $upload_result['error'];
        }
    }
    
    try {
        $stmt = $pdo->prepare("UPDATE products SET name = ?, description = ?, price = ?, quantity = ?, category = ?, image_url = ? WHERE id = ? AND farmer_id = ?");
        $stmt->execute([$name, $description, $price, $quantity, $category, $image_url, $product_id, $farmer_id]);
        $_SESSION['success'] = "Product updated successfully!";
        header("Location: farmer_dashboard.php");
        exit();
    } catch (PDOException $e) {
        $_SESSION['error'] = "Error updating product: " . $e->getMessage();
    }
}

// Handle product deletion
if (isset($_GET['delete_product'])) {
    $product_id = $_GET['delete_product'];
    
    try {
        $stmt = $pdo->prepare("DELETE FROM products WHERE id = ? AND farmer_id = ?");
        $stmt->execute([$product_id, $farmer_id]);
        $_SESSION['success'] = "Product deleted successfully!";
        header("Location: farmer_dashboard.php");
        exit();
    } catch (PDOException $e) {
        $_SESSION['error'] = "Error deleting product: " . $e->getMessage();
    }
}

// Handle message sending
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['send_message'])) {
    $receiver_id = $_POST['receiver_id'];
    $message = trim($_POST['message']);
    $product_id = $_POST['product_id'] ?? null;
    
    if (sendMessage($farmer_id, $receiver_id, $message, $product_id)) {
        $_SESSION['success'] = "Message sent successfully!";
    } else {
        $_SESSION['error'] = "Failed to send message.";
    }
    header("Location: farmer_dashboard.php#messages");
    exit();
}

// Fetch farmer's products
$products = [];
try {
    $stmt = $pdo->prepare("SELECT * FROM products WHERE farmer_id = ? ORDER BY created_at DESC");
    $stmt->execute([$farmer_id]);
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "Error fetching products: " . $e->getMessage();
}

// Fetch sales statistics
$sales_stats = [];
try {
    $stmt = $pdo->prepare("
        SELECT 
            COUNT(*) as total_products,
            SUM(quantity) as total_quantity,
            SUM(price * quantity) as total_value,
            AVG(price) as avg_price
        FROM products 
        WHERE farmer_id = ?
    ");
    $stmt->execute([$farmer_id]);
    $sales_stats = $stmt->fetch(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // Ignore stats error for now
}

// Fetch conversations for the farmer
// Provide a local implementation to retrieve conversation summaries (other user, last message, time, related product)
function getUserConversations($user_id) {
    global $pdo;
    /** @var PDO $pdo */

    if (!isset($pdo) || !($pdo instanceof PDO)) {
        return [];
    }

    try {
        // Find the most recent message timestamp per conversation (other user)
        // then join back to get the last message details and user info
        $sql = "
            SELECT u.id AS other_user_id,
                   u.first_name,
                   u.last_name,
                   u.user_type,
                   m.message AS last_message,
                   m.created_at AS last_message_time,
                   p.name AS product_name
            FROM (
                SELECT 
                    CASE WHEN sender_id = ? THEN receiver_id ELSE sender_id END AS other_user_id,
                    MAX(created_at) AS last_message_time
                FROM messages
                WHERE sender_id = ? OR receiver_id = ?
                GROUP BY other_user_id
            ) sub
            JOIN messages m 
                ON ((m.sender_id = ? AND m.receiver_id = sub.other_user_id) OR (m.sender_id = sub.other_user_id AND m.receiver_id = ?))
                AND m.created_at = sub.last_message_time
            JOIN users u ON u.id = sub.other_user_id
            LEFT JOIN products p ON p.id = m.product_id
            ORDER BY sub.last_message_time DESC
        ";

        $stmt = $pdo->prepare($sql);
        $stmt->execute([$user_id, $user_id, $user_id, $user_id, $user_id]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        // On error, return an empty array so the UI can show "No messages yet"
        return [];
    }
}

$conversations = getUserConversations($farmer_id);

// Fetch farmer community posts
$community_posts = [];
try {
    $stmt = $pdo->query("
        SELECT bp.*, u.first_name, u.last_name 
        FROM blog_posts bp
        JOIN users u ON bp.user_id = u.id
        WHERE u.user_type = 'farmer'
        ORDER BY bp.created_at DESC
        LIMIT 5
    ");
    $community_posts = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // Ignore community posts error for now
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Farmer Dashboard - Agriplex</title>
    <link rel="stylesheet" href="index.css">
    <link rel="stylesheet" href="auth.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .dashboard-container {
            display: grid;
            grid-template-columns: 250px 1fr;
            min-height: 100vh;
        }

        .sidebar {
            background: var(--white);
            box-shadow: var(--shadow);
            padding: 30px 20px;
        }

        .sidebar-menu {
            list-style: none;
            margin-top: 30px;
        }

        .sidebar-menu li {
            margin-bottom: 10px;
        }

        .sidebar-menu a {
            display: flex;
            align-items: center;
            gap: 12px;
            padding: 12px 15px;
            border-radius: 8px;
            transition: var(--transition);
            color: var(--dark-gray);
            font-weight: 500;
            text-decoration: none;
        }

        .sidebar-menu a:hover, .sidebar-menu a.active {
            background-color: rgba(76, 175, 80, 0.1);
            color: var(--green);
        }

        .sidebar-menu i {
            width: 20px;
            text-align: center;
        }

        .main-content {
            padding: 30px;
            background-color: var(--light-gray);
        }

        .dashboard-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }

        .welcome-message h1 {
            color: var(--green);
            margin-bottom: 5px;
        }

        .welcome-message p {
            color: #666;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }

        .stat-card {
            background: var(--white);
            padding: 25px;
            border-radius: 12px;
            box-shadow: var(--shadow);
            text-align: center;
        }

        .stat-card i {
            font-size: 40px;
            margin-bottom: 15px;
        }

        .stat-card.products i { color: var(--cyan); }
        .stat-card.quantity i { color: var(--green); }
        .stat-card.value i { color: var(--yellow-dark); }
        .stat-card.avg-price i { color: #FF6B6B; }

        .stat-number {
            font-size: 32px;
            font-weight: 700;
            margin-bottom: 5px;
        }

        .stat-label {
            color: #666;
            font-size: 14px;
        }

        .section {
            background: var(--white);
            border-radius: 12px;
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: var(--shadow);
        }

        .section-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 25px;
        }

        .section-header h2 {
            color: var(--green);
            font-size: 24px;
        }

        .products-table {
            width: 100%;
            border-collapse: collapse;
        }

        .products-table th,
        .products-table td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #e0e0e0;
        }

        .products-table th {
            background-color: #f8f9fa;
            font-weight: 600;
            color: var(--dark-gray);
        }

        .products-table tr:hover {
            background-color: #f8f9fa;
        }

        .status-badge {
            padding: 4px 8px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .status-available {
            background-color: rgba(76, 175, 80, 0.1);
            color: var(--green-dark);
        }

        .status-low {
            background-color: rgba(255, 193, 7, 0.1);
            color: #FF8F00;
        }

        .status-out {
            background-color: rgba(244, 67, 54, 0.1);
            color: #d32f2f;
        }

        .action-buttons {
            display: flex;
            gap: 5px;
        }

        .btn-small {
            padding: 6px 12px;
            font-size: 12px;
        }

        .messages-list, .community-posts {
            max-height: 400px;
            overflow-y: auto;
        }

        .message-item, .post-item {
            padding: 15px;
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            margin-bottom: 15px;
            transition: var(--transition);
        }

        .message-item:hover, .post-item:hover {
            border-color: var(--green);
        }

        .message-header, .post-header {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
        }

        .message-sender, .post-author {
            font-weight: 600;
            color: var(--green);
        }

        .message-time, .post-time {
            font-size: 12px;
            color: #666;
        }

        .message-product {
            font-size: 12px;
            color: var(--cyan);
            margin-bottom: 5px;
        }

        .modal {
            display: none;
            position: fixed;
            z-index: 1000;
            left: 0;
            top: 0;
            width: 100%;
            height: 100%;
            background-color: rgba(0,0,0,0.5);
        }

        .modal-content {
            background-color: var(--white);
            margin: 5% auto;
            padding: 30px;
            border-radius: 12px;
            width: 90%;
            max-width: 600px;
            position: relative;
        }

        .close {
            position: absolute;
            right: 20px;
            top: 15px;
            font-size: 28px;
            cursor: pointer;
            color: #666;
        }

        .close:hover {
            color: var(--dark-gray);
        }

        .form-row {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 15px;
        }

        .alert {
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .alert-success {
            background-color: rgba(76, 175, 80, 0.1);
            border: 1px solid var(--green);
            color: var(--green-dark);
        }

        .alert-error {
            background-color: rgba(244, 67, 54, 0.1);
            border: 1px solid #f44336;
            color: #d32f2f;
        }

        .empty-state {
            text-align: center;
            padding: 40px 20px;
            color: #666;
        }

        .empty-state i {
            font-size: 60px;
            margin-bottom: 20px;
            color: #ddd;
        }

        .message-bubble {
            margin: 10px 0;
            padding: 10px 15px;
            border-radius: 15px;
            max-width: 70%;
        }

        .message-bubble.sent {
            background: var(--cyan);
            color: white;
            margin-left: auto;
            text-align: right;
        }

        .message-bubble.received {
            background: #f1f1f1;
            color: var(--dark-gray);
            margin-right: auto;
        }

        .message-content small {
            opacity: 0.7;
            font-size: 0.8em;
        }
    </style>
</head>
<body>
    <div class="dashboard-container">
        <!-- Sidebar -->
        <aside class="sidebar">
            <div class="auth-logo">
                <i class="fas fa-tractor logo-icon"></i>
                <div class="logo-text">Agri<span>plex</span></div>
            </div>
            
            <ul class="sidebar-menu">
                <li><a href="farmer_dashboard.php" class="active"><i class="fas fa-home"></i> Dashboard</a></li>
                <li><a href="#products"><i class="fas fa-seedling"></i> My Products</a></li>
                <li><a href="#messages"><i class="fas fa-comments"></i> Messages</a></li>
                <li><a href="#community"><i class="fas fa-users"></i> Farmer Community</a></li>
                <li><a href="analytics.php"><i class="fas fa-chart-bar"></i> Analytics</a></li>
                <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
            </ul>
        </aside>

        <!-- Main Content -->
        <main class="main-content">
            <div class="dashboard-header">
                <div class="welcome-message">
                    <h1>Welcome, Farmer <?php echo htmlspecialchars($_SESSION['user_name']); ?>!</h1>
                    <p>Manage your products and connect with customers</p>
                </div>
                <button class="btn btn-primary" onclick="openProductModal()">
                    <i class="fas fa-plus"></i> Add New Product
                </button>
            </div>

            <?php if (isset($_SESSION['success'])): ?>
                <div class="alert alert-success">
                    <?php echo htmlspecialchars($_SESSION['success']); unset($_SESSION['success']); ?>
                </div>
            <?php endif; ?>

            <?php if (isset($_SESSION['error'])): ?>
                <div class="alert alert-error">
                    <?php echo htmlspecialchars($_SESSION['error']); unset($_SESSION['error']); ?>
                </div>
            <?php endif; ?>

            <!-- Statistics -->
            <div class="stats-grid">
                <div class="stat-card products">
                    <i class="fas fa-seedling"></i>
                    <div class="stat-number"><?php echo $sales_stats['total_products'] ?? 0; ?></div>
                    <div class="stat-label">Total Products</div>
                </div>
                <div class="stat-card quantity">
                    <i class="fas fa-boxes"></i>
                    <div class="stat-number"><?php echo $sales_stats['total_quantity'] ?? 0; ?></div>
                    <div class="stat-label">Total Quantity</div>
                </div>
                <div class="stat-card value">
                    <i class="fas fa-dollar-sign"></i>
                    <div class="stat-number">$<?php echo number_format($sales_stats['total_value'] ?? 0, 2); ?></div>
                    <div class="stat-label">Total Value</div>
                </div>
                <div class="stat-card avg-price">
                    <i class="fas fa-tag"></i>
                    <div class="stat-number">$<?php echo number_format($sales_stats['avg_price'] ?? 0, 2); ?></div>
                    <div class="stat-label">Avg Price</div>
                </div>
            </div>

            <!-- Products Section -->
            <section id="products" class="section">
                <div class="section-header">
                    <h2>My Products</h2>
                </div>

                <?php if (empty($products)): ?>
                    <div class="empty-state">
                        <i class="fas fa-seedling"></i>
                        <h3>No Products Yet</h3>
                        <p>Start by adding your first product to the marketplace</p>
                        <button class="btn btn-primary" onclick="openProductModal()">
                            <i class="fas fa-plus"></i> Add Your First Product
                        </button>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="products-table">
                            <thead>
                                <tr>
                                    <th>Product Name</th>
                                    <th>Category</th>
                                    <th>Price</th>
                                    <th>Quantity</th>
                                    <th>Status</th>
                                    <th>Date Added</th>
                                    <th>Actions</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($products as $product): ?>
                                    <tr>
                                        <td>
                                            <strong><?php echo htmlspecialchars($product['name']); ?></strong>
                                            <?php if ($product['description']): ?>
                                                <br><small class="text-muted"><?php echo htmlspecialchars(substr($product['description'], 0, 50)); ?>...</small>
                                            <?php endif; ?>
                                        </td>
                                        <td><?php echo ucfirst($product['category']); ?></td>
                                        <td>$<?php echo htmlspecialchars($product['price']); ?></td>
                                        <td><?php echo htmlspecialchars($product['quantity']); ?></td>
                                        <td>
                                            <?php
                                            $status_class = 'status-available';
                                            $status_text = 'Available';
                                            if ($product['quantity'] == 0) {
                                                $status_class = 'status-out';
                                                $status_text = 'Out of Stock';
                                            } elseif ($product['quantity'] < 10) {
                                                $status_class = 'status-low';
                                                $status_text = 'Low Stock';
                                            }
                                            ?>
                                            <span class="status-badge <?php echo $status_class; ?>"><?php echo $status_text; ?></span>
                                        </td>
                                        <td><?php echo date('M j, Y', strtotime($product['created_at'])); ?></td>
                                        <td>
                                            <div class="action-buttons">
                                                <button class="btn btn-outline btn-small" onclick="openEditModal(<?php echo htmlspecialchars(json_encode($product)); ?>)">
                                                    <i class="fas fa-edit"></i> Edit
                                                </button>
                                                <a href="?delete_product=<?php echo $product['id']; ?>" class="btn btn-outline btn-small" 
                                                   onclick="return confirm('Are you sure you want to delete this product?')">
                                                    <i class="fas fa-trash"></i> Delete
                                                </a>
                                            </div>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </section>

            <!-- Messages Section -->
            <section id="messages" class="section">
                <div class="section-header">
                    <h2>Messages</h2>
                </div>

                <div class="messages-list">
                    <?php if (empty($conversations)): ?>
                        <div class="empty-state">
                            <i class="fas fa-comments"></i>
                            <h3>No Messages Yet</h3>
                            <p>You'll see customer messages here when they contact you</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($conversations as $conversation): ?>
                            <div class="message-item" onclick="openConversation(<?php echo $conversation['other_user_id']; ?>)">
                                <div class="message-header">
                                    <span class="message-sender">
                                        <?php echo htmlspecialchars($conversation['first_name'] . ' ' . $conversation['last_name']); ?>
                                        <small>(<?php echo ucfirst($conversation['user_type']); ?>)</small>
                                    </span>
                                    <span class="message-time">
                                        <?php echo date('M j, g:i A', strtotime($conversation['last_message_time'])); ?>
                                    </span>
                                </div>
                                <?php if ($conversation['product_name']): ?>
                                    <div class="message-product">Re: <?php echo htmlspecialchars($conversation['product_name']); ?></div>
                                <?php endif; ?>
                                <p>Click to view conversation...</p>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>

            <!-- Community Section -->
            <section id="community" class="section">
                <div class="section-header">
                    <h2>Farmer Community</h2>
                    <button class="btn btn-primary" onclick="openCommunityModal()">
                        <i class="fas fa-plus"></i> New Post
                    </button>
                </div>

                <div class="community-posts">
                    <?php if (empty($community_posts)): ?>
                        <div class="empty-state">
                            <i class="fas fa-users"></i>
                            <h3>No Community Posts</h3>
                            <p>Be the first to share your farming insights!</p>
                        </div>
                    <?php else: ?>
                        <?php foreach ($community_posts as $post): ?>
                            <div class="post-item">
                                <div class="post-header">
                                    <span class="post-author"><?php echo htmlspecialchars($post['first_name'] . ' ' . $post['last_name']); ?></span>
                                    <span class="post-time"><?php echo date('M j, g:i A', strtotime($post['created_at'])); ?></span>
                                </div>
                                <h4><?php echo htmlspecialchars($post['title']); ?></h4>
                                <p><?php echo htmlspecialchars(substr($post['content'], 0, 150)); ?>...</p>
                                <button class="btn btn-outline btn-small">
                                    <i class="fas fa-comment"></i> Comment
                                </button>
                            </div>
                        <?php endforeach; ?>
                    <?php endif; ?>
                </div>
            </section>
        </main>
    </div>

    <!-- Product Modal with Image Upload -->
    <div id="productModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeProductModal()">&times;</span>
            <h3 id="productModalTitle">Add New Product</h3>
            <form id="productForm" method="POST" enctype="multipart/form-data">
                <input type="hidden" id="product_id" name="product_id">
                <input type="hidden" id="current_image" name="current_image">
                
                <div class="form-group">
                    <label>Product Image:</label>
                    <input type="file" class="form-control" name="product_image" id="product_image" accept="image/*">
                    <small class="text-muted">Optional. Supported formats: JPG, PNG, GIF (Max 5MB)</small>
                    <div id="imagePreview" style="margin-top: 10px;"></div>
                </div>
                
                <div class="form-group">
                    <label>Product Name:</label>
                    <input type="text" class="form-control" name="name" id="name" required>
                </div>
                
                <div class="form-group">
                    <label>Description:</label>
                    <textarea class="form-control" name="description" id="description" rows="3" required></textarea>
                </div>
                <div class="form-row">
                    <div class="form-group">
                        <label>Price ($):</label>
                        <input type="number" class="form-control" name="price" id="price" step="0.01" min="0" required>
                    </div>
                    <div class="form-group">
                        <label>Quantity:</label>
                        <input type="number" class="form-control" name="quantity" id="quantity" min="0" required>
                    </div>
                </div>
                <div class="form-group">
                    <label>Category:</label>
                    <select class="form-control" name="category" id="category" required>
                        <option value="">Select Category</option>
                        <option value="fruits">Fruits</option>
                        <option value="vegetables">Vegetables</option>
                        <option value="dairy">Dairy</option>
                        <option value="grains">Grains</option>
                        <option value="meat">Meat</option>
                        <option value="poultry">Poultry</option>
                    </select>
                </div>
                <button type="submit" class="btn btn-primary" name="add_product" id="productSubmitBtn">Add Product</button>
            </form>
        </div>
    </div>

    <!-- Conversation Modal -->
    <div id="conversationModal" class="modal">
        <div class="modal-content" style="max-width: 800px;">
            <span class="close" onclick="closeConversationModal()">&times;</span>
            <h3>Conversation</h3>
            <div id="conversationMessages" style="max-height: 400px; overflow-y: auto; margin-bottom: 20px; padding: 15px; border: 1px solid #e0e0e0; border-radius: 8px;">
                <!-- Messages will be loaded here -->
            </div>
            <form id="conversationForm" method="POST">
                <input type="hidden" id="conversation_user_id" name="receiver_id">
                <input type="hidden" id="conversation_product_id" name="product_id">
                <div class="form-group">
                    <textarea class="form-control" name="message" rows="3" placeholder="Type your message..." required></textarea>
                </div>
                <button type="submit" class="btn btn-primary" name="send_message">Send Message</button>
            </form>
        </div>
    </div>

    <!-- Community Modal -->
    <div id="communityModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeCommunityModal()">&times;</span>
            <h3>Create Community Post</h3>
            <form id="communityForm">
                <div class="form-group">
                    <label>Title:</label>
                    <input type="text" class="form-control" placeholder="Enter post title" required>
                </div>
                <div class="form-group">
                    <label>Content:</label>
                    <textarea class="form-control" rows="8" placeholder="Share your farming insights, tips, or questions..." required></textarea>
                </div>
                <button type="submit" class="btn btn-primary">Publish Post</button>
            </form>
        </div>
    </div>

    <script>
        // Product Modal Functions
        function openProductModal() {
            document.getElementById('productModalTitle').textContent = 'Add New Product';
            document.getElementById('productForm').reset();
            document.getElementById('product_id').value = '';
            document.getElementById('current_image').value = '';
            document.getElementById('productSubmitBtn').name = 'add_product';
            document.getElementById('productSubmitBtn').textContent = 'Add Product';
            document.getElementById('imagePreview').innerHTML = '';
            document.getElementById('productModal').style.display = 'block';
        }

        function closeProductModal() {
            document.getElementById('productModal').style.display = 'none';
        }

        // Add image preview functionality
        document.getElementById('product_image').addEventListener('change', function(e) {
            const preview = document.getElementById('imagePreview');
            preview.innerHTML = '';
            
            if (this.files && this.files[0]) {
                const reader = new FileReader();
                reader.onload = function(e) {
                    const img = document.createElement('img');
                    img.src = e.target.result;
                    img.style.maxWidth = '200px';
                    img.style.maxHeight = '200px';
                    img.style.borderRadius = '8px';
                    preview.appendChild(img);
                }
                reader.readAsDataURL(this.files[0]);
            }
        });

        // Update modal functions to handle image preview for edit
        function openEditModal(product) {
            document.getElementById('productModalTitle').textContent = 'Edit Product';
            document.getElementById('product_id').value = product.id;
            document.getElementById('name').value = product.name;
            document.getElementById('description').value = product.description;
            document.getElementById('price').value = product.price;
            document.getElementById('quantity').value = product.quantity;
            document.getElementById('category').value = product.category;
            document.getElementById('current_image').value = product.image_url;
            document.getElementById('productSubmitBtn').name = 'update_product';
            document.getElementById('productSubmitBtn').textContent = 'Update Product';
            
            // Show current image if exists
            const preview = document.getElementById('imagePreview');
            preview.innerHTML = '';
            if (product.image_url) {
                const img = document.createElement('img');
                img.src = 'uploads/products/' + product.image_url;
                img.style.maxWidth = '200px';
                img.style.maxHeight = '200px';
                img.style.borderRadius = '8px';
                preview.appendChild(img);
            }
            
            document.getElementById('productModal').style.display = 'block';
        }

        // Conversation functions
        function openConversation(userId) {
            document.getElementById('conversation_user_id').value = userId;
            loadConversation(userId);
            document.getElementById('conversationModal').style.display = 'block';
        }

        function closeConversationModal() {
            document.getElementById('conversationModal').style.display = 'none';
        }

        function loadConversation(userId) {
            fetch('get_messages.php?user_id=' + userId)
                .then(response => response.json())
                .then(messages => {
                    const container = document.getElementById('conversationMessages');
                    container.innerHTML = '';
                    
                    messages.forEach(message => {
                        const messageDiv = document.createElement('div');
                        messageDiv.className = `message-bubble ${message.sender_id == <?php echo $farmer_id; ?> ? 'sent' : 'received'}`;
                        messageDiv.innerHTML = `
                            <div class="message-content">
                                <strong>${message.sender_first_name}:</strong>
                                <p>${message.message}</p>
                                <small>${new Date(message.created_at).toLocaleString()}</small>
                            </div>
                        `;
                        container.appendChild(messageDiv);
                    });
                    
                    container.scrollTop = container.scrollHeight;
                });
        }

        // Community Modal Functions
        function openCommunityModal() {
            document.getElementById('communityModal').style.display = 'block';
        }

        function closeCommunityModal() {
            document.getElementById('communityModal').style.display = 'none';
        }

        // Close modals when clicking outside
        window.onclick = function(event) {
            const modals = ['productModal', 'conversationModal', 'communityModal'];
            modals.forEach(modalId => {
                const modal = document.getElementById(modalId);
                if (event.target == modal) {
                    modal.style.display = 'none';
                }
            });
        }

        // Smooth scrolling for sidebar links
        document.querySelectorAll('.sidebar-menu a').forEach(link => {
            link.addEventListener('click', function(e) {
                const targetId = this.getAttribute('href');
                if (targetId.startsWith('#')) {
                    e.preventDefault();
                    const targetSection = document.getElementById(targetId.substring(1));
                    if (targetSection) {
                        targetSection.scrollIntoView({ behavior: 'smooth' });
                    }
                }
            });
        });
    </script>
</body>
</html>
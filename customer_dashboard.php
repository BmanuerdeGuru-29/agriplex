<?php
session_start();
require_once 'config.php';

// Check if user is logged in and is a customer
if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'customer') {
    header("Location: login.php");
    exit();
}

$customer_id = $_SESSION['user_id'];

// Fetch products from database
$products = [];
try {
    $stmt = $pdo->query("
        SELECT p.*, u.first_name, u.last_name 
        FROM products p 
        LEFT JOIN users u ON p.farmer_id = u.id 
        WHERE p.quantity > 0 
        ORDER BY p.created_at DESC
    ");
    $products = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "Error fetching products: " . $e->getMessage();
}

// Fetch cart items count
$cart_count = 0;
try {
    $stmt = $pdo->prepare("SELECT COUNT(*) as count FROM cart WHERE user_id = ?");
    $stmt->execute([$_SESSION['user_id']]);
    $cart_count = $stmt->fetch(PDO::FETCH_ASSOC)['count'];
} catch (PDOException $e) {
    // Cart count error can be ignored
}

// Handle add to cart
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['add_to_cart'])) {
    $product_id = $_POST['product_id'];
    $quantity = $_POST['quantity'] ?? 1;
    
    try {
        // Check if item already in cart
        $stmt = $pdo->prepare("SELECT * FROM cart WHERE user_id = ? AND product_id = ?");
        $stmt->execute([$_SESSION['user_id'], $product_id]);
        
        if ($stmt->rowCount() > 0) {
            // Update quantity
            $stmt = $pdo->prepare("UPDATE cart SET quantity = quantity + ? WHERE user_id = ? AND product_id = ?");
            $stmt->execute([$quantity, $_SESSION['user_id'], $product_id]);
        } else {
            // Add new item
            $stmt = $pdo->prepare("INSERT INTO cart (user_id, product_id, quantity) VALUES (?, ?, ?)");
            $stmt->execute([$_SESSION['user_id'], $product_id, $quantity]);
        }
        
        $_SESSION['success'] = "Product added to cart!";
        header("Location: customer_dashboard.php");
        exit();
    } catch (PDOException $e) {
        $_SESSION['error'] = "Error adding to cart: " . $e->getMessage();
    }
}

// Handle message sending
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['send_message'])) {
    $receiver_id = $_POST['receiver_id'];
    $message = trim($_POST['message']);
    $product_id = $_POST['product_id'] ?? null;
    
    if (sendMessage($customer_id, $receiver_id, $message, $product_id)) {
        $_SESSION['success'] = "Message sent successfully!";
    } else {
        $_SESSION['error'] = "Failed to send message.";
    }
    header("Location: customer_dashboard.php#messages");
    exit();
}

// Fetch conversations for the customer
$conversations = getUserConversations($customer_id);
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Customer Dashboard - Agriplex</title>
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
        }

        .sidebar-menu a:hover, .sidebar-menu a.active {
            background-color: rgba(0, 188, 212, 0.1);
            color: var(--cyan);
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
            color: var(--cyan);
            margin-bottom: 5px;
        }

        .welcome-message p {
            color: #666;
        }

        .cart-icon {
            position: relative;
            font-size: 24px;
            color: var(--cyan);
            text-decoration: none;
        }

        .cart-count {
            position: absolute;
            top: -8px;
            right: -8px;
            background: var(--yellow);
            color: var(--dark-gray);
            border-radius: 50%;
            width: 20px;
            height: 20px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 12px;
            font-weight: bold;
        }

        .products-section, .blog-section, .messages-section {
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
            color: var(--cyan);
            font-size: 24px;
        }

        .products-grid {
            display: grid;
            grid-template-columns: repeat(auto-fill, minmax(280px, 1fr));
            gap: 25px;
        }

        .product-card {
            background: var(--white);
            border-radius: 12px;
            overflow: hidden;
            box-shadow: var(--shadow);
            transition: var(--transition);
            border: 1px solid #e0e0e0;
        }

        .product-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.15);
        }

        .product-image {
            height: 180px;
            background: linear-gradient(135deg, var(--cyan) 0%, var(--green) 100%);
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-size: 50px;
            position: relative;
            overflow: hidden;
        }

        .product-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            border-radius: 12px 12px 0 0;
        }

        .product-info {
            padding: 20px;
        }

        .product-meta {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 15px;
        }

        .farmer-info {
            font-size: 14px;
            color: #666;
        }

        .product-actions {
            display: flex;
            gap: 10px;
            margin-top: 15px;
        }

        .btn-small {
            padding: 8px 15px;
            font-size: 14px;
        }

        .quantity-selector {
            display: flex;
            align-items: center;
            gap: 10px;
            margin: 15px 0;
        }

        .quantity-selector input {
            width: 60px;
            padding: 5px;
            border: 1px solid #ddd;
            border-radius: 4px;
            text-align: center;
        }

        .blog-posts {
            display: grid;
            gap: 20px;
        }

        .blog-post {
            padding: 20px;
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            transition: var(--transition);
        }

        .blog-post:hover {
            border-color: var(--cyan);
        }

        .blog-post h3 {
            color: var(--cyan);
            margin-bottom: 10px;
        }

        .blog-meta {
            font-size: 14px;
            color: #666;
            margin-bottom: 10px;
        }

        .messages-list {
            max-height: 400px;
            overflow-y: auto;
        }

        .message-item {
            padding: 15px;
            border: 1px solid #e0e0e0;
            border-radius: 8px;
            margin-bottom: 15px;
            transition: var(--transition);
            cursor: pointer;
        }

        .message-item:hover {
            border-color: var(--cyan);
            background-color: #f8f9fa;
        }

        .message-header {
            display: flex;
            justify-content: space-between;
            margin-bottom: 10px;
        }

        .message-sender {
            font-weight: 600;
            color: var(--cyan);
        }

        .message-time {
            font-size: 12px;
            color: #666;
        }

        .message-product {
            font-size: 12px;
            color: var(--green);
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
            max-width: 500px;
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
                <i class="fas fa-leaf logo-icon"></i>
                <div class="logo-text">Agri<span>plex</span></div>
            </div>
            
            <!-- In the sidebar section, replace the existing sidebar menu with this: -->
            <ul class="sidebar-menu">
                <li><a href="#" class="active"><i class="fas fa-home"></i> Dashboard</a></li>
                <li><a href="#products"><i class="fas fa-shopping-bag"></i> Products</a></li>
                <li><a href="#blog"><i class="fas fa-blog"></i> Community Blog</a></li>
                <li><a href="#messages"><i class="fas fa-comments"></i> Messages</a></li>
                <li><a href="cart.php"><i class="fas fa-shopping-cart"></i> My Cart</a></li>
                <li><a href="orders.php"><i class="fas fa-clipboard-list"></i> My Orders</a></li>
                <li><a href="logout.php"><i class="fas fa-sign-out-alt"></i> Logout</a></li>
            </ul>
        </aside>

        <!-- Main Content -->
        <main class="main-content">
            <div class="dashboard-header">
                <div class="welcome-message">
                    <h1>Welcome, <?php echo htmlspecialchars($_SESSION['user_name']); ?>!</h1>
                    <p>Discover fresh products from local farmers</p>
                </div>
                <a href="cart.php" class="cart-icon">
                    <i class="fas fa-shopping-cart"></i>
                    <?php if ($cart_count > 0): ?>
                        <span class="cart-count"><?php echo $cart_count; ?></span>
                    <?php endif; ?>
                </a>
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

            <!-- Products Section -->
            <section id="products" class="products-section">
                <div class="section-header">
                    <h2>Available Products</h2>
                </div>

                <div class="products-grid">
                    <?php foreach ($products as $product): 
                        $product_image = getProductImageUrl($product);
                    ?>
                        <div class="product-card">
                            <div class="product-image">
                                <?php if ($product_image): ?>
                                    <img src="<?php echo $product_image; ?>" alt="<?php echo htmlspecialchars($product['name']); ?>">
                                <?php else: ?>
                                    <i class="fas fa-<?php echo getProductIcon($product['category']); ?>"></i>
                                <?php endif; ?>
                            </div>
                            <div class="product-info">
                                <h3><?php echo htmlspecialchars($product['name']); ?></h3>
                                <div class="product-meta">
                                    <div class="product-price">$<?php echo htmlspecialchars($product['price']); ?></div>
                                    <div class="farmer-info">
                                        By <?php echo htmlspecialchars($product['first_name'] . ' ' . $product['last_name']); ?>
                                    </div>
                                </div>
                                <p class="product-description"><?php echo htmlspecialchars($product['description']); ?></p>
                                
                                <div class="quantity-selector">
                                    <label>Quantity:</label>
                                    <input type="number" id="quantity_<?php echo $product['id']; ?>" value="1" min="1" max="<?php echo $product['quantity']; ?>">
                                </div>

                                <div class="product-actions">
                                    <form method="POST" style="display: inline;">
                                        <input type="hidden" name="product_id" value="<?php echo $product['id']; ?>">
                                        <input type="hidden" name="quantity" id="hidden_quantity_<?php echo $product['id']; ?>" value="1">
                                        <button type="submit" name="add_to_cart" class="btn btn-primary btn-small" 
                                                onclick="document.getElementById('hidden_quantity_<?php echo $product['id']; ?>').value = document.getElementById('quantity_<?php echo $product['id']; ?>').value">
                                            <i class="fas fa-cart-plus"></i> Add to Cart
                                        </button>
                                    </form>
                                    <button class="btn btn-outline btn-small" 
                                            onclick="openMessageModal(<?php echo $product['farmer_id']; ?>, '<?php echo htmlspecialchars($product['first_name'] . ' ' . $product['last_name']); ?>', <?php echo $product['id']; ?>)">
                                        <i class="fas fa-comment"></i> Message
                                    </button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </section>

            <!-- Blog Section -->
            <section id="blog" class="blog-section">
                <div class="section-header">
                    <h2>Community Blog</h2>
                    <button class="btn btn-primary" onclick="openBlogModal()">
                        <i class="fas fa-plus"></i> New Post
                    </button>
                </div>

                <div class="blog-posts">
                    <!-- Sample blog posts -->
                    <div class="blog-post">
                        <h3>Tips for Storing Fresh Produce</h3>
                        <div class="blog-meta">Posted by John Doe • 2 hours ago</div>
                        <p>Learn the best practices for storing your fresh fruits and vegetables to maximize their shelf life and maintain nutritional value...</p>
                    </div>
                    <div class="blog-post">
                        <h3>Seasonal Recipes for Summer</h3>
                        <div class="blog-meta">Posted by Jane Smith • 1 day ago</div>
                        <p>Discover delicious recipes using seasonal produce available right now on Agriplex. From fresh salads to grilled vegetables...</p>
                    </div>
                </div>
            </section>

            <!-- Messages Section -->
            <section id="messages" class="messages-section">
                <div class="section-header">
                    <h2>Messages</h2>
                </div>

                <div class="messages-list">
                    <?php if (empty($conversations)): ?>
                        <div class="empty-state">
                            <i class="fas fa-comments"></i>
                            <h3>No Messages Yet</h3>
                            <p>Start a conversation with a farmer by clicking the "Message" button on any product</p>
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
        </main>
    </div>

    <!-- Message Modal -->
    <div id="messageModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeMessageModal()">&times;</span>
            <h3>Message Farmer</h3>
            <form method="POST" id="messageForm">
                <input type="hidden" id="farmerId" name="receiver_id">
                <input type="hidden" id="productId" name="product_id">
                <div class="form-group">
                    <label>To:</label>
                    <input type="text" id="farmerName" class="form-control" readonly>
                </div>
                <div class="form-group">
                    <label>Message:</label>
                    <textarea class="form-control" name="message" rows="5" placeholder="Type your message here..." required></textarea>
                </div>
                <button type="submit" class="btn btn-primary" name="send_message">Send Message</button>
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

    <!-- Blog Modal -->
    <div id="blogModal" class="modal">
        <div class="modal-content">
            <span class="close" onclick="closeBlogModal()">&times;</span>
            <h3>Create New Blog Post</h3>
            <form id="blogForm">
                <div class="form-group">
                    <label>Title:</label>
                    <input type="text" class="form-control" placeholder="Enter post title">
                </div>
                <div class="form-group">
                    <label>Content:</label>
                    <textarea class="form-control" rows="8" placeholder="Write your post content..."></textarea>
                </div>
                <button type="submit" class="btn btn-primary">Publish Post</button>
            </form>
        </div>
    </div>

    <script>
        // Message Modal functions
        function openMessageModal(farmerId, farmerName, productId = null) {
            document.getElementById('farmerId').value = farmerId;
            document.getElementById('farmerName').value = farmerName;
            document.getElementById('productId').value = productId;
            document.getElementById('messageModal').style.display = 'block';
        }

        function closeMessageModal() {
            document.getElementById('messageModal').style.display = 'none';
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
                        messageDiv.className = `message-bubble ${message.sender_id == <?php echo $customer_id; ?> ? 'sent' : 'received'}`;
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

        // Blog Modal functions
        function openBlogModal() {
            document.getElementById('blogModal').style.display = 'block';
        }

        function closeBlogModal() {
            document.getElementById('blogModal').style.display = 'none';
        }

        // Close modals when clicking outside
        window.onclick = function(event) {
            const modals = ['messageModal', 'conversationModal', 'blogModal'];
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
                e.preventDefault();
                const targetId = this.getAttribute('href').substring(1);
                const targetSection = document.getElementById(targetId);
                if (targetSection) {
                    targetSection.scrollIntoView({ behavior: 'smooth' });
                }
            });
        });
    </script>
</body>
</html>
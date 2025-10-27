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

<!-- In the products section, update the product image display -->
<div class="products-grid">
    <?php foreach ($products as $product): 
        $product_image = getProductImageUrl($product);
    ?>
        <div class="product-card">
            <div class="product-image">
                <?php if ($product_image): ?>
                    <img src="<?php echo $product_image; ?>" alt="<?php echo htmlspecialchars($product['name']); ?>" 
                         style="width: 100%; height: 100%; object-fit: cover;">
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

<!-- Update the messages section -->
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

<!-- Update message modal to actually send messages -->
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

<!-- Add conversation modal (same as farmer) -->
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

<script>
// Update message modal function
function openMessageModal(farmerId, farmerName, productId = null) {
    document.getElementById('farmerId').value = farmerId;
    document.getElementById('farmerName').value = farmerName;
    document.getElementById('productId').value = productId;
    document.getElementById('messageModal').style.display = 'block';
}

// Add conversation functions (same as farmer)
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
</script>

<style>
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

.product-image img {
    border-radius: 12px 12px 0 0;
}
</style>
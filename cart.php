<?php
session_start();
require_once 'config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'customer') {
    header("Location: login.php");
    exit();
}

// Fetch cart items
$cart_items = [];
$total_amount = 0;

try {
    $stmt = $pdo->prepare("
        SELECT c.*, p.name, p.price, p.quantity as available_quantity, 
               u.first_name, u.last_name 
        FROM cart c 
        JOIN products p ON c.product_id = p.id 
        JOIN users u ON p.farmer_id = u.id 
        WHERE c.user_id = ?
    ");
    $stmt->execute([$_SESSION['user_id']]);
    $cart_items = $stmt->fetchAll(PDO::FETCH_ASSOC);
    
    foreach ($cart_items as $item) {
        $total_amount += $item['price'] * $item['quantity'];
    }
} catch (PDOException $e) {
    $error = "Error fetching cart items: " . $e->getMessage();
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>My Cart - Agriplex</title>
    <link rel="stylesheet" href="index.css">
    <link rel="stylesheet" href="auth.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .cart-container {
            max-width: 1000px;
            margin: 0 auto;
            padding: 30px 20px;
        }

        .cart-header {
            display: flex;
            justify-content: space-between;
            align-items: center;
            margin-bottom: 30px;
        }

        .cart-items {
            background: var(--white);
            border-radius: 12px;
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: var(--shadow);
        }

        .cart-item {
            display: grid;
            grid-template-columns: 80px 1fr auto auto auto;
            gap: 20px;
            align-items: center;
            padding: 20px 0;
            border-bottom: 1px solid #e0e0e0;
        }

        .cart-item:last-child {
            border-bottom: none;
        }

        .item-image {
            width: 80px;
            height: 80px;
            background: linear-gradient(135deg, var(--cyan) 0%, var(--green) 100%);
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            color: var(--white);
            font-size: 24px;
        }

        .item-details h4 {
            margin-bottom: 5px;
            color: var(--dark-gray);
        }

        .item-details .farmer {
            font-size: 14px;
            color: #666;
        }

        .item-price {
            font-weight: 600;
            color: var(--green);
            font-size: 18px;
        }

        .quantity-controls {
            display: flex;
            align-items: center;
            gap: 10px;
        }

        .quantity-btn {
            width: 30px;
            height: 30px;
            border: 1px solid #ddd;
            background: var(--white);
            border-radius: 4px;
            cursor: pointer;
            display: flex;
            align-items: center;
            justify-content: center;
        }

        .quantity-input {
            width: 50px;
            text-align: center;
            border: 1px solid #ddd;
            border-radius: 4px;
            padding: 5px;
        }

        .remove-btn {
            color: #f44336;
            background: none;
            border: none;
            cursor: pointer;
            font-size: 18px;
        }

        .cart-summary {
            background: var(--white);
            border-radius: 12px;
            padding: 30px;
            box-shadow: var(--shadow);
        }

        .summary-row {
            display: flex;
            justify-content: space-between;
            margin-bottom: 15px;
            padding-bottom: 15px;
            border-bottom: 1px solid #e0e0e0;
        }

        .summary-row.total {
            font-size: 20px;
            font-weight: 600;
            color: var(--green);
            border-bottom: none;
        }

        .checkout-btn {
            width: 100%;
            padding: 15px;
            font-size: 18px;
            margin-top: 20px;
        }

        .empty-cart {
            text-align: center;
            padding: 60px 20px;
        }

        .empty-cart i {
            font-size: 80px;
            color: #ddd;
            margin-bottom: 20px;
        }

        .empty-cart h3 {
            color: #666;
            margin-bottom: 10px;
        }
    </style>
</head>
<body>
    <div class="cart-container">
        <div class="cart-header">
            <h1>My Shopping Cart</h1>
            <a href="customer_dashboard.php" class="btn btn-outline">
                <i class="fas fa-arrow-left"></i> Continue Shopping
            </a>
        </div>

        <?php if (empty($cart_items)): ?>
            <div class="empty-cart">
                <i class="fas fa-shopping-cart"></i>
                <h3>Your cart is empty</h3>
                <p>Start adding some fresh products to your cart!</p>
                <a href="customer_dashboard.php" class="btn btn-primary">Browse Products</a>
            </div>
        <?php else: ?>
            <div class="cart-items">
                <?php foreach ($cart_items as $item): ?>
                    <div class="cart-item">
                        <div class="item-image">
                            <i class="fas fa-apple-alt"></i>
                        </div>
                        <div class="item-details">
                            <h4><?php echo htmlspecialchars($item['name']); ?></h4>
                            <div class="farmer">By <?php echo htmlspecialchars($item['first_name'] . ' ' . $item['last_name']); ?></div>
                        </div>
                        <div class="item-price">$<?php echo htmlspecialchars($item['price']); ?></div>
                        <div class="quantity-controls">
                            <button class="quantity-btn">-</button>
                            <input type="number" class="quantity-input" value="<?php echo $item['quantity']; ?>" min="1" max="<?php echo $item['available_quantity']; ?>">
                            <button class="quantity-btn">+</button>
                        </div>
                        <button class="remove-btn">
                            <i class="fas fa-trash"></i>
                        </button>
                    </div>
                <?php endforeach; ?>
            </div>

            <div class="cart-summary">
                <div class="summary-row">
                    <span>Subtotal:</span>
                    <span>$<?php echo number_format($total_amount, 2); ?></span>
                </div>
                <div class="summary-row">
                    <span>Delivery:</span>
                    <span>$5.00</span>
                </div>
                <div class="summary-row total">
                    <span>Total:</span>
                    <span>$<?php echo number_format($total_amount + 5, 2); ?></span>
                </div>
                <button class="btn btn-primary checkout-btn">
                    <i class="fas fa-credit-card"></i> Proceed to Checkout
                </button>
            </div>
        <?php endif; ?>
    </div>
</body>
</html>
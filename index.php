<?php
require_once 'config.php';

// Add this at the top of index.php, right after require_once 'config.php'
if (!function_exists('getProductIcon')) {
    function getProductIcon($category) {
        $icons = [
            'fruits' => 'apple-alt',
            'vegetables' => 'carrot',
            'dairy' => 'cheese',
            'grains' => 'wheat',
            'meat' => 'drumstick-bite',
            'poultry' => 'egg',
            'seafood' => 'fish',
            'herbs' => 'leaf'
        ];
        return $icons[strtolower($category)] ?? 'shopping-basket';
    }
}


$host = 'localhost';
$db   = 'agriplex'; // Replace with your actual database name
$user = 'root';       // Replace with your actual database username
$pass = '';           // Replace with your actual database password
$charset = 'utf8mb4';

$dsn = "mysql:host=$host;dbname=$db;charset=$charset";
$options = [
    PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    PDO::ATTR_EMULATE_PREPARES   => false,
];

$pdo = null;
try {
    $pdo = new PDO($dsn, $user, $pass, $options);
} catch (PDOException $e) {
    $error = "Database connection failed: " . $e->getMessage();
}
// Fetch most popular products from database
$popular_products = [];
try {
    $stmt = $pdo->query("
        SELECT 
            p.*,
            u.first_name,
            u.last_name,
            (p.views_count + p.likes_count * 5 + p.clicks_count * 2) as popularity_score
        FROM products p 
        LEFT JOIN users u ON p.farmer_id = u.id 
        WHERE p.quantity > 0 
        ORDER BY popularity_score DESC, p.created_at DESC
        LIMIT 8
    ");
    $popular_products = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "Error fetching products: " . $e->getMessage();
}

// Function to generate star rating HTML
if (!function_exists('generateStarRating'))
    {
            function generateStarRating($rating) {
            $stars = '';
            $fullStars = floor($rating);
            $hasHalfStar = ($rating - $fullStars) >= 0.5;
            
            for ($i = 0; $i < $fullStars; $i++) {
                $stars .= '<i class="fas fa-star"></i>';
            }
            
            if ($hasHalfStar) {
                $stars .= '<i class="fas fa-star-half-alt"></i>';
                $fullStars++; // Count half star as one for remaining empty stars calculation
            }
            
            $emptyStars = 5 - $fullStars;
            for ($i = 0; $i < $emptyStars; $i++) {
                $stars .= '<i class="far fa-star"></i>';
            }
            
            return $stars;
        }
}

// Function to calculate rating from likes and views
if (!function_exists('calculateProductRating'))
{
    function calculateProductRating($likes, $views) {
    if ($views == 0) return 0;
    $engagement = ($likes / $views) * 100;
    
    // Convert engagement percentage to 1-5 star rating
    if ($engagement >= 20) return 5;
    if ($engagement >= 15) return 4.5;
    if ($engagement >= 10) return 4;
    if ($engagement >= 5) return 3.5;
    if ($engagement >= 2) return 3;
    if ($engagement >= 1) return 2.5;
    if ($engagement >= 0.5) return 2;
    if ($engagement >= 0.1) return 1.5;
    return 7;
}
}

// Function to get product icon (fallback)
function getProductIcon($category) {
    $icons = [
        'fruits' => 'apple-alt',
        'vegetables' => 'carrot',
        'dairy' => 'cheese',
        'grains' => 'wheat',
        'meat' => 'drumstick-bite',
        'poultry' => 'egg',
        'seafood' => 'fish',
        'herbs' => 'leaf'
    ];
    return $icons[strtolower($category)] ?? 'shopping-basket';
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Agriplex - Farmers' Online Marketplace</title>
    <link rel="stylesheet" href="index.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .popularity-badge {
            position: absolute;
            top: 15px;
            left: 15px;
            background: linear-gradient(45deg, #FF6B6B, #FF8E53);
            color: white;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
            box-shadow: 0 2px 8px rgba(255, 107, 107, 0.3);
            z-index: 2;
        }
        
        .product-stats {
            display: flex;
            justify-content: space-between;
            margin: 10px 0;
            font-size: 12px;
            color: #666;
        }
        
        .stat-item {
            display: flex;
            align-items: center;
            gap: 4px;
        }
        
        .stat-item i {
            color: var(--cyan);
        }
        
        .trending-badge {
            background: linear-gradient(45deg, var(--yellow-dark), #FF8E53);
        }
        
        .hot-badge {
            background: linear-gradient(45deg, #FF6B6B, #FF4757);
        }
        
        .popular-badge {
            background: linear-gradient(45deg, var(--cyan), var(--green));
        }
        
        /* Product image styles */
        .product-image {
            position: relative;
            height: 200px;
            overflow: hidden;
            background-color: #f8f9fa;
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .product-image img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.3s ease;
        }
        
        .product-card:hover .product-image img {
            transform: scale(1.05);
        }
        
        .product-image-placeholder {
            font-size: 60px;
            color: #ddd;
        }
        
        .product-tag {
            position: absolute;
            top: 15px;
            right: 15px;
            background: rgba(255, 255, 255, 0.9);
            padding: 5px 10px;
            border-radius: 15px;
            font-size: 12px;
            font-weight: 600;
            z-index: 2;
        }
    </style>
</head>
<body>
    <!-- Header -->
    <header>
        <div class="container header-container">
            <div class="logo">
                <i class="fas fa-leaf logo-icon"></i>
                <div class="logo-text">Agri<span>plex</span></div>
            </div>
            <nav>
                <ul>
                    <li><a href="#" class="active">Home</a></li>
                    <li><a href="#">Products</a></li>
                    <li><a href="#">Farmers</a></li>
                    <li><a href="#">About</a></li>
                    <li><a href="#">Contact</a></li>
                </ul>
            </nav>
            <div class="auth-buttons">
                <?php if (isset($_SESSION['user_id'])): ?>
                    <a href="<?php echo $_SESSION['user_type'] == 'farmer' ? 'farmer_dashboard.php' : 'customer_dashboard.php'; ?>" 
                       class="btn btn-outline">
                        <i class="fas fa-user"></i> Dashboard
                    </a>
                    <a href="logout.php" class="btn btn-primary">Logout</a>
                <?php else: ?>
                    <a href="login.php" class="btn btn-outline">Login</a>
                    <a href="signup.php" class="btn btn-primary">Sign Up</a>
                <?php endif; ?>
            </div>
        </div>
    </header>

    <!-- Hero Section -->
    <section class="hero">
        <div class="container hero-content">
            <h1>Fresh From Farm To Your Table</h1>
            <p>Discover the finest selection of organic fruits, vegetables, dairy, and more from local farmers. Quality you can taste, delivered to your doorstep.</p>
            <div class="hero-buttons">
                <a href="#popular-products" class="btn btn-secondary">Shop Now</a>
                <a href="#" class="btn btn-outline">Learn More</a>
            </div>
        </div>
    </section>

    <!-- Popular Products Section -->
    <section id="popular-products" class="popular-products">
        <div class="container">
            <div class="section-header">
                <h2>Most Popular Products</h2>
                <p>Discover what other customers are loving this week</p>
            </div>
            
            <?php if (!empty($popular_products)): ?>
                <div class="products-grid">
                    <?php foreach ($popular_products as $index => $product): 
                        $rating = calculateProductRating($product['likes_count'], $product['views_count']);
                        $popularity_score = $product['popularity_score'];
                        
                        // Determine badge type based on popularity
                        if ($index < 2 && $popularity_score > 1000) {
                            $badge_class = 'hot-badge';
                            $badge_text = 'Hot 🔥';
                        } elseif ($index < 4 && $popularity_score > 500) {
                            $badge_class = 'trending-badge';
                            $badge_text = 'Trending ⬆️';
                        } else {
                            $badge_class = 'popular-badge';
                            $badge_text = 'Popular';
                        }
                        
                        // Get product image - use default if not available
                        $product_image = !empty($product['image_url']) ? $product['image_url'] : 'default-product.jpg';
                    ?>
                        <div class="product-card" 
                             onclick="trackProductClick(<?php echo $product['id']; ?>)"
                             style="cursor: pointer;">
                            <div class="product-image">
                                <!-- Replace icon with actual product image -->
                                <?php if (!empty($product['image_url'])): ?>
                                    <img src="<?php echo htmlspecialchars($product['image_url']); ?>" 
                                         alt="<?php echo htmlspecialchars($product['name']); ?>"
                                         onerror="this.src='images/default-product.jpg'">
                                <?php else: ?>
                                    <div class="product-image-placeholder">
                                        <i class="fas fa-<?php echo getProductIcon($product['category']); ?>"></i>
                                    </div>
                                <?php endif; ?>
                                
                                <div class="popularity-badge <?php echo $badge_class; ?>">
                                    <?php echo $badge_text; ?>
                                </div>
                                <div class="product-tag"><?php echo ucfirst($product['category']); ?></div>
                            </div>
                            <div class="product-info">
                                <h3><?php echo htmlspecialchars($product['name']); ?></h3>
                                <div class="product-meta">
                                    <div class="product-price">$<?php echo htmlspecialchars($product['price']); ?></div>
                                    <div class="product-rating">
                                        <?php echo generateStarRating($rating); ?>
                                        <small>(<?php echo number_format($rating, 1); ?>)</small>
                                    </div>
                                </div>
                                <p class="product-description">
                                    <?php echo htmlspecialchars($product['description']); ?>
                                </p>
                                
                                <div class="product-stats">
                                    <div class="stat-item">
                                        <i class="fas fa-eye"></i>
                                        <span><?php echo number_format($product['views_count']); ?> views</span>
                                    </div>
                                    <div class="stat-item">
                                        <i class="fas fa-heart"></i>
                                        <span><?php echo number_format($product['likes_count']); ?> likes</span>
                                    </div>
                                </div>
                                
                                <div class="farmer-info">
                                    <i class="fas fa-user"></i>
                                    By <?php echo htmlspecialchars($product['first_name'] . ' ' . $product['last_name']); ?>
                                </div>

                                <div class="product-actions">
                                    <?php if (isset($_SESSION['user_id']) && $_SESSION['user_type'] == 'customer'): ?>
                                        <button class="btn btn-primary" 
                                                onclick="event.stopPropagation(); addToCart(<?php echo $product['id']; ?>)">
                                            <i class="fas fa-cart-plus"></i> Add to Cart
                                        </button>
                                    <?php elseif (!isset($_SESSION['user_id'])): ?>
                                        <a href="login.php" class="btn btn-primary">
                                            <i class="fas fa-cart-plus"></i> Add to Cart
                                        </a>
                                    <?php endif; ?>
                                    <button class="btn btn-outline" 
                                            onclick="event.stopPropagation(); likeProduct(<?php echo $product['id']; ?>)">
                                        <i class="fas fa-heart"></i> Like
                                    </button>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php else: ?>
                <div class="no-products">
                    <i class="fas fa-seedling"></i>
                    <h3>No Popular Products Yet</h3>
                    <p>Be the first to discover our amazing farm products!</p>
                    <a href="signup.php" class="btn btn-primary">Join Now</a>
                </div>
            <?php endif; ?>
        </div>
    </section>

    <!-- Features Section -->
    <section class="features">
        <div class="container">
            <div class="section-header">
                <h2>Why Choose Agriplex?</h2>
                <p>We're committed to connecting you directly with local farmers and quality products</p>
            </div>
            <div class="features-grid">
                <div class="feature-card">
                    <div class="feature-icon">
                        <i class="fas fa-truck"></i>
                    </div>
                    <h3>Fast Delivery</h3>
                    <p>Fresh products delivered to your door within 24 hours of ordering.</p>
                </div>
                <div class="feature-card">
                    <div class="feature-icon">
                        <i class="fas fa-leaf"></i>
                    </div>
                    <h3>100% Organic</h3>
                    <p>All our products are certified organic and free from harmful chemicals.</p>
                </div>
                <div class="feature-card">
                    <div class="feature-icon">
                        <i class="fas fa-hand-holding-usd"></i>
                    </div>
                    <h3>Fair Prices</h3>
                    <p>Buy directly from farmers and get the best prices without middlemen.</p>
                </div>
                <div class="feature-card">
                    <div class="feature-icon">
                        <i class="fas fa-seedling"></i>
                    </div>
                    <h3>Support Local</h3>
                    <p>Your purchase supports local farmers and sustainable agriculture.</p>
                </div>
            </div>
        </div>
    </section>

    <!-- Footer -->
    <footer>
        <div class="container">
            <div class="footer-content">
                <div class="footer-column">
                    <h3>Agriplex</h3>
                    <p>Connecting farmers directly with consumers for fresher, healthier food choices.</p>
                    <div class="social-links">
                        <a href="#"><i class="fab fa-facebook-f"></i></a>
                        <a href="#"><i class="fab fa-twitter"></i></a>
                        <a href="#"><i class="fab fa-instagram"></i></a>
                        <a href="#"><i class="fab fa-pinterest"></i></a>
                    </div>
                </div>
                <div class="footer-column">
                    <h3>Quick Links</h3>
                    <ul>
                        <li><a href="#">Home</a></li>
                        <li><a href="#popular-products">Products</a></li>
                        <li><a href="#">Farmers</a></li>
                        <li><a href="#">About Us</a></li>
                        <li><a href="#">Contact</a></li>
                    </ul>
                </div>
                <div class="footer-column">
                    <h3>Categories</h3>
                    <ul>
                        <li><a href="#">Fruits</a></li>
                        <li><a href="#">Vegetables</a></li>
                        <li><a href="#">Dairy</a></li>
                        <li><a href="#">Grains</a></li>
                        <li><a href="#">Meat & Poultry</a></li>
                    </ul>
                </div>
                <div class="footer-column">
                    <h3>Contact Us</h3>
                    <ul>
                        <li><i class="fas fa-map-marker-alt"></i> No 1 Railway Road, Kwekwe</li>
                        <li><i class="fas fa-phone"></i> +263 782 370 514</li>
                        <li><i class="fas fa-envelope"></i> honoriad17@gmail.com</li>
                    </ul>
                </div>
            </div>
            <div class="copyright">
                &copy; 2025 Agriplex. All rights reserved.
            </div>
        </div>
    </footer>

    <script>
        // Track product clicks
        function trackProductClick(productId) {
            fetch('track_click.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'product_id=' + productId + '&action=click'
            }).then(response => {
                // Redirect to product details page or customer dashboard
                <?php if (isset($_SESSION['user_id']) && $_SESSION['user_type'] == 'customer'): ?>
                    window.location.href = 'customer_dashboard.php#product-' + productId;
                <?php else: ?>
                    window.location.href = 'login.php';
                <?php endif; ?>
            });
        }

        // Like product
        function likeProduct(productId) {
            <?php if (isset($_SESSION['user_id'])): ?>
                fetch('track_click.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                    },
                    body: 'product_id=' + productId + '&action=like'
                }).then(response => response.json())
                  .then(data => {
                      if (data.success) {
                          location.reload();
                      } else {
                          alert('Error: ' + data.message);
                      }
                  });
            <?php else: ?>
                window.location.href = 'login.php';
            <?php endif; ?>
        }

        // Add to cart
        function addToCart(productId) {
            fetch('add_to_cart.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                },
                body: 'product_id=' + productId + '&quantity=1'
            }).then(response => response.json())
              .then(data => {
                  if (data.success) {
                      alert('Product added to cart!');
                  } else {
                      alert('Error: ' + data.message);
                  }
              });
        }

        // Simple script for active navigation
        document.addEventListener('DOMContentLoaded', function() {
            const navLinks = document.querySelectorAll('nav a');
            
            navLinks.forEach(link => {
                link.addEventListener('click', function() {
                    navLinks.forEach(l => l.classList.remove('active'));
                    this.classList.add('active');
                });
            });
        });
    </script>
</body>
</html>
<?php
session_start();
require_once 'config.php';

if (!isset($_SESSION['user_id']) || $_SESSION['user_type'] !== 'farmer') {
    header("Location: login.php");
    exit();
}

$farmer_id = $_SESSION['user_id'];

// Get farmer analytics summary
function getFarmerAnalyticsSummary($farmer_id) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT 
                COUNT(DISTINCT p.id) as total_products,
                COALESCE(SUM(s.total_amount), 0) as total_revenue,
                COUNT(DISTINCT s.id) as total_sales,
                COUNT(DISTINCT s.customer_id) as total_customers,
                COALESCE(AVG(pr.rating), 0) as avg_rating,
                COALESCE(SUM(p.views_count), 0) as total_views
            FROM products p
            LEFT JOIN sales s ON p.id = s.product_id AND s.status = 'completed'
            LEFT JOIN product_reviews pr ON p.id = pr.product_id
            WHERE p.farmer_id = ?
        ");
        $stmt->execute([$farmer_id]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Analytics summary error: " . $e->getMessage());
        return [];
    }
}

// Get top performing products
function getTopPerformingProducts($farmer_id, $limit = 10) {
    global $pdo;
    
    try {
        $stmt = $pdo->prepare("
            SELECT 
                p.name,
                p.category,
                p.price,
                COUNT(DISTINCT s.id) as sales_count,
                COALESCE(SUM(s.total_amount), 0) as revenue,
                COALESCE(AVG(pr.rating), 0) as rating,
                p.views_count,
                p.likes_count
            FROM products p
            LEFT JOIN sales s ON p.id = s.product_id AND s.status = 'completed'
            LEFT JOIN product_reviews pr ON p.id = pr.product_id
            WHERE p.farmer_id = ?
            GROUP BY p.id, p.name, p.category, p.price, p.views_count, p.likes_count
            ORDER BY revenue DESC
            LIMIT ?
        ");
        $stmt->execute([$farmer_id, $limit]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    } catch (PDOException $e) {
        error_log("Top products error: " . $e->getMessage());
        return [];
    }
}

// Fetch analytics summary
$analytics_summary = getFarmerAnalyticsSummary($farmer_id);

// Fetch top performing products
$top_products = getTopPerformingProducts($farmer_id, 10);

// Fetch sales analytics
$sales_analytics = [];
try {
    $stmt = $pdo->prepare("
        SELECT 
            p.name as product_name,
            p.category,
            COUNT(s.id) as total_sales,
            SUM(s.quantity) as total_quantity,
            SUM(s.total_amount) as total_revenue,
            AVG(pr.rating) as avg_rating
        FROM products p
        LEFT JOIN sales s ON p.id = s.product_id
        LEFT JOIN product_reviews pr ON p.id = pr.product_id
        WHERE p.farmer_id = ?
        GROUP BY p.id
        ORDER BY total_revenue DESC
    ");
    $stmt->execute([$farmer_id]);
    $sales_analytics = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    $error = "Error fetching analytics: " . $e->getMessage();
}

// Fetch monthly sales data
$monthly_sales = [];
try {
    $stmt = $pdo->prepare("
        SELECT 
            DATE_FORMAT(sale_date, '%Y-%m') as month,
            SUM(total_amount) as monthly_revenue,
            COUNT(*) as monthly_orders
        FROM sales 
        WHERE farmer_id = ? 
        GROUP BY DATE_FORMAT(sale_date, '%Y-%m')
        ORDER BY month DESC
        LIMIT 6
    ");
    $stmt->execute([$farmer_id]);
    $monthly_sales = $stmt->fetchAll(PDO::FETCH_ASSOC);
} catch (PDOException $e) {
    // Ignore monthly sales error
}
?>

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Analytics - Agriplex</title>
    <link rel="stylesheet" href="index.css">
    <link rel="stylesheet" href="auth.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .analytics-container {
            max-width: 1200px;
            margin: 0 auto;
            padding: 30px 20px;
        }

        .analytics-header {
            margin-bottom: 30px;
        }

        .analytics-header h1 {
            color: var(--green);
            margin-bottom: 10px;
        }

        .stats-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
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

        .stat-card.revenue i { color: var(--green); }
        .stat-card.orders i { color: var(--cyan); }
        .stat-card.products i { color: var(--yellow-dark); }
        .stat-card.rating i { color: #FF6B6B; }
        .stat-card.customers i { color: var(--cyan); }
        .stat-card.views i { color: var(--purple); }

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
            margin-bottom: 25px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }

        .section-header h2 {
            color: var(--green);
            font-size: 24px;
        }

        .analytics-table {
            width: 100%;
            border-collapse: collapse;
        }

        .analytics-table th,
        .analytics-table td {
            padding: 12px 15px;
            text-align: left;
            border-bottom: 1px solid #e0e0e0;
        }

        .analytics-table th {
            background-color: #f8f9fa;
            font-weight: 600;
            color: var(--dark-gray);
        }

        .rating-stars {
            color: var(--yellow-dark);
        }

        .performance-badge {
            padding: 4px 8px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 600;
        }

        .performance-high {
            background-color: rgba(76, 175, 80, 0.1);
            color: var(--green-dark);
        }

        .performance-medium {
            background-color: rgba(255, 193, 7, 0.1);
            color: #FF8F00;
        }

        .performance-low {
            background-color: rgba(244, 67, 54, 0.1);
            color: #d32f2f;
        }

        .monthly-sales-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 15px;
            margin-bottom: 20px;
        }

        .monthly-sales-card {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            text-align: center;
            border-left: 4px solid var(--green);
        }

        .monthly-sales-card h4 {
            margin-bottom: 10px;
            color: var(--dark-gray);
            font-size: 14px;
        }

        .monthly-revenue {
            font-size: 24px;
            font-weight: bold;
            color: var(--green);
        }

        .monthly-orders {
            font-size: 14px;
            color: #666;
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

        .chart-container {
            background: var(--white);
            padding: 20px;
            border-radius: 8px;
            margin-bottom: 20px;
        }

        .top-products-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(300px, 1fr));
            gap: 20px;
        }

        .top-product-card {
            background: #f8f9fa;
            padding: 20px;
            border-radius: 8px;
            border-left: 4px solid var(--cyan);
        }

        .top-product-header {
            display: flex;
            justify-content: space-between;
            align-items: start;
            margin-bottom: 15px;
        }

        .top-product-name {
            font-weight: bold;
            color: var(--dark-gray);
            margin-bottom: 5px;
        }

        .top-product-category {
            font-size: 12px;
            color: #666;
            background: #e9ecef;
            padding: 2px 8px;
            border-radius: 12px;
        }

        .top-product-stats {
            display: grid;
            grid-template-columns: repeat(2, 1fr);
            gap: 10px;
            margin-top: 15px;
        }

        .top-product-stat {
            text-align: center;
        }

        .top-product-stat-value {
            font-size: 18px;
            font-weight: bold;
            color: var(--green);
        }

        .top-product-stat-label {
            font-size: 12px;
            color: #666;
        }
    </style>
</head>
<body>
    <div class="analytics-container">
        <div class="analytics-header">
            <h1>Farm Analytics Dashboard</h1>
            <p>Track your sales performance and customer insights</p>
        </div>

        <?php if (isset($error)): ?>
            <div class="alert alert-error">
                <?php echo htmlspecialchars($error); ?>
            </div>
        <?php endif; ?>

        <!-- Summary Statistics -->
        <div class="stats-grid">
            <div class="stat-card revenue">
                <i class="fas fa-dollar-sign"></i>
                <div class="stat-number">$<?php echo number_format($analytics_summary['total_revenue'] ?? 0, 2); ?></div>
                <div class="stat-label">Total Revenue</div>
            </div>
            <div class="stat-card orders">
                <i class="fas fa-shopping-cart"></i>
                <div class="stat-number"><?php echo $analytics_summary['total_sales'] ?? 0; ?></div>
                <div class="stat-label">Total Sales</div>
            </div>
            <div class="stat-card products">
                <i class="fas fa-seedling"></i>
                <div class="stat-number"><?php echo $analytics_summary['total_products'] ?? 0; ?></div>
                <div class="stat-label">Active Products</div>
            </div>
            <div class="stat-card customers">
                <i class="fas fa-users"></i>
                <div class="stat-number"><?php echo $analytics_summary['total_customers'] ?? 0; ?></div>
                <div class="stat-label">Total Customers</div>
            </div>
            <div class="stat-card rating">
                <i class="fas fa-star"></i>
                <div class="stat-number"><?php echo number_format($analytics_summary['avg_rating'] ?? 0, 1); ?></div>
                <div class="stat-label">Average Rating</div>
            </div>
            <div class="stat-card views">
                <i class="fas fa-eye"></i>
                <div class="stat-number"><?php echo $analytics_summary['total_views'] ?? 0; ?></div>
                <div class="stat-label">Product Views</div>
            </div>
        </div>

        <!-- Top Performing Products -->
        <section class="section">
            <div class="section-header">
                <h2>Top Performing Products</h2>
            </div>

            <?php if (empty($top_products)): ?>
                <div class="empty-state">
                    <i class="fas fa-chart-line"></i>
                    <h3>No Sales Data Yet</h3>
                    <p>Your top performing products will appear here once you make sales</p>
                </div>
            <?php else: ?>
                <div class="top-products-grid">
                    <?php foreach ($top_products as $product): ?>
                        <div class="top-product-card">
                            <div class="top-product-header">
                                <div>
                                    <div class="top-product-name"><?php echo htmlspecialchars($product['name']); ?></div>
                                    <span class="top-product-category"><?php echo ucfirst($product['category']); ?></span>
                                </div>
                                <div class="product-price">$<?php echo htmlspecialchars($product['price']); ?></div>
                            </div>
                            
                            <div class="top-product-stats">
                                <div class="top-product-stat">
                                    <div class="top-product-stat-value">$<?php echo number_format($product['revenue'], 2); ?></div>
                                    <div class="top-product-stat-label">Revenue</div>
                                </div>
                                <div class="top-product-stat">
                                    <div class="top-product-stat-value"><?php echo $product['sales_count']; ?></div>
                                    <div class="top-product-stat-label">Sales</div>
                                </div>
                                <div class="top-product-stat">
                                    <div class="top-product-stat-value"><?php echo number_format($product['rating'], 1); ?></div>
                                    <div class="top-product-stat-label">Rating</div>
                                </div>
                                <div class="top-product-stat">
                                    <div class="top-product-stat-value"><?php echo $product['views_count']; ?></div>
                                    <div class="top-product-stat-label">Views</div>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <!-- Monthly Sales Trend -->
        <section class="section">
            <div class="section-header">
                <h2>Monthly Sales Trend</h2>
            </div>

            <?php if (empty($monthly_sales)): ?>
                <div class="empty-state">
                    <i class="fas fa-calendar"></i>
                    <h3>No Monthly Data</h3>
                    <p>Monthly sales data will appear here once you have sales across different months</p>
                </div>
            <?php else: ?>
                <div class="monthly-sales-grid">
                    <?php foreach ($monthly_sales as $monthly): ?>
                        <div class="monthly-sales-card">
                            <h4><?php echo date('F Y', strtotime($monthly['month'] . '-01')); ?></h4>
                            <div class="monthly-revenue">$<?php echo number_format($monthly['monthly_revenue'], 2); ?></div>
                            <div class="monthly-orders"><?php echo $monthly['monthly_orders']; ?> orders</div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </section>

        <!-- Detailed Sales Analytics -->
        <section class="section">
            <div class="section-header">
                <h2>Product Performance Details</h2>
            </div>

            <?php if (empty($sales_analytics)): ?>
                <div class="empty-state">
                    <i class="fas fa-table"></i>
                    <h3>No Analytics Data</h3>
                    <p>Detailed analytics will appear here once you have sales data</p>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="analytics-table">
                        <thead>
                            <tr>
                                <th>Product Name</th>
                                <th>Category</th>
                                <th>Sales Count</th>
                                <th>Quantity Sold</th>
                                <th>Revenue</th>
                                <th>Avg Rating</th>
                                <th>Performance</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($sales_analytics as $product): ?>
                                <tr>
                                    <td><?php echo htmlspecialchars($product['product_name']); ?></td>
                                    <td><?php echo ucfirst($product['category']); ?></td>
                                    <td><?php echo $product['total_sales']; ?></td>
                                    <td><?php echo $product['total_quantity']; ?></td>
                                    <td>$<?php echo number_format($product['total_revenue'], 2); ?></td>
                                    <td>
                                        <?php if ($product['avg_rating']): ?>
                                            <span class="rating-stars">
                                                <?php echo str_repeat('★', round($product['avg_rating'])); ?>
                                                (<?php echo number_format($product['avg_rating'], 1); ?>)
                                            </span>
                                        <?php else: ?>
                                            <span style="color: #999;">No ratings</span>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <?php
                                        $revenue = $product['total_revenue'] ?? 0;
                                        if ($revenue > 1000) {
                                            $performance_class = 'performance-high';
                                            $performance_text = 'High';
                                        } elseif ($revenue > 500) {
                                            $performance_class = 'performance-medium';
                                            $performance_text = 'Medium';
                                        } else {
                                            $performance_class = 'performance-low';
                                            $performance_text = 'Low';
                                        }
                                        ?>
                                        <span class="performance-badge <?php echo $performance_class; ?>">
                                            <?php echo $performance_text; ?>
                                        </span>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </section>
    </div>

    <script>
        // Add any JavaScript for charts or interactive elements here
        document.addEventListener('DOMContentLoaded', function() {
            // Could add Chart.js integration here for visual charts
            console.log('Analytics dashboard loaded');
        });
    </script>
</body>
</html>
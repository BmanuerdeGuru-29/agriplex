<?php
// ... existing functions ...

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
?>
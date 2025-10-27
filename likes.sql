-- Add these to your existing Agriplex database

-- Add views_count and likes_count to products table
ALTER TABLE products 
ADD COLUMN views_count INT DEFAULT 0,
ADD COLUMN likes_count INT DEFAULT 0,
ADD COLUMN clicks_count INT DEFAULT 0;

-- Create product_views table to track individual views
CREATE TABLE IF NOT EXISTS product_views (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    user_id INT,
    ip_address VARCHAR(45),
    viewed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

-- Create product_likes table
CREATE TABLE IF NOT EXISTS product_likes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    user_id INT NOT NULL,
    liked_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_like (product_id, user_id)
);

-- Insert some sample data with popularity metrics
UPDATE products SET 
    views_count = FLOOR(RAND() * 1000) + 100,
    likes_count = FLOOR(RAND() * 100) + 10,
    clicks_count = FLOOR(RAND() * 500) + 50;
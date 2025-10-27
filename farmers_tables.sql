-- Add these additional tables to your Agriplex database

-- Sales records table
CREATE TABLE IF NOT EXISTS sales (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    farmer_id INT NOT NULL,
    customer_id INT NOT NULL,
    quantity INT NOT NULL,
    unit_price DECIMAL(10,2) NOT NULL,
    total_amount DECIMAL(10,2) NOT NULL,
    sale_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    delivery_type ENUM('pickup', 'delivery') NOT NULL,
    status ENUM('pending', 'completed', 'cancelled') DEFAULT 'pending',
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (farmer_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (customer_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Product reviews and ratings
CREATE TABLE IF NOT EXISTS product_reviews (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    customer_id INT NOT NULL,
    rating INT NOT NULL CHECK (rating >= 1 AND rating <= 5),
    review_text TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (customer_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Farmer analytics table
CREATE TABLE IF NOT EXISTS farmer_analytics (
    id INT AUTO_INCREMENT PRIMARY KEY,
    farmer_id INT NOT NULL,
    product_id INT NOT NULL,
    views_count INT DEFAULT 0,
    inquiries_count INT DEFAULT 0,
    sales_count INT DEFAULT 0,
    month_year DATE NOT NULL,
    FOREIGN KEY (farmer_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
);

-- Insert sample farmer community posts
INSERT INTO blog_posts (user_id, title, content) VALUES
(1, 'Best Practices for Organic Farming', 'Sharing some insights about maintaining soil health and natural pest control methods that have worked well on my farm...'),
(2, 'Seasonal Crop Rotation Tips', 'Here is my crop rotation schedule that has helped maintain soil fertility and reduce pest problems...');

-- Insert sample messages
INSERT INTO messages (sender_id, receiver_id, product_id, message) VALUES
(3, 1, 1, 'Hi! I am interested in your organic apples. Can you tell me more about the farming methods used?'),
(4, 2, 3, 'Hello! I would like to order 2kg of your goat cheese. Do you offer delivery?');
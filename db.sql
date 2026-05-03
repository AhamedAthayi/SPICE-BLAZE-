-- ============================================
-- SPICE BLAZE CASSAVA CRISPS - DATABASE SCHEMA
-- ============================================

CREATE DATABASE IF NOT EXISTS spiceblaze_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE spiceblaze_db;

-- Users Table (Admin + Customers)
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) UNIQUE NOT NULL,
    phone VARCHAR(20),
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('admin','customer') DEFAULT 'customer',
    avatar VARCHAR(255) DEFAULT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Products Table
CREATE TABLE products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    description TEXT,
    price DECIMAL(10,2) NOT NULL,
    weight VARCHAR(50),
    image_url VARCHAR(255),
    stock_qty INT DEFAULT 100,
    is_active TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- Orders Table
CREATE TABLE orders (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id VARCHAR(20) UNIQUE NOT NULL,
    user_id INT NULL,
    customer_name VARCHAR(100) NOT NULL,
    customer_email VARCHAR(150),
    customer_phone VARCHAR(20) NOT NULL,
    customer_address TEXT,
    subtotal DECIMAL(10,2) NOT NULL,
    delivery_fee DECIMAL(10,2) DEFAULT 0.00,
    total DECIMAL(10,2) NOT NULL,
    status ENUM('pending','confirmed','packed','shipped','delivered','cancelled') DEFAULT 'pending',
    payment_method VARCHAR(50) DEFAULT 'Cash on Delivery',
    notes TEXT,
    whatsapp_sent TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
);

-- Order Items Table
CREATE TABLE order_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    order_id VARCHAR(20) NOT NULL,
    product_id INT NOT NULL,
    product_name VARCHAR(150) NOT NULL,
    quantity INT NOT NULL,
    unit_price DECIMAL(10,2) NOT NULL,
    packed_qty INT DEFAULT 0,
    line_total DECIMAL(10,2) NOT NULL,
    FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
);

-- Reviews Table
CREATE TABLE reviews (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    order_id VARCHAR(20) NULL,
    customer_name VARCHAR(100) NOT NULL,
    customer_email VARCHAR(150),
    rating INT NOT NULL CHECK (rating BETWEEN 1 AND 5),
    title VARCHAR(200),
    review_text TEXT NOT NULL,
    is_approved TINYINT(1) DEFAULT 0,
    is_visible TINYINT(1) DEFAULT 1,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (order_id) REFERENCES orders(order_id) ON DELETE SET NULL
);

-- Sessions Table
CREATE TABLE sessions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    token VARCHAR(255) UNIQUE NOT NULL,
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- ============================================
-- SEED DATA
-- ============================================

-- Default Admin User (password: Admin@123)
INSERT INTO users (name, email, phone, password_hash, role) VALUES
('Admin Spice Blaze', 'admin@spiceblaze.com', '+94771234567',
 '$2y$12$ExampleHashForAdmin123456789012345678901234567890123456', 'admin');

-- Sample Products
INSERT INTO products (name, description, price, weight, image_url, stock_qty) VALUES
('Original Cassava Crisps', 'Classic lightly salted cassava chips, crispy and golden.', 350.00, '100g', 'assets/product1.jpg', 200),
('Spicy Chilli Cassava Crisps', 'Fire-roasted chilli flavour with a bold kick.', 380.00, '100g', 'assets/product2.jpg', 150),
('BBQ Cassava Crisps', 'Smoky BBQ flavour, slow-baked to perfection.', 380.00, '100g', 'assets/product3.jpg', 120),
('Cheese & Herb Cassava Crisps', 'Creamy cheese with garden herbs blend.', 400.00, '100g', 'assets/product4.jpg', 100),
('Party Pack - Original', 'Family-size bag of original cassava crisps.', 750.00, '250g', 'assets/product5.jpg', 80),
('Party Pack - Mixed Flavours', 'Mix of all 4 flavours in one big bag.', 850.00, '250g', 'assets/product6.jpg', 60);

-- Sample Reviews (approved)
INSERT INTO reviews (customer_name, customer_email, rating, title, review_text, is_approved) VALUES
('Nimal Perera', 'nimal@email.com', 5, 'Absolutely Addictive!', 'These cassava crisps are the best snack I have ever had. The spicy chilli flavour is incredible!', 1),
('Sanduni Silva', 'sanduni@email.com', 5, 'Perfect Snack', 'Crunchy, flavourful and fresh. Loved the cheese & herb variant. Will definitely order again!', 1),
('Kasun Fernando', 'kasun@email.com', 4, 'Great Quality', 'Very good product. Fast delivery and excellent packaging. The BBQ flavour is my favourite.', 1),
('Dilani Jayawardena', 'dilani@email.com', 5, 'Love It!', 'Ordered the party pack for a family gathering and everyone loved it. Great value for money.', 1);

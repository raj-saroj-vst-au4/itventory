-- IT Asset Management Database Schema

-- CREATE DATABASE itventory;
-- USE itventory;

-- Admin table
CREATE TABLE admins (
    id INT PRIMARY KEY AUTO_INCREMENT,
    username VARCHAR(50) UNIQUE NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    password VARCHAR(255) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Users table
CREATE TABLE users (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100) UNIQUE NOT NULL,
    user_type ENUM('faculty', 'phd_student', 'staff', 'mba_student', 'ra') NOT NULL,
    status ENUM('active', 'disabled') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- Vendors table
CREATE TABLE vendors (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(100),
    vendor_id VARCHAR(50) UNIQUE NOT NULL,
    status ENUM('active', 'disabled') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
);

-- IT Assets table
CREATE TABLE it_assets (
    id INT PRIMARY KEY AUTO_INCREMENT,
    name VARCHAR(200) NOT NULL,
    brand VARCHAR(100),
    description TEXT,
    vendor_id INT,
    warranty_end_date DATE,
    price DECIMAL(10,2),
    procurement_date DATE,
    invoice_num VARCHAR(100),
    fund_type ENUM('Department DDF', 'Personal DDF', 'Personal RDF', 'Project Fund'),
    serial_num VARCHAR(100),
    quantity INT DEFAULT 1,
    purchase_order_num VARCHAR(100),
    asset_type ENUM('hardware_asset', 'hardware_consumable', 'software_onetime', 'software_subscription'),
    barcode VARCHAR(255) UNIQUE,
    pdf_document VARCHAR(500),
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (vendor_id) REFERENCES vendors(id)
);

-- Individual asset items (for assets with quantity > 1)
CREATE TABLE asset_items (
    id INT PRIMARY KEY AUTO_INCREMENT,
    asset_id INT NOT NULL,
    serial_num VARCHAR(100) UNIQUE NOT NULL,
    barcode VARCHAR(255) UNIQUE,
    status ENUM('available', 'assigned', 'repair', 'disposed') DEFAULT 'available',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (asset_id) REFERENCES it_assets(id) ON DELETE CASCADE
);

-- Asset assignments table
CREATE TABLE asset_assignments (
    id INT PRIMARY KEY AUTO_INCREMENT,
    asset_item_id INT,
    user_id INT,
    assigned_to_place VARCHAR(200),
    assignment_date DATE NOT NULL,
    return_date DATE NULL,
    status ENUM('active', 'returned') DEFAULT 'active',
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (asset_item_id) REFERENCES asset_items(id),
    FOREIGN KEY (user_id) REFERENCES users(id)
);

-- Repairs table
CREATE TABLE repairs (
    id INT PRIMARY KEY AUTO_INCREMENT,
    asset_item_id INT NOT NULL,
    repair_date DATE NOT NULL,
    issue TEXT NOT NULL,
    vendor_id INT,
    warranty_covered BOOLEAN DEFAULT FALSE,
    repair_cost DECIMAL(10,2),
    status ENUM('pending', 'in_progress', 'completed', 'cancelled') DEFAULT 'pending',
    notes TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (asset_item_id) REFERENCES asset_items(id),
    FOREIGN KEY (vendor_id) REFERENCES vendors(id)
);

-- Activity logs table
CREATE TABLE activity_logs (
    id INT PRIMARY KEY AUTO_INCREMENT,
    admin_id INT NOT NULL,
    action VARCHAR(100) NOT NULL,
    table_name VARCHAR(50),
    record_id INT,
    old_values JSON,
    new_values JSON,
    ip_address VARCHAR(45),
    user_agent TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (admin_id) REFERENCES admins(id)
);

-- Insert default admin (password: admin123)
insert into admins (username, email, password) values ('r4id', 'raj.saroj@som.iit
b.ac.in', '$2y$10$nSvqj4Y3aepi7kCw9tunqA8sPwFMaBQPfpBmHT3XD0AjBYJ0Lu');

insert into admins (username, email, password) values ('sysad', 'sysad@som.iit
b.ac.in', '$2y$10$0Hl/hBXAwKUKs4ZecW54rejHzYqIFVJo/ab0RvLnYC6TdaHHa');

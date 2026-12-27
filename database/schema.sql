CREATE DATABASE IF NOT EXISTS budget_pilot_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE budget_pilot_db;

-- Fresh installation. Parent tables precede their dependents throughout.
-- Households
CREATE TABLE IF NOT EXISTS households (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    created_by_user_id INT,
    join_code VARCHAR(12) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_households_join_code (join_code)
) ENGINE=InnoDB;

-- Product Categories
CREATE TABLE IF NOT EXISTS product_categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    parent_id INT NULL,
    name VARCHAR(150) NOT NULL,
    description TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (parent_id) REFERENCES product_categories(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Users
CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    household_id INT,
    role ENUM('customer', 'supplier', 'admin') DEFAULT 'customer',
    household_role ENUM('head', 'member') NULL DEFAULT NULL,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(150) NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    phone_number VARCHAR(20),
    nic VARCHAR(20),
    age TINYINT UNSIGNED NULL,
    gender ENUM('male', 'female', 'other', 'prefer_not_to_say'),
    account_status ENUM('active', 'locked', 'suspended', 'pending') DEFAULT 'active',
    email_verification_pending TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    last_login_at TIMESTAMP NULL,
    FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE SET NULL,
    UNIQUE KEY unique_email (email)
) ENGINE=InnoDB;

-- Household requests. The head invites by email; the person joins with the code.
CREATE TABLE IF NOT EXISTS household_invites (
    id INT AUTO_INCREMENT PRIMARY KEY,
    household_id INT NOT NULL,
    invited_user_id INT NOT NULL,
    invited_by_user_id INT NOT NULL,
    join_code VARCHAR(12) NOT NULL,
    status ENUM('pending', 'accepted', 'cancelled') NOT NULL DEFAULT 'pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_invites_user_status (invited_user_id, status),
    INDEX idx_invites_household_status (household_id, status),
    FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE CASCADE,
    FOREIGN KEY (invited_user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (invited_by_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Transaction Categories
CREATE TABLE IF NOT EXISTS transaction_categories (
    id INT AUTO_INCREMENT PRIMARY KEY,
    household_id INT NULL,
    name VARCHAR(100) NOT NULL,
    type ENUM('income', 'expense') NOT NULL,
    icon VARCHAR(50),
    is_active BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Suggest Plan: the share of spending for each category (Budgets page).
CREATE TABLE IF NOT EXISTS budget_plan_percentages (
    plan VARCHAR(10) NOT NULL COMMENT 'ncpi = all Sri Lanka, ccpi = Colombo',
    category_id INT NOT NULL,
    percent DECIMAL(5, 2) NOT NULL,
    PRIMARY KEY (plan, category_id),
    FOREIGN KEY (category_id) REFERENCES transaction_categories(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Loans
CREATE TABLE IF NOT EXISTS loans (
    id INT AUTO_INCREMENT PRIMARY KEY,
    household_id INT NOT NULL,
    loan_name VARCHAR(150) NOT NULL,
    principal_amount DECIMAL(12, 2) NOT NULL,
    interest_rate DECIMAL(5, 2) NOT NULL COMMENT 'Annual percentage; monthly input multiplied by 12',
    duration_months INT NOT NULL,
    remaining_balance DECIMAL(12, 2) NOT NULL,
    start_date DATE NOT NULL,
    status ENUM('active', 'paid_off') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Loan payments belong to the loan across monthly budget periods.
CREATE TABLE IF NOT EXISTS loan_payments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    loan_id INT NOT NULL,
    user_id INT NOT NULL,
    amount_paid DECIMAL(12, 2) NOT NULL,
    principal_portion DECIMAL(12, 2) NOT NULL,
    interest_portion DECIMAL(12, 2) NOT NULL,
    penalty_paid DECIMAL(12, 2) NOT NULL DEFAULT 0,
    paid_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    note VARCHAR(255) NULL,
    INDEX idx_loan_payments (loan_id, id),
    INDEX idx_loan_payment_user (user_id),
    CONSTRAINT fk_payment_loan FOREIGN KEY (loan_id) REFERENCES loans(id) ON DELETE RESTRICT,
    CONSTRAINT fk_payment_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- Products
CREATE TABLE IF NOT EXISTS products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    supplier_id INT NOT NULL,
    sku VARCHAR(100) NULL,
    category_id INT NOT NULL,
    name VARCHAR(255) NOT NULL,
    brand VARCHAR(150) NULL,
    category VARCHAR(100) NULL,
    product_group VARCHAR(150) NULL,
    price DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    size VARCHAR(50) NULL DEFAULT '1 unit',
    unit_price DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    description TEXT,
    ingredients TEXT,
    nutritional_value TEXT,
    document_url VARCHAR(255),
    status ENUM('Active', 'Inactive', 'Discontinued', 'Coming Soon') DEFAULT 'Active',
    admin_verification ENUM('Pending', 'Approved', 'Rejected') DEFAULT 'Pending',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (supplier_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES product_categories(id) ON DELETE RESTRICT
) ENGINE=InnoDB;

-- User Profiles
CREATE TABLE IF NOT EXISTS user_profiles (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNIQUE NOT NULL,
    profile_picture_url VARCHAR(255),
    address TEXT,
    preferred_language VARCHAR(50) DEFAULT 'English',
    monthly_income DECIMAL(10, 2) DEFAULT 0.00,
    preferred_currency VARCHAR(10) DEFAULT 'LKR',
    budget_preferences TEXT,
    financial_goals TEXT,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Brands & Companies
CREATE TABLE IF NOT EXISTS brands_companies (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNIQUE NOT NULL,
    company_name VARCHAR(150) NOT NULL,
    logo_url VARCHAR(255),
    business_information TEXT,
    verification_status ENUM('pending', 'approved', 'rejected') DEFAULT 'pending',
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Login History
CREATE TABLE IF NOT EXISTS login_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    device_info VARCHAR(255),
    login_status ENUM('success', 'failed', 'locked_out') NOT NULL,
    attempted_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS email_otps (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    email VARCHAR(150) NOT NULL,
    purpose ENUM('verify_email', 'password_reset') NOT NULL,
    otp_code VARCHAR(6) NOT NULL,
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    max_attempts TINYINT UNSIGNED NOT NULL DEFAULT 5,
    expires_at DATETIME NOT NULL,
    consumed_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_otp_lookup (email, purpose, consumed_at, expires_at),
    INDEX idx_otp_issue (user_id, purpose, id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Password Resets
CREATE TABLE IF NOT EXISTS password_resets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    ip_address VARCHAR(45),
    expires_at DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_reset_user (user_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- User Preferences
CREATE TABLE IF NOT EXISTS user_preferences (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    preference_type ENUM('favorite_brand', 'dietary_habit', 'category_interest') NOT NULL,
    preference_value VARCHAR(100) NOT NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Notification Preferences
CREATE TABLE IF NOT EXISTS notification_preferences (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT UNIQUE NOT NULL,
    budget_alerts BOOLEAN DEFAULT TRUE,
    promotions BOOLEAN DEFAULT TRUE,
    family_updates BOOLEAN DEFAULT TRUE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Budgets
CREATE TABLE IF NOT EXISTS budgets (
    id INT AUTO_INCREMENT PRIMARY KEY,
    household_id INT NULL,
    user_id INT NULL,
    category_id INT NOT NULL,
    category VARCHAR(100) NULL,
    custom_name VARCHAR(150) NULL DEFAULT NULL,
    amount DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    budget_month DATE NOT NULL,
    due_date DATE NULL,
    penalty_rate DECIMAL(5, 2) DEFAULT 0.00,
    duration_months INT NULL DEFAULT NULL,
    penalty_applied TINYINT(1) DEFAULT 0,
    penalty_amount DECIMAL(10, 2) NULL,
    loan_id INT NULL,
    is_paid TINYINT(1) DEFAULT 0,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_household (household_id),
    INDEX idx_user (user_id),
    INDEX idx_household_category_month (household_id, category_id, budget_month),
    UNIQUE KEY uq_budget_loan_month (loan_id, budget_month),
    CONSTRAINT fk_budget_loan FOREIGN KEY (loan_id) REFERENCES loans(id),
    FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES transaction_categories(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Savings Goals
CREATE TABLE IF NOT EXISTS savings_goals (
    id INT AUTO_INCREMENT PRIMARY KEY,
    household_id INT NOT NULL,
    name VARCHAR(150) NOT NULL,
    target_amount DECIMAL(10, 2) NOT NULL,
    current_amount DECIMAL(10, 2) DEFAULT 0.00,
    target_date DATE,
    status ENUM('active', 'achieved', 'abandoned') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Transactions
CREATE TABLE IF NOT EXISTS transactions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    household_id INT NOT NULL,
    user_id INT NOT NULL,
    category_id INT NOT NULL,
    custom_name VARCHAR(150) NULL DEFAULT NULL,
    type ENUM('income', 'expense') NOT NULL,
    amount DECIMAL(10, 2) NOT NULL,
    transaction_date DATE NOT NULL,
    description VARCHAR(255),
    notes TEXT,
    location VARCHAR(255),
    receipt_image_url VARCHAR(255),
    is_cash_spending BOOLEAN DEFAULT FALSE,
    loan_id INT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (category_id) REFERENCES transaction_categories(id) ON DELETE RESTRICT,
    FOREIGN KEY (loan_id) REFERENCES loans(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Shopping Lists
CREATE TABLE IF NOT EXISTS shopping_lists (
    id INT AUTO_INCREMENT PRIMARY KEY,
    household_id INT NOT NULL,
    created_by_user_id INT NOT NULL,
    name VARCHAR(150) NOT NULL,
    target_date DATE,
    status ENUM('active', 'completed', 'archived') DEFAULT 'active',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE CASCADE,
    FOREIGN KEY (created_by_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Private grants. A list has no recipients until its owner selects them.
CREATE TABLE IF NOT EXISTS shopping_list_shares (
    list_id INT NOT NULL,
    shared_with_user_id INT NOT NULL,
    shared_by_user_id INT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (list_id, shared_with_user_id),
    INDEX idx_shared_lists (shared_with_user_id, list_id),
    FOREIGN KEY (list_id) REFERENCES shopping_lists(id) ON DELETE CASCADE,
    FOREIGN KEY (shared_with_user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (shared_by_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Promotions
CREATE TABLE IF NOT EXISTS promotions (
    id INT AUTO_INCREMENT PRIMARY KEY,
    supplier_id INT NOT NULL,
    title VARCHAR(150) NOT NULL,
    description TEXT,
    promo_code VARCHAR(50) NULL DEFAULT NULL UNIQUE COMMENT 'Optional identifier; offers apply automatically',
    discount_type ENUM('percentage', 'fixed_amount', 'buy_x_get_y') NOT NULL,
    discount_value DECIMAL(10, 2),
    buy_quantity INT DEFAULT 0,
    get_quantity INT DEFAULT 0,
    start_date DATETIME NOT NULL,
    end_date DATETIME NOT NULL,
    is_active BOOLEAN DEFAULT TRUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (supplier_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Notifications
CREATE TABLE IF NOT EXISTS notifications (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    title VARCHAR(150) NOT NULL,
    message TEXT NOT NULL,
    type ENUM('budget_alert', 'promotion', 'family_invite', 'system') NOT NULL,
    is_read BOOLEAN DEFAULT FALSE,
    reference_key VARCHAR(120) NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY uq_notifications_user_reference (user_id, reference_key),
    INDEX idx_notifications_user_read_created (user_id, is_read, created_at),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Error Logs
CREATE TABLE IF NOT EXISTS error_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    error_type ENUM('database', 'auth', 'transaction', 'system') NOT NULL,
    error_message TEXT NOT NULL,
    stack_trace TEXT,
    occurred_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Search Analytics
CREATE TABLE IF NOT EXISTS search_analytics (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    search_keyword VARCHAR(150) NOT NULL,
    results_found INT DEFAULT 0,
    searched_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Product Variants
CREATE TABLE IF NOT EXISTS product_variants (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    variant_name VARCHAR(100) NOT NULL,
    sku VARCHAR(100) UNIQUE NOT NULL,
    price DECIMAL(10, 2) NOT NULL,
    is_hidden BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Product Tags
CREATE TABLE IF NOT EXISTS product_tags (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    tag_name VARCHAR(50) NOT NULL,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Product Alternatives
CREATE TABLE IF NOT EXISTS product_alternatives (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    alternative_product_id INT NOT NULL,
    reason VARCHAR(100),
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (alternative_product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Shopping List Items
CREATE TABLE IF NOT EXISTS shopping_list_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    shopping_list_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity INT DEFAULT 1,
    added_price DECIMAL(10, 2) NOT NULL,
    is_checked BOOLEAN DEFAULT FALSE,
    added_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (shopping_list_id) REFERENCES shopping_lists(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    UNIQUE KEY unique_product_per_list (shopping_list_id, product_id)
) ENGINE=InnoDB;

-- Product Reviews
CREATE TABLE IF NOT EXISTS product_reviews (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    user_id INT NOT NULL,
    rating INT NOT NULL CHECK (rating >= 1 AND rating <= 5),
    review_text TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    UNIQUE KEY unique_user_review (product_id, user_id)
) ENGINE=InnoDB;

-- User Favorites
CREATE TABLE IF NOT EXISTS user_favorites (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    product_id INT NOT NULL,
    added_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    UNIQUE KEY unique_favorite (user_id, product_id)
) ENGINE=InnoDB;

-- Product Analytics Log
CREATE TABLE IF NOT EXISTS product_analytics_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    product_id INT NOT NULL,
    user_id INT NULL,
    action_type ENUM('view', 'add_to_cart', 'remove_from_cart', 'search_click') NOT NULL,
    action_timestamp TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Page Views Log
CREATE TABLE IF NOT EXISTS page_views_log (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NULL,
    product_id INT NULL,
    page_url VARCHAR(255) NOT NULL,
    viewed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE SET NULL,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Promotion Products
CREATE TABLE IF NOT EXISTS promotion_products (
    id INT AUTO_INCREMENT PRIMARY KEY,
    promotion_id INT NOT NULL,
    product_id INT NOT NULL,
    FOREIGN KEY (promotion_id) REFERENCES promotions(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    UNIQUE KEY unique_promo_product (promotion_id, product_id)
) ENGINE=InnoDB;

-- Product Images
CREATE TABLE IF NOT EXISTS product_images (
    id INT AUTO_INCREMENT PRIMARY KEY,
    variant_id INT NOT NULL,
    image_url VARCHAR(255) NOT NULL,
    image_type ENUM('Front', 'Back', 'Side', 'Other') DEFAULT 'Front',
    FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Notices
CREATE TABLE IF NOT EXISTS notices (
    id INT AUTO_INCREMENT PRIMARY KEY,
    title VARCHAR(150) NOT NULL,
    message TEXT NOT NULL,
    audience ENUM('customer', 'supplier', 'all') NOT NULL DEFAULT 'all',
    status ENUM('active', 'inactive') NOT NULL DEFAULT 'active',
    expires_at DATETIME NULL,
    created_by INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_notices_admin FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Security Tables
CREATE TABLE IF NOT EXISTS security_login_attempts (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(150) NOT NULL,
    role VARCHAR(20) NOT NULL,
    user_id INT NULL,
    ip_address VARCHAR(45) NOT NULL,
    user_agent VARCHAR(255) NOT NULL DEFAULT '',
    successful TINYINT(1) NOT NULL DEFAULT 0,
    attempted_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_attempted (attempted_at),
    INDEX idx_email_ip (email, ip_address, attempted_at),
    INDEX idx_security_email_role_time (email, role, attempted_at, successful)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS security_resolutions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(150) NOT NULL,
    role VARCHAR(20) NOT NULL,
    ip_address VARCHAR(45) NOT NULL,
    resolved_by INT NOT NULL,
    resolved_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_resolution (email, role, ip_address, resolved_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS security_sessions (
    token_hash CHAR(64) PRIMARY KEY,
    user_id INT NOT NULL,
    last_seen TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    revoked TINYINT(1) NOT NULL DEFAULT 0,
    INDEX idx_active (last_seen, revoked)
) ENGINE=InnoDB;

-- Email-based security review
CREATE TABLE IF NOT EXISTS security_email_resolutions (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    email VARCHAR(150) NOT NULL,
    role VARCHAR(20) NOT NULL,
    resolved_by INT NOT NULL,
    resolved_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_email_resolution (email, role, resolved_at),
    CONSTRAINT fk_security_email_resolution_admin FOREIGN KEY (resolved_by) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Cart Items (Live Cart)
CREATE TABLE IF NOT EXISTS cart_items (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    product_id INT NOT NULL,
    quantity INT NOT NULL DEFAULT 1,
    added_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (product_id) REFERENCES products(id) ON DELETE CASCADE,
    UNIQUE KEY unique_user_product_cart (user_id, product_id)
) ENGINE=InnoDB;

-- Incomes (Monthly Tracking)
CREATE TABLE IF NOT EXISTS incomes (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    household_id INT NULL COMMENT 'Household the income belonged to in that month',
    source VARCHAR(100) NOT NULL DEFAULT 'Primary Income',
    amount DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    month INT NOT NULL,
    year INT NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_user_month_year (user_id, month, year),
    INDEX idx_incomes_household_period (household_id, year, month),
    UNIQUE KEY unique_user_source_month_year (user_id, source, month, year),
    CONSTRAINT fk_incomes_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_incomes_household FOREIGN KEY (household_id) REFERENCES households(id) ON DELETE SET NULL
) ENGINE=InnoDB;

-- Expenses
CREATE TABLE IF NOT EXISTS expenses (
    id INT AUTO_INCREMENT PRIMARY KEY,
    household_id INT DEFAULT NULL,
    user_id INT NOT NULL,
    category_id INT DEFAULT NULL,
    category VARCHAR(100) NOT NULL DEFAULT 'Grocery',
    custom_name VARCHAR(150) DEFAULT NULL,
    amount DECIMAL(10, 2) NOT NULL DEFAULT 0.00,
    expense_date DATE NOT NULL,
    description VARCHAR(255) DEFAULT '',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_user_month (user_id, expense_date),
    INDEX idx_household_month (household_id, expense_date),
    INDEX idx_category (category)
) ENGINE=InnoDB;

-- Supplier price history
CREATE TABLE IF NOT EXISTS supplier_price_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    supplier_id INT NOT NULL,
    variant_id INT NOT NULL,
    old_price DECIMAL(10, 2) NOT NULL,
    new_price DECIMAL(10, 2) NOT NULL,
    change_reason VARCHAR(255) NULL,
    changed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_supplier_price_history_supplier_date (supplier_id, changed_at),
    INDEX idx_supplier_price_history_variant (variant_id),
    CONSTRAINT fk_supplier_price_history_supplier
        FOREIGN KEY (supplier_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_supplier_price_history_variant
        FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Supplier documents
CREATE TABLE IF NOT EXISTS supplier_documents (
    id INT AUTO_INCREMENT PRIMARY KEY,
    supplier_id INT NOT NULL,
    document_type VARCHAR(100) NOT NULL,
    original_filename VARCHAR(255) NOT NULL,
    stored_filename VARCHAR(255) NOT NULL,
    mime_type VARCHAR(100) NOT NULL,
    file_size INT UNSIGNED NOT NULL,
    review_status ENUM('pending','approved','rejected') NOT NULL DEFAULT 'pending',
    admin_note TEXT NULL,
    uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    reviewed_at DATETIME NULL,
    INDEX idx_supplier_documents_supplier (supplier_id, uploaded_at),
    INDEX idx_supplier_documents_status (review_status),
    CONSTRAINT fk_supplier_documents_user
        FOREIGN KEY (supplier_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Read-only application views
-- GROUP BY or DISTINCT makes each projection non-updatable in MariaDB.
-- Preserve row identities, including separate front images for one variant.

CREATE OR REPLACE VIEW view_catalog_products AS
SELECT p.id, p.supplier_id, p.sku, p.category_id, p.name, p.brand, p.category,
       p.product_group, p.size, p.unit_price, p.description, p.ingredients,
       p.nutritional_value, p.document_url, p.status, p.admin_verification,
       p.created_at, p.updated_at,
       COALESCE(MAX(pc.name), p.category, 'General') AS category_name,
       COALESCE(MAX(pv.price), p.price, 0.00) AS price,
       COALESCE(MAX(pv.variant_name), p.size, 'unit') AS variant_name,
       MAX(pi.image_url) AS image_url,
       COALESCE(p.brand, MAX(b.company_name), MAX(u.name), 'BudgetPilot Brand') AS brand_name
FROM products p
LEFT JOIN product_categories pc ON pc.id = p.category_id
LEFT JOIN product_variants pv ON pv.product_id = p.id
LEFT JOIN product_images pi ON pi.variant_id = pv.id AND pi.image_type = 'Front'
LEFT JOIN users u ON u.id = p.supplier_id
LEFT JOIN brands_companies b ON b.user_id = p.supplier_id
GROUP BY p.id, p.supplier_id, p.sku, p.category_id, p.name, p.brand, p.category,
         p.product_group, p.size, p.unit_price, p.description, p.ingredients,
         p.nutritional_value, p.document_url, p.status, p.admin_verification,
         p.created_at, p.updated_at, p.price;

CREATE OR REPLACE VIEW view_supplier_catalog AS
SELECT DISTINCT p.id, p.supplier_id, p.category_id, p.name, p.brand, p.category,
       p.product_group, p.size, p.unit_price, p.description, p.ingredients,
       p.nutritional_value, p.document_url, p.status, p.admin_verification,
       p.created_at, p.updated_at, pc.name AS category_name,
       pv.id AS variant_id, pv.variant_name, pv.sku, pv.price,
       pi.id AS image_id, pi.image_url
FROM products p
LEFT JOIN product_categories pc ON pc.id = p.category_id
LEFT JOIN product_variants pv ON pv.product_id = p.id
LEFT JOIN product_images pi ON pi.variant_id = pv.id AND pi.image_type = 'Front';

CREATE OR REPLACE VIEW view_admin_product_moderation AS
SELECT DISTINCT p.id, p.name, p.description, p.ingredients, p.nutritional_value,
       p.document_url, p.admin_verification, p.status, p.created_at, p.category_id,
       c.name AS category_name, u.name AS supplier_name, u.email AS supplier_email,
       (SELECT GROUP_CONCAT(v.sku ORDER BY v.id SEPARATOR ', ')
        FROM product_variants v WHERE v.product_id = p.id) AS skus,
       (SELECT COUNT(*) FROM product_variants v
        WHERE v.product_id = p.id AND v.price > 0 AND TRIM(v.sku) <> '') AS valid_variants
FROM products p
LEFT JOIN product_categories c ON c.id = p.category_id
LEFT JOIN users u ON u.id = p.supplier_id;

CREATE OR REPLACE VIEW view_supplier_accounts AS
SELECT DISTINCT u.id, u.name, u.email, u.phone_number, u.account_status,
       u.created_at, u.updated_at, b.company_name, b.business_information,
       COALESCE(b.verification_status, 'pending') AS verification_status
FROM users u
LEFT JOIN brands_companies b ON b.user_id = u.id
WHERE u.role = 'supplier';

CREATE OR REPLACE VIEW view_household_transactions AS
SELECT DISTINCT t.id, t.household_id, t.type, t.amount, t.transaction_date,
       t.description, c.name AS category, u.name AS person
FROM transactions t
JOIN transaction_categories c ON c.id = t.category_id
JOIN users u ON u.id = t.user_id;

CREATE OR REPLACE VIEW view_budget_category_details AS
SELECT DISTINCT b.id, b.household_id, b.user_id, b.category_id, b.category,
       b.custom_name, b.amount, b.budget_month, b.due_date, b.penalty_rate,
       b.duration_months, b.penalty_applied, b.penalty_amount, b.loan_id, b.is_paid, b.created_at, b.updated_at,
       COALESCE(tc.name, b.category) AS category_name
FROM budgets b
LEFT JOIN transaction_categories tc ON tc.id = b.category_id;

-- Default product category for a fresh catalog.
INSERT INTO product_categories (id, name)
SELECT 1, 'General' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM product_categories);

-- Older databases: only head and member exist now. Viewers become members, and a household
-- without a role is confirmed for its creator and cleared for anyone else.
UPDATE users SET household_role = 'member' WHERE household_role = 'viewer';
ALTER TABLE users MODIFY household_role ENUM('head', 'member') NULL DEFAULT NULL;
ALTER TABLE users DROP COLUMN IF EXISTS household_managed;
UPDATE users u JOIN households h ON h.id = u.household_id AND h.created_by_user_id = u.id
SET u.household_role = 'head' WHERE u.household_role IS NULL;
UPDATE users SET household_id = NULL WHERE household_role IS NULL;

-- Older databases used a longer name for this category.
UPDATE transaction_categories SET name = 'Utility Bills'
WHERE household_id IS NULL AND name = 'Water, Electricity, Gas and Other Fuels';

-- Global categories are identified by name and type within the NULL household.
INSERT INTO transaction_categories (household_id, name, type)
SELECT NULL, seed.name, seed.category_type
FROM (
    SELECT 'Grocery' AS name, 'expense' AS category_type
    UNION ALL SELECT 'Transportation', 'expense'
    UNION ALL SELECT 'Clothing', 'expense'
    UNION ALL SELECT 'Tuition', 'expense'
    UNION ALL SELECT 'Rent', 'expense'
    UNION ALL SELECT 'Loan', 'expense'
    UNION ALL SELECT 'Medicine', 'expense'
    UNION ALL SELECT 'Utility Bills', 'expense'
    UNION ALL SELECT 'Other', 'expense'
    UNION ALL SELECT 'Additional Income', 'income'
) AS seed
WHERE NOT EXISTS (
    SELECT 1 FROM transaction_categories AS tc
    WHERE tc.household_id IS NULL AND tc.name = seed.name AND tc.type = seed.category_type
);

-- Suggest Plan percentages, rounded from the official price index weights (2021=100)
-- of the Department of Census and Statistics:
-- Central Bank of Sri Lanka, Annual Report 2022, Box 6, Figures B 6.1 and B 6.2.
--   Grocery = food and non-alcoholic beverages. Transportation = transport.
--   Clothing = clothing and footwear. Medicine = health.
--   Utility Bills = the "Housing, Water, Electricity, Gas and
--   Other Fuels" group. The figures give no separate number, so housing rent is included.
--   Other = restaurants and hotels + furnishing and household maintenance +
--   miscellaneous goods and services + recreation and culture.
-- The rest up to 100% is the suggested savings. Importing this file again reloads the list.
DELETE FROM budget_plan_percentages;
INSERT INTO budget_plan_percentages (plan, category_id, percent)
SELECT seed.plan, tc.id, seed.percent
FROM (
    SELECT 'ncpi' AS plan, 'Grocery' AS name, 39 AS percent
    UNION ALL SELECT 'ncpi', 'Transportation', 11
    UNION ALL SELECT 'ncpi', 'Clothing', 3
    UNION ALL SELECT 'ncpi', 'Medicine', 3
    UNION ALL SELECT 'ncpi', 'Utility Bills', 4
    UNION ALL SELECT 'ncpi', 'Other', 12
    UNION ALL SELECT 'ccpi', 'Grocery', 26
    UNION ALL SELECT 'ccpi', 'Transportation', 13
    UNION ALL SELECT 'ccpi', 'Clothing', 2
    UNION ALL SELECT 'ccpi', 'Medicine', 4
    UNION ALL SELECT 'ccpi', 'Utility Bills', 5
    UNION ALL SELECT 'ccpi', 'Other', 14
) AS seed
JOIN transaction_categories tc
    ON tc.household_id IS NULL AND tc.type = 'expense' AND tc.name = seed.name;

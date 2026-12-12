-- Budget Pilot Supplier Module completion migration
-- Run this once in phpMyAdmin with budget_pilot_db selected.
-- Safe to run more than once because both tables use IF NOT EXISTS.

CREATE TABLE IF NOT EXISTS supplier_price_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    supplier_id INT NOT NULL,
    variant_id INT NOT NULL,
    old_price DECIMAL(10,2) NOT NULL,
    new_price DECIMAL(10,2) NOT NULL,
    change_reason VARCHAR(255) NULL,
    changed_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    INDEX idx_supplier_price_history_supplier_date (supplier_id, changed_at),
    INDEX idx_supplier_price_history_variant (variant_id),
    CONSTRAINT fk_supplier_price_history_supplier
        FOREIGN KEY (supplier_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_supplier_price_history_variant
        FOREIGN KEY (variant_id) REFERENCES product_variants(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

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

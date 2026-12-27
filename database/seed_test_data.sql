-- Budget Pilot | Optional local fixtures for a fresh database/schema.sql installation.
-- Fictional identities and illustrative LKR prices. Never load into a live database.
-- All demo accounts use PilotDemo!42 (bcrypt). Existing accounts are not reset.
SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci;
USE budget_pilot_db;
SET FOREIGN_KEY_CHECKS = 1;

SET @demo_hash = '$2y$12$YpDSY5SULyezUKQxRS5VCeXk5iFOHZTAxGPp1A5hOtu9h8zCZEm5u';
SET @month_start = DATE_FORMAT(CURRENT_DATE, '%Y-%m-01');

CREATE TEMPORARY TABLE bp_demo_accounts (
    name VARCHAR(100), email VARCHAR(150) PRIMARY KEY, role VARCHAR(20),
    account_status VARCHAR(20), company VARCHAR(150), verification VARCHAR(20)
);

INSERT INTO bp_demo_accounts VALUES
    ('Dilani Wickramasinghe', 'dilani@example.test',   'admin',    'active',    NULL, NULL),
    ('Suresh Selvarajah',     'suresh@example.test',   'admin',    'active',    NULL, NULL),
    ('Hiruni Abeysekara',     'hiruni@example.test',   'admin',    'locked',    NULL, NULL),
    ('Nimal Perera',          'nimal@example.test',    'customer', 'active',    NULL, NULL),
    ('Kavindi Fernando',      'kavindi@example.test',  'customer', 'active',    NULL, NULL),
    ('Tharindu Silva',        'tharindu@example.test', 'customer', 'active',    NULL, NULL),
    ('Fathima Rizna',         'rizna@example.test',    'customer', 'active',    NULL, NULL),
    ('Kumaran Rajan',         'kumaran@example.test',  'customer', 'locked',    NULL, NULL),
    ('Ishani de Zoysa',       'ishani@example.test',   'customer', 'suspended', NULL, NULL),
    ('Chamara Rathnayake',    'chamara@example.test',  'supplier', 'active',    'Rajarata Harvest Stores', 'approved'),
    ('Nadeesha Jayasinghe',   'nadeesha@example.test', 'supplier', 'active',    'Udarata Pantry', 'approved'),
    ('Malini Gunasekara',     'malini@example.test',   'supplier', 'active',    'Kelani Fresh Foods', 'approved'),
    ('Kamal Bandara',         'kamal@example.test',    'supplier', 'pending',   'Matale Spice House', 'pending'),
    ('Ruwan Dias',            'ruwan@example.test',    'supplier', 'suspended', 'Ruhunu Village Foods', 'rejected');

CREATE TEMPORARY TABLE bp_demo_catalog (
    sku VARCHAR(100) PRIMARY KEY, supplier_email VARCHAR(150), name VARCHAR(255),
    brand VARCHAR(150), category VARCHAR(100), product_group VARCHAR(150),
    pack VARCHAR(50), quantity DECIMAL(10,2), price DECIMAL(10,2), approval VARCHAR(20)
);

-- Quantities use consistent units within each comparison group.
INSERT INTO bp_demo_catalog VALUES
    ('BP-LK-SAM5', 'chamara@example.test', 'Samba Rice', 'Wewa', 'Rice', 'Samba Rice', '5 kg', 5, 1425, 'Approved'),
    ('BP-LK-SAM1', 'nadeesha@example.test', 'Samba Rice', 'Hela Govi', 'Rice', 'Samba Rice', '1 kg', 1, 305, 'Approved'),
    ('BP-LK-NAD5', 'chamara@example.test', 'Nadu Rice', 'Wewa', 'Rice', 'Nadu Rice', '5 kg', 5, 1175, 'Approved'),
    ('BP-LK-DHAL', 'chamara@example.test', 'Red Lentils (Masoor Dhal)', 'Wewa', 'Pulses', 'Red Lentils', '1 kg', 1, 340, 'Approved'),
    ('BP-LK-OIL', 'chamara@example.test', 'Pure Coconut Oil', 'Polwatta', 'Cooking Oils', 'Coconut Oil', '1 L', 1, 1190, 'Approved'),
    ('BP-LK-TEA', 'nadeesha@example.test', 'Ceylon Black Tea', 'Hanthana Leaf', 'Tea', 'Black Tea', '200 g', 200, 590, 'Approved'),
    ('BP-LK-DC', 'nadeesha@example.test', 'Desiccated Coconut', 'Polwatta', 'Coconut Products', 'Desiccated Coconut', '250 g', 250, 495, 'Approved'),
    ('BP-LK-KIT', 'nadeesha@example.test', 'Kithul Treacle', 'Dumbara Kithul', 'Sweeteners', 'Kithul Treacle', '375 ml', 375, 1350, 'Approved'),
    ('BP-LK-CUR', 'nadeesha@example.test', 'Roasted Curry Powder', 'Hela Thuna Paha', 'Spices', 'Curry Powder', '100 g', 100, 285, 'Approved'),
    ('BP-LK-SOY', 'malini@example.test', 'Devilled Soya Meat', 'Kelani Soy', 'Soya Products', 'Soya Meat', '90 g', 90, 175, 'Approved'),
    ('BP-LK-BRD', 'malini@example.test', 'Roast Paan', 'Kelani Bakery', 'Bakery', 'Bread', '450 g', 450, 165, 'Approved'),
    ('BP-LK-MILK', 'malini@example.test', 'Fresh Cow Milk', 'Hill Pastures', 'Dairy', 'Fresh Milk', '1 L', 1, 520, 'Approved'),
    ('BP-LK-CURD', 'malini@example.test', 'Buffalo Curd', 'Hill Pastures', 'Dairy', 'Curd', '500 g', 500, 490, 'Pending');

START TRANSACTION;

INSERT INTO users (name, email, role, account_status, password_hash)
SELECT a.name, a.email, a.role, a.account_status, @demo_hash
FROM bp_demo_accounts a
WHERE NOT EXISTS (SELECT 1 FROM users u WHERE u.email = a.email AND u.role = a.role);

INSERT INTO brands_companies (user_id, company_name, verification_status)
SELECT u.id, a.company, a.verification
FROM bp_demo_accounts a JOIN users u ON u.email = a.email AND u.role = a.role
WHERE a.role = 'supplier' AND u.password_hash = @demo_hash
  AND NOT EXISTS (SELECT 1 FROM brands_companies b WHERE b.user_id = u.id);

-- Household and current-month finances. Resolve IDs instead of assuming insertion order.
SET @head = (SELECT id FROM users WHERE role = 'customer' AND email = 'nimal@example.test' AND password_hash = @demo_hash);
SET @member = (SELECT id FROM users WHERE role = 'customer' AND email = 'kavindi@example.test' AND password_hash = @demo_hash);

INSERT INTO households (name, created_by_user_id)
SELECT 'Perera Family - Kotte', @head FROM DUAL
WHERE @head IS NOT NULL AND NOT EXISTS (SELECT 1 FROM households WHERE created_by_user_id = @head);

SET @family = (SELECT MIN(id) FROM households WHERE created_by_user_id = @head AND name = 'Perera Family - Kotte');
UPDATE users SET household_id = @family, household_role = IF(id = @head, 'head', 'member'),
    household_managed = IF(id = @head, 0, 1)
WHERE id IN (@head, @member) AND household_id IS NULL AND @family IS NOT NULL;

INSERT INTO incomes (user_id, household_id, source, amount, month, year)
SELECT u.id, @family, 'Primary Income', IF(u.id = @head, 125000, 85000), MONTH(CURRENT_DATE), YEAR(CURRENT_DATE)
FROM users u WHERE u.id IN (@head, @member) AND u.household_id = @family
  AND NOT EXISTS (SELECT 1 FROM incomes i WHERE i.user_id = u.id AND i.source = 'Primary Income'
                  AND i.month = MONTH(CURRENT_DATE) AND i.year = YEAR(CURRENT_DATE));

-- Rs. 200,000 at 12% a year for 12 months = Rs. 17,769.76 a month.
INSERT INTO loans (household_id, loan_name, principal_amount, interest_rate, duration_months, remaining_balance, start_date)
SELECT @family, 'Loan', 200000, 12, 12, 200000, LAST_DAY(CURRENT_DATE) FROM DUAL
WHERE @family IS NOT NULL AND NOT EXISTS (SELECT 1 FROM loans WHERE household_id = @family);
SET @loan = (SELECT MAX(id) FROM loans WHERE household_id = @family AND status = 'active' AND remaining_balance = 200000);

INSERT INTO budgets (household_id, user_id, category_id, category, amount, budget_month,
                     due_date, penalty_rate, loan_id)
SELECT @family, @head, c.id, c.name,
       CASE c.name WHEN 'Grocery' THEN 42000 WHEN 'Transportation' THEN 15000 ELSE IF(@loan IS NULL, 0, 17769.76) END,
       @month_start, IF(c.name = 'Loan', LAST_DAY(CURRENT_DATE), NULL),
       IF(c.name = 'Loan', 2.00, 0), IF(c.name = 'Loan', @loan, NULL)
FROM transaction_categories c
WHERE @family IS NOT NULL AND c.household_id IS NULL AND c.type = 'expense'
  AND c.name IN ('Grocery', 'Transportation', 'Loan')
  AND NOT EXISTS (SELECT 1 FROM budgets b WHERE b.household_id = @family
                  AND b.category_id = c.id AND b.budget_month = @month_start);

INSERT INTO expenses (household_id, user_id, category_id, category, amount, expense_date, description)
SELECT @family, u.id, c.id, c.name, e.amount, @month_start, e.description
FROM (
    SELECT @head AS person, 'Grocery' AS category, 1765 AS amount, 'Samba rice and dhal - Kotte pola' AS description
    UNION ALL SELECT @member, 'Transportation', 320, 'Bus fares - Kotte to Fort'
) e
JOIN users u ON u.id = e.person AND u.household_id = @family
JOIN transaction_categories c ON c.name = e.category AND c.household_id IS NULL AND c.type = 'expense'
WHERE NOT EXISTS (SELECT 1 FROM expenses x WHERE x.household_id = @family AND x.user_id = u.id
                  AND x.expense_date = @month_start AND x.description = e.description);

INSERT INTO transactions (household_id, user_id, category_id, type, amount, transaction_date, description)
SELECT e.household_id, e.user_id, e.category_id, 'expense', e.amount, e.expense_date, e.description
FROM expenses e WHERE e.household_id = @family AND e.expense_date = @month_start
  AND e.description IN ('Samba rice and dhal - Kotte pola', 'Bus fares - Kotte to Fort')
  AND NOT EXISTS (SELECT 1 FROM transactions t WHERE t.household_id = @family AND t.user_id = e.user_id
                  AND t.transaction_date = e.expense_date AND t.type = 'expense' AND t.description = e.description);

INSERT INTO notifications (user_id, title, message, type)
SELECT @head, 'Household budget ready', 'Your Kotte household budget is ready to review.', 'budget_alert' FROM DUAL
WHERE @family IS NOT NULL AND NOT EXISTS (SELECT 1 FROM notifications WHERE user_id = @head AND title = 'Household budget ready');

-- Catalog and supplier promotion
INSERT INTO product_categories (name)
SELECT DISTINCT d.category FROM bp_demo_catalog d
WHERE NOT EXISTS (SELECT 1 FROM product_categories c WHERE c.name = d.category);

INSERT INTO products (supplier_id, sku, category_id, name, brand, category, product_group,
                      price, size, unit_price, description, status, admin_verification)
SELECT u.id, d.sku, (SELECT MIN(id) FROM product_categories WHERE name = d.category),
       d.name, d.brand, d.category, d.product_group, d.price, d.pack,
       ROUND(d.price / d.quantity, 2),
       CASE WHEN d.sku = 'BP-LK-CURD' THEN 'Traditional Sri Lankan buffalo milk curd in a 500 g pot. Serve chilled with kithul treacle.'
            ELSE CONCAT(d.brand, ' ', d.name, ' (', d.pack, ')') END,
       'Active', d.approval
FROM bp_demo_catalog d
JOIN users u ON u.email = d.supplier_email AND u.role = 'supplier' AND u.password_hash = @demo_hash
WHERE NOT EXISTS (SELECT 1 FROM products p WHERE p.sku = d.sku);

INSERT INTO product_variants (product_id, variant_name, sku, price)
SELECT p.id, d.pack, d.sku, d.price
FROM bp_demo_catalog d JOIN products p ON p.sku = d.sku
JOIN users u ON u.id = p.supplier_id AND u.email = d.supplier_email AND u.password_hash = @demo_hash
WHERE NOT EXISTS (SELECT 1 FROM product_variants v WHERE v.sku = d.sku);

INSERT INTO promotions (supplier_id, title, promo_code, discount_type, discount_value, start_date, end_date)
SELECT u.id, 'Rajarata Rice Savings', 'BP-LK-RICE10', 'percentage', 10, CURRENT_DATE, CURRENT_DATE + INTERVAL 30 DAY
FROM users u WHERE u.role = 'supplier' AND u.email = 'chamara@example.test' AND u.password_hash = @demo_hash
  AND NOT EXISTS (SELECT 1 FROM promotions WHERE promo_code = 'BP-LK-RICE10');

INSERT INTO promotion_products (promotion_id, product_id)
SELECT pr.id, p.id FROM promotions pr JOIN products p ON p.supplier_id = pr.supplier_id
WHERE pr.promo_code = 'BP-LK-RICE10' AND p.sku IN ('BP-LK-SAM5', 'BP-LK-NAD5')
  AND NOT EXISTS (SELECT 1 FROM promotion_products pp WHERE pp.promotion_id = pr.id AND pp.product_id = p.id);

COMMIT;
DROP TEMPORARY TABLE bp_demo_catalog, bp_demo_accounts;

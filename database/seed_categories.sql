USE budget_pilot_db;

-- Reference data
-- Product creation falls back to category 1 when no category is selected.
INSERT INTO product_categories (id, name)
SELECT 1, 'General' FROM DUAL
WHERE NOT EXISTS (SELECT 1 FROM product_categories);

-- Global categories have a NULL household. Match by name and type on reruns.
INSERT INTO transaction_categories (household_id, name, type, suggested_percent)
SELECT NULL, seed.name, seed.category_type, seed.suggested_percent
FROM (
    SELECT 'Grocery' AS name, 'expense' AS category_type, 30 AS suggested_percent
    UNION ALL
    SELECT 'Transportation', 'expense', 10
    UNION ALL
    SELECT 'Clothing', 'expense', 5
    UNION ALL
    SELECT 'Tuition', 'expense', 10
    UNION ALL
    SELECT 'Rent', 'expense', 25
    UNION ALL
    SELECT 'Loan', 'expense', 10
    UNION ALL
    SELECT 'Medicine', 'expense', 5
    UNION ALL
    SELECT 'Other', 'expense', 5
    UNION ALL
    SELECT 'Additional Income', 'income', 0
) AS seed
WHERE NOT EXISTS (
    SELECT 1 FROM transaction_categories AS tc
    WHERE tc.household_id IS NULL AND tc.name = seed.name AND tc.type = seed.category_type
);

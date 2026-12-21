<?php
class SupplierAnalytics {
    private $db;

    public function __construct($db = null) {
        $this->db = $db ?? (new Database())->getConnection();
    }

    public function getSupplierAnalyticsSummary($supplierId) {
        $sql = "SELECT
            (SELECT COUNT(*) FROM products WHERE supplier_id = :supplier_products) AS total_products,
            (SELECT COUNT(*) FROM product_analytics_log l
                INNER JOIN products p ON p.id = l.product_id
                WHERE p.supplier_id = :supplier_views AND l.action_type = 'view'
                  AND l.action_timestamp >= DATE_SUB(NOW(), INTERVAL 30 DAY)) AS total_views,
            (SELECT COUNT(*) FROM product_analytics_log l
                INNER JOIN products p ON p.id = l.product_id
                WHERE p.supplier_id = :supplier_adds AND l.action_type = 'add_to_cart'
                  AND l.action_timestamp >= DATE_SUB(NOW(), INTERVAL 30 DAY)) AS add_to_cart,
            (SELECT COUNT(*) FROM product_analytics_log l
                INNER JOIN products p ON p.id = l.product_id
                WHERE p.supplier_id = :supplier_removes AND l.action_type = 'remove_from_cart'
                  AND l.action_timestamp >= DATE_SUB(NOW(), INTERVAL 30 DAY)) AS remove_from_cart,
            (SELECT COUNT(*) FROM product_reviews r
                INNER JOIN products p ON p.id = r.product_id
                WHERE p.supplier_id = :supplier_review_count) AS review_count,
            (SELECT COALESCE(ROUND(AVG(r.rating), 2), 0) FROM product_reviews r
                INNER JOIN products p ON p.id = r.product_id
                WHERE p.supplier_id = :supplier_rating) AS average_rating";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':supplier_products' => (int)$supplierId,
            ':supplier_views' => (int)$supplierId,
            ':supplier_adds' => (int)$supplierId,
            ':supplier_removes' => (int)$supplierId,
            ':supplier_review_count' => (int)$supplierId,
            ':supplier_rating' => (int)$supplierId
        ]);
        return $stmt->fetch(PDO::FETCH_ASSOC) ?: [];
    }

    public function getSupplierMonthlyAnalytics($supplierId) {
        $sql = "SELECT DATE_FORMAT(l.action_timestamp, '%Y-%m') AS month,
                       SUM(CASE WHEN l.action_type = 'view' THEN 1 ELSE 0 END) AS views,
                       SUM(CASE WHEN l.action_type = 'add_to_cart' THEN 1 ELSE 0 END) AS cart_additions,
                       SUM(CASE WHEN l.action_type = 'remove_from_cart' THEN 1 ELSE 0 END) AS cart_removals
                FROM product_analytics_log l
                INNER JOIN products p ON p.id = l.product_id
                WHERE p.supplier_id = :supplier_id
                  AND l.action_timestamp >= DATE_SUB(DATE_FORMAT(CURDATE(), '%Y-%m-01'), INTERVAL 5 MONTH)
                GROUP BY DATE_FORMAT(l.action_timestamp, '%Y-%m')
                ORDER BY month ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':supplier_id' => (int)$supplierId]);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        $byMonth = [];
        foreach ($rows as $row) $byMonth[$row['month']] = $row;

        $result = [];
        $firstMonth = new DateTimeImmutable('first day of this month 00:00:00');
        $firstMonth = $firstMonth->modify('-5 months');
        for ($i = 0; $i < 6; $i++) {
            $monthKey = $firstMonth->modify('+' . $i . ' months')->format('Y-m');
            $row = $byMonth[$monthKey] ?? [
                'month' => $monthKey,
                'views' => 0,
                'cart_additions' => 0,
                'cart_removals' => 0
            ];
            $result[] = [
                'month' => $monthKey,
                'views' => (int)$row['views'],
                'cart_additions' => (int)$row['cart_additions'],
                'cart_removals' => (int)$row['cart_removals']
            ];
        }
        return $result;
    }

    public function getSupplierTopProducts($supplierId) {
        $sql = "SELECT p.id, p.name,
                       SUM(CASE WHEN l.action_type = 'view' THEN 1 ELSE 0 END) AS views,
                       SUM(CASE WHEN l.action_type = 'add_to_cart' THEN 1 ELSE 0 END) AS cart_additions
                FROM products p
                INNER JOIN product_analytics_log l ON l.product_id = p.id
                WHERE p.supplier_id = :supplier_id
                  AND l.action_timestamp >= DATE_SUB(NOW(), INTERVAL 30 DAY)
                GROUP BY p.id, p.name
                ORDER BY views DESC, cart_additions DESC
                LIMIT 10";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':supplier_id' => (int)$supplierId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getSupplierCategoryAnalytics($supplierId) {
        $sql = "SELECT pc.name AS category, COUNT(DISTINCT p.id) AS product_count
                FROM products p
                LEFT JOIN product_categories pc ON pc.id = p.category_id
                WHERE p.supplier_id = :supplier_id
                GROUP BY pc.id, pc.name
                ORDER BY product_count DESC, category ASC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':supplier_id' => (int)$supplierId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

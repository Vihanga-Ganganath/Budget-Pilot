<?php
require_once APPROOT . '/Models/Shared/Notification.php';
class SupplierPromotions {
    private $db;

    public function __construct($db = null) {
        $this->db = $db ?? (new Database())->getConnection();
    }

    public function getSupplierProductsForPromotion($supplierId) {
        $stmt = $this->db->prepare(
            "SELECT id, name FROM products
             WHERE supplier_id = :supplier_id
             ORDER BY name"
        );
        $stmt->execute([':supplier_id' => (int)$supplierId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getSupplierPromotions($supplierId) {
        $sql = "SELECT pr.*, NOW() AS database_time,
                       COUNT(DISTINCT pp.product_id) AS product_count,
                       GROUP_CONCAT(DISTINCT p.name ORDER BY p.name SEPARATOR ', ') AS product_names
                FROM promotions pr
                LEFT JOIN promotion_products pp ON pp.promotion_id = pr.id
                LEFT JOIN products p ON p.id = pp.product_id AND p.supplier_id = pr.supplier_id
                WHERE pr.supplier_id = :supplier_id
                GROUP BY pr.id
                ORDER BY pr.created_at DESC";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':supplier_id' => (int)$supplierId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function getSupplierPromotion($promotionId, $supplierId) {
        $stmt = $this->db->prepare(
            "SELECT * FROM promotions WHERE id = :id AND supplier_id = :supplier_id LIMIT 1"
        );
        $stmt->execute([
            ':id' => (int)$promotionId,
            ':supplier_id' => (int)$supplierId
        ]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function getSupplierPromotionProductIds($promotionId, $supplierId) {
        $stmt = $this->db->prepare(
            "SELECT pp.product_id
             FROM promotion_products pp
             INNER JOIN promotions pr ON pr.id = pp.promotion_id
             INNER JOIN products p ON p.id = pp.product_id
             WHERE pp.promotion_id = :promotion_id
               AND pr.supplier_id = :supplier_id
               AND p.supplier_id = :product_owner"
        );
        $stmt->execute([
            ':promotion_id' => (int)$promotionId,
            ':supplier_id' => (int)$supplierId,
            ':product_owner' => (int)$supplierId
        ]);
        return array_map('intval', $stmt->fetchAll(PDO::FETCH_COLUMN));
    }

    private function replacePromotionProducts($promotionId, $supplierId, array $productIds) {
        $productIds = array_values(array_unique(array_filter(array_map('intval', $productIds), function($id) {
            return $id > 0;
        })));
        if (!$productIds) return false;

        $placeholders = [];
        $params = [':supplier_id' => (int)$supplierId];
        foreach ($productIds as $i => $id) {
            $key = ':product_' . $i;
            $placeholders[] = $key;
            $params[$key] = $id;
        }
        $check = $this->db->prepare(
            "SELECT COUNT(*) FROM products
             WHERE supplier_id = :supplier_id AND id IN (" . implode(',', $placeholders) . ")"
        );
        $check->execute($params);
        if ((int)$check->fetchColumn() !== count($productIds)) return false;

        $delete = $this->db->prepare("DELETE FROM promotion_products WHERE promotion_id = :promotion_id");
        $delete->execute([':promotion_id' => (int)$promotionId]);
        $insert = $this->db->prepare(
            "INSERT INTO promotion_products (promotion_id, product_id)
             VALUES (:promotion_id, :product_id)"
        );
        foreach ($productIds as $id) {
            $insert->execute([':promotion_id' => (int)$promotionId, ':product_id' => $id]);
        }
        return true;
    }

    public function createSupplierPromotion($supplierId, array $data, array $productIds) {
        try {
            $this->db->beginTransaction();
            $stmt = $this->db->prepare(
                "INSERT INTO promotions
                 (supplier_id, title, description, discount_type,
                  discount_value, buy_quantity, get_quantity, start_date, end_date, is_active)
                 VALUES
                 (:supplier_id, :title, :description, :discount_type,
                  :discount_value, :buy_quantity, :get_quantity, :start_date, :end_date, :is_active)"
            );
            $stmt->execute([
                ':supplier_id' => (int)$supplierId,
                ':title' => $data['title'],
                ':description' => $data['description'] ?: null,
                ':discount_type' => $data['discount_type'],
                ':discount_value' => $data['discount_value'],
                ':buy_quantity' => (int)$data['buy_quantity'],
                ':get_quantity' => (int)$data['get_quantity'],
                ':start_date' => $data['start_date'],
                ':end_date' => $data['end_date'],
                ':is_active' => (int)$data['is_active']
            ]);
            $promotionId = (int)$this->db->lastInsertId();
            if (!$this->replacePromotionProducts($promotionId, $supplierId, $productIds)) {
                throw new RuntimeException('Select at least one product owned by this supplier.');
            }
            $this->db->commit();
            $this->announceIfAvailable($promotionId, (int)$supplierId);
            return $promotionId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('Create supplier promotion failed: ' . $e->getMessage());
            return false;
        }
    }

    private function announceIfAvailable(int $promotionId, int $supplierId): void {
        try {
            $stmt = $this->db->prepare("SELECT title FROM promotions WHERE id=? AND supplier_id=?
                AND is_active=1 AND start_date<=NOW() AND end_date>=NOW()");
            $stmt->execute([$promotionId,$supplierId]);
            $title = $stmt->fetchColumn();
            if ($title !== false) {
                (new Notification($this->db))->notifyRole('customer','New promotion available: '.$title,
                    'A supplier promotion is available in Budget Pilot. Visit the grocery section to view eligible products and offer details.',
                    'promotion','promotion:'.$promotionId);
            }
        } catch (Throwable $e) { error_log('Promotion notification: '.$e->getMessage()); }
    }

    public function updateSupplierPromotion($promotionId, $supplierId, array $data, array $productIds) {
        try {
            $this->db->beginTransaction();
            $previous = $this->db->prepare("SELECT id FROM promotions WHERE id=? AND supplier_id=?
                AND is_active=1 AND start_date<=NOW() AND end_date>=NOW() FOR UPDATE");
            $previous->execute([(int)$promotionId,(int)$supplierId]);
            $wasAvailable = (bool)$previous->fetchColumn();
            $stmt = $this->db->prepare(
                "UPDATE promotions SET title = :title, description = :description,
                    discount_type = :discount_type,
                    discount_value = :discount_value, buy_quantity = :buy_quantity,
                    get_quantity = :get_quantity, start_date = :start_date,
                    end_date = :end_date, is_active = :is_active
                 WHERE id = :id AND supplier_id = :supplier_id"
            );
            $stmt->execute([
                ':title' => $data['title'],
                ':description' => $data['description'] ?: null,
                ':discount_type' => $data['discount_type'],
                ':discount_value' => $data['discount_value'],
                ':buy_quantity' => (int)$data['buy_quantity'],
                ':get_quantity' => (int)$data['get_quantity'],
                ':start_date' => $data['start_date'],
                ':end_date' => $data['end_date'],
                ':is_active' => (int)$data['is_active'],
                ':id' => (int)$promotionId,
                ':supplier_id' => (int)$supplierId
            ]);
            if ($stmt->rowCount() === 0 && !$this->getSupplierPromotion($promotionId, $supplierId)) {
                throw new RuntimeException('Promotion not found for this supplier.');
            }
            if (!$this->replacePromotionProducts($promotionId, $supplierId, $productIds)) {
                throw new RuntimeException('Select at least one product owned by this supplier.');
            }
            $this->db->commit();
            if (!$wasAvailable) $this->announceIfAvailable((int)$promotionId,(int)$supplierId);
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('Update supplier promotion failed: ' . $e->getMessage());
            return false;
        }
    }

    public function setSupplierPromotionActive($promotionId, $supplierId, $isActive) {
        $stmt = $this->db->prepare(
            "UPDATE promotions SET is_active = :is_active
             WHERE id = :id AND supplier_id = :supplier_id"
        );
        $ok = $stmt->execute([
            ':is_active' => (int)$isActive,
            ':id' => (int)$promotionId,
            ':supplier_id' => (int)$supplierId
        ]) && $stmt->rowCount() > 0;
        if ($ok && $isActive) $this->announceIfAvailable((int)$promotionId,(int)$supplierId);
        return $ok;
    }

    public function deleteSupplierPromotion($promotionId, $supplierId) {
        $stmt = $this->db->prepare(
            "DELETE FROM promotions WHERE id = :id AND supplier_id = :supplier_id"
        );
        $stmt->execute([':id' => (int)$promotionId, ':supplier_id' => (int)$supplierId]);
        return $stmt->rowCount() > 0;
    }
}

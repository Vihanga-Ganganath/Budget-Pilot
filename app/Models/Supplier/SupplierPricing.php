<?php
class SupplierPricing {
    private $db;

    public function __construct($db = null) {
        $this->db = $db ?? (new Database())->getConnection();
    }

    public function getSupplierVariants($supplierId) {
        $sql = "SELECT pv.id AS variant_id, pv.product_id, pv.variant_name,
                       pv.sku, pv.price, pv.stock_quantity, pv.is_hidden,
                       p.name AS product_name, p.status AS product_status,
                       pc.name AS category_name
                FROM product_variants pv
                INNER JOIN products p ON p.id = pv.product_id
                LEFT JOIN product_categories pc ON pc.id = p.category_id
                WHERE p.supplier_id = :supplier_id
                ORDER BY p.name, pv.variant_name";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([':supplier_id' => (int)$supplierId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function updateSupplierVariant($supplierId, $variantId, $newPrice, $newStock, $reason = 'Supplier inventory update') {
        try {
            $this->db->beginTransaction();

            $check = $this->db->prepare(
                "SELECT pv.price, pv.stock_quantity, pv.product_id
                 FROM product_variants pv
                 INNER JOIN products p ON p.id = pv.product_id
                 WHERE pv.id = :variant_id AND p.supplier_id = :supplier_id
                 FOR UPDATE"
            );
            $check->execute([
                ':variant_id' => (int)$variantId,
                ':supplier_id' => (int)$supplierId
            ]);
            $old = $check->fetch(PDO::FETCH_ASSOC);
            if (!$old) {
                $this->db->rollBack();
                return false;
            }

            $oldPrice = (float)$old['price'];
            $oldStock = (int)$old['stock_quantity'];
            $newPrice = round((float)$newPrice, 2);
            $newStock = (int)$newStock;

            $update = $this->db->prepare(
                "UPDATE product_variants
                 SET price = :price, stock_quantity = :stock
                 WHERE id = :variant_id"
            );
            $update->execute([
                ':price' => $newPrice,
                ':stock' => $newStock,
                ':variant_id' => (int)$variantId
            ]);

            if (abs($oldPrice - $newPrice) >= 0.005) {
                $history = $this->db->prepare(
                    "INSERT INTO supplier_price_history
                     (supplier_id, variant_id, old_price, new_price, change_reason)
                     VALUES (:supplier_id, :variant_id, :old_price, :new_price, :reason)"
                );
                $history->execute([
                    ':supplier_id' => (int)$supplierId,
                    ':variant_id' => (int)$variantId,
                    ':old_price' => $oldPrice,
                    ':new_price' => $newPrice,
                    ':reason' => substr(trim($reason), 0, 255)
                ]);
            }

            $delta = $newStock - $oldStock;
            if ($delta !== 0) {
                $inventory = $this->db->prepare(
                    "INSERT INTO inventory_logs (variant_id, change_amount, reason)
                     VALUES (:variant_id, :change_amount, :reason)"
                );
                $inventory->execute([
                    ':variant_id' => (int)$variantId,
                    ':change_amount' => $delta,
                    ':reason' => substr(trim($reason) ?: 'Supplier stock adjustment', 0, 255)
                ]);
            }

            $this->db->commit();
            return true;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('Supplier variant update failed: ' . $e->getMessage());
            return false;
        }
    }

    public function getSupplierPriceHistory($supplierId, $limit = 100) {
        $limit = max(1, min(250, (int)$limit));
        $sql = "SELECT h.*, p.name AS product_name, pv.variant_name, pv.sku
                FROM supplier_price_history h
                INNER JOIN product_variants pv ON pv.id = h.variant_id
                INNER JOIN products p ON p.id = pv.product_id
                WHERE h.supplier_id = :supplier_id AND p.supplier_id = :owner_id
                ORDER BY h.changed_at DESC, h.id DESC
                LIMIT :limit";
        $stmt = $this->db->prepare($sql);
        $stmt->bindValue(':supplier_id', (int)$supplierId, PDO::PARAM_INT);
        $stmt->bindValue(':owner_id', (int)$supplierId, PDO::PARAM_INT);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

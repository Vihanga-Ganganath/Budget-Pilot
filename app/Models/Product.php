<?php

class Product {
    private $db;

    public function __construct() {
        $this->db = (new Database())->getConnection();
    }
    
    public function getProductsBySupplier($supplierId) {

    $query = "
        SELECT
            p.*,
            pc.name AS category_name,
            pv.id AS variant_id,
            pv.variant_name,
            pv.sku,
            pv.price,
            pv.stock_quantity,
            pi.image_url
        FROM products p

        LEFT JOIN product_categories pc
            ON p.category_id = pc.id

        LEFT JOIN product_variants pv
            ON p.id = pv.product_id
        
        LEFT JOIN product_images pi
            ON pv.id = pi.variant_id
            AND pi.image_type = 'Front'

        WHERE p.supplier_id = :supplier_id

        ORDER BY p.created_at DESC
    ";

    $stmt = $this->db->prepare($query);

    $stmt->bindParam(
        ':supplier_id',
        $supplierId,
        PDO::PARAM_INT
    );

    $stmt->execute();

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}
public function createProduct($data) {
    try {
        // Both inserts must succeed together
        $this->db->beginTransaction();

        // 1. Create the main product
        $query = "
            INSERT INTO products
            (
                supplier_id,
                category_id,
                name,
                description,
                ingredients,
                nutritional_value,
                document_url,
                status,
                admin_verification
            )
            VALUES
            (
                :supplier_id,
                :category_id,
                :name,
                :description,
                :ingredients,
                :nutritional_value,
                :document_url,
                :status,
                'Pending'
            )
        ";

        $stmt = $this->db->prepare($query);

        $stmt->execute([
            ':supplier_id'       => $data['supplier_id'],
            ':category_id'       => $data['category_id'],
            ':name'              => $data['name'],
            ':description'       => $data['description'],
            ':ingredients'       => $data['ingredients'],
            ':nutritional_value' => $data['nutritional_value'],
            ':document_url'      => $data['document_url'],
            ':status'            => $data['status']
        ]);

        // Get the ID of the product we just created
        $productId = $this->db->lastInsertId();

        // Automatically generate a unique SKU
        $sku = 'BP-' . $productId . '-' . strtoupper(substr(uniqid(), -6));

        // 2. Create its first product variant
        $variantQuery = "
            INSERT INTO product_variants
            (
                product_id,
                variant_name,
                sku,
                price,
                stock_quantity
            )
            VALUES
            (
                :product_id,
                :variant_name,
                :sku,
                :price,
                :stock_quantity
            )
        ";

        $variantStmt = $this->db->prepare($variantQuery);

        $variantStmt->execute([
            ':product_id'     => $productId,
            ':variant_name'   => $data['variant_name'],
            ':sku'            => $sku,
            ':price'          => $data['price'],
            ':stock_quantity' => $data['stock_quantity']
        ]);

        // Get the ID of the variant we just created
        $variantId = $this->db->lastInsertId();

        // Everything worked
        $this->db->commit();

        // Return the new variant ID
        return $variantId;

    } catch (Exception $e) {

        // If either INSERT fails, undo everything
        if ($this->db->inTransaction()) {
            $this->db->rollBack();
        }

        return false;
    }
}
public function saveProductImage($variantId, $imageUrl, $imageType = 'Front') {

    $query = "
        INSERT INTO product_images
        (
            variant_id,
            image_url,
            image_type
        )
        VALUES
        (
            :variant_id,
            :image_url,
            :image_type
        )
    ";

    $stmt = $this->db->prepare($query);

    return $stmt->execute([
        ':variant_id' => $variantId,
        ':image_url'  => $imageUrl,
        ':image_type' => $imageType
    ]);
}

public function updateProductImage($variantId, $imageUrl) {

    // Check whether this variant already has a Front image
    $checkQuery = "
        SELECT id
        FROM product_images
        WHERE variant_id = :variant_id
        AND image_type = 'Front'
        LIMIT 1
    ";

    $checkStmt = $this->db->prepare($checkQuery);
    $checkStmt->execute([
        ':variant_id' => $variantId
    ]);

    $existingImage = $checkStmt->fetch(PDO::FETCH_ASSOC);

    if ($existingImage) {

        // Replace existing Front image path
        $query = "
            UPDATE product_images
            SET image_url = :image_url
            WHERE id = :id
        ";

        $stmt = $this->db->prepare($query);

        return $stmt->execute([
            ':image_url' => $imageUrl,
            ':id' => $existingImage['id']
        ]);

    } else {

        // Product did not previously have an image
        return $this->saveProductImage(
            $variantId,
            $imageUrl,
            'Front'
        );
    }
}

public function getProductById($productId, $supplierId) {

    $query = "
        SELECT
            p.*,
            pv.id AS variant_id,
            pv.variant_name,
            pv.sku,
            pv.price,
            pv.stock_quantity,
            pi.image_url

        FROM products p

        LEFT JOIN product_variants pv
            ON p.id = pv.product_id

        LEFT JOIN product_images pi
            ON pv.id = pi.variant_id
            AND pi.image_type = 'Front'

        WHERE p.id = :id
        AND p.supplier_id = :supplier_id

        LIMIT 1
    ";

    $stmt = $this->db->prepare($query);

    $stmt->bindParam(':id', $productId, PDO::PARAM_INT);
    $stmt->bindParam(':supplier_id', $supplierId, PDO::PARAM_INT);

    $stmt->execute();

    return $stmt->fetch(PDO::FETCH_ASSOC);
}



public function updateProduct($data) {
    try {
        $this->db->beginTransaction();

        $productLock = $this->db->prepare(
            "SELECT id FROM products
             WHERE id = :id AND supplier_id = :supplier_id
             FOR UPDATE"
        );
        $productLock->execute([
            ':id' => (int)$data['id'],
            ':supplier_id' => (int)$data['supplier_id']
        ]);
        if (!$productLock->fetch(PDO::FETCH_ASSOC)) {
            $this->db->rollBack();
            return false;
        }

        // Only update the variant displayed on the Edit Product form.
        $variantLock = $this->db->prepare(
            "SELECT id, price, stock_quantity
             FROM product_variants
             WHERE id = :variant_id AND product_id = :product_id
             FOR UPDATE"
        );
        $variantLock->execute([
            ':variant_id' => (int)$data['variant_id'],
            ':product_id' => (int)$data['id']
        ]);
        $oldVariant = $variantLock->fetch(PDO::FETCH_ASSOC);
        if (!$oldVariant) {
            $this->db->rollBack();
            return false;
        }

        $updateProduct = $this->db->prepare(
            "UPDATE products SET
                category_id = :category_id,
                name = :name,
                description = :description,
                ingredients = :ingredients,
                nutritional_value = :nutritional_value,
                document_url = :document_url,
                status = :status,
                admin_verification = 'Pending'
             WHERE id = :id AND supplier_id = :supplier_id"
        );
        $updateProduct->execute([
            ':category_id' => (int)$data['category_id'],
            ':name' => $data['name'],
            ':description' => $data['description'],
            ':ingredients' => $data['ingredients'],
            ':nutritional_value' => $data['nutritional_value'],
            ':document_url' => $data['document_url'],
            ':status' => $data['status'],
            ':id' => (int)$data['id'],
            ':supplier_id' => (int)$data['supplier_id']
        ]);

        $newPrice = round((float)$data['price'], 2);
        $newStock = (int)$data['stock_quantity'];
        $oldPrice = (float)$oldVariant['price'];
        $oldStock = (int)$oldVariant['stock_quantity'];

        $updateVariant = $this->db->prepare(
            "UPDATE product_variants
             SET variant_name = :variant_name, price = :price, stock_quantity = :stock
             WHERE id = :variant_id AND product_id = :product_id"
        );
        $updateVariant->execute([
            ':variant_name' => $data['variant_name'],
            ':price' => $newPrice,
            ':stock' => $newStock,
            ':variant_id' => (int)$data['variant_id'],
            ':product_id' => (int)$data['id']
        ]);

        if (abs($oldPrice - $newPrice) >= 0.005) {
            $history = $this->db->prepare(
                "INSERT INTO supplier_price_history
                    (supplier_id, variant_id, old_price, new_price, change_reason)
                 VALUES (:supplier_id, :variant_id, :old_price, :new_price, :reason)"
            );
            $history->execute([
                ':supplier_id' => (int)$data['supplier_id'],
                ':variant_id' => (int)$data['variant_id'],
                ':old_price' => $oldPrice,
                ':new_price' => $newPrice,
                ':reason' => 'Product details updated'
            ]);
        }

        $stockDifference = $newStock - $oldStock;
        if ($stockDifference !== 0) {
            $inventory = $this->db->prepare(
                "INSERT INTO inventory_logs (variant_id, change_amount, reason)
                 VALUES (:variant_id, :change_amount, :reason)"
            );
            $inventory->execute([
                ':variant_id' => (int)$data['variant_id'],
                ':change_amount' => $stockDifference,
                ':reason' => 'Product details updated'
            ]);
        }

        $this->db->commit();
        return true;
    } catch (Throwable $e) {
        if ($this->db->inTransaction()) $this->db->rollBack();
        error_log('Product update failed: ' . $e->getMessage());
        return false;
    }
}

public function deleteProduct($id, $supplierId) {

    $query = "
        DELETE FROM products
        WHERE id = :id
        AND supplier_id = :supplier_id
    ";

    $stmt = $this->db->prepare($query);

    $stmt->bindParam(':id', $id, PDO::PARAM_INT);
    $stmt->bindParam(':supplier_id', $supplierId, PDO::PARAM_INT);

    $stmt->execute();
    return $stmt->rowCount() === 1;
}


    // ============================================================
    // SUPPLIER PRICING AND INVENTORY
    // ============================================================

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
                LIMIT $limit";
        $stmt = $this->db->prepare($sql);
        $stmt->execute([
            ':supplier_id' => (int)$supplierId,
            ':owner_id' => (int)$supplierId
        ]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    // ============================================================
    // SUPPLIER PROMOTIONS
    // ============================================================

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
        $sql = "SELECT pr.*,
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
                 (supplier_id, title, description, promo_code, discount_type,
                  discount_value, buy_quantity, get_quantity, start_date, end_date, is_active)
                 VALUES
                 (:supplier_id, :title, :description, :promo_code, :discount_type,
                  :discount_value, :buy_quantity, :get_quantity, :start_date, :end_date, :is_active)"
            );
            $stmt->execute([
                ':supplier_id' => (int)$supplierId,
                ':title' => $data['title'],
                ':description' => $data['description'] ?: null,
                ':promo_code' => $data['promo_code'] ?: null,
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
            return $promotionId;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            error_log('Create supplier promotion failed: ' . $e->getMessage());
            return false;
        }
    }

    public function updateSupplierPromotion($promotionId, $supplierId, array $data, array $productIds) {
        try {
            $this->db->beginTransaction();
            $stmt = $this->db->prepare(
                "UPDATE promotions SET title = :title, description = :description,
                    promo_code = :promo_code, discount_type = :discount_type,
                    discount_value = :discount_value, buy_quantity = :buy_quantity,
                    get_quantity = :get_quantity, start_date = :start_date,
                    end_date = :end_date, is_active = :is_active
                 WHERE id = :id AND supplier_id = :supplier_id"
            );
            $stmt->execute([
                ':title' => $data['title'],
                ':description' => $data['description'] ?: null,
                ':promo_code' => $data['promo_code'] ?: null,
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
        return $stmt->execute([
            ':is_active' => (int)$isActive,
            ':id' => (int)$promotionId,
            ':supplier_id' => (int)$supplierId
        ]) && $stmt->rowCount() > 0;
    }

    public function deleteSupplierPromotion($promotionId, $supplierId) {
        $stmt = $this->db->prepare(
            "DELETE FROM promotions WHERE id = :id AND supplier_id = :supplier_id"
        );
        $stmt->execute([':id' => (int)$promotionId, ':supplier_id' => (int)$supplierId]);
        return $stmt->rowCount() > 0;
    }

    // ============================================================
    // SUPPLIER VERIFICATION AND DOCUMENTS
    // ============================================================

    public function getSupplierVerificationInfo($supplierId) {
        $stmt = $this->db->prepare(
            "SELECT u.id AS supplier_id, u.name, u.email, u.phone_number,
                    u.account_status, b.company_name, b.business_information,
                    COALESCE(b.verification_status, 'pending') AS verification_status
             FROM users u
             LEFT JOIN brands_companies b ON b.user_id = u.id
             WHERE u.id = :supplier_id AND u.role = 'supplier'
             LIMIT 1"
        );
        $stmt->execute([':supplier_id' => (int)$supplierId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function updateSupplierBusinessInfo($supplierId, $companyName, $businessInformation) {
        $stmt = $this->db->prepare(
            "INSERT INTO brands_companies
                (user_id, company_name, business_information, verification_status)
             VALUES (:user_id, :company_name, :business_information, 'pending')
             ON DUPLICATE KEY UPDATE
                company_name = VALUES(company_name),
                business_information = VALUES(business_information),
                verification_status = 'pending'"
        );
        return $stmt->execute([
            ':user_id' => (int)$supplierId,
            ':company_name' => trim($companyName),
            ':business_information' => trim($businessInformation)
        ]);
    }

    public function getSupplierDocuments($supplierId) {
        $stmt = $this->db->prepare(
            "SELECT id, document_type, original_filename, mime_type, file_size,
                    review_status, admin_note, uploaded_at, reviewed_at
             FROM supplier_documents
             WHERE supplier_id = :supplier_id
             ORDER BY uploaded_at DESC, id DESC"
        );
        $stmt->execute([':supplier_id' => (int)$supplierId]);
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function saveSupplierDocument($supplierId, array $document) {
        $stmt = $this->db->prepare(
            "INSERT INTO supplier_documents
                (supplier_id, document_type, original_filename, stored_filename,
                 mime_type, file_size, review_status)
             VALUES (:supplier_id, :document_type, :original_filename,
                     :stored_filename, :mime_type, :file_size, 'pending')"
        );
        return $stmt->execute([
            ':supplier_id' => (int)$supplierId,
            ':document_type' => $document['document_type'],
            ':original_filename' => $document['original_filename'],
            ':stored_filename' => $document['stored_filename'],
            ':mime_type' => $document['mime_type'],
            ':file_size' => (int)$document['file_size']
        ]);
    }

    public function getSupplierDocument($documentId, $supplierId) {
        $stmt = $this->db->prepare(
            "SELECT * FROM supplier_documents
             WHERE id = :id AND supplier_id = :supplier_id LIMIT 1"
        );
        $stmt->execute([':id' => (int)$documentId, ':supplier_id' => (int)$supplierId]);
        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function deletePendingSupplierDocument($documentId, $supplierId) {
        $document = $this->getSupplierDocument($documentId, $supplierId);
        if (!$document || $document['review_status'] !== 'pending') return false;
        $stmt = $this->db->prepare(
            "DELETE FROM supplier_documents
             WHERE id = :id AND supplier_id = :supplier_id AND review_status = 'pending'"
        );
        $stmt->execute([':id' => (int)$documentId, ':supplier_id' => (int)$supplierId]);
        return $stmt->rowCount() === 1 ? $document : false;
    }

    // ============================================================
    // SUPPLIER ANALYTICS
    // ============================================================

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

public function getProductCategories() {

    $query = "
        SELECT id, name
        FROM product_categories
        ORDER BY name ASC
    ";

    $stmt = $this->db->prepare($query);
    $stmt->execute();

    return $stmt->fetchAll(PDO::FETCH_ASSOC);
}


}
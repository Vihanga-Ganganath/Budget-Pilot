<?php

class Product {
    private $db;

    public function __construct() {
        $this->db = (new Database())->getConnection();
    }
    
    public function getProductsBySupplier($supplierId) {
        $stmt = $this->db->prepare(
            "SELECT * FROM view_supplier_catalog
             WHERE supplier_id = :supplier_id ORDER BY created_at DESC"
        );
        $stmt->bindValue(':supplier_id', $supplierId, PDO::PARAM_INT);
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

    public function getCatalogProducts() {
        return $this->queryCatalogProducts();
    }

    public function getCatalogProduct($id) {
        return $this->queryCatalogProducts($id)[0] ?? null;
    }

    private function queryCatalogProducts($productId = null) {
        if ($productId !== null) {
            $stmt = $this->db->prepare("SELECT * FROM view_catalog_products WHERE id = ?");
            $stmt->execute([$productId]);
        } else {
            $stmt = $this->db->query("
                SELECT * FROM view_catalog_products
                WHERE (status IN ('Active','approved','active') OR status IS NULL OR status = '')
                  AND (admin_verification IN ('Approved','approved') OR admin_verification IS NULL OR admin_verification = '')
                ORDER BY id ASC
            ");
        }
        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Generates a collision-free unique SKU for a product.
     * Format: BP-{CAT}-{6_HEX_CHARS} (e.g., BP-DAI-A4F92C)
     *
     * @param string $category
     * @return string
     */
    public function generateUniqueSku($category = 'GEN') {
        $prefix = strtoupper(substr(preg_replace('/[^A-Za-z0-9]/', '', $category), 0, 3));
        if (empty($prefix)) {
            $prefix = 'GEN';
        }

        do {
            $sku = 'BP-' . $prefix . '-' . strtoupper(bin2hex(random_bytes(3)));
            $stmt = $this->db->prepare("SELECT COUNT(*) FROM products WHERE sku = ?");
            $stmt->execute([$sku]);
            $exists = (int)$stmt->fetchColumn();
        } while ($exists > 0);

        return $sku;
    }

    /**
     * Inserts a new product into the database.
     * Automatically generates a unique SKU and calculates unit_price if needed.
     * Default status is 'pending' awaiting Admin moderation.
     * Note: Duplicate checking logic is omitted as requested.
     *
     * @param array $data Contains supplier_id, name, brand, category, price, size, and optional unit_price
     * @return int|bool Returns the inserted product ID, or false on failure
     */
    public function insertLegacyProduct(array $data) {
        $category = trim($data['category'] ?? 'General');
        $sku = !empty($data['sku']) ? trim($data['sku']) : $this->generateUniqueSku($category);

        $price = (float)($data['price'] ?? 0.00);
        $size = trim($data['size'] ?? '1 unit');

        // Calculate unit_price if not explicitly provided
        if (isset($data['unit_price']) && is_numeric($data['unit_price'])) {
            $unitPrice = (float)$data['unit_price'];
        } else {
            // Extract numeric amount from size (e.g., "500g" -> 500, "1L" -> 1)
            preg_match('/([\d\.]+)/', $size, $matches);
            $sizeNumeric = !empty($matches[1]) ? (float)$matches[1] : 1;
            $unitPrice = $sizeNumeric > 0 ? round($price / $sizeNumeric, 4) : $price;
        }

        $status = in_array(strtolower($data['status'] ?? ''), ['pending', 'approved', 'rejected']) 
            ? strtolower($data['status']) 
            : 'pending';

        // Detect if category_id column exists (for backward compatibility with legacy schema)
        $colCheck = $this->db->query("SHOW COLUMNS FROM products LIKE 'category_id'");
        $hasCategoryId = (bool)$colCheck->fetch();

        if ($hasCategoryId) {
            $categoryId = !empty($data['category_id']) ? (int)$data['category_id'] : 1;
            $query = "
                INSERT INTO products (
                    supplier_id, category_id, sku, name, brand, category, price, size, unit_price, status, created_at
                ) VALUES (
                    :supplier_id, :category_id, :sku, :name, :brand, :category, :price, :size, :unit_price, :status, NOW()
                )
            ";
            $stmt = $this->db->prepare($query);
            $stmt->bindValue(':category_id', $categoryId, PDO::PARAM_INT);
        } else {
            $query = "
                INSERT INTO products (
                    supplier_id, sku, name, brand, category, price, size, unit_price, status, created_at
                ) VALUES (
                    :supplier_id, :sku, :name, :brand, :category, :price, :size, :unit_price, :status, NOW()
                )
            ";
            $stmt = $this->db->prepare($query);
        }

        $stmt->bindValue(':supplier_id', (int)($data['supplier_id'] ?? 0), PDO::PARAM_INT);
        $stmt->bindValue(':sku', $sku, PDO::PARAM_STR);
        $stmt->bindValue(':name', trim($data['name'] ?? ''), PDO::PARAM_STR);
        $stmt->bindValue(':brand', trim($data['brand'] ?? ''), PDO::PARAM_STR);
        $stmt->bindValue(':category', $category, PDO::PARAM_STR);
        $stmt->bindValue(':price', $price);
        $stmt->bindValue(':size', $size, PDO::PARAM_STR);
        $stmt->bindValue(':unit_price', $unitPrice);
        $stmt->bindValue(':status', $status, PDO::PARAM_STR);

        if ($stmt->execute()) {
            return (int)$this->db->lastInsertId();
        }

        return false;
    }

    /**
     * Fetch products filtered by their approval status (e.g., 'pending', 'approved', 'rejected').
     *
     * @param string $status
     * @return array
     */
    public function getProductsByLegacyStatus($status) {
        $status = strtolower(trim($status));
        $query = "
            SELECT * FROM products 
            WHERE status = :status 
            ORDER BY created_at DESC
        ";

        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':status', $status, PDO::PARAM_STR);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /**
     * Admin Logic: Updates product moderation status to 'approved' or 'rejected'.
     *
     * @param int $productId
     * @param string $status 'approved' or 'rejected'
     * @return bool
     */
    public function updateLegacyProductStatus($productId, $status) {
        $status = strtolower(trim($status));
        if (!in_array($status, ['approved', 'rejected', 'pending'])) {
            return false;
        }

        $query = "
            UPDATE products 
            SET status = :status, updated_at = NOW() 
            WHERE id = :id
        ";

        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':status', $status, PDO::PARAM_STR);
        $stmt->bindParam(':id', $productId, PDO::PARAM_INT);

        return $stmt->execute();
    }

    /**
     * Fetch single product by ID.
     *
     * @param int $id
     * @return array|bool
     */
    public function getProductRowById($id) {
        $stmt = $this->db->prepare("SELECT * FROM products WHERE id = :id LIMIT 1");
        $stmt->bindParam(':id', $id, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    /**
     * Fetch all approved products for customer browsing.
     *
     * @return array
     */
    public function getLegacyApprovedProducts() {
        return $this->getProductsByLegacyStatus('approved');
    }

    /**
     * Fetch all products submitted by a specific supplier.
     *
     * @param int $supplierId
     * @return array
     */
    public function getProductRowsBySupplier($supplierId) {
        $stmt = $this->db->prepare("
            SELECT * FROM products 
            WHERE supplier_id = :supplier_id 
            ORDER BY created_at DESC
        ");
        $stmt->bindParam(':supplier_id', $supplierId, PDO::PARAM_INT);
        $stmt->execute();

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}

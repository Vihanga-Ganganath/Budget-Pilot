<?php
require_once APPROOT . '/Models/Shared/PromotionPricingService.php';
require_once APPROOT . '/Models/Customer/ExpenseModel.php';

/**
 * CartModel
 * Manages Module 3: Smart Purchase & Live Cart.
 * Connects cart_items with the products table to calculate real-time live cart value,
 * subtotals, quantities, and item data.
 * Tables used: cart_items, products
 */
class CartModel {
    private $db;

    public function __construct(?PDO $db = null) {
        $this->db = $db ?? (new Database())->getConnection();
    }

    /**
     * Fetch brand alternatives for a product (delegates to RecommendationModel).
     *
     * @param int $product_id
     * @return array
     */
    public function getCartBrandAlternatives($product_id) {
        if (!class_exists('RecommendationModel')) {
            require_once APPROOT . '/Models/Shared/RecommendationModel.php';
        }
        return (new RecommendationModel())->getCartBrandAlternatives($product_id);
    }

    private function canAddProduct(int $product): bool {
        $stmt = $this->db->prepare('SELECT * FROM view_catalog_products WHERE id = ?');
        $stmt->execute([$product]);
        $rows = (new PromotionPricingService($this->db))->priceRows($stmt->fetchAll(PDO::FETCH_ASSOC));
        return !empty($rows[0]['available']);
    }

    /**
     * Add a product to the user's cart.
     * Uses ON DUPLICATE KEY UPDATE so adding an existing product increments quantity.
     *
     * @param int $user_id
     * @param int $product_id
     * @param int $qty
     * @return bool
     */
    public function addItem($user_id, $product_id, $qty = 1) {
        $user_id = (int)$user_id;
        $product_id = (int)$product_id;
        $qty = max(1, (int)$qty);

        if ($user_id <= 0 || $product_id <= 0) {
            return false;
        }

        if (!$this->canAddProduct($product_id)) return false;

        $query = "
            INSERT INTO cart_items (user_id, product_id, quantity, added_at)
            VALUES (:user_id, :product_id, :quantity, NOW())
            ON DUPLICATE KEY UPDATE 
                quantity = quantity + VALUES(quantity),
                added_at = NOW()
        ";

        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
        $stmt->bindParam(':product_id', $product_id, PDO::PARAM_INT);
        $stmt->bindParam(':quantity', $qty, PDO::PARAM_INT);

        return $stmt->execute();
    }

    /**
     * Remove an item from the cart by its cart item ID.
     *
     * @param int $cart_id
     * @return bool
     */
    public function removeItem($cart_id, $user_id) {
        $query = "DELETE FROM cart_items WHERE id = :cart_id AND user_id = :user_id";
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':cart_id', $cart_id, PDO::PARAM_INT);
        $stmt->bindValue(':user_id', (int)$user_id, PDO::PARAM_INT);
        return $stmt->execute();
    }

    /**
     * Update the quantity of a specific cart item.
     * If quantity is <= 0, the item is removed from the cart.
     *
     * @param int $cart_id
     * @param int $qty
     * @return bool
     */
    public function updateQuantity($cart_id, $qty, $user_id) {
        $cart_id = (int)$cart_id;
        $qty = (int)$qty;

        if ($qty <= 0) {
            return $this->removeItem($cart_id, $user_id);
        }

        $query = "UPDATE cart_items SET quantity = :quantity WHERE id = :cart_id AND user_id = :user_id";
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':quantity', $qty, PDO::PARAM_INT);
        $stmt->bindParam(':cart_id', $cart_id, PDO::PARAM_INT);
        $stmt->bindValue(':user_id', (int)$user_id, PDO::PARAM_INT);

        return $stmt->execute();
    }

    /**
     * Swap an existing cart item with a new product.
     * Updates product_id for that specific cart_items row.
     * If the new product is already in the user's cart, merges quantities and removes the old row.
     *
     * @param int $cart_item_id
     * @param int $user_id
     * @param int $new_product_id
     * @return bool
     */
    public function swapCartItem($cart_item_id, $user_id, $new_product_id) {
        $cart_item_id = (int)$cart_item_id;
        $user_id = (int)$user_id;
        $new_product_id = (int)$new_product_id;

        if ($cart_item_id <= 0 || $user_id <= 0 || $new_product_id <= 0) {
            return false;
        }

        // 1. Fetch current cart item and verify ownership
        $stmt = $this->db->prepare("SELECT id, user_id, product_id, quantity FROM cart_items WHERE id = ? AND user_id = ?");
        $stmt->execute([$cart_item_id, $user_id]);
        $currentItem = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$currentItem) {
            return false;
        }

        // If swapping to the same product, nothing needs to change
        if ((int)$currentItem['product_id'] === $new_product_id) {
            return true;
        }

        $currentQty = (int)$currentItem['quantity'];
        if (!$this->canAddProduct($new_product_id)) return false;

        // Check if new product is already present in user's cart
        $stmtExisting = $this->db->prepare("SELECT id, quantity FROM cart_items WHERE user_id = ? AND product_id = ? AND id != ?");
        $stmtExisting->execute([$user_id, $new_product_id, $cart_item_id]);
        $existing = $stmtExisting->fetch(PDO::FETCH_ASSOC);

        if ($existing) {
            // Merge quantities into existing row and delete old row
            $mergedQty = (int)$existing['quantity'] + $currentQty;
            $updateStmt = $this->db->prepare("UPDATE cart_items SET quantity = ?, added_at = NOW() WHERE id = ?");
            $updateStmt->execute([$mergedQty, $existing['id']]);

            $delStmt = $this->db->prepare("DELETE FROM cart_items WHERE id = ?");
            return $delStmt->execute([$cart_item_id]);
        } else {
            // Update product_id of the current cart item
            $updateStmt = $this->db->prepare("UPDATE cart_items SET product_id = ?, added_at = NOW() WHERE id = ?");
            return $updateStmt->execute([$new_product_id, $cart_item_id]);
        }
    }

    /**
     * Clear all cart items for a given user.
     *
     * @param int $user_id
     * @return bool
     */
    public function clearCart($user_id) {
        $query = "DELETE FROM cart_items WHERE user_id = :user_id";
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':user_id', $user_id, PDO::PARAM_INT);
        return $stmt->execute();
    }

    public function getTotalCartValue($user_id) {
        return $this->getUserCartDetails($user_id)['subtotal'];
    }

    public function getUserCartDetails($user_id, bool $lock = false) {
        $stmt = $this->db->prepare("SELECT c.id AS cart_id, c.product_id, c.quantity, c.user_id,
                c.added_at, p.*, p.name AS product_name
            FROM cart_items c JOIN view_catalog_products p ON p.id = c.product_id
            WHERE c.user_id = ? ORDER BY c.id DESC" . ($lock ? ' FOR UPDATE' : ''));
        $stmt->execute([(int)$user_id]);
        $items = (new PromotionPricingService($this->db))->priceRows($stmt->fetchAll(PDO::FETCH_ASSOC), $lock);
        $snapshot = [];
        $available = true;
        foreach ($items as &$item) {
            $item['id'] = $item['cart_id'];
            $available = $available && $item['available'];
            $snapshot[] = [$item['cart_id'], $item['product_id'], $item['variant_id'], $item['quantity'],
                $item['original_price'], $item['promotion_id'], $item['discount_total'], $item['item_subtotal']];
        }
        unset($item);
        return [
            'items' => $items, 'total_items' => count($items), 'available' => $available,
            'subtotal' => round(array_sum(array_column($items, 'item_subtotal')), 2),
            'original' => round(array_sum(array_column($items, 'original_total')), 2),
            'discount' => round(array_sum(array_column($items, 'discount_total')), 2),
            'revision' => hash('sha256', json_encode($snapshot, JSON_THROW_ON_ERROR))
        ];
    }

    // Reprice while holding the user's cart rows. A stale review never writes
    // an expense or clears the cart, even when the browser submits an old tab.
    public function checkout(int $user, int $household, string $reviewed): float {
        $this->db->beginTransaction();
        try {
            $owner = $this->db->prepare("SELECT id FROM users WHERE id = ? AND household_id = ?
                AND role = 'customer' FOR UPDATE");
            $owner->execute([$user, $household]);
            if (!$owner->fetchColumn()) throw new DomainException('Refresh your household before checkout.');

            $cart = $this->getUserCartDetails($user, true);
            if (!$cart['items']) throw new DomainException('Your cart is empty.');
            if (!$cart['available']) throw new DomainException('A product is unavailable. Review your cart.');
            if (!hash_equals($cart['revision'], $reviewed)) {
                throw new DomainException('Your cart, prices or promotions changed. Review the updated total and confirm checkout again.');
            }
            (new ExpenseModel($this->db))->recordGroceryCheckout($user, $household, $cart);
            $this->clearCart($user);
            $this->db->commit();
            return $cart['subtotal'];
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }
}

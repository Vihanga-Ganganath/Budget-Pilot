<?php
require_once APPROOT . '/Models/Customer/CartModel.php';
require_once APPROOT . '/Models/Customer/ShoppingListModel.php';
require_once APPROOT . '/Models/Customer/BudgetModel.php';
require_once APPROOT . '/Models/Customer/ExpenseModel.php';
require_once APPROOT . '/Models/Shared/RecommendationModel.php';

class CartController extends Controller {
    private $cartModel;
    private $lists;
    private $budgetModel;
    private $expenseModel;
    private $recommendationModel;

    public function __construct() {
        $db = (new Database())->getConnection();
        $this->cartModel = new CartModel($db);
        $this->lists = new ShoppingListModel($db);
        $this->budgetModel = new BudgetModel();
        $this->expenseModel = new ExpenseModel();
        $this->recommendationModel = new RecommendationModel();
    }

    public function index() {
        $householdId = $this->requireShopper();

        $userId = (int)$_SESSION['user_id'];
        $currentMonth = date('Y-m-01');

        // 1. Fetch user's active cart details and live cart value from CartModel (JOIN with products)
        $cartDetails = $this->cartModel->getUserCartDetails($userId);
        $totalCartValue = $cartDetails['subtotal'];
        // A separate server-side review per tab prevents an older tab confirming a new price.
        $key = bin2hex(random_bytes(16));
        $_SESSION['cart_reviews'][$key] = [
            'user' => $userId, 'household' => (int)$householdId, 'revision' => $cartDetails['revision']
        ];
        $_SESSION['cart_reviews'] = array_slice($_SESSION['cart_reviews'], -10, null, true);

        // 2. Fetch the user's allocated "Grocery Budget" from BudgetModel
        $groceryBudget = $this->budgetModel->getBudgetByCategory($userId, 'Grocery', $currentMonth, $householdId);
        if ($groceryBudget <= 0.00) {
            $groceryBudget = $this->budgetModel->getGroceryBudget($householdId);
        }

        // 3. Fetch total Grocery expenses already spent this month from ExpenseModel
        $spentGrocery = $this->expenseModel->getTotalExpensesByCategory($userId, 'Grocery', date('Y-m'), $householdId);

        $remainingBudget = round($groceryBudget - $spentGrocery - $totalCartValue, 2);
        $is_budget_exceeded = $remainingBudget < 0;
        $budgetPercentage = $groceryBudget > 0
            ? round((($spentGrocery + $totalCartValue) / $groceryBudget) * 100)
            : (($spentGrocery + $totalCartValue) > 0 ? 100 : 0);
        $matches = $this->recommendationModel->alternativesFor($cartDetails['items']);
        $totalPotentialSavings = 0.00;

        foreach ($cartDetails['items'] as &$item) {
            $productId = (int)$item['product_id'];

            // Fetch brand alternatives sorted by effective price ASC
            $alts = $matches[$productId] ?? [];

            $hasCheaper = false;
            $maxSavings = 0.00;

            foreach ($alts as $alt) {
                $saving = (float)($alt['total_saving'] ?? 0.00);
                if ($saving > 0) {
                    $hasCheaper = true;
                    if ($saving > $maxSavings) {
                        $maxSavings = $saving;
                    }
                }
            }

            $item['alternatives'] = $alts;
            $item['has_cheaper']  = $hasCheaper;
            $item['max_savings']  = $maxSavings;

            $totalPotentialSavings += $maxSavings;
        }
        unset($item);

        $data = [
            'lists' => $this->lists->feed($userId, (int)$householdId),
            'cart_items'          => $cartDetails['items'] ?? [],
            'subtotal'            => $totalCartValue,
            'total_items'         => $cartDetails['total_items'] ?? 0,
            'grocery_budget'      => $groceryBudget,
            'spent_grocery'       => $spentGrocery,
            'remaining_budget'    => $remainingBudget,
            'is_budget_exceeded'  => $is_budget_exceeded,
            'budget_percentage'   => $budgetPercentage,
            'review'              => $key,
            'available'           => $cartDetails['available'],
            'original'            => $cartDetails['original'],
            'discount'            => $cartDetails['discount'],
            'potential_savings'   => round($totalPotentialSavings, 2),
            'flash_message'       => Flash::pull('cart_flash'),
            'flash_type'          => Flash::pull('cart_flash_type', 'success')
        ];


        $this->view('customer/cart', $data);
    }

    /**
     * Add an item to the cart using standard HTML POST form submission (Post-Redirect-Get).
     *
     * @param int|null $productId
     */
    public function add($productId = null) {
        $userId = $this->requireCartPost();
        $productId = (int)($productId ?? $_POST['product_id'] ?? 0);
        $quantity = max(1, (int)($_POST['quantity'] ?? 1));

        if ($productId > 0 && $this->cartModel->addItem($userId, $productId, $quantity)) {
            Flash::set('cart_flash', 'Item added to your cart.', 'success');
        } else {
            Flash::set('cart_flash', 'This product is unavailable.', 'error');
        }

        // Post-Redirect-Get: Redirect user back to Grocery Catalog page instead of /cart
        Redirect::to('customer/grocery');
    }

    /**
     * Alias for add()
     *
     * @param int|null $productId
     */
    public function addToCart($productId = null) {
        return $this->add($productId);
    }

    /**
     * Swap a cart item with a brand alternative.
     * Handles standard POST form submissions (Post-Redirect-Get pattern).
     */
    public function swap() {
        $userId = $this->requireCartPost();
        $cartItemId = (int)($_POST['cart_item_id'] ?? $_POST['cart_id'] ?? 0);
        $newProductId = (int)($_POST['new_product_id'] ?? $_POST['alternative_product_id'] ?? 0);

        if ($cartItemId > 0 && $newProductId > 0) {
            $swapped = $this->cartModel->swapCartItem($cartItemId, $userId, $newProductId);
            if ($swapped) {
                Flash::set('cart_flash', 'Swapped to cheaper brand successfully!', 'success');
            } else {
                Flash::set('cart_flash', 'Could not swap item. Please try again.', 'error');
            }
        } else {
            Flash::set('cart_flash', 'Invalid swap request.', 'error');
        }

        Redirect::to('customer/cart');
    }

    /**
     * Alias for swap() for backwards compatibility.
     */
    public function switchAlternative() {
        return $this->swap();
    }

    /**
     * Remove an item from the cart.
     *
     * @param int|null $cartId
     */
    public function remove($cartId = null) {
        $userId = $this->requireCartPost();
        $cartId = (int)($cartId ?? $_POST['cart_id'] ?? $_GET['cart_id'] ?? 0);
        if ($cartId > 0) {
            $this->cartModel->removeItem($cartId, $userId);
            Flash::set('cart_flash', 'Item removed from your cart.', 'info');
        }

        Redirect::to('cart');
    }

    /**
     * Update quantity of an item in the cart.
     */
    public function update() {
        $userId = $this->requireCartPost();
        $cartId = (int)($_POST['cart_id'] ?? 0);
        $quantity = (int)($_POST['quantity'] ?? 1);
        if ($cartId > 0) $this->cartModel->updateQuantity($cartId, $quantity, $userId);
        Redirect::to('cart');
    }

    /**
     * Clear all items from the current user's cart.
     */
    public function clear() {
        $userId = $this->requireCartPost();
        $this->cartModel->clearCart($userId);

        Redirect::to('cart');
    }

    // The cart is for the head and members. Viewers can browse products only.
    private function requireShopper(): int {
        $household = CustomerSession::requireHousehold();
        if (!CustomerSession::canSpend()) {
            Flash::set('cart_flash', 'You have view-only access, so you cannot use the cart.', 'error');
            Redirect::to('customer/grocery');
        }
        return $household;
    }

    private function requireCartPost(): int {
        $this->requireShopper();
        $user = CustomerSession::requireCustomer();
        if ($_SERVER['REQUEST_METHOD'] !== 'POST' || empty($_SESSION['cart_csrf'])
            || !is_string($_POST['cart_csrf'] ?? null)
            || !hash_equals($_SESSION['cart_csrf'], $_POST['cart_csrf'])) {
            Flash::set('cart_flash', 'Refresh the cart and try again.', 'error');
            Redirect::to('cart');
        }
        return $user;
    }

    public function savedList() {
        $user = $this->requireCartPost();
        try {
            $message = $this->lists->change($user, (int)($_SESSION['household_id'] ?? 0), $_POST);
            Flash::set('cart_flash', $message, 'success');
        } catch (DomainException $e) {
            Flash::set('cart_flash', $e->getMessage(), 'error');
        } catch (PDOException $e) {
            error_log('Saved list operation failed: ' . $e->getCode());
            Flash::set('cart_flash', 'Could not update the list. Please try again.', 'error');
        }
        Redirect::to('customer/cart');
    }

    public function checkout() {
        $user = $this->requireCartPost();
        $household = (int)($_SESSION['household_id'] ?? 0);
        $key = $_POST['review'] ?? '';
        $review = is_string($key) ? ($_SESSION['cart_reviews'][$key] ?? null) : null;
        if (!$review || $review['user'] !== $user || $review['household'] !== $household) {
            Flash::set('cart_flash', 'Review your latest cart before checkout.', 'error');
            Redirect::to('cart');
        }
        unset($_SESSION['cart_reviews'][$key]);
        try {
            $total = $this->cartModel->checkout($user, $household, $review['revision']);
            Flash::set('cart_flash', 'Order completed. ' . formatMoney($total) . ' recorded as a Grocery expense.', 'success');
        } catch (DomainException $e) {
            Flash::set('cart_flash', $e->getMessage(), 'error');
        } catch (PDOException $e) {
            error_log('Checkout failed: ' . $e->getCode());
            Flash::set('cart_flash', 'Checkout failed. Please review your cart and try again.', 'error');
        }
        Redirect::to('cart');
    }
}

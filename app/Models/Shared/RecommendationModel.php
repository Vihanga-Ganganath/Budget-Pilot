<?php
require_once APPROOT . '/Models/Shared/PromotionPricingService.php';

class RecommendationModel {
    private $db;

    public function __construct() {
        $this->db = (new Database())->getConnection();
    }

    // Load matching groups/categories once for the whole cart. Each potential
    // swap is priced for the requested quantity, including bundle thresholds.
    public function alternativesFor(array $items): array {
        if (!$items) return [];
        $groups = $categories = [];
        foreach ($items as $item) {
            $group = trim($item['product_group'] ?? '');
            if ($group !== '') $groups[] = $group;
            else $categories[] = $item['category'] ?: $item['category_name'];
        }
        $filters = $params = [];
        foreach (['product_group' => $groups, 'COALESCE(NULLIF(category, \'\'), category_name)' => $categories] as $column => $values) {
            if (!$values) continue;
            $values = array_unique($values);
            $filters[] = $column . ' IN (' . implode(',', array_fill(0, count($values), '?')) . ')';
            $params = array_merge($params, $values);
        }
        $stmt = $this->db->prepare("SELECT * FROM view_catalog_products WHERE status = 'Active'
            AND admin_verification = 'Approved' AND (" . implode(' OR ', $filters) . ')');
        $stmt->execute($params);
        $pool = (new PromotionPricingService($this->db))->priceRows($stmt->fetchAll(PDO::FETCH_ASSOC));
        $results = [];
        foreach ($items as $item) {
            $id = (int)($item['product_id'] ?? $item['id']);
            $qty = (int)$item['quantity'];
            $group = trim($item['product_group'] ?? '');
            $category = $item['category'] ?: $item['category_name'];
            $matches = [];
            foreach ($pool as $candidate) {
                if ((int)$candidate['id'] === $id || !$candidate['available']) continue;
                if ($group !== '') {
                    if (strcasecmp($group, trim($candidate['product_group'] ?? '')) !== 0) continue;
                } elseif (strcasecmp($category, $candidate['category'] ?: $candidate['category_name']) !== 0) {
                    continue;
                }
                $row = PromotionPricingService::quote($candidate, $qty);
                if ($row['unit_label'] !== $item['unit_label']) continue;
                $row['original_product_id'] = $id;
                $row['original_product_name'] = $item['name'];
                $row['original_brand'] = $item['brand_name'];
                $row['original_unit_price'] = $item['unit_price'];
                $row['price_difference'] = round($item['final_price'] - $row['final_price'], 2);
                $row['unit_savings'] = round($item['unit_price'] - $row['unit_price'], 2);
                $row['percent_cheaper'] = $item['unit_price'] > 0 ? round($row['unit_savings'] * 100 / $item['unit_price'], 1) : 0;
                $row['saving_per_unit'] = max(0, $row['price_difference']);
                $row['total_saving'] = max(0, round($item['item_subtotal'] - $row['item_subtotal'], 2));
                $row['is_cheaper'] = $row['unit_savings'] > 0;
                $row['is_cheapest'] = false;
                $matches[] = $row;
            }
            usort($matches, static fn($a, $b) => [$a['unit_price'], $a['item_subtotal'], $a['id']]
                <=> [$b['unit_price'], $b['item_subtotal'], $b['id']]);
            if ($matches) $matches[0]['is_cheapest'] = $matches[0]['is_cheaper'];
            $results[$id] = $matches;
        }
        return $results;
    }

    public function getCartBrandAlternatives($product_id, $quantity = 1, $category = null) {
        $stmt = $this->db->prepare('SELECT * FROM view_catalog_products WHERE id = ?');
        $stmt->execute([(int)$product_id]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) return [];
        if ($category) $row['category'] = $category;
        $row['quantity'] = max(1, (int)$quantity);
        $items = (new PromotionPricingService($this->db))->priceRows([$row]);
        return $this->alternativesFor($items)[(int)$product_id] ?? [];
    }

    public function getCheaperAlternatives($product_id, $category = null) {
        return array_values(array_filter($this->getCartBrandAlternatives($product_id, 1, $category),
            static fn($row) => $row['is_cheaper'] && $row['brand_name'] !== $row['original_brand']));
    }

    public function getTopCheaperAlternative($product_id, $category = null) {
        return $this->getCheaperAlternatives($product_id, $category)[0] ?? null;
    }

    public function getRecommendationsForCart(array $cartItems) {
        $result = [];
        $priced = array_filter($cartItems, static fn($item) => isset($item['final_price'], $item['unit_label']));
        $matches = $this->alternativesFor($priced);
        foreach ($cartItems as $item) {
            $id = $item['product_id'];
            $options = $matches[$id] ?? $this->getCartBrandAlternatives($id, $item['quantity'] ?? 1);
            $alts = array_values(array_filter($options, static fn($row) => $row['is_cheaper']));
            if ($alts) $result[$id] = ['original_item' => $item, 'alternatives' => $alts, 'best_deal' => $alts[0]];
        }
        return $result;
    }

    public function calculatePotentialCartSavings(array $cartItems) {
        $total = 0;
        foreach ($this->getRecommendationsForCart($cartItems) as $rec) $total += $rec['best_deal']['total_saving'];
        return round($total, 2);
    }
}

<?php
/**
 * Prices one batch against the database clock. The cart has one line per
 * product (no variant selector), so use the same visible pack on every page.
 */
final class PromotionPricingService {
    private $db;

    public function __construct(PDO $db) {
        $this->db = $db;
    }

    public function priceRows(array $rows, bool $lock = false): array {
        if (!$rows) return [];
        $ids = array_values(array_unique(array_column($rows, 'id')));
        $in = implode(',', array_fill(0, count($ids), '?'));
        $suffix = $lock ? ' FOR UPDATE' : '';

        // Match the catalog's MAX(price) convention, preferring visible variants.
        $stmt = $this->db->prepare("SELECT product_id, id, variant_name, price, is_hidden
            FROM product_variants WHERE product_id IN ($in)
            ORDER BY product_id, COALESCE(is_hidden, 0), price DESC, id" . $suffix);
        $stmt->execute($ids);
        $packs = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $pack) {
            $packs[$pack['product_id']] ??= $pack;
        }

        $stmt = $this->db->prepare("SELECT pp.product_id, pr.id, pr.title, pr.discount_type,
                   pr.discount_value, pr.buy_quantity, pr.get_quantity
            FROM promotion_products pp
            JOIN products p ON p.id = pp.product_id
            JOIN promotions pr ON pr.id = pp.promotion_id AND pr.supplier_id = p.supplier_id
            WHERE pp.product_id IN ($in) AND pr.is_active = 1
              AND NOW() BETWEEN pr.start_date AND pr.end_date
            ORDER BY pr.id" . $suffix);
        $stmt->execute($ids);
        $offers = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $offer) {
            $offers[$offer['product_id']][] = $offer;
        }

        foreach ($rows as &$row) {
            $pack = $packs[$row['id']] ?? null;
            $row['variant_id'] = $pack['id'] ?? null;
            $row['variant_name'] = $pack['variant_name'] ?? $row['variant_name'] ?? '1 unit';
            $approved = $row['status'] === 'Active' && $row['admin_verification'] === 'Approved';
            $row['available'] = $approved && empty($pack['is_hidden']);
            $row['original_price'] = (float)($pack['price'] ?? $row['price']);
            $row['offers'] = $approved ? ($offers[$row['id']] ?? []) : [];
            $row = self::quote($row, (int)($row['quantity'] ?? 1));
        }
        unset($row);
        return $rows;
    }

    public static function quote(array $row, int $qty): array {
        $qty = max(1, $qty);
        $cents = max(0, (int)round($row['original_price'] * 100));
        $gross = $cents * $qty;
        $best = 0;
        $winner = null;
        $label = null;
        // Highest saving wins. SQL orders ties by the lowest promotion ID.
        foreach ($row['offers'] as $offer) {
            $value = (float)$offer['discount_value'];
            switch ($offer['discount_type']) {
                case 'percentage':
                    $saving = (int)round($cents * min(100, $value) / 100) * $qty;
                    $badge = '-' . $value . '%';
                    break;
                case 'fixed_amount':
                    $saving = (int)round($value * 100) * $qty;
                    $badge = formatMoney($value) . ' OFF';
                    break;
                case 'buy_x_get_y':
                    $buy = (int)$offer['buy_quantity'];
                    $get = (int)$offer['get_quantity'];
                    $bundle = $buy + $get;
                    if ($buy < 1 || $get < 1) continue 2;
                    // Quantity includes the free packs. Advertise the threshold even at qty 1.
                    $saving = intdiv($qty, $bundle) * $get * $cents;
                    $badge = "Buy $buy Get $get";
                    break;
                default:
                    continue 2;
            }
            $saving = min($gross, $saving);
            if ($saving > $best || (!$winner && !$saving && $offer['discount_type'] === 'buy_x_get_y')) {
                $winner = $offer;
                $best = $saving;
                $label = $badge;
            }
        }
        // A bundle's average pack price may have fractional cents. Sum exact line totals.
        $net = $gross - $best;
        $row['quantity'] = $qty;
        $row['original_total'] = $gross / 100;
        $row['discount_total'] = $best / 100;
        $row['item_subtotal'] = $net / 100;
        $row['discount_amount'] = round($best / $qty / 100, 2);
        $row['price'] = $row['final_price'] = round($net / $qty / 100, 2);
        $row['promotion_id'] = $winner['id'] ?? null;
        $row['promotion_name'] = $winner['title'] ?? null;
        $row['discount_label'] = $label;
        $row['bundle_size'] = ($winner['discount_type'] ?? '') === 'buy_x_get_y'
            ? (int)$winner['buy_quantity'] + (int)$winner['get_quantity'] : null;

        // Normalize weight and volume to comparable kg / L prices.
        $row['base_unit_price'] ??= (float)($row['unit_price'] ?? 0);
        $row['unit_label'] = 'unit';
        $unit = $row['base_unit_price'] > 0 && $cents ? $row['base_unit_price'] * $net / $gross : $net / $qty / 100;
        foreach ([$row['variant_name'], $row['size'] ?? ''] as $size) {
            if (!preg_match('/(\d+(?:\.\d+)?)\s*(kg|g|ml|l)\b/i', $size, $matches) || $matches[1] <= 0) continue;
            $measure = strtolower($matches[2]);
            $row['unit_label'] = in_array($measure, ['kg', 'g'], true) ? 'kg' : 'L';
            $unit = $net / $qty / 100 / (float)$matches[1] * (in_array($measure, ['g', 'ml'], true) ? 1000 : 1);
            break;
        }
        $row['unit_price'] = $row['effective_price'] = round($unit, 2);
        return $row;
    }
}

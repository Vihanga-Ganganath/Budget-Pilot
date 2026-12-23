<?php
require_once APPROOT . '/Models/Customer/CartModel.php';

final class ShoppingListModel {
    private PDO $db;

    public function __construct(PDO $db) {
        $this->db = $db;
    }

    private function run(string $sql, array $args): PDOStatement {
        $statement = $this->db->prepare($sql);
        $statement->execute($args);
        return $statement;
    }

    // The same membership and grant checks apply to the feed and to loading a list.
    private const ACCESS = " FROM shopping_lists l
        JOIN users owner_user ON owner_user.id = l.created_by_user_id
            AND owner_user.household_id = l.household_id
            AND owner_user.role = 'customer' AND owner_user.account_status = 'active'
        JOIN users viewer ON viewer.id = ? AND viewer.household_id = l.household_id
            AND viewer.role = 'customer' AND viewer.account_status = 'active'
        LEFT JOIN shopping_list_shares grant_row ON grant_row.list_id = l.id
            AND grant_row.shared_by_user_id = owner_user.id AND grant_row.shared_with_user_id = viewer.id ";

    private const VISIBLE = " WHERE l.household_id = ? AND l.status = 'active'
        AND (viewer.id = owner_user.id OR grant_row.list_id IS NOT NULL) ";

    public function feed(int $user, int $household): array {
        $feed = ['mine' => [], 'received' => [], 'members' => []];
        if ($household <= 0) return $feed;

        $rows = $this->run("SELECT l.id, l.name, owner_user.name AS owner_name, l.created_by_user_id,
                p.name AS product_name, i.quantity" . self::ACCESS . "
            LEFT JOIN shopping_list_items i ON i.shopping_list_id = l.id
            LEFT JOIN products p ON p.id = i.product_id" . self::VISIBLE . "
            ORDER BY l.updated_at DESC, l.id DESC, i.id", [$user, $household]);
        foreach ($rows as $row) {
            $section = (int)$row['created_by_user_id'] === $user ? 'mine' : 'received';
            $id = $row['id'];
            $feed[$section][$id] ??= [
                'name' => $row['name'], 'owner' => $row['owner_name'], 'items' => [], 'recipients' => []
            ];
            if ($row['product_name'] !== null) {
                $feed[$section][$id]['items'][] = [$row['product_name'], (int)$row['quantity']];
            }
        }
        if (!$feed['mine']) return $feed;

        $members = $this->run("SELECT m.id, m.name, l.id AS list_id
            FROM users m
            JOIN users u ON u.id = ? AND u.household_id = m.household_id
                AND u.role = 'customer' AND u.account_status = 'active'
            LEFT JOIN shopping_list_shares s ON s.shared_with_user_id = m.id AND s.shared_by_user_id = u.id
            LEFT JOIN shopping_lists l ON l.id = s.list_id AND l.created_by_user_id = u.id
                AND l.household_id = u.household_id AND l.status = 'active'
            WHERE m.household_id = ? AND m.id <> u.id AND m.role = 'customer' AND m.account_status = 'active'
            ORDER BY m.name, m.id", [$user, $household]);
        foreach ($members as $member) {
            $id = $member['id'];
            $label = $member['name'] . ' (#' . $id . ')';
            $feed['members'][$id] = $label;
            if (isset($feed['mine'][$member['list_id']])) {
                $feed['mine'][$member['list_id']]['recipients'][$id] = $label;
            }
        }
        return $feed;
    }

    public function change(int $user, int $household, array $input): string {
        $action = $input['action'] ?? '';
        $id = filter_var($input['list_id'] ?? null, FILTER_VALIDATE_INT);
        $name = is_string($input['name'] ?? null) ? trim($input['name']) : '';
        if (in_array($action, ['save', 'rename'], true) && ($name === '' || mb_strlen($name) > 150)) {
            throw new DomainException('Enter a list name with up to 150 characters.');
        }
        $this->db->beginTransaction();
        try {
            $actor = $this->run("SELECT id FROM users WHERE id = ? AND household_id = ?
                AND role = 'customer' AND account_status = 'active' FOR UPDATE", [$user, $household]);
            if ($household <= 0 || !$actor->fetchColumn()) {
                throw new DomainException('Please refresh your household session.');
            }

            if ($action === 'save') {
                $cart = (new CartModel($this->db))->getUserCartDetails($user, true);
                if (!$cart['items']) throw new DomainException('Add items before saving a list.');
                $this->run('INSERT INTO shopping_lists (household_id, created_by_user_id, name) VALUES (?, ?, ?)',
                    [$household, $user, $name]);
                $list = (int)$this->db->lastInsertId();
                $insert = $this->db->prepare('INSERT INTO shopping_list_items
                    (shopping_list_id, product_id, quantity, added_price) VALUES (?, ?, ?, ?)');
                foreach ($cart['items'] as $item) {
                    $insert->execute([$list, $item['product_id'], $item['quantity'], $item['final_price']]);
                }
                $message = 'Cart saved as a private list.';
            } else {
                $owner = $this->run('SELECT l.created_by_user_id' . self::ACCESS . self::VISIBLE .
                    ' AND l.id = ? FOR UPDATE', [$user, $household, $id])->fetchColumn();
                if (!$owner || ($action !== 'load' && (int)$owner !== $user)) {
                    throw new DomainException('You do not have access to this list action.');
                }
                switch ($action) {
                    case 'rename':
                        $this->run('UPDATE shopping_lists SET name = ? WHERE id = ? AND created_by_user_id = ?',
                            [$name, $id, $user]);
                        $message = 'List renamed.';
                        break;
                    case 'delete':
                        $this->run('DELETE FROM shopping_lists WHERE id = ? AND created_by_user_id = ?', [$id, $user]);
                        $message = 'List deleted.';
                        break;
                    case 'share':
                        $this->share($id, $user, $household, $input['members'] ?? []);
                        $message = 'Sharing preferences saved.';
                        break;
                    case 'load':
                        $this->load($id, $user);
                        $message = 'List added to your cart at current prices.';
                        break;
                    default:
                        throw new DomainException('Unknown list action.');
                }
            }
            $this->db->commit();
            return $message;
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    private function share(int $id, int $user, int $household, $members): void {
        if (!is_array($members)) throw new DomainException('Invalid selection.');
        $selected = [];
        foreach ($members as $value) {
            $member = filter_var($value, FILTER_VALIDATE_INT);
            if (!$member || $member < 1 || $member === $user) throw new DomainException('Invalid member.');
            $selected[$member] = $member;
        }
        if ($selected) {
            $marks = implode(',', array_fill(0, count($selected), '?'));
            $eligible = $this->run("SELECT id FROM users WHERE household_id = ? AND role = 'customer'
                AND account_status = 'active' AND id IN ($marks) FOR UPDATE",
                array_merge([$household], array_values($selected)))->fetchAll(PDO::FETCH_COLUMN);
            if (count($eligible) !== count($selected)) {
                throw new DomainException('Choose only active members of your household.');
            }
        }
        $existing = $this->run('SELECT shared_with_user_id FROM shopping_list_shares WHERE list_id = ? FOR UPDATE',
            [$id])->fetchAll(PDO::FETCH_COLUMN);
        foreach (array_diff($existing, $selected) as $member) {
            $this->run('DELETE FROM shopping_list_shares WHERE list_id = ? AND shared_with_user_id = ?', [$id, $member]);
        }
        foreach (array_diff($selected, $existing) as $member) {
            $this->run('INSERT INTO shopping_list_shares (list_id, shared_with_user_id, shared_by_user_id)
                VALUES (?, ?, ?)', [$id, $member, $user]);
        }
    }

    private function load(int $id, int $user): void {
        $items = $this->run('SELECT product_id, quantity FROM shopping_list_items WHERE shopping_list_id = ? FOR UPDATE',
            [$id])->fetchAll(PDO::FETCH_ASSOC);
        if (!$items) throw new DomainException('This list is empty.');
        // Merge quantities only. The existing cart resolves current offers on the combined quantity.
        $cart = new CartModel($this->db);
        foreach ($items as $item) {
            if (!$cart->addItem($user, $item['product_id'], $item['quantity'])) {
                throw new DomainException('A product is unavailable. Your cart was left unchanged.');
            }
        }
    }
}


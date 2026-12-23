<?php
require_once APPROOT . '/Models/Shared/Notification.php';
class AdminProductModeration
{
    private PDO $db;
    public function __construct()
    {
        $this->db = (new Database())->getConnection();
    }
    private function conditions(string $search, string $status, int $category, bool $incomplete): array
    {
        $where = [];
        $params = [];
        if ($search !== '') {
            $where[] = "(p.name LIKE :search OR EXISTS (SELECT 1 FROM product_variants v WHERE v.product_id=p.id AND v.sku LIKE :sku))";
            $params[':search'] = '%' . $search . '%';
            $params[':sku'] = '%' . $search . '%';
        }
        if (in_array($status, ['Pending', 'Approved', 'Rejected'], true)) {
            $where[] = "p.admin_verification=:status";
            $params[':status'] = $status;
        }
        if ($category > 0) {
            $where[] = "p.category_id=:category";
            $params[':category'] = $category;
        }
        if ($incomplete) {
            $where[] = "(TRIM(COALESCE(p.name,''))='' OR TRIM(COALESCE(p.description,''))='' OR p.valid_variants = 0)";
        }
        return [$where ? ' WHERE ' . implode(' AND ', $where) : '', $params];
    }
    private function execute(string $sql, array $params = []): PDOStatement
    {
        $stmt = $this->db->prepare($sql);
        foreach ($params as $key => $value) $stmt->bindValue($key, $value, is_int($value) ? PDO::PARAM_INT : PDO::PARAM_STR);
        $stmt->execute();
        return $stmt;
    }
    public function stats(): array
    {
        $row = $this->db->query("SELECT COUNT(*) total, COALESCE(SUM(admin_verification='Pending'),0) pending, COALESCE(SUM(admin_verification='Approved'),0) approved, COALESCE(SUM(admin_verification='Rejected'),0) rejected FROM products")->fetch(PDO::FETCH_ASSOC);
        $row['incomplete'] = (int)$this->db->query("SELECT COUNT(*) FROM view_admin_product_moderation p WHERE TRIM(COALESCE(p.name,''))='' OR TRIM(COALESCE(p.description,''))='' OR p.valid_variants = 0")->fetchColumn();
        return $row;
    }
    public function categories(): array
    {
        return $this->db->query("SELECT id,name FROM product_categories ORDER BY name")->fetchAll(PDO::FETCH_ASSOC);
    }
    public function listing(string $search, string $status, int $category, bool $incomplete, string $sort, int $page, int $limit = 10): array
    {
        [$where, $params] = $this->conditions($search, $status, $category, $incomplete);
        $total = (int)$this->execute("SELECT COUNT(*) FROM view_admin_product_moderation p" . $where, $params)->fetchColumn();
        $pages = max(1, (int)ceil($total / $limit));
        $page = min(max(1, $page), $pages);
        $order = $sort === 'oldest' ? 'p.created_at ASC,p.id ASC' : 'p.created_at DESC,p.id DESC';
        $sql = "SELECT p.* FROM view_admin_product_moderation p" . $where . " ORDER BY " . $order . " LIMIT :limit OFFSET :offset";
        $params[':limit'] = $limit;
        $params[':offset'] = ($page - 1) * $limit;
        return ['rows' => $this->execute($sql, $params)->fetchAll(PDO::FETCH_ASSOC), 'total' => $total, 'pages' => $pages, 'page' => $page];
    }
    /** Return likely duplicate product pairs for admin review; no automatic deletion. */
    public function duplicateCandidates(int $limit = 100): array
    {
        $limit = max(1, min(250, $limit));
        $sql = "SELECT p1.id first_id,p2.id second_id,p1.name first_name,p2.name second_name,
                       p1.brand first_brand,p2.brand second_brand,p1.size first_size,p2.size second_size,
                       p1.price first_price,p2.price second_price,p1.status first_status,p2.status second_status,
                       c.name category_name,u1.name first_supplier,u2.name second_supplier,
                       p1.created_at first_created,p2.created_at second_created
                FROM products p1
                JOIN products p2 ON p1.id < p2.id
                  AND LOWER(TRIM(p1.name)) = LOWER(TRIM(p2.name))
                  AND p1.category_id = p2.category_id
                  AND COALESCE(LOWER(TRIM(p1.brand)),'') = COALESCE(LOWER(TRIM(p2.brand)),'')
                LEFT JOIN product_categories c ON c.id=p1.category_id
                LEFT JOIN users u1 ON u1.id=p1.supplier_id
                LEFT JOIN users u2 ON u2.id=p2.supplier_id
                WHERE p1.status = 'Active' AND p2.status = 'Active'
                ORDER BY p1.name,p1.id,p2.id LIMIT {$limit}";
        return $this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC);
    }

    public function deactivateDuplicate(int $id): string
    {
        $this->db->beginTransaction();
        try {
            $lookup = $this->db->prepare("SELECT supplier_id,name,status FROM products WHERE id=? FOR UPDATE");
            $lookup->execute([$id]);
            $product = $lookup->fetch(PDO::FETCH_ASSOC);
            if (!$product || $product['status'] !== 'Active') throw new RuntimeException('Product not found or already inactive.');
            // Only active listings can be deactivated by this moderation action.
            $stmt = $this->db->prepare("UPDATE products SET status='Inactive' WHERE id=? AND status='Active'");
            $stmt->execute([$id]);
            $this->db->commit();
            (new Notification($this->db))->notifyUser((int)$product['supplier_id'],'Product deactivated',
                'Your product "'.$product['name'].'" has been deactivated by the administrator. Contact the admin team if you need assistance.');
            return 'Product #' . $id . ' has been deactivated.';
        } catch (Throwable $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            throw $e;
        }
    }

    public function moderate(int $id, string $action): string
    {
        $this->db->beginTransaction();
        try {
            $stmt = $this->execute("SELECT id,name,description,admin_verification,supplier_id FROM products WHERE id=:id FOR UPDATE", [':id' => $id]);
            $p = $stmt->fetch(PDO::FETCH_ASSOC);
            if (!$p) throw new RuntimeException('Product not found.');
            if ($p['admin_verification'] !== 'Pending') throw new RuntimeException('Only pending products can be moderated.');
            if ($action === 'approve') {
                $valid = (int)$this->execute("SELECT COUNT(*) FROM product_variants WHERE product_id=:id AND price>0 AND TRIM(sku)<>''", [':id' => $id])->fetchColumn();
                if (trim((string)$p['name']) === '' || trim((string)$p['description']) === '' || !$valid) throw new RuntimeException('Product needs a name, description and a valid variant with SKU and price before approval.');
            }
            $status = $action === 'approve' ? 'Approved' : 'Rejected';
            $this->execute("UPDATE products SET admin_verification=:status WHERE id=:id", [':status' => $status, ':id' => $id]);
            try {
                $title = 'Product ' . strtolower($status);
                $message = 'Your product "' . $p['name'] . '" has been ' . strtolower($status) . ' by the admin team.';
                $notice = $this->db->prepare("INSERT INTO notifications (user_id,title,message,type,is_read,created_at) VALUES (?, ?, ?, 'system', 0, NOW())");
                $notice->execute([(int)$p['supplier_id'],$title,$message]);
            } catch (Throwable $e) { error_log('Product moderation notification failed: '.$e->getMessage()); }
            $this->db->commit();
            return 'Product ' . $status . ' successfully.';
        } catch (Throwable $e) {
            $this->db->rollBack();
            throw $e;
        }
    }
}

<?php
require_once APPROOT . '/Models/Shared/AccountEmail.php';
require_once APPROOT . '/Models/Shared/Notification.php';
class User {
    private $db;

    public function __construct() {
        $this->db = (new Database())->getConnection();
    }

    // ─── Login ───────────────────────────────────────────────────────────────

    /**
     * Authenticate a user by email, password, and role.
     * Returns the user row array on success, or an array with 'error' key on failure.
     */
    public function login($email, $password, $role) {
        $row = AccountEmail::forLogin($this->db, $email, $role);

        if ($row && password_verify($password, $row['password_hash'])) {
            if ($row['email_verification_pending'] && in_array($row['account_status'], ['active', 'pending'], true)) {
                return ['error' => 'verify_email'];
            }
            // Block pending accounts (supplier registration awaiting approval)
            if ($row['account_status'] === 'pending') {
                return ['error' => 'pending'];
            }
            // Block suspended accounts
            if ($row['account_status'] === 'suspended' || $row['account_status'] === 'locked') {
                return ['error' => 'suspended'];
            }
            if ($row['account_status'] === 'active') return $row;
        }

        return false;
    }

    // ─── Admin: create admin user ─────────────────────────────────────────────

    public function createAdmin($data) {
        $data['email'] = AccountEmail::normalize($data['email']);
        $available = AccountEmail::checkAvailability($this->db, $data['email']);
        if ($available !== true) return $available;

        try {
            $query = "INSERT INTO users
                        (name, email, password_hash, role, account_status, created_at)
                      VALUES
                        (:name, :email, :password_hash, 'admin', 'active', NOW())";

            $stmt = $this->db->prepare($query);
            $stmt->bindParam(':name',          $data['name']);
            $stmt->bindParam(':email',         $data['email']);
            $stmt->bindParam(':password_hash', $data['password_hash']);
            $stmt->execute();

            return true;

        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? null) == 1062) {
                return 'duplicate';
            }
            return false;
        }
    }

    // ─── Admin: user list ─────────────────────────────────────────────────────

    public function getUsers($limit = 6, $offset = 0) {
        $query = "SELECT * FROM users ORDER BY id DESC LIMIT :limit OFFSET :offset";
        $stmt  = $this->db->prepare($query);
        $stmt->bindValue(':limit',  $limit,  PDO::PARAM_INT);
        $stmt->bindValue(':offset', $offset, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    public function getUserStats() {
        $query = "SELECT
                    COUNT(*) as total_users,
                    SUM(CASE WHEN account_status = 'active'    THEN 1 ELSE 0 END) as active_users,
                    SUM(CASE WHEN account_status = 'suspended' THEN 1 ELSE 0 END) as suspended_users,
                    SUM(CASE WHEN account_status = 'locked'    THEN 1 ELSE 0 END) as locked_users
                  FROM users";
        $stmt = $this->db->prepare($query);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_OBJ);
    }

    public function searchManagedUsers($search, $role, $status, $limit, $offset) {
        $where = []; $args = [];
        if ($search !== '') { $where[] = '(name LIKE :search OR email LIKE :search)'; $args[':search'] = '%' . $search . '%'; }
        if (in_array($role, ['admin','customer','supplier'], true)) { $where[] = 'role = :role'; $args[':role'] = $role; }
        if (in_array($status, ['active','suspended','locked','pending'], true)) { $where[] = 'account_status = :status'; $args[':status'] = $status; }
        $clause = $where ? ' WHERE ' . implode(' AND ', $where) : '';
        $count = $this->db->prepare('SELECT COUNT(*) FROM users' . $clause);
        foreach ($args as $k=>$v) $count->bindValue($k,$v);
        $count->execute(); $total = (int)$count->fetchColumn();
        $stmt = $this->db->prepare('SELECT id,name,email,role,account_status,last_login_at FROM users' . $clause . ' ORDER BY id DESC LIMIT :lim OFFSET :off');
        foreach ($args as $k=>$v) $stmt->bindValue($k,$v);
        $stmt->bindValue(':lim',(int)$limit,PDO::PARAM_INT); $stmt->bindValue(':off',(int)$offset,PDO::PARAM_INT);
        $stmt->execute(); return ['total'=>$total,'users'=>$stmt->fetchAll(PDO::FETCH_OBJ)];
    }

    public function findManagedUser($id) {
        $stmt=$this->db->prepare('SELECT id,role,account_status FROM users WHERE id=?');
        $stmt->execute([$id]); return $stmt->fetch(PDO::FETCH_ASSOC);
    }

    public function updateManagedUser($id,$status) {
        // Only send a notification when the stored status actually changes.
        $stmt=$this->db->prepare('UPDATE users SET account_status=? WHERE id=? AND account_status<>?');
        $ok = $stmt->execute([$status,$id,$status]);
        if ($ok && $stmt->rowCount() > 0) {
            (new Notification($this->db))->notifyUser((int)$id, 'Account status changed',
                'Your Budget Pilot account status has been changed to '.strtoupper($status).'. Contact the administrator if you need assistance.');
        }
        return $ok;
    }

    public function deleteManagedUser($id) {
        $stmt=$this->db->prepare('DELETE FROM users WHERE id=? AND role<>\'admin\'');
        return $stmt->execute([$id]);
    }

    // ─── Admin profile picture ────────────────────────────────────────────────

    /**
     * Fetch a single admin user row by id.
     */
    public function getAdminProfile($id) {
        $query = "SELECT id, name, email, role, account_status, created_at
                  FROM users WHERE id = :id AND role = 'admin' LIMIT 1";
        $stmt  = $this->db->prepare($query);
        $stmt->bindParam(':id', $id, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetch(PDO::FETCH_OBJ);
    }

    public function updateAdminProfile($userId, $name) {
        $stmt = $this->db->prepare("UPDATE users SET name = ?
            WHERE id = ? AND role = 'admin' AND account_status = 'active'");
        return $stmt->execute([$name, $userId]);
    }

    /** The hash is used only server-side for current password verification. */
    public function getAdminPasswordHash($userId) {
        $stmt = $this->db->prepare("SELECT password_hash FROM users
            WHERE id = ? AND role = 'admin' AND account_status = 'active'");
        $stmt->execute([$userId]);
        return $stmt->fetchColumn();
    }

    /** Only replace the password if the verified hash has not changed. */
    public function updateAdminPassword($userId, $currentHash, $newPassword) {
        $stmt = $this->db->prepare("UPDATE users SET password_hash = ?
            WHERE id = ? AND role = 'admin' AND account_status = 'active' AND password_hash = ?");
        $stmt->execute([password_hash($newPassword, PASSWORD_DEFAULT), $userId, $currentHash]);
        return $stmt->rowCount() === 1;
    }

    /**
     * Store the uploaded avatar filename for an admin user.
     * We reuse user_profiles.profile_picture_url — create the row if it doesn't exist.
     */
    public function updateAdminAvatar($userId, $filename) {
        // Upsert into user_profiles
        $query = "INSERT INTO user_profiles (user_id, profile_picture_url, preferred_currency)
                  VALUES (:uid, :pic, :currency)
                  ON DUPLICATE KEY UPDATE profile_picture_url = :pic2";
        $stmt = $this->db->prepare($query);
        $stmt->bindParam(':uid',  $userId,   PDO::PARAM_INT);
        $stmt->bindValue(':currency', CURRENCY_CODE);
        $stmt->bindParam(':pic',  $filename);
        $stmt->bindParam(':pic2', $filename);
        $stmt->execute();
        return true;
    }

    /**
     * Get the stored avatar filename for a user from user_profiles.
     */
    public function getAvatarByUserId($userId) {
        $query = "SELECT profile_picture_url FROM user_profiles WHERE user_id = :uid LIMIT 1";
        $stmt  = $this->db->prepare($query);
        $stmt->bindParam(':uid', $userId, PDO::PARAM_INT);
        $stmt->execute();
        $row = $stmt->fetch(PDO::FETCH_OBJ);
        return $row ? $row->profile_picture_url : null;
    }

    // ─── Supplier registration ────────────────────────────────────────────────

    /**
     * Register a new supplier. Inserts into `users` (pending) and `brands_companies`.
     * Returns true on success, 'duplicate' for any existing account, false on error.
     */
    public function registerSupplier($data) {
        $data['email'] = AccountEmail::normalize($data['email']);
        $available = AccountEmail::checkAvailability($this->db, $data['email']);
        if ($available !== true) return $available;

        try {
            $this->db->beginTransaction();

            // 1. Insert into users
            $query = "INSERT INTO users
                        (name, email, password_hash, role, account_status, created_at, email_verification_pending)
                      VALUES
                        (:name, :email, :password_hash, 'supplier', 'pending', NOW(), 1)";

            $stmt = $this->db->prepare($query);
            $stmt->bindParam(':name',          $data['company_name']);
            $stmt->bindParam(':email',         $data['email']);
            $stmt->bindParam(':password_hash', $data['password_hash']);
            $stmt->execute();

            $userId = $this->db->lastInsertId();

            // 2. Insert into brands_companies
            $query2 = "INSERT INTO brands_companies
                         (user_id, company_name, business_information, verification_status)
                       VALUES
                         (:user_id, :company_name, :description, 'pending')";

            $stmt2 = $this->db->prepare($query2);
            $stmt2->bindParam(':user_id',      $userId);
            $stmt2->bindParam(':company_name', $data['company_name']);
            $stmt2->bindParam(':description',  $data['description']);
            $stmt2->execute();

            $this->db->commit();
            (new Notification($this->db))->notifyRole('admin','New supplier registration',
                'A new supplier application from '.$data['company_name'].' is awaiting review in Supplier Approvals.',
                'system','supplier-registration:'.(int)$userId);
            return true;

        } catch (PDOException $e) {
            if ($this->db->inTransaction()) $this->db->rollBack();
            if (($e->errorInfo[1] ?? null) == 1062) {
                return 'duplicate';
            }
            return false;
        }
    }

    public function emailExists($email) {
        return AccountEmail::exists($this->db, $email);
    }

    // ─── Admin: supplier approval ─────────────────────────────────────────────

    /**
     * Return all suppliers with account_status = 'pending', joined with brand info.
     */
    public function getPendingSuppliers() {
        $query = "SELECT id, name, email, phone_number, created_at, company_name, business_information
                  FROM view_supplier_accounts
                  WHERE account_status = 'pending'
                  ORDER BY created_at DESC";
        $stmt = $this->db->prepare($query);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Return recently decided (approved/rejected) supplier accounts.
     */
    public function getRecentSupplierDecisions($limit = 10) {
        $query = "SELECT id, name, email, account_status, updated_at, company_name
                  FROM view_supplier_accounts
                  WHERE account_status IN ('active', 'suspended')
                  ORDER BY updated_at DESC
                  LIMIT :limit";
        $stmt = $this->db->prepare($query);
        $stmt->bindValue(':limit', $limit, PDO::PARAM_INT);
        $stmt->execute();
        return $stmt->fetchAll(PDO::FETCH_OBJ);
    }

    /**
     * Count pending supplier registrations.
     */
    public function countPendingSuppliers() {
        $query = "SELECT COUNT(*) FROM users WHERE role = 'supplier' AND account_status = 'pending'";
        $stmt  = $this->db->prepare($query);
        $stmt->execute();
        return (int) $stmt->fetchColumn();
    }

    /**
     * Approve or reject a supplier by updating account_status.
     * $status = 'active' (approve) or 'suspended' (reject)
     */
    public function updateSupplierStatus($id, $status) {
        // Also sync brands_companies.verification_status
        $brandStatus = ($status === 'active') ? 'approved' : 'rejected';

        $query = "UPDATE users SET account_status = :status WHERE id = :id AND role = 'supplier'";
        $stmt  = $this->db->prepare($query);
        $stmt->bindParam(':status', $status);
        $stmt->bindParam(':id',     $id, PDO::PARAM_INT);
        $stmt->execute();

        $query2 = "UPDATE brands_companies SET verification_status = :vs WHERE user_id = :id";
        $stmt2  = $this->db->prepare($query2);
        $stmt2->bindParam(':vs',  $brandStatus);
        $stmt2->bindParam(':id',  $id, PDO::PARAM_INT);
        $stmt2->execute();

        if ($stmt->rowCount() > 0) {
            try {
                $title = $status === 'active' ? 'Supplier account approved' : 'Supplier account status updated';
                $message = $status === 'active' ? 'Your supplier account has been approved. You can now access supplier features.' : 'Your supplier account has been rejected or suspended. Please contact the administrator for details.';
                $notice = $this->db->prepare("INSERT INTO notifications (user_id,title,message,type,is_read,created_at) VALUES (?, ?, ?, 'system', 0, NOW())");
                $notice->execute([(int)$id,$title,$message]);
            } catch (Throwable $e) { error_log('Supplier status notification failed: '.$e->getMessage()); }
        }
        return $stmt->rowCount() > 0;
    }
}
?>

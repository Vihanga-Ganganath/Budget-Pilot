<?php
require_once APPROOT . '/Models/Shared/Notification.php';
class SecurityAudit {
    private $db;
    public function __construct() { $this->db=(new Database())->getConnection(); }
    public function record($email,$role,$success,$userId=null) {
        try {
            $email = substr(strtolower(trim((string)$email)),0,150);
            if ($email === '' || !in_array($role,['customer','supplier','admin'],true)) return;
            // Keep existing raw audit metadata for compatibility; all admin analysis uses email + role.
            $stmt=$this->db->prepare('INSERT INTO security_login_attempts (email,role,user_id,ip_address,user_agent,successful) VALUES (?,?,?,?,?,?)');
            $stmt->execute([$email,$role,$userId,substr($_SERVER['REMOTE_ADDR']??'unknown',0,45),substr($_SERVER['HTTP_USER_AGENT']??'',0,255),(int)$success]);
            if (!$success) $this->notifySuspiciousLogin($email,$role);
        } catch(Throwable $e) { error_log('Security audit write failed: '.$e->getMessage()); }
    }

    private function notifySuspiciousLogin(string $email,string $role): void {
        // The first three failed attempts in the rolling window identify a cluster.
        // After review, a new failed attempt creates a new alert if the group is still suspicious.
        $stmt=$this->db->prepare("SELECT id,attempted_at FROM security_login_attempts
            WHERE email=? AND role=? AND successful=0 AND attempted_at>=NOW()-INTERVAL 1 DAY
            ORDER BY attempted_at,id LIMIT 3");
        $stmt->execute([$email,$role]);
        $attempts=$stmt->fetchAll(PDO::FETCH_ASSOC);
        if (count($attempts)<3) return;
        $reviewed=$this->resolved($email,$role);
        if ($reviewed) {
            $next=$this->db->prepare("SELECT id FROM security_login_attempts
                WHERE email=? AND role=? AND successful=0 AND attempted_at>=NOW()-INTERVAL 1 DAY
                  AND attempted_at>? ORDER BY attempted_at,id LIMIT 1");
            $next->execute([$email,$role,$reviewed]);
            $firstAfterReview=$next->fetchColumn();
            if (!$firstAfterReview) return;
            $reference='security-review:'.(int)$firstAfterReview;
        } else {
            $reference='security-alert:'.(int)$attempts[2]['id'];
        }
        (new Notification($this->db))->notifyRole('admin','Suspicious login activity',
            'Three or more failed login attempts within 24 hours for '.$email.' ('.$role.'). Review Security & Audit.',
            'system',$reference);
    }
    public function overview() {
        $failed=(int)$this->db->query('SELECT COUNT(*) FROM security_login_attempts WHERE successful=0 AND attempted_at>=NOW()-INTERVAL 1 DAY')->fetchColumn();
        $resets=(int)$this->db->query('SELECT COUNT(*) FROM password_resets WHERE created_at>=NOW()-INTERVAL 7 DAY')->fetchColumn();
        $sessions=(int)$this->db->query('SELECT COUNT(*) FROM security_sessions WHERE last_seen>=NOW()-INTERVAL 30 MINUTE AND revoked=0')->fetchColumn();
        $sql="SELECT MAX(id) id,LOWER(email) email,role,COUNT(*) attempts,MAX(attempted_at) last_attempt,MIN(attempted_at) first_attempt FROM security_login_attempts WHERE successful=0 AND attempted_at>=NOW()-INTERVAL 1 DAY GROUP BY LOWER(email),role HAVING COUNT(*)>=3 ORDER BY last_attempt DESC LIMIT 100";
        $recent=$this->db->query('SELECT email,role,successful,attempted_at FROM security_login_attempts ORDER BY id DESC LIMIT 50')->fetchAll(PDO::FETCH_ASSOC);
        return ['failed'=>$failed,'resets'=>$resets,'sessions'=>$sessions,'alerts'=>$this->db->query($sql)->fetchAll(PDO::FETCH_ASSOC),'recent'=>$recent];
    }
    public function resolved($email,$role) {
        $s=$this->db->prepare('SELECT MAX(resolved_at) FROM security_email_resolutions WHERE email=? AND role=?'); $s->execute([strtolower(trim($email)),$role]); return $s->fetchColumn();
    }
    public function resolve($email,$role,$adminId) {
        $s=$this->db->prepare('INSERT INTO security_email_resolutions (email,role,resolved_by) VALUES (?,?,?)'); return $s->execute([strtolower(trim($email)),$role,$adminId]);
    }
    public function touchSession($userId) {
        if(empty($_SESSION['security_token'])) $_SESSION['security_token']=bin2hex(random_bytes(32));
        $s=$this->db->prepare('INSERT INTO security_sessions (token_hash,user_id,last_seen) VALUES (?,?,NOW()) ON DUPLICATE KEY UPDATE last_seen=NOW()'); $s->execute([hash('sha256',$_SESSION['security_token']),$userId]);
    }
    public function isRevoked() {
        if(empty($_SESSION['security_token'])) return false;
        $s=$this->db->prepare('SELECT revoked FROM security_sessions WHERE token_hash=?'); $s->execute([hash('sha256',$_SESSION['security_token'])]); return (bool)$s->fetchColumn();
    }
    public function revokeOthers($adminId) { $s=$this->db->prepare('UPDATE security_sessions SET revoked=1 WHERE user_id<>?'); $s->execute([$adminId]); return $s->rowCount(); }
    public function exportRows() { return $this->db->query('SELECT attempted_at,email,role,successful FROM security_login_attempts ORDER BY id DESC LIMIT 10000')->fetchAll(PDO::FETCH_ASSOC); }
}

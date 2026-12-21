<?php
class SupplierVerification {
    private $db;

    public function __construct($db = null) {
        $this->db = $db ?? (new Database())->getConnection();
    }

    public function getSupplierVerificationInfo($supplierId) {
        $stmt = $this->db->prepare(
            "SELECT id AS supplier_id, name, email, phone_number, account_status,
                    company_name, business_information, verification_status
             FROM view_supplier_accounts WHERE id = :supplier_id LIMIT 1"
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
}

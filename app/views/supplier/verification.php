<?php
$spActive = 'verification';
$spActiveLink = false;
$pageCss = 'supplier/supplier';
require APPROOT . '/Views/shared/header.php';
$verification = $data['verification'] ?? [];
$documents = $data['documents'] ?? [];
$errors = $data['formErrors'] ?? [];
$brandStatus = strtolower($verification['verification_status'] ?? 'pending');
$accountStatus = strtolower($verification['account_status'] ?? 'pending');
?>

<h1 class="page-title">Supplier Verification</h1>
<p class="subtitle">Manage your business details and submit supporting documents for administrator review.</p>

<?php if (!empty($data['flash'])): ?>
    <div class="card" style="margin:16px 0;border-left:4px solid <?= ($data['flashType'] ?? '') === 'success' ? '#16A34A' : '#B91C1C' ?>;">
        <?= htmlspecialchars($data['flash']) ?>
    </div>
<?php endif; ?>
<?php if ($errors): ?>
    <div class="card" style="margin:16px 0;border-left:4px solid #B91C1C;">
        <strong>Please correct the following:</strong>
        <ul><?php foreach ($errors as $error): ?><li><?= htmlspecialchars($error) ?></li><?php endforeach; ?></ul>
    </div>
<?php endif; ?>

<div class="grid3" style="margin-top:20px;">
    <div class="card stat">
        <div class="stat-label">SUPPLIER ACCOUNT</div>
        <div class="stat-value" style="font-size:26px;"><?= htmlspecialchars(ucfirst($accountStatus)) ?></div>
        <div class="trend">Account approval status</div>
    </div>
    <div class="card stat">
        <div class="stat-label">BUSINESS VERIFICATION</div>
        <div class="stat-value" style="font-size:26px;"><?= htmlspecialchars(ucfirst($brandStatus)) ?></div>
        <div class="trend">Company details review</div>
    </div>
    <div class="card stat">
        <div class="stat-label">DOCUMENTS SUBMITTED</div>
        <div class="stat-value" style="font-size:26px;"><?= count($documents) ?></div>
        <div class="trend">Uploaded by your supplier account</div>
    </div>
</div>

<div class="grid2" style="margin-top:22px;align-items:start;">
    <section class="card">
        <h2 class="section-title">Business Information</h2>
        <p class="section-sub">Keep your registered company details accurate.</p>
        <form method="POST" action="<?= URLROOT ?>/supplier/verification" style="margin-top:16px;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($data['csrfToken']) ?>">
            <input type="hidden" name="action" value="update_business">
            <label>Contact person
                <input class="input" type="text" value="<?= htmlspecialchars($verification['name'] ?? '') ?>" readonly>
            </label>
            <label style="display:block;margin-top:12px;">Email
                <input class="input" type="email" value="<?= htmlspecialchars($verification['email'] ?? '') ?>" readonly>
            </label>
            <label style="display:block;margin-top:12px;">Company / brand name
                <input class="input" type="text" name="company_name" maxlength="150" required value="<?= htmlspecialchars($verification['company_name'] ?? '') ?>">
            </label>
            <label style="display:block;margin-top:12px;">Business information
                <textarea class="input" name="business_information" rows="5" style="width:100%;"><?= htmlspecialchars($verification['business_information'] ?? '') ?></textarea>
            </label>
            <button class="btn primary" type="submit" style="margin-top:14px;">Save Business Details</button>
        </form>
        <p class="small" style="margin-top:10px;">Changing business details sends the verification record back to pending review.</p>
    </section>

    <section class="card">
        <h2 class="section-title">Upload Verification Document</h2>
        <p class="section-sub">Accepted formats: PDF, JPG, PNG or WEBP. Maximum file size: 5 MB.</p>
        <form method="POST" action="<?= URLROOT ?>/supplier/verification" enctype="multipart/form-data" style="margin-top:16px;">
            <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($data['csrfToken']) ?>">
            <input type="hidden" name="action" value="upload_document">
            <label>Document type
                <select class="input" name="document_type" required style="width:100%;">
                    <option value="">Select document type</option>
                    <option>Business Registration</option>
                    <option>Tax Certificate</option>
                    <option>Brand Authorization</option>
                    <option>Other</option>
                </select>
            </label>
            <label style="display:block;margin-top:12px;">Choose file
                <input class="input" type="file" name="document_file" accept=".pdf,.jpg,.jpeg,.png,.webp" required>
            </label>
            <button class="btn primary" type="submit" style="margin-top:14px;">Upload for Review</button>
        </form>
    </section>
</div>

<section class="card" style="margin-top:22px;">
    <h2 class="section-title">Submitted Documents</h2>
    <p class="section-sub">Documents remain pending until an administrator reviews them.</p>
    <div style="overflow-x:auto;margin-top:14px;">
        <table style="width:100%;">
            <thead><tr><th>DOCUMENT TYPE</th><th>FILE</th><th>UPLOADED</th><th>REVIEW STATUS</th><th>ADMIN NOTE</th><th>ACTIONS</th></tr></thead>
            <tbody>
            <?php if ($documents): foreach ($documents as $document): ?>
                <tr>
                    <td><?= htmlspecialchars($document['document_type']) ?></td>
                    <td><?= htmlspecialchars($document['original_filename']) ?></td>
                    <td><?= htmlspecialchars(date('Y-m-d H:i', strtotime($document['uploaded_at']))) ?></td>
                    <td><span class="pill <?= $document['review_status'] === 'approved' ? 'green' : ($document['review_status'] === 'rejected' ? 'red' : 'blue') ?>"><?= htmlspecialchars(strtoupper($document['review_status'])) ?></span></td>
                    <td><?= htmlspecialchars($document['admin_note'] ?? '-') ?></td>
                    <td>
                        <div style="display:flex;gap:6px;flex-wrap:wrap;">
                            <a class="btn" href="<?= URLROOT ?>/supplier/downloadDocument/<?= (int)$document['id'] ?>">Download</a>
                            <?php if ($document['review_status'] === 'pending'): ?>
                                <form method="POST" action="<?= URLROOT ?>/supplier/verification" onsubmit="return confirm('Delete this pending document?')">
                                    <input type="hidden" name="csrf_token" value="<?= htmlspecialchars($data['csrfToken']) ?>">
                                    <input type="hidden" name="action" value="delete_document">
                                    <input type="hidden" name="document_id" value="<?= (int)$document['id'] ?>">
                                    <button class="btn" type="submit">Delete</button>
                                </form>
                            <?php endif; ?>
                        </div>
                    </td>
                </tr>
            <?php endforeach; else: ?>
                <tr><td colspan="6" style="text-align:center;">No verification documents uploaded yet.</td></tr>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</section>

<?php require APPROOT . '/Views/shared/footer.php'; ?>

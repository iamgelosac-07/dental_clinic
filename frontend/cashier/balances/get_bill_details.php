<?php
/**
 * AJAX Endpoint: Get Itemized Bill & Payment History Details
 * Location: dental_clinic/frontend/cashier/balances/get_bill_details.php
 */
require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requireCashierAuth();

$db = getDB();
$billId = (int)($_REQUEST['id'] ?? 0);
$noteFeedback = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && ($_POST['action'] ?? '') === 'save_note') {
    verify_csrf();
    $noteText = trim($_POST['notes'] ?? '');
    $updNote = $db->prepare("UPDATE bills SET notes = ? WHERE id = ?");
    $updNote->execute([$noteText !== '' ? $noteText : null, $billId]);
    log_activity('BILL_NOTE_UPDATE', 'bills', $billId, "Updated billing note for bill ID #{$billId}");
    $noteFeedback = 'Billing note saved successfully.';
}

$stmtBill = $db->prepare("
    SELECT b.*, 
           pt.patient_code, pt.first_name, pt.last_name, pt.contact_number, pt.email,
           u.full_name AS dentist_name,
           a.appointment_code, a.service_type
    FROM bills b
    JOIN patients pt ON b.patient_id = pt.id
    LEFT JOIN users u ON b.dentist_id = u.id
    LEFT JOIN appointments a ON b.appointment_id = a.id
    WHERE b.id = ?
");
$stmtBill->execute([$billId]);
$bill = $stmtBill->fetch();

if (!$bill) {
    echo '<div class="alert alert-danger">Invoice record not found.</div>';
    exit;
}

$items = $db->query("SELECT * FROM bill_items WHERE bill_id = {$billId}")->fetchAll();
$payments = $db->query("
    SELECT p.*, u.full_name AS cashier_name, r.receipt_number 
    FROM payments p 
    JOIN users u ON p.cashier_id = u.id 
    LEFT JOIN receipts r ON r.payment_id = p.id
    WHERE p.bill_id = {$billId} 
    ORDER BY p.payment_date ASC
")->fetchAll();
$feeInfo = get_bill_late_fee_info($bill);
?>

<?php if (!empty($noteFeedback)): ?>
    <div style="background:#ecfdf5; border:1px solid #a7f3d0; color:#065f46; padding:8px 12px; border-radius:8px; font-size:12px; font-weight:700; margin-bottom:12px;">
        <?= htmlspecialchars($noteFeedback) ?>
    </div>
<?php endif; ?>

<!-- Header Info -->
<div style="background:#f8fafc; padding:12px; border-radius:var(--radius-sm); border:1px solid var(--border); margin-bottom:14px;">
    <div style="display:flex; justify-content:space-between; align-items:center;">
        <div>
            <span style="font-family:monospace; font-weight:800; color:#059669; font-size:15px;"><?= htmlspecialchars($bill['bill_number']) ?></span>
            <div style="font-weight:600; color:#000000; font-size:14px; margin-top:2px;">
                <?= htmlspecialchars($bill['first_name'] . ' ' . $bill['last_name']) ?> (<?= htmlspecialchars($bill['patient_code']) ?>)
            </div>
            <div style="font-size:11px; font-weight:600; color:#000000;">
                Doctor: <?= htmlspecialchars($bill['dentist_name'] ?: 'Clinic Staff') ?>
                <?= !empty($bill['appointment_code']) ? ' • Appt: ' . htmlspecialchars($bill['appointment_code']) : '' ?>
            </div>
        </div>
        <div style="text-align:right;">
            <span class="badge <?= ($bill['status'] === 'Paid') ? 'badge-paid' : (($bill['status'] === 'Partially Paid') ? 'badge-partially-paid' : 'badge-unpaid') ?>">
                <?= htmlspecialchars($bill['status']) ?>
            </span>
            <div style="font-size:11px; font-weight:600; color:#000000; margin-top:4px;">
                Billed on <?= date('M j, Y', strtotime($bill['created_at'])) ?>
            </div>
        </div>
    </div>
</div>

<!-- Financial Summary Grid -->
<div style="display:grid; grid-template-columns: repeat(4, 1fr); gap:8px; background:#fff; padding:10px; border:1px solid var(--border); border-radius:var(--radius-sm); text-align:center; margin-bottom:14px;">
    <div>
        <span style="font-size:10px; font-weight:700; color:var(--text-muted); text-transform:uppercase;">Total Billed</span>
        <div style="font-weight:600; font-size:14px; color:#000000;">₱<?= number_format($bill['total_amount'], 2) ?></div>
    </div>
    <div>
        <span style="font-size:10px; font-weight:700; color:var(--text-muted); text-transform:uppercase;">Discount</span>
        <div style="font-weight:600; font-size:14px; color:#000000;">-₱<?= number_format($bill['discount_amount'], 2) ?></div>
    </div>
    <div>
        <span style="font-size:10px; font-weight:700; color:var(--text-muted); text-transform:uppercase;">Paid Total</span>
        <div style="font-weight:600; font-size:14px; color:#000000;">₱<?= number_format($bill['paid_amount'], 2) ?></div>
    </div>
    <div>
        <span style="font-size:10px; font-weight:800; color:#dc2626; text-transform:uppercase;">Balance Due</span>
        <div style="font-weight:800; font-size:15px; color:#dc2626;">₱<?= number_format($feeInfo['effective_balance'], 2) ?></div>
        <?php if ($feeInfo['is_overdue']): ?>
            <div style="font-size:10px; color:#b91c1c; font-weight:700;">
                Base ₱<?= number_format($feeInfo['base_balance'], 2) ?> + ₱<?= number_format($feeInfo['late_fee'], 2) ?> late fee
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- 7-14 Day Unpaid Balance Policy -->
<div style="background:<?= $feeInfo['is_overdue'] ? '#fef2f2' : '#fffbeb' ?>; border:1px solid <?= $feeInfo['is_overdue'] ? '#fecaca' : '#fde68a' ?>; border-radius:8px; padding:10px 12px; margin-bottom:14px; font-size:11.5px; color:<?= $feeInfo['is_overdue'] ? '#991b1b' : '#92400e' ?>; line-height:1.45;">
    <strong>Late Payment Policy (7–14 Days):</strong> Unpaid balances past 7 days from billing incur an automatic <strong>₱100.00/day</strong> surcharge from Day 7 up to Day 14.
    <?php if ($bill['status'] !== 'Paid'): ?>
        <div style="margin-top:4px;">
            Days since billed: <strong><?= $feeInfo['days_elapsed'] ?> day(s)</strong>
            <?php if ($feeInfo['is_overdue']): ?>
                &bull; Penalty applied: <strong><?= $feeInfo['penalty_days'] ?> day(s) &times; ₱100.00 = ₱<?= number_format($feeInfo['late_fee'], 2) ?></strong>
            <?php else: ?>
                &bull; Grace period active (<?= max(0, 7 - $feeInfo['days_elapsed']) ?> day(s) left before ₱100/day fee).
            <?php endif; ?>
        </div>
    <?php endif; ?>
</div>

<!-- Itemized Procedure Charges -->
<h4 style="font-size:12px; font-weight:800; color:var(--text-muted); text-transform:uppercase; margin-bottom:6px;">Itemized Charges</h4>
<table style="width:100%; border-collapse:collapse; font-size:12px; margin-bottom:14px; background:#fff; border:1px solid var(--border); border-radius:var(--radius-sm);">
    <thead>
        <tr style="background:#f8fafc; border-bottom:1px solid var(--border); text-align:left;">
            <th style="padding:6px 10px;">Item / Procedure Description</th>
            <th style="padding:6px 10px; text-align:center;">Qty</th>
            <th style="padding:6px 10px; text-align:right;">Rate</th>
            <th style="padding:6px 10px; text-align:right;">Subtotal</th>
        </tr>
    </thead>
    <tbody>
        <?php foreach ($items as $it): ?>
            <tr style="border-bottom:1px solid #f1f5f9;">
                <td style="padding:6px 10px; font-weight:600; color:#000000;"><?= htmlspecialchars($it['description']) ?></td>
                <td style="padding:6px 10px; text-align:center; font-weight:600; color:#000000;"><?= $it['quantity'] ?></td>
                <td style="padding:6px 10px; text-align:right; font-weight:600; color:#000000;">₱<?= number_format($it['unit_price'], 2) ?></td>
                <td style="padding:6px 10px; text-align:right; font-weight:600; color:#000000;">₱<?= number_format($it['subtotal'], 2) ?></td>
            </tr>
        <?php endforeach; ?>
    </tbody>
</table>

<!-- Payment History / Ledger -->
<h4 style="font-size:12px; font-weight:800; color:var(--text-muted); text-transform:uppercase; margin-bottom:6px;">Transaction Payment History</h4>
<?php if (empty($payments)): ?>
    <p style="font-size:12px; color:var(--text-muted); margin-bottom:14px;">No payments recorded against this invoice yet.</p>
<?php else: ?>
    <table style="width:100%; border-collapse:collapse; font-size:12px; margin-bottom:14px; background:#fff; border:1px solid var(--border); border-radius:var(--radius-sm);">
        <thead>
            <tr style="background:#f8fafc; border-bottom:1px solid var(--border); text-align:left;">
                <th style="padding:6px 10px;">Date</th>
                <th style="padding:6px 10px;">TX / Receipt #</th>
                <th style="padding:6px 10px;">Method</th>
                <th style="padding:6px 10px;">Cashier</th>
                <th style="padding:6px 10px; text-align:right;">Amount</th>
            </tr>
        </thead>
        <tbody>
            <?php foreach ($payments as $pay): ?>
                <tr style="border-bottom:1px solid #f1f5f9;">
                    <td style="padding:6px 10px; font-weight:600; color:#000000;"><?= date('M j, Y h:i A', strtotime($pay['payment_date'])) ?></td>
                    <td style="padding:6px 10px; font-family:monospace; font-weight:600; color:#000000;">
                        <?= htmlspecialchars($pay['transaction_number']) ?>
                        <?php if (!empty($pay['receipt_number'])): ?>
                            <span style="color:#000000; font-size:11px; font-weight:600;">(<?= htmlspecialchars($pay['receipt_number']) ?>)</span>
                        <?php endif; ?>
                    </td>
                    <td style="padding:6px 10px;"><?= htmlspecialchars($pay['payment_method']) ?></td>
                    <td style="padding:6px 10px; font-weight:600; color:#000000;"><?= htmlspecialchars($pay['cashier_name']) ?></td>
                    <td style="padding:6px 10px; text-align:right; font-weight:600; color:#000000;">
                        ₱<?= number_format($pay['amount'], 2) ?>
                        <?php if ($pay['status'] === 'Voided'): ?>
                            <span style="color:#dc2626; font-size:10px; text-decoration:line-through; display:block;">VOIDED</span>
                        <?php endif; ?>
                    </td>
                </tr>
            <?php endforeach; ?>
        </tbody>
    </table>
<?php endif; ?>

<!-- Cashier Billing Note -->
<div style="background:#f8fafc; border:1px solid var(--border); border-radius:8px; padding:12px; margin-bottom:14px;">
    <h4 style="font-size:12px; font-weight:800; color:var(--text-muted); text-transform:uppercase; margin:0 0 8px 0;">Billing Note</h4>
    <form onsubmit="return saveBillNote(event, <?= (int)$bill['id'] ?>)" style="margin:0;">
        <?= csrf_field() ?>
        <textarea name="notes" rows="2" class="form-control" placeholder="Add cashier note (e.g., follow-up reminder, installment agreement, late fee notice)..." style="font-size:12px; padding:8px 10px; margin-bottom:8px;"><?= htmlspecialchars($bill['notes'] ?? '') ?></textarea>
        <div style="display:flex; justify-content:flex-end;">
            <button type="submit" class="btn btn-secondary btn-sm" style="font-size:11.5px; font-weight:700;">
                Save Note
            </button>
        </div>
    </form>
</div>

<?php if ($bill['status'] !== 'Paid'): ?>
    <div style="text-align:right;">
        <a href="../payments/record.php?bill_id=<?= $bill['id'] ?>" class="btn btn-primary btn-sm" style="font-weight:700;">
            Pay Remaining Balance (₱<?= number_format($feeInfo['effective_balance'], 2) ?>)
        </a>
    </div>
<?php endif; ?>

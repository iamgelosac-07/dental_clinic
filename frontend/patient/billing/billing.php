<?php
/**
 * Patient Invoices, Balances & Receipts Module
 * Location: dental_clinic/frontend/patient/billing/billing.php
 */
require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requirePatientAuth();

$db = getDB();
$userId = get_auth_user_id();

$ptStmt = $db->prepare("SELECT id, patient_code, first_name, last_name FROM patients WHERE user_id = ? OR email = ? LIMIT 1");
$ptStmt->execute([$userId, $_SESSION['email'] ?? '']);
$patient = $ptStmt->fetch();
$patientId = (int)($patient['id'] ?? 0);

// Fetch Patient Bills
$stmtBills = $db->prepare("
    SELECT b.*
    FROM bills b
    WHERE b.patient_id = ?
    ORDER BY b.created_at DESC
");
$stmtBills->execute([$patientId]);
$bills = $stmtBills->fetchAll();

// Calculate totals
$totalCharged = 0;
$totalPaid = 0;
$totalBalance = 0;
foreach ($bills as $b) {
    $totalCharged += (float)$b['total_amount'] - (float)$b['discount_amount'];
    $totalPaid    += (float)$b['paid_amount'];
    $totalBalance += (float)$b['balance_amount'];
}

// Fetch Patient Payments & Receipts
$stmtPayments = $db->prepare("
    SELECT p.*, r.receipt_number, b.bill_number
    FROM payments p
    JOIN bills b ON p.bill_id = b.id
    LEFT JOIN receipts r ON r.payment_id = p.id
    WHERE p.patient_id = ?
    ORDER BY p.payment_date DESC
");
$stmtPayments->execute([$patientId]);
$payments = $stmtPayments->fetchAll();

$pageTitle = 'My Invoices & Receipts';
$activeNav = 'billing';
require_once __DIR__ . '/../shared/header.php';
?>

<!-- Header Toolbar -->
<div class="card" style="margin-bottom: 20px;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
        <div>
            <h1 style="font-size:22px; font-weight:800; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
                <span class="material-symbols-outlined" style="color:#7c3aed; font-size:28px;">receipt_long</span>
                My Invoices &amp; Payment Receipts
            </h1>
            <p style="font-size:13px; color:var(--text-secondary); margin-top:2px;">
                Review your dental treatment charges, payment history, and official clinic receipts.
            </p>
        </div>
    </div>
</div>

<!-- Financial Summary Cards -->
<div class="patient-metrics-grid">
    <div class="patient-metric-card">
        <div>
            <div class="patient-metric-title">Total Treatment Billed</div>
            <div class="patient-metric-value" style="color:#7c3aed;">₱<?= number_format($totalCharged, 2) ?></div>
            <div class="patient-metric-subtext">Net of clinic discounts</div>
        </div>
        <div class="patient-icon-box" style="background:#f3e8ff; color:#7c3aed;">
            <span class="material-symbols-outlined">receipt</span>
        </div>
    </div>

    <div class="patient-metric-card">
        <div>
            <div class="patient-metric-title">Total Payments Settled</div>
            <div class="patient-metric-value" style="color:#7c3aed;">₱<?= number_format($totalPaid, 2) ?></div>
            <div class="patient-metric-subtext">Verified cashier transactions</div>
        </div>
        <div class="patient-icon-box" style="background:#f3e8ff; color:#7c3aed;">
            <span class="material-symbols-outlined">payments</span>
        </div>
    </div>

    <div class="patient-metric-card">
        <div>
            <div class="patient-metric-title">Current Outstanding Balance</div>
            <div class="patient-metric-value" style="color:#7c3aed;">
                ₱<?= number_format($totalBalance, 2) ?>
            </div>
            <div class="patient-metric-subtext">
                <?= ($totalBalance > 0) ? 'Payable at clinic cashier counter' : 'Account fully settled' ?>
            </div>
        </div>
        <div class="patient-icon-box" style="background:#f3e8ff; color:#7c3aed;">
            <span class="material-symbols-outlined">account_balance_wallet</span>
        </div>
    </div>
</div>

<!-- Bills Table Card -->
<div class="card" style="margin-bottom:24px;">
    <div class="card-header">
        <h3 style="font-size:16px; font-weight:700; margin:0;">Invoices &amp; Bill Statements</h3>
    </div>
    <div class="card-body" style="padding:0;">
        <?php if (empty($bills)): ?>
            <div style="padding:40px 20px; text-align:center; color:var(--text-muted);">
                <span class="material-symbols-outlined" style="font-size:40px; opacity:0.4;">receipt</span>
                <p style="margin-top:8px; font-size:14px; font-weight:600;">No billing statements generated yet.</p>
                <p style="font-size:12px; margin-top:2px;">Invoices are issued by the clinic cashier following completed dental procedures.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Bill #</th>
                            <th>Date Issued</th>
                            <th>Total Charges</th>
                            <th>Discount</th>
                            <th>Paid Amount</th>
                            <th>Remaining Balance</th>
                            <th>Payment Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($bills as $b): 
                            $bStatusClass = [
                                'Paid'           => 'badge-paid',
                                'Partially Paid' => 'badge-partially-paid',
                                'Unpaid'         => 'badge-unpaid',
                                'Cancelled'      => 'badge-voided'
                            ][$b['status']] ?? 'badge-draft';
                        ?>
                        <tr>
                            <td>
                                <span style="font-family:monospace; font-weight:800; color:var(--primary); font-size:13px;">
                                    <?= htmlspecialchars($b['bill_number']) ?>
                                </span>
                            </td>
                            <td style="font-size:12px; color:var(--text-secondary);">
                                <?= date('M d, Y', strtotime($b['created_at'])) ?>
                            </td>
                            <td style="font-weight:700; font-size:13px;">
                                ₱<?= number_format($b['total_amount'], 2) ?>
                            </td>
                            <td style="font-size:12px; color:#6d28d9;">
                                ₱<?= number_format($b['discount_amount'], 2) ?>
                            </td>
                            <td style="font-weight:700; color:#7c3aed; font-size:13px;">
                                ₱<?= number_format($b['paid_amount'], 2) ?>
                            </td>
                            <td style="font-weight:800; color:#7c3aed; font-size:13px;">
                                ₱<?= number_format($b['balance_amount'], 2) ?>
                            </td>
                            <td>
                                <span class="badge <?= $bStatusClass ?> payment-status-badge">
                                    <?= htmlspecialchars($b['status']) ?>
                                </span>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Payments & Official Receipts Table Card -->
<div class="card">
    <div class="card-header">
        <h3 style="font-size:16px; font-weight:700; margin:0;">Payment History &amp; Official Receipts</h3>
    </div>
    <div class="card-body" style="padding:0;">
        <?php if (empty($payments)): ?>
            <div style="padding:40px 20px; text-align:center; color:var(--text-muted); font-size:13px;">
                No payment transactions recorded yet.
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Transaction #</th>
                            <th>Date &amp; Time</th>
                            <th>Official Receipt #</th>
                            <th>Related Bill</th>
                            <th>Payment Method</th>
                            <th>Amount Paid</th>
                            <th>Status</th>
                            <th style="text-align:right;">Receipt Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($payments as $p): ?>
                        <tr>
                            <td>
                                <span style="font-family:monospace; font-weight:800; color:var(--primary); font-size:12px;">
                                    <?= htmlspecialchars($p['transaction_number']) ?>
                                </span>
                            </td>
                            <td style="font-size:12px; color:var(--text-secondary);">
                                <?= date('M d, Y • g:i A', strtotime($p['payment_date'])) ?>
                            </td>
                            <td>
                                <?php if (!empty($p['receipt_number'])): ?>
                                    <span class="badge" style="background:#f3e8ff; color:#6d28d9; font-weight:800; font-family:monospace;">
                                        <?= htmlspecialchars($p['receipt_number']) ?>
                                    </span>
                                <?php else: ?>
                                    <span style="font-size:12px; color:var(--text-muted);">-</span>
                                <?php endif; ?>
                            </td>
                            <td style="font-size:12px; font-family:monospace;">
                                <?= htmlspecialchars($p['bill_number']) ?>
                            </td>
                            <td>
                                <span class="badge" style="background:#f1f5f9; color:var(--text-primary); font-size:11px;">
                                    <?= htmlspecialchars($p['payment_method']) ?>
                                </span>
                                <?php if (!empty($p['payment_reference'])): ?>
                                    <div style="font-size:10px; color:var(--text-muted); font-family:monospace;">
                                        Ref: <?= htmlspecialchars($p['payment_reference']) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td style="font-weight:800; color:#7c3aed; font-size:13px;">
                                ₱<?= number_format($p['amount'], 2) ?>
                            </td>
                            <td>
                                <span class="badge <?= ($p['status'] === 'Valid') ? 'badge-confirmed' : 'badge-cancelled' ?>">
                                    <?= htmlspecialchars($p['status']) ?>
                                </span>
                            </td>
                            <td style="text-align:right;">
                                <?php if (!empty($p['transaction_number'])): ?>
                                    <a href="../../cashier/receipts/print.php?tx=<?= urlencode($p['transaction_number']) ?>" 
                                       target="_blank" 
                                       class="btn btn-outline btn-sm" 
                                       style="display:inline-flex; align-items:center; gap:4px; font-size:11px;">
                                        <span class="material-symbols-outlined" style="font-size:14px;">print</span>
                                        <span>View Receipt</span>
                                    </a>
                                <?php endif; ?>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>

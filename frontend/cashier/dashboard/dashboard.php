<?php
/**
 * Cashier Billing & Financial Dashboard Module
 * Location: dental_clinic/frontend/cashier/dashboard/dashboard.php
 */
require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requireCashierAuth();

$db = getDB();
$cashierId = (int)$_SESSION['user_id'];
$todayDate = date('Y-m-d');

// 1. Metric: Total Payments Collected Today
$stmtToday = $db->prepare("
    SELECT COALESCE(SUM(amount), 0) 
    FROM payments 
    WHERE DATE(payment_date) = ? AND status = 'Valid'
");
$stmtToday->execute([$todayDate]);
$todayCollected = (float)$stmtToday->fetchColumn();

// 2. Metric: Total Outstanding Patient Balances across clinic
$totalOutstanding = (float)$db->query("
    SELECT COALESCE(SUM(balance_amount), 0) 
    FROM bills 
    WHERE status IN ('Unpaid', 'Partially Paid')
")->fetchColumn();

// 3. Metric: Number of Paid Bills
$paidCount = (int)$db->query("SELECT COUNT(*) FROM bills WHERE status = 'Paid'")->fetchColumn();

// 4. Metric: Number of Partially Paid Bills
$partialCount = (int)$db->query("SELECT COUNT(*) FROM bills WHERE status = 'Partially Paid'")->fetchColumn();

// 5. Metric: Number of Unpaid Bills
$unpaidCount = (int)$db->query("SELECT COUNT(*) FROM bills WHERE status = 'Unpaid'")->fetchColumn();

// 6. Metric: Today's Transaction Count
$stmtTxToday = $db->prepare("SELECT COUNT(*) FROM payments WHERE DATE(payment_date) = ? AND status = 'Valid'");
$stmtTxToday->execute([$todayDate]);
$todayTxCount = (int)$stmtTxToday->fetchColumn();

// 7. Recent Payment Transactions (Latest 8)
$stmtRecent = $db->query("
    SELECT p.*, 
           b.bill_number, b.total_amount, b.balance_amount,
           pt.patient_code, pt.first_name, pt.last_name,
           u.full_name AS cashier_name,
           r.receipt_number
    FROM payments p
    JOIN bills b ON p.bill_id = b.id
    JOIN patients pt ON p.patient_id = pt.id
    JOIN users u ON p.cashier_id = u.id
    LEFT JOIN receipts r ON r.payment_id = p.id
    ORDER BY p.payment_date DESC, p.id DESC
    LIMIT 8
");
$recentPayments = $stmtRecent->fetchAll();

// 8. Payment Method Breakdown Today
$stmtMethods = $db->prepare("
    SELECT payment_method, COUNT(*) AS count, COALESCE(SUM(amount), 0) AS total
    FROM payments
    WHERE DATE(payment_date) = ? AND status = 'Valid'
    GROUP BY payment_method
    ORDER BY total DESC
");
$stmtMethods->execute([$todayDate]);
$methodBreakdown = $stmtMethods->fetchAll();

$pageTitle = 'Cashier Billing Dashboard';
$activeNav = 'dashboard';
require_once __DIR__ . '/../shared/header.php';
?>

<!-- Cashier Hero Banner -->
<div class="patient-profile-hero" style="background: linear-gradient(135deg, #6d28d9 0%, #8b5cf6 100%); margin-bottom: 24px;">
    <div class="patient-profile-hero-left">
        <div class="patient-profile-avatar" style="background: rgba(255,255,255,0.25);">
            <span class="material-symbols-outlined" style="font-size:32px;">point_of_sale</span>
        </div>
        <div>
            <div class="patient-profile-name">Cashier Terminal: <?= htmlspecialchars($cashierName) ?></div>
            <div class="patient-profile-meta">
                <span><strong>Billing, Collections &amp; Official Receipts</strong></span>
                <span>•</span>
                <span><?= date('l, F j, Y') ?></span>
                <span>•</span>
                <span id="liveClock">Terminal Clock: <?= date('h:i:s A') ?></span>
            </div>
        </div>
    </div>
    <div class="patient-profile-actions">
        <a href="../payments/record.php" class="btn btn-secondary" style="background:#ffffff; color:#6d28d9; font-weight:700;">
            <span class="material-symbols-outlined">add_card</span>
            <span>Record Payment</span>
        </a>
        <a href="../balances/balances.php" class="btn btn-secondary" style="background:rgba(255,255,255,0.2); color:#ffffff; border-color:rgba(255,255,255,0.4);">
            <span class="material-symbols-outlined">account_balance_wallet</span>
            <span>View Balances</span>
        </a>
    </div>
</div>

<!-- 5 Financial Summary Cards -->
<div style="display:grid; grid-template-columns: repeat(5, minmax(0, 1fr)); gap:16px; margin-bottom: 24px;">
    <!-- 1. Today's Collections -->
    <div class="stat-card-money" style="display:block; padding:20px 22px;">
        <span style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block;">Collected Today</span>
        <div class="amount-display" style="font-size:24px; color:#1e1b4b; margin:6px 0 4px 0;">
            ₱<?= number_format($todayCollected, 2) ?>
        </div>
        <span style="font-size:12px; color:var(--text-secondary);"><?= $todayTxCount ?> transaction(s) today</span>
    </div>

    <!-- 2. Total Outstanding Balance -->
    <div class="stat-card-money" style="display:block; padding:20px 22px;">
        <span style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block;">Total Outstanding</span>
        <div class="amount-display" style="font-size:24px; color:#1e1b4b; margin:6px 0 4px 0;">
            ₱<?= number_format($totalOutstanding, 2) ?>
        </div>
        <span style="font-size:12px; color:var(--text-secondary);">Uncollected patient debt</span>
    </div>

    <!-- 3. Paid Transactions -->
    <div class="stat-card-money" style="display:block; padding:20px 22px;">
        <span style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block;">Paid Bills</span>
        <div style="font-size:24px; font-weight:800; color:var(--text-primary); margin:6px 0 4px 0;">
            <?= number_format($paidCount) ?>
        </div>
        <span style="font-size:12px; color:var(--text-secondary); font-weight:600;">Settled in full</span>
    </div>

    <!-- 4. Partially Paid Bills -->
    <div class="stat-card-money" style="display:block; padding:20px 22px;">
        <span style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block;">Partially Paid</span>
        <div style="font-size:24px; font-weight:800; color:var(--text-primary); margin:6px 0 4px 0;">
            <?= number_format($partialCount) ?>
        </div>
        <span style="font-size:12px; color:var(--text-secondary);">Installments ongoing</span>
    </div>

    <!-- 5. Unpaid Bills -->
    <div class="stat-card-money" style="display:block; padding:20px 22px;">
        <span style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block;">Unpaid Bills</span>
        <div style="font-size:24px; font-weight:800; color:var(--text-primary); margin:6px 0 4px 0;">
            <?= number_format($unpaidCount) ?>
        </div>
        <span style="font-size:12px; color:var(--text-secondary);">Awaiting initial payment</span>
    </div>
</div>

<!-- Main Workspace Grid: Recent Payments (2 cols) + Quick Actions & Method Breakdown (1 col) -->
<div style="display:grid; grid-template-columns: 2fr 1fr; gap:20px; align-items:start;">
    <!-- Left Column: Recent Transactions -->
    <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
            <div style="display:flex; align-items:center; gap:8px;">
                <span class="material-symbols-outlined" style="color:#7c3aed;">receipt_long</span>
                <h2 style="font-size:16px; font-weight:800; color:var(--text-primary);">Recent Payment Transactions</h2>
            </div>
            <a href="../payments/history.php" style="font-size:12px; color:var(--primary); font-weight:700; text-decoration:none;">
                View All History →
            </a>
        </div>

        <?php if (empty($recentPayments)): ?>
            <div style="text-align:center; padding:40px 20px; color:var(--text-muted);">
                <span class="material-symbols-outlined" style="font-size:48px; opacity:0.4;">point_of_sale</span>
                <p style="margin-top:10px; font-size:14px;">No payment transactions recorded yet.</p>
                <a href="../payments/record.php" class="btn btn-primary btn-sm" style="margin-top:12px;">Record First Payment</a>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>TX Number</th>
                            <th>Patient</th>
                            <th>Amount Paid</th>
                            <th>Method</th>
                            <th>Date / Time</th>
                            <th>Receipt</th>
                            <th style="text-align:right;">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recentPayments as $p): 
                            $mClass = 'method-cash';
                            if ($p['payment_method'] === 'GCash') $mClass = 'method-gcash';
                            elseif ($p['payment_method'] === 'Bank Transfer') $mClass = 'method-bank';
                            elseif (in_array($p['payment_method'], ['Credit Card', 'Debit Card'])) $mClass = 'method-card';
                        ?>
                            <tr>
                                <td>
                                    <span style="font-family:monospace; font-weight:600; color:#000000; font-size:12px;">
                                        <?= htmlspecialchars($p['transaction_number']) ?>
                                    </span>
                                    <div style="font-size:11px; font-weight:600; color:#000000;">
                                        Bill: <?= htmlspecialchars($p['bill_number']) ?>
                                    </div>
                                </td>

                                <td>
                                    <div style="font-weight:600; color:#000000; font-size:13px;">
                                        <?= htmlspecialchars($p['first_name'] . ' ' . $p['last_name']) ?>
                                    </div>
                                    <span style="font-size:11px; font-weight:600; color:#000000; font-family:monospace;">
                                        <?= htmlspecialchars($p['patient_code']) ?>
                                    </span>
                                </td>

                                <td>
                                    <span class="amount-display amount-paid" style="font-size:14px; font-weight:600; color:#000000;">
                                        ₱<?= number_format($p['amount'], 2) ?>
                                    </span>
                                    <?php if ($p['status'] === 'Voided'): ?>
                                        <span class="badge badge-voided" style="font-size:9px; display:block; width:fit-content; margin-top:2px;">VOIDED</span>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <span class="method-badge <?= $mClass ?>">
                                        <?= htmlspecialchars($p['payment_method']) ?>
                                    </span>
                                    <?php if (!empty($p['payment_reference'])): ?>
                                        <div style="font-size:10px; color:var(--text-muted); font-family:monospace; margin-top:2px;">
                                            Ref: <?= htmlspecialchars($p['payment_reference']) ?>
                                        </div>
                                    <?php endif; ?>
                                </td>

                                <td>
                                    <div style="font-size:12px; font-weight:600; color:#000000;">
                                        <?= date('M j, Y', strtotime($p['payment_date'])) ?>
                                    </div>
                                    <span style="font-size:11px; font-weight:600; color:#000000;">
                                        <?= date('h:i A', strtotime($p['payment_date'])) ?>
                                    </span>
                                </td>

                                <td>
                                    <?php if (!empty($p['receipt_number'])): ?>
                                        <span style="font-family:monospace; font-weight:600; font-size:11px; color:#000000;">
                                            <?= htmlspecialchars($p['receipt_number']) ?>
                                        </span>
                                    <?php else: ?>
                                        <span style="font-size:11px; font-weight:600; color:#000000;">None</span>
                                    <?php endif; ?>
                                </td>

                                <td style="text-align:right;">
                                    <?php if (!empty($p['receipt_number'])): ?>
                                        <a href="../receipts/print.php?tx=<?= urlencode($p['transaction_number']) ?>" 
                                           class="btn btn-secondary btn-sm" style="font-size:11px; padding:3px 8px; display:inline-flex; align-items:center; gap:4px;" title="Print Official Receipt">
                                            <span class="material-symbols-outlined" style="font-size:14px;">print</span>
                                            Receipt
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

    <!-- Right Column: Quick Actions & Today's Channels -->
    <div style="display:flex; flex-direction:column; gap:20px;">
        <!-- Quick Actions Card -->
        <div class="card">
            <h3 style="font-size:15px; font-weight:800; color:var(--text-primary); margin-bottom:14px; display:flex; align-items:center; gap:8px;">
                <span class="material-symbols-outlined" style="color:#7c3aed;">flash_on</span>
                Cashier Fast Desk Actions
            </h3>
            
            <div style="display:flex; flex-direction:column; gap:10px;">
                <a href="../payments/record.php" class="btn btn-primary" style="display:flex; align-items:center; justify-content:center; gap:8px; padding:10px; font-weight:700;">
                    <span class="material-symbols-outlined" style="font-size:18px;">point_of_sale</span>
                    <span>Accept Patient Payment</span>
                </a>

                <a href="../balances/balances.php" class="btn btn-secondary" style="display:flex; align-items:center; justify-content:center; gap:8px; padding:10px; font-weight:700;">
                    <span class="material-symbols-outlined" style="font-size:18px;">account_balance_wallet</span>
                    <span>Look Up Patient Balances</span>
                </a>

                <a href="../receipts/receipts.php" class="btn btn-secondary" style="display:flex; align-items:center; justify-content:center; gap:8px; padding:10px; font-weight:700;">
                    <span class="material-symbols-outlined" style="font-size:18px;">receipt</span>
                    <span>Reprint Past Receipt</span>
                </a>

                <a href="../reports/reports.php" class="btn btn-secondary" style="display:flex; align-items:center; justify-content:center; gap:8px; padding:10px; font-weight:700;">
                    <span class="material-symbols-outlined" style="font-size:18px;">query_stats</span>
                    <span>Generate Daily Audit Report</span>
                </a>
            </div>
        </div>

        <!-- Today's Payment Channel Breakdown -->
        <div class="card">
            <h3 style="font-size:15px; font-weight:800; color:var(--text-primary); margin-bottom:12px; display:flex; align-items:center; gap:8px;">
                <span class="material-symbols-outlined" style="color:#7c3aed;">account_balance</span>
                Today's Channel Breakdown
            </h3>

            <?php if (empty($methodBreakdown)): ?>
                <p style="font-size:12px; color:var(--text-muted); text-align:center; padding:15px 0;">No collections recorded today.</p>
            <?php else: ?>
                <div style="display:flex; flex-direction:column; gap:10px;">
                    <?php foreach ($methodBreakdown as $mb): 
                        $pct = ($todayCollected > 0) ? round(($mb['total'] / $todayCollected) * 100) : 0;
                    ?>
                        <div>
                            <div style="display:flex; justify-content:space-between; align-items:center; font-size:12px; font-weight:700; margin-bottom:4px;">
                                <span><?= htmlspecialchars($mb['payment_method']) ?> (<?= $mb['count'] ?>)</span>
                                <span class="amount-display amount-paid">₱<?= number_format($mb['total'], 2) ?></span>
                            </div>
                            <div style="background:#e2e8f0; height:6px; border-radius:3px; overflow:hidden;">
                                <div style="background:#7c3aed; height:100%; width: <?= $pct ?>%;"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
// Live clock updater
setInterval(() => {
    const now = new Date();
    const clock = document.getElementById('liveClock');
    if (clock) {
        clock.innerText = 'Terminal Clock: ' + now.toLocaleTimeString();
    }
}, 1000);
</script>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>

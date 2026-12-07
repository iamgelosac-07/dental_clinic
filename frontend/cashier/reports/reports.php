<?php
/**
 * Cashier Financial Collection Reports & Audit Analytics
 * Location: dental_clinic/frontend/cashier/reports/reports.php
 */
require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requireCashierAuth();

$db = getDB();

// Period Filter Presets
$preset = $_GET['preset'] ?? 'today'; // 'today', 'yesterday', 'this_week', 'this_month', 'all', 'custom'
$today = date('Y-m-d');

if ($preset === 'today') {
    $dateFrom = $today;
    $dateTo   = $today;
    $periodLabel = 'Today (' . date('M j, Y') . ')';
} elseif ($preset === 'yesterday') {
    $dateFrom = date('Y-m-d', strtotime('-1 day'));
    $dateTo   = $dateFrom;
    $periodLabel = 'Yesterday (' . date('M j, Y', strtotime($dateFrom)) . ')';
} elseif ($preset === 'this_week') {
    $dayOfWeek = (int)date('N');
    $dateFrom = date('Y-m-d', strtotime('-' . ($dayOfWeek - 1) . ' days'));
    $dateTo   = date('Y-m-d', strtotime('+' . (7 - $dayOfWeek) . ' days'));
    $periodLabel = 'This Week (' . date('M j', strtotime($dateFrom)) . ' – ' . date('M j, Y', strtotime($dateTo)) . ')';
} elseif ($preset === 'this_month') {
    $dateFrom = date('Y-m-01');
    $dateTo   = date('Y-m-t');
    $periodLabel = 'This Month (' . date('F Y') . ')';
} elseif ($preset === 'custom') {
    $dateFrom = !empty($_GET['date_from']) ? $_GET['date_from'] : $today;
    $dateTo   = !empty($_GET['date_to']) ? $_GET['date_to'] : $today;
    $periodLabel = date('M j, Y', strtotime($dateFrom)) . ' to ' . date('M j, Y', strtotime($dateTo));
} else { // 'all'
    $dateFrom = '2000-01-01';
    $dateTo   = '2099-12-31';
    $periodLabel = 'All Time Records';
}

$methodFilter = trim($_GET['method'] ?? '');

// 1. Total Collections in the Period (Valid only)
$stmtSum = $db->prepare("
    SELECT COALESCE(SUM(amount), 0) AS total_collected, COUNT(*) AS tx_count
    FROM payments 
    WHERE DATE(payment_date) BETWEEN ? AND ? AND status = 'Valid'
");
$stmtSum->execute([$dateFrom, $dateTo]);
$sumRow = $stmtSum->fetch();
$totalCollected = (float)$sumRow['total_collected'];
$totalTxCount = (int)$sumRow['tx_count'];

// 2. Collections by Payment Method in the Period
$stmtMethods = $db->prepare("
    SELECT payment_method, COUNT(*) AS count, COALESCE(SUM(amount), 0) AS total
    FROM payments 
    WHERE DATE(payment_date) BETWEEN ? AND ? AND status = 'Valid'
    GROUP BY payment_method
    ORDER BY total DESC
");
$stmtMethods->execute([$dateFrom, $dateTo]);
$methodReport = $stmtMethods->fetchAll();

// 3. Transactions by Cashier in the Period
$stmtCashiers = $db->prepare("
    SELECT u.full_name AS cashier_name, COUNT(*) AS count, COALESCE(SUM(p.amount), 0) AS total
    FROM payments p
    JOIN users u ON p.cashier_id = u.id
    WHERE DATE(p.payment_date) BETWEEN ? AND ? AND p.status = 'Valid'
    GROUP BY p.cashier_id
    ORDER BY total DESC
");
$stmtCashiers->execute([$dateFrom, $dateTo]);
$cashierReport = $stmtCashiers->fetchAll();

// 4. Invoices / Bills Status Distribution in the Period
$stmtBills = $db->prepare("
    SELECT status, COUNT(*) AS count, COALESCE(SUM(total_amount), 0) AS total_billed, COALESCE(SUM(paid_amount), 0) AS total_paid, COALESCE(SUM(balance_amount), 0) AS total_balance
    FROM bills
    WHERE DATE(created_at) BETWEEN ? AND ?
    GROUP BY status
");
$stmtBills->execute([$dateFrom, $dateTo]);
$billsDistribution = $stmtBills->fetchAll();

// 5. Voided / Reversed Transactions in the Period
$stmtVoids = $db->prepare("
    SELECT p.*, pt.patient_code, pt.first_name, pt.last_name, u.full_name AS cashier_name, b.bill_number
    FROM payments p
    JOIN patients pt ON p.patient_id = pt.id
    JOIN users u ON p.cashier_id = u.id
    JOIN bills b ON p.bill_id = b.id
    WHERE DATE(p.payment_date) BETWEEN ? AND ? AND p.status = 'Voided'
    ORDER BY p.payment_date DESC
");
$stmtVoids->execute([$dateFrom, $dateTo]);
$voidedTransactions = $stmtVoids->fetchAll();
$totalVoidedAmount = 0;
foreach ($voidedTransactions as $v) $totalVoidedAmount += (float)$v['amount'];

// 6. Itemized Transactions List for the Period
$sqlList = "
    SELECT p.*, 
           b.bill_number,
           pt.patient_code, pt.first_name, pt.last_name,
           u.full_name AS cashier_name,
           r.receipt_number
    FROM payments p
    JOIN bills b ON p.bill_id = b.id
    JOIN patients pt ON p.patient_id = pt.id
    JOIN users u ON p.cashier_id = u.id
    LEFT JOIN receipts r ON r.payment_id = p.id
    WHERE DATE(p.payment_date) BETWEEN ? AND ?
";
$paramsList = [$dateFrom, $dateTo];
if (!empty($methodFilter)) {
    $sqlList .= " AND p.payment_method = ?";
    $paramsList[] = $methodFilter;
}
$sqlList .= " ORDER BY p.payment_date DESC";
$stmtList = $db->prepare($sqlList);
$stmtList->execute($paramsList);
$periodTransactions = $stmtList->fetchAll();

$pageTitle = 'Financial Collection Reports';
$activeNav = 'reports';
require_once __DIR__ . '/../shared/header.php';
?>

<!-- Header Toolbar -->
<div class="card" style="margin-bottom: 20px;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
        <div>
            <h1 style="font-size:22px; font-weight:800; color:#7c3aed; display:flex; align-items:center; gap:8px;">
                <span class="material-symbols-outlined" style="color:#7c3aed; font-size:28px;">query_stats</span>
                Financial Collection Reports &amp; Audit
            </h1>
            <p style="font-size:13px; color:var(--text-secondary); margin-top:2px;">
                Period: <strong><?= htmlspecialchars($periodLabel) ?></strong>. Actual database transactions and collection audit summaries.
            </p>
        </div>

        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <button type="button" class="btn btn-secondary btn-sm" onclick="window.print()" style="display:inline-flex; align-items:center; gap:6px;">
                <span class="material-symbols-outlined" style="font-size:16px;">print</span>
                Print Report Sheet
            </button>
            <a href="../payments/record.php" class="btn btn-primary btn-sm" style="display:inline-flex; align-items:center; gap:6px;">
                <span class="material-symbols-outlined" style="font-size:16px;">add</span>
                Record Payment
            </a>
        </div>
    </div>
</div>

<!-- Preset Period Filter Buttons & Custom Date Range -->
<div class="card no-print" style="margin-bottom: 20px;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:12px;">
        <!-- Preset Chips -->
        <div style="display:inline-flex; border:1px solid #ddd6fe; border-radius:var(--radius-sm); overflow:hidden;">
            <a href="reports.php?preset=today" 
               style="padding:7px 14px; font-size:12px; font-weight:700; text-decoration:none; background:<?= ($preset==='today') ? '#7c3aed' : '#fff' ?>; color:<?= ($preset==='today') ? '#fff' : '#7c3aed' ?>;">
                Today
            </a>
            <a href="reports.php?preset=yesterday" 
               style="padding:7px 14px; font-size:12px; font-weight:700; text-decoration:none; background:<?= ($preset==='yesterday') ? '#7c3aed' : '#fff' ?>; color:<?= ($preset==='yesterday') ? '#fff' : '#7c3aed' ?>;">
                Yesterday
            </a>
            <a href="reports.php?preset=this_week" 
               style="padding:7px 14px; font-size:12px; font-weight:700; text-decoration:none; background:<?= ($preset==='this_week') ? '#7c3aed' : '#fff' ?>; color:<?= ($preset==='this_week') ? '#fff' : '#7c3aed' ?>;">
                This Week
            </a>
            <a href="reports.php?preset=this_month" 
               style="padding:7px 14px; font-size:12px; font-weight:700; text-decoration:none; background:<?= ($preset==='this_month') ? '#7c3aed' : '#fff' ?>; color:<?= ($preset==='this_month') ? '#fff' : '#7c3aed' ?>;">
                This Month
            </a>
            <a href="reports.php?preset=all" 
               style="padding:7px 14px; font-size:12px; font-weight:700; text-decoration:none; background:<?= ($preset==='all') ? '#7c3aed' : '#fff' ?>; color:<?= ($preset==='all') ? '#fff' : '#7c3aed' ?>;">
                All Time
            </a>
        </div>

        <!-- Custom Date Range Form -->
        <form method="GET" action="reports.php" style="display:flex; align-items:center; gap:8px; margin:0;">
            <input type="hidden" name="preset" value="custom">
            <span style="font-size:12px; font-weight:700; color:var(--text-muted);">Custom:</span>
            <input type="date" name="date_from" value="<?= htmlspecialchars($dateFrom) ?>" class="form-control" style="width:auto; font-size:12px; padding:6px 8px;">
            <span style="font-size:12px; color:var(--text-muted);">to</span>
            <input type="date" name="date_to" value="<?= htmlspecialchars($dateTo) ?>" class="form-control" style="width:auto; font-size:12px; padding:6px 8px;">
            <button type="submit" class="btn btn-secondary btn-sm" style="padding:6px 12px; font-size:12px;">Apply</button>
        </form>
    </div>
</div>

<!-- Primary Metrics Summary -->
<div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(210px, 1fr)); gap:16px; margin-bottom:20px;">
    <div class="card" style="padding:16px;">
        <span style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block;">Total Collections</span>
        <div class="amount-display" style="font-size:24px; color:var(--text-primary); margin-top:4px;">
            ₱<?= number_format($totalCollected, 2) ?>
        </div>
        <span style="font-size:11px; color:var(--text-secondary);"><?= $totalTxCount ?> valid transaction(s)</span>
    </div>

    <div class="card" style="padding:16px;">
        <span style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block;">Voided / Reversed</span>
        <div class="amount-display" style="font-size:24px; color:var(--text-primary); margin-top:4px;">
            ₱<?= number_format($totalVoidedAmount, 2) ?>
        </div>
        <span style="font-size:11px; color:var(--text-secondary);"><?= count($voidedTransactions) ?> voided transaction(s)</span>
    </div>

    <div class="card" style="padding:16px;">
        <span style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block;">Average per Transaction</span>
        <div style="font-size:24px; font-weight:800; color:var(--text-primary); margin-top:4px;">
            ₱<?= ($totalTxCount > 0) ? number_format($totalCollected / $totalTxCount, 2) : '0.00' ?>
        </div>
        <span style="font-size:11px; color:var(--text-secondary);">Per valid customer payment</span>
    </div>
</div>

<!-- Breakdown Grids: Payment Methods & Cashier Performance -->
<div style="display:grid; grid-template-columns: 1fr 1fr; gap:20px; margin-bottom:20px;">
    <!-- Payment Methods Breakdown -->
    <div class="card">
        <h3 style="font-size:15px; font-weight:800; color:var(--text-primary); margin-bottom:14px; display:flex; align-items:center; gap:8px;">
            <span class="material-symbols-outlined" style="color:#7c3aed;">credit_card</span>
            Collections by Payment Method
        </h3>

        <?php if (empty($methodReport)): ?>
            <p style="font-size:13px; color:var(--text-muted); text-align:center; padding:20px;">No collections recorded in this period.</p>
        <?php else: ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Payment Channel</th>
                        <th style="text-align:center;">Transactions</th>
                        <th style="text-align:right;">Total Amount</th>
                        <th style="text-align:right;">Share</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($methodReport as $mr): 
                        $pct = ($totalCollected > 0) ? round(($mr['total'] / $totalCollected) * 100, 1) : 0;
                        $mClass = 'method-cash';
                        if ($mr['payment_method'] === 'GCash') $mClass = 'method-gcash';
                        elseif ($mr['payment_method'] === 'Bank Transfer') $mClass = 'method-bank';
                        elseif (in_array($mr['payment_method'], ['Credit Card', 'Debit Card'])) $mClass = 'method-card';
                    ?>
                        <tr>
                            <td>
                                <span class="method-badge <?= $mClass ?>">
                                    <?= htmlspecialchars($mr['payment_method']) ?>
                                </span>
                            </td>
                            <td style="text-align:center; font-weight:600; color:#000000;"><?= $mr['count'] ?></td>
                            <td style="text-align:right; font-weight:600; color:#000000;">₱<?= number_format($mr['total'], 2) ?></td>
                            <td style="text-align:right; font-size:12px; font-weight:600; color:#000000;"><?= $pct ?>%</td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>

    <!-- Collections by Cashier -->
    <div class="card">
        <h3 style="font-size:15px; font-weight:800; color:var(--text-primary); margin-bottom:14px; display:flex; align-items:center; gap:8px;">
            <span class="material-symbols-outlined" style="color:#7c3aed;">badge</span>
            Collections by Staff Cashier
        </h3>

        <?php if (empty($cashierReport)): ?>
            <p style="font-size:13px; color:var(--text-muted); text-align:center; padding:20px;">No cashier transactions recorded in this period.</p>
        <?php else: ?>
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Cashier Name</th>
                        <th style="text-align:center;">Transactions</th>
                        <th style="text-align:right;">Total Collected</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($cashierReport as $cr): ?>
                        <tr>
                            <td style="font-weight:600; color:#000000;"><?= htmlspecialchars($cr['cashier_name']) ?></td>
                            <td style="text-align:center; font-weight:600; color:#000000;"><?= $cr['count'] ?></td>
                            <td style="text-align:right; font-weight:600; color:#000000;">₱<?= number_format($cr['total'], 2) ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        <?php endif; ?>
    </div>
</div>

<!-- Detailed Transactions Table for the Period -->
<div class="card">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
        <h2 style="font-size:16px; font-weight:700; color:var(--text-primary);">
            Itemized Period Transactions (<?= count($periodTransactions) ?>)
        </h2>
        <span style="font-size:12px; color:var(--text-secondary);">
            Showing all payments in <?= htmlspecialchars($periodLabel) ?>
        </span>
    </div>

    <?php if (empty($periodTransactions)): ?>
        <p style="text-align:center; padding:30px; color:var(--text-muted); font-size:13px;">No transactions found for this period.</p>
    <?php else: ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Date &amp; Time</th>
                        <th>TX #</th>
                        <th>Patient Name</th>
                        <th>Bill Reference</th>
                        <th>Payment Channel</th>
                        <th>Receipt #</th>
                        <th>Cashier</th>
                        <th>Status</th>
                        <th style="text-align:right;">Amount</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($periodTransactions as $pt): 
                        $mClass = 'method-cash';
                        if ($pt['payment_method'] === 'GCash') $mClass = 'method-gcash';
                        elseif ($pt['payment_method'] === 'Bank Transfer') $mClass = 'method-bank';
                        elseif (in_array($pt['payment_method'], ['Credit Card', 'Debit Card'])) $mClass = 'method-card';
                    ?>
                        <tr>
                            <td style="font-weight:600; color:#000000;"><?= date('M j, Y h:i A', strtotime($pt['payment_date'])) ?></td>
                            <td style="font-family:monospace; font-weight:600; color:#000000;"><?= htmlspecialchars($pt['transaction_number']) ?></td>
                            <td style="font-weight:600; color:#000000;"><?= htmlspecialchars($pt['first_name'] . ' ' . $pt['last_name']) ?> (<?= htmlspecialchars($pt['patient_code']) ?>)</td>
                            <td style="font-weight:600; color:#000000;"><?= htmlspecialchars($pt['bill_number']) ?></td>
                            <td>
                                <span class="method-badge <?= $mClass ?>">
                                    <?= htmlspecialchars($pt['payment_method']) ?>
                                </span>
                                <?php if (!empty($pt['payment_reference'])): ?>
                                    <div style="font-size:10px; color:var(--text-muted); font-family:monospace; margin-top:2px;">
                                        Ref: <?= htmlspecialchars($pt['payment_reference']) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td style="font-family:monospace; font-weight:600; color:#000000;"><?= htmlspecialchars($pt['receipt_number'] ?: '-') ?></td>
                            <td style="font-weight:600; color:#000000;"><?= htmlspecialchars($pt['cashier_name']) ?></td>
                            <td>
                                <span class="badge <?= ($pt['status'] === 'Valid') ? 'badge-paid' : 'badge-voided' ?>" style="background:transparent; border:none; padding:0; box-shadow:none;">
                                    <?= htmlspecialchars($pt['status']) ?>
                                </span>
                            </td>
                            <td style="text-align:right; font-weight:600; color:<?= ($pt['status'] === 'Valid') ? '#000000' : '#94a3b8' ?>;">
                                ₱<?= number_format($pt['amount'], 2) ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>

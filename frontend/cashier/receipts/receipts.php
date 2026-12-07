<?php
/**
 * Cashier Receipts Management & Reprint Log Module
 * Location: dental_clinic/frontend/cashier/receipts/receipts.php
 */
require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requireCashierAuth();

$db = getDB();

$searchQuery = trim($_GET['search'] ?? '');
$dateFrom    = trim($_GET['date_from'] ?? '');
$dateTo      = trim($_GET['date_to'] ?? '');
$period      = isset($_GET['period']) ? trim($_GET['period']) : (($dateFrom !== '' || $dateTo !== '') ? 'all' : 'today');

if ($period === 'today') {
    $dateFrom = date('Y-m-d');
    $dateTo   = date('Y-m-d');
} elseif ($period === 'this_week') {
    $dateFrom = date('Y-m-d', strtotime('monday this week'));
    $dateTo   = date('Y-m-d', strtotime('sunday this week'));
} elseif ($period === 'this_month') {
    $dateFrom = date('Y-m-01');
    $dateTo   = date('Y-m-t');
}

$sql = "
    SELECT r.*, 
           p.transaction_number, p.amount, p.payment_method, p.payment_date, p.status AS payment_status,
           b.bill_number, b.total_amount, b.balance_amount,
           pt.patient_code, pt.first_name, pt.last_name, pt.contact_number,
           u.full_name AS cashier_name
    FROM receipts r
    JOIN payments p ON r.payment_id = p.id
    JOIN bills b ON r.bill_id = b.id
    JOIN patients pt ON r.patient_id = pt.id
    JOIN users u ON r.issued_by = u.id
    WHERE 1=1
";
$params = [];

if (!empty($searchQuery)) {
    $sql .= " AND (r.receipt_number LIKE ? OR p.transaction_number LIKE ? OR b.bill_number LIKE ? OR pt.patient_code LIKE ? OR pt.first_name LIKE ? OR pt.last_name LIKE ?)";
    $like = "%{$searchQuery}%";
    $params = array_merge($params, [$like, $like, $like, $like, $like, $like]);
}

if (!empty($dateFrom)) {
    $sql .= " AND DATE(r.issued_at) >= ?";
    $params[] = $dateFrom;
}

if (!empty($dateTo)) {
    $sql .= " AND DATE(r.issued_at) <= ?";
    $params[] = $dateTo;
}

$sql .= " ORDER BY r.issued_at DESC, r.id DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$receipts = $stmt->fetchAll();

$pageTitle = 'Official Receipts Log';
$activeNav = 'receipts';
require_once __DIR__ . '/../shared/header.php';
?>

<!-- Header Toolbar -->
<div class="card" style="margin-bottom: 20px;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
        <div>
            <h1 style="font-size:22px; font-weight:800; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
                <span class="material-symbols-outlined" style="color:#7c3aed; font-size:28px;">receipt</span>
                Official Receipts &amp; Reprint Log
            </h1>
            <p style="font-size:13px; color:var(--text-secondary); margin-top:2px;">
                Issued payment receipts, print history, and audit watermarking for customer documentation.
            </p>
        </div>

        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <a href="../payments/record.php" class="btn btn-primary btn-sm" style="display:inline-flex; align-items:center; gap:6px;">
                <span class="material-symbols-outlined" style="font-size:16px;">point_of_sale</span>
                Record New Payment
            </a>
            <a href="../payments/history.php" class="btn btn-secondary btn-sm" style="display:inline-flex; align-items:center; gap:6px;">
                <span class="material-symbols-outlined" style="font-size:16px;">receipt_long</span>
                Payment Transactions
            </a>
        </div>
    </div>
</div>

<!-- Search & Date Filter Bar -->
<div class="card" style="margin-bottom: 20px;">
    <form method="GET" action="receipts.php" id="rcptFilterForm" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)) 120px; gap:12px; align-items:end; margin:0;">
        <div>
            <label style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block; margin-bottom:4px;">Search Receipts</label>
            <input type="text" name="search" class="form-control" placeholder="OR #, TX #, Patient name or ID..." value="<?= htmlspecialchars($searchQuery) ?>" style="font-size:13px; padding:7px 10px;">
        </div>

        <div>
            <label style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block; margin-bottom:4px;">Date Period</label>
            <select name="period" id="rcptDatePeriod" class="form-control" style="font-size:13px; padding:7px 10px;" onchange="applyRcptPeriod(this.value)">
                <option value="today" <?= ($period === 'today') ? 'selected' : '' ?>>Today</option>
                <option value="this_week" <?= ($period === 'this_week') ? 'selected' : '' ?>>This Week</option>
                <option value="this_month" <?= ($period === 'this_month') ? 'selected' : '' ?>>This Month</option>
                <option value="all" <?= ($period === 'all') ? 'selected' : '' ?>>All</option>
            </select>
        </div>

        <div>
            <label style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block; margin-bottom:4px;">From Date</label>
            <input type="date" name="date_from" id="rcptDateFrom" class="form-control" value="<?= htmlspecialchars($dateFrom) ?>" onchange="document.getElementById('rcptDatePeriod').value='all'" style="font-size:13px; padding:7px 10px;">
        </div>

        <div>
            <label style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block; margin-bottom:4px;">To Date</label>
            <input type="date" name="date_to" id="rcptDateTo" class="form-control" value="<?= htmlspecialchars($dateTo) ?>" onchange="document.getElementById('rcptDatePeriod').value='all'" style="font-size:13px; padding:7px 10px;">
        </div>

        <div style="display:flex; gap:6px; align-items:center;">
            <button type="submit" class="btn btn-primary" style="flex:1; height:42px; padding:0 14px; font-size:13px; display:inline-flex; align-items:center; justify-content:center;">Filter</button>
            <a href="receipts.php" class="btn btn-secondary" style="height:42px; padding:0 12px; font-size:13px; display:inline-flex; align-items:center; justify-content:center;" title="Reset Filters">
                <span class="material-symbols-outlined" style="font-size:18px;">refresh</span>
            </a>
        </div>
    </form>
</div>
<script>
function applyRcptPeriod(val) {
    if (val === 'all') {
        document.getElementById('rcptDateFrom').value = '';
        document.getElementById('rcptDateTo').value = '';
    }
    document.getElementById('rcptFilterForm').submit();
}
</script>

<!-- Receipts Table -->
<div class="card">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
        <h2 style="font-size:16px; font-weight:700; color:var(--text-primary);">
            Issued Receipts (<?= count($receipts) ?>)
        </h2>
        <span style="font-size:12px; color:var(--text-secondary);">
            Official Tax &amp; Clinic Invoicing
        </span>
    </div>

    <?php if (empty($receipts)): ?>
        <div style="text-align:center; padding:50px 20px; color:var(--text-muted);">
            <span class="material-symbols-outlined" style="font-size:48px; opacity:0.4;">receipt</span>
            <p style="margin-top:10px; font-size:15px; font-weight:600;">No receipt records found.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Receipt #</th>
                        <th>Issued Date &amp; Time</th>
                        <th>Patient Details</th>
                        <th>Transaction Code</th>
                        <th>Amount Paid</th>
                        <th>Issued By</th>
                        <th>Reprints</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($receipts as $rcpt): ?>
                        <tr style="<?= ($rcpt['payment_status'] === 'Voided') ? 'opacity:0.65; background:#fafafa;' : '' ?>">
                            <td>
                                <span style="font-family:monospace; font-weight:600; color:#000000; font-size:13px;">
                                    <?= htmlspecialchars($rcpt['receipt_number']) ?>
                                </span>
                            </td>

                            <td>
                                <div style="font-weight:600; color:#000000; font-size:12px;">
                                    <?= date('M j, Y', strtotime($rcpt['issued_at'])) ?>
                                </div>
                                <span style="font-size:11px; font-weight:600; color:#000000;">
                                    <?= date('h:i A', strtotime($rcpt['issued_at'])) ?>
                                </span>
                            </td>

                            <td>
                                <div style="font-weight:600; color:#000000; font-size:13px;">
                                    <?= htmlspecialchars($rcpt['first_name'] . ' ' . $rcpt['last_name']) ?>
                                </div>
                                <span style="font-size:11px; font-weight:600; color:#000000; font-family:monospace;">
                                    <?= htmlspecialchars($rcpt['patient_code']) ?>
                                </span>
                            </td>

                            <td>
                                <span style="font-family:monospace; font-weight:700; color:#059669; font-size:12px;">
                                    <?= htmlspecialchars($rcpt['transaction_number']) ?>
                                </span>
                                <div style="font-size:11px; color:var(--text-muted);">
                                    <?= htmlspecialchars($rcpt['payment_method']) ?>
                                </div>
                            </td>

                            <td>
                                <span class="amount-display amount-paid" style="font-size:14px; font-weight:600; color:<?= ($rcpt['payment_status'] === 'Voided') ? '#94a3b8' : '#000000' ?>; <?= ($rcpt['payment_status'] === 'Voided') ? 'text-decoration:line-through;' : '' ?>">
                                    ₱<?= number_format($rcpt['amount'], 2) ?>
                                </span>
                                <?php if ($rcpt['payment_status'] === 'Voided'): ?>
                                    <span class="badge badge-voided" style="font-size:9px; display:block; width:fit-content; margin-top:2px;">VOIDED</span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <div style="font-size:12px; font-weight:600; color:#000000;">
                                    <?= htmlspecialchars($rcpt['cashier_name']) ?>
                                </div>
                            </td>

                            <td>
                                <?php if ($rcpt['reprint_count'] > 0): ?>
                                    <span class="badge" style="background:#fef3c7; color:#000000; font-size:10px; font-weight:600;">
                                        Reprinted x<?= $rcpt['reprint_count'] ?>
                                    </span>
                                <?php else: ?>
                                    <span style="font-size:11px; font-weight:600; color:#000000;">Original</span>
                                <?php endif; ?>
                            </td>

                            <td style="text-align:right;">
                                <a href="print.php?id=<?= $rcpt['id'] ?>" 
                                   class="btn btn-secondary btn-sm" style="display:inline-flex; align-items:center; gap:4px; font-size:11px; padding:4px 10px; font-weight:700;" title="Print or View Official Receipt">
                                    <span class="material-symbols-outlined" style="font-size:15px;">print</span>
                                    <span><?= ($rcpt['reprint_count'] > 0) ? 'Reprint' : 'Print' ?></span>
                                </a>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>

<?php
/**
 * Cashier Patient Balances & Accounts Ledger Module
 * Location: dental_clinic/frontend/cashier/balances/balances.php
 */
require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requireCashierAuth();

$db = getDB();

// Filters
$searchQuery  = trim($_GET['search'] ?? '');
$statusFilter = trim($_GET['status'] ?? '');
$dateFrom     = trim($_GET['date_from'] ?? '');
$dateTo       = trim($_GET['date_to'] ?? '');
$period       = isset($_GET['period']) ? trim($_GET['period']) : (($dateFrom !== '' || $dateTo !== '') ? 'all' : 'today');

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
    SELECT b.*, 
           pt.patient_code, pt.first_name, pt.last_name, pt.contact_number, pt.email,
           u.full_name AS dentist_name,
           a.appointment_code, a.service_type
    FROM bills b
    JOIN patients pt ON b.patient_id = pt.id
    LEFT JOIN users u ON b.dentist_id = u.id
    LEFT JOIN appointments a ON b.appointment_id = a.id
    WHERE 1=1
";
$params = [];

if (!empty($searchQuery)) {
    $sql .= " AND (b.bill_number LIKE ? OR pt.patient_code LIKE ? OR pt.first_name LIKE ? OR pt.last_name LIKE ?)";
    $like = "%{$searchQuery}%";
    $params = array_merge($params, [$like, $like, $like, $like]);
}

if (!empty($statusFilter)) {
    $sql .= " AND b.status = ?";
    $params[] = $statusFilter;
}

if (!empty($dateFrom)) {
    $sql .= " AND DATE(b.created_at) >= ?";
    $params[] = $dateFrom;
}

if (!empty($dateTo)) {
    $sql .= " AND DATE(b.created_at) <= ?";
    $params[] = $dateTo;
}

$sql .= " ORDER BY b.created_at DESC, b.id DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$bills = $stmt->fetchAll();

// Calculate Totals for the current filter view
$viewTotalCharges = 0;
$viewTotalDiscounts = 0;
$viewTotalPaid = 0;
$viewTotalBalance = 0;

foreach ($bills as &$b) {
    $feeInfo = get_bill_late_fee_info($b);
    $b['_fee_info'] = $feeInfo;
    $viewTotalCharges += (float)$b['total_amount'];
    $viewTotalDiscounts += (float)$b['discount_amount'];
    $viewTotalPaid += (float)$b['paid_amount'];
    $viewTotalBalance += (float)$feeInfo['effective_balance'];
}
unset($b);

// Count All / Paid / Unpaid for current search + date filters (for filter pills)
$pillSql = "
    SELECT
        COUNT(*) AS all_cnt,
        SUM(CASE WHEN b.status = 'Paid' THEN 1 ELSE 0 END) AS paid_cnt,
        SUM(CASE WHEN b.status = 'Unpaid' THEN 1 ELSE 0 END) AS unpaid_cnt
    FROM bills b
    JOIN patients pt ON b.patient_id = pt.id
    WHERE 1=1
";
$pillParams = [];
if (!empty($searchQuery)) {
    $pillSql .= " AND (b.bill_number LIKE ? OR pt.patient_code LIKE ? OR pt.first_name LIKE ? OR pt.last_name LIKE ?)";
    $like = "%{$searchQuery}%";
    $pillParams = array_merge($pillParams, [$like, $like, $like, $like]);
}
if (!empty($dateFrom)) {
    $pillSql .= " AND DATE(b.created_at) >= ?";
    $pillParams[] = $dateFrom;
}
if (!empty($dateTo)) {
    $pillSql .= " AND DATE(b.created_at) <= ?";
    $pillParams[] = $dateTo;
}
$pillStmt = $db->prepare($pillSql);
$pillStmt->execute($pillParams);
$pillCounts = $pillStmt->fetch(PDO::FETCH_ASSOC) ?: ['all_cnt' => 0, 'paid_cnt' => 0, 'unpaid_cnt' => 0];

$pageTitle = 'Patient Balances & Ledger';
$activeNav = 'patient_balances';
require_once __DIR__ . '/../shared/header.php';
?>

<!-- Header Toolbar -->
<div class="card" style="margin-bottom: 20px;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
        <div>
            <h1 style="font-size:22px; font-weight:800; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
                <span class="material-symbols-outlined" style="color:#7c3aed; font-size:28px;">account_balance_wallet</span>
                Patient Balances &amp; Accounts Ledger
            </h1>
            <p style="font-size:13px; color:var(--text-secondary); margin-top:2px;">
                Track clinic receivables, outstanding patient debts, installment schedules, and invoice histories.
            </p>
        </div>

        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <a href="../payments/record.php" class="btn btn-primary btn-sm" style="display:inline-flex; align-items:center; gap:6px;">
                <span class="material-symbols-outlined" style="font-size:16px;">point_of_sale</span>
                Record Payment
            </a>
            <button type="button" class="btn btn-secondary btn-sm" onclick="window.print()" style="display:inline-flex; align-items:center; gap:6px;">
                <span class="material-symbols-outlined" style="font-size:16px;">print</span>
                Print Statement
            </button>
        </div>
    </div>
</div>

<!-- Ledger Summary Metric Chips -->
<div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap:14px; margin-bottom:20px;">
    <div class="card" style="padding:14px;">
        <div style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase;">Total Invoiced</div>
        <div style="font-size:20px; font-weight:800; color:var(--text-primary); margin-top:2px;">
            ₱<?= number_format($viewTotalCharges, 2) ?>
        </div>
        <span style="font-size:11px; color:var(--text-secondary);"><?= count($bills) ?> matching bills</span>
    </div>

    <div class="card" style="padding:14px;">
        <div style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase;">Total Collected</div>
        <div style="font-size:20px; font-weight:800; color:var(--text-primary); margin-top:2px;">
            ₱<?= number_format($viewTotalPaid, 2) ?>
        </div>
        <span style="font-size:11px; color:var(--text-secondary); font-weight:600;">Valid payments</span>
    </div>

    <div class="card" style="padding:14px;">
        <div style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase;">Total Outstanding Due</div>
        <div style="font-size:20px; font-weight:800; color:var(--text-primary); margin-top:2px;">
            ₱<?= number_format($viewTotalBalance, 2) ?>
        </div>
        <span style="font-size:11px; color:var(--text-secondary); font-weight:600;">Receivables due</span>
    </div>

    <div class="card" style="padding:14px;">
        <div style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase;">Discounts Granted</div>
        <div style="font-size:20px; font-weight:800; color:var(--text-primary); margin-top:2px;">
            ₱<?= number_format($viewTotalDiscounts, 2) ?>
        </div>
        <span style="font-size:11px; color:var(--text-muted);">Clinic authorized</span>
    </div>
</div>

<!-- Search & Multi-Filter Bar -->
<div class="card no-print" style="margin-bottom: 20px;">
    <form method="GET" action="balances.php" id="balFilterForm" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(160px, 1fr)) 120px; gap:12px; align-items:end; margin:0;">
        <div>
            <label style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block; margin-bottom:4px;">Search Record</label>
            <input type="text" name="search" class="form-control" placeholder="Patient name, ID, or Bill #..." value="<?= htmlspecialchars($searchQuery) ?>" style="font-size:13px; padding:7px 10px;">
        </div>

        <div>
            <label style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block; margin-bottom:4px;">Date Period</label>
            <select name="period" id="balDatePeriod" class="form-control" style="font-size:13px; padding:7px 10px;" onchange="applyBalPeriod(this.value)">
                <option value="today" <?= ($period === 'today') ? 'selected' : '' ?>>Today</option>
                <option value="this_week" <?= ($period === 'this_week') ? 'selected' : '' ?>>This Week</option>
                <option value="this_month" <?= ($period === 'this_month') ? 'selected' : '' ?>>This Month</option>
                <option value="all" <?= ($period === 'all') ? 'selected' : '' ?>>All</option>
            </select>
        </div>

        <div>
            <label style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block; margin-bottom:4px;">Payment Status</label>
            <select name="status" id="balStatusSelect" class="form-control" style="font-size:13px; padding:7px 10px;" onchange="this.form.submit()">
                <option value="">All Statuses</option>
                <option value="Unpaid" <?= ($statusFilter === 'Unpaid') ? 'selected' : '' ?>>Unpaid (100% Due)</option>
                <option value="Partially Paid" <?= ($statusFilter === 'Partially Paid') ? 'selected' : '' ?>>Partially Paid</option>
                <option value="Paid" <?= ($statusFilter === 'Paid') ? 'selected' : '' ?>>Paid (Zero Balance)</option>
            </select>
        </div>

        <div>
            <label style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block; margin-bottom:4px;">From Date</label>
            <input type="date" name="date_from" id="balDateFrom" class="form-control" value="<?= htmlspecialchars($dateFrom) ?>" onchange="document.getElementById('balDatePeriod').value='all'" style="font-size:13px; padding:7px 10px;">
        </div>

        <div>
            <label style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block; margin-bottom:4px;">To Date</label>
            <input type="date" name="date_to" id="balDateTo" class="form-control" value="<?= htmlspecialchars($dateTo) ?>" onchange="document.getElementById('balDatePeriod').value='all'" style="font-size:13px; padding:7px 10px;">
        </div>

        <div style="display:flex; gap:6px; align-items:center;">
            <button type="submit" class="btn btn-primary" style="flex:1; height:42px; padding:0 14px; font-size:13px; display:inline-flex; align-items:center; justify-content:center;">Filter</button>
            <a href="balances.php" class="btn btn-secondary" style="height:42px; padding:0 12px; font-size:13px; display:inline-flex; align-items:center; justify-content:center;" title="Reset Filters">
                <span class="material-symbols-outlined" style="font-size:18px;">refresh</span>
            </a>
        </div>
    </form>

    <div style="display:flex; align-items:center; gap:8px; flex-wrap:wrap; margin-top:12px; padding-top:12px; border-top:1px solid var(--border);">
        <span style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase; margin-right:4px;">Quick Filter:</span>
        <button type="button"
                class="btn btn-sm <?= $statusFilter === '' ? 'btn-primary' : 'btn-secondary' ?>"
                style="font-size:12px; padding:5px 12px;"
                onclick="applyBalStatus('')">
            All (<?= (int)$pillCounts['all_cnt'] ?>)
        </button>
        <button type="button"
                class="btn btn-sm <?= $statusFilter === 'Paid' ? 'btn-primary' : 'btn-secondary' ?>"
                style="font-size:12px; padding:5px 12px;"
                onclick="applyBalStatus('Paid')">
            Paid (<?= (int)$pillCounts['paid_cnt'] ?>)
        </button>
        <button type="button"
                class="btn btn-sm <?= $statusFilter === 'Unpaid' ? 'btn-primary' : 'btn-secondary' ?>"
                style="font-size:12px; padding:5px 12px;"
                onclick="applyBalStatus('Unpaid')">
            Unpaid (<?= (int)$pillCounts['unpaid_cnt'] ?>)
        </button>
    </div>
</div>
<script>
function applyBalPeriod(val) {
    if (val === 'all') {
        document.getElementById('balDateFrom').value = '';
        document.getElementById('balDateTo').value = '';
    }
    document.getElementById('balFilterForm').submit();
}
function applyBalStatus(statusVal) {
    document.getElementById('balStatusSelect').value = statusVal;
    document.getElementById('balFilterForm').submit();
}
</script>

<!-- Unpaid Balance Policy Notice -->
<div class="card" style="margin-bottom: 16px; padding: 12px 16px; background: #fffbeb; border: 1px solid #fde68a; color: #92400e; font-size: 12.5px; display: flex; align-items: center; gap: 10px;">
    <span class="material-symbols-outlined" style="color: #d97706; font-size: 20px; flex-shrink: 0;">gavel</span>
    <div>
        <strong>Clinic Late Payment Policy (7–14 Days):</strong> Unpaid balances not settled within 7 days of billing automatically incur an additional <strong>₱100.00 per day</strong> penalty from Day 7 up to Day 14.
    </div>
</div>

<!-- Balances Table -->
<div class="card">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
        <h2 style="font-size:16px; font-weight:700; color:var(--text-primary);">
            Patient Invoices &amp; Balances (<?= count($bills) ?>)
        </h2>
        <span style="font-size:12px; color:var(--text-secondary);">
            Synchronized with Clinic Shared Database
        </span>
    </div>

    <?php if (empty($bills)): ?>
        <div style="text-align:center; padding:50px 20px; color:var(--text-muted);">
            <span class="material-symbols-outlined" style="font-size:48px; opacity:0.4;">account_balance_wallet</span>
            <p style="margin-top:10px; font-size:15px; font-weight:600;">No billing records found matching your filter.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Bill # / Date</th>
                        <th>Patient Details</th>
                        <th>Attending Doctor / Appt</th>
                        <th>Total Charges</th>
                        <th>Discount</th>
                        <th>Paid to Date</th>
                        <th>Balance Due</th>
                        <th>Status</th>
                        <th style="text-align:right;" class="no-print">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($bills as $b): 
                        $statusClass = 'badge-unpaid';
                        if ($b['status'] === 'Paid') $statusClass = 'badge-paid';
                        elseif ($b['status'] === 'Partially Paid') $statusClass = 'badge-partially-paid';
                    ?>
                        <tr data-status="<?= htmlspecialchars($b['status']) ?>">
                            <td>
                                <span style="font-family:monospace; font-weight:800; color:#059669; font-size:13px;">
                                    <?= htmlspecialchars($b['bill_number']) ?>
                                </span>
                                <div style="font-size:11px; color:var(--text-muted);">
                                    <?= date('M j, Y', strtotime($b['created_at'])) ?>
                                </div>
                            </td>

                            <td>
                                <div style="font-weight:600; color:#000000; font-size:13px;">
                                    <?= htmlspecialchars($b['first_name'] . ' ' . $b['last_name']) ?>
                                </div>
                                <div style="font-size:11px; font-weight:600; color:#000000;">
                                    <?= htmlspecialchars($b['patient_code']) ?> • <?= htmlspecialchars($b['contact_number'] ?: 'N/A') ?>
                                </div>
                            </td>

                            <td>
                                <div style="font-weight:600; font-size:12px; color:#000000;">
                                    <?= htmlspecialchars($b['dentist_name'] ?: 'Clinic Staff') ?>
                                </div>
                                <?php if (!empty($b['appointment_code'])): ?>
                                    <span style="font-size:11px; font-weight:600; color:#000000; font-family:monospace;">
                                        <?= htmlspecialchars($b['appointment_code']) ?>
                                    </span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <span class="amount-display" style="font-weight:600; color:#000000;">
                                    ₱<?= number_format($b['total_amount'], 2) ?>
                                </span>
                            </td>

                            <td style="white-space:nowrap;">
                                <?php if ((float)$b['discount_amount'] > 0): ?>
                                    <span style="font-weight:600; color:#000000; font-size:12px; white-space:nowrap;">
                                        -₱<?= number_format($b['discount_amount'], 2) ?>
                                    </span>
                                <?php else: ?>
                                    <span style="font-size:12px; font-weight:600; color:#000000;">-</span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <span class="amount-display amount-paid" style="font-weight:600; color:#000000;">
                                    ₱<?= number_format($b['paid_amount'], 2) ?>
                                </span>
                            </td>

                            <td>
                                <?php $bFee = $b['_fee_info']; ?>
                                <span class="amount-display amount-due" style="font-weight:600;">
                                    ₱<?= number_format($bFee['effective_balance'], 2) ?>
                                </span>
                                <?php if ($bFee['is_overdue']): ?>
                                    <div style="font-size:10.5px; color:#dc2626; font-weight:700; margin-top:2px;">
                                        +₱<?= number_format($bFee['late_fee'], 2) ?> late fee (<?= $bFee['penalty_days'] ?>d)
                                    </div>
                                <?php endif; ?>
                            </td>

                            <td>
                                <span class="badge <?= $statusClass ?>" style="background:transparent; border:none; padding:0; box-shadow:none;">
                                    <?= htmlspecialchars($b['status']) ?>
                                </span>
                            </td>

                            <td style="text-align:right;" class="no-print">
                                <div style="display:inline-flex; align-items:center; gap:6px;">
                                    <?php if ($b['status'] !== 'Paid'): ?>
                                        <a href="../payments/record.php?bill_id=<?= $b['id'] ?>" 
                                           class="btn btn-primary btn-sm" style="font-size:11px; padding:4px 8px; font-weight:700;" title="Record Payment">
                                            Pay
                                        </a>
                                    <?php endif; ?>

                                    <button type="button" class="btn btn-secondary btn-sm" style="font-size:11px; padding:4px 8px;"
                                            onclick="viewBillDetails(<?= $b['id'] ?>)" title="View Invoice Ledger">
                                        Details
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- Dynamic Modal for Invoice Ledger Details -->
<div id="billDetailModal" class="modal-backdrop" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(30, 27, 75, 0.45); backdrop-filter:blur(4px); -webkit-backdrop-filter:blur(4px); z-index:1000; align-items:center; justify-content:center;">
    <div class="card" style="width: 580px; max-width: 95%; max-height: 90vh; overflow-y:auto; box-shadow:var(--shadow-xl);">
        <div style="display:flex; justify-content:space-between; align-items:center; padding-bottom:12px; border-bottom:1px solid var(--border); margin-bottom:16px;">
            <h3 style="font-size:17px; font-weight:800; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
                <span class="material-symbols-outlined" style="color:#059669;">receipt</span>
                Invoice &amp; Payment Ledger
            </h3>
            <button type="button" onclick="closeBillDetailModal()" style="background:none; border:none; cursor:pointer; color:var(--text-secondary);">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>

        <div id="billDetailContent" style="font-size:13px;">
            <div style="text-align:center; padding:30px; color:var(--text-muted);">
                <span class="material-symbols-outlined" style="font-size:32px; animation:spin 1s infinite linear;">sync</span>
                <p>Loading invoice records...</p>
            </div>
        </div>

        <div style="display:flex; justify-content:flex-end; gap:8px; border-top:1px solid var(--border); padding-top:14px; margin-top:16px;">
            <button type="button" class="btn btn-secondary btn-sm" onclick="closeBillDetailModal()">Close</button>
        </div>
    </div>
</div>

<script>
function viewBillDetails(billId) {
    document.getElementById('billDetailModal').style.display = 'flex';
    document.getElementById('billDetailContent').innerHTML = '<div style="text-align:center; padding:30px; color:var(--text-muted);"><p>Loading invoice details...</p></div>';

    fetch('get_bill_details.php?id=' + billId)
        .then(response => response.text())
        .then(html => {
            document.getElementById('billDetailContent').innerHTML = html;
        })
        .catch(err => {
            document.getElementById('billDetailContent').innerHTML = '<div class="alert alert-danger">Error loading invoice details.</div>';
        });
}

function closeBillDetailModal() {
    document.getElementById('billDetailModal').style.display = 'none';
}

function saveBillNote(event, billId) {
    event.preventDefault();
    const form = event.target;
    const btn = form.querySelector('button[type="submit"]');
    if (btn) {
        btn.disabled = true;
        btn.textContent = 'Saving...';
    }
    const formData = new FormData(form);
    formData.append('action', 'save_note');
    formData.append('id', billId);

    fetch('get_bill_details.php?id=' + billId, {
        method: 'POST',
        body: formData
    })
    .then(response => response.text())
    .then(html => {
        document.getElementById('billDetailContent').innerHTML = html;
    })
    .catch(() => {
        if (btn) {
            btn.disabled = false;
            btn.textContent = 'Save Note';
        }
        alert('Failed to save billing note.');
    });
    return false;
}
</script>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>

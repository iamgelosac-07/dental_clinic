<?php
/**
 * Cashier Payment Transaction History & Voids Module
 * Location: dental_clinic/frontend/cashier/payments/history.php
 */
require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requireCashierAuth();

$db = getDB();
$cashierId = (int)$_SESSION['user_id'];

// ==========================================
// 1. PROCESS-FIRST ACTIONS: VOID PAYMENT
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'void_payment') {
        $paymentId = (int)($_POST['payment_id'] ?? 0);
        $reason    = trim($_POST['void_reason'] ?? '');

        if (empty($reason)) {
            set_flash('error', 'Mandatory reason is required to void a payment transaction.');
        } else {
            $stmtPay = $db->prepare("SELECT * FROM payments WHERE id = ? FOR UPDATE");
            $stmtPay->execute([$paymentId]);
            $payment = $stmtPay->fetch();

            if (!$payment) {
                set_flash('error', 'Payment transaction not found.');
            } elseif ($payment['status'] === 'Voided') {
                set_flash('error', 'This payment transaction has already been voided.');
            } else {
                $db->beginTransaction();
                try {
                    // 1. Mark Payment as Voided
                    $updPay = $db->prepare("UPDATE payments SET status = 'Voided', notes = CONCAT(COALESCE(notes, ''), ' [VOIDED: ', ?, ']') WHERE id = ?");
                    $updPay->execute([$reason, $paymentId]);

                    // 2. Fetch Bill and Reverse Amount
                    $stmtBill = $db->prepare("SELECT * FROM bills WHERE id = ? FOR UPDATE");
                    $stmtBill->execute([$payment['bill_id']]);
                    $bill = $stmtBill->fetch();

                    if ($bill) {
                        $newPaid = max(0.00, (float)$bill['paid_amount'] - (float)$payment['amount']);
                        $netBill = (float)$bill['total_amount'] - (float)$bill['discount_amount'];
                        $newBalance = max(0.00, $netBill - $newPaid);
                        $newStatus = ($newBalance <= 0.00) ? 'Paid' : (($newPaid > 0) ? 'Partially Paid' : 'Unpaid');

                        $updBill = $db->prepare("UPDATE bills SET paid_amount = ?, balance_amount = ?, status = ? WHERE id = ?");
                        $updBill->execute([$newPaid, $newBalance, $newStatus, $bill['id']]);
                    }

                    // 3. Record in payment_adjustments
                    $insAdj = $db->prepare("
                        INSERT INTO payment_adjustments (payment_id, bill_id, adjustment_type, amount, reason, created_by)
                        VALUES (?, ?, 'Void', ?, ?, ?)
                    ");
                    $insAdj->execute([$paymentId, $payment['bill_id'], $payment['amount'], $reason, $cashierId]);

                    $db->commit();
                    log_activity('PAYMENT_VOID', 'payments', $paymentId, "Voided payment {$payment['transaction_number']} (₱{$payment['amount']}): {$reason}");
                    set_flash('success', "Payment {$payment['transaction_number']} successfully voided. Bill balance adjusted.");
                    header("Location: history.php");
                    exit;
                } catch (Exception $e) {
                    $db->rollBack();
                    set_flash('error', 'Void transaction error: ' . $e->getMessage());
                }
            }
        }
    }
}

// ==========================================
// 2. DATA FILTERS & QUERIES
// ==========================================
$searchQuery  = trim($_GET['search'] ?? '');
$methodFilter = trim($_GET['method'] ?? '');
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
    SELECT p.*, 
           b.bill_number, b.total_amount, b.balance_amount,
           pt.patient_code, pt.first_name, pt.last_name, pt.contact_number,
           u.full_name AS cashier_name,
           r.receipt_number, r.reprint_count
    FROM payments p
    JOIN bills b ON p.bill_id = b.id
    JOIN patients pt ON p.patient_id = pt.id
    JOIN users u ON p.cashier_id = u.id
    LEFT JOIN receipts r ON r.payment_id = p.id
    WHERE 1=1
";
$params = [];

if (!empty($searchQuery)) {
    $sql .= " AND (p.transaction_number LIKE ? OR b.bill_number LIKE ? OR pt.patient_code LIKE ? OR pt.first_name LIKE ? OR pt.last_name LIKE ? OR r.receipt_number LIKE ?)";
    $like = "%{$searchQuery}%";
    $params = array_merge($params, [$like, $like, $like, $like, $like, $like]);
}

if (!empty($methodFilter)) {
    $sql .= " AND p.payment_method = ?";
    $params[] = $methodFilter;
}

if (!empty($statusFilter)) {
    $sql .= " AND p.status = ?";
    $params[] = $statusFilter;
}

if (!empty($dateFrom)) {
    $sql .= " AND DATE(p.payment_date) >= ?";
    $params[] = $dateFrom;
}

if (!empty($dateTo)) {
    $sql .= " AND DATE(p.payment_date) <= ?";
    $params[] = $dateTo;
}

$sql .= " ORDER BY p.payment_date DESC, p.id DESC";

$stmt = $db->prepare($sql);
$stmt->execute($params);
$transactions = $stmt->fetchAll();

// Total collections in current view (valid only)
$totalValidAmount = 0;
$totalVoidedAmount = 0;
foreach ($transactions as $t) {
    if ($t['status'] === 'Valid') {
        $totalValidAmount += (float)$t['amount'];
    } else {
        $totalVoidedAmount += (float)$t['amount'];
    }
}

$pageTitle = 'Payment Transaction History';
$activeNav = 'payment_history';
require_once __DIR__ . '/../shared/header.php';
?>

<!-- Header Toolbar -->
<div class="card" style="margin-bottom: 20px;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
        <div>
            <h1 style="font-size:22px; font-weight:800; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
                <span class="material-symbols-outlined" style="color:#7c3aed; font-size:28px;">receipt_long</span>
                Payment Transaction History
            </h1>
            <p style="font-size:13px; color:var(--text-secondary); margin-top:2px;">
                Complete audit ledger of clinic payments, receipts, payment channels, and authorized reversals.
            </p>
        </div>

        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <a href="record.php" class="btn btn-primary btn-sm" style="display:inline-flex; align-items:center; gap:6px;">
                <span class="material-symbols-outlined" style="font-size:16px;">add</span>
                Record New Payment
            </a>
            <a href="../receipts/receipts.php" class="btn btn-secondary btn-sm" style="display:inline-flex; align-items:center; gap:6px;">
                <span class="material-symbols-outlined" style="font-size:16px;">receipt</span>
                Receipts Log
            </a>
        </div>
    </div>
</div>

<!-- Financial Filter Summary Cards -->
<div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap:14px; margin-bottom:20px;">
    <div class="card" style="padding:14px;">
        <div style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase;">Valid Collections in View</div>
        <div style="font-size:20px; font-weight:800; color:var(--text-primary); margin-top:2px;">
            ₱<?= number_format($totalValidAmount, 2) ?>
        </div>
        <span style="font-size:11px; color:var(--text-secondary);"><?= count(array_filter($transactions, function($x){ return $x['status']==='Valid'; })) ?> active payments</span>
    </div>

    <div class="card" style="padding:14px;">
        <div style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase;">Voided / Reversed</div>
        <div style="font-size:20px; font-weight:800; color:var(--text-primary); margin-top:2px;">
            ₱<?= number_format($totalVoidedAmount, 2) ?>
        </div>
        <span style="font-size:11px; color:var(--text-secondary);"><?= count(array_filter($transactions, function($x){ return $x['status']==='Voided'; })) ?> voided payments</span>
    </div>

    <div class="card" style="padding:14px;">
        <div style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase;">Total Transactions</div>
        <div style="font-size:20px; font-weight:800; color:var(--text-primary); margin-top:2px;">
            <?= count($transactions) ?>
        </div>
        <span style="font-size:11px; color:var(--text-secondary);">Matching current filters</span>
    </div>
</div>

<!-- Search & Filter Form -->
<div class="card" style="margin-bottom: 20px;">
    <form method="GET" action="history.php" id="histFilterForm" style="display:grid; grid-template-columns: repeat(auto-fit, minmax(150px, 1fr)) 120px; gap:12px; align-items:end; margin:0;">
        <div>
            <label style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block; margin-bottom:4px;">Search Record</label>
            <input type="text" name="search" class="form-control" placeholder="TX #, Receipt #, Name, Bill #..." value="<?= htmlspecialchars($searchQuery) ?>" style="font-size:13px; padding:7px 10px;">
        </div>

        <div>
            <label style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block; margin-bottom:4px;">Date Period</label>
            <select name="period" id="histDatePeriod" class="form-control" style="font-size:13px; padding:7px 10px;" onchange="applyHistPeriod(this.value)">
                <option value="today" <?= ($period === 'today') ? 'selected' : '' ?>>Today</option>
                <option value="this_week" <?= ($period === 'this_week') ? 'selected' : '' ?>>This Week</option>
                <option value="this_month" <?= ($period === 'this_month') ? 'selected' : '' ?>>This Month</option>
                <option value="all" <?= ($period === 'all') ? 'selected' : '' ?>>All</option>
            </select>
        </div>

        <div>
            <label style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block; margin-bottom:4px;">Payment Method</label>
            <select name="method" class="form-control" style="font-size:13px; padding:7px 10px;">
                <option value="">All Methods</option>
                <option value="Cash" <?= ($methodFilter === 'Cash') ? 'selected' : '' ?>>Cash</option>
                <option value="GCash" <?= ($methodFilter === 'GCash') ? 'selected' : '' ?>>GCash</option>
                <option value="Bank Transfer" <?= ($methodFilter === 'Bank Transfer') ? 'selected' : '' ?>>Bank Transfer</option>
            </select>
        </div>

        <div>
            <label style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block; margin-bottom:4px;">Status</label>
            <select name="status" class="form-control" style="font-size:13px; padding:7px 10px;">
                <option value="">All Statuses</option>
                <option value="Valid" <?= ($statusFilter === 'Valid') ? 'selected' : '' ?>>Valid</option>
                <option value="Voided" <?= ($statusFilter === 'Voided') ? 'selected' : '' ?>>Voided</option>
            </select>
        </div>

        <div>
            <label style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block; margin-bottom:4px;">From Date</label>
            <input type="date" name="date_from" id="histDateFrom" class="form-control" value="<?= htmlspecialchars($dateFrom) ?>" onchange="document.getElementById('histDatePeriod').value='all'" style="font-size:13px; padding:7px 10px;">
        </div>

        <div>
            <label style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block; margin-bottom:4px;">To Date</label>
            <input type="date" name="date_to" id="histDateTo" class="form-control" value="<?= htmlspecialchars($dateTo) ?>" onchange="document.getElementById('histDatePeriod').value='all'" style="font-size:13px; padding:7px 10px;">
        </div>

        <div style="display:flex; gap:6px; align-items:center;">
            <button type="submit" class="btn btn-primary" style="flex:1; height:42px; padding:0 14px; font-size:13px; display:inline-flex; align-items:center; justify-content:center;">Filter</button>
            <a href="history.php" class="btn btn-secondary" style="height:42px; padding:0 12px; font-size:13px; display:inline-flex; align-items:center; justify-content:center;" title="Reset Filters">
                <span class="material-symbols-outlined" style="font-size:18px;">refresh</span>
            </a>
        </div>
    </form>
</div>
<script>
function applyHistPeriod(val) {
    if (val === 'all') {
        document.getElementById('histDateFrom').value = '';
        document.getElementById('histDateTo').value = '';
    }
    document.getElementById('histFilterForm').submit();
}
</script>

<!-- Transactions Table -->
<div class="card">
    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:16px;">
        <h2 style="font-size:16px; font-weight:700; color:var(--text-primary);">
            Transactions Recorded (<?= count($transactions) ?>)
        </h2>
        <span style="font-size:12px; color:var(--text-secondary);">
            Official Payment Ledger
        </span>
    </div>

    <?php if (empty($transactions)): ?>
        <div style="text-align:center; padding:50px 20px; color:var(--text-muted);">
            <span class="material-symbols-outlined" style="font-size:48px; opacity:0.4;">receipt_long</span>
            <p style="margin-top:10px; font-size:15px; font-weight:600;">No payment transactions match your query.</p>
        </div>
    <?php else: ?>
        <div class="table-responsive">
            <table class="data-table">
                <thead>
                    <tr>
                        <th>Date &amp; Time</th>
                        <th>TX Number</th>
                        <th>Patient Details</th>
                        <th>Bill Reference</th>
                        <th>Amount Paid</th>
                        <th>Payment Channel</th>
                        <th>Receipt #</th>
                        <th>Cashier</th>
                        <th>Status</th>
                        <th style="text-align:right;">Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($transactions as $tx): 
                        $mClass = 'method-cash';
                        if ($tx['payment_method'] === 'GCash') $mClass = 'method-gcash';
                        elseif ($tx['payment_method'] === 'Bank Transfer') $mClass = 'method-bank';
                        elseif (in_array($tx['payment_method'], ['Credit Card', 'Debit Card'])) $mClass = 'method-card';
                    ?>
                        <tr style="<?= ($tx['status'] === 'Voided') ? 'opacity:0.65; background:#fafafa;' : '' ?>">
                            <td>
                                <div style="font-weight:600; color:#000000; font-size:12px;">
                                    <?= date('M j, Y', strtotime($tx['payment_date'])) ?>
                                </div>
                                <span style="font-size:11px; font-weight:600; color:#000000; font-family:monospace;">
                                    <?= date('h:i A', strtotime($tx['payment_date'])) ?>
                                </span>
                            </td>

                            <td>
                                <span style="font-family:monospace; font-weight:600; color:#000000; font-size:13px;">
                                    <?= htmlspecialchars($tx['transaction_number']) ?>
                                </span>
                            </td>

                            <td>
                                <div style="font-weight:600; color:#000000; font-size:13px;">
                                    <?= htmlspecialchars($tx['first_name'] . ' ' . $tx['last_name']) ?>
                                </div>
                                <span style="font-size:11px; font-weight:600; color:#000000; font-family:monospace;">
                                    <?= htmlspecialchars($tx['patient_code']) ?>
                                </span>
                            </td>

                            <td>
                                <span style="font-family:monospace; font-weight:600; color:#000000; font-size:12px;">
                                    <?= htmlspecialchars($tx['bill_number']) ?>
                                </span>
                            </td>

                            <td>
                                <span class="amount-display amount-paid" style="font-size:14px; font-weight:600; color:<?= ($tx['status'] === 'Voided') ? '#94a3b8' : '#000000' ?>; <?= ($tx['status'] === 'Voided') ? 'text-decoration:line-through;' : '' ?>">
                                    ₱<?= number_format($tx['amount'], 2) ?>
                                </span>
                            </td>

                            <td>
                                <span class="method-badge <?= $mClass ?>">
                                    <?= htmlspecialchars($tx['payment_method']) ?>
                                </span>
                                <?php if (!empty($tx['payment_reference'])): ?>
                                    <div style="font-size:10px; color:var(--text-muted); font-family:monospace; margin-top:2px;">
                                        Ref: <?= htmlspecialchars($tx['payment_reference']) ?>
                                    </div>
                                <?php endif; ?>
                            </td>

                            <td>
                                <?php if (!empty($tx['receipt_number'])): ?>
                                    <span style="font-family:monospace; font-weight:600; font-size:12px; color:#000000;">
                                        <?= htmlspecialchars($tx['receipt_number']) ?>
                                    </span>
                                <?php else: ?>
                                    <span style="font-size:11px; font-weight:600; color:#000000;">-</span>
                                <?php endif; ?>
                            </td>

                            <td>
                                <div style="font-size:12px; font-weight:600; color:#000000;">
                                    <?= htmlspecialchars($tx['cashier_name']) ?>
                                </div>
                            </td>

                            <td>
                                <?php if ($tx['status'] === 'Valid'): ?>
                                    <span class="badge badge-paid" style="background:transparent; border:none; padding:0; box-shadow:none;">Valid</span>
                                <?php else: ?>
                                    <span class="badge badge-voided" style="background:transparent; border:none; padding:0; box-shadow:none;">Voided</span>
                                <?php endif; ?>
                            </td>

                            <td style="text-align:right;">
                                <div style="display:inline-flex; align-items:center; gap:6px;">
                                    <?php if (!empty($tx['receipt_number'])): ?>
                                        <a href="../receipts/print.php?tx=<?= urlencode($tx['transaction_number']) ?>" 
                                           class="btn btn-secondary btn-sm" style="font-size:11px; padding:3px 8px; display:inline-flex; align-items:center; gap:4px;" title="Print Receipt">
                                            <span class="material-symbols-outlined" style="font-size:14px;">print</span>
                                            Receipt
                                        </a>
                                    <?php endif; ?>

                                    <!-- Void button only if Valid -->
                                    <?php if ($tx['status'] === 'Valid'): ?>
                                        <button type="button" class="btn btn-secondary btn-sm" style="font-size:11px; padding:3px 8px; color:#dc2626; border-color:#fecaca;"
                                                onclick='openVoidModal(<?= json_encode($tx) ?>)' title="Void Transaction">
                                            Void
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</div>

<!-- ==========================================
     MODAL: VOID / REVERSE PAYMENT TRANSACTION
     ========================================== -->
<div id="voidModal" class="modal-backdrop" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(30, 27, 75, 0.45); backdrop-filter:blur(4px); -webkit-backdrop-filter:blur(4px); z-index:1000; align-items:center; justify-content:center;">
    <div class="card" style="width: 460px; max-width: 95%; box-shadow:var(--shadow-xl);">
        <div style="display:flex; justify-content:space-between; align-items:center; padding-bottom:12px; border-bottom:1px solid var(--border); margin-bottom:16px;">
            <h3 style="font-size:17px; font-weight:800; color:#dc2626; display:flex; align-items:center; gap:8px;">
                <span class="material-symbols-outlined">cancel</span>
                Void Payment Transaction
            </h3>
            <button type="button" onclick="closeVoidModal()" style="background:none; border:none; cursor:pointer; color:var(--text-secondary);">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>

        <form method="POST" action="history.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="void_payment">
            <input type="hidden" name="payment_id" id="voidPaymentId">

            <div style="background:#fef2f2; border:1px solid #fecaca; border-radius:var(--radius-sm); padding:12px; margin-bottom:14px; font-size:13px; color:#991b1b;">
                <div>Are you sure you want to void transaction <strong id="voidTxCode" style="font-family:monospace;">--</strong>?</div>
                <div style="margin-top:4px;">Amount: <strong id="voidTxAmount">--</strong> for <strong id="voidTxPatient">--</strong></div>
                <p style="font-size:11px; margin-top:6px; color:#b91c1c;">
                    Voiding will restore the invoice balance due and record an immutable audit adjustment.
                </p>
            </div>

            <div class="form-group" style="margin-bottom:16px;">
                <label class="form-label" style="font-weight:700;">Mandatory Void / Reversal Reason <span style="color:#ef4444;">*</span></label>
                <textarea name="void_reason" class="form-control" rows="3" required placeholder="e.g. Accidental duplicate charge entry / Customer payment method changed / Incorrect cash amount entered..."></textarea>
            </div>

            <div style="display:flex; justify-content:flex-end; gap:8px; border-top:1px solid var(--border); padding-top:14px;">
                <button type="button" class="btn btn-secondary btn-sm" onclick="closeVoidModal()">Keep Payment</button>
                <button type="submit" class="btn btn-danger btn-sm" style="background:#dc2626; color:#fff; border:none; font-weight:700;">
                    Confirm Void Transaction
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openVoidModal(tx) {
    document.getElementById('voidPaymentId').value = tx.id;
    document.getElementById('voidTxCode').innerText = tx.transaction_number;
    document.getElementById('voidTxAmount').innerText = '₱' + parseFloat(tx.amount).toFixed(2);
    document.getElementById('voidTxPatient').innerText = tx.first_name + ' ' + tx.last_name;
    document.getElementById('voidModal').style.display = 'flex';
}
function closeVoidModal() {
    document.getElementById('voidModal').style.display = 'none';
}
</script>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>

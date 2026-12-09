<?php
/**
 * Cashier Payment Processing & Recording Module
 * Location: dental_clinic/frontend/cashier/payments/record.php
 */
require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requireCashierAuth();

$db = getDB();
$cashierId = (int)$_SESSION['user_id'];
$todayDate = date('Y-m-d');

// ==========================================
// 1. PROCESS-FIRST ACTIONS
// ==========================================
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    // Action A: Process Payment for Existing Bill
    if ($action === 'process_payment') {
        $billId         = (int)($_POST['bill_id'] ?? 0);
        $amount         = (float)($_POST['amount'] ?? 0);
        $paymentMethod  = trim($_POST['payment_method'] ?? 'Cash');
        $rawRef         = trim($_POST['payment_reference'] ?? '');
        if ($paymentMethod === 'GCash') {
            $paymentRef = substr(preg_replace('/\D+/', '', $rawRef), 0, 11);
        } elseif ($paymentMethod === 'Bank Transfer') {
            $paymentRef = substr(preg_replace('/\D+/', '', $rawRef), 0, 16);
        } else {
            $paymentRef = mb_substr($rawRef, 0, 16);
        }
        $notes          = trim($_POST['notes'] ?? '');

        // Fetch Bill & Verify Balance
        $stmtBill = $db->prepare("SELECT * FROM bills WHERE id = ? FOR UPDATE");
        $stmtBill->execute([$billId]);
        $bill = $stmtBill->fetch();
        $feeInfo = $bill ? get_bill_late_fee_info($bill) : null;
        $maxPayable = $feeInfo ? (float)$feeInfo['effective_balance'] : 0.0;

        if (!$bill) {
            set_flash('error', 'Selected bill record could not be found.');
        } elseif ($bill['status'] === 'Paid' || (float)$bill['balance_amount'] <= 0) {
            set_flash('error', "Bill {$bill['bill_number']} has already been settled in full. No remaining balance due.");
        } elseif ($amount <= 0) {
            set_flash('error', 'Payment amount must be greater than ₱0.00.');
        } elseif ($amount > 100000) {
            set_flash('error', 'Payment amount cannot exceed ₱100,000.00.');
        } elseif ($amount > $maxPayable + 0.001) {
            set_flash('error', 'Payment amount (₱' . number_format($amount, 2) . ') cannot exceed the remaining balance due (₱' . number_format($maxPayable, 2) . ').');
        } else {
            $db->beginTransaction();
            try {
                $year = date('Y');
                $txCount = (int)$db->query("SELECT COALESCE(MAX(id), 0) + 1 FROM payments")->fetchColumn();
                $txNumber = sprintf("PAY-%s-%04d", $year, $txCount);

                $rcptCount = (int)$db->query("SELECT COALESCE(MAX(id), 0) + 1 FROM receipts")->fetchColumn();
                $rcptNumber = sprintf("OR-%s-%04d", $year, $rcptCount);

                $now = date('Y-m-d H:i:s');

                // 1. Insert Payment Record
                $stmtPay = $db->prepare("
                    INSERT INTO payments (
                        transaction_number, bill_id, patient_id, cashier_id, 
                        amount, payment_method, payment_reference, payment_date, status, notes
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Valid', ?)
                ");
                $stmtPay->execute([
                    $txNumber, $billId, $bill['patient_id'], $cashierId,
                    $amount, $paymentMethod, $paymentRef, $now, $notes
                ]);
                $paymentId = $db->lastInsertId();

                // 2. Insert Official Receipt
                $stmtRcpt = $db->prepare("
                    INSERT INTO receipts (receipt_number, payment_id, bill_id, patient_id, issued_by, issued_at, reprint_count, notes)
                    VALUES (?, ?, ?, ?, ?, ?, 0, ?)
                ");
                $stmtRcpt->execute([$rcptNumber, $paymentId, $billId, $bill['patient_id'], $cashierId, $now, 'Initial issuance at cashier desk']);

                // 3. Apply late fee to bill total if overdue & recalculate paid/balance
                $lateFeeApplied = ($feeInfo && $feeInfo['is_overdue']) ? (float)$feeInfo['late_fee'] : 0.0;
                $updatedTotal = (float)$bill['total_amount'] + $lateFeeApplied;
                if ($lateFeeApplied > 0) {
                    $stmtFeeItem = $db->prepare("
                        INSERT INTO bill_items (bill_id, description, quantity, unit_price, subtotal)
                        VALUES (?, ?, 1, ?, ?)
                    ");
                    $stmtFeeItem->execute([
                        $billId,
                        "Late Payment Surcharge ({$feeInfo['penalty_days']} day(s) @ ₱100.00/day, 7-14 day policy)",
                        $lateFeeApplied,
                        $lateFeeApplied
                    ]);
                }

                $newPaid = (float)$bill['paid_amount'] + $amount;
                $netBill = $updatedTotal - (float)$bill['discount_amount'];
                $newBalance = max(0.00, $netBill - $newPaid);
                $newStatus = ($newBalance <= 0.00) ? 'Paid' : 'Partially Paid';

                $stmtUpdBill = $db->prepare("
                    UPDATE bills 
                    SET total_amount = ?, paid_amount = ?, balance_amount = ?, status = ?
                    WHERE id = ?
                ");
                $stmtUpdBill->execute([$updatedTotal, $newPaid, $newBalance, $newStatus, $billId]);

                $db->commit();
                log_activity('PAYMENT_RECORD', 'payments', $paymentId, "Recorded payment {$txNumber} (₱{$amount}) for Bill {$bill['bill_number']}");

                set_flash('success', "Payment {$txNumber} of ₱" . number_format($amount, 2) . " successfully recorded! Official Receipt {$rcptNumber} generated.");
                header("Location: ../receipts/print.php?tx=" . urlencode($txNumber) . "&autoload=1");
                exit;
            } catch (Exception $e) {
                $db->rollBack();
                set_flash('error', 'Payment processing transaction error: ' . $e->getMessage());
            }
        }
    }

    // Action B: Create New Bill and Optional Immediate Payment
    elseif ($action === 'create_bill_and_pay') {
        $patientId       = (int)($_POST['patient_id'] ?? 0);
        $dentistId       = !empty($_POST['dentist_id']) ? (int)$_POST['dentist_id'] : null;
        $appointmentId   = !empty($_POST['appointment_id']) ? (int)$_POST['appointment_id'] : null;
        $serviceDesc     = trim($_POST['service_description'] ?? 'General Dental Procedure');
        $totalAmount     = (float)($_POST['total_amount'] ?? 0);
        $discountAmount  = 0.00;
        $initialPayment  = (float)($_POST['initial_payment'] ?? 0);
        $paymentMethod   = trim($_POST['payment_method'] ?? 'Cash');
        $rawRef          = trim($_POST['payment_reference'] ?? '');
        if ($paymentMethod === 'GCash') {
            $paymentRef = substr(preg_replace('/\D+/', '', $rawRef), 0, 11);
        } elseif ($paymentMethod === 'Bank Transfer') {
            $paymentRef = substr(preg_replace('/\D+/', '', $rawRef), 0, 16);
        } else {
            $paymentRef = mb_substr($rawRef, 0, 16);
        }
        $notes           = trim($_POST['notes'] ?? '');

        if (!$patientId || $totalAmount <= 0) {
            set_flash('error', 'Please select a patient and provide a valid total bill amount greater than ₱0.00.');
        } elseif ($totalAmount > 100000) {
            set_flash('error', 'Total bill amount cannot exceed ₱100,000.00.');
        } elseif ($discountAmount < 0 || $discountAmount > 100000 || $discountAmount >= $totalAmount) {
            set_flash('error', 'Authorized discount must be between ₱0.00 and ₱100,000.00 and less than the total bill amount.');
        } else {
            $netAmount = $totalAmount - $discountAmount;
            if ($initialPayment < 0 || $initialPayment > 100000 || $initialPayment > $netAmount) {
                set_flash('error', 'Initial payment cannot exceed net bill amount due or ₱100,000.00.');
            } else {
                $db->beginTransaction();
                try {
                    $year = date('Y');
                    $billNumber = generate_unique_bill_number($db, $year);

                    $paidAmount = $initialPayment;
                    $balanceAmount = max(0.00, $netAmount - $initialPayment);
                    $status = ($balanceAmount <= 0.00) ? 'Paid' : (($paidAmount > 0) ? 'Partially Paid' : 'Unpaid');

                    // 1. Insert Bill
                    $stmtBill = $db->prepare("
                        INSERT INTO bills (
                            bill_number, patient_id, appointment_id, dentist_id, 
                            total_amount, discount_amount, paid_amount, balance_amount, status, notes, created_by
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmtBill->execute([
                        $billNumber, $patientId, $appointmentId, $dentistId,
                        $totalAmount, $discountAmount, $paidAmount, $balanceAmount, $status, $notes, $cashierId
                    ]);
                    $newBillId = $db->lastInsertId();

                    // 2. Insert Bill Item
                    $stmtItem = $db->prepare("
                        INSERT INTO bill_items (bill_id, description, quantity, unit_price, subtotal)
                        VALUES (?, ?, 1, ?, ?)
                    ");
                    $stmtItem->execute([$newBillId, $serviceDesc, $totalAmount, $totalAmount]);

                    // 3. Process Initial Payment if provided
                    $redirectUrl = "../balances/balances.php";
                    if ($initialPayment > 0) {
                        $txCount = (int)$db->query("SELECT COALESCE(MAX(id), 0) + 1 FROM payments")->fetchColumn();
                        $txNumber = sprintf("PAY-%s-%04d", $year, $txCount);

                        $rcptCount = (int)$db->query("SELECT COALESCE(MAX(id), 0) + 1 FROM receipts")->fetchColumn();
                        $rcptNumber = sprintf("OR-%s-%04d", $year, $rcptCount);

                        $now = date('Y-m-d H:i:s');

                        $stmtPay = $db->prepare("
                            INSERT INTO payments (
                                transaction_number, bill_id, patient_id, cashier_id,
                                amount, payment_method, payment_reference, payment_date, status, notes
                            ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'Valid', ?)
                        ");
                        $stmtPay->execute([
                            $txNumber, $newBillId, $patientId, $cashierId,
                            $initialPayment, $paymentMethod, $paymentRef, $now, $notes
                        ]);
                        $payId = $db->lastInsertId();

                        $stmtRcpt = $db->prepare("
                            INSERT INTO receipts (receipt_number, payment_id, bill_id, patient_id, issued_by, issued_at, reprint_count)
                            VALUES (?, ?, ?, ?, ?, ?, 0)
                        ");
                        $stmtRcpt->execute([$rcptNumber, $payId, $newBillId, $patientId, $cashierId, $now]);

                        $redirectUrl = "../receipts/print.php?tx=" . urlencode($txNumber) . "&autoload=1";
                    }

                    $db->commit();
                    log_activity('BILL_CREATE', 'bills', $newBillId, "Created bill {$billNumber} (₱{$totalAmount}) for patient #{$patientId}");

                    set_flash('success', "Bill {$billNumber} successfully created with status {$status}!");
                    header("Location: {$redirectUrl}");
                    exit;
                } catch (Exception $e) {
                    $db->rollBack();
                    set_flash('error', 'Error creating bill: ' . $e->getMessage());
                }
            }
        }
    }
}

// ==========================================
// 2. DATA QUERY & PREPARATION
// ==========================================
$selectedBillId = !empty($_GET['bill_id']) ? (int)$_GET['bill_id'] : 0;
$selectedPatientId = !empty($_GET['patient_id']) ? (int)$_GET['patient_id'] : 0;
$searchPatient = trim($_GET['search'] ?? '');

// Fetch Existing Outstanding Bills for Selection
$billSql = "
    SELECT b.*, 
           pt.patient_code, pt.first_name, pt.last_name, pt.contact_number,
           u.full_name AS dentist_name,
           a.appointment_code, a.service_type
    FROM bills b
    JOIN patients pt ON b.patient_id = pt.id
    LEFT JOIN users u ON b.dentist_id = u.id
    LEFT JOIN appointments a ON b.appointment_id = a.id
    WHERE b.status IN ('Unpaid', 'Partially Paid')
";
$billParams = [];

if (!empty($searchPatient)) {
    $billSql .= " AND (pt.first_name LIKE ? OR pt.last_name LIKE ? OR pt.patient_code LIKE ? OR b.bill_number LIKE ?)";
    $like = "%{$searchPatient}%";
    $billParams = [$like, $like, $like, $like];
}

$billSql .= " ORDER BY b.id DESC";
$stmtBills = $db->prepare($billSql);
$stmtBills->execute($billParams);
$unpaidBills = $stmtBills->fetchAll();

// If a specific bill was selected
$activeBill = null;
if ($selectedBillId > 0) {
    $stmtAct = $db->prepare("
        SELECT b.*, 
               pt.patient_code, pt.first_name, pt.last_name, pt.contact_number, pt.address,
               u.full_name AS dentist_name,
               a.appointment_code, a.service_type
        FROM bills b
        JOIN patients pt ON b.patient_id = pt.id
        LEFT JOIN users u ON b.dentist_id = u.id
        LEFT JOIN appointments a ON b.appointment_id = a.id
        WHERE b.id = ?
    ");
    $stmtAct->execute([$selectedBillId]);
    $activeBill = $stmtAct->fetch();

    if ($activeBill) {
        $activeBillItems = $db->query("SELECT * FROM bill_items WHERE bill_id = {$selectedBillId}")->fetchAll();
        $activeBillPayments = $db->query("SELECT * FROM payments WHERE bill_id = {$selectedBillId} AND status = 'Valid' ORDER BY payment_date DESC")->fetchAll();
    }
}

// Lookups for "Create New Bill" Modal/Form
$patients = $db->query("SELECT id, patient_code, first_name, last_name, contact_number FROM patients WHERE is_archived = 0 ORDER BY last_name ASC")->fetchAll();
$dentists = $db->query("SELECT id, full_name FROM users WHERE role = 'Dentist' AND status = 'Active' ORDER BY full_name ASC")->fetchAll();
$services = $db->query("SELECT service_name, duration_minutes, standard_fee AS cost FROM services WHERE is_active = 1 ORDER BY service_name ASC")->fetchAll();

$pageTitle = 'Record Patient Payment';
$activeNav = 'record_payment';
require_once __DIR__ . '/../shared/header.php';
?>

<!-- Header Toolbar -->
<div class="card" style="margin-bottom: 20px;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
        <div>
            <h1 style="font-size:22px; font-weight:800; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
                <span class="material-symbols-outlined" style="color:#7c3aed; font-size:28px;">point_of_sale</span>
                Record Patient Payment
            </h1>
            <p style="font-size:13px; color:var(--text-secondary); margin-top:2px;">
                Collect payments for dental procedures, generate official receipts, and update patient ledger balances.
            </p>
        </div>

        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <button type="button" class="btn btn-secondary btn-sm" onclick="openNewBillModal()" style="display:inline-flex; align-items:center; gap:6px;">
                <span class="material-symbols-outlined" style="font-size:16px;">note_add</span>
                Create New Bill
            </button>
            <a href="../balances/balances.php" class="btn btn-secondary btn-sm" style="display:inline-flex; align-items:center; gap:6px;">
                <span class="material-symbols-outlined" style="font-size:16px;">account_balance_wallet</span>
                Patient Balances
            </a>
            <a href="../receipts/receipts.php" class="btn btn-secondary btn-sm" style="display:inline-flex; align-items:center; gap:6px;">
                <span class="material-symbols-outlined" style="font-size:16px;">receipt</span>
                Receipts Log
            </a>
        </div>
    </div>
</div>

<div style="display:grid; grid-template-columns: 1fr 1fr; gap:20px; align-items:start;">
    <!-- LEFT PANEL: Outstanding Bill Selector & Patient Search -->
    <div class="card">
        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:14px;">
            <h2 style="font-size:15px; font-weight:800; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
                <span class="material-symbols-outlined" style="color:#7c3aed;">receipt_long</span>
                Select Bill for Payment
            </h2>
            <span class="badge" style="background:#f3e8ff; color:#6d28d9; border:1px solid #ddd6fe; font-weight:700;">
                <?= count($unpaidBills) ?> Pending Settlement
            </span>
        </div>

        <!-- Search Bar -->
        <form method="GET" action="record.php" style="display:flex; gap:8px; margin-bottom:16px;">
            <input type="text" name="search" class="form-control" placeholder="Search patient name, ID, or Bill #..." value="<?= htmlspecialchars($searchPatient) ?>" style="font-size:13px; padding:7px 10px;">
            <button type="submit" class="btn btn-primary btn-sm" style="padding:7px 12px;">Search</button>
            <?php if (!empty($searchPatient)): ?>
                <a href="record.php" class="btn btn-secondary btn-sm" title="Clear">
                    <span class="material-symbols-outlined" style="font-size:16px;">close</span>
                </a>
            <?php endif; ?>
        </form>

        <!-- List of Unpaid/Partial Bills -->
        <?php if (empty($unpaidBills)): ?>
            <div style="text-align:center; padding:40px 15px; color:var(--text-muted);">
                <span class="material-symbols-outlined" style="font-size:40px; opacity:0.4;">check_circle</span>
                <p style="margin-top:8px; font-size:13px; font-weight:600;">No pending unpaid bills found.</p>
                <button type="button" class="btn btn-primary btn-sm" onclick="openNewBillModal()" style="margin-top:10px;">Create New Bill</button>
            </div>
        <?php else: ?>
            <div style="display:flex; flex-direction:column; gap:8px; max-height:560px; overflow-y:auto; padding-right:4px;">
                <?php foreach ($unpaidBills as $b): 
                    $isSelected = ($activeBill && (int)$activeBill['id'] === (int)$b['id']);
                ?>
                    <div style="padding:12px; border:1px solid <?= $isSelected ? '#7c3aed' : 'var(--border)' ?>; background:<?= $isSelected ? '#f5f3ff' : '#ffffff' ?>; border-radius:var(--radius-sm); cursor:pointer; transition:all 0.15s ease;"
                         onclick="location.href='record.php?bill_id=<?= $b['id'] ?>&search=<?= urlencode($searchPatient) ?>'">
                        <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
                            <span style="font-family:monospace; font-weight:800; color:<?= $isSelected ? '#7c3aed' : 'var(--primary)' ?>; font-size:13px;">
                                <?= htmlspecialchars($b['bill_number']) ?>
                            </span>
                            <span class="badge <?= ($b['status'] === 'Partially Paid') ? 'badge-partially-paid' : 'badge-unpaid' ?>">
                                <?= htmlspecialchars($b['status']) ?>
                            </span>
                        </div>

                        <div style="font-weight:700; color:var(--text-primary); font-size:14px;">
                            <?= htmlspecialchars($b['first_name'] . ' ' . $b['last_name']) ?>
                            <span style="font-size:11px; font-weight:400; color:var(--text-muted);">
                                (<?= htmlspecialchars($b['patient_code']) ?>)
                            </span>
                        </div>

                        <?php $rowFeeInfo = get_bill_late_fee_info($b); ?>
                        <div style="display:flex; justify-content:space-between; align-items:center; font-size:12px; margin-top:6px; color:var(--text-secondary);">
                            <span>Total: ₱<?= number_format($b['total_amount'], 2) ?></span>
                            <span style="font-weight:800; color:#dc2626; font-size:13px;">
                                Due: ₱<?= number_format($rowFeeInfo['effective_balance'], 2) ?>
                            </span>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>

    <!-- RIGHT PANEL: Payment Recording Form -->
    <div class="card">
        <?php if (!$activeBill): ?>
            <div style="text-align:center; padding:60px 20px; color:var(--text-muted);">
                <div style="width:56px; height:56px; border-radius:50%; background:#f3e8ff; color:#7c3aed; display:inline-flex; align-items:center; justify-content:center; margin-bottom:12px;">
                    <span class="material-symbols-outlined" style="font-size:28px;">arrow_back</span>
                </div>
                <h3 style="font-size:16px; font-weight:800; color:var(--text-primary);">Select a Bill from the Left</h3>
                <p style="font-size:13px; color:var(--text-secondary); max-width:360px; margin:6px auto 16px;">
                    Choose a pending patient bill from the left list to record full or partial payments, or click "Create New Bill".
                </p>
                <button type="button" class="btn btn-primary btn-sm" onclick="openNewBillModal()">
                    <span class="material-symbols-outlined" style="font-size:16px;">add</span>
                    Create New Bill
                </button>
            </div>
        <?php else: ?>
            <!-- Active Bill Header Summary -->
            <div style="display:flex; justify-content:space-between; align-items:flex-start; margin-bottom:16px; padding-bottom:14px; border-bottom:1px solid var(--border);">
                <div>
                    <span style="font-family:monospace; font-weight:800; color:#7c3aed; font-size:15px;">
                        <?= htmlspecialchars($activeBill['bill_number']) ?>
                    </span>
                    <h2 style="font-size:17px; font-weight:800; color:var(--text-primary); margin:2px 0 0;">
                        <?= htmlspecialchars($activeBill['first_name'] . ' ' . $activeBill['last_name']) ?>
                    </h2>
                    <span style="font-size:12px; color:var(--text-secondary);">
                        ID: <?= htmlspecialchars($activeBill['patient_code']) ?> • Tel: <?= htmlspecialchars($activeBill['contact_number'] ?: 'N/A') ?>
                    </span>
                </div>
                <span class="badge <?= ($activeBill['status'] === 'Partially Paid') ? 'badge-partially-paid' : 'badge-unpaid' ?>">
                    <?= htmlspecialchars($activeBill['status']) ?>
                </span>
            </div>

            <!-- Financial Summary Matrix -->
            <div style="display:grid; grid-template-columns: repeat(4, 1fr); gap:8px; background:#f8fafc; padding:12px; border-radius:var(--radius-sm); border:1px solid var(--border); margin-bottom:18px; text-align:center;">
                <div>
                    <span style="font-size:10px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block;">Total Charges</span>
                    <div style="font-weight:800; font-size:14px; color:var(--text-primary); margin-top:2px;">
                        ₱<?= number_format($activeBill['total_amount'], 2) ?>
                    </div>
                </div>

                <div>
                    <span style="font-size:10px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block;">Discount</span>
                    <div style="font-weight:800; font-size:14px; color:#64748b; margin-top:2px;">
                        -₱<?= number_format($activeBill['discount_amount'], 2) ?>
                    </div>
                </div>

                <div>
                    <span style="font-size:10px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block;">Paid to Date</span>
                    <div style="font-weight:800; font-size:14px; color:#7c3aed; margin-top:2px;">
                        ₱<?= number_format($activeBill['paid_amount'], 2) ?>
                    </div>
                </div>

                <?php $activeFeeInfo = get_bill_late_fee_info($activeBill); ?>
                <div>
                    <span style="font-size:10px; font-weight:800; color:#dc2626; text-transform:uppercase; display:block;">Remaining Due</span>
                    <div style="font-weight:800; font-size:15px; color:#dc2626; margin-top:2px;">
                        ₱<?= number_format($activeFeeInfo['effective_balance'], 2) ?>
                    </div>
                    <?php if ($activeFeeInfo['is_overdue']): ?>
                        <span style="font-size:10px; color:#b91c1c; font-weight:700;">
                            incl. ₱<?= number_format($activeFeeInfo['late_fee'], 2) ?> late fee (<?= $activeFeeInfo['penalty_days'] ?>d)
                        </span>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Itemized bill details if available -->
            <?php if (!empty($activeBillItems)): ?>
                <div style="margin-bottom:18px;">
                    <label style="font-size:11px; font-weight:700; color:var(--text-muted); text-transform:uppercase; display:block; margin-bottom:6px;">Billed Dental Procedures</label>
                    <div style="background:#fff; border:1px solid var(--border); border-radius:var(--radius-sm); overflow:hidden;">
                        <?php foreach ($activeBillItems as $it): ?>
                            <div style="display:flex; justify-content:space-between; padding:8px 12px; font-size:12px; border-bottom:1px solid #f1f5f9;">
                                <span><?= htmlspecialchars($it['description']) ?> (x<?= $it['quantity'] ?>)</span>
                                <span style="font-weight:700;">₱<?= number_format($it['subtotal'], 2) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Payment Input Form -->
            <form method="POST" action="record.php" id="paymentProcessForm">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="process_payment">
                <input type="hidden" name="bill_id" value="<?= $activeBill['id'] ?>">

                <!-- Payment Amount -->
                <div class="form-group" style="margin-bottom:14px;">
                    <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:4px;">
                        <label class="form-label" style="font-weight:700; margin:0;">Payment Amount (₱) <span style="color:#ef4444;">*</span></label>
                        <button type="button" class="btn btn-secondary btn-sm" style="font-size:11px; padding:2px 6px;" 
                                onclick="document.getElementById('payAmountInput').value = '<?= $activeFeeInfo['effective_balance'] ?>'">
                            Pay Full Balance (₱<?= number_format($activeFeeInfo['effective_balance'], 2) ?>)
                        </button>
                    </div>
                    <input type="number" name="amount" id="payAmountInput" class="form-control" step="0.01" min="1" max="<?= min(100000, (float)$activeFeeInfo['effective_balance']) ?>" required value="<?= min(100000, (float)$activeFeeInfo['effective_balance']) ?>" oninput="clampAmountField(this, <?= min(100000, (float)$activeFeeInfo['effective_balance']) ?>)" style="font-size:16px; font-weight:800; color:#7c3aed; padding:8px 12px;">
                    <span style="font-size:11px; color:var(--text-secondary); margin-top:2px; display:block;">
                        Enter amount to pay. Supports full settlement or partial installments.
                    </span>
                </div>

                <!-- Payment Method -->
                <div class="form-group" style="margin-bottom:14px;">
                    <label class="form-label" style="font-weight:700;">Payment Method <span style="color:#ef4444;">*</span></label>
                    <select name="payment_method" id="mainPaymentMethod" class="form-control" required style="font-size:13px;" onchange="updatePaymentReferenceRules(this.value, document.getElementById('mainPaymentRef'))">
                        <option value="Cash" selected>Cash (Over-the-counter)</option>
                        <option value="GCash">GCash (QR / Mobile Wallet)</option>
                        <option value="Bank Transfer">Bank Transfer (InstaPay / PESONet)</option>
                    </select>
                </div>

                <!-- Electronic Reference Number -->
                <div class="form-group" id="refFieldContainer" style="margin-bottom:14px;">
                    <label class="form-label" style="font-weight:700;">Reference / Trace Number <span id="mainRefHint" style="font-size:11px; font-weight:600; color:#64748b;"></span></label>
                    <input type="text" name="payment_reference" id="mainPaymentRef" class="form-control" maxlength="16" oninput="enforcePaymentReferenceInput(this, document.getElementById('mainPaymentMethod').value)" placeholder="Optional for Cash" style="font-size:13px;">
                </div>

                <!-- Notes -->
                <div class="form-group" style="margin-bottom:18px;">
                    <label class="form-label" style="font-weight:700;">Transaction Notes (Optional)</label>
                    <input type="text" name="notes" class="form-control" placeholder="e.g. Collected at checkout desk, partial payment..." style="font-size:13px;">
                </div>

                <div style="display:flex; justify-content:flex-end; gap:8px; border-top:1px solid var(--border); padding-top:14px;">
                    <a href="record.php" class="btn btn-secondary btn-sm">Cancel</a>
                    <button type="submit" class="btn btn-primary" style="display:inline-flex; align-items:center; gap:6px; font-weight:700; padding:9px 18px;" onclick="return confirm('Confirm receipt of payment and issue Official Receipt?');">
                        <span class="material-symbols-outlined" style="font-size:18px;">receipt</span>
                        Accept Payment &amp; Issue Receipt
                    </button>
                </div>
            </form>
        <?php endif; ?>
    </div>
</div>

<!-- ==========================================
     MODAL: CREATE NEW BILL
     ========================================== -->
<div id="newBillModal" class="modal-backdrop" style="display:none; position:fixed; top:0; left:0; width:100%; height:100%; background:rgba(30, 27, 75, 0.45); backdrop-filter:blur(4px); -webkit-backdrop-filter:blur(4px); z-index:1000; align-items:center; justify-content:center;">
    <div class="card" style="width: 540px; max-width: 95%; max-height: 90vh; overflow-y:auto; box-shadow:var(--shadow-xl);">
        <div style="display:flex; justify-content:space-between; align-items:center; padding-bottom:12px; border-bottom:1px solid var(--border); margin-bottom:16px;">
            <h3 style="font-size:17px; font-weight:800; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
                <span class="material-symbols-outlined" style="color:#7c3aed;">note_add</span>
                Create New Patient Bill
            </h3>
            <button type="button" onclick="closeNewBillModal()" style="background:none; border:none; cursor:pointer; color:var(--text-secondary);">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>

        <form method="POST" action="record.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_bill_and_pay">

            <!-- Select Patient -->
            <div class="form-group" style="margin-bottom:14px;">
                <label class="form-label" style="font-weight:700;">Select Patient <span style="color:#ef4444;">*</span></label>
                <select name="patient_id" class="form-control" required style="font-size:13px;">
                    <option value="">-- Choose Patient --</option>
                    <?php foreach ($patients as $pt): ?>
                        <option value="<?= $pt['id'] ?>">
                            <?= htmlspecialchars($pt['last_name'] . ', ' . $pt['first_name']) ?> (<?= htmlspecialchars($pt['patient_code']) ?>) - <?= htmlspecialchars($pt['contact_number']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Attending Doctor -->
            <div class="form-group" style="margin-bottom:14px;">
                <label class="form-label" style="font-weight:700;">Attending Doctor</label>
                <select name="dentist_id" class="form-control" style="font-size:13px;">
                    <option value="">-- Clinic General / None --</option>
                    <?php foreach ($dentists as $d): ?>
                        <option value="<?= $d['id'] ?>"><?= htmlspecialchars($d['full_name']) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Dental Service Description -->
            <div class="form-group" style="margin-bottom:14px;">
                <label class="form-label" style="font-weight:700;">Dental Service / Procedure <span style="color:#ef4444;">*</span></label>
                <select name="service_description" id="billServiceSelect" class="form-control" required style="font-size:13px;" onchange="updateBillFee(this)">
                    <option value="">-- Select Clinic Service --</option>
                    <?php foreach ($services as $srv): ?>
                        <option value="<?= htmlspecialchars($srv['service_name']) ?>" data-fee="<?= $srv['cost'] ?>">
                            <?= htmlspecialchars($srv['service_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <!-- Total Amount -->
            <div class="form-group" style="margin-bottom:14px;">
                <label class="form-label" style="font-weight:700;">Total Amount (₱) <span style="color:#ef4444;">*</span></label>
                <input type="number" name="total_amount" id="billTotalInput" class="form-control" step="0.01" min="1" max="100000" required placeholder="0.00" oninput="calculateNet()" style="font-weight:700;">
            </div>

            <!-- Immediate Payment Checkbox / Option -->
            <div style="background:#f5f3ff; border:1px solid #ddd6fe; border-radius:var(--radius-sm); padding:12px; margin-bottom:16px;">
                <div style="display:flex; justify-content:space-between; align-items:center; margin-bottom:8px;">
                    <label style="font-weight:800; font-size:13px; color:#5b21b6; margin:0;">Accept Immediate Payment Now</label>
                    <span id="netBillDisplay" style="font-weight:800; font-size:14px; color:#7c3aed;">Net: ₱0.00</span>
                </div>

                <div style="display:grid; grid-template-columns: 1fr 1fr; gap:10px;">
                    <div>
                        <label style="font-size:11px; font-weight:700; color:#5b21b6;">Payment Amount (₱)</label>
                        <input type="number" name="initial_payment" id="initialPayInput" class="form-control" step="0.01" min="0" max="100000" placeholder="0.00" oninput="clampInitialPay()" style="font-size:13px; font-weight:700;">
                    </div>
                    <div>
                        <label style="font-size:11px; font-weight:700; color:#5b21b6;">Payment Method</label>
                        <select name="payment_method" id="modalPaymentMethod" class="form-control" style="font-size:13px;" onchange="updatePaymentReferenceRules(this.value, document.getElementById('modalPaymentRef'), document.getElementById('modalRefHint'))">
                            <option value="Cash">Cash</option>
                            <option value="GCash">GCash</option>
                            <option value="Bank Transfer">Bank Transfer</option>
                        </select>
                    </div>
                </div>

                <div style="margin-top:8px;">
                    <div id="modalRefHint" style="font-size:11px; font-weight:600; color:#5b21b6; margin-bottom:4px;"></div>
                    <input type="text" name="payment_reference" id="modalPaymentRef" class="form-control" maxlength="16" oninput="enforcePaymentReferenceInput(this, document.getElementById('modalPaymentMethod').value)" placeholder="Optional for Cash" style="font-size:12px;">
                </div>
            </div>

            <div style="display:flex; justify-content:flex-end; gap:8px; border-top:1px solid var(--border); padding-top:14px;">
                <button type="button" class="btn btn-secondary btn-sm" onclick="closeNewBillModal()">Cancel</button>
                <button type="submit" class="btn btn-primary btn-sm" style="font-weight:700;">
                    <span class="material-symbols-outlined" style="font-size:16px;">check</span>
                    Save Bill &amp; Process
                </button>
            </div>
        </form>
    </div>
</div>

<script>
function openNewBillModal() {
    document.getElementById('newBillModal').style.display = 'flex';
}
function closeNewBillModal() {
    document.getElementById('newBillModal').style.display = 'none';
}

function updateBillFee(sel) {
    const fee = sel.options[sel.selectedIndex].getAttribute('data-fee');
    if (fee) {
        document.getElementById('billTotalInput').value = fee;
        calculateNet();
    }
}

function clampAmountField(input, maxVal) {
    let raw = String(input.value || '');
    if (raw.includes('.')) {
        const parts = raw.split('.');
        if (parts[1].length > 2) {
            raw = parts[0] + '.' + parts[1].slice(0, 2);
            input.value = raw;
        }
    }
    const num = parseFloat(raw);
    if (!isNaN(num) && num >= maxVal) {
        input.value = Number.isInteger(maxVal) ? String(maxVal) : maxVal.toFixed(2);
        return maxVal;
    }
    return isNaN(num) ? 0 : num;
}

function calculateNet() {
    const totalInput = document.getElementById('billTotalInput');
    const payInput = document.getElementById('initialPayInput');

    const total = clampAmountField(totalInput, 100000);
    const net = Math.min(100000, Math.max(0, total));
    document.getElementById('netBillDisplay').innerText = 'Net: ₱' + net.toLocaleString('en-PH', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    payInput.max = Number.isInteger(net) ? String(net) : net.toFixed(2);
    payInput.value = Number.isInteger(net) ? String(net) : net.toFixed(2);
}

function updatePaymentReferenceRules(method, inputEl, hintEl) {
    if (!inputEl) return;
    if (!hintEl && inputEl.id === 'mainPaymentRef') {
        hintEl = document.getElementById('mainRefHint');
    }
    if (method === 'GCash') {
        inputEl.maxLength = 11;
        inputEl.inputMode = 'numeric';
        inputEl.setAttribute('pattern', '[0-9]{11}');
        inputEl.placeholder = 'GCash Ref # (11 digits only)';
        inputEl.value = String(inputEl.value || '').replace(/\D/g, '').slice(0, 11);
        if (hintEl) hintEl.textContent = '(GCash: 11 digits only)';
    } else if (method === 'Bank Transfer') {
        inputEl.maxLength = 16;
        inputEl.inputMode = 'numeric';
        inputEl.setAttribute('pattern', '[0-9]{1,16}');
        inputEl.placeholder = 'Bank Trace # (16 digits max, numbers only)';
        inputEl.value = String(inputEl.value || '').replace(/\D/g, '').slice(0, 16);
        if (hintEl) hintEl.textContent = '(Bank Transfer: 16 digits max, numbers only)';
    } else {
        inputEl.maxLength = 16;
        inputEl.inputMode = 'text';
        inputEl.removeAttribute('pattern');
        inputEl.placeholder = 'Optional for Cash';
        if (hintEl) hintEl.textContent = '';
    }
}

function enforcePaymentReferenceInput(inputEl, method) {
    if (!inputEl) return;
    if (method === 'GCash') {
        inputEl.value = String(inputEl.value || '').replace(/\D/g, '').slice(0, 11);
    } else if (method === 'Bank Transfer') {
        inputEl.value = String(inputEl.value || '').replace(/\D/g, '').slice(0, 16);
    }
}

document.addEventListener('DOMContentLoaded', function() {
    var mainMethod = document.getElementById('mainPaymentMethod');
    var mainRef = document.getElementById('mainPaymentRef');
    if (mainMethod && mainRef) updatePaymentReferenceRules(mainMethod.value, mainRef);

    var modalMethod = document.getElementById('modalPaymentMethod');
    var modalRef = document.getElementById('modalPaymentRef');
    if (modalMethod && modalRef) updatePaymentReferenceRules(modalMethod.value, modalRef, document.getElementById('modalRefHint'));
});

function clampInitialPay() {
    const payInput = document.getElementById('initialPayInput');
    const maxAllowed = Math.min(100000, parseFloat(payInput.max || 100000));
    clampAmountField(payInput, maxAllowed);
}
</script>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>

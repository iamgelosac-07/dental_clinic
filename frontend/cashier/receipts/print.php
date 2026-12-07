<?php
/**
 * Official Receipt Printable Layout & Issuance Module
 * Location: dental_clinic/frontend/cashier/receipts/print.php
 */
require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requireCashierAuth();

$db = getDB();
$baseUrl = get_base_url();

$receiptId = !empty($_GET['id']) ? (int)$_GET['id'] : 0;
$txNumber  = trim($_GET['tx'] ?? '');
$autoPrint = !empty($_GET['autoload']);

// Fetch receipt by ID or Transaction Number
if ($receiptId > 0) {
    $stmt = $db->prepare("SELECT id FROM receipts WHERE id = ?");
    $stmt->execute([$receiptId]);
    $rcpt = $stmt->fetch();
} elseif (!empty($txNumber)) {
    $stmt = $db->prepare("SELECT r.id FROM receipts r JOIN payments p ON r.payment_id = p.id WHERE p.transaction_number = ?");
    $stmt->execute([$txNumber]);
    $rcpt = $stmt->fetch();
    if ($rcpt) $receiptId = (int)$rcpt['id'];
}

if (empty($receiptId)) {
    die("<div style='font-family:sans-serif;max-width:500px;margin:50px auto;padding:20px;border:1px solid #fca5a5;background:#fef2f2;border-radius:8px;color:#991b1b;'>
        <h3>Receipt Not Found</h3>
        <p>The requested receipt could not be located in the clinic records.</p>
        <p><a href='receipts.php' style='color:#059669;font-weight:bold;'>← Return to Receipts Log</a></p>
    </div>");
}

// Fetch complete receipt, payment, bill, and patient record
$query = "
    SELECT r.*,
           p.transaction_number, p.amount AS paid_amount_now, p.payment_method, p.payment_reference, p.payment_date, p.status AS payment_status, p.notes AS payment_notes,
           b.bill_number, b.total_amount AS bill_total, b.discount_amount AS bill_discount, b.paid_amount AS bill_total_paid, b.balance_amount AS bill_remaining_balance, b.status AS bill_status,
           pt.patient_code, pt.first_name, pt.last_name, pt.contact_number, pt.address,
           u.full_name AS cashier_name,
           a.appointment_code, a.service_type,
           doc.full_name AS dentist_name
    FROM receipts r
    JOIN payments p ON r.payment_id = p.id
    JOIN bills b ON r.bill_id = b.id
    JOIN patients pt ON r.patient_id = pt.id
    JOIN users u ON r.issued_by = u.id
    LEFT JOIN appointments a ON b.appointment_id = a.id
    LEFT JOIN users doc ON b.dentist_id = doc.id
    WHERE r.id = ?
";
$stmt = $db->prepare($query);
$stmt->execute([$receiptId]);
$receipt = $stmt->fetch();

if (!$receipt) {
    die("Receipt record is invalid or unavailable.");
}

// Fetch bill line items
$items = $db->query("SELECT * FROM bill_items WHERE bill_id = {$receipt['bill_id']}")->fetchAll();

// Track Reprint Count if this is a subsequent print
if (isset($_GET['reprinted']) && $_GET['reprinted'] == '1') {
    $db->prepare("UPDATE receipts SET reprint_count = reprint_count + 1, last_reprinted_at = NOW() WHERE id = ?")->execute([$receiptId]);
    $receipt['reprint_count'] += 1;
}

// Clinic branding settings
$clinicName    = get_clinic_setting('clinic_name', 'D.O.C Clinic');
$clinicContact = get_clinic_setting('contact_number', '(02) 8123-4567 / +63 917 555 8899');
$clinicEmail   = get_clinic_setting('email_address', 'billing@docclinic.com');
$clinicAddress = get_clinic_setting('clinic_address', 'Suite 501, Medical Arts Tower, Manila, Philippines');
$taxTin        = 'TIN: 234-567-890-000 Non-VAT Reg.';

// Calculation of previous payments prior to this specific transaction
$netBillAmount = (float)$receipt['bill_total'] - (float)$receipt['bill_discount'];
$currentPaidAmount = (float)$receipt['paid_amount_now'];
$remainingBalanceAfterThis = (float)$receipt['bill_remaining_balance'];
$priorPayments = max(0.00, (float)$receipt['bill_total_paid'] - $currentPaidAmount);

$isReprint = ($receipt['reprint_count'] > 0);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Official Receipt <?= htmlspecialchars($receipt['receipt_number']) ?> - <?= htmlspecialchars($clinicName) ?></title>
    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=Material+Symbols+Outlined:opsz,wght,FILL,GRAD@20..48,100..700,0..1,-50..200&display=swap" rel="stylesheet">
    <link rel="stylesheet" href="../shared/cashier.css">
    <style>
        body {
            background-color: #f1f5f9;
            margin: 0;
            padding: 30px 15px;
            font-family: 'Plus Jakarta Sans', -apple-system, sans-serif;
            color: #0f172a;
        }
        .action-bar {
            max-width: 520px;
            margin: 0 auto 20px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        @media print {
            @page {
                size: A4 portrait;
                margin: 8mm;
            }
            body {
                background: #ffffff !important;
                padding: 0 !important;
                margin: 0 !important;
            }
            .no-print {
                display: none !important;
            }
            .receipt-paper {
                width: 100% !important;
                max-width: 100% !important;
                margin: 0 !important;
                padding: 12px 16px !important;
                box-shadow: none !important;
                border: none !important;
                page-break-inside: avoid;
                break-inside: avoid;
            }
            .reprint-watermark {
                margin-bottom: 8px !important;
                padding: 3px 10px !important;
                font-size: 11px !important;
            }
            .receipt-header {
                padding-bottom: 10px !important;
                margin-bottom: 12px !important;
            }
            .receipt-meta-grid {
                gap: 8px 14px !important;
                margin-bottom: 12px !important;
            }
            .receipt-items-table {
                margin-bottom: 12px !important;
            }
            .receipt-items-table th,
            .receipt-items-table td {
                padding: 6px 8px !important;
            }
            .receipt-totals-box {
                padding: 10px 14px !important;
                margin-bottom: 10px !important;
            }
            .receipt-footer-notes {
                margin-top: 10px !important;
                padding-top: 8px !important;
            }
        }
    </style>
</head>
<body>

<!-- Top Navigation & Print Trigger (Hidden during browser print) -->
<div class="action-bar no-print">
    <a href="receipts.php" style="display:inline-flex; align-items:center; gap:6px; font-size:13px; font-weight:700; color:#059669; text-decoration:none;">
        <span class="material-symbols-outlined" style="font-size:18px;">arrow_back</span>
        <span>Back to Receipts</span>
    </a>

    <div style="display:flex; gap:8px;">
        <button type="button" onclick="triggerPrint()" style="background:#059669; color:#fff; border:none; padding:8px 16px; border-radius:6px; font-weight:700; font-size:13px; cursor:pointer; display:inline-flex; align-items:center; gap:6px;">
            <span class="material-symbols-outlined" style="font-size:16px;">print</span>
            <span>Print Receipt</span>
        </button>
    </div>
</div>

<!-- ==========================================
     OFFICIAL RECEIPT CONTAINER
     ========================================== -->
<div class="receipt-paper">
    <!-- Watermark for Reprints or Voided -->
    <?php if ($receipt['payment_status'] === 'Voided'): ?>
        <div style="text-align:center;">
            <span class="reprint-watermark" style="background:#fee2e2; border-color:#dc2626; color:#991b1b; font-size:13px;">
                *** TRANSACTION VOIDED / CANCELLED ***
            </span>
        </div>
    <?php elseif ($isReprint): ?>
        <div style="text-align:center;">
            <span class="reprint-watermark">
                REPRINTED OFFICIAL RECEIPT (COPY #<?= $receipt['reprint_count'] ?>)
            </span>
        </div>
    <?php endif; ?>

    <!-- Header & Clinic Profile -->
    <div class="receipt-header">
        <div style="width:74px; height:84px; margin:0 auto 8px; display:flex; align-items:center; justify-content:center;">
            <img src="<?= htmlspecialchars($baseUrl) ?>assets/images/doc_clinic_logo.png?v=2" alt="<?= htmlspecialchars($clinicName) ?> Logo" width="74" height="84" style="width:74px; height:84px; object-fit:contain; display:block;">
        </div>
        <h1 class="receipt-title"><?= htmlspecialchars($clinicName) ?></h1>
        <div class="receipt-clinic-sub"><?= htmlspecialchars($clinicAddress) ?></div>
        <div class="receipt-clinic-sub">Contact: <?= htmlspecialchars($clinicContact) ?> • <?= htmlspecialchars($clinicEmail) ?></div>
        <div class="receipt-clinic-sub" style="font-family:monospace; margin-top:2px; font-size:11px;"><?= htmlspecialchars($taxTin) ?></div>

        <div style="display:inline-block; margin-top:12px; padding:3px 14px; background:#059669; color:#ffffff; font-weight:800; border-radius:4px; font-size:12px; letter-spacing:0.5px;">
            OFFICIAL PAYMENT RECEIPT
        </div>
    </div>

    <!-- Receipt Meta Details -->
    <div class="receipt-meta-grid">
        <div>
            <div class="receipt-meta-label">Receipt Number</div>
            <div class="receipt-meta-value" style="font-family:monospace; font-size:13px; color:#059669;">
                <?= htmlspecialchars($receipt['receipt_number']) ?>
            </div>
        </div>

        <div>
            <div class="receipt-meta-label">Transaction Reference</div>
            <div class="receipt-meta-value" style="font-family:monospace; font-size:13px;">
                <?= htmlspecialchars($receipt['transaction_number']) ?>
            </div>
        </div>

        <div>
            <div class="receipt-meta-label">Date &amp; Time</div>
            <div class="receipt-meta-value">
                <?= date('F j, Y - h:i A', strtotime($receipt['payment_date'])) ?>
            </div>
        </div>

        <div>
            <div class="receipt-meta-label">Invoice / Bill #</div>
            <div class="receipt-meta-value" style="font-family:monospace;">
                <?= htmlspecialchars($receipt['bill_number']) ?>
            </div>
        </div>

        <div>
            <div class="receipt-meta-label">Patient Name</div>
            <div class="receipt-meta-value" style="font-size:13px;">
                <?= htmlspecialchars($receipt['first_name'] . ' ' . $receipt['last_name']) ?>
            </div>
        </div>

        <div>
            <div class="receipt-meta-label">Patient ID Code</div>
            <div class="receipt-meta-value" style="font-family:monospace;">
                <?= htmlspecialchars($receipt['patient_code']) ?>
            </div>
        </div>

        <?php if (!empty($receipt['dentist_name'])): ?>
            <div>
                <div class="receipt-meta-label">Attending Doctor</div>
                <div class="receipt-meta-value"><?= htmlspecialchars($receipt['dentist_name']) ?></div>
            </div>
        <?php endif; ?>

        <?php if (!empty($receipt['appointment_code'])): ?>
            <div>
                <div class="receipt-meta-label">Appointment Reference</div>
                <div class="receipt-meta-value" style="font-family:monospace;"><?= htmlspecialchars($receipt['appointment_code']) ?></div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Billed Services Breakdown -->
    <table class="receipt-items-table">
        <thead>
            <tr>
                <th>Description / Procedure</th>
                <th style="text-align:center;">Qty</th>
                <th style="text-align:right;">Rate</th>
                <th style="text-align:right;">Subtotal</th>
            </tr>
        </thead>
        <tbody>
            <?php if (!empty($items)): ?>
                <?php foreach ($items as $item): ?>
                    <tr>
                        <td style="font-weight:600;"><?= htmlspecialchars($item['description']) ?></td>
                        <td style="text-align:center;"><?= $item['quantity'] ?></td>
                        <td style="text-align:right;">₱<?= number_format($item['unit_price'], 2) ?></td>
                        <td style="text-align:right; font-weight:700;">₱<?= number_format($item['subtotal'], 2) ?></td>
                    </tr>
                <?php endforeach; ?>
            <?php else: ?>
                <tr>
                    <td colspan="4" style="font-weight:600;">Dental Clinical Services &amp; Consultation</td>
                </tr>
            <?php endif; ?>
        </tbody>
    </table>

    <!-- Financial Accounting Matrix -->
    <div class="receipt-summary-block">
        <div class="receipt-summary-row">
            <span style="color:#64748b;">Gross Bill Charges:</span>
            <span style="font-weight:700;">₱<?= number_format($receipt['bill_total'], 2) ?></span>
        </div>

        <?php if ((float)$receipt['bill_discount'] > 0): ?>
            <div class="receipt-summary-row">
                <span style="color:#64748b;">Authorized Clinic Discount:</span>
                <span style="font-weight:700; color:#dc2626;">-₱<?= number_format($receipt['bill_discount'], 2) ?></span>
            </div>
        <?php endif; ?>

        <div class="receipt-summary-row" style="font-weight:700; border-top:1px dashed #e2e8f0; padding-top:4px;">
            <span>Net Amount Due:</span>
            <span>₱<?= number_format($netBillAmount, 2) ?></span>
        </div>

        <?php if ($priorPayments > 0): ?>
            <div class="receipt-summary-row">
                <span style="color:#64748b;">Previous Payments Settled:</span>
                <span style="font-weight:600; color:#059669;">₱<?= number_format($priorPayments, 2) ?></span>
            </div>
        <?php endif; ?>

        <!-- Current Transaction Highlight -->
        <div class="receipt-summary-row total">
            <span style="color:#059669;">AMOUNT PAID THIS TRANSACTION:</span>
            <span style="color:#059669; font-size:18px;">₱<?= number_format($currentPaidAmount, 2) ?></span>
        </div>

        <div class="receipt-summary-row" style="margin-top:6px; font-size:12px; color:#64748b;">
            <span>Payment Method:</span>
            <span style="font-weight:700; color:#0f172a;">
                <?= htmlspecialchars($receipt['payment_method']) ?>
                <?= !empty($receipt['payment_reference']) ? ' (Ref: ' . htmlspecialchars($receipt['payment_reference']) . ')' : '' ?>
            </span>
        </div>

        <!-- Remaining Balance After Payment -->
        <div class="receipt-summary-row" style="margin-top:8px; padding-top:6px; border-top:1px solid #cbd5e1; font-weight:700;">
            <span>Remaining Patient Balance:</span>
            <?php if ($remainingBalanceAfterThis <= 0.00): ?>
                <span style="color:#059669; font-weight:800;">₱0.00 (FULLY SETTLED)</span>
            <?php else: ?>
                <span style="color:#dc2626; font-weight:800;">₱<?= number_format($remainingBalanceAfterThis, 2) ?></span>
            <?php endif; ?>
        </div>
    </div>

    <!-- Footer Cashier Info & Terms -->
    <div style="display:flex; justify-content:flex-start; align-items:flex-end; margin-top:14px; padding-top:8px; font-size:12px;">
        <div>
            <div style="font-size:11px; color:#64748b;">Issued By Cashier:</div>
            <div style="font-weight:700; color:#0f172a; margin-top:2px;">
                <?= htmlspecialchars($receipt['cashier_name']) ?>
            </div>
            <div style="font-size:10px; color:#94a3b8;">Staff Terminal ID: #<?= $receipt['issued_by'] ?></div>
        </div>
    </div>

    <div class="receipt-footer-notes">
        <p style="margin:0;">This Official Receipt serves as valid confirmation of dental payment and health insurance claims.</p>
        <p style="margin:4px 0 0;">Thank you for trusting <?= htmlspecialchars($clinicName) ?> with your oral healthcare!</p>
    </div>
</div>

<script>
function triggerPrint() {
    window.print();
    // After triggering print, mark receipt as reprinted on subsequent loads
    const currentUrl = new URL(window.location.href);
    if (!currentUrl.searchParams.has('reprinted')) {
        currentUrl.searchParams.set('reprinted', '1');
        window.history.replaceState({}, '', currentUrl.toString());
    }
}

<?php if ($autoPrint): ?>
window.addEventListener('DOMContentLoaded', () => {
    setTimeout(triggerPrint, 400);
});
<?php endif; ?>
</script>

</body>
</html>

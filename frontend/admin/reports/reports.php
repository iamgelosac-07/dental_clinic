<?php
/**
 * Reports & Analytics Module
 * Location: dental_clinic/frontend/reports/reports.php
 */
$pageTitle = 'Reports';
$activeNav = 'reports';
$customCss = 'reports.css?v=' . time();
$customJs  = 'reports.js?v=' . time();

require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requireAdminAuth();

$db = getDB();
backfill_missing_admin_bills();

$allowedTypes = [
    'appointments'          => 'Appointments',
    'dental_treatments'     => 'Dental Procedures',
    'financial_collections' => 'Cashier Collections',
    'outstanding_balances'  => 'Patient Balances',
    'dentist_appts'         => 'Dentist Load',
    'status_summary'        => 'Status Breakdown',
    'patient_reg'           => 'Patient Registrations',
    'user_accounts'         => 'User Accounts',
    'archived_patients'     => 'Archived Patients',
];

$reportType = $_GET['type'] ?? 'appointments';
if (!isset($allowedTypes[$reportType])) {
    $reportType = 'appointments';
}

$dateFrom  = $_GET['from'] ?? date('Y-m-01');
$dateTo    = $_GET['to']   ?? date('Y-m-t');
$dentistId = !empty($_GET['dentist_id']) ? (int)$_GET['dentist_id'] : null;
$status    = !empty($_GET['status'])     ? trim($_GET['status'])     : null;
$search    = trim($_GET['search'] ?? '');
$exportCsv = isset($_GET['export']) && $_GET['export'] === 'csv';

if ($dateFrom > $dateTo) {
    $tmp = $dateFrom;
    $dateFrom = $dateTo;
    $dateTo = $tmp;
}

$clinicName    = get_clinic_setting('clinic_name',    'D.O.C Clinic');
$clinicAddress = get_clinic_setting('clinic_address', 'Suite 402, Medical Plaza, Metro Manila');
$clinicPhone   = get_clinic_setting('clinic_phone',   '09171404904');

// ─── Build Query & Data based on Report Type ────────────────────────────────
$reportTitle = 'Report';
$headers     = [];
$rows        = [];

switch ($reportType) {

    case 'appointments':
        $reportTitle = 'Appointments Activity Report';
        $headers = ['Code', 'Date', 'Time Window', 'Patient', 'Dentist', 'Procedure', 'Status'];

        $sql = "
            SELECT a.appointment_code,
                   DATE_FORMAT(a.appointment_date, '%b %e, %Y') AS appt_date_fmt,
                   CONCAT(TIME_FORMAT(a.start_time, '%h:%i %p'), ' - ', TIME_FORMAT(a.end_time, '%h:%i %p')) AS time_window,
                   CONCAT(p.first_name, ' ', p.last_name) AS patient_name,
                   u.full_name AS dentist_name,
                   a.service_type,
                   a.status
            FROM appointments a
            JOIN patients p ON a.patient_id = p.id
            JOIN users    u ON a.dentist_id = u.id
            WHERE a.appointment_date BETWEEN ? AND ?
        ";
        $params = [$dateFrom, $dateTo];

        if ($dentistId) {
            $sql .= " AND a.dentist_id = ?";
            $params[] = $dentistId;
        }
        if ($status) {
            $sql .= " AND a.status = ?";
            $params[] = $status;
        }
        if ($search !== '') {
            $sql .= " AND (p.first_name LIKE ? OR p.last_name LIKE ? OR a.appointment_code LIKE ? OR a.service_type LIKE ?)";
            $params[] = "%$search%";
            $params[] = "%$search%";
            $params[] = "%$search%";
            $params[] = "%$search%";
        }
        $sql .= " ORDER BY a.appointment_date DESC, a.start_time DESC";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_NUM);
        break;

    case 'dental_treatments':
        $reportTitle = 'Dental Procedures & Clinical Records Report';
        $headers = ['Record Code', 'Exam Date', 'Patient', 'Dentist', 'Diagnosis', 'Treatment Rendered', 'Fee (PHP)'];

        $sql = "
            SELECT r.record_code,
                   DATE_FORMAT(r.examination_date, '%b %e, %Y'),
                   CONCAT(p.first_name, ' ', p.last_name) AS patient_name,
                   u.full_name AS dentist_name,
                   r.diagnosis,
                   r.treatment_rendered,
                   FORMAT(r.cost, 2)
            FROM dental_records r
            JOIN patients p ON r.patient_id = p.id
            JOIN users    u ON r.dentist_id = u.id
            WHERE r.examination_date BETWEEN ? AND ?
        ";
        $params = [$dateFrom, $dateTo];

        if ($dentistId) {
            $sql .= " AND r.dentist_id = ?";
            $params[] = $dentistId;
        }
        if ($search !== '') {
            $sql .= " AND (p.first_name LIKE ? OR p.last_name LIKE ? OR r.record_code LIKE ? OR r.diagnosis LIKE ? OR r.treatment_rendered LIKE ?)";
            $params[] = "%$search%";
            $params[] = "%$search%";
            $params[] = "%$search%";
            $params[] = "%$search%";
            $params[] = "%$search%";
        }
        $sql .= " ORDER BY r.examination_date DESC, r.id DESC";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_NUM);
        break;

    case 'financial_collections':
        $reportTitle = 'Cashier Payment Collections & Receipts Report';
        $headers = ['TX Number', 'Receipt #', 'Date & Time', 'Patient', 'Bill #', 'Method', 'Cashier', 'Amount (PHP)'];

        $sql = "
            SELECT p.transaction_number,
                   IFNULL(r.receipt_number, '-'),
                   DATE_FORMAT(p.payment_date, '%b %e, %Y %h:%i %p'),
                   CONCAT(pt.first_name, ' ', pt.last_name) AS patient_name,
                   b.bill_number,
                   p.payment_method,
                   u.full_name AS cashier_name,
                   FORMAT(p.amount, 2)
            FROM payments p
            JOIN bills b ON p.bill_id = b.id
            JOIN patients pt ON p.patient_id = pt.id
            JOIN users u ON p.cashier_id = u.id
            LEFT JOIN receipts r ON r.payment_id = p.id
            WHERE p.status = 'Valid'
              AND DATE(p.payment_date) BETWEEN ? AND ?
        ";
        $params = [$dateFrom, $dateTo];
        if ($search !== '') {
            $sql .= " AND (p.transaction_number LIKE ? OR r.receipt_number LIKE ? OR pt.first_name LIKE ? OR pt.last_name LIKE ? OR b.bill_number LIKE ?)";
            $like = "%$search%";
            $params = array_merge($params, [$like, $like, $like, $like, $like]);
        }
        $sql .= " ORDER BY p.payment_date DESC, p.id DESC";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_NUM);
        break;

    case 'outstanding_balances':
        $reportTitle = 'Patient Billing & Cashier Balances Report';
        $headers = ['Bill #', 'Created Date', 'Patient', 'Total Fee', 'Paid', 'Balance Due', 'Status'];

        $sql = "
            SELECT b.bill_number,
                   DATE_FORMAT(b.created_at, '%b %e, %Y'),
                   CONCAT(pt.first_name, ' ', pt.last_name) AS patient_name,
                   FORMAT(b.total_amount - b.discount_amount, 2),
                   FORMAT(b.paid_amount, 2),
                   FORMAT(b.balance_amount, 2),
                   b.status
            FROM bills b
            JOIN patients pt ON b.patient_id = pt.id
            WHERE 1=1
        ";
        $params = [];
        if ($search !== '') {
            $sql .= " AND (b.bill_number LIKE ? OR pt.first_name LIKE ? OR pt.last_name LIKE ? OR b.status LIKE ?)";
            $like = "%$search%";
            $params = [$like, $like, $like, $like];
        }
        $sql .= " ORDER BY FIELD(b.status, 'Unpaid', 'Partially Paid', 'Paid'), b.balance_amount DESC, b.id DESC";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_NUM);
        break;

    case 'dentist_appts':
        $reportTitle = 'Dentist Appointment Load Summary';
        $headers = ['Dentist', 'Email', 'Total Visits', 'Completed', 'Confirmed', 'Pending', 'Cancelled'];

        $stmt = $db->prepare("
            SELECT u.full_name, u.email,
                   COUNT(a.id) AS total_appts,
                   SUM(CASE WHEN a.status = 'Completed' THEN 1 ELSE 0 END) AS completed,
                   SUM(CASE WHEN a.status IN ('Confirmed', 'Approved', 'Checked-in') THEN 1 ELSE 0 END) AS confirmed,
                   SUM(CASE WHEN a.status = 'Pending'   THEN 1 ELSE 0 END) AS pending,
                   SUM(CASE WHEN a.status IN ('Cancelled', 'Rejected', 'No-Show') THEN 1 ELSE 0 END) AS cancelled
            FROM users u
            LEFT JOIN appointments a ON u.id = a.dentist_id
                AND a.appointment_date BETWEEN ? AND ?
            WHERE u.role = 'Dentist'
            GROUP BY u.id, u.full_name, u.email
            ORDER BY total_appts DESC
        ");
        $stmt->execute([$dateFrom, $dateTo]);
        $rows = $stmt->fetchAll(PDO::FETCH_NUM);
        break;

    case 'status_summary':
        $reportTitle = 'Appointment Status Breakdown Report';
        $headers = ['Appointment Status', 'Visit Count', 'Share of Total'];

        $totalStmt = $db->prepare("SELECT COUNT(*) FROM appointments WHERE appointment_date BETWEEN ? AND ?");
        $totalStmt->execute([$dateFrom, $dateTo]);
        $total = (int)$totalStmt->fetchColumn();

        $stmt = $db->prepare("
            SELECT status, COUNT(*) AS cnt
            FROM appointments
            WHERE appointment_date BETWEEN ? AND ?
            GROUP BY status
            ORDER BY cnt DESC
        ");
        $stmt->execute([$dateFrom, $dateTo]);
        foreach ($stmt->fetchAll() as $tr) {
            $pct    = $total > 0 ? round(($tr['cnt'] / $total) * 100, 1) . '%' : '0%';
            $rows[] = [$tr['status'], $tr['cnt'], $pct];
        }
        break;

    case 'patient_reg':
        $reportTitle = 'Patient Registrations Report';
        $headers = ['Patient Code', 'Full Name', 'Birth Date', 'Gender', 'Contact Number', 'Email', 'Registered On'];

        $sql = "
            SELECT patient_code,
                   CONCAT(first_name, ' ', last_name) AS full_name,
                   DATE_FORMAT(date_of_birth, '%b %e, %Y'),
                   gender,
                   contact_number,
                   IFNULL(NULLIF(email, ''), 'None'),
                   DATE_FORMAT(created_at, '%b %e, %Y')
            FROM patients
            WHERE is_archived = 0
              AND DATE(created_at) BETWEEN ? AND ?
        ";
        $params = [$dateFrom, $dateTo];
        if ($search !== '') {
            $sql .= " AND (first_name LIKE ? OR last_name LIKE ? OR patient_code LIKE ? OR contact_number LIKE ?)";
            $params[] = "%$search%";
            $params[] = "%$search%";
            $params[] = "%$search%";
            $params[] = "%$search%";
        }
        $sql .= " ORDER BY created_at DESC";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_NUM);
        break;

    case 'user_accounts':
        $reportTitle = 'System User Accounts Report';
        $headers = ['ID', 'Full Name', 'Username', 'Email', 'Role', 'Status', 'Joined Date'];

        $sql = "
            SELECT id, full_name, username, email, role, status, DATE_FORMAT(created_at, '%b %e, %Y')
            FROM users
            WHERE 1=1
        ";
        $params = [];
        if ($search !== '') {
            $sql .= " AND (full_name LIKE ? OR username LIKE ? OR email LIKE ? OR role LIKE ?)";
            $params[] = "%$search%";
            $params[] = "%$search%";
            $params[] = "%$search%";
            $params[] = "%$search%";
        }
        $sql .= " ORDER BY role ASC, full_name ASC";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_NUM);
        break;

    case 'archived_patients':
        $reportTitle = 'Archived Patient Records Report';
        $headers = ['Patient Code', 'Full Name', 'Gender', 'Contact Number', 'Status', 'Registered On'];

        $sql = "
            SELECT patient_code,
                   CONCAT(first_name, ' ', last_name),
                   gender,
                   contact_number,
                   'Archived',
                   DATE_FORMAT(created_at, '%b %e, %Y')
            FROM patients
            WHERE is_archived = 1
        ";
        $params = [];
        if ($search !== '') {
            $sql .= " AND (first_name LIKE ? OR last_name LIKE ? OR patient_code LIKE ?)";
            $params[] = "%$search%";
            $params[] = "%$search%";
            $params[] = "%$search%";
        }
        $sql .= " ORDER BY created_at DESC";
        $stmt = $db->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_NUM);
        break;
}

// ─── CSV Export (Executed BEFORE any HTML output) ────────────────────────────
if ($exportCsv) {
    log_activity('REPORT_EXPORT', 'reports', null, "Exported {$reportTitle} to CSV.");
    $filename = strtolower(preg_replace('/[^a-zA-Z0-9]+/', '_', $reportTitle)) . '_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    $out = fopen('php://output', 'w');
    fputcsv($out, [$clinicName . ' - ' . $reportTitle]);
    fputcsv($out, ['Period: ' . $dateFrom . ' to ' . $dateTo, 'Generated: ' . date('Y-m-d H:i:s'), 'By: ' . ($_SESSION['full_name'] ?? 'Admin')]);
    fputcsv($out, []);
    fputcsv($out, $headers);
    foreach ($rows as $r) {
        fputcsv($out, $r);
    }
    fclose($out);
    exit;
}

// ─── Summary KPI Metrics for Period ──────────────────────────────────────────
$kpiAppts = 0;
$kpiCompleted = 0;
$kpiRecords = 0;
$kpiNewPatients = 0;

try {
    $s1 = $db->prepare("
        SELECT COUNT(*) AS total_cnt,
               COALESCE(SUM(CASE WHEN status = 'Completed' THEN 1 ELSE 0 END), 0) AS comp_cnt
        FROM appointments
        WHERE appointment_date BETWEEN ? AND ?
    ");
    $s1->execute([$dateFrom, $dateTo]);
    $r1 = $s1->fetch();
    $kpiAppts = (int)($r1['total_cnt'] ?? 0);
    $kpiCompleted = (int)($r1['comp_cnt'] ?? 0);

    $s2 = $db->prepare("SELECT COUNT(*) FROM dental_records WHERE examination_date BETWEEN ? AND ?");
    $s2->execute([$dateFrom, $dateTo]);
    $kpiRecords = (int)$s2->fetchColumn();

    $s3 = $db->prepare("SELECT COUNT(*) FROM patients WHERE is_archived = 0 AND DATE(created_at) BETWEEN ? AND ?");
    $s3->execute([$dateFrom, $dateTo]);
    $kpiNewPatients = (int)$s3->fetchColumn();
} catch (Exception $e) {
    error_log("Reports KPI error: " . $e->getMessage());
}

$dentists = $db->query("SELECT id, full_name FROM users WHERE role = 'Dentist' AND status = 'Active' ORDER BY full_name ASC")->fetchAll();

require_once __DIR__ . '/../shared/header.php';
?>

<!-- 4 Summary KPI Tiles -->
<div class="reports-metrics-grid">
    <div class="report-metric-card">
        <div class="report-metric-info">
            <span class="report-metric-label">Report Rows</span>
            <div class="report-metric-value"><?= number_format(count($rows)) ?></div>
        </div>
        <div class="report-metric-icon">
            <span class="material-symbols-outlined">table_rows</span>
        </div>
    </div>

    <div class="report-metric-card">
        <div class="report-metric-info">
            <span class="report-metric-label">Period Appointments</span>
            <div class="report-metric-value"><?= number_format($kpiAppts) ?></div>
        </div>
        <div class="report-metric-icon">
            <span class="material-symbols-outlined">calendar_month</span>
        </div>
    </div>

    <div class="report-metric-card">
        <div class="report-metric-info">
            <span class="report-metric-label">Procedures Logged</span>
            <div class="report-metric-value"><?= number_format($kpiRecords) ?></div>
        </div>
        <div class="report-metric-icon">
            <span class="material-symbols-outlined">clinical_notes</span>
        </div>
    </div>

    <div class="report-metric-card">
        <div class="report-metric-info">
            <span class="report-metric-label">New Patients</span>
            <div class="report-metric-value"><?= number_format($kpiNewPatients) ?></div>
        </div>
        <div class="report-metric-icon">
            <span class="material-symbols-outlined">person_add</span>
        </div>
    </div>
</div>

<!-- Main Controls Card -->
<div class="card reports-card">
    <div class="reports-header">
        <div>
            <h2 class="reports-title">Clinic Reports &amp; Exports</h2>
            <p class="reports-subtitle">Generate printable summaries and CSV datasets across clinic operations</p>
        </div>
        <div class="reports-header-actions">
            <button type="button" class="btn btn-primary" onclick="printCurrentReport()">
                <span class="material-symbols-outlined" style="font-size:18px;">print</span>
                <span>Print Report</span>
            </button>
        </div>
    </div>

    <!-- Report Type Pills -->
    <div class="report-pills">
        <?php foreach ($allowedTypes as $tKey => $tLabel):
            $tabParams = ['type' => $tKey, 'from' => $dateFrom, 'to' => $dateTo];
        ?>
            <a href="reports.php?<?= htmlspecialchars(http_build_query($tabParams)) ?>"
               class="report-pill <?= $reportType === $tKey ? 'active' : '' ?>">
                <span><?= htmlspecialchars($tLabel) ?></span>
            </a>
        <?php endforeach; ?>
    </div>

    <!-- Maximized Filter & Search Bar -->
    <form method="GET" action="reports.php" id="reportFilterForm" class="reports-filter-form">
        <input type="hidden" name="type" value="<?= htmlspecialchars($reportType) ?>">

        <!-- Row 1: Date Range & Quick Presets -->
        <div class="reports-date-row">
            <div class="date-input-group">
                <label class="date-inline-label" for="reportDateFrom">From</label>
                <input type="date" name="from" id="reportDateFrom" class="form-control date-control" value="<?= htmlspecialchars($dateFrom) ?>">
            </div>

            <div class="date-input-group">
                <label class="date-inline-label" for="reportDateTo">To</label>
                <input type="date" name="to" id="reportDateTo" class="form-control date-control" value="<?= htmlspecialchars($dateTo) ?>">
            </div>

            <div class="date-presets-group">
                <button type="button" class="preset-btn" id="presetToday">Today</button>
                <button type="button" class="preset-btn" id="presetWeek">This Week</button>
                <button type="button" class="preset-btn" id="presetMonth">This Month</button>
                <button type="button" class="preset-btn" id="presetYear">This Year</button>
            </div>
        </div>

        <!-- Row 2: Full-Width Search + Role/Status/Dentist Filters + Apply Button -->
        <div class="reports-search-row">
            <div class="reports-search-box">
                <span class="material-symbols-outlined">search</span>
                <input type="text"
                       name="search"
                       id="reportSearchInput"
                       class="form-control search-input"
                       value="<?= htmlspecialchars($search) ?>"
                       placeholder="Search within report rows (patient, code, dentist, status)...">
            </div>

            <?php if (in_array($reportType, ['appointments', 'dental_treatments'], true)): ?>
                <select name="dentist_id" class="form-select report-filter-select">
                    <option value="">All Dentists</option>
                    <?php foreach ($dentists as $d): ?>
                        <option value="<?= (int)$d['id'] ?>" <?= $dentistId === (int)$d['id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($d['full_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>

            <?php if ($reportType === 'appointments'): ?>
                <select name="status" class="form-select report-filter-select">
                    <option value="">All Statuses</option>
                    <?php foreach (['Confirmed', 'Pending', 'Completed', 'Cancelled', 'No-Show'] as $s): ?>
                        <option value="<?= $s ?>" <?= $status === $s ? 'selected' : '' ?>><?= $s ?></option>
                    <?php endforeach; ?>
                </select>
            <?php endif; ?>

            <button type="submit" class="btn btn-primary report-apply-btn">
                <span class="material-symbols-outlined" style="font-size:18px;">filter_alt</span>
                <span>Apply Filter</span>
            </button>
        </div>
    </form>
</div>

<!-- Printable Report Sheet -->
<div class="printable-report-sheet" id="reportPrintArea">
    <div class="report-sheet-header">
        <div>
            <h2 class="sheet-clinic-name"><?= htmlspecialchars($clinicName) ?></h2>
            <p class="sheet-clinic-sub"><?= htmlspecialchars($clinicAddress) ?> &bull; <?= htmlspecialchars($clinicPhone) ?></p>
        </div>
        <div class="sheet-badge-wrap">
            <span class="sheet-report-badge"><?= htmlspecialchars($reportTitle) ?></span>
        </div>
    </div>

    <div class="report-meta-bar">
        <div class="report-meta-item">
            <span class="meta-label">Date Range</span>
            <strong><?= date('M j, Y', strtotime($dateFrom)) ?> &ndash; <?= date('M j, Y', strtotime($dateTo)) ?></strong>
        </div>
        <div class="report-meta-item">
            <span class="meta-label">Generated On</span>
            <strong><?= date('M j, Y • g:i A') ?></strong>
        </div>
        <div class="report-meta-item">
            <span class="meta-label">Prepared By</span>
            <strong><?= htmlspecialchars($_SESSION['full_name'] ?? 'Dra. Julie B. Surara') ?></strong>
        </div>
        <div class="report-meta-item">
            <span class="meta-label">Total Records</span>
            <strong id="reportVisibleCount"><?= count($rows) ?> entries</strong>
        </div>
    </div>

    <div class="table-responsive">
        <table class="data-table" id="reportDataTable">
            <thead>
                <tr>
                    <?php foreach ($headers as $h): ?>
                        <th><?= htmlspecialchars($h) ?></th>
                    <?php endforeach; ?>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($rows)): ?>
                    <tr>
                        <td colspan="<?= count($headers) ?>" class="reports-empty">
                            No records found for the selected report criteria and date range.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($rows as $r): ?>
                        <tr class="report-data-row">
                            <?php foreach ($r as $idx => $val): ?>
                                <td>
                                    <?php if ($idx === 0): ?>
                                        <span class="report-cell-primary"><?= htmlspecialchars((string)($val ?? '')) ?></span>
                                    <?php else: ?>
                                        <?= htmlspecialchars((string)($val ?? '')) ?>
                                    <?php endif; ?>
                                </td>
                            <?php endforeach; ?>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>

    <div class="report-footer-bar">
        <span><?= htmlspecialchars($clinicName) ?> &bull; Official System Report</span>
        <span>Generated <?= date('Y-m-d H:i') ?></span>
    </div>
</div>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>

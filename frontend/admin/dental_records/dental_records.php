<?php
/**
 * Dental Records Module
 */
$pageTitle = 'Dental Records';
$activeNav = 'dental_records';
$customCss = 'dental_records.css?v=' . time();
$customJs  = 'dental_records.js?v=' . time();

require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requireAdminAuth();

$db = getDB();
backfill_missing_admin_bills();

// Handle POST Actions
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    // 1. Create Dental Record
    if ($action === 'create_record') {
        $patientId     = (int)($_POST['patient_id'] ?? 0);
        $dentistId     = (int)($_POST['dentist_id'] ?? 0);
        $appointmentId = !empty($_POST['appointment_id']) ? (int)$_POST['appointment_id'] : null;
        $examDate      = $_POST['examination_date'] ?? date('Y-m-d');
        $complaint     = trim($_POST['chief_complaint'] ?? '');
        $diagnosis     = trim($_POST['diagnosis'] ?? '');
        $treatment     = trim($_POST['treatment_rendered'] ?? '');
        $prescriptions = trim($_POST['prescriptions'] ?? '');
        $teeth         = trim($_POST['tooth_numbers'] ?? '');
        $followUp      = !empty($_POST['follow_up_date']) ? $_POST['follow_up_date'] : null;
        $cost          = floatval($_POST['cost'] ?? 0);
        $notes         = trim($_POST['notes'] ?? '');

        if (!$patientId || !$dentistId || empty($complaint) || empty($diagnosis) || empty($treatment)) {
            set_flash('error', 'Patient, dentist, chief complaint, diagnosis, and treatment are required.');
        } else {
            try {
                $db->beginTransaction();

                $year = date('Y', strtotime($examDate));
                $nextNum = (int)$db->query("SELECT COALESCE(MAX(id), 0) + 1 FROM dental_records")->fetchColumn();
                $recordCode = sprintf("REC-%s-%04d", $year, $nextNum);

                $stmt = $db->prepare("
                    INSERT INTO dental_records (
                        record_code, patient_id, dentist_id, appointment_id, examination_date,
                        chief_complaint, diagnosis, treatment_rendered, prescriptions,
                        tooth_numbers, follow_up_date, cost, notes
                    ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)
                ");
                $stmt->execute([
                    $recordCode, $patientId, $dentistId, $appointmentId, $examDate,
                    $complaint, $diagnosis, $treatment, $prescriptions,
                    $teeth, $followUp, $cost, $notes
                ]);
                $recId = (int)$db->lastInsertId();

                // If linked to an appointment, mark appointment as Completed
                if ($appointmentId) {
                    $db->prepare("
                        UPDATE appointments
                        SET status = 'Completed', updated_at = NOW()
                        WHERE id = ? AND status NOT IN ('Completed', 'Cancelled', 'Rejected')
                    ")->execute([$appointmentId]);
                }

                // Auto-sync bill to Cashier Desk if cost > 0
                $syncedBillNumber = null;
                if ($cost > 0) {
                    $syncedBillNumber = sync_dental_record_bill(
                        $recId, $patientId, $dentistId, $appointmentId,
                        $recordCode, $diagnosis, $treatment, $cost, $_SESSION['user_id'] ?? 1
                    );
                }

                $db->commit();
                log_activity('DENTAL_RECORD_CREATE', 'dental_records', $recId, "Created record {$recordCode} for patient ID {$patientId}" . ($syncedBillNumber ? " (Synced Bill {$syncedBillNumber} to Cashier)" : ""));
                set_flash('success', "Dental record {$recordCode} added" . ($syncedBillNumber ? " and queued for Cashier ({$syncedBillNumber})." : "."));
                header("Location: dental_records.php");
                exit;
            } catch (Exception $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                error_log("Create dental record error: " . $e->getMessage());
                set_flash('error', 'Failed to save dental record.');
            }
        }
    }

    // 2. Update Dental Record
    elseif ($action === 'update_record') {
        $recordId      = (int)($_POST['record_id'] ?? 0);
        $patientId     = (int)($_POST['patient_id'] ?? 0);
        $dentistId     = (int)($_POST['dentist_id'] ?? 0);
        $appointmentId = !empty($_POST['appointment_id']) ? (int)$_POST['appointment_id'] : null;
        $examDate      = $_POST['examination_date'] ?? date('Y-m-d');
        $complaint     = trim($_POST['chief_complaint'] ?? '');
        $diagnosis     = trim($_POST['diagnosis'] ?? '');
        $treatment     = trim($_POST['treatment_rendered'] ?? '');
        $prescriptions = trim($_POST['prescriptions'] ?? '');
        $teeth         = trim($_POST['tooth_numbers'] ?? '');
        $followUp      = !empty($_POST['follow_up_date']) ? $_POST['follow_up_date'] : null;
        $cost          = floatval($_POST['cost'] ?? 0);
        $notes         = trim($_POST['notes'] ?? '');

        if ($recordId <= 0 || !$patientId || !$dentistId || empty($complaint) || empty($diagnosis) || empty($treatment)) {
            set_flash('error', 'All required clinical fields must be completed.');
        } else {
            try {
                $stmt = $db->prepare("
                    UPDATE dental_records
                    SET patient_id = ?, dentist_id = ?, appointment_id = ?, examination_date = ?,
                        chief_complaint = ?, diagnosis = ?, treatment_rendered = ?, prescriptions = ?,
                        tooth_numbers = ?, follow_up_date = ?, cost = ?, notes = ?
                    WHERE id = ?
                ");
                $stmt->execute([
                    $patientId, $dentistId, $appointmentId, $examDate,
                    $complaint, $diagnosis, $treatment, $prescriptions,
                    $teeth, $followUp, $cost, $notes, $recordId
                ]);

                // Sync updated cost/procedure with Cashier Bill
                $rcStmt = $db->prepare("SELECT record_code FROM dental_records WHERE id = ?");
                $rcStmt->execute([$recordId]);
                $recCodeStr = (string)$rcStmt->fetchColumn();
                if ($cost > 0 && $recCodeStr !== '') {
                    sync_dental_record_bill(
                        $recordId, $patientId, $dentistId, $appointmentId,
                        $recCodeStr, $diagnosis, $treatment, $cost, $_SESSION['user_id'] ?? 1
                    );
                }

                log_activity('DENTAL_RECORD_UPDATE', 'dental_records', $recordId, "Updated dental record ID {$recordId}");
                set_flash('success', 'Dental record updated and synced with Cashier billing.');
                header("Location: dental_records.php");
                exit;
            } catch (Exception $e) {
                error_log("Update dental record error: " . $e->getMessage());
                set_flash('error', 'Failed to update dental record.');
            }
        }
    }

    // 3. Delete Dental Record (moves to Archived)
    elseif ($action === 'delete_record') {
        $recordId = (int)($_POST['record_id'] ?? 0);
        if ($recordId > 0) {
            try {
                $rStmt = $db->prepare("SELECT record_code FROM dental_records WHERE id = ?");
                $rStmt->execute([$recordId]);
                $targetRec = $rStmt->fetch();

                if ($targetRec) {
                    $db->prepare("UPDATE dental_records SET is_archived = 1 WHERE id = ?")->execute([$recordId]);

                    log_activity('DENTAL_RECORD_ARCHIVE', 'dental_records', $recordId, "Archived record {$targetRec['record_code']}");
                    set_flash('success', "Moved record {$targetRec['record_code']} to Archived.");
                }
            } catch (Exception $e) {
                error_log("Archive dental record error: " . $e->getMessage());
                set_flash('error', 'Unable to archive dental record.');
            }
        }
        header("Location: dental_records.php");
        exit;
    }

    // 4. Restore Archived Dental Record
    elseif ($action === 'restore_record') {
        $recordId = (int)($_POST['record_id'] ?? 0);
        if ($recordId > 0) {
            try {
                $rStmt = $db->prepare("SELECT record_code FROM dental_records WHERE id = ?");
                $rStmt->execute([$recordId]);
                $targetRec = $rStmt->fetch();

                if ($targetRec) {
                    $db->prepare("UPDATE dental_records SET is_archived = 0 WHERE id = ?")->execute([$recordId]);

                    log_activity('DENTAL_RECORD_RESTORE', 'dental_records', $recordId, "Restored record {$targetRec['record_code']}");
                    set_flash('success', "Restored record {$targetRec['record_code']}.");
                }
            } catch (Exception $e) {
                error_log("Restore dental record error: " . $e->getMessage());
                set_flash('error', 'Unable to restore dental record.');
            }
        }
        header("Location: dental_records.php?tab=archived");
        exit;
    }
}

require_once __DIR__ . '/../shared/header.php';

// Fetch Dropdown data
$dentists = $db->query("SELECT id, full_name FROM users WHERE role = 'Dentist' AND status = 'Active' ORDER BY full_name ASC")->fetchAll();
$patients = $db->query("SELECT id, patient_code, first_name, last_name FROM patients WHERE is_archived = 0 ORDER BY last_name ASC, first_name ASC")->fetchAll();
$appointments = $db->query("
    SELECT a.id, a.appointment_code, a.patient_id, a.dentist_id, a.appointment_date, a.service_type,
           CONCAT(p.first_name, ' ', p.last_name) AS patient_name
    FROM appointments a
    JOIN patients p ON a.patient_id = p.id
    WHERE a.status NOT IN ('Cancelled', 'Rejected')
    ORDER BY a.appointment_date DESC
    LIMIT 100
")->fetchAll();

// Fetch Dental Records with joined Patient, Dentist, Appointment, and Cashier Bill info
$stmt = $db->query("
    SELECT r.*, 
           p.patient_code, p.first_name, p.last_name, 
           CONCAT(p.first_name, ' ', p.last_name) AS patient_name,
           u.full_name AS dentist_name,
           a.appointment_code
    FROM dental_records r
    JOIN patients p ON r.patient_id = p.id
    JOIN users u ON r.dentist_id = u.id
    LEFT JOIN appointments a ON r.appointment_id = a.id
    ORDER BY r.examination_date DESC, r.id DESC
");
$records = $stmt->fetchAll();

$recBillStmt = $db->prepare("
    SELECT b2.id AS bill_id, b2.bill_number, b2.status AS bill_status,
           b2.paid_amount AS bill_paid_amount, b2.balance_amount AS bill_balance_amount
    FROM bills b2
    LEFT JOIN bill_items bi2 ON bi2.bill_id = b2.id
    WHERE bi2.treatment_record_id = ?
       OR (? IS NOT NULL AND b2.appointment_id = ?)
    ORDER BY b2.id DESC
    LIMIT 1
");
foreach ($records as &$recRow) {
    $recRow['bill_id'] = null;
    $recRow['bill_number'] = null;
    $recRow['bill_status'] = null;
    $recRow['bill_paid_amount'] = null;
    $recRow['bill_balance_amount'] = null;

    $apptIdVal = !empty($recRow['appointment_id']) ? (int)$recRow['appointment_id'] : null;
    $recBillStmt->execute([(int)$recRow['id'], $apptIdVal, $apptIdVal]);
    if ($bRow = $recBillStmt->fetch(PDO::FETCH_ASSOC)) {
        $recRow['bill_id']             = $bRow['bill_id'];
        $recRow['bill_number']         = $bRow['bill_number'];
        $recRow['bill_status']         = $bRow['bill_status'];
        $recRow['bill_paid_amount']    = $bRow['bill_paid_amount'];
        $recRow['bill_balance_amount'] = $bRow['bill_balance_amount'];
    }
}
unset($recRow);

// Compute KPI metrics & Filter Pill counts
$todayDate = date('Y-m-d');
$currentYearMonth = date('Y-m');

$counts = [
    'all'        => 0,
    'this_month' => 0,
    'followup'   => 0,
    'with_rx'    => 0,
    'archived'   => 0,
];
$distinctPatients = [];

foreach ($records as &$rec) {
    if (!empty($rec['is_archived'])) {
        $rec['_this_month'] = false;
        $rec['_followup']   = false;
        $rec['_has_rx']     = false;
        $counts['archived']++;
        continue;
    }
    $counts['all']++;
    $distinctPatients[$rec['patient_id']] = true;

    $isThisMonth = (strpos($rec['examination_date'], $currentYearMonth) === 0);
    $hasFollowup = !empty($rec['follow_up_date']) && $rec['follow_up_date'] >= $todayDate;
    $rxClean = strtolower(trim($rec['prescriptions'] ?? ''));
    $hasRx = !empty($rxClean) && !in_array($rxClean, ['none', 'none prescribed', 'n/a', 'nil'], true);

    $rec['_this_month'] = $isThisMonth;
    $rec['_followup']   = $hasFollowup;
    $rec['_has_rx']     = $hasRx;

    if ($isThisMonth) $counts['this_month']++;
    if ($hasFollowup) $counts['followup']++;
    if ($hasRx)       $counts['with_rx']++;
}
unset($rec);
$patientsTreatedCount = count($distinctPatients);
?>

<!-- 4 Summary KPI Tiles -->
<div class="records-metrics-grid">
    <div class="record-metric-card">
        <div class="record-metric-info">
            <span class="record-metric-label">Total Records</span>
            <div class="record-metric-value"><?= number_format($counts['all']) ?></div>
        </div>
        <div class="record-metric-icon">
            <span class="material-symbols-outlined">clinical_notes</span>
        </div>
    </div>

    <div class="record-metric-card">
        <div class="record-metric-info">
            <span class="record-metric-label">This Month's Visits</span>
            <div class="record-metric-value"><?= number_format($counts['this_month']) ?></div>
        </div>
        <div class="record-metric-icon">
            <span class="material-symbols-outlined">calendar_month</span>
        </div>
    </div>

    <div class="record-metric-card">
        <div class="record-metric-info">
            <span class="record-metric-label">Pending Follow-Ups</span>
            <div class="record-metric-value"><?= number_format($counts['followup']) ?></div>
        </div>
        <div class="record-metric-icon">
            <span class="material-symbols-outlined">event_upcoming</span>
        </div>
    </div>

    <div class="record-metric-card">
        <div class="record-metric-info">
            <span class="record-metric-label">Patients Treated</span>
            <div class="record-metric-value"><?= number_format($patientsTreatedCount) ?></div>
        </div>
        <div class="record-metric-icon">
            <span class="material-symbols-outlined">groups</span>
        </div>
    </div>
</div>

<!-- Main Dental Records Card -->
<div class="card records-card">
    <div class="records-header">
        <div>
            <h2 class="records-title">Clinical Dental Records</h2>
            <p class="records-subtitle">Manage examination charts, diagnoses, rendered treatments, and follow-up schedules</p>
        </div>
        <button type="button" class="btn btn-primary" onclick="openAddRecordModal()">
            <span class="material-symbols-outlined" style="font-size:18px;">post_add</span>
            <span>Add Record</span>
        </button>
    </div>

    <!-- Filter Pills, Full-Width Search & Dentist Filter -->
    <div class="records-toolbar">
        <div class="record-pills" id="recordFilterPills">
            <button type="button" class="record-pill active" data-tab="all" onclick="setRecordTabFilter(this)">
                <span>All Records</span>
                <span class="record-pill-count"><?= $counts['all'] ?></span>
            </button>
            <button type="button" class="record-pill" data-tab="followup" onclick="setRecordTabFilter(this)">
                <span>Follow-Up Due</span>
                <span class="record-pill-count"><?= $counts['followup'] ?></span>
            </button>
            <button type="button" class="record-pill" data-tab="with_rx" onclick="setRecordTabFilter(this)">
                <span>With Prescriptions</span>
                <span class="record-pill-count"><?= $counts['with_rx'] ?></span>
            </button>
            <button type="button" class="record-pill" data-tab="this_month" onclick="setRecordTabFilter(this)">
                <span>This Month</span>
                <span class="record-pill-count"><?= $counts['this_month'] ?></span>
            </button>
            <button type="button" class="record-pill" data-tab="archived" onclick="setRecordTabFilter(this)">
                <span>Archived</span>
                <span class="record-pill-count"><?= $counts['archived'] ?></span>
            </button>
        </div>

        <div class="records-filters-row">
            <div class="records-search-box">
                <span class="material-symbols-outlined">search</span>
                <input type="text" id="recordSearchInput" class="form-control search-input" placeholder="Search by patient name, record code, diagnosis, tooth #, or treatment...">
            </div>

            <select id="recordDentistFilter" class="form-select record-dentist-select">
                <option value="">All Dentists</option>
                <?php foreach ($dentists as $d): ?>
                    <option value="<?= (int)$d['id'] ?>"><?= htmlspecialchars($d['full_name']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
    </div>

    <!-- Records Data Table -->
    <div class="table-responsive">
        <table class="data-table" id="recordsTable">
            <thead>
                <tr>
                    <th>Patient &amp; Record</th>
                    <th>Exam Date</th>
                    <th>Diagnosis &amp; Teeth</th>
                    <th>Treatment &amp; Dentist</th>
                    <th>Follow-Up</th>
                    <th style="text-align:right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($records)): ?>
                    <tr>
                        <td colspan="6" class="records-empty">No dental examination records found.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($records as $rec):
                        $isRecArchived = !empty($rec['is_archived']);
                    ?>
                        <tr class="record-row"
                            data-dentist-id="<?= (int)$rec['dentist_id'] ?>"
                            data-this-month="<?= $rec['_this_month'] ? '1' : '0' ?>"
                            data-followup="<?= $rec['_followup'] ? '1' : '0' ?>"
                            data-rx="<?= $rec['_has_rx'] ? '1' : '0' ?>"
                            data-archived="<?= $isRecArchived ? '1' : '0' ?>">
                            <td>
                                <div class="rec-cell-name"><?= htmlspecialchars($rec['patient_name']) ?></div>
                                <div class="rec-cell-sub">
                                    <span class="rec-code-inline"><?= htmlspecialchars($rec['record_code']) ?></span>
                                    <span>&bull; </span>
                                    <a href="../patients/patients.php?search=<?= urlencode($rec['patient_code']) ?>"
                                       style="color:var(--text-secondary);text-decoration:none;"
                                       title="View patient profile">
                                        <?= htmlspecialchars($rec['patient_code']) ?>
                                    </a>
                                    <?php if (!empty($rec['appointment_code'])): ?>
                                        <span>&bull; </span>
                                        <a href="../appointments/appointments.php?search=<?= urlencode($rec['appointment_code']) ?>"
                                           style="font-family:monospace;font-size:11px;color:var(--primary);text-decoration:none;"
                                           title="View linked appointment">
                                            <?= htmlspecialchars($rec['appointment_code']) ?>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <div class="rec-cell-primary"><?= date('M j, Y', strtotime($rec['examination_date'])) ?></div>
                                <div class="rec-cell-sub">PHP <?= number_format((float)$rec['cost'], 2) ?></div>
                                <?php if (!empty($rec['bill_number'])): ?>
                                    <?php
                                        $bStat = $rec['bill_status'] ?? 'Unpaid';
                                        $bClass = ($bStat === 'Paid') ? 'bill-pill-paid' : (($bStat === 'Partially Paid') ? 'bill-pill-partial' : 'bill-pill-unpaid');
                                    ?>
                                    <div style="margin-top:3px;">
                                        <span class="bill-sync-pill <?= $bClass ?>" title="Cashier Bill: <?= htmlspecialchars($rec['bill_number']) ?>">
                                            <?= htmlspecialchars($bStat) ?> &bull; <?= htmlspecialchars($rec['bill_number']) ?>
                                        </span>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="rec-cell-primary"><?= htmlspecialchars($rec['diagnosis']) ?></div>
                                <div class="rec-cell-sub">
                                    <?php if (!empty($rec['tooth_numbers'])): ?>
                                        <span class="teeth-pill">Tooth: <?= htmlspecialchars($rec['tooth_numbers']) ?></span>
                                    <?php else: ?>
                                        <span>General oral exam</span>
                                    <?php endif; ?>
                                </div>
                            </td>
                            <td>
                                <div class="rec-treatment-truncate" title="<?= htmlspecialchars($rec['treatment_rendered']) ?>">
                                    <?= htmlspecialchars($rec['treatment_rendered']) ?>
                                </div>
                                <div class="rec-cell-sub" style="color:var(--primary);font-weight:600;"><?= htmlspecialchars($rec['dentist_name']) ?></div>
                            </td>
                            <td>
                                <?php if (!empty($rec['follow_up_date'])): ?>
                                    <span class="followup-pill <?= $rec['_followup'] ? 'upcoming' : '' ?>">
                                        <?= date('M j, Y', strtotime($rec['follow_up_date'])) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="rec-cell-sub">None</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="table-action-group">
                                    <button type="button"
                                            class="action-btn"
                                            title="View clinical summary"
                                            onclick='openRecordDetailModal(<?= htmlspecialchars(json_encode($rec), ENT_QUOTES, "UTF-8") ?>)'>
                                        <span class="material-symbols-outlined">visibility</span>
                                        <span>Summary</span>
                                    </button>

                                    <button type="button"
                                            class="action-btn"
                                            title="Edit record"
                                            onclick='openEditRecordModal(<?= htmlspecialchars(json_encode($rec), ENT_QUOTES, "UTF-8") ?>)'>
                                        <span class="material-symbols-outlined">edit</span>
                                    </button>

                                    <?php if (!empty($rec['is_archived'])): ?>
                                        <form method="POST" action="dental_records.php" style="display:inline;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="restore_record">
                                            <input type="hidden" name="record_id" value="<?= (int)$rec['id'] ?>">
                                            <button type="submit" class="action-btn action-btn-restore" title="Restore record">
                                                <span class="material-symbols-outlined">restore_from_trash</span>
                                                <span>Restore</span>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <button type="button"
                                                class="action-btn action-btn-danger"
                                                title="Move record to Archived"
                                                onclick="openDeleteRecordModal(<?= (int)$rec['id'] ?>, '<?= htmlspecialchars(addslashes($rec['record_code']), ENT_QUOTES, 'UTF-8') ?>', '<?= htmlspecialchars(addslashes($rec['patient_name']), ENT_QUOTES, 'UTF-8') ?>')">
                                            <span class="material-symbols-outlined">delete</span>
                                        </button>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- MODAL 1: ADD DENTAL RECORD -->
<div class="modal-overlay" id="addRecordModal">
    <div class="modal-box modal-lg">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Add Dental Record</h3>
                <p class="modal-subtitle">Document clinical findings, diagnosis, and procedure rendered</p>
            </div>
            <button type="button" class="modal-close-btn" onclick="closeModal('addRecordModal')">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form method="POST" action="dental_records.php" id="addRecordForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_record">
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Patient *</label>
                        <select name="patient_id" id="add_patient_id" class="form-select" required>
                            <option value="">Select patient...</option>
                            <?php foreach ($patients as $pt): ?>
                                <option value="<?= (int)$pt['id'] ?>">
                                    <?= htmlspecialchars($pt['last_name'] . ', ' . $pt['first_name'] . ' (' . $pt['patient_code'] . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Attending Dentist *</label>
                        <select name="dentist_id" id="add_dentist_id" class="form-select" required>
                            <option value="">Select dentist...</option>
                            <?php foreach ($dentists as $d): ?>
                                <option value="<?= (int)$d['id'] ?>"><?= htmlspecialchars($d['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Linked Appointment (Optional)</label>
                        <select name="appointment_id" id="add_appointment_id" class="form-select">
                            <option value="">None</option>
                            <?php foreach ($appointments as $apt): ?>
                                <option value="<?= (int)$apt['id'] ?>"
                                        data-patient-id="<?= (int)$apt['patient_id'] ?>"
                                        data-dentist-id="<?= (int)$apt['dentist_id'] ?>"
                                        data-service-type="<?= htmlspecialchars($apt['service_type']) ?>">
                                    <?= htmlspecialchars($apt['appointment_code'] . ' • ' . $apt['patient_name'] . ' (' . $apt['appointment_date'] . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Examination Date *</label>
                        <input type="date" name="examination_date" class="form-control" value="<?= date('Y-m-d') ?>" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Tooth Number(s)</label>
                        <input type="text" name="tooth_numbers" class="form-control" placeholder="e.g. #14, #15, #46">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Procedure Fee (PHP)</label>
                        <input type="number" step="0.01" min="0" name="cost" class="form-control" placeholder="0.00">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Chief Complaint *</label>
                    <input type="text" name="chief_complaint" class="form-control" placeholder="Primary symptom reported by patient" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Clinical Diagnosis *</label>
                    <input type="text" name="diagnosis" class="form-control" placeholder="Diagnostic evaluation" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Treatment Rendered *</label>
                    <textarea name="treatment_rendered" class="form-control" rows="3" placeholder="Procedure steps, materials used, anesthesia..." required></textarea>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Prescriptions &amp; Post-Op</label>
                        <input type="text" name="prescriptions" class="form-control" placeholder="Medications and instructions">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Follow-Up Date</label>
                        <input type="date" name="follow_up_date" class="form-control">
                    </div>
                </div>

                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">Clinical Notes</label>
                    <textarea name="notes" class="form-control" rows="2" placeholder="Additional observations or recommendations"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('addRecordModal')">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <span class="material-symbols-outlined" style="font-size:18px;">check</span>
                    <span>Save Record</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 2: EDIT DENTAL RECORD -->
<div class="modal-overlay" id="editRecordModal">
    <div class="modal-box modal-lg">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Edit Dental Record</h3>
                <p class="modal-subtitle">Update clinical findings, treatment notes, or follow-up schedule</p>
            </div>
            <button type="button" class="modal-close-btn" onclick="closeModal('editRecordModal')">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form method="POST" action="dental_records.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_record">
            <input type="hidden" name="record_id" id="edit_record_id">
            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Patient *</label>
                        <select name="patient_id" id="edit_patient_id" class="form-select" required>
                            <?php foreach ($patients as $pt): ?>
                                <option value="<?= (int)$pt['id'] ?>">
                                    <?= htmlspecialchars($pt['last_name'] . ', ' . $pt['first_name'] . ' (' . $pt['patient_code'] . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group">
                        <label class="form-label">Attending Dentist *</label>
                        <select name="dentist_id" id="edit_dentist_id" class="form-select" required>
                            <?php foreach ($dentists as $d): ?>
                                <option value="<?= (int)$d['id'] ?>"><?= htmlspecialchars($d['full_name']) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Linked Appointment</label>
                        <select name="appointment_id" id="edit_appointment_id" class="form-select">
                            <option value="">None</option>
                            <?php foreach ($appointments as $apt): ?>
                                <option value="<?= (int)$apt['id'] ?>">
                                    <?= htmlspecialchars($apt['appointment_code'] . ' • ' . $apt['patient_name'] . ' (' . $apt['appointment_date'] . ')') ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Examination Date *</label>
                        <input type="date" name="examination_date" id="edit_examination_date" class="form-control" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Tooth Number(s)</label>
                        <input type="text" name="tooth_numbers" id="edit_tooth_numbers" class="form-control">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Procedure Fee (PHP)</label>
                        <input type="number" step="0.01" min="0" name="cost" id="edit_cost" class="form-control">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Chief Complaint *</label>
                    <input type="text" name="chief_complaint" id="edit_chief_complaint" class="form-control" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Clinical Diagnosis *</label>
                    <input type="text" name="diagnosis" id="edit_diagnosis" class="form-control" required>
                </div>

                <div class="form-group">
                    <label class="form-label">Treatment Rendered *</label>
                    <textarea name="treatment_rendered" id="edit_treatment_rendered" class="form-control" rows="3" required></textarea>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Prescriptions &amp; Post-Op</label>
                        <input type="text" name="prescriptions" id="edit_prescriptions" class="form-control">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Follow-Up Date</label>
                        <input type="date" name="follow_up_date" id="edit_follow_up_date" class="form-control">
                    </div>
                </div>

                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">Clinical Notes</label>
                    <textarea name="notes" id="edit_notes" class="form-control" rows="2"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('editRecordModal')">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <span class="material-symbols-outlined" style="font-size:18px;">check</span>
                    <span>Save Changes</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 3: VIEW RECORD SUMMARY & PRINT -->
<div class="modal-overlay" id="viewRecordModal">
    <div class="modal-box modal-lg" id="printableRecordSummaryCard">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Clinical Treatment Summary</h3>
                <p class="modal-subtitle">Detailed examination chart and procedure record</p>
            </div>
            <div class="modal-header-actions" style="display:flex;align-items:center;gap:8px;">
                <button type="button" class="btn btn-outline btn-sm" onclick="printRecordSummary()">
                    <span class="material-symbols-outlined" style="font-size:16px;">print</span>
                    <span>Print</span>
                </button>
                <button type="button" class="modal-close-btn" onclick="closeModal('viewRecordModal')">
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>
        </div>
        <div class="modal-body">
            <div class="print-only-record-header">
                <h2><?= htmlspecialchars(get_clinic_setting('clinic_name', 'D.O.C Clinic')) ?></h2>
                <p>Clinical Treatment Summary &amp; Examination Record</p>
            </div>

            <div class="record-summary-banner">
                <div>
                    <h2 class="record-summary-patient" id="modal_rec_patient">Patient Name</h2>
                    <span class="rec-code-inline" id="modal_rec_code">REC-0000</span>
                </div>
                <div style="text-align:right;">
                    <span class="rec-cell-sub">Attending Dentist</span>
                    <div class="rec-cell-primary" id="modal_rec_dentist" style="color:var(--primary);">Dr. Name</div>
                </div>
            </div>

            <div class="record-detail-grid">
                <div class="record-detail-item">
                    <h5>Examination Date</h5>
                    <p id="modal_rec_date">--</p>
                </div>
                <div class="record-detail-item">
                    <h5>Follow-Up Date</h5>
                    <p id="modal_rec_followup">--</p>
                </div>
                <div class="record-detail-item">
                    <h5>Tooth Number(s)</h5>
                    <p id="modal_rec_teeth">--</p>
                </div>
                <div class="record-detail-item">
                    <h5>Procedure Fee &amp; Cashier Status</h5>
                    <p id="modal_rec_cost" style="font-weight:600;color:var(--primary);">--</p>
                </div>
                <div class="record-detail-item" style="grid-column: span 2;">
                    <h5>Chief Complaint</h5>
                    <p id="modal_rec_complaint">--</p>
                </div>
                <div class="record-detail-item" style="grid-column: span 2;">
                    <h5>Clinical Diagnosis</h5>
                    <p id="modal_rec_diagnosis" style="font-weight:600;">--</p>
                </div>
                <div class="record-detail-item" style="grid-column: span 2;">
                    <h5>Treatment Rendered</h5>
                    <p id="modal_rec_treatment">--</p>
                </div>
                <div class="record-detail-item" style="grid-column: span 2;">
                    <h5>Prescriptions &amp; Post-Op</h5>
                    <p id="modal_rec_rx">--</p>
                </div>
                <div class="record-detail-item" style="grid-column: span 2;">
                    <h5>Clinical Notes</h5>
                    <p id="modal_rec_notes">--</p>
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="closeModal('viewRecordModal')">Close</button>
            <a href="../appointments/appointments.php?action=new" id="modal_rec_book_followup" class="btn btn-primary">
                <span class="material-symbols-outlined" style="font-size:18px;">event_available</span>
                <span>Book Follow-Up</span>
            </a>
        </div>
    </div>
</div>

<!-- MODAL 4: DELETE DENTAL RECORD -->
<div class="modal-overlay" id="deleteRecordModal">
    <div class="modal-box" style="max-width:440px;">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Delete Dental Record</h3>
                <p class="modal-subtitle">Permanently remove this clinical record</p>
            </div>
            <button type="button" class="modal-close-btn" onclick="closeModal('deleteRecordModal')">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form method="POST" action="dental_records.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete_record">
            <input type="hidden" name="record_id" id="delete_record_id">
            <div class="modal-body">
                <div class="delete-confirm-box">
                    <div class="delete-target-name" id="delete_rec_patient_display">Patient Name</div>
                    <div class="delete-target-sub" id="delete_rec_code_display">REC-0000</div>
                </div>
                <p class="delete-warning-text">
                    Are you sure you want to permanently delete this clinical dental examination record?
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('deleteRecordModal')">Cancel</button>
                <button type="submit" class="btn btn-danger">
                    <span class="material-symbols-outlined" style="font-size:18px;">delete</span>
                    <span>Delete Record</span>
                </button>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>

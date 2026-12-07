<?php
/**
 * Receptionist Module: Patient Records (Limited Access)
 * Location: dental_clinic/frontend/receptionist/records/records.php
 * Connected to Admin Dental Records (dental_records) & Dentist Treatment Records (treatment_records / treatment_plans)
 * Enforces Role-Based Front Desk Limited Access (Read-Only Visit & Recall Summary)
 */
require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requireReceptionistAuth();

$db = getDB();
if (function_exists('sync_all_clinic_records')) {
    sync_all_clinic_records();
}

$searchQuery   = trim($_GET['search'] ?? '');
$patientFilter = (int)($_GET['patient_id'] ?? 0);
$dentistFilter = (int)($_GET['dentist_id'] ?? 0);
$recallFilter  = trim($_GET['recall'] ?? ''); // '', 'due', 'upcoming'

// Fetch Dentists & Patients for filters
$dentists = $db->query("SELECT id, full_name FROM users WHERE role = 'Dentist' AND status = 'Active' ORDER BY full_name ASC")->fetchAll(PDO::FETCH_ASSOC);
$patientsList = $db->query("SELECT id, patient_code, first_name, last_name FROM patients WHERE is_archived = 0 ORDER BY last_name ASC, first_name ASC")->fetchAll(PDO::FETCH_ASSOC);

// Query Clinical Visit Records (Limited Front-Desk Projection)
$sql = "
    SELECT dr.id, dr.record_code, dr.patient_id, dr.dentist_id, dr.appointment_id,
           dr.examination_date AS visit_date, dr.tooth_numbers AS tooth_number, dr.treatment_rendered, dr.cost,
           dr.follow_up_date,
           p.patient_code, p.first_name, p.last_name, p.contact_number,
           mh.allergies, mh.existing_conditions,
           u.full_name AS dentist_name
    FROM dental_records dr
    JOIN patients p ON dr.patient_id = p.id
    LEFT JOIN medical_histories mh ON mh.patient_id = p.id
    JOIN users u ON dr.dentist_id = u.id
    WHERE 1=1
";
$params = [];

if ($patientFilter > 0) {
    $sql .= " AND dr.patient_id = ?";
    $params[] = $patientFilter;
}

if ($dentistFilter > 0) {
    $sql .= " AND dr.dentist_id = ?";
    $params[] = $dentistFilter;
}

if ($recallFilter === 'due') {
    $sql .= " AND dr.follow_up_date IS NOT NULL AND dr.follow_up_date <= DATE_ADD(CURDATE(), INTERVAL 7 DAY)";
} elseif ($recallFilter === 'upcoming') {
    $sql .= " AND dr.follow_up_date IS NOT NULL AND dr.follow_up_date >= CURDATE()";
}

if (!empty($searchQuery)) {
    $sql .= " AND (dr.record_code LIKE ? OR p.patient_code LIKE ? OR p.first_name LIKE ? OR p.last_name LIKE ? OR dr.treatment_rendered LIKE ?)";
    $like = "%{$searchQuery}%";
    $params = array_merge($params, [$like, $like, $like, $like, $like]);
}

$sql .= " ORDER BY dr.examination_date DESC, dr.id DESC";
$stmt = $db->prepare($sql);
$stmt->execute($params);
$records = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Attach latest matching bill for each record without correlated subqueries (TiDB Cloud compatible)
$billStmt = $db->prepare("
    SELECT bill_number, status AS bill_status, balance_amount
    FROM bills
    WHERE (? IS NOT NULL AND appointment_id = ?)
       OR (patient_id = ? AND DATE(created_at) = ?)
    ORDER BY id DESC LIMIT 1
");
foreach ($records as &$rec) {
    $rec['bill_number'] = null;
    $rec['bill_status'] = null;
    $rec['balance_amount'] = null;
    $apptId = !empty($rec['appointment_id']) ? (int)$rec['appointment_id'] : null;
    $billStmt->execute([$apptId, $apptId, (int)$rec['patient_id'], $rec['visit_date']]);
    $billRow = $billStmt->fetch(PDO::FETCH_ASSOC);
    if ($billRow) {
        $rec['bill_number'] = $billRow['bill_number'];
        $rec['bill_status'] = $billRow['bill_status'];
        $rec['balance_amount'] = $billRow['balance_amount'];
    }
}
unset($rec);

// Fetch Active / Planned Treatment Plans from Dentist Portal for Follow-Up Scheduling
$tpSql = "
    SELECT tp.id, tp.plan_code, tp.patient_id, tp.dentist_id, tp.procedure_name AS planned_procedure,
           tp.affected_tooth AS tooth_number, tp.estimated_cost, tp.recommended_date, tp.status,
           p.patient_code, p.first_name, p.last_name, p.contact_number,
           u.full_name AS dentist_name
    FROM treatment_plans tp
    JOIN patients p ON tp.patient_id = p.id
    JOIN users u ON tp.dentist_id = u.id
    WHERE tp.status IN ('Planned', 'In Progress')
";
$tpParams = [];
if ($patientFilter > 0) {
    $tpSql .= " AND tp.patient_id = ?";
    $tpParams[] = $patientFilter;
}
if ($dentistFilter > 0) {
    $tpSql .= " AND tp.dentist_id = ?";
    $tpParams[] = $dentistFilter;
}
$tpSql .= " ORDER BY tp.recommended_date ASC, tp.id DESC LIMIT 15";
$stmtTp = $db->prepare($tpSql);
$stmtTp->execute($tpParams);
$plannedTreatments = $stmtTp->fetchAll(PDO::FETCH_ASSOC);

// Summary KPIs
$totalRecordsCount = count($records);
$followUpsDueCount = count(array_filter($records, function($r) { return !empty($r['follow_up_date']) && $r['follow_up_date'] >= date('Y-m-d'); }));

$pageTitle = 'Patient Records';
$activeNav = 'records';
require_once __DIR__ . '/../shared/header.php';
?>

<!-- Sub-Navigation Bar -->
<div class="module-subnav">
    <div class="module-subnav-links">
        <a href="<?= $baseUrl ?>receptionist/records/records.php" class="module-subnav-tab active">
            <span class="material-symbols-outlined" style="font-size:18px;">folder_shared</span>
            <span>Patient Records (<?= $totalRecordsCount ?>)</span>
        </a>
        <a href="<?= $baseUrl ?>receptionist/patients/patients.php" class="module-subnav-tab">
            <span class="material-symbols-outlined" style="font-size:18px;">groups</span>
            <span>Patient Directory</span>
        </a>
        <a href="<?= $baseUrl ?>receptionist/appointments/appointments.php" class="module-subnav-tab">
            <span class="material-symbols-outlined" style="font-size:18px;">event_available</span>
            <span>Appointment Management</span>
        </a>
    </div>
    <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
        <a href="records.php?recall=upcoming" class="btn btn-secondary btn-sm" style="background:#ffffff; color:#6d28d9; border-color:#c4b5fd; font-weight:700;">
            <span class="material-symbols-outlined" style="font-size:15px;">event_repeat</span>
            <span>Follow-Up Recalls (<?= $followUpsDueCount ?>)</span>
        </a>
        <span class="badge" style="background:#f3e8ff; color:#6d28d9; border:1px solid #c4b5fd; font-weight:800; padding:6px 12px;">
            <span class="material-symbols-outlined" style="font-size:14px; vertical-align:text-bottom;">lock</span>
            Front Desk Read-Only Access
        </span>
    </div>
</div>

<!-- Filter & Search Card -->
<div class="card" style="margin-bottom:20px;">
    <div class="card-body" style="padding:14px 18px;">
        <form method="GET" action="records.php" style="display:flex; flex-wrap:wrap; gap:12px; align-items:flex-end; margin:0;">
            <div style="flex:2; min-width:220px;">
                <label class="form-label" style="font-size:12px;">Search Visit Records</label>
                <div class="search-input-wrapper">
                    <span class="material-symbols-outlined">search</span>
                    <input type="text" name="search" class="form-control search-input"
                           placeholder="Search record code (REC-...), patient name, or procedure..."
                           value="<?= htmlspecialchars($searchQuery) ?>">
                </div>
            </div>

            <div style="flex:1.2; min-width:180px;">
                <label class="form-label" style="font-size:12px;">Filter by Patient</label>
                <select name="patient_id" class="form-control" onchange="this.form.submit()">
                    <option value="0">All Patients</option>
                    <?php foreach ($patientsList as $pt): ?>
                        <option value="<?= (int)$pt['id'] ?>" <?= ($patientFilter === (int)$pt['id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($pt['last_name'] . ', ' . $pt['first_name'] . ' (' . $pt['patient_code'] . ')') ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div style="flex:1.2; min-width:180px;">
                <label class="form-label" style="font-size:12px;">Attending Dentist</label>
                <select name="dentist_id" class="form-control" onchange="this.form.submit()">
                    <option value="0">All Dentists</option>
                    <?php foreach ($dentists as $d): ?>
                        <option value="<?= (int)$d['id'] ?>" <?= ($dentistFilter === (int)$d['id']) ? 'selected' : '' ?>>
                            <?= htmlspecialchars($d['full_name']) ?>
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div style="flex:1; min-width:150px;">
                <label class="form-label" style="font-size:12px;">Recall Filter</label>
                <select name="recall" class="form-control" onchange="this.form.submit()">
                    <option value="">All Visits</option>
                    <option value="upcoming" <?= ($recallFilter === 'upcoming') ? 'selected' : '' ?>>Has Upcoming Follow-Up</option>
                    <option value="due" <?= ($recallFilter === 'due') ? 'selected' : '' ?>>Due Within 7 Days</option>
                </select>
            </div>

            <div style="display:flex; gap:8px; align-items:center;">
                <button type="submit" class="btn btn-teal" style="height:42px; padding:0 16px; display:inline-flex; align-items:center; justify-content:center;">Filter</button>
                <a href="records.php" class="btn btn-secondary" style="height:42px; padding:0 12px; display:inline-flex; align-items:center; justify-content:center;" title="Reset">
                    <span class="material-symbols-outlined">restart_alt</span>
                </a>
            </div>
        </form>
    </div>
</div>

<!-- Patient Visit Records Table (Limited Access Projection) -->
<div class="card" style="margin-bottom:24px;">
    <div class="card-header" style="display:flex; justify-content:space-between; align-items:center;">
        <div style="display:flex; align-items:center; gap:8px;">
            <span class="material-symbols-outlined" style="color:#7c3aed;">clinical_notes</span>
            <h3 style="font-size:16px; font-weight:800; margin:0;">Patient Visit &amp; Procedure Records (<?= count($records) ?>)</h3>
        </div>
        <span style="font-size:12px; color:var(--text-secondary);">Synced with Admin &amp; Dentist Clinical Logs</span>
    </div>

    <div class="card-body" style="padding:0;">
        <?php if (empty($records)): ?>
            <div style="padding:48px 20px; text-align:center; color:var(--text-muted);">
                <span class="material-symbols-outlined" style="font-size:46px; opacity:0.4;">folder_off</span>
                <p style="margin-top:10px; font-size:14px; font-weight:600;">No clinical visit records match your filter criteria.</p>
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="data-table" style="width:100%; table-layout:auto;">
                    <thead>
                        <tr>
                            <th>Record ID</th>
                            <th>Visit Date</th>
                            <th>Patient &amp; Medical Alerts</th>
                            <th>Attending Dentist</th>
                            <th>Procedure Rendered</th>
                            <th>Follow-Up</th>
                            <th>Billing</th>
                            <th style="text-align:right;">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($records as $rec):
                            $hasAllergy = !empty($rec['allergies']) && !in_array(strtolower(trim($rec['allergies'])), ['none', 'none reported']);
                        ?>
                        <tr>
                            <td style="font-family:monospace; font-weight:800; color:#7c3aed; font-size:12px; white-space:nowrap;">
                                <?= htmlspecialchars($rec['record_code']) ?>
                            </td>
                            <td style="font-weight:700; font-size:12.5px; white-space:nowrap;">
                                <?= date('M d, Y', strtotime($rec['visit_date'])) ?>
                            </td>
                            <td>
                                <div style="font-weight:700; color:var(--text-primary); font-size:13px;">
                                    <a href="<?= $baseUrl ?>receptionist/patients/profile.php?id=<?= (int)$rec['patient_id'] ?>" style="color:inherit; text-decoration:none;">
                                        <?= htmlspecialchars($rec['first_name'] . ' ' . $rec['last_name']) ?>
                                    </a>
                                </div>
                                <div style="font-size:11px; color:var(--text-muted);">
                                    <?= htmlspecialchars($rec['patient_code']) ?> • <?= htmlspecialchars($rec['contact_number']) ?>
                                </div>
                                <?php if ($hasAllergy): ?>
                                    <span class="medical-chip danger" style="margin-top:3px; display:inline-flex;">
                                        <span class="material-symbols-outlined" style="font-size:11px;">warning</span>
                                        Allergy: <?= htmlspecialchars($rec['allergies']) ?>
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td style="font-size:12px; font-weight:700; color:#6d28d9; max-width:170px;">
                                <?= htmlspecialchars($rec['dentist_name']) ?>
                            </td>
                            <td style="max-width:220px;">
                                <div style="font-weight:600; font-size:12.5px; color:var(--text-primary);">
                                    <?= htmlspecialchars($rec['treatment_rendered']) ?>
                                </div>
                                <div style="font-size:11px; color:var(--text-muted);">
                                    Tooth: <?= htmlspecialchars($rec['tooth_number'] ?: 'General') ?>
                                </div>
                            </td>
                            <td style="white-space:nowrap;">
                                <?php if (!empty($rec['follow_up_date'])): ?>
                                    <span class="badge" style="background:#f3e8ff; color:#6d28d9; font-weight:700;">
                                        <?= date('M d, Y', strtotime($rec['follow_up_date'])) ?>
                                    </span>
                                <?php else: ?>
                                    <span style="font-size:12px; color:var(--text-muted);">None set</span>
                                <?php endif; ?>
                            </td>
                            <td style="white-space:nowrap;">
                                <?php if (!empty($rec['bill_status'])): ?>
                                    <span class="badge badge-<?= strtolower(str_replace(' ', '-', $rec['bill_status'])) ?>">
                                        <?= htmlspecialchars($rec['bill_status']) ?>
                                    </span>
                                    <div style="font-size:10px; font-family:monospace; color:var(--text-muted); margin-top:2px;">
                                        <?= htmlspecialchars($rec['bill_number']) ?>
                                    </div>
                                <?php else: ?>
                                    <span class="badge badge-draft">₱<?= number_format((float)$rec['cost'], 2) ?></span>
                                <?php endif; ?>
                            </td>
                            <td style="text-align:right; white-space:nowrap;">
                                <div style="display:inline-flex; gap:6px;">
                                    <a href="<?= $baseUrl ?>receptionist/appointments/appointments.php?action=new&patient_id=<?= (int)$rec['patient_id'] ?>&dentist_id=<?= (int)$rec['dentist_id'] ?>&date=<?= urlencode($rec['follow_up_date'] ?: date('Y-m-d', strtotime('+7 days'))) ?>"
                                       class="btn btn-teal btn-sm" style="padding:5px 10px; font-size:12px;" title="Schedule Follow-Up Appointment">
                                        <span class="material-symbols-outlined" style="font-size:14px;">event_repeat</span>
                                        <span>Follow-Up</span>
                                    </a>
                                    <a href="<?= $baseUrl ?>receptionist/patients/profile.php?id=<?= (int)$rec['patient_id'] ?>"
                                       class="btn btn-secondary btn-sm" style="padding:5px 8px;" title="Open Patient Demographics">
                                        <span class="material-symbols-outlined" style="font-size:15px;">person</span>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php endif; ?>
    </div>
</div>

<!-- Recommended Follow-Up Treatment Plans from Dentist Portal -->
<div class="card">
    <div class="card-header" style="display:flex; justify-content:space-between; align-items:center;">
        <div style="display:flex; align-items:center; gap:8px;">
            <span class="material-symbols-outlined" style="color:#7c3aed;">assignment_Add</span>
            <h3 style="font-size:15px; font-weight:800; margin:0;">Dentist Recommended Treatment Plans Awaiting Scheduling (<?= count($plannedTreatments) ?>)</h3>
        </div>
        <span style="font-size:12px; color:var(--text-secondary);">Connected to Dentist Treatment Management</span>
    </div>
    <div class="card-body" style="padding:0;">
        <?php if (empty($plannedTreatments)): ?>
            <div style="padding:28px; text-align:center; color:var(--text-muted); font-size:13px;">
                No pending treatment plans awaiting front-desk scheduling.
            </div>
        <?php else: ?>
            <div class="table-responsive">
                <table class="data-table">
                    <thead>
                        <tr>
                            <th>Patient</th>
                            <th>Recommending Dentist</th>
                            <th>Planned Procedure</th>
                            <th>Priority</th>
                            <th>Recommended Date</th>
                            <th>Status</th>
                            <th style="text-align:right;">Schedule Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($plannedTreatments as $tp): ?>
                        <tr>
                            <td>
                                <div style="font-weight:700; color:var(--text-primary);">
                                    <?= htmlspecialchars($tp['first_name'] . ' ' . $tp['last_name']) ?>
                                </div>
                                <span style="font-size:11px; color:var(--text-muted); font-family:monospace;"><?= htmlspecialchars($tp['patient_code']) ?></span>
                            </td>
                            <td style="font-weight:700; color:#6d28d9; font-size:12px;">
                                <?= htmlspecialchars($tp['dentist_name']) ?>
                            </td>
                            <td style="font-weight:600; font-size:13px;">
                                <?= htmlspecialchars($tp['planned_procedure']) ?>
                                <?php if (!empty($tp['tooth_number'])): ?>
                                    <span style="font-size:11px; color:var(--text-muted);">(Tooth #<?= htmlspecialchars($tp['tooth_number']) ?>)</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge badge-info">
                                    ₱<?= number_format((float)($tp['estimated_cost'] ?? 0), 2) ?>
                                </span>
                            </td>
                            <td style="font-size:12px; font-weight:700;">
                                <?= !empty($tp['recommended_date']) ? date('M d, Y', strtotime($tp['recommended_date'])) : 'Flexible' ?>
                            </td>
                            <td>
                                <span class="badge badge-checked-in"><?= htmlspecialchars($tp['status']) ?></span>
                            </td>
                            <td style="text-align:right;">
                                <a href="<?= $baseUrl ?>receptionist/appointments/appointments.php?action=new&patient_id=<?= (int)$tp['patient_id'] ?>&dentist_id=<?= (int)$tp['dentist_id'] ?>&date=<?= urlencode($tp['recommended_date'] ?: date('Y-m-d')) ?>"
                                   class="btn btn-teal btn-sm">
                                    <span class="material-symbols-outlined" style="font-size:15px;">calendar_add_on</span>
                                    <span>Schedule Visit</span>
                                </a>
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


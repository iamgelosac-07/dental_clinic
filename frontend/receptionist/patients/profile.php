<?php
/**
 * Receptionist Role - Patient Profile & Demographic Editor
 * Location: dental_clinic/frontend/receptionist/patients/profile.php
 */
require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requireReceptionistAuth();

$db = getDB();
$receptionistId = get_auth_user_id();
$patientId = (int)($_GET['id'] ?? 0);

if ($patientId <= 0) {
    set_flash('error', 'Invalid patient identifier.');
    header("Location: patients.php");
    exit;
}

// Handle Patient Information Update (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'assign_dentist') {
        $dentistId = (int)($_POST['dentist_id'] ?? 0);
        $assignNotes = trim($_POST['assign_notes'] ?? 'Assigned at Front Desk');
        if ($dentistId > 0) {
            $db->prepare("
                INSERT INTO patient_assignments (patient_id, dentist_id, assigned_by, assignment_date, notes, status)
                VALUES (?, ?, ?, CURDATE(), ?, 'Active')
                ON DUPLICATE KEY UPDATE assigned_by = VALUES(assigned_by), assignment_date = CURDATE(), notes = VALUES(notes), status = 'Active', updated_at = CURRENT_TIMESTAMP
            ")->execute([$patientId, $dentistId, $receptionistId, $assignNotes]);
            log_activity('PATIENT_ASSIGN_DENTIST', 'patient_assignments', $patientId, "Receptionist assigned patient ID {$patientId} to Dentist ID {$dentistId}");
            set_flash('success', 'Patient assigned to Dentist clinical roster.');
        }
        header("Location: profile.php?id=" . $patientId);
        exit;
    }

    if ($action === 'update_demographics') {
        $firstName       = trim($_POST['first_name'] ?? '');
        $middleName      = trim($_POST['middle_name'] ?? '');
        $lastName        = trim($_POST['last_name'] ?? '');
        $dob             = $_POST['date_of_birth'] ?? '';
        $gender          = $_POST['gender'] ?? 'Other';
        $contactNumber   = trim($_POST['contact_number'] ?? '');
        $email           = trim($_POST['email'] ?? '');
        $address         = trim($_POST['address'] ?? '');
        $emergencyName   = trim($_POST['emergency_contact_name'] ?? '');
        $emergencyPhone  = trim($_POST['emergency_contact_number'] ?? '');

        // Medical background fields
        $bloodType       = trim($_POST['blood_type'] ?? '');
        $allergies       = trim($_POST['allergies'] ?? '');
        $conditions      = trim($_POST['existing_conditions'] ?? '');
        $medications     = trim($_POST['current_medications'] ?? '');
        $medicalNotes    = trim($_POST['notes'] ?? '');

        if (empty($firstName) || empty($lastName) || empty($dob) || empty($contactNumber)) {
            set_flash('error', 'First Name, Last Name, Date of Birth, and Contact Number are required.');
        } else {
            $db->beginTransaction();
            try {
                $updPt = $db->prepare("
                    UPDATE patients 
                    SET first_name = ?, middle_name = ?, last_name = ?, date_of_birth = ?,
                        gender = ?, contact_number = ?, email = ?, address = ?,
                        emergency_contact_name = ?, emergency_contact_number = ?
                    WHERE id = ?
                ");
                $updPt->execute([
                    $firstName, $middleName, $lastName, $dob,
                    $gender, $contactNumber, $email, $address,
                    $emergencyName, $emergencyPhone, $patientId
                ]);

                // Update Medical History record
                $chkMed = $db->prepare("SELECT id FROM medical_histories WHERE patient_id = ?");
                $chkMed->execute([$patientId]);
                if ($chkMed->fetch()) {
                    $updMed = $db->prepare("
                        UPDATE medical_histories 
                        SET blood_type = ?, allergies = ?, existing_conditions = ?, current_medications = ?, notes = ?
                        WHERE patient_id = ?
                    ");
                    $updMed->execute([$bloodType, $allergies, $conditions, $medications, $medicalNotes, $patientId]);
                } else {
                    $insMed = $db->prepare("
                        INSERT INTO medical_histories 
                            (patient_id, blood_type, allergies, existing_conditions, current_medications, notes)
                        VALUES 
                            (?, ?, ?, ?, ?, ?)
                    ");
                    $insMed->execute([$patientId, $bloodType, $allergies, $conditions, $medications, $medicalNotes]);
                }

                $db->commit();
                log_activity('PATIENT_UPDATE', 'patients', $patientId, "Receptionist updated demographic details for patient ID {$patientId}");
                set_flash('success', 'Patient demographic details updated successfully.');
            } catch (Exception $e) {
                $db->rollBack();
                set_flash('error', 'Error updating patient: ' . $e->getMessage());
            }
        }
        header("Location: profile.php?id=" . $patientId);
        exit;
    }
}

// Fetch Patient Details
$stmt = $db->prepare("
    SELECT p.*, mh.blood_type, mh.allergies, mh.existing_conditions,
           mh.current_medications, mh.past_surgeries, mh.notes AS medical_notes,
           u.full_name AS registered_by_name
    FROM patients p
    LEFT JOIN medical_histories mh ON mh.patient_id = p.id
    LEFT JOIN users u ON p.created_by = u.id
    WHERE p.id = ?
");
$stmt->execute([$patientId]);
$patient = $stmt->fetch();

if (!$patient) {
    set_flash('error', 'Patient record not found.');
    header("Location: patients.php");
    exit;
}

// Calculate Age
$age = '';
if (!empty($patient['date_of_birth'])) {
    $dob = new DateTime($patient['date_of_birth']);
    $now = new DateTime();
    $age = $now->diff($dob)->y . ' years old';
}

// Fetch Patient's Appointment History
$stmtAppts = $db->prepare("
    SELECT a.*, u.full_name AS dentist_name
    FROM appointments a
    LEFT JOIN users u ON a.dentist_id = u.id
    WHERE a.patient_id = ?
    ORDER BY a.appointment_date DESC, a.start_time DESC
");
$stmtAppts->execute([$patientId]);
$appointments = $stmtAppts->fetchAll();

// Fetch Patient's Billing & Payment Balance Summary
$stmtBills = $db->prepare("
    SELECT b.*
    FROM bills b
    WHERE b.patient_id = ?
    ORDER BY b.created_at DESC
");
$stmtBills->execute([$patientId]);
$patientBills = $stmtBills->fetchAll();
$totalOutstanding = 0;
foreach ($patientBills as $pb) {
    $totalOutstanding += (float)$pb['balance_amount'];
}

// Fetch Active Dentists & Assigned Dentists for this Patient
$allDentists = $db->query("SELECT id, full_name FROM users WHERE role = 'Dentist' AND status = 'Active' ORDER BY full_name ASC")->fetchAll();
$stmtAssigned = $db->prepare("
    SELECT pa.*, u.full_name AS dentist_name
    FROM patient_assignments pa
    JOIN users u ON pa.dentist_id = u.id
    WHERE pa.patient_id = ?
    ORDER BY pa.created_at DESC
");
$stmtAssigned->execute([$patientId]);
$assignedDentists = $stmtAssigned->fetchAll();

$pageTitle = 'Patient Profile: ' . $patient['first_name'] . ' ' . $patient['last_name'];
$activeNav = 'patients';
require_once __DIR__ . '/../shared/header.php';

$emptyMedicalValues = ['', 'none', 'none reported', 'n/a', 'na', 'nil'];
$hasAllergy = !in_array(strtolower(trim((string)($patient['allergies'] ?? ''))), $emptyMedicalValues, true);
$hasCondition = !in_array(strtolower(trim((string)($patient['existing_conditions'] ?? ''))), $emptyMedicalValues, true);
?>

<!-- Patient Management Module Sub-Navigation -->
<div class="module-subnav">
    <div class="module-subnav-links">
        <a href="<?= $baseUrl ?>receptionist/patients/patients.php" class="module-subnav-tab">
            <span class="material-symbols-outlined" style="font-size:18px;">groups</span>
            <span>Patient Directory</span>
        </a>
        <a href="<?= $baseUrl ?>receptionist/patients/register.php" class="module-subnav-tab">
            <span class="material-symbols-outlined" style="font-size:18px;">person_add</span>
            <span>Register New Patient</span>
        </a>
        <span class="module-subnav-tab active">
            <span class="material-symbols-outlined" style="font-size:18px;">account_box</span>
            <span>Profile: <?= htmlspecialchars($patient['patient_code']) ?></span>
        </span>
    </div>
    <a href="<?= $baseUrl ?>receptionist/records/records.php?patient_id=<?= $patientId ?>" class="btn btn-secondary btn-sm" style="color:#6d28d9; border-color:#c4b5fd;">
        <span class="material-symbols-outlined" style="font-size:16px;">folder_shared</span>
        <span>View Limited Clinical Records</span>
    </a>
</div>

<!-- Profile Hero -->
<div class="patient-profile-hero" style="background: linear-gradient(135deg, #6d28d9 0%, #8b5cf6 100%); margin-bottom: 24px;">
    <div class="patient-profile-hero-left">
        <div class="patient-profile-avatar">
            <?= strtoupper(substr($patient['first_name'], 0, 1) . substr($patient['last_name'], 0, 1)) ?>
        </div>
        <div>
            <div class="patient-profile-name">
                <?= htmlspecialchars(trim($patient['first_name'] . ' ' . ($patient['middle_name'] ? $patient['middle_name'] . ' ' : '') . $patient['last_name'])) ?>
                <span style="font-size: 13px; font-weight: 600; background: rgba(255,255,255,0.2); padding: 3px 10px; border-radius: var(--radius-full); margin-left: 8px;">
                    <?= htmlspecialchars($patient['patient_code']) ?>
                </span>
            </div>
            <div class="patient-profile-meta">
                <span><?= htmlspecialchars($patient['gender']) ?>, <?= htmlspecialchars($age) ?></span>
                <span>•</span>
                <span>DOB: <?= htmlspecialchars($patient['date_of_birth']) ?></span>
                <span>•</span>
                <span>Contact: <?= htmlspecialchars($patient['contact_number']) ?></span>
                <span>•</span>
                <span>Status: <strong><?= $patient['is_archived'] ? 'Archived' : 'Active Patient' ?></strong></span>
            </div>
        </div>
    </div>
    <div class="patient-profile-actions">
        <button type="button" class="btn btn-secondary" style="background:#ffffff; color:#6d28d9; font-weight:700;" onclick="openModal('editDemographicsModal')">
            <span class="material-symbols-outlined">edit</span>
            <span>Edit Information</span>
        </button>
    </div>
</div>

<!-- Pre-Consultation Medical Alert Notice -->
<?php if ($hasAllergy || $hasCondition): ?>
<div class="medical-alert-banner <?= $hasAllergy ? 'danger' : 'warning' ?>">
    <span class="material-symbols-outlined medical-alert-icon">
        <?= $hasAllergy ? 'warning' : 'info' ?>
    </span>
    <div class="medical-alert-content">
        <div class="medical-alert-title">
            <span>PATIENT MEDICAL PRECAUTION (FRONT DESK ADVISORY)</span>
        </div>
        <div class="medical-alert-body">
            <?php if ($hasAllergy): ?>
                <div><strong>Reported Allergies:</strong> <span style="font-weight: 700; color: #b91c1c;"><?= htmlspecialchars($patient['allergies']) ?></span></div>
            <?php endif; ?>
            <?php if ($hasCondition): ?>
                <div><strong>Pre-existing Conditions:</strong> <?= htmlspecialchars($patient['existing_conditions']) ?></div>
            <?php endif; ?>
        </div>
    </div>
</div>
<?php endif; ?>

<!-- Profile Details & History Grid -->
<div class="patient-profile-grid" style="display: grid; grid-template-columns: minmax(0, 1fr) minmax(0, 1.85fr); gap: 20px; align-items: start;">

    <!-- Left Column: Patient Demographic Info -->
    <div style="display: flex; flex-direction: column; gap: 20px; min-width: 0;">
        
        <div class="card">
            <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
                <div style="display: flex; align-items: center; gap: 8px;">
                    <span class="material-symbols-outlined" style="color: var(--primary);">person</span>
                    <h3 style="font-size: 15px; font-weight: 700;">Demographic Information</h3>
                </div>
                <button type="button" class="btn btn-secondary btn-sm" onclick="openModal('editDemographicsModal')">Edit</button>
            </div>
            <div class="card-body" style="font-size: 13px; line-height: 1.8;">
                <div style="margin-bottom: 10px;">
                    <div style="color: var(--text-muted); font-size: 11px; font-weight: 700; text-transform: uppercase;">Full Legal Name</div>
                    <div style="font-weight: 700; font-size: 14px;"><?= htmlspecialchars($patient['first_name'] . ' ' . ($patient['middle_name'] ? $patient['middle_name'] . ' ' : '') . $patient['last_name']) ?></div>
                </div>
                <div style="margin-bottom: 10px;">
                    <div style="color: var(--text-muted); font-size: 11px; font-weight: 700; text-transform: uppercase;">Date of Birth &amp; Age</div>
                    <div><?= htmlspecialchars($patient['date_of_birth']) ?> (<?= htmlspecialchars($age) ?>)</div>
                </div>
                <div style="margin-bottom: 10px;">
                    <div style="color: var(--text-muted); font-size: 11px; font-weight: 700; text-transform: uppercase;">Contact Number</div>
                    <div style="font-weight: 600;"><?= htmlspecialchars($patient['contact_number']) ?></div>
                </div>
                <div style="margin-bottom: 10px;">
                    <div style="color: var(--text-muted); font-size: 11px; font-weight: 700; text-transform: uppercase;">Email Address</div>
                    <div><?= htmlspecialchars($patient['email'] ?: 'None provided') ?></div>
                </div>
                <div style="margin-bottom: 10px;">
                    <div style="color: var(--text-muted); font-size: 11px; font-weight: 700; text-transform: uppercase;">Residential Address</div>
                    <div><?= htmlspecialchars($patient['address'] ?: 'None provided') ?></div>
                </div>
                <hr style="border: none; border-top: 1px solid var(--border); margin: 12px 0;">
                <div style="margin-bottom: 10px;">
                    <div style="color: var(--text-muted); font-size: 11px; font-weight: 700; text-transform: uppercase;">Emergency Contact</div>
                    <div style="font-weight: 600;"><?= htmlspecialchars($patient['emergency_contact_name'] ?: 'None specified') ?></div>
                </div>
                <div style="margin-bottom: 10px;">
                    <div style="color: var(--text-muted); font-size: 11px; font-weight: 700; text-transform: uppercase;">Emergency Phone</div>
                    <div style="font-weight: 600;"><?= htmlspecialchars($patient['emergency_contact_number'] ?: 'N/A') ?></div>
                </div>
                <hr style="border: none; border-top: 1px solid var(--border); margin: 12px 0;">
                <div style="font-size: 11px; color: var(--text-muted);">
                    Registered: <?= date('M d, Y h:i A', strtotime($patient['created_at'])) ?>
                    <?php if (!empty($patient['registered_by_name'])): ?>
                        • by <?= htmlspecialchars($patient['registered_by_name']) ?>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <!-- Medical Alerts Card -->
        <div class="card">
            <div class="card-header" style="display: flex; align-items: center; gap: 8px;">
                <span class="material-symbols-outlined" style="color: #dc2626;">medical_services</span>
                <h3 style="font-size: 15px; font-weight: 700;">Baseline Medical Profile</h3>
            </div>
            <div class="card-body" style="font-size: 13px; line-height: 1.8;">
                <div style="margin-bottom: 8px;">
                    <div style="color: var(--text-muted); font-size: 11px; font-weight: 700; text-transform: uppercase;">Blood Type</div>
                    <div style="font-weight: 700;"><?= htmlspecialchars($patient['blood_type'] ?: 'Unknown') ?></div>
                </div>
                <div style="margin-bottom: 8px;">
                    <div style="color: var(--text-muted); font-size: 11px; font-weight: 700; text-transform: uppercase;">Known Allergies</div>
                    <div style="font-weight: 600; color: <?= $hasAllergy ? '#dc2626' : 'inherit' ?>;">
                        <?= htmlspecialchars($patient['allergies'] ?: 'None reported') ?>
                    </div>
                </div>
                <div style="margin-bottom: 8px;">
                    <div style="color: var(--text-muted); font-size: 11px; font-weight: 700; text-transform: uppercase;">Pre-existing Conditions</div>
                    <div><?= htmlspecialchars($patient['existing_conditions'] ?: 'None') ?></div>
                </div>
                <div>
                    <div style="color: var(--text-muted); font-size: 11px; font-weight: 700; text-transform: uppercase;">Current Medications</div>
                    <div><?= htmlspecialchars($patient['current_medications'] ?: 'None') ?></div>
                </div>
            </div>
        </div>

        <!-- Attending Dentist Roster Assignment Card -->
        <div class="card">
            <div class="card-header" style="display: flex; align-items: center; gap: 8px;">
                <span class="material-symbols-outlined" style="color: #7c3aed;">stethoscope</span>
                <h3 style="font-size: 15px; font-weight: 700;">Assigned Dentist (Dentist Portal)</h3>
            </div>
            <div class="card-body" style="font-size: 13px;">
                <?php if (!empty($assignedDentists)): ?>
                    <div style="display:flex; flex-direction:column; gap:6px; margin-bottom:12px;">
                        <?php foreach ($assignedDentists as $ad): ?>
                            <div style="padding:8px 10px; background:#f5f3ff; border:1px solid #ddd6fe; border-radius:8px; display:flex; justify-content:space-between; align-items:center;">
                                <span style="font-weight:700; color:#6d28d9;"><?= htmlspecialchars($ad['dentist_name']) ?></span>
                                <span style="font-size:11px; color:var(--text-muted);"><?= date('M d, Y', strtotime($ad['assignment_date'] ?: $ad['created_at'])) ?></span>
                            </div>
                        <?php endforeach; ?>
                    </div>
                <?php else: ?>
                    <p style="font-size:12px; color:var(--text-muted); margin-bottom:10px;">Not yet assigned to a specific dentist.</p>
                <?php endif; ?>
                <form method="POST" action="profile.php?id=<?= $patientId ?>" style="display:flex; gap:8px;">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="assign_dentist">
                    <select name="dentist_id" class="form-control" style="font-size:12px;" required>
                        <?php foreach ($allDentists as $d): ?>
                            <option value="<?= (int)$d['id'] ?>"><?= htmlspecialchars($d['full_name']) ?></option>
                        <?php endforeach; ?>
                    </select>
                    <button type="submit" class="btn btn-teal btn-sm">Assign</button>
                </form>
            </div>
        </div>

    </div>

    <!-- Right Column: Appointment History -->
    <div class="card" style="min-width: 0; overflow: hidden;">
        <div class="card-header" style="display: flex; justify-content: space-between; align-items: center;">
            <div style="display: flex; align-items: center; gap: 8px;">
                <span class="material-symbols-outlined" style="color: var(--primary);">calendar_month</span>
                <h3 style="font-size: 15px; font-weight: 700;">Appointment History (<?= count($appointments) ?>)</h3>
            </div>
        </div>
        <div class="card-body" style="padding: 0;">
            <?php if (empty($appointments)): ?>
                <div style="padding: 40px; text-align: center; color: var(--text-muted);">
                    <span class="material-symbols-outlined" style="font-size: 44px; opacity: 0.4;">event_busy</span>
                    <p style="margin-top: 10px; font-size: 14px;">No appointments recorded for this patient.</p>
                </div>
            <?php else: ?>
                <div class="table-responsive" style="width: 100%; overflow-x: auto;">
                    <table class="data-table" style="width: 100%; table-layout: auto; font-size: 12.5px;">
                        <thead>
                            <tr>
                                <th style="white-space: nowrap;">Appointment ID</th>
                                <th style="white-space: nowrap;">Date &amp; Time</th>
                                <th>Dentist</th>
                                <th>Service</th>
                                <th>Status</th>
                                <th>Notes</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($appointments as $a): 
                                $timeStr = date('g:i A', strtotime($a['start_time'])) . ' - ' . date('g:i A', strtotime($a['end_time']));
                                $statusBadge = [
                                    'Confirmed'   => 'badge-success',
                                    'Checked-in'  => 'badge-checked-in',
                                    'In Progress' => 'badge-in-progress',
                                    'Pending'     => 'badge-warning',
                                    'Completed'   => 'badge-info',
                                    'Cancelled'   => 'badge-danger',
                                    'No-Show'     => 'badge-no-show'
                                ][$a['status']] ?? 'badge-draft';
                            ?>
                            <tr>
                                <td style="font-family: monospace; font-weight: 700; color: var(--primary); font-size: 12px;">
                                    <?= htmlspecialchars($a['appointment_code']) ?>
                                </td>
                                <td>
                                    <div style="font-weight: 700; font-size: 13px; color: var(--text-primary);">
                                        <?= date('M d, Y', strtotime($a['appointment_date'])) ?>
                                    </div>
                                    <span style="font-size: 11px; color: var(--text-muted);">
                                        <?= htmlspecialchars($timeStr) ?>
                                    </span>
                                </td>
                                <td style="font-size: 12px; color: var(--teal); font-weight: 600;">
                                    <?= htmlspecialchars($a['dentist_name'] ?? 'Not Assigned') ?>
                                </td>
                                <td style="font-size: 13px;">
                                    <?= htmlspecialchars($a['service_type']) ?>
                                </td>
                                <td>
                                    <span class="badge <?= $statusBadge ?>">
                                        <?= htmlspecialchars($a['status']) ?>
                                    </span>
                                </td>
                                <td style="font-size: 12px; color: var(--text-secondary); max-width: 180px;">
                                    <?= htmlspecialchars($a['notes'] ?: '-') ?>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Patient Billing & Payment Status Overview -->
    <div class="card" style="margin-top:20px;">
        <div class="card-header" style="display:flex; justify-content:space-between; align-items:center;">
            <div style="display:flex; align-items:center; gap:8px;">
                <span class="material-symbols-outlined" style="color:#059669;">receipt_long</span>
                <h3 style="font-size:16px; font-weight:700; margin:0;">Billing &amp; Payment Accounts</h3>
            </div>
            <div>
                <?php if ($totalOutstanding > 0): ?>
                    <span class="badge badge-unpaid" style="font-weight:800; font-size:12px;">
                        Outstanding Balance: ₱<?= number_format($totalOutstanding, 2) ?>
                    </span>
                <?php else: ?>
                    <span class="badge badge-paid" style="font-weight:800; font-size:12px;">
                        All Accounts Settled (₱0.00 Balance)
                    </span>
                <?php endif; ?>
            </div>
        </div>
        <div class="card-body" style="padding:0;">
            <?php if (empty($patientBills)): ?>
                <div style="padding:24px; text-align:center; color:var(--text-muted); font-size:13px;">
                    No billing records generated for this patient yet.
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="data-table">
                        <thead>
                            <tr>
                                <th>Bill #</th>
                                <th>Date Issued</th>
                                <th>Total Charges</th>
                                <th>Discount</th>
                                <th>Amount Paid</th>
                                <th>Remaining Balance</th>
                                <th>Billing Status</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($patientBills as $b): 
                                $bStatusClass = [
                                    'Paid' => 'badge-paid',
                                    'Partially Paid' => 'badge-partially-paid',
                                    'Unpaid' => 'badge-unpaid',
                                    'Cancelled' => 'badge-voided'
                                ][$b['status']] ?? 'badge-draft';
                            ?>
                            <tr>
                                <td style="font-family:monospace; font-weight:700; color:var(--primary); font-size:12px;">
                                    <?= htmlspecialchars($b['bill_number']) ?>
                                </td>
                                <td style="font-size:12px; color:var(--text-secondary);">
                                    <?= date('M d, Y', strtotime($b['created_at'])) ?>
                                </td>
                                <td style="font-weight:700; font-size:12px;">
                                    ₱<?= number_format($b['total_amount'], 2) ?>
                                </td>
                                <td style="font-size:12px; color:#d97706;">
                                    ₱<?= number_format($b['discount_amount'], 2) ?>
                                </td>
                                <td style="font-weight:700; color:#059669; font-size:12px;">
                                    ₱<?= number_format($b['paid_amount'], 2) ?>
                                </td>
                                <td style="font-weight:800; color:<?= ($b['balance_amount'] > 0) ? '#dc2626' : '#059669' ?>; font-size:12px;">
                                    ₱<?= number_format($b['balance_amount'], 2) ?>
                                </td>
                                <td>
                                    <span class="badge <?= $bStatusClass ?>">
                                        <?= htmlspecialchars($b['status']) ?>
                                    </span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>

</div>

<!-- Modal: Edit Patient Demographics -->
<div class="modal-overlay" id="editDemographicsModal">
    <div class="modal-box modal-lg">
        <div class="modal-header">
            <h3 class="modal-title">Edit Patient Demographic Information</h3>
            <button type="button" class="modal-close-btn" onclick="closeModal('editDemographicsModal')">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form method="POST" action="profile.php?id=<?= $patientId ?>">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_demographics">

            <div class="modal-body">
                <div class="form-row">
                    <div class="form-group" style="flex: 2;">
                        <label class="form-label">First Name *</label>
                        <input type="text" name="first_name" class="form-control" value="<?= htmlspecialchars($patient['first_name']) ?>" required>
                    </div>

                    <div class="form-group" style="flex: 1.5;">
                        <label class="form-label">Middle Name</label>
                        <input type="text" name="middle_name" class="form-control" value="<?= htmlspecialchars($patient['middle_name'] ?? '') ?>">
                    </div>

                    <div class="form-group" style="flex: 2;">
                        <label class="form-label">Last Name *</label>
                        <input type="text" name="last_name" class="form-control" value="<?= htmlspecialchars($patient['last_name']) ?>" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group" style="flex: 1;">
                        <label class="form-label">Date of Birth *</label>
                        <input type="date" name="date_of_birth" class="form-control" value="<?= htmlspecialchars($patient['date_of_birth']) ?>" required>
                    </div>

                    <div class="form-group" style="flex: 1;">
                        <label class="form-label">Sex / Gender *</label>
                        <select name="gender" class="form-control" required>
                            <option value="Male" <?= $patient['gender'] === 'Male' ? 'selected' : '' ?>>Male</option>
                            <option value="Female" <?= $patient['gender'] === 'Female' ? 'selected' : '' ?>>Female</option>
                            <option value="Other" <?= $patient['gender'] === 'Other' ? 'selected' : '' ?>>Other</option>
                        </select>
                    </div>

                    <div class="form-group" style="flex: 1.5;">
                        <label class="form-label">Contact Number *</label>
                        <input type="text" name="contact_number" class="form-control" value="<?= htmlspecialchars($patient['contact_number']) ?>" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group" style="flex: 1.5;">
                        <label class="form-label">Email Address</label>
                        <input type="email" name="email" class="form-control" value="<?= htmlspecialchars($patient['email'] ?? '') ?>">
                    </div>

                    <div class="form-group" style="flex: 2;">
                        <label class="form-label">Address</label>
                        <input type="text" name="address" class="form-control" value="<?= htmlspecialchars($patient['address'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group" style="flex: 1.5;">
                        <label class="form-label">Emergency Contact Name</label>
                        <input type="text" name="emergency_contact_name" class="form-control" value="<?= htmlspecialchars($patient['emergency_contact_name'] ?? '') ?>">
                    </div>

                    <div class="form-group" style="flex: 1;">
                        <label class="form-label">Emergency Contact Phone</label>
                        <input type="text" name="emergency_contact_number" class="form-control" value="<?= htmlspecialchars($patient['emergency_contact_number'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group" style="flex: 1;">
                        <label class="form-label">Blood Type</label>
                        <select name="blood_type" class="form-control">
                            <option value="">Unknown</option>
                            <?php foreach (['O+', 'O-', 'A+', 'A-', 'B+', 'B-', 'AB+', 'AB-'] as $bt): ?>
                                <option value="<?= $bt ?>" <?= ($patient['blood_type'] ?? '') === $bt ? 'selected' : '' ?>><?= $bt ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="form-group" style="flex: 2;">
                        <label class="form-label">Known Allergies</label>
                        <input type="text" name="allergies" class="form-control" value="<?= htmlspecialchars($patient['allergies'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group" style="flex: 1;">
                        <label class="form-label">Existing Medical Conditions</label>
                        <input type="text" name="existing_conditions" class="form-control" value="<?= htmlspecialchars($patient['existing_conditions'] ?? '') ?>">
                    </div>

                    <div class="form-group" style="flex: 1;">
                        <label class="form-label">Current Medications</label>
                        <input type="text" name="current_medications" class="form-control" value="<?= htmlspecialchars($patient['current_medications'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Reception Notes</label>
                    <textarea name="notes" class="form-control" rows="2"><?= htmlspecialchars($patient['medical_notes'] ?? '') ?></textarea>
                </div>
            </div>

            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" onclick="closeModal('editDemographicsModal')">Cancel</button>
                <button type="submit" class="btn btn-teal">
                    <span class="material-symbols-outlined">save</span>
                    <span>Save Demographic Changes</span>
                </button>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>

<?php
/**
 * Patient Management Module
 */
$pageTitle = 'Patients';
$activeNav = 'patients';
$customCss = 'patients.css?v=' . time();
$customJs = 'patients.js?v=' . time();

require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requireAdminAuth();

$db = getDB();
$currentAdminId = (int)($_SESSION['user_id'] ?? 0);
$initialFilter = (isset($_GET['view']) && $_GET['view'] === 'archived') ? 'archived' : 'active';

// Handle POST Requests
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    // 1. Register New Patient
    if ($action === 'create_patient') {
        $firstName = trim($_POST['first_name'] ?? '');
        $lastName = trim($_POST['last_name'] ?? '');
        $dob = $_POST['date_of_birth'] ?? '';
        $gender = $_POST['gender'] ?? 'Other';
        $contact = trim($_POST['contact_number'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $emergencyName = trim($_POST['emergency_contact_name'] ?? '');
        $emergencyContact = trim($_POST['emergency_contact_number'] ?? '');

        // Medical History fields
        $bloodType = trim($_POST['blood_type'] ?? '');
        $allergies = trim($_POST['allergies'] ?? '');
        $conditions = trim($_POST['existing_conditions'] ?? '');
        $medications = trim($_POST['current_medications'] ?? '');
        $surgeries = trim($_POST['past_surgeries'] ?? '');
        $notes = trim($_POST['medical_notes'] ?? '');

        if (empty($firstName) || empty($lastName) || empty($dob) || empty($contact)) {
            set_flash('error', 'First name, last name, birth date, and contact number are required.');
        } elseif ($dob > date('Y-m-d')) {
            set_flash('error', 'Date of birth cannot be in the future.');
        } else {
            try {
                // Check duplicate patient by name + birth date
                $dupStmt = $db->prepare("
                    SELECT id, patient_code FROM patients 
                    WHERE LOWER(first_name) = LOWER(?) AND LOWER(last_name) = LOWER(?) AND date_of_birth = ?
                    LIMIT 1
                ");
                $dupStmt->execute([$firstName, $lastName, $dob]);
                $dup = $dupStmt->fetch();

                if ($dup) {
                    set_flash('error', "Patient {$firstName} {$lastName} is already registered ({$dup['patient_code']}).");
                } else {
                    $db->beginTransaction();

                    $year = date('Y');
                    $nextNum = (int)$db->query("SELECT COALESCE(MAX(id), 0) + 1 FROM patients")->fetchColumn();
                    $patientCode = sprintf("PT-%s-%04d", $year, $nextNum);

                    // Link existing patient user account if matching email exists
                    $linkedUserId = null;
                    if (!empty($email)) {
                        $uStmt = $db->prepare("SELECT id FROM users WHERE email = ? AND role = 'Patient' LIMIT 1");
                        $uStmt->execute([$email]);
                        $uRow = $uStmt->fetch();
                        if ($uRow) {
                            $linkedUserId = (int)$uRow['id'];
                        }
                    }

                    $stmt = $db->prepare("
                        INSERT INTO patients (
                            patient_code, user_id, first_name, last_name, date_of_birth, gender,
                            contact_number, email, address, emergency_contact_name, emergency_contact_number,
                            is_archived, created_by
                        ) VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?)
                    ");
                    $stmt->execute([
                        $patientCode, $linkedUserId, $firstName, $lastName, $dob, $gender,
                        $contact, $email, $address, $emergencyName, $emergencyContact,
                        $currentAdminId
                    ]);
                    $patientId = (int)$db->lastInsertId();

                    $medStmt = $db->prepare("
                        INSERT INTO medical_histories (patient_id, blood_type, allergies, existing_conditions, current_medications, past_surgeries, notes)
                        VALUES (?, ?, ?, ?, ?, ?, ?)
                    ");
                    $medStmt->execute([$patientId, $bloodType, $allergies, $conditions, $medications, $surgeries, $notes]);

                    $db->commit();
                    log_activity('PATIENT_REGISTER', 'patients', $patientId, "Registered patient {$firstName} {$lastName} ({$patientCode})");
                    set_flash('success', "Patient {$firstName} {$lastName} ({$patientCode}) added.");
                    header("Location: patients.php");
                    exit;
                }
            } catch (Exception $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                error_log("Create patient error: " . $e->getMessage());
                set_flash('error', 'Failed to register patient record.');
            }
        }
    }

    // 2. Update Patient Information
    elseif ($action === 'update_patient') {
        $patientId = (int)($_POST['patient_id'] ?? 0);
        $firstName = trim($_POST['first_name'] ?? '');
        $lastName = trim($_POST['last_name'] ?? '');
        $dob = $_POST['date_of_birth'] ?? '';
        $gender = $_POST['gender'] ?? 'Other';
        $contact = trim($_POST['contact_number'] ?? '');
        $email = trim($_POST['email'] ?? '');
        $address = trim($_POST['address'] ?? '');
        $emergencyName = trim($_POST['emergency_contact_name'] ?? '');
        $emergencyContact = trim($_POST['emergency_contact_number'] ?? '');

        $bloodType = trim($_POST['blood_type'] ?? '');
        $allergies = trim($_POST['allergies'] ?? '');
        $conditions = trim($_POST['existing_conditions'] ?? '');
        $medications = trim($_POST['current_medications'] ?? '');
        $surgeries = trim($_POST['past_surgeries'] ?? '');
        $notes = trim($_POST['medical_notes'] ?? '');

        if ($dob > date('Y-m-d')) {
            set_flash('error', 'Date of birth cannot be in the future.');
        } else {
            try {
                $db->beginTransaction();

                $stmt = $db->prepare("
                    UPDATE patients
                    SET first_name = ?, last_name = ?, date_of_birth = ?, gender = ?, contact_number = ?, email = ?, address = ?, emergency_contact_name = ?, emergency_contact_number = ?
                    WHERE id = ?
                ");
                $stmt->execute([$firstName, $lastName, $dob, $gender, $contact, $email, $address, $emergencyName, $emergencyContact, $patientId]);

                $medStmt = $db->prepare("
                    INSERT INTO medical_histories (patient_id, blood_type, allergies, existing_conditions, current_medications, past_surgeries, notes)
                    VALUES (?, ?, ?, ?, ?, ?, ?)
                    ON DUPLICATE KEY UPDATE
                        blood_type = VALUES(blood_type),
                        allergies = VALUES(allergies),
                        existing_conditions = VALUES(existing_conditions),
                        current_medications = VALUES(current_medications),
                        past_surgeries = VALUES(past_surgeries),
                        notes = VALUES(notes)
                ");
                $medStmt->execute([$patientId, $bloodType, $allergies, $conditions, $medications, $surgeries, $notes]);

                $db->commit();
                log_activity('PATIENT_UPDATE', 'patients', $patientId, "Updated patient {$firstName} {$lastName}");
                set_flash('success', "Updated {$firstName} {$lastName}.");
                header("Location: patients.php");
                exit;
            } catch (Exception $e) {
                if ($db->inTransaction()) {
                    $db->rollBack();
                }
                error_log("Update patient error: " . $e->getMessage());
                set_flash('error', 'Failed to update patient record.');
            }
        }
    }

    // 3. Archive or Restore Patient Record
    elseif ($action === 'archive_patient' || $action === 'restore_patient') {
        $patientId = (int)($_POST['patient_id'] ?? 0);
        $newArchiveState = ($action === 'archive_patient') ? 1 : 0;

        $stmt = $db->prepare("UPDATE patients SET is_archived = ? WHERE id = ?");
        $stmt->execute([$newArchiveState, $patientId]);

        $actType = $newArchiveState ? 'PATIENT_ARCHIVE' : 'PATIENT_RESTORE';
        $actMsg = $newArchiveState ? 'Patient archived.' : 'Patient restored.';
        log_activity($actType, 'patients', $patientId, "{$actMsg} ID: {$patientId}");
        set_flash('success', $actMsg);
        header("Location: patients.php" . ($newArchiveState ? "" : "?view=archived"));
        exit;
    }

    // 4. Delete Patient Record (moves to Archived)
    elseif ($action === 'delete_patient') {
        $patientId = (int)($_POST['patient_id'] ?? 0);
        if ($patientId > 0) {
            try {
                $pStmt = $db->prepare("SELECT patient_code, first_name, last_name FROM patients WHERE id = ?");
                $pStmt->execute([$patientId]);
                $targetPt = $pStmt->fetch();

                if ($targetPt) {
                    $db->prepare("UPDATE patients SET is_archived = 1 WHERE id = ?")->execute([$patientId]);

                    $ptName = $targetPt['first_name'] . ' ' . $targetPt['last_name'];
                    log_activity('PATIENT_ARCHIVE', 'patients', $patientId, "Archived patient {$ptName} ({$targetPt['patient_code']})");
                    set_flash('success', "Moved {$ptName} to Archived.");
                }
            } catch (Exception $e) {
                error_log("Archive patient error: " . $e->getMessage());
                set_flash('error', 'Unable to archive patient record.');
            }
        }
        header("Location: patients.php");
        exit;
    }
}

require_once __DIR__ . '/../shared/header.php';

// Fetch All Patients (Active & Archived) with connected Appointments, Dental Records, Portal User, and Cashier Balance
$stmt = $db->query("
    SELECT p.*, 
           m.blood_type, m.allergies, m.existing_conditions, m.current_medications, m.past_surgeries, m.notes AS medical_notes,
           u.username AS portal_username,
           (SELECT COUNT(*) FROM appointments a WHERE a.patient_id = p.id) AS appointment_count,
           (SELECT COUNT(*) FROM dental_records r WHERE r.patient_id = p.id) AS record_count,
           (SELECT COALESCE(SUM(b.balance_amount), 0) FROM bills b WHERE b.patient_id = p.id AND b.status IN ('Unpaid', 'Partially Paid')) AS balance_due
    FROM patients p
    LEFT JOIN medical_histories m ON p.id = m.patient_id
    LEFT JOIN users u ON p.user_id = u.id
    ORDER BY p.id DESC
");
$allPatients = $stmt->fetchAll();

// Calculate KPI counts
$counts = [
    'active'   => 0,
    'alerts'   => 0,
    'portal'   => 0,
    'archived' => 0,
];

foreach ($allPatients as &$p) {
    $allergyClean = strtolower(trim($p['allergies'] ?? ''));
    $condClean = strtolower(trim($p['existing_conditions'] ?? ''));

    $hasAllergy = !empty($allergyClean) && !in_array($allergyClean, ['none', 'none reported', 'n/a', 'nil']);
    $hasCondition = !empty($condClean) && !in_array($condClean, ['none', 'none reported', 'n/a', 'nil']);
    $p['_has_alert'] = ($hasAllergy || $hasCondition);
    $p['_has_allergy'] = $hasAllergy;
    $p['_has_portal'] = !empty($p['user_id']);

    if ((int)$p['is_archived'] === 1) {
        $counts['archived']++;
    } else {
        $counts['active']++;
        if ($p['_has_alert']) {
            $counts['alerts']++;
        }
        if ($p['_has_portal']) {
            $counts['portal']++;
        }
    }
}
unset($p);
?>

<script>document.body.setAttribute('data-initial-filter', '<?= htmlspecialchars($initialFilter) ?>');</script>

<!-- 4 Patient Summary KPI Tiles -->
<div class="patients-metrics-grid">
    <div class="patient-metric-card">
        <div class="patient-metric-info">
            <span class="patient-metric-label">Active Patients</span>
            <div class="patient-metric-value"><?= number_format($counts['active']) ?></div>
        </div>
        <div class="patient-metric-icon">
            <span class="material-symbols-outlined">groups</span>
        </div>
    </div>

    <div class="patient-metric-card">
        <div class="patient-metric-info">
            <span class="patient-metric-label">Medical Alerts</span>
            <div class="patient-metric-value"><?= number_format($counts['alerts']) ?></div>
        </div>
        <div class="patient-metric-icon">
            <span class="material-symbols-outlined">medical_information</span>
        </div>
    </div>

    <div class="patient-metric-card">
        <div class="patient-metric-info">
            <span class="patient-metric-label">Portal Linked</span>
            <div class="patient-metric-value"><?= number_format($counts['portal']) ?></div>
        </div>
        <div class="patient-metric-icon">
            <span class="material-symbols-outlined">verified_user</span>
        </div>
    </div>

    <div class="patient-metric-card">
        <div class="patient-metric-info">
            <span class="patient-metric-label">Archived Records</span>
            <div class="patient-metric-value"><?= number_format($counts['archived']) ?></div>
        </div>
        <div class="patient-metric-icon">
            <span class="material-symbols-outlined">inventory_2</span>
        </div>
    </div>
</div>

<!-- Main Patients Card -->
<div class="card patients-card">
    <div class="patients-header">
        <div>
            <h2 class="patients-title">Patient Directory</h2>
            <p class="patients-subtitle">Manage patient profiles, medical histories, and visit records</p>
        </div>
        <button type="button" class="btn btn-primary" onclick="openAddPatientModal()">
            <span class="material-symbols-outlined" style="font-size:18px;">person_add</span>
            <span>Add Patient</span>
        </button>
    </div>

    <!-- Filter Pills & Search Toolbar -->
    <div class="patients-toolbar">
        <div class="patient-pills" id="patientFilterPills">
            <button type="button" class="patient-pill <?= $initialFilter === 'active' ? 'active' : '' ?>" data-filter="active" onclick="setPatientFilter(this)">
                <span>Active</span>
                <span class="patient-pill-count"><?= $counts['active'] ?></span>
            </button>
            <button type="button" class="patient-pill" data-filter="alerts" onclick="setPatientFilter(this)">
                <span>Medical Alerts</span>
                <span class="patient-pill-count"><?= $counts['alerts'] ?></span>
            </button>
            <button type="button" class="patient-pill" data-filter="portal" onclick="setPatientFilter(this)">
                <span>Portal Linked</span>
                <span class="patient-pill-count"><?= $counts['portal'] ?></span>
            </button>
            <button type="button" class="patient-pill <?= $initialFilter === 'archived' ? 'active' : '' ?>" data-filter="archived" onclick="setPatientFilter(this)">
                <span>Archived</span>
                <span class="patient-pill-count"><?= $counts['archived'] ?></span>
            </button>
        </div>

        <div style="display:flex; align-items:center; gap:10px; flex-wrap:wrap;">
            <select id="patientDateFilter" class="form-select" style="width:auto; min-width:145px;" onchange="applyPatientFilters()" title="Filter by Registration Date">
                <option value="today" selected>Today</option>
                <option value="this_week">This Week</option>
                <option value="this_month">This Month</option>
                <option value="all">All</option>
            </select>

            <div class="patients-search-box">
                <span class="material-symbols-outlined">search</span>
                <input type="text" id="patientSearchInput" class="form-control search-input" placeholder="Search ID, name, phone, email...">
            </div>
        </div>
    </div>

    <!-- Patients Data Table -->
    <div class="table-responsive">
        <table class="data-table" id="patientsTable">
            <thead>
                <tr>
                    <th>Patient</th>
                    <th>Demographics</th>
                    <th>Contact</th>
                    <th>Medical Status</th>
                    <th>Visits</th>
                    <th style="text-align:right;">Actions</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($allPatients)): ?>
                    <tr>
                        <td colspan="6" class="patients-empty">No patient records found.</td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($allPatients as $p):
                        $dobObj = !empty($p['date_of_birth']) ? date_create($p['date_of_birth']) : false;
                        $age = $dobObj ? date_diff($dobObj, date_create('today'))->y : '--';
                        $isArchived = ((int)$p['is_archived'] === 1);
                        $fullName = trim($p['first_name'] . ' ' . $p['last_name']);
                        $initials = strtoupper(substr($p['first_name'], 0, 1) . substr($p['last_name'], 0, 1));

                        $medData = [
                            'blood_type'          => $p['blood_type'],
                            'allergies'           => $p['allergies'],
                            'existing_conditions' => $p['existing_conditions'],
                            'current_medications' => $p['current_medications'],
                            'past_surgeries'      => $p['past_surgeries'],
                            'notes'               => $p['medical_notes'],
                        ];
                    ?>
                        <tr class="patient-row"
                            data-archived="<?= $isArchived ? '1' : '0' ?>"
                            data-alert="<?= $p['_has_alert'] ? '1' : '0' ?>"
                            data-portal="<?= $p['_has_portal'] ? '1' : '0' ?>"
                            data-created="<?= htmlspecialchars(substr((string)($p['created_at'] ?? ''), 0, 10)) ?>">
                            <td>
                                <div class="patient-cell">
                                    <div class="patient-avatar-badge"><?= htmlspecialchars($initials) ?></div>
                                    <div>
                                        <div class="patient-cell-name">
                                            <span><?= htmlspecialchars($fullName) ?></span>
                                            <?php if ($p['_has_portal']): ?>
                                                <span class="portal-tag">Portal</span>
                                            <?php endif; ?>
                                            <?php if ($isArchived): ?>
                                                <span class="archived-tag">Archived</span>
                                            <?php endif; ?>
                                        </div>
                                        <div class="patient-cell-sub">
                                            <span class="patient-code-inline"><?= htmlspecialchars($p['patient_code']) ?></span>
                                        </div>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div class="patient-cell-primary"><?= htmlspecialchars($p['gender']) ?>, <?= $age ?> yrs</div>
                                <div class="patient-cell-sub"><?= $dobObj ? date('M j, Y', strtotime($p['date_of_birth'])) : 'No DOB' ?></div>
                            </td>
                            <td>
                                <div class="patient-cell-primary"><?= htmlspecialchars($p['contact_number']) ?></div>
                                <div class="patient-cell-sub"><?= !empty($p['email']) ? htmlspecialchars($p['email']) : 'No email' ?></div>
                            </td>
                            <td>
                                <?php if ($p['_has_allergy']): ?>
                                    <span class="allergy-alert-pill" title="Allergy Alert">
                                        Allergy: <?= htmlspecialchars($p['allergies']) ?>
                                    </span>
                                <?php elseif ($p['_has_alert']): ?>
                                    <span class="condition-alert-pill" title="Medical Condition">
                                        <?= htmlspecialchars($p['existing_conditions']) ?>
                                    </span>
                                <?php else: ?>
                                    <span class="patient-cell-sub">No alerts</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div style="display:flex;flex-wrap:wrap;gap:5px;align-items:center;">
                                    <a href="../appointments/appointments.php?search=<?= urlencode($p['patient_code']) ?>"
                                       class="visit-count-pill"
                                       style="text-decoration:none;"
                                       title="View patient appointments">
                                        <?= (int)$p['appointment_count'] ?> visits
                                    </a>
                                    <a href="../dental_records/dental_records.php?search=<?= urlencode($p['patient_code']) ?>"
                                       class="visit-count-pill"
                                       style="text-decoration:none;"
                                       title="View clinical dental records">
                                        <?= (int)$p['record_count'] ?> records
                                    </a>
                                </div>
                                <?php if ((float)$p['balance_due'] > 0): ?>
                                    <div class="patient-cell-sub" style="margin-top:3px;color:var(--primary);font-weight:500;">
                                        Balance: PHP <?= number_format((float)$p['balance_due'], 2) ?>
                                    </div>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="table-action-group">
                                    <button type="button"
                                            class="action-btn"
                                            title="View profile"
                                            onclick='openViewProfileModal(<?= htmlspecialchars(json_encode($p), ENT_QUOTES, "UTF-8") ?>, <?= htmlspecialchars(json_encode($medData), ENT_QUOTES, "UTF-8") ?>)'>
                                        <span class="material-symbols-outlined">visibility</span>
                                        <span>View</span>
                                    </button>

                                    <?php if (!$isArchived): ?>
                                        <button type="button"
                                                class="action-btn"
                                                title="Edit patient"
                                                onclick='openEditPatientModal(<?= htmlspecialchars(json_encode($p), ENT_QUOTES, "UTF-8") ?>, <?= htmlspecialchars(json_encode($medData), ENT_QUOTES, "UTF-8") ?>)'>
                                            <span class="material-symbols-outlined">edit</span>
                                        </button>

                                        <a href="../appointments/appointments.php?action=new&patient_id=<?= (int)$p['id'] ?>"
                                           class="action-btn"
                                           title="Book appointment">
                                            <span class="material-symbols-outlined">event_available</span>
                                        </a>

                                        <a href="../dental_records/dental_records.php?action=new&patient_id=<?= (int)$p['id'] ?>"
                                           class="action-btn"
                                           title="Add dental record">
                                            <span class="material-symbols-outlined">post_add</span>
                                        </a>

                                        <form method="POST" action="patients.php" style="display:inline;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="archive_patient">
                                            <input type="hidden" name="patient_id" value="<?= (int)$p['id'] ?>">
                                            <button type="submit" class="action-btn" title="Archive patient">
                                                <span class="material-symbols-outlined">archive</span>
                                            </button>
                                        </form>
                                    <?php else: ?>
                                        <form method="POST" action="patients.php" style="display:inline;">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="restore_patient">
                                            <input type="hidden" name="patient_id" value="<?= (int)$p['id'] ?>">
                                            <button type="submit" class="action-btn action-btn-restore" title="Restore patient">
                                                <span class="material-symbols-outlined">unarchive</span>
                                                <span>Restore</span>
                                            </button>
                                        </form>
                                    <?php endif; ?>

                                    <button type="button"
                                            class="action-btn action-btn-danger"
                                            title="Delete patient"
                                            onclick="openDeletePatientModal(<?= (int)$p['id'] ?>, '<?= htmlspecialchars(addslashes($fullName), ENT_QUOTES, 'UTF-8') ?>', '<?= htmlspecialchars(addslashes($p['patient_code']), ENT_QUOTES, 'UTF-8') ?>')">
                                        <span class="material-symbols-outlined">delete</span>
                                    </button>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<!-- MODAL 1: ADD PATIENT -->
<div class="modal-overlay" id="addPatientModal">
    <div class="modal-box modal-lg">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Add Patient</h3>
                <p class="modal-subtitle">Register demographics and baseline medical history</p>
            </div>
            <button type="button" class="modal-close-btn" onclick="closeModal('addPatientModal')">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form method="POST" action="patients.php" id="addPatientForm">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="create_patient">
            <div class="modal-body">
                <h4 class="profile-section-title">
                    <span class="material-symbols-outlined">person</span>
                    <span>Personal &amp; Contact Information</span>
                </h4>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">First Name *</label>
                        <input type="text" name="first_name" class="form-control" placeholder="Juan" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Last Name *</label>
                        <input type="text" name="last_name" class="form-control" placeholder="Dela Cruz" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Date of Birth *</label>
                        <input type="date" name="date_of_birth" class="form-control" max="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Gender *</label>
                        <select name="gender" class="form-select" required>
                            <option value="Male">Male</option>
                            <option value="Female">Female</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Contact Number *</label>
                        <input type="text" name="contact_number" class="form-control" placeholder="+63 917 123 4567" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Email Address</label>
                        <input type="email" name="email" class="form-control" placeholder="patient@example.com">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Home Address</label>
                    <input type="text" name="address" class="form-control" placeholder="Street, Barangay, City">
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Emergency Contact Name</label>
                        <input type="text" name="emergency_contact_name" class="form-control" placeholder="Full name">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Emergency Contact Phone</label>
                        <input type="text" name="emergency_contact_number" class="form-control" placeholder="+63 917 000 0000">
                    </div>
                </div>

                <h4 class="profile-section-title" style="margin-top:16px;">
                    <span class="material-symbols-outlined">medical_information</span>
                    <span>Medical History</span>
                </h4>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Blood Type</label>
                        <select name="blood_type" class="form-select">
                            <option value="">Unknown</option>
                            <option value="O+">O+</option>
                            <option value="O-">O-</option>
                            <option value="A+">A+</option>
                            <option value="A-">A-</option>
                            <option value="B+">B+</option>
                            <option value="B-">B-</option>
                            <option value="AB+">AB+</option>
                            <option value="AB-">AB-</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Allergies</label>
                        <input type="text" name="allergies" class="form-control" placeholder="e.g. Penicillin, Latex">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Existing Medical Conditions</label>
                    <input type="text" name="existing_conditions" class="form-control" placeholder="e.g. Hypertension, Diabetes">
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Current Medications</label>
                        <input type="text" name="current_medications" class="form-control" placeholder="Maintenance medications">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Past Surgeries</label>
                        <input type="text" name="past_surgeries" class="form-control" placeholder="Previous procedures">
                    </div>
                </div>

                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">Clinical Notes</label>
                    <textarea name="medical_notes" class="form-control" placeholder="Dental anxiety, bleeding tendencies, or special considerations"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('addPatientModal')">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <span class="material-symbols-outlined" style="font-size:18px;">person_add</span>
                    <span>Save Patient</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 2: EDIT PATIENT -->
<div class="modal-overlay" id="editPatientModal">
    <div class="modal-box modal-lg">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Edit Patient</h3>
                <p class="modal-subtitle">Update patient demographics and medical history</p>
            </div>
            <button type="button" class="modal-close-btn" onclick="closeModal('editPatientModal')">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form method="POST" action="patients.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="update_patient">
            <input type="hidden" name="patient_id" id="edit_patient_id">
            <div class="modal-body">
                <h4 class="profile-section-title">
                    <span class="material-symbols-outlined">person</span>
                    <span>Personal &amp; Contact Information</span>
                </h4>
                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">First Name *</label>
                        <input type="text" name="first_name" id="edit_first_name" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Last Name *</label>
                        <input type="text" name="last_name" id="edit_last_name" class="form-control" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Date of Birth *</label>
                        <input type="date" name="date_of_birth" id="edit_date_of_birth" class="form-control" max="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Gender *</label>
                        <select name="gender" id="edit_gender" class="form-select" required>
                            <option value="Male">Male</option>
                            <option value="Female">Female</option>
                            <option value="Other">Other</option>
                        </select>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Contact Number *</label>
                        <input type="text" name="contact_number" id="edit_contact_number" class="form-control" required>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Email Address</label>
                        <input type="email" name="email" id="edit_email" class="form-control">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Home Address</label>
                    <input type="text" name="address" id="edit_address" class="form-control">
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Emergency Contact Name</label>
                        <input type="text" name="emergency_contact_name" id="edit_emergency_name" class="form-control">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Emergency Contact Phone</label>
                        <input type="text" name="emergency_contact_number" id="edit_emergency_contact" class="form-control">
                    </div>
                </div>

                <h4 class="profile-section-title" style="margin-top:16px;">
                    <span class="material-symbols-outlined">medical_information</span>
                    <span>Medical History</span>
                </h4>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Blood Type</label>
                        <select name="blood_type" id="edit_blood_type" class="form-select">
                            <option value="">Unknown</option>
                            <option value="O+">O+</option>
                            <option value="O-">O-</option>
                            <option value="A+">A+</option>
                            <option value="A-">A-</option>
                            <option value="B+">B+</option>
                            <option value="B-">B-</option>
                            <option value="AB+">AB+</option>
                            <option value="AB-">AB-</option>
                        </select>
                    </div>
                    <div class="form-group">
                        <label class="form-label">Allergies</label>
                        <input type="text" name="allergies" id="edit_allergies" class="form-control">
                    </div>
                </div>

                <div class="form-group">
                    <label class="form-label">Existing Conditions</label>
                    <input type="text" name="existing_conditions" id="edit_existing_conditions" class="form-control">
                </div>

                <div class="form-row">
                    <div class="form-group">
                        <label class="form-label">Current Medications</label>
                        <input type="text" name="current_medications" id="edit_current_medications" class="form-control">
                    </div>
                    <div class="form-group">
                        <label class="form-label">Past Surgeries</label>
                        <input type="text" name="past_surgeries" id="edit_past_surgeries" class="form-control">
                    </div>
                </div>

                <div class="form-group" style="margin-bottom:0;">
                    <label class="form-label">Clinical Notes</label>
                    <textarea name="medical_notes" id="edit_medical_notes" class="form-control"></textarea>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('editPatientModal')">Cancel</button>
                <button type="submit" class="btn btn-primary">
                    <span class="material-symbols-outlined" style="font-size:18px;">check</span>
                    <span>Save Changes</span>
                </button>
            </div>
        </form>
    </div>
</div>

<!-- MODAL 3: VIEW PATIENT PROFILE & PRINTABLE SUMMARY -->
<div class="modal-overlay" id="viewProfileModal">
    <div class="modal-box modal-lg" id="printablePatientCard">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Patient Profile</h3>
                <p class="modal-subtitle">Demographics and clinical health summary</p>
            </div>
            <div style="display:flex;align-items:center;gap:8px;">
                <button type="button" class="btn btn-outline btn-sm" onclick="printPatientProfile()">
                    <span class="material-symbols-outlined" style="font-size:16px;">print</span>
                    <span>Print</span>
                </button>
                <button type="button" class="modal-close-btn" onclick="closeModal('viewProfileModal')">
                    <span class="material-symbols-outlined">close</span>
                </button>
            </div>
        </div>
        <div class="modal-body">
            <div class="print-only-patient-header">
                <h2><?= htmlspecialchars(get_clinic_setting('clinic_name', 'D.O.C Clinic')) ?></h2>
                <p>Patient Clinical Summary</p>
            </div>

            <div class="patient-profile-section">
                <div class="profile-summary-top">
                    <div>
                        <h2 class="profile-summary-name" id="view_patient_name">Patient Name</h2>
                        <span class="patient-code-inline" id="view_patient_code">PT-0000</span>
                    </div>
                    <span class="badge badge-active">Patient Record</span>
                </div>

                <div class="profile-grid-2">
                    <div><span>Date of Birth</span><span id="view_dob">--</span></div>
                    <div><span>Gender</span><span id="view_gender">--</span></div>
                    <div><span>Contact Number</span><span id="view_contact">--</span></div>
                    <div><span>Email Address</span><span id="view_email">--</span></div>
                    <div style="grid-column: span 2;"><span>Home Address</span><span id="view_address">--</span></div>
                    <div><span>Emergency Contact</span><span id="view_emergency_name">--</span></div>
                    <div><span>Emergency Phone</span><span id="view_emergency_contact">--</span></div>
                </div>
            </div>

            <div class="patient-profile-section">
                <h4 class="profile-section-title">
                    <span class="material-symbols-outlined">medical_information</span>
                    <span>Medical History</span>
                </h4>
                <div class="profile-grid-2">
                    <div><span>Blood Type</span><span id="view_blood_type">--</span></div>
                    <div><span>Allergies</span><span id="view_allergies">None</span></div>
                    <div style="grid-column: span 2;"><span>Existing Conditions</span><span id="view_conditions">None</span></div>
                    <div style="grid-column: span 2;"><span>Current Medications</span><span id="view_medications">None</span></div>
                    <div style="grid-column: span 2;"><span>Past Surgeries</span><span id="view_surgeries">None</span></div>
                    <div style="grid-column: span 2;"><span>Clinical Notes</span><span id="view_notes">None</span></div>
                </div>
            </div>

            <div class="patient-profile-section" style="margin-bottom:0;">
                <h4 class="profile-section-title">
                    <span class="material-symbols-outlined">hub</span>
                    <span>Connected Clinic Records</span>
                </h4>
                <div class="profile-grid-2">
                    <div><span>Appointments Logged</span><span id="view_appt_count">0 visits</span></div>
                    <div><span>Clinical Dental Records</span><span id="view_record_count">0 records</span></div>
                    <div><span>Portal Account</span><span id="view_portal_account">Walk-in</span></div>
                    <div><span>Cashier Balance Due</span><span id="view_balance_due">PHP 0.00</span></div>
                </div>
            </div>
        </div>
        <div class="modal-footer">
            <button type="button" class="btn btn-outline" onclick="closeModal('viewProfileModal')">Close</button>
            <a href="../dental_records/dental_records.php" id="view_dental_records_link" class="btn btn-outline">
                <span class="material-symbols-outlined" style="font-size:18px;">clinical_notes</span>
                <span>Dental Records</span>
            </a>
            <a href="../appointments/appointments.php?action=new" id="view_book_appt_link" class="btn btn-primary">
                <span class="material-symbols-outlined" style="font-size:18px;">event_available</span>
                <span>Book Appointment</span>
            </a>
        </div>
    </div>
</div>

<!-- MODAL 4: DELETE PATIENT -->
<div class="modal-overlay" id="deletePatientModal">
    <div class="modal-box" style="max-width:440px;">
        <div class="modal-header">
            <div>
                <h3 class="modal-title">Delete Patient</h3>
                <p class="modal-subtitle">Permanently remove this patient record</p>
            </div>
            <button type="button" class="modal-close-btn" onclick="closeModal('deletePatientModal')">
                <span class="material-symbols-outlined">close</span>
            </button>
        </div>
        <form method="POST" action="patients.php">
            <?= csrf_field() ?>
            <input type="hidden" name="action" value="delete_patient">
            <input type="hidden" name="patient_id" id="delete_patient_id">
            <div class="modal-body">
                <div class="delete-confirm-box">
                    <div class="delete-target-name" id="delete_patient_name_display">Patient Name</div>
                    <div class="delete-target-sub" id="delete_patient_code_display">PT-0000</div>
                </div>
                <p class="delete-warning-text">
                    Are you sure you want to permanently delete this patient and their associated medical history? To hide the record without deleting, use Archive instead.
                </p>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline" onclick="closeModal('deletePatientModal')">Cancel</button>
                <button type="submit" class="btn btn-danger">
                    <span class="material-symbols-outlined" style="font-size:18px;">delete</span>
                    <span>Delete Patient</span>
                </button>
            </div>
        </form>
    </div>
</div>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>

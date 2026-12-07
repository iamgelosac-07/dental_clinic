<?php
/**
 * Receptionist Role - Patient Registration Module
 * Location: dental_clinic/frontend/receptionist/patients/register.php
 */
require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requireReceptionistAuth();

$db = getDB();
$receptionistId = get_auth_user_id();

// Fetch active dentists for optional direct assignment
$dentistsList = $db->query("SELECT id, full_name FROM users WHERE role = 'Dentist' AND status = 'Active' ORDER BY full_name ASC")->fetchAll();

// Duplicate search query (Pre-registration check)
$searchKeyword = trim($_GET['check_search'] ?? '');
$duplicateMatches = [];

if (!empty($searchKeyword)) {
    $stmtChk = $db->prepare("
        SELECT id, patient_code, first_name, middle_name, last_name, date_of_birth, contact_number, email
        FROM patients
        WHERE first_name LIKE ? OR last_name LIKE ? OR contact_number LIKE ? OR email LIKE ? OR patient_code LIKE ?
        LIMIT 5
    ");
    $like = "%{$searchKeyword}%";
    $stmtChk->execute([$like, $like, $like, $like, $like]);
    $duplicateMatches = $stmtChk->fetchAll();
}

// Handle Patient Registration Submission (POST)
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    verify_csrf();
    $action = $_POST['action'] ?? '';

    if ($action === 'register_patient') {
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

        // Medical history fields
        $bloodType       = trim($_POST['blood_type'] ?? '');
        $allergies       = trim($_POST['allergies'] ?? '');
        $conditions      = trim($_POST['existing_conditions'] ?? '');
        $medications     = trim($_POST['current_medications'] ?? '');
        $pastSurgeries   = trim($_POST['past_surgeries'] ?? '');
        $medicalNotes    = trim($_POST['notes'] ?? '');

        // Required field validation
        if (empty($firstName) || empty($lastName) || empty($dob) || empty($contactNumber)) {
            set_flash('error', 'Please fill in all required fields: First Name, Last Name, Date of Birth, and Contact Number.');
        } else {
            // Check for exact duplicate (Same First Name, Last Name, DOB OR Same Phone)
            $dupStmt = $db->prepare("
                SELECT id, patient_code, first_name, last_name 
                FROM patients 
                WHERE (first_name = ? AND last_name = ? AND date_of_birth = ?)
                   OR (contact_number = ? AND contact_number != '')
                LIMIT 1
            ");
            $dupStmt->execute([$firstName, $lastName, $dob, $contactNumber]);
            $existingPatient = $dupStmt->fetch();

            if ($existingPatient && empty($_POST['confirm_duplicate'])) {
                // Return with duplicate warning
                set_flash('error', "Possible duplicate detected! An existing patient '{$existingPatient['first_name']} {$existingPatient['last_name']}' is registered with code {$existingPatient['patient_code']}. Click 'Confirm Registration' if this is a different individual.");
            } else {
                $db->beginTransaction();
                try {
                    // Generate unique sequential Patient ID safely
                    $year = date('Y');
                    $nextSeq = (int)$db->query("SELECT COALESCE(MAX(id), 0) + 1 FROM patients")->fetchColumn();
                    $patientCode = sprintf("PT-%s-%04d", $year, $nextSeq);
                    $chkCode = $db->prepare("SELECT COUNT(*) FROM patients WHERE patient_code = ?");
                    while (true) {
                        $chkCode->execute([$patientCode]);
                        if ((int)$chkCode->fetchColumn() === 0) break;
                        $nextSeq++;
                        $patientCode = sprintf("PT-%s-%04d", $year, $nextSeq);
                    }

                    $stmt = $db->prepare("
                        INSERT INTO patients 
                            (patient_code, first_name, middle_name, last_name, date_of_birth, gender, contact_number, email, address, emergency_contact_name, emergency_contact_number, is_archived, created_by)
                        VALUES 
                            (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 0, ?)
                    ");
                    $stmt->execute([
                        $patientCode, $firstName, $middleName, $lastName, $dob, $gender,
                        $contactNumber, $email, $address, $emergencyName, $emergencyPhone, $receptionistId
                    ]);
                    $newPatientId = (int)$db->lastInsertId();

                    // Insert Medical History
                    $stmtMed = $db->prepare("
                        INSERT INTO medical_histories 
                            (patient_id, blood_type, allergies, existing_conditions, current_medications, past_surgeries, notes)
                        VALUES 
                            (?, ?, ?, ?, ?, ?, ?)
                    ");
                    $stmtMed->execute([$newPatientId, $bloodType, $allergies, $conditions, $medications, $pastSurgeries, $medicalNotes]);

                    // Assign to Dentist if selected (connects to Dentist My Patients & Admin)
                    $assignedDentistId = (int)($_POST['assigned_dentist_id'] ?? 0);
                    if ($assignedDentistId > 0) {
                        $db->prepare("INSERT IGNORE INTO patient_assignments (patient_id, dentist_id, assigned_by, assignment_date, notes, status) VALUES (?, ?, ?, CURDATE(), ?, 'Active')")
                           ->execute([$newPatientId, $assignedDentistId, $receptionistId, 'Assigned during Front Desk registration']);
                        $db->prepare("INSERT INTO notifications (user_id, patient_id, notification_type, title, message) VALUES (?, ?, 'System', ?, ?)")
                           ->execute([
                               $assignedDentistId,
                               $newPatientId,
                               "New Patient Assigned: {$firstName} {$lastName}",
                               "Front Desk registered and assigned {$firstName} {$lastName} ({$patientCode}) to your clinical roster."
                           ]);
                    }

                    $db->commit();
                    log_activity('PATIENT_REGISTER', 'patients', $newPatientId, "Receptionist registered new patient {$firstName} {$lastName} ({$patientCode})");
                    set_flash('success', "Patient {$firstName} {$lastName} successfully registered with ID {$patientCode}!");

                    header("Location: profile.php?id=" . $newPatientId . "&newly_registered=1");
                    exit;
                } catch (Exception $e) {
                    $db->rollBack();
                    set_flash('error', 'Error saving patient registration: ' . $e->getMessage());
                }
            }
        }
    }
}

$pageTitle = 'Patient Management — Registration';
$activeNav = 'patients';
require_once __DIR__ . '/../shared/header.php';
?>

<!-- Patient Management Module Sub-Navigation -->
<div class="module-subnav">
    <div class="module-subnav-links">
        <a href="<?= $baseUrl ?>receptionist/patients/patients.php" class="module-subnav-tab">
            <span class="material-symbols-outlined" style="font-size:18px;">groups</span>
            <span>Patient Directory</span>
        </a>
        <a href="<?= $baseUrl ?>receptionist/patients/register.php" class="module-subnav-tab active">
            <span class="material-symbols-outlined" style="font-size:18px;">person_add</span>
            <span>Register New Patient</span>
        </a>
        <a href="<?= $baseUrl ?>receptionist/records/records.php" class="module-subnav-tab">
            <span class="material-symbols-outlined" style="font-size:18px;">folder_shared</span>
            <span>Patient Records (Limited Access)</span>
        </a>
    </div>
</div>

<div style="display: grid; grid-template-columns: 1fr 2fr; gap: 24px;">

    <!-- Left Column: Pre-Registration Search & Duplicate Detection -->
    <div style="display: flex; flex-direction: column; gap: 24px;">
        
        <div class="card">
            <div class="card-header" style="display: flex; align-items: center; gap: 8px;">
                <span class="material-symbols-outlined" style="color: var(--primary);">person_search</span>
                <h3 style="font-size: 15px; font-weight: 700;">Step 1: Duplicate Check</h3>
            </div>
            <div class="card-body">
                <p style="font-size: 13px; color: var(--text-secondary); margin-bottom: 14px;">
                    Search the shared clinic database first to confirm if the patient already has an existing account.
                </p>

                <form method="GET" action="register.php">
                    <div class="form-group">
                        <label class="form-label" style="font-size: 12px;">Search by Name, Phone, or ID</label>
                        <div class="search-input-wrapper">
                            <span class="material-symbols-outlined">search</span>
                            <input type="text" name="check_search" class="form-control search-input" 
                                   placeholder="e.g. Dela Cruz, 0912..., PT-..." 
                                   value="<?= htmlspecialchars($searchKeyword) ?>">
                        </div>
                    </div>
                    <button type="submit" class="btn btn-secondary btn-sm" style="width: 100%;">
                        <span class="material-symbols-outlined">search_check</span>
                        <span>Check Existing Records</span>
                    </button>
                </form>

                <?php if (!empty($searchKeyword)): ?>
                    <div style="margin-top: 16px;">
                        <div style="font-size: 12px; font-weight: 700; color: var(--text-muted); margin-bottom: 8px;">
                            Matches Found (<?= count($duplicateMatches) ?>)
                        </div>
                        <?php if (empty($duplicateMatches)): ?>
                            <div style="padding: 10px; background: #f0fdf4; border: 1px solid #86efac; border-radius: var(--radius-md); font-size: 12px; color: #15803d;">
                                <span class="material-symbols-outlined" style="font-size: 14px; vertical-align: text-bottom;">check_circle</span>
                                No matching records found. Safe to proceed with new registration!
                            </div>
                        <?php else: ?>
                            <div style="display: flex; flex-direction: column; gap: 8px;">
                                <?php foreach ($duplicateMatches as $dm): ?>
                                <div style="padding: 10px; background: #fffbeb; border: 1px solid #fde68a; border-radius: var(--radius-md); font-size: 12px;">
                                    <div style="font-weight: 700; color: var(--text-primary);">
                                        <?= htmlspecialchars($dm['first_name'] . ' ' . $dm['last_name']) ?>
                                    </div>
                                    <div style="color: var(--text-muted); font-family: monospace; font-size: 11px;">
                                        <?= htmlspecialchars($dm['patient_code']) ?> • DOB: <?= htmlspecialchars($dm['date_of_birth']) ?>
                                    </div>
                                    <div style="margin-top: 6px;">
                                        <a href="profile.php?id=<?= $dm['id'] ?>" class="btn btn-teal btn-sm" style="font-size: 11px; padding: 2px 8px;">
                                            <span>Open Existing Record</span>
                                        </a>
                                    </div>
                                </div>
                                <?php endforeach; ?>
                            </div>
                        <?php endif; ?>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Clinic Registration Guidelines -->
        <div class="card" style="background: #f8fafc;">
            <div class="card-body" style="font-size: 13px; color: var(--text-secondary); line-height: 1.6;">
                <div style="font-weight: 700; color: var(--text-primary); margin-bottom: 6px; display: flex; align-items: center; gap: 6px;">
                    <span class="material-symbols-outlined" style="color: var(--teal); font-size: 18px;">info</span>
                    <span>Registration Protocol</span>
                </div>
                <ul style="padding-left: 18px; margin: 0;">
                    <li>Patient ID is automatically generated upon submission.</li>
                    <li>Ensure contact numbers are verified for appointment reminders.</li>
                    <li>Always ask for known allergies (Penicillin, Latex, NSAIDs) for dentist safety alerts.</li>
                    <li>After registration, you can book an appointment immediately.</li>
                </ul>
            </div>
        </div>

    </div>

    <!-- Right Column: Registration Form -->
    <div class="card">
        <div class="card-header" style="display: flex; align-items: center; justify-content: space-between;">
            <div style="display: flex; align-items: center; gap: 8px;">
                <span class="material-symbols-outlined" style="color: var(--teal);">person_add</span>
                <h3 style="font-size: 16px; font-weight: 700;">Step 2: Complete Patient Registration</h3>
            </div>
            <span style="font-size: 12px; color: var(--text-muted); font-family: monospace;">* Required Fields</span>
        </div>

        <div class="card-body">
            <form method="POST" action="register.php" autocomplete="off">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="register_patient">

                <!-- 1. Demographic Information -->
                <div style="font-size: 13px; font-weight: 800; color: var(--teal); text-transform: uppercase; letter-spacing: 0.5px; margin-bottom: 12px; border-bottom: 1px solid var(--border); padding-bottom: 4px;">
                    1. Patient Demographics &amp; Personal Info
                </div>

                <div class="form-row">
                    <div class="form-group" style="flex: 2;">
                        <label class="form-label">First Name *</label>
                        <input type="text" name="first_name" class="form-control" placeholder="e.g. Maria" 
                               value="<?= htmlspecialchars($_POST['first_name'] ?? '') ?>" required>
                    </div>

                    <div class="form-group" style="flex: 1.5;">
                        <label class="form-label">Middle Name</label>
                        <input type="text" name="middle_name" class="form-control" placeholder="Optional" 
                               value="<?= htmlspecialchars($_POST['middle_name'] ?? '') ?>">
                    </div>

                    <div class="form-group" style="flex: 2;">
                        <label class="form-label">Last Name *</label>
                        <input type="text" name="last_name" class="form-control" placeholder="e.g. Santos" 
                               value="<?= htmlspecialchars($_POST['last_name'] ?? '') ?>" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group" style="flex: 1;">
                        <label class="form-label">Date of Birth *</label>
                        <input type="date" name="date_of_birth" class="form-control" 
                               value="<?= htmlspecialchars($_POST['date_of_birth'] ?? '') ?>" required>
                    </div>

                    <div class="form-group" style="flex: 1;">
                        <label class="form-label">Sex / Gender *</label>
                        <select name="gender" class="form-control" required>
                            <option value="Male" <?= (isset($_POST['gender']) && $_POST['gender'] === 'Male') ? 'selected' : '' ?>>Male</option>
                            <option value="Female" <?= (isset($_POST['gender']) && $_POST['gender'] === 'Female') ? 'selected' : '' ?>>Female</option>
                            <option value="Other" <?= (isset($_POST['gender']) && $_POST['gender'] === 'Other') ? 'selected' : '' ?>>Other</option>
                        </select>
                    </div>

                    <div class="form-group" style="flex: 1.5;">
                        <label class="form-label">Primary Contact Number *</label>
                        <input type="text" name="contact_number" class="form-control" placeholder="+63 9xx xxx xxxx" 
                               value="<?= htmlspecialchars($_POST['contact_number'] ?? '') ?>" required>
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group" style="flex: 1.5;">
                        <label class="form-label">Email Address</label>
                        <input type="email" name="email" class="form-control" placeholder="patient@example.com" 
                               value="<?= htmlspecialchars($_POST['email'] ?? '') ?>">
                    </div>

                    <div class="form-group" style="flex: 2;">
                        <label class="form-label">Residential Address</label>
                        <input type="text" name="address" class="form-control" placeholder="House/Street, Barangay, City" 
                               value="<?= htmlspecialchars($_POST['address'] ?? '') ?>">
                    </div>
                </div>

                <!-- 2. Emergency Contact -->
                <div style="font-size: 13px; font-weight: 800; color: var(--teal); text-transform: uppercase; letter-spacing: 0.5px; margin-top: 16px; margin-bottom: 12px; border-bottom: 1px solid var(--border); padding-bottom: 4px;">
                    2. Emergency Contact Person
                </div>

                <div class="form-row">
                    <div class="form-group" style="flex: 1.5;">
                        <label class="form-label">Emergency Contact Name</label>
                        <input type="text" name="emergency_contact_name" class="form-control" placeholder="Relative / Guardian Name" 
                               value="<?= htmlspecialchars($_POST['emergency_contact_name'] ?? '') ?>">
                    </div>

                    <div class="form-group" style="flex: 1;">
                        <label class="form-label">Emergency Contact Phone</label>
                        <input type="text" name="emergency_contact_number" class="form-control" placeholder="+63 9xx xxx xxxx" 
                               value="<?= htmlspecialchars($_POST['emergency_contact_number'] ?? '') ?>">
                    </div>
                </div>

                <!-- 3. Baseline Medical Alerts & History -->
                <div style="font-size: 13px; font-weight: 800; color: var(--teal); text-transform: uppercase; letter-spacing: 0.5px; margin-top: 16px; margin-bottom: 12px; border-bottom: 1px solid var(--border); padding-bottom: 4px;">
                    3. Basic Medical History &amp; Clinical Precautions
                </div>

                <div class="form-row">
                    <div class="form-group" style="flex: 1;">
                        <label class="form-label">Blood Type</label>
                        <select name="blood_type" class="form-control">
                            <option value="">Unknown / Not Tested</option>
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

                    <div class="form-group" style="flex: 2;">
                        <label class="form-label">Known Allergies (Penicillin, Latex, NSAIDs, etc.)</label>
                        <input type="text" name="allergies" class="form-control" placeholder="Enter none if no known allergies" 
                               value="<?= htmlspecialchars($_POST['allergies'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group" style="flex: 1;">
                        <label class="form-label">Existing Medical Conditions</label>
                        <input type="text" name="existing_conditions" class="form-control" placeholder="e.g. Hypertension, Diabetes, Asthma" 
                               value="<?= htmlspecialchars($_POST['existing_conditions'] ?? '') ?>">
                    </div>

                    <div class="form-group" style="flex: 1;">
                        <label class="form-label">Current Medications</label>
                        <input type="text" name="current_medications" class="form-control" placeholder="e.g. Amlodipine, Metformin, Inhaler" 
                               value="<?= htmlspecialchars($_POST['current_medications'] ?? '') ?>">
                    </div>
                </div>

                <div class="form-row">
                    <div class="form-group" style="flex: 1;">
                        <label class="form-label">Assign Attending Dentist (Connects to Dentist Portal)</label>
                        <select name="assigned_dentist_id" class="form-control">
                            <option value="0">-- Assign Later / General Clinic --</option>
                            <?php foreach ($dentistsList as $dent): ?>
                                <option value="<?= (int)$dent['id'] ?>" <?= ((int)($_POST['assigned_dentist_id'] ?? 0) === (int)$dent['id']) ? 'selected' : '' ?>>
                                    <?= htmlspecialchars($dent['full_name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="form-group" style="flex: 1.5;">
                        <label class="form-label">Reception Notes / Special Instructions</label>
                        <input type="text" name="notes" class="form-control" 
                               placeholder="Any special accommodations or patient notes..." value="<?= htmlspecialchars($_POST['notes'] ?? '') ?>">
                    </div>
                </div>

                <!-- Submit Button Group -->
                <div style="display: flex; justify-content: flex-end; gap: 12px; margin-top: 24px; padding-top: 16px; border-top: 1px solid var(--border);">
                    <button type="submit" class="btn btn-teal">
                        <span class="material-symbols-outlined">how_to_reg</span>
                        <span>Complete Registration</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

</div>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>

<?php
/**
 * Patient Dental Treatment History Module
 * Location: dental_clinic/frontend/patient/records/records.php
 */
require_once __DIR__ . '/../../../backend/config/session.php';
require_once __DIR__ . '/../../../backend/config/database.php';
requirePatientAuth();

$db = getDB();
$userId = get_auth_user_id();

$ptStmt = $db->prepare("SELECT id, patient_code, first_name, last_name FROM patients WHERE user_id = ? OR email = ? LIMIT 1");
$ptStmt->execute([$userId, $_SESSION['email'] ?? '']);
$patient = $ptStmt->fetch();
$patientId = (int)($patient['id'] ?? 0);

// Fetch Medical History
$mhStmt = $db->prepare("SELECT * FROM medical_histories WHERE patient_id = ? LIMIT 1");
$mhStmt->execute([$patientId]);
$medicalHistory = $mhStmt->fetch();

// Fetch Dental Records
$recStmt = $db->prepare("
    SELECT dr.*, u.full_name AS dentist_name
    FROM dental_records dr
    JOIN users u ON dr.dentist_id = u.id
    WHERE dr.patient_id = ?
    ORDER BY dr.examination_date DESC
");
$recStmt->execute([$patientId]);
$dentalRecords = $recStmt->fetchAll();

$pageTitle = 'My Dental History';
$activeNav = 'records';
require_once __DIR__ . '/../shared/header.php';
?>

<!-- Header Toolbar -->
<div class="card" style="margin-bottom: 20px;">
    <div style="display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:16px;">
        <div>
            <h1 style="font-size:22px; font-weight:800; color:var(--text-primary); display:flex; align-items:center; gap:8px;">
                <span class="material-symbols-outlined" style="color:var(--primary); font-size:28px;">clinical_notes</span>
                My Dental Records &amp; Clinical History
            </h1>
            <p style="font-size:13px; color:var(--text-secondary); margin-top:2px;">
                Consultation findings, doctor diagnoses, and completed dental treatments.
            </p>
        </div>
    </div>
</div>

<!-- Medical Background Card -->
<div class="card" style="margin-bottom: 20px; background:#f8fafc;">
    <div style="display:flex; align-items:center; gap:10px; margin-bottom:12px;">
        <span class="material-symbols-outlined" style="color:var(--teal);">health_and_safety</span>
        <h3 style="font-size:15px; font-weight:700; color:var(--text-primary); margin:0;">Medical Alerts &amp; Baseline Health</h3>
    </div>
    <div style="display:grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap:14px; font-size:13px;">
        <div>
            <span style="color:var(--text-secondary); font-size:12px; display:block;">Blood Type</span>
            <strong style="color:var(--text-primary);"><?= htmlspecialchars($medicalHistory['blood_type'] ?? 'Not Recorded') ?></strong>
        </div>
        <div>
            <span style="color:var(--text-secondary); font-size:12px; display:block;">Known Allergies</span>
            <strong style="color:<?= (!empty($medicalHistory['allergies']) && strtolower($medicalHistory['allergies']) !== 'none reported') ? '#dc2626' : '#059669' ?>;">
                <?= htmlspecialchars($medicalHistory['allergies'] ?? 'None reported') ?>
            </strong>
        </div>
        <div>
            <span style="color:var(--text-secondary); font-size:12px; display:block;">Existing Conditions</span>
            <strong><?= htmlspecialchars($medicalHistory['existing_conditions'] ?? 'None reported') ?></strong>
        </div>
        <div>
            <span style="color:var(--text-secondary); font-size:12px; display:block;">Current Medications</span>
            <strong><?= htmlspecialchars($medicalHistory['current_medications'] ?? 'None') ?></strong>
        </div>
    </div>
</div>

<!-- Dental Records Timeline List -->
<div class="card">
    <div class="card-header">
        <h3 style="font-size:16px; font-weight:700; margin:0;">Completed Consultations (<?= count($dentalRecords) ?>)</h3>
    </div>
    <div class="card-body">
        <?php if (empty($dentalRecords)): ?>
            <div style="padding:40px 20px; text-align:center; color:var(--text-muted);">
                <span class="material-symbols-outlined" style="font-size:44px; opacity:0.4;">description</span>
                <p style="margin-top:10px; font-size:14px; font-weight:600;">No clinical consultation records on file yet.</p>
                <p style="font-size:12px; margin-top:2px;">Detailed diagnoses and treatments rendered by your dentist will be logged here after appointments.</p>
            </div>
        <?php else: ?>
            <div style="display:flex; flex-direction:column; gap:16px;">
                <?php foreach ($dentalRecords as $rec): ?>
                    <div style="border:1px solid var(--border); border-radius:12px; padding:18px; background:#ffffff; box-shadow:0 1px 3px rgba(0,0,0,0.03);">
                        <div style="display:flex; justify-content:space-between; align-items:flex-start; flex-wrap:wrap; gap:10px; border-bottom:1px solid #f1f5f9; padding-bottom:12px; margin-bottom:12px;">
                            <div>
                                <span style="font-family:monospace; font-weight:800; color:var(--primary); font-size:12px;">
                                    <?= htmlspecialchars($rec['record_code'] ?? 'REC') ?>
                                </span>
                                <h3 style="font-size:16px; font-weight:800; color:var(--text-primary); margin:4px 0 0;">
                                    <?= htmlspecialchars($rec['treatment_rendered']) ?>
                                </h3>
                                <div style="font-size:12px; color:var(--text-muted); margin-top:2px;">
                                    Attending Doctor: <strong><?= htmlspecialchars($rec['dentist_name']) ?></strong>
                                </div>
                            </div>
                            <div style="text-align:right;">
                                <div style="font-weight:700; font-size:13px; color:var(--text-primary);">
                                    <?= date('F j, Y', strtotime($rec['examination_date'])) ?>
                                </div>
                                <?php if (!empty($rec['cost'])): ?>
                                    <div style="font-size:13px; font-weight:800; color:#059669; margin-top:4px;">
                                        ₱<?= number_format($rec['cost'], 2) ?>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div style="display:grid; grid-template-columns: 1fr 1fr; gap:16px; font-size:13px;">
                            <div>
                                <div style="font-size:11px; font-weight:700; color:var(--text-secondary); text-transform:uppercase;">Chief Complaint &amp; Diagnosis</div>
                                <p style="margin:4px 0 0; color:var(--text-primary); line-height:1.5;">
                                    <?= nl2br(htmlspecialchars($rec['diagnosis'] ?: 'Routine dental evaluation')) ?>
                                </p>
                            </div>
                            <div>
                                <div style="font-size:11px; font-weight:700; color:var(--text-secondary); text-transform:uppercase;">Prescription &amp; Doctor Notes</div>
                                <p style="margin:4px 0 0; color:var(--text-primary); line-height:1.5;">
                                    <?= nl2br(htmlspecialchars($rec['prescription'] ?: 'No medication prescribed.')) ?>
                                </p>
                            </div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        <?php endif; ?>
    </div>
</div>

<?php require_once __DIR__ . '/../shared/footer.php'; ?>

<?php
/**
 * Shared D.O.C Clinic Patient Terms & Conditions and Data Privacy Modal
 * Location: dental_clinic/frontend/shared/terms_conditions_modal.php
 */
$tcClinicName  = function_exists('get_clinic_setting') ? get_clinic_setting('clinic_name', 'D.O.C Clinic') : 'D.O.C Clinic';
$tcClinicPhone = '09171404904';
$tcClinicEmail = 'DocDentalClinic@gmail.com';
$tcBaseUrl     = isset($baseUrl) ? $baseUrl : (function_exists('get_base_url') ? get_base_url() : '/dental_clinic/frontend/');
$tcAutoShow    = !empty($autoShowPatientTerms);
?>
<!-- ==============================================================
     MODAL: D.O.C CLINIC PATIENT TERMS & CONDITIONS & PRIVACY NOTICE
     ============================================================== -->
<div id="patientTermsModal" class="modal-backdrop" data-static-backdrop="true" style="display:<?= $tcAutoShow ? 'flex' : 'none' ?>; position:fixed; inset:0; width:100%; height:100%; background:rgba(15, 23, 42, 0.25); backdrop-filter:blur(4px); -webkit-backdrop-filter:blur(4px); z-index:2000; align-items:center; justify-content:center; padding:20px;">
    <div style="background:rgba(255, 255, 255, 0.78); backdrop-filter:blur(18px); -webkit-backdrop-filter:blur(18px); width:680px; max-width:96%; max-height:88vh; border-radius:16px; border:1px solid rgba(196, 181, 253, 0.75); box-shadow:0 25px 50px -12px rgba(30, 27, 75, 0.28); display:flex; flex-direction:column; overflow:hidden; animation:fadeIn 0.2s ease;">
        
        <!-- Modal Header with D.O.C Clinic Logo -->
        <div style="padding:18px 24px; background:rgba(109, 40, 217, 0.85); backdrop-filter:blur(10px); -webkit-backdrop-filter:blur(10px); color:#ffffff; display:flex; justify-content:space-between; align-items:center; gap:12px; border-bottom:1px solid rgba(255, 255, 255, 0.2);">
            <div style="display:flex; align-items:center; gap:12px;">
                <div style="width:44px; height:44px; min-width:44px; background:#c4b5fd; border:1.5px solid #a78bfa; border-radius:12px; padding:3px; overflow:hidden; display:flex; align-items:center; justify-content:center; flex-shrink:0;">
                    <img src="<?= htmlspecialchars($tcBaseUrl) ?>assets/images/doc_clinic_icon.png" alt="D.O.C Clinic Logo" width="38" height="38" style="width:38px; height:38px; max-width:38px; max-height:38px; object-fit:contain; border-radius:9px; display:block;">
                </div>
                <div>
                    <h3 style="margin:0; font-size:18px; font-weight:800; color:#ffffff; letter-spacing:-0.01em; text-shadow:0 1px 2px rgba(0,0,0,0.18);">
                        <?= htmlspecialchars($tcClinicName) ?> — Terms &amp; Conditions
                    </h3>
                    <p style="margin:3px 0 0; font-size:12px; font-weight:500; color:rgba(255,255,255,0.92);">
                        Patient Account Registration, Appointment Scheduling, Billing &amp; Data Privacy Policy
                    </p>
                </div>
            </div>
            <?php if (!$tcAutoShow): ?>
            <button type="button" onclick="closePatientTermsModal()" style="background:rgba(255,255,255,0.18); border:none; width:32px; height:32px; border-radius:8px; color:#ffffff; cursor:pointer; display:flex; align-items:center; justify-content:center; font-size:18px; font-weight:700;" title="Close">
                &times;
            </button>
            <?php endif; ?>
        </div>

        <!-- Scrollable Terms & Conditions Content (Transparent Glass Body with High-Visibility Text) -->
        <div style="padding:22px 24px; overflow-y:auto; font-size:13.5px; line-height:1.65; color:#0f172a; font-weight:500; display:flex; flex-direction:column; gap:16px;">
            
            <div style="background:rgba(245, 243, 255, 0.72); border:1px solid rgba(196, 181, 253, 0.8); border-radius:10px; padding:12px 16px; font-size:13px; color:#1e1b4b;">
                <strong>Welcome to <?= htmlspecialchars($tcClinicName) ?>!</strong> Please read these Terms &amp; Conditions carefully. By creating a Patient Account or signing in to the Patient Portal, you acknowledge and agree to abide by the clinic policies below.
            </div>

            <!-- Section 1 -->
            <div style="background:rgba(255, 255, 255, 0.55); border:1px solid rgba(226, 232, 240, 0.8); border-radius:10px; padding:12px 16px;">
                <h4 style="margin:0 0 6px; font-size:14px; font-weight:800; color:#1e1b4b;">
                    1. Patient Account Registration &amp; Accuracy of Information
                </h4>
                <ul style="margin:0; padding-left:20px; color:#0f172a;">
                    <li>You agree to provide true, accurate, and complete personal information (full name, date of birth, sex/gender, mobile number, email address, and residential address) and medical history (allergies and existing medical conditions).</li>
                    <li>Each patient account is assigned a unique Patient ID Code (<code>PT-YYYY-XXXX</code>). You are responsible for keeping your login credentials confidential.</li>
                    <li>Any changes to your health status, medications, or allergies must be disclosed to our clinic staff or updated prior to dental treatment.</li>
                </ul>
            </div>

            <!-- Section 2 -->
            <div style="background:rgba(255, 255, 255, 0.55); border:1px solid rgba(226, 232, 240, 0.8); border-radius:10px; padding:12px 16px;">
                <h4 style="margin:0 0 6px; font-size:14px; font-weight:800; color:#1e1b4b;">
                    2. Clinic Operating Hours, Clinicians &amp; Appointment Slot Policy
                </h4>
                <ul style="margin:0; padding-left:20px; color:#0f172a;">
                    <li><strong>Operating Schedule:</strong> The clinic operates from <strong>Tuesday to Sunday, 9:00 AM – 5:00 PM</strong>. The clinic is <strong>closed on Mondays</strong>.</li>
                    <li><strong>Attending Dental Specialists:</strong> Consultations and procedures are handled by our licensed specialists, <strong>Dra. Julie B. Surara (Orthodontist)</strong> and <strong>Dra. Jhela Elorde (Endodontist)</strong>.</li>
                    <li><strong>60-Minute Slot Duration &amp; Non-Duplication Rule:</strong> Each patient appointment slot is allocated <strong>60 minutes (1 hour) per patient</strong>. Once a preferred time slot (for example, <code>9:00 AM – 10:00 AM</code>) on a given date is reserved by a patient, that slot is locked in real time and cannot be double-booked by another patient.</li>
                    <li><strong>Appointment Approval:</strong> Online requests are initially recorded as <strong>Pending</strong> and become final once reviewed and marked <strong>Approved / Confirmed</strong> by Front Desk or Admin staff.</li>
                </ul>
            </div>

            <!-- Section 3 -->
            <div style="background:rgba(255, 255, 255, 0.55); border:1px solid rgba(226, 232, 240, 0.8); border-radius:10px; padding:12px 16px;">
                <h4 style="margin:0 0 6px; font-size:14px; font-weight:800; color:#1e1b4b;">
                    3. Check-In, Rescheduling, Cancellation &amp; No-Show Policy
                </h4>
                <ul style="margin:0; padding-left:20px; color:#0f172a;">
                    <li><strong>Clinic Arrival:</strong> Please arrive at the clinic at least <strong>10–15 minutes prior</strong> to your scheduled appointment time for Front Desk check-in.</li>
                    <li><strong>Cancellations &amp; Rescheduling:</strong> If you cannot attend your appointment, please cancel or request a reschedule through the Patient Portal at least <strong>24 hours in advance</strong> so the time slot may be opened for other patients.</li>
                    <li><strong>No-Show Policy:</strong> Patients who fail to arrive within their scheduled window without prior notice may have their appointment marked as <strong>No-Show</strong>. Repeated no-shows may affect priority online booking.</li>
                </ul>
            </div>

            <!-- Section 4 -->
            <div style="background:rgba(255, 255, 255, 0.55); border:1px solid rgba(226, 232, 240, 0.8); border-radius:10px; padding:12px 16px;">
                <h4 style="margin:0 0 6px; font-size:14px; font-weight:800; color:#1e1b4b;">
                    4. Dental Fees, Billing &amp; Official Payment Channels
                </h4>
                <ul style="margin:0; padding-left:20px; color:#0f172a;">
                    <li>All dental consultations and treatments rendered are recorded under an official clinic invoice (<code>BILL-YYYY-XXXX</code>) accessible in the <strong>My Invoices</strong> section of your Patient Portal.</li>
                    <li><strong>Accepted Payment Methods:</strong> Payments at the Cashier desk are accepted via <strong>Cash (Over-the-counter)</strong>, <strong>GCash (QR / Mobile Wallet)</strong>, and <strong>Bank Transfer (InstaPay / PESONet)</strong>. Credit Card and Debit Card terminals are not used.</li>
                    <li><strong>Unpaid Balance &amp; Late Payment Policy (7–14 Days):</strong> Invoices with unpaid balances that remain unsettled within <strong>7 to 14 days</strong> from the billing date will automatically increase by <strong>₱100.00 per day</strong> (Days 7–14).</li>
                    <li>An <strong>Official Receipt (<code>OR-YYYY-XXXX</code>)</strong> is issued for every verified full or partial payment recorded by the Cashier.</li>
                </ul>
            </div>

            <!-- Section 5 -->
            <div style="background:rgba(255, 255, 255, 0.55); border:1px solid rgba(226, 232, 240, 0.8); border-radius:10px; padding:12px 16px;">
                <h4 style="margin:0 0 6px; font-size:14px; font-weight:800; color:#1e1b4b;">
                    5. Data Privacy &amp; Confidentiality of Dental Records
                </h4>
                <ul style="margin:0; padding-left:20px; color:#0f172a;">
                    <li>In compliance with the <strong>Data Privacy Act of 2012 (Republic Act No. 10173)</strong>, your personal demographics, dental history, treatment plans, and billing records are stored securely and used solely for clinical care, appointment reminders, and billing administration.</li>
                    <li><strong>Role-Based Access Control:</strong> Detailed clinical diagnoses and examination charts are restricted to your attending Dentist and Clinic Administrator. Front Desk and Cashier personnel only have limited role-based access required for scheduling, check-in, and payment processing.</li>
                    <li>For questions regarding your account or records, you may reach us at <strong><?= htmlspecialchars($tcClinicEmail) ?></strong> or <strong><?= htmlspecialchars($tcClinicPhone) ?></strong>.</li>
                </ul>
            </div>
        </div>

        <!-- Modal Footer -->
        <div style="padding:14px 24px; background:rgba(248, 250, 252, 0.82); backdrop-filter:blur(10px); -webkit-backdrop-filter:blur(10px); border-top:1px solid rgba(226, 232, 240, 0.85); display:flex; justify-content:space-between; align-items:center; flex-wrap:wrap; gap:10px;">
            <span style="font-size:12px; font-weight:600; color:#1e293b;">
                By clicking <strong>I Agree &amp; Accept</strong>, you confirm that you have read and understood these Terms &amp; Conditions.
            </span>
            <div style="display:flex; align-items:center; gap:10px;">
                <?php if (!$tcAutoShow): ?>
                <button type="button" onclick="closePatientTermsModal()" class="btn btn-secondary btn-sm" style="padding:8px 14px; font-size:12.5px; font-weight:700;">
                    Close
                </button>
                <?php endif; ?>
                <button type="button" onclick="acceptPatientTermsModal()" class="btn btn-primary btn-sm" style="background:linear-gradient(135deg, #6d28d9 0%, #7c3aed 100%); color:#ffffff; border:none; padding:8px 18px; font-size:12.5px; font-weight:700; border-radius:8px; cursor:pointer; display:inline-flex; align-items:center; gap:6px;">
                    <span><?= $tcAutoShow ? 'I Agree & Continue to Portal' : 'I Agree & Accept Terms' ?></span>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
function openPatientTermsModal(defaultSection) {
    var modal = document.getElementById('patientTermsModal');
    if (modal) {
        modal.style.display = 'flex';
    }
}

function closePatientTermsModal() {
    var modal = document.getElementById('patientTermsModal');
    if (modal) {
        modal.style.display = 'none';
    }
}

function acceptPatientTermsModal() {
    var chk = document.querySelector('input[name="agree_terms"]');
    if (chk) {
        chk.checked = true;
    }
    closePatientTermsModal();
}
</script>

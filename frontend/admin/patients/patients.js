/**
 * Patient Management Script
 */
let currentPatientFilter = 'active';

document.addEventListener('DOMContentLoaded', function () {
    const initialFilter = document.body.getAttribute('data-initial-filter');
    if (initialFilter) {
        currentPatientFilter = initialFilter;
    }

    const searchInput = document.getElementById('patientSearchInput');
    if (searchInput) {
        searchInput.addEventListener('input', applyPatientFilters);
    }

    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('search') && searchInput) {
        searchInput.value = urlParams.get('search');
    }

    applyPatientFilters();

    if (urlParams.get('action') === 'new') {
        openAddPatientModal();
    }
});

/**
 * Check if a YYYY-MM-DD date string matches Today, This Week, This Month, or All
 */
function matchesPatientDatePreset(dateStr, preset) {
    if (!preset || preset === 'all') return true;
    if (!dateStr) return false;

    const now = new Date();
    const pad = n => String(n).padStart(2, '0');
    const todayStr = now.getFullYear() + '-' + pad(now.getMonth() + 1) + '-' + pad(now.getDate());

    if (preset === 'today') {
        return dateStr === todayStr;
    }
    if (preset === 'this_month') {
        return dateStr.slice(0, 7) === todayStr.slice(0, 7);
    }
    if (preset === 'this_week') {
        const day = now.getDay(); // 0 (Sun) - 6 (Sat)
        const diffToMon = (day === 0 ? -6 : 1 - day);
        const mon = new Date(now.getFullYear(), now.getMonth(), now.getDate() + diffToMon);
        const sun = new Date(mon.getFullYear(), mon.getMonth(), mon.getDate() + 6);
        const monStr = mon.getFullYear() + '-' + pad(mon.getMonth() + 1) + '-' + pad(mon.getDate());
        const sunStr = sun.getFullYear() + '-' + pad(sun.getMonth() + 1) + '-' + pad(sun.getDate());
        return dateStr >= monStr && dateStr <= sunStr;
    }
    return true;
}

/**
 * Filter patient rows by active pill + date preset + search query
 */
function applyPatientFilters() {
    const searchInput = document.getElementById('patientSearchInput');
    const dateFilter = document.getElementById('patientDateFilter');
    const query = (searchInput ? searchInput.value : '').toLowerCase().trim();
    const datePreset = dateFilter ? dateFilter.value : 'all';
    const rows = document.querySelectorAll('#patientsTable tbody tr.patient-row');

    rows.forEach(row => {
        const isArchived = row.getAttribute('data-archived') === '1';
        const hasAlert = row.getAttribute('data-alert') === '1';
        const hasPortal = row.getAttribute('data-portal') === '1';
        const createdDate = row.getAttribute('data-created') || '';
        const text = row.textContent.toLowerCase();

        let matchesPill = false;
        if (currentPatientFilter === 'active') {
            matchesPill = !isArchived;
        } else if (currentPatientFilter === 'alerts') {
            matchesPill = !isArchived && hasAlert;
        } else if (currentPatientFilter === 'portal') {
            matchesPill = !isArchived && hasPortal;
        } else if (currentPatientFilter === 'archived') {
            matchesPill = isArchived;
        }

        const matchesDate = matchesPatientDatePreset(createdDate, datePreset);
        const matchesSearch = !query || text.includes(query);
        row.style.display = (matchesPill && matchesDate && matchesSearch) ? '' : 'none';
    });
}

/**
 * Handle filter pill click
 */
function setPatientFilter(btn) {
    const pills = document.querySelectorAll('#patientFilterPills .patient-pill');
    pills.forEach(p => p.classList.remove('active'));
    btn.classList.add('active');

    currentPatientFilter = btn.getAttribute('data-filter') || 'active';
    applyPatientFilters();
}

/**
 * Open Add Patient Modal and reset form
 */
function openAddPatientModal() {
    const form = document.getElementById('addPatientForm');
    if (form) {
        form.reset();
    }
    openModal('addPatientModal');
}

/**
 * Open Patient Profile Modal
 */
function openViewProfileModal(patient, medHistory) {
    document.getElementById('view_patient_name').textContent = (patient.first_name || '') + ' ' + (patient.last_name || '');
    document.getElementById('view_patient_code').textContent = patient.patient_code || '';
    document.getElementById('view_gender').textContent = patient.gender || 'N/A';
    document.getElementById('view_dob').textContent = patient.date_of_birth || 'N/A';
    document.getElementById('view_contact').textContent = patient.contact_number || 'N/A';
    document.getElementById('view_email').textContent = patient.email || 'None';
    document.getElementById('view_address').textContent = patient.address || 'N/A';
    document.getElementById('view_emergency_name').textContent = patient.emergency_contact_name || 'N/A';
    document.getElementById('view_emergency_contact').textContent = patient.emergency_contact_number || 'N/A';

    // Medical history
    const rawAllergies = (medHistory && medHistory.allergies) ? medHistory.allergies.trim() : '';
    const hasRealAllergy = rawAllergies !== '' && !['none', 'none reported', 'n/a', 'nil'].includes(rawAllergies.toLowerCase());

    const allergyEl = document.getElementById('view_allergies');
    allergyEl.textContent = rawAllergies || 'None recorded';
    if (hasRealAllergy) {
        allergyEl.className = 'allergy-alert-pill';
    } else {
        allergyEl.className = '';
    }

    document.getElementById('view_blood_type').textContent = (medHistory && medHistory.blood_type) ? medHistory.blood_type : 'Not recorded';
    document.getElementById('view_conditions').textContent = (medHistory && medHistory.existing_conditions) ? medHistory.existing_conditions : 'None';
    document.getElementById('view_medications').textContent = (medHistory && medHistory.current_medications) ? medHistory.current_medications : 'None';
    document.getElementById('view_surgeries').textContent = (medHistory && medHistory.past_surgeries) ? medHistory.past_surgeries : 'None';
    document.getElementById('view_notes').textContent = (medHistory && medHistory.notes) ? medHistory.notes : 'None';

    // Connected clinic records summary
    const apptCountEl = document.getElementById('view_appt_count');
    if (apptCountEl) apptCountEl.textContent = (patient.appointment_count || 0) + ' visits';

    const recCountEl = document.getElementById('view_record_count');
    if (recCountEl) recCountEl.textContent = (patient.record_count || 0) + ' records';

    const portalEl = document.getElementById('view_portal_account');
    if (portalEl) {
        portalEl.textContent = patient.portal_username ? ('Linked (@' + patient.portal_username + ')') : 'Walk-in (Not linked)';
    }

    const balEl = document.getElementById('view_balance_due');
    if (balEl) {
        const bal = parseFloat(patient.balance_due || 0);
        balEl.textContent = bal > 0 ? ('PHP ' + bal.toFixed(2) + ' Due') : 'PHP 0.00 (Settled)';
    }

    // Update Dental Records & Book Appointment links
    const recLink = document.getElementById('view_dental_records_link');
    if (recLink && patient.patient_code) {
        recLink.href = '../dental_records/dental_records.php?search=' + encodeURIComponent(patient.patient_code);
    }

    const bookLink = document.getElementById('view_book_appt_link');
    if (bookLink && patient.id) {
        bookLink.href = '../appointments/appointments.php?action=new&patient_id=' + encodeURIComponent(patient.id);
    }

    openModal('viewProfileModal');
}

/**
 * Open Edit Patient Modal
 */
function openEditPatientModal(patient, medHistory) {
    document.getElementById('edit_patient_id').value = patient.id;
    document.getElementById('edit_first_name').value = patient.first_name || '';
    document.getElementById('edit_last_name').value = patient.last_name || '';
    document.getElementById('edit_date_of_birth').value = patient.date_of_birth || '';
    document.getElementById('edit_gender').value = patient.gender || 'Male';
    document.getElementById('edit_contact_number').value = patient.contact_number || '';
    document.getElementById('edit_email').value = patient.email || '';
    document.getElementById('edit_address').value = patient.address || '';
    document.getElementById('edit_emergency_name').value = patient.emergency_contact_name || '';
    document.getElementById('edit_emergency_contact').value = patient.emergency_contact_number || '';

    document.getElementById('edit_blood_type').value = medHistory ? (medHistory.blood_type || '') : '';
    document.getElementById('edit_allergies').value = medHistory ? (medHistory.allergies || '') : '';
    document.getElementById('edit_existing_conditions').value = medHistory ? (medHistory.existing_conditions || '') : '';
    document.getElementById('edit_current_medications').value = medHistory ? (medHistory.current_medications || '') : '';
    document.getElementById('edit_past_surgeries').value = medHistory ? (medHistory.past_surgeries || '') : '';
    document.getElementById('edit_medical_notes').value = medHistory ? (medHistory.notes || '') : '';

    openModal('editPatientModal');
}

/**
 * Open Delete Patient Modal
 */
function openDeletePatientModal(patientId, fullName, patientCode) {
    document.getElementById('delete_patient_id').value = patientId;
    document.getElementById('delete_patient_name_display').textContent = fullName;
    document.getElementById('delete_patient_code_display').textContent = patientCode;
    openModal('deletePatientModal');
}

/**
 * Trigger print dialog
 */
function printPatientProfile() {
    window.print();
}

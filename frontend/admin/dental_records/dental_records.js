/**
 * Dental Records Module Script
 */
let currentRecordTab = 'all';

document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('recordSearchInput');
    const dentistFilter = document.getElementById('recordDentistFilter');

    if (searchInput) searchInput.addEventListener('input', applyRecordFilters);
    if (dentistFilter) dentistFilter.addEventListener('change', applyRecordFilters);

    // Auto-select Patient and Dentist when Linked Appointment is selected in Add Modal
    const addApptSelect = document.getElementById('add_appointment_id');
    if (addApptSelect) {
        addApptSelect.addEventListener('change', function () {
            const opt = this.options[this.selectedIndex];
            if (opt && opt.value) {
                const ptId = opt.getAttribute('data-patient-id');
                const docId = opt.getAttribute('data-dentist-id');
                const ptSel = document.getElementById('add_patient_id');
                const docSel = document.getElementById('add_dentist_id');
                if (ptId && ptSel) ptSel.value = ptId;
                if (docId && docSel) docSel.value = docId;
            }
        });
    }

    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('search') && searchInput) {
        searchInput.value = urlParams.get('search');
    }
    if (urlParams.get('dentist_id') && dentistFilter && urlParams.get('action') !== 'new') {
        dentistFilter.value = urlParams.get('dentist_id');
    }
    if (urlParams.get('tab')) {
        currentRecordTab = urlParams.get('tab');
        const pills = document.querySelectorAll('#recordFilterPills .record-pill');
        pills.forEach(p => p.classList.toggle('active', p.getAttribute('data-tab') === currentRecordTab));
    }
    applyRecordFilters();

    if (urlParams.get('action') === 'new') {
        openAddRecordModal(
            urlParams.get('patient_id'),
            urlParams.get('dentist_id'),
            urlParams.get('appointment_id')
        );
    }
});

/**
 * Filter record rows by active tab pill, dentist select, and search query
 */
function applyRecordFilters() {
    const searchInput = document.getElementById('recordSearchInput');
    const dentistFilter = document.getElementById('recordDentistFilter');

    const query = (searchInput ? searchInput.value : '').toLowerCase().trim();
    const dentistId = dentistFilter ? dentistFilter.value : '';
    const rows = document.querySelectorAll('#recordsTable tbody tr.record-row');

    rows.forEach(row => {
        const rowDentist = row.getAttribute('data-dentist-id') || '';
        const isThisMonth = row.getAttribute('data-this-month') === '1';
        const isFollowup = row.getAttribute('data-followup') === '1';
        const hasRx = row.getAttribute('data-rx') === '1';
        const isArchived = row.getAttribute('data-archived') === '1';
        const text = row.textContent.toLowerCase();

        let matchesTab = true;
        if (currentRecordTab === 'archived') {
            matchesTab = isArchived;
        } else {
            if (isArchived) {
                matchesTab = false;
            } else if (currentRecordTab === 'followup') {
                matchesTab = isFollowup;
            } else if (currentRecordTab === 'with_rx') {
                matchesTab = hasRx;
            } else if (currentRecordTab === 'this_month') {
                matchesTab = isThisMonth;
            }
        }

        const matchesDentist = !dentistId || rowDentist === dentistId;
        const matchesSearch = !query || text.includes(query);

        row.style.display = (matchesTab && matchesDentist && matchesSearch) ? '' : 'none';
    });
}

/**
 * Handle tab filter pill click
 */
function setRecordTabFilter(btn) {
    const pills = document.querySelectorAll('#recordFilterPills .record-pill');
    pills.forEach(p => p.classList.remove('active'));
    btn.classList.add('active');

    currentRecordTab = btn.getAttribute('data-tab') || 'all';
    applyRecordFilters();
}

/**
 * Open Add Record Modal
 */
function openAddRecordModal(preselectedPatientId, preselectedDentistId, preselectedAppointmentId) {
    const form = document.getElementById('addRecordForm');
    if (form && !preselectedPatientId && !preselectedDentistId && !preselectedAppointmentId) {
        form.reset();
    }
    if (preselectedPatientId) {
        const ptSel = document.getElementById('add_patient_id');
        if (ptSel) ptSel.value = preselectedPatientId;
    }
    if (preselectedDentistId) {
        const docSel = document.getElementById('add_dentist_id');
        if (docSel) docSel.value = preselectedDentistId;
    }
    if (preselectedAppointmentId) {
        const apptSel = document.getElementById('add_appointment_id');
        if (apptSel) apptSel.value = preselectedAppointmentId;
    }
    openModal('addRecordModal');
}

/**
 * Open Edit Record Modal
 */
function openEditRecordModal(rec) {
    document.getElementById('edit_record_id').value = rec.id;
    document.getElementById('edit_patient_id').value = rec.patient_id || '';
    document.getElementById('edit_dentist_id').value = rec.dentist_id || '';
    document.getElementById('edit_appointment_id').value = rec.appointment_id || '';
    document.getElementById('edit_examination_date').value = rec.examination_date || '';
    document.getElementById('edit_tooth_numbers').value = rec.tooth_numbers || '';
    document.getElementById('edit_cost').value = rec.cost !== undefined ? parseFloat(rec.cost).toFixed(2) : '0.00';
    document.getElementById('edit_chief_complaint').value = rec.chief_complaint || '';
    document.getElementById('edit_diagnosis').value = rec.diagnosis || '';
    document.getElementById('edit_treatment_rendered').value = rec.treatment_rendered || '';
    document.getElementById('edit_prescriptions').value = rec.prescriptions || '';
    document.getElementById('edit_follow_up_date').value = rec.follow_up_date || '';
    document.getElementById('edit_notes').value = rec.notes || '';

    openModal('editRecordModal');
}

/**
 * Open Record Detail Modal
 */
function openRecordDetailModal(rec) {
    document.getElementById('modal_rec_code').textContent = rec.record_code || '';
    document.getElementById('modal_rec_patient').textContent = (rec.patient_name || '') + ' (' + (rec.patient_code || '') + ')';
    document.getElementById('modal_rec_dentist').textContent = rec.dentist_name || '';
    document.getElementById('modal_rec_date').textContent = rec.examination_date || '--';
    document.getElementById('modal_rec_followup').textContent = rec.follow_up_date || 'No follow-up scheduled';
    document.getElementById('modal_rec_complaint').textContent = rec.chief_complaint || '--';
    document.getElementById('modal_rec_diagnosis').textContent = rec.diagnosis || '--';
    document.getElementById('modal_rec_treatment').textContent = rec.treatment_rendered || '--';
    document.getElementById('modal_rec_rx').textContent = rec.prescriptions || 'None prescribed';
    document.getElementById('modal_rec_teeth').textContent = rec.tooth_numbers || 'General oral exam';
    const costStr = 'PHP ' + parseFloat(rec.cost || 0).toFixed(2);
    if (rec.bill_number) {
        document.getElementById('modal_rec_cost').textContent = costStr + ' (' + (rec.bill_status || 'Unpaid') + ' • ' + rec.bill_number + ')';
    } else {
        document.getElementById('modal_rec_cost').textContent = costStr;
    }
    document.getElementById('modal_rec_notes').textContent = rec.notes || 'None';

    const bookFollowupBtn = document.getElementById('modal_rec_book_followup');
    if (bookFollowupBtn && rec.patient_id) {
        bookFollowupBtn.href = '../appointments/appointments.php?action=new&patient_id=' + encodeURIComponent(rec.patient_id);
    }

    openModal('viewRecordModal');
}

/**
 * Open Delete Record Modal
 */
function openDeleteRecordModal(recId, recCode, patientName) {
    document.getElementById('delete_record_id').value = recId;
    document.getElementById('delete_rec_code_display').textContent = recCode;
    document.getElementById('delete_rec_patient_display').textContent = patientName;
    openModal('deleteRecordModal');
}

/**
 * Print Record Summary
 */
function printRecordSummary() {
    window.print();
}

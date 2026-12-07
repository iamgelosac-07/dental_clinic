/**
 * Appointments Module Script
 */
let currentApptTab = 'all';

document.addEventListener('DOMContentLoaded', function () {
    // View Switcher (List vs Week Calendar)
    const tableViewBtn = document.getElementById('tableViewBtn');
    const calViewBtn = document.getElementById('calViewBtn');
    const tableContainer = document.getElementById('tableViewContainer');
    const calContainer = document.getElementById('calendarViewContainer');

    if (tableViewBtn && calViewBtn && tableContainer && calContainer) {
        tableViewBtn.addEventListener('click', function () {
            tableViewBtn.classList.add('active');
            calViewBtn.classList.remove('active');
            tableContainer.classList.remove('hidden');
            calContainer.classList.remove('active');
        });

        calViewBtn.addEventListener('click', function () {
            calViewBtn.classList.add('active');
            tableViewBtn.classList.remove('active');
            calContainer.classList.add('active');
            tableContainer.classList.add('hidden');
        });
    }

    // Auto calculate end time (+30m) in booking modal
    const startTimeInput = document.getElementById('book_start_time');
    const endTimeInput = document.getElementById('book_end_time');
    if (startTimeInput && endTimeInput) {
        startTimeInput.addEventListener('change', function () {
            if (this.value) {
                const parts = this.value.split(':');
                let h = parseInt(parts[0], 10);
                let m = parseInt(parts[1], 10) + 30;
                if (m >= 60) {
                    h += Math.floor(m / 60);
                    m = m % 60;
                }
                endTimeInput.value = String(h).padStart(2, '0') + ':' + String(m).padStart(2, '0');
            }
        });
    }

    // Combined Filters (Tab Pill + Dentist + Search)
    const searchInput = document.getElementById('appointmentSearchInput');
    const dentistFilter = document.getElementById('dentistFilterSelect');

    if (searchInput) searchInput.addEventListener('input', applyApptFilters);
    if (dentistFilter) dentistFilter.addEventListener('change', applyApptFilters);

    // Auto apply URL filters or open book modal if action=new
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('search') && searchInput) {
        searchInput.value = urlParams.get('search');
    }
    if (urlParams.get('dentist_id') && dentistFilter && urlParams.get('action') !== 'new') {
        dentistFilter.value = urlParams.get('dentist_id');
    }
    if (urlParams.get('tab')) {
        const targetPill = document.querySelector('#apptFilterPills .appt-pill[data-tab="' + urlParams.get('tab') + '"]');
        if (targetPill) {
            setApptTabFilter(targetPill);
        }
    }
    applyApptFilters();

    if (urlParams.get('action') === 'new') {
        openBookAppointmentModal(urlParams.get('patient_id'), urlParams.get('dentist_id'));
    }
});

/**
 * Filter appointment rows by active tab pill, dentist select, and search query
 */
function applyApptFilters() {
    const todayDate = document.body.getAttribute('data-today-date') || '';
    const searchInput = document.getElementById('appointmentSearchInput');
    const dentistFilter = document.getElementById('dentistFilterSelect');

    const query = (searchInput ? searchInput.value : '').toLowerCase().trim();
    const dentistId = dentistFilter ? dentistFilter.value : '';
    const rows = document.querySelectorAll('#appointmentsTable tbody tr.appt-row');

    rows.forEach(row => {
        const status = row.getAttribute('data-status') || '';
        const date = row.getAttribute('data-date') || '';
        const rowDentist = row.getAttribute('data-dentist-id') || '';
        const text = row.textContent.toLowerCase();

        let matchesTab = true;
        if (currentApptTab === 'today') {
            matchesTab = (date === todayDate) && !['Cancelled', 'Rejected'].includes(status);
        } else if (currentApptTab === 'pending') {
            matchesTab = (status === 'Pending');
        } else if (currentApptTab === 'upcoming') {
            matchesTab = ['Confirmed', 'Approved', 'Rescheduled', 'Checked-in'].includes(status) && (date >= todayDate);
        } else if (currentApptTab === 'completed') {
            matchesTab = (status === 'Completed');
        } else if (currentApptTab === 'cancelled') {
            matchesTab = ['Cancelled', 'Rejected', 'No-Show'].includes(status);
        }

        const matchesDentist = !dentistId || rowDentist === dentistId;
        const matchesSearch = !query || text.includes(query);

        row.style.display = (matchesTab && matchesDentist && matchesSearch) ? '' : 'none';
    });
}

/**
 * Handle tab filter pill click
 */
function setApptTabFilter(btn) {
    const pills = document.querySelectorAll('#apptFilterPills .appt-pill');
    pills.forEach(p => p.classList.remove('active'));
    btn.classList.add('active');

    currentApptTab = btn.getAttribute('data-tab') || 'all';
    applyApptFilters();
}

/**
 * Open Book Appointment Modal
 */
function openBookAppointmentModal(preselectedPatientId, preselectedDentistId) {
    const form = document.getElementById('bookAppointmentForm');
    if (form && !preselectedPatientId && !preselectedDentistId) {
        form.reset();
    }
    if (preselectedPatientId) {
        const patientSelect = document.getElementById('book_patient_id');
        if (patientSelect) {
            patientSelect.value = preselectedPatientId;
        }
    }
    if (preselectedDentistId) {
        const dentistSelect = document.getElementById('book_dentist_id');
        if (dentistSelect) {
            dentistSelect.value = preselectedDentistId;
        }
    }
    openModal('bookAppointmentModal');
}

/**
 * Open Reschedule Modal
 */
function openRescheduleModal(appt) {
    document.getElementById('reschedule_appt_id').value = appt.id;
    document.getElementById('reschedule_code_display').textContent = appt.appointment_code || '';
    document.getElementById('reschedule_date').value = appt.appointment_date || '';
    document.getElementById('reschedule_start_time').value = (appt.start_time || '').substring(0, 5);
    document.getElementById('reschedule_end_time').value = (appt.end_time || '').substring(0, 5);
    openModal('rescheduleAppointmentModal');
}

/**
 * Open Cancel Modal
 */
function openCancelModal(apptId, apptCode) {
    document.getElementById('cancel_appt_id').value = apptId;
    document.getElementById('cancel_code_display').textContent = apptCode;
    document.getElementById('cancellation_reason').value = '';
    openModal('cancelAppointmentModal');
}

/**
 * Open Status Update Modal
 */
function openStatusModal(apptId, currentStatus, apptCode) {
    document.getElementById('status_appt_id').value = apptId;
    document.getElementById('status_code_display').textContent = apptCode;
    document.getElementById('update_status_select').value = currentStatus;
    openModal('statusAppointmentModal');
}

/**
 * Open Delete Appointment Modal
 */
function openDeleteApptModal(apptId, apptCode, patientName) {
    document.getElementById('delete_appt_id').value = apptId;
    document.getElementById('delete_appt_code_display').textContent = apptCode;
    document.getElementById('delete_appt_patient_display').textContent = patientName;
    openModal('deleteAppointmentModal');
}

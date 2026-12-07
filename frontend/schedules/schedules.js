/**
 * Dentist Schedules Module Script
 */
document.addEventListener('DOMContentLoaded', function () {
    // Search / filter by dentist
    const dentistFilter = document.getElementById('scheduleDentistFilter');
    function filterScheduleCards(val) {
        const cards = document.querySelectorAll('.dentist-schedule-card');
        cards.forEach(card => {
            const dentistId = card.getAttribute('data-dentist-id');
            card.style.display = (!val || dentistId === val) ? '' : 'none';
        });
    }

    if (dentistFilter) {
        dentistFilter.addEventListener('change', function () {
            filterScheduleCards(this.value);
        });

        const urlParams = new URLSearchParams(window.location.search);
        if (urlParams.get('dentist_id')) {
            dentistFilter.value = urlParams.get('dentist_id');
            filterScheduleCards(dentistFilter.value);
        }
    }
});

/**
 * Open Edit Schedule Modal
 */
function openEditScheduleModal(sched) {
    document.getElementById('edit_sched_id').value = sched.id;
    document.getElementById('edit_sched_dentist_id').value = sched.dentist_id;
    document.getElementById('edit_sched_day').value = sched.day_of_week;
    document.getElementById('edit_sched_start').value = sched.start_time.substring(0, 5);
    document.getElementById('edit_sched_end').value = sched.end_time.substring(0, 5);
    document.getElementById('edit_sched_duration').value = sched.slot_duration_minutes;
    document.getElementById('edit_sched_break_start').value = sched.break_start ? sched.break_start.substring(0, 5) : '12:00';
    document.getElementById('edit_sched_break_end').value = sched.break_end ? sched.break_end.substring(0, 5) : '13:00';
    document.getElementById('edit_sched_active').value = sched.is_active;

    openModal('editScheduleModal');
}

/**
 * Validate Schedule Form Timings
 */
function validateScheduleForm(form) {
    const start = form.querySelector('[name="start_time"]').value;
    const end = form.querySelector('[name="end_time"]').value;
    if (start >= end) {
        alert('Clinic opening time must be before closing time.');
        return false;
    }
    return true;
}

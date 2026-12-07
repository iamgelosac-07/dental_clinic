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
            applyApptFilters();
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

    // Combined Filters (Status Filter + Dentist + Search)
    const searchInput = document.getElementById('appointmentSearchInput');
    const tabFilter = document.getElementById('apptTabFilterSelect');
    const dateFilter = document.getElementById('apptDateFilterSelect');
    const dentistFilter = document.getElementById('dentistFilterSelect');

    if (searchInput) searchInput.addEventListener('input', applyApptFilters);
    if (tabFilter) tabFilter.addEventListener('change', applyApptFilters);
    if (dateFilter) dateFilter.addEventListener('change', applyApptFilters);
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
        currentApptTab = urlParams.get('tab');
        if (tabFilter) {
            tabFilter.value = currentApptTab;
        }
    }
    applyApptFilters();

    if (urlParams.get('action') === 'new') {
        openBookAppointmentModal(urlParams.get('patient_id'), urlParams.get('dentist_id'));
    }
});

/**
 * Check if YYYY-MM-DD appointment date matches Today, This Week, This Month, or All
 */
function matchesApptDatePreset(dateStr, preset, todayStr) {
    if (!preset || preset === 'all') return true;
    if (!dateStr) return false;
    if (preset === 'today') return dateStr === todayStr;
    if (preset === 'this_month') return dateStr.slice(0, 7) === todayStr.slice(0, 7);
    if (preset === 'this_week') {
        const parts = todayStr.split('-').map(Number);
        const base = new Date(parts[0], parts[1] - 1, parts[2]);
        const day = base.getDay();
        const diffToMon = (day === 0 ? -6 : 1 - day);
        const mon = new Date(base.getFullYear(), base.getMonth(), base.getDate() + diffToMon);
        const sun = new Date(mon.getFullYear(), mon.getMonth(), mon.getDate() + 6);
        const pad = n => String(n).padStart(2, '0');
        const monStr = mon.getFullYear() + '-' + pad(mon.getMonth() + 1) + '-' + pad(mon.getDate());
        const sunStr = sun.getFullYear() + '-' + pad(sun.getMonth() + 1) + '-' + pad(sun.getDate());
        return dateStr >= monStr && dateStr <= sunStr;
    }
    return true;
}

/**
 * Filter appointment rows by status select, date preset, dentist select, and search query
 */
function applyApptFilters() {
    const todayDate = document.body.getAttribute('data-today-date') || '';
    const searchInput = document.getElementById('appointmentSearchInput');
    const tabFilter = document.getElementById('apptTabFilterSelect');
    const dateFilter = document.getElementById('apptDateFilterSelect');
    const dentistFilter = document.getElementById('dentistFilterSelect');

    if (tabFilter) {
        currentApptTab = tabFilter.value || 'all';
    }

    const query = (searchInput ? searchInput.value : '').toLowerCase().trim();
    const datePreset = dateFilter ? dateFilter.value : 'all';
    const dentistId = dentistFilter ? dentistFilter.value : '';
    const rows = document.querySelectorAll('#appointmentsTable tbody tr.appt-row');
    let visibleCount = 0;

    rows.forEach(row => {
        const status = row.getAttribute('data-status') || '';
        const date = row.getAttribute('data-date') || '';
        const rowDentist = row.getAttribute('data-dentist-id') || '';
        const isArchived = row.getAttribute('data-archived') === '1';
        const text = row.textContent.toLowerCase();

        let matchesTab = true;
        if (currentApptTab === 'archived') {
            matchesTab = isArchived;
        } else {
            if (isArchived) {
                matchesTab = false;
            } else if (currentApptTab === 'today') {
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
        }

        const matchesDate = (currentApptTab === 'archived') ? true : matchesApptDatePreset(date, datePreset, todayDate);
        const matchesDentist = !dentistId || rowDentist === dentistId;
        const matchesSearch = !query || text.includes(query);

        if (matchesTab && matchesDate && matchesDentist && matchesSearch) {
            row.style.display = '';
            visibleCount++;
        } else {
            row.style.display = 'none';
        }
    });

    const emptyRow = document.getElementById('apptsFilterEmptyRow');
    if (emptyRow) {
        emptyRow.style.display = (rows.length > 0 && visibleCount === 0) ? '' : 'none';
    }

    renderFilteredCalendar(todayDate, datePreset, dentistId, query);
}

/**
 * Escape HTML special characters for safe rendering in calendar chips
 */
function escapeApptHtml(str) {
    return String(str || '')
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

/**
 * Format YYYY-MM-DD from Date object
 */
function formatApptDateYMD(d) {
    const pad = n => String(n).padStart(2, '0');
    return d.getFullYear() + '-' + pad(d.getMonth() + 1) + '-' + pad(d.getDate());
}

/**
 * Parse YYYY-MM-DD safely into local Date
 */
function parseApptYMD(dateStr) {
    const parts = (dateStr || '').split('-').map(Number);
    if (parts.length !== 3 || parts.some(isNaN)) return new Date();
    return new Date(parts[0], parts[1] - 1, parts[2]);
}

/**
 * Render filtered appointments inside the Calendar View
 */
function renderFilteredCalendar(todayDate, datePreset, dentistId, query) {
    const grid = document.getElementById('calendarGrid');
    const rangeLabel = document.getElementById('calendarRangeLabel');
    if (!grid || !Array.isArray(window.APPT_CALENDAR_DATA)) return;

    const filteredByDate = {};
    window.APPT_CALENDAR_DATA.forEach(appt => {
        const status = appt.status || '';
        const date = appt.appointment_date || '';
        const rowDentist = String(appt.dentist_id || '');
        const isArchived = String(appt.is_archived || '0') === '1';

        let matchesTab = true;
        if (currentApptTab === 'archived') {
            matchesTab = isArchived;
        } else {
            if (isArchived) {
                matchesTab = false;
            } else if (currentApptTab === 'today') {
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
        }

        const matchesDate = matchesApptDatePreset(date, datePreset, todayDate);
        const matchesDentist = !dentistId || rowDentist === String(dentistId);
        const searchBlob = [
            appt.patient_name,
            appt.appointment_code,
            appt.dentist_name,
            appt.service_type,
            appt.status,
            appt.appointment_date,
            appt.start_time_label
        ].join(' ').toLowerCase();
        const matchesSearch = !query || searchBlob.includes(query);

        if (matchesTab && matchesDate && matchesDentist && matchesSearch) {
            if (!filteredByDate[date]) filteredByDate[date] = [];
            filteredByDate[date].push(appt);
        }
    });

    const todayObj = parseApptYMD(todayDate);
    const refStr = (datePreset === 'all' && window.APPT_CAL_REF_DATE) ? window.APPT_CAL_REF_DATE : todayDate;
    const refObj = parseApptYMD(refStr);

    let startDay, totalDays, activeMonth = null;

    if (datePreset === 'this_month') {
        activeMonth = todayObj.getMonth();
        const firstOfMonth = new Date(todayObj.getFullYear(), activeMonth, 1);
        const lastOfMonth = new Date(todayObj.getFullYear(), activeMonth + 1, 0);
        const firstDow = firstOfMonth.getDay();
        const diffStart = firstDow === 0 ? -6 : 1 - firstDow;
        startDay = new Date(firstOfMonth.getFullYear(), firstOfMonth.getMonth(), firstOfMonth.getDate() + diffStart);

        const lastDow = lastOfMonth.getDay();
        const diffEnd = lastDow === 0 ? 0 : 7 - lastDow;
        const endDay = new Date(lastOfMonth.getFullYear(), lastOfMonth.getMonth(), lastOfMonth.getDate() + diffEnd);
        totalDays = Math.round((endDay - startDay) / 86400000) + 1;

        if (rangeLabel) {
            rangeLabel.textContent = todayObj.toLocaleDateString('en-US', { month: 'long', year: 'numeric' });
        }
    } else {
        const dow = refObj.getDay();
        const diffToMon = dow === 0 ? -6 : 1 - dow;
        startDay = new Date(refObj.getFullYear(), refObj.getMonth(), refObj.getDate() + diffToMon);
        totalDays = 7;

        if (rangeLabel) {
            if (datePreset === 'today') {
                rangeLabel.textContent = 'Today • ' + todayObj.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
            } else {
                const endWeek = new Date(startDay.getFullYear(), startDay.getMonth(), startDay.getDate() + 6);
                const fmt = d => d.toLocaleDateString('en-US', { month: 'short', day: 'numeric', year: 'numeric' });
                rangeLabel.textContent = fmt(startDay) + ' – ' + fmt(endWeek);
            }
        }
    }

    const dayNames = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
    let html = '';

    for (let i = 0; i < totalDays; i++) {
        const d = new Date(startDay.getFullYear(), startDay.getMonth(), startDay.getDate() + i);
        const ymd = formatApptDateYMD(d);
        const isToday = (ymd === todayDate);
        const isClosed = (d.getDay() === 1); // Monday
        const isOutsideMonth = (activeMonth !== null && d.getMonth() !== activeMonth);
        const dayAppts = filteredByDate[ymd] || [];

        const cellClasses = [
            'calendar-day-cell',
            isToday ? 'today' : '',
            isClosed ? 'closed-day' : '',
            isOutsideMonth ? 'outside-month' : ''
        ].filter(Boolean).join(' ');

        const dayLabel = dayNames[d.getDay()];
        const dayNum = d.toLocaleDateString('en-US', { month: 'short', day: 'numeric' });

        html += '<div class="' + cellClasses + '" data-date="' + ymd + '">';
        html += '<div class="calendar-day-header">';
        html += '<span class="cal-day-name">' + dayLabel + '</span>';
        html += '<span class="cal-day-num">' + dayNum + '</span>';
        html += '</div>';
        html += '<div class="calendar-day-list">';

        if (isClosed && dayAppts.length === 0) {
            html += '<span class="cal-no-visits" style="color:#ef4444; font-weight:600;">Clinic Closed</span>';
        } else if (dayAppts.length === 0) {
            html += '<span class="cal-no-visits">No visits</span>';
        } else {
            dayAppts.forEach(item => {
                const title = escapeApptHtml(item.appointment_code + ' • ' + item.patient_name + ' (' + item.service_type + ')');
                const jsStatus = escapeApptHtml(item.status).replace(/\\/g, '\\\\').replace(/'/g, "\\'");
                const jsCode = escapeApptHtml(item.appointment_code).replace(/\\/g, '\\\\').replace(/'/g, "\\'");
                html += '<button type="button" class="calendar-appt-chip ' + escapeApptHtml(item.chip_class) + '" title="' + title + '" onclick="openStatusModal(' + Number(item.id) + ', \'' + jsStatus + '\', \'' + jsCode + '\')">';
                html += '<span class="chip-time">' + escapeApptHtml(item.start_time_label) + '</span>';
                html += '<span class="chip-patient">' + escapeApptHtml(item.patient_name) + '</span>';
                html += '</button>';
            });
        }

        html += '</div></div>';
    }

    grid.innerHTML = html;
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

/**
 * Print Appointment Schedule
 */
function printAppointmentSchedule() {
    window.print();
}

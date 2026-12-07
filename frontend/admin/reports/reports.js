/**
 * Reports Module Script
 */
document.addEventListener('DOMContentLoaded', function () {
    const filterForm  = document.getElementById('reportFilterForm');
    const fromInput   = document.getElementById('reportDateFrom');
    const toInput     = document.getElementById('reportDateTo');
    const searchInput = document.getElementById('reportSearchInput');

    function formatLocalDate(d) {
        const y = d.getFullYear();
        const m = String(d.getMonth() + 1).padStart(2, '0');
        const day = String(d.getDate()).padStart(2, '0');
        return y + '-' + m + '-' + day;
    }

    function applyDatePreset(startDate, endDate) {
        if (!fromInput || !toInput) return;
        fromInput.value = formatLocalDate(startDate);
        toInput.value   = formatLocalDate(endDate);
        if (filterForm) {
            filterForm.submit();
        }
    }

    const presetToday = document.getElementById('presetToday');
    const presetWeek  = document.getElementById('presetWeek');
    const presetMonth = document.getElementById('presetMonth');
    const presetYear  = document.getElementById('presetYear');

    if (presetToday) {
        presetToday.addEventListener('click', function () {
            const today = new Date();
            applyDatePreset(today, today);
        });
    }

    if (presetWeek) {
        presetWeek.addEventListener('click', function () {
            const now  = new Date();
            const day  = now.getDay();
            const diff = now.getDate() - day + (day === 0 ? -6 : 1);
            const mon  = new Date(now.getFullYear(), now.getMonth(), diff);
            const sun  = new Date(mon.getFullYear(), mon.getMonth(), mon.getDate() + 6);
            applyDatePreset(mon, sun);
        });
    }

    if (presetMonth) {
        presetMonth.addEventListener('click', function () {
            const now   = new Date();
            const first = new Date(now.getFullYear(), now.getMonth(), 1);
            const last  = new Date(now.getFullYear(), now.getMonth() + 1, 0);
            applyDatePreset(first, last);
        });
    }

    if (presetYear) {
        presetYear.addEventListener('click', function () {
            const now   = new Date();
            const first = new Date(now.getFullYear(), 0, 1);
            const last  = new Date(now.getFullYear(), 11, 31);
            applyDatePreset(first, last);
        });
    }

    // Instant client-side search filter on current report table
    if (searchInput) {
        searchInput.addEventListener('input', function () {
            const query = this.value.toLowerCase().trim();
            const rows = document.querySelectorAll('#reportDataTable tbody tr.report-data-row');
            let visible = 0;

            rows.forEach(row => {
                const match = !query || row.textContent.toLowerCase().includes(query);
                row.style.display = match ? '' : 'none';
                if (match) visible++;
            });

            const countEl = document.getElementById('reportVisibleCount');
            if (countEl && rows.length > 0) {
                countEl.textContent = visible + ' entries';
            }
        });
    }
});

/**
 * Trigger print dialog for current report
 */
function printCurrentReport() {
    window.print();
}

/**
 * Activity Logs Module Script
 */
document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('logSearchInput');
    const filterForm  = document.getElementById('logsFilterForm');

    if (searchInput) {
        // Instant client-side filtering on current page rows
        searchInput.addEventListener('input', function () {
            const query = this.value.toLowerCase().trim();
            const rows  = document.querySelectorAll('#logsTable tbody tr.log-row');

            rows.forEach(row => {
                const match = !query || row.textContent.toLowerCase().includes(query);
                row.style.display = match ? '' : 'none';
            });
        });

        // Submit full database filter on Enter
        searchInput.addEventListener('keydown', function (e) {
            if (e.key === 'Enter' && filterForm) {
                e.preventDefault();
                filterForm.submit();
            }
        });
    }
});

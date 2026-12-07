/**
 * Dashboard Module Interactive Scripts
 */
document.addEventListener('DOMContentLoaded', function () {
    // 1. Animate progress chart bars on load
    const bars = document.querySelectorAll('.status-chart-fill');
    bars.forEach(bar => {
        const targetWidth = bar.getAttribute('data-width') || '0%';
        bar.style.width = '0%';
        setTimeout(() => {
            bar.style.width = targetWidth;
        }, 120);
    });

    // 2. Tab switching between Today and Upcoming appointments
    const tabBtns = document.querySelectorAll('.dash-tab-btn');
    const tabPanels = document.querySelectorAll('.dash-tab-panel');
    tabBtns.forEach(btn => {
        btn.addEventListener('click', function () {
            const targetId = this.getAttribute('data-tab');
            tabBtns.forEach(b => b.classList.remove('active'));
            tabPanels.forEach(p => p.classList.remove('active'));
            this.classList.add('active');
            const panel = document.getElementById(targetId);
            if (panel) {
                panel.classList.add('active');
            }
        });
    });

    // 3. Real-time clinic clock
    const clockEl = document.getElementById('clinicLiveClock');
    if (clockEl) {
        function updateClock() {
            const now = new Date();
            clockEl.textContent = now.toLocaleDateString(undefined, {
                weekday: 'short',
                month: 'short',
                day: 'numeric',
                year: 'numeric'
            }) + ' • ' + now.toLocaleTimeString([], { hour: '2-digit', minute: '2-digit' });
        }
        updateClock();
        setInterval(updateClock, 30000);
    }
});

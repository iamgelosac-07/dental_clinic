<?php
/**
 * Shared Patient Footer Layout
 * Location: dental_clinic/frontend/patient/shared/footer.php
 */
$baseUrl = get_base_url();
?>
        </main>
    </div>
</div>

<!-- Core Shared Scripts -->
<script src="<?= $baseUrl ?>shared/shared.js?v=17"></script>
<script>
// Mobile Sidebar Toggle
function toggleSidebar() {
    const sidebar = document.getElementById('appSidebar');
    if (sidebar) {
        sidebar.classList.toggle('open');
    }
}

// Auto dismiss flash toast
document.addEventListener('DOMContentLoaded', function() {
    const toast = document.getElementById('globalFlashToast');
    if (toast) {
        setTimeout(function() {
            toast.style.opacity = '0';
            setTimeout(function() { toast.remove(); }, 400);
        }, 4000);
    }
});
</script>
</body>
</html>

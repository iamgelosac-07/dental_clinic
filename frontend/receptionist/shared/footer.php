<?php
/**
 * Shared Receptionist Layout Footer
 * Location: dental_clinic/frontend/receptionist/shared/footer.php
 */
$baseUrl = get_base_url();
$flash = get_flash();
?>
        </main>
        <!-- Main Page Content Ends -->
    </div>
</div>

<!-- Shared JavaScript -->
<script src="<?= $baseUrl ?>shared/shared.js?v=17"></script>

<?php if (!empty($customJs)): ?>
    <script src="<?= htmlspecialchars($customJs) ?>"></script>
<?php endif; ?>

<!-- Flash Toast Notification Handler -->
<?php if ($flash): ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    if (typeof showToast === 'function') {
        showToast(<?= json_encode($flash['message']) ?>, <?= json_encode($flash['type']) ?>);
    }
});
</script>
<?php endif; ?>

</body>
</html>

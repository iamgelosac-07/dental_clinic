<?php
/**
 * Shared Admin Layout Footer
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
    <!-- Module-Specific Modular JS -->
    <script src="<?= htmlspecialchars($customJs) ?>"></script>
<?php endif; ?>

<!-- Flash Toast Notification Handler -->
<?php if ($flash): ?>
<script>
document.addEventListener('DOMContentLoaded', function() {
    showToast(<?= json_encode($flash['message']) ?>, <?= json_encode($flash['type']) ?>);
});
</script>
<?php endif; ?>

</body>
</html>

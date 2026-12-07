/**
 * User Management Script
 */
let activeRoleFilter = '';

document.addEventListener('DOMContentLoaded', function () {
    const searchInput = document.getElementById('userSearchInput');
    if (searchInput) {
        searchInput.addEventListener('input', applyUserFilters);
    }

    // Auto-open Add User modal if ?action=new in URL
    const urlParams = new URLSearchParams(window.location.search);
    if (urlParams.get('action') === 'new') {
        openAddUserModal();
    }
});

/**
 * Filter table rows by both Role Pill and Search input
 */
function applyUserFilters() {
    const searchInput = document.getElementById('userSearchInput');
    const query = (searchInput ? searchInput.value : '').toLowerCase().trim();
    const rows = document.querySelectorAll('#usersTable tbody tr[data-role]');

    rows.forEach(row => {
        const rowRole = (row.getAttribute('data-role') || '').toLowerCase();
        const rowText = row.textContent.toLowerCase();

        const matchesRole = !activeRoleFilter || rowRole === activeRoleFilter;
        const matchesSearch = !query || rowText.includes(query);

        row.style.display = (matchesRole && matchesSearch) ? '' : 'none';
    });
}

/**
 * Role pill click handler
 */
function filterByRolePill(btn) {
    const pills = document.querySelectorAll('#rolePills .role-pill');
    pills.forEach(p => p.classList.remove('active'));
    btn.classList.add('active');

    activeRoleFilter = (btn.getAttribute('data-role') || '').toLowerCase();
    applyUserFilters();
}

/**
 * Open Add User Modal and reset fields
 */
function openAddUserModal() {
    const form = document.getElementById('addUserForm');
    if (form) {
        form.reset();
    }
    openModal('addUserModal');
}

/**
 * Open Edit User Modal with populated data
 */
function openEditUserModal(user) {
    document.getElementById('edit_user_id').value = user.id;
    document.getElementById('edit_full_name').value = user.full_name || '';
    document.getElementById('edit_username').value = user.username || '';
    document.getElementById('edit_email').value = user.email || '';
    document.getElementById('edit_contact_number').value = user.contact_number || '';
    document.getElementById('edit_role').value = user.role || 'Receptionist';
    document.getElementById('edit_status').value = user.status || 'Active';

    const currentAdminId = parseInt(document.body.getAttribute('data-current-user-id') || '0', 10);
    const roleSelect = document.getElementById('edit_role');
    const statusSelect = document.getElementById('edit_status');
    const selfWarning = document.getElementById('selfEditWarning');

    if (parseInt(user.id, 10) === currentAdminId) {
        roleSelect.disabled = true;
        statusSelect.disabled = true;
        if (selfWarning) selfWarning.style.display = 'flex';
    } else {
        roleSelect.disabled = false;
        statusSelect.disabled = false;
        if (selfWarning) selfWarning.style.display = 'none';
    }

    openModal('editUserModal');
}

/**
 * Open Reset Password Modal
 */
function openResetPasswordModal(userId, fullName) {
    document.getElementById('reset_user_id').value = userId;
    document.getElementById('reset_user_name_display').textContent = fullName;
    document.getElementById('new_password').value = '';
    document.getElementById('confirm_password').value = '';
    openModal('resetPasswordModal');
}

/**
 * Open Delete User Confirmation Modal
 */
function openDeleteUserModal(userId, fullName, username) {
    document.getElementById('delete_user_id').value = userId;
    document.getElementById('delete_user_name_display').textContent = fullName;
    document.getElementById('delete_user_username_display').textContent = '@' + username;
    openModal('deleteUserModal');
}

/**
 * Validate Reset Password Form
 */
function validateResetPasswordForm() {
    const pass = document.getElementById('new_password').value;
    const confirm = document.getElementById('confirm_password').value;
    if (pass.length < 6) {
        alert('Password must be at least 6 characters.');
        return false;
    }
    if (pass !== confirm) {
        alert('Passwords do not match.');
        return false;
    }
    return true;
}

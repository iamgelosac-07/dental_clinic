/**
 * Shared JavaScript Library for Dental Clinic Management System
 */

document.addEventListener('DOMContentLoaded', function () {
    // Desktop & Mobile sidebar toggle via Menu button
    const toggleBtn = document.getElementById('menuToggleBtn');
    const sidebar = document.getElementById('appSidebar');
    if (toggleBtn && sidebar) {
        toggleBtn.addEventListener('click', function (e) {
            e.stopPropagation();
            if (window.innerWidth <= 992) {
                sidebar.classList.toggle('open');
            } else {
                document.body.classList.toggle('sidebar-collapsed');
                sidebar.classList.toggle('collapsed');
            }
        });

        // Close sidebar when clicking outside on mobile
        document.addEventListener('click', function (e) {
            if (window.innerWidth <= 992 && sidebar.classList.contains('open')) {
                if (!sidebar.contains(e.target) && !toggleBtn.contains(e.target)) {
                    sidebar.classList.remove('open');
                }
            }
        });
    }

    // Close modals on Escape key
    document.addEventListener('keydown', function (e) {
        if (e.key === 'Escape') {
            const activeModal = document.querySelector('.modal-overlay.active');
            if (activeModal) {
                closeModal(activeModal.id);
            }
        }
    });

    // Static backdrop: clicking outside modal does not close it
    document.querySelectorAll('.modal-overlay, .modal-backdrop').forEach(function (overlay) {
        overlay.addEventListener('click', function (e) {
            if (e.target === overlay) {
                e.stopPropagation();
            }
        });
    });
});

/**
 * Open Modal Window
 */
function openModal(modalId) {
    const modal = document.getElementById(modalId);
    if (modal) {
        modal.classList.add('active');
        document.body.style.overflow = 'hidden';
    }
}

/**
 * Close Modal Window
 */
function closeModal(modalId) {
    const modal = document.getElementById(modalId);
    if (modal) {
        modal.classList.remove('active');
        document.body.style.overflow = '';
    }
}

/**
 * Toast Notification Dispatcher
 */
function showToast(message, type = 'success') {
    let container = document.getElementById('toastContainer');
    if (!container) {
        container = document.createElement('div');
        container.id = 'toastContainer';
        container.className = 'toast-container';
        document.body.appendChild(container);
    }

    const toast = document.createElement('div');
    toast.className = `toast toast-${type}`;

    let icon = 'check_circle';
    if (type === 'error') icon = 'error';
    if (type === 'warning') icon = 'warning';
    if (type === 'info') icon = 'info';

    toast.innerHTML = `
        <span class="material-symbols-outlined">${icon}</span>
        <span>${escapeHtml(message)}</span>
    `;

    container.appendChild(toast);

    setTimeout(() => {
        toast.style.opacity = '0';
        toast.style.transform = 'translateY(10px)';
        toast.style.transition = 'all 0.3s ease';
        setTimeout(() => toast.remove(), 300);
    }, 4000);
}

/**
 * HTML Escape Helper
 */
function escapeHtml(str) {
    if (!str) return '';
    return String(str)
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#039;');
}

/**
 * Quick Filter for HTML Tables
 */
function filterTable(inputId, tableId) {
    const input = document.getElementById(inputId);
    const table = document.getElementById(tableId);
    if (!input || !table) return;

    input.addEventListener('keyup', function () {
        const query = this.value.toLowerCase().trim();
        const rows = table.querySelectorAll('tbody tr');

        rows.forEach(row => {
            const text = row.textContent.toLowerCase();
            row.style.display = text.includes(query) ? '' : 'none';
        });
    });
}

/**
 * Safe Confirmation Prompt
 */
function confirmAction(message, onConfirmCallback) {
    if (window.confirm(message)) {
        onConfirmCallback();
    }
}

/**
 * Universal Table Pagination (10, 20, 50, 100) for all .data-table elements across all roles
 */
(function () {
    const PAGE_SIZES = [10, 20, 50, 100];

    function injectPaginationStyles() {
        if (document.getElementById('dcPaginationStyles')) return;
        const style = document.createElement('style');
        style.id = 'dcPaginationStyles';
        style.textContent = `
            tr.pg-hidden {
                display: none !important;
            }
            .dc-pagination-bar {
                display: flex;
                align-items: center;
                justify-content: space-between;
                flex-wrap: wrap;
                gap: 12px;
                padding: 12px 4px 4px 4px;
                margin-top: 8px;
                border-top: 1px solid var(--border, #e5e7eb);
                font-size: 12.5px;
                color: var(--text-secondary, #4b5563);
            }
            .dc-pg-left {
                display: flex;
                align-items: center;
                gap: 10px;
                flex-wrap: wrap;
            }
            .dc-pg-size-label {
                display: inline-flex;
                align-items: center;
                gap: 6px;
                font-weight: 500;
                color: var(--text-secondary, #4b5563);
            }
            .dc-pg-select {
                padding: 4px 8px;
                border: 1px solid var(--border, #d1d5db);
                border-radius: 6px;
                background: #ffffff;
                color: var(--text-primary, #111827);
                font-size: 12.5px;
                font-weight: 600;
                font-family: inherit;
                cursor: pointer;
                outline: none;
            }
            .dc-pg-select:focus {
                border-color: var(--primary, #6d28d9);
            }
            .dc-pg-info {
                color: var(--text-secondary, #6b7280);
                font-size: 12.5px;
            }
            .dc-pg-controls {
                display: flex;
                align-items: center;
                gap: 4px;
                flex-wrap: wrap;
            }
            .dc-pg-btn {
                min-width: 30px;
                height: 30px;
                padding: 0 9px;
                border: 1px solid var(--border, #d1d5db);
                border-radius: 6px;
                background: #ffffff;
                color: var(--text-primary, #111827);
                font-size: 12.5px;
                font-weight: 500;
                font-family: inherit;
                cursor: pointer;
                display: inline-flex;
                align-items: center;
                justify-content: center;
                transition: all 0.15s ease;
            }
            .dc-pg-btn:hover:not(:disabled):not(.active) {
                background: var(--bg-subtle, #f5f3ff);
                border-color: #c4b5fd;
                color: var(--primary, #6d28d9);
            }
            .dc-pg-btn.active {
                background: var(--primary, #6d28d9);
                border-color: var(--primary, #6d28d9);
                color: #ffffff;
                font-weight: 600;
            }
            .dc-pg-btn:disabled {
                opacity: 0.45;
                cursor: not-allowed;
            }
            .dc-pg-ellipsis {
                padding: 0 4px;
                color: var(--text-muted, #9ca3af);
                user-select: none;
            }
            @media print {
                .dc-pagination-bar {
                    display: none !important;
                }
                tr.pg-hidden {
                    display: table-row !important;
                }
            }
        `;
        document.head.appendChild(style);
    }

    function isEmptyStateRow(tr) {
        if (!tr || tr.nodeName !== 'TR') return true;
        const id = (tr.id || '').toLowerCase();
        if (id.includes('emptyrow') || id.includes('empty_row')) return true;
        const cells = tr.children;
        if (cells.length === 1 && cells[0].hasAttribute('colspan')) return true;
        return false;
    }

    function attachTablePagination(table) {
        if (!table || table.dataset.dcPaginated === '1') return;
        if (table.closest('.modal-overlay, .modal-backdrop, .receipt-box') || table.hasAttribute('data-no-pagination')) return;

        const tbody = table.querySelector('tbody');
        if (!tbody) return;

        table.dataset.dcPaginated = '1';

        const state = {
            page: 1,
            pageSize: 10,
            lastEligibleCount: -1,
            isApplying: false,
            rafId: null
        };

        const bar = document.createElement('div');
        bar.className = 'dc-pagination-bar no-print';

        const left = document.createElement('div');
        left.className = 'dc-pg-left';

        const sizeLabel = document.createElement('label');
        sizeLabel.className = 'dc-pg-size-label';
        sizeLabel.appendChild(document.createTextNode('Show'));

        const select = document.createElement('select');
        select.className = 'dc-pg-select';
        select.setAttribute('aria-label', 'Rows per page');
        PAGE_SIZES.forEach(sz => {
            const opt = document.createElement('option');
            opt.value = String(sz);
            opt.textContent = String(sz);
            if (sz === state.pageSize) opt.selected = true;
            select.appendChild(opt);
        });
        sizeLabel.appendChild(select);
        sizeLabel.appendChild(document.createTextNode('entries'));

        const info = document.createElement('span');
        info.className = 'dc-pg-info';

        left.appendChild(sizeLabel);
        left.appendChild(info);

        const controls = document.createElement('div');
        controls.className = 'dc-pg-controls';

        bar.appendChild(left);
        bar.appendChild(controls);

        const wrapper = table.closest('.table-responsive');
        if (wrapper && wrapper.parentNode) {
            wrapper.parentNode.insertBefore(bar, wrapper.nextSibling);
        } else if (table.parentNode) {
            table.parentNode.insertBefore(bar, table.nextSibling);
        }

        function render() {
            state.isApplying = true;
            try {
                const allRows = Array.from(tbody.children).filter(el => el.tagName === 'TR');
                const dataRows = allRows.filter(tr => !isEmptyStateRow(tr));
                const eligibleRows = dataRows.filter(tr => tr.style.display !== 'none');

                const total = eligibleRows.length;
                if (state.lastEligibleCount !== -1 && state.lastEligibleCount !== total) {
                    state.page = 1;
                }
                state.lastEligibleCount = total;

                const totalPages = Math.max(1, Math.ceil(total / state.pageSize));
                if (state.page > totalPages) state.page = totalPages;
                if (state.page < 1) state.page = 1;

                const startIdx = (state.page - 1) * state.pageSize;
                const endIdx = Math.min(startIdx + state.pageSize, total);

                const visibleSet = new Set(eligibleRows.slice(startIdx, endIdx));
                dataRows.forEach(tr => {
                    const shouldHide = (tr.style.display !== 'none') && !visibleSet.has(tr);
                    tr.classList.toggle('pg-hidden', shouldHide);
                });

                if (total === 0) {
                    bar.style.display = 'none';
                    return;
                }
                bar.style.display = '';
                info.textContent = `Showing ${startIdx + 1}–${endIdx} of ${total}`;

                controls.innerHTML = '';

                const prevBtn = document.createElement('button');
                prevBtn.type = 'button';
                prevBtn.className = 'dc-pg-btn';
                prevBtn.textContent = 'Prev';
                prevBtn.disabled = state.page <= 1;
                prevBtn.addEventListener('click', () => {
                    if (state.page > 1) {
                        state.page--;
                        render();
                    }
                });
                controls.appendChild(prevBtn);

                const pageNums = [];
                if (totalPages <= 7) {
                    for (let p = 1; p <= totalPages; p++) pageNums.push(p);
                } else {
                    pageNums.push(1);
                    if (state.page > 3) pageNums.push('...');
                    const from = Math.max(2, state.page - 1);
                    const to = Math.min(totalPages - 1, state.page + 1);
                    for (let p = from; p <= to; p++) pageNums.push(p);
                    if (state.page < totalPages - 2) pageNums.push('...');
                    pageNums.push(totalPages);
                }

                pageNums.forEach(p => {
                    if (p === '...') {
                        const ell = document.createElement('span');
                        ell.className = 'dc-pg-ellipsis';
                        ell.textContent = '…';
                        controls.appendChild(ell);
                    } else {
                        const btn = document.createElement('button');
                        btn.type = 'button';
                        btn.className = 'dc-pg-btn' + (p === state.page ? ' active' : '');
                        btn.textContent = String(p);
                        btn.addEventListener('click', () => {
                            state.page = p;
                            render();
                        });
                        controls.appendChild(btn);
                    }
                });

                const nextBtn = document.createElement('button');
                nextBtn.type = 'button';
                nextBtn.className = 'dc-pg-btn';
                nextBtn.textContent = 'Next';
                nextBtn.disabled = state.page >= totalPages;
                nextBtn.addEventListener('click', () => {
                    if (state.page < totalPages) {
                        state.page++;
                        render();
                    }
                });
                controls.appendChild(nextBtn);
            } finally {
                if (typeof observer !== 'undefined') observer.takeRecords();
                state.isApplying = false;
            }
        }

        select.addEventListener('change', function () {
            const val = parseInt(this.value, 10);
            state.pageSize = PAGE_SIZES.includes(val) ? val : 10;
            state.page = 1;
            render();
        });

        var observer = new MutationObserver(() => {
            if (state.isApplying) return;
            if (state.rafId) cancelAnimationFrame(state.rafId);
            state.rafId = requestAnimationFrame(() => {
                state.rafId = null;
                render();
            });
        });

        observer.observe(tbody, {
            childList: true,
            subtree: true,
            attributes: true,
            attributeFilter: ['style']
        });

        render();
    }

    function initAllTablePagination() {
        injectPaginationStyles();
        document.querySelectorAll('table.data-table').forEach(attachTablePagination);
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', () => setTimeout(initAllTablePagination, 0));
    } else {
        setTimeout(initAllTablePagination, 0);
    }
})();

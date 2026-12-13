/**
 * Aarcon Builders - Interactive UI Engine
 * Cash & Check Management System
 */

document.addEventListener('DOMContentLoaded', () => {
    initTabs();
    initModals();
    initCheckSelection();
    initTableSearch();
    initAjaxButtons();
    initBankBranchLogic();
    initCheckNumberLimit();
    initCheckMaturityHint();
    initCollectionCalculations();
    initFundCheckModal();
    initEditCheckDateModal();
    initEditCollectionModal();
    initEditCheckModal();
    initEditCashRequestModal();
    initCashTableFilteredTotal();
    initReportColumnToggles();
    initFlashAutoDismiss();
    initConfirmForms();
    initMoneyInputValidation();
    initAjaxForms();
    initExcelInlineEditing();
});

// ==========================================
// TABS CONTROLLER (Event Delegated)
// ==========================================
function initTabs() {
    if (!window._tabsBound) {
        window._tabsBound = true;
        document.addEventListener('click', (e) => {
            const btn = e.target.closest('.tab-btn[data-tab]');
            if (!btn) return;
            const targetId = btn.getAttribute('data-tab');
            if (!targetId) return;

            const nav = btn.closest('.tabs-nav') || btn.parentElement;
            if (nav) {
                nav.querySelectorAll('.tab-btn[data-tab]').forEach(b => b.classList.remove('active'));
            }

            const targetPane = document.getElementById(targetId);
            if (targetPane) {
                const parent = targetPane.parentElement || document;
                parent.querySelectorAll(':scope > .tab-pane, .tab-pane').forEach(p => {
                    if (p.parentElement === targetPane.parentElement) {
                        p.classList.remove('active');
                    }
                });
                targetPane.classList.add('active');
            }

            btn.classList.add('active');

            // Persist active tab so navigation does not reset user view
            try {
                const pageName = window.location.pathname.split('/').pop() || 'index.php';
                localStorage.setItem(`aarcon_active_tab_${pageName}`, targetId);

                const url = new URL(window.location.href);
                const tabParam = (pageName === 'admin.php') ? targetId : targetId.replace('tab-', '');
                url.searchParams.set('tab', tabParam);
                window.history.replaceState({}, '', url.toString());
            } catch (err) {}
        });
    }

    // Auto-restore tab from localStorage if not explicitly in URL
    try {
        const pageName = window.location.pathname.split('/').pop() || 'index.php';
        const urlParams = new URLSearchParams(window.location.search);
        if (!urlParams.has('tab')) {
            const savedTabId = localStorage.getItem(`aarcon_active_tab_${pageName}`);
            if (savedTabId) {
                const savedBtn = document.querySelector(`.tab-btn[data-tab="${savedTabId}"]`);
                if (savedBtn && !savedBtn.classList.contains('active')) {
                    savedBtn.click();
                }
            }
        }
    } catch (err) {}
}

// ==========================================
// MODAL CONTROLLER (Event Delegated)
// ==========================================
function initModals() {
    if (window._modalsBound) return;
    window._modalsBound = true;

    document.addEventListener('click', (e) => {
        // Open Modal buttons
        const trigger = e.target.closest('[data-open-modal]');
        if (trigger) {
            e.preventDefault();
            const modalId = trigger.getAttribute('data-open-modal');
            const modal = document.getElementById(modalId);
            if (modal) {
                if (trigger.hasAttribute('data-modal-title')) {
                    const titleEl = modal.querySelector('.modal-title');
                    if (titleEl) titleEl.textContent = trigger.getAttribute('data-modal-title');
                }
                if (trigger.hasAttribute('data-submit-label')) {
                    const submitBtn = modal.querySelector('button[type="submit"]');
                    if (submitBtn) submitBtn.textContent = trigger.getAttribute('data-submit-label');
                }
                if (trigger.hasAttribute('data-action')) {
                    const actInput = modal.querySelector('input[name="action"]');
                    if (actInput) actInput.value = trigger.getAttribute('data-action');
                }
            }
            openModal(modalId);
            return;
        }

        // Close Modal button
        const closeBtn = e.target.closest('.modal-close');
        if (closeBtn) {
            const overlay = closeBtn.closest('.modal-overlay');
            if (overlay) closeModal(overlay.id);
            return;
        }

        // Overlay backdrop click
        if (e.target.classList && e.target.classList.contains('modal-overlay')) {
            closeModal(e.target.id);
        }
    });

    // ESC key closes active modal
    document.addEventListener('keydown', (e) => {
        if (e.key === 'Escape') {
            const activeModal = document.querySelector('.modal-overlay.active');
            if (activeModal) {
                closeModal(activeModal.id);
            }
        }
    });
}

function openModal(modalId) {
    const modal = document.getElementById(modalId);
    if (modal) {
        modal.classList.add('active');
        document.body.style.overflow = 'hidden';
        if (typeof refreshFormMoneyPreviews === 'function') {
            refreshFormMoneyPreviews(modal);
        }
        const firstInput = modal.querySelector('input:not([type="hidden"]), select, textarea');
        if (firstInput) setTimeout(() => firstInput.focus(), 100);
    }
}

function closeModal(modalId) {
    const modal = document.getElementById(modalId);
    if (modal) {
        modal.classList.remove('active');
        document.body.style.overflow = '';
    }
}

// ==========================================
// CHECK SELECTION & BATCH FUNDING BAR
// ==========================================
function initCheckSelection() {
    const selectAllCheck = document.getElementById('selectAllChecks');
    const checkCheckboxes = document.querySelectorAll('.check-select-item');
    const batchBar = document.getElementById('batchBar');
    const batchCountEl = document.getElementById('batchCount');
    const batchTotalEl = document.getElementById('batchTotal');
    const batchIdsInput = document.getElementById('batchCheckIds');

    if (!batchBar || checkCheckboxes.length === 0) return;

    function updateBatchBar() {
        let count = 0;
        let total = 0;
        const selectedIds = [];

        checkCheckboxes.forEach(cb => {
            if (cb.checked) {
                count++;
                total += parseFloat(cb.getAttribute('data-amount') || 0);
                selectedIds.push(cb.value);
            }
        });

        if (count > 0) {
            batchBar.classList.add('visible');
            if (batchCountEl) batchCountEl.textContent = count;
            if (batchTotalEl) batchTotalEl.textContent = '₱ ' + total.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
            if (batchIdsInput) batchIdsInput.value = selectedIds.join(',');
        } else {
            batchBar.classList.remove('visible');
            if (batchIdsInput) batchIdsInput.value = '';
        }
    }

    if (selectAllCheck) {
        selectAllCheck.addEventListener('change', () => {
            checkCheckboxes.forEach(cb => {
                cb.checked = selectAllCheck.checked;
            });
            updateBatchBar();
        });
    }

    checkCheckboxes.forEach(cb => {
        cb.addEventListener('change', () => {
            updateBatchBar();
            if (selectAllCheck) {
                selectAllCheck.checked = Array.from(checkCheckboxes).every(c => c.checked);
            }
        });
    });
}

// ==========================================
// LIVE TABLE SEARCH & FILTERING
// ==========================================
function initTableSearch() {
    const searchInputs = document.querySelectorAll('[data-table-search]');
    searchInputs.forEach(input => {
        const targetTableSelector = input.getAttribute('data-table-search');
        const table = document.querySelector(targetTableSelector);
        if (!table) return;

        input.addEventListener('input', () => {
            const query = input.value.toLowerCase().trim();
            const rows = table.querySelectorAll('tbody tr:not(.no-filter)');

            rows.forEach(row => {
                const text = row.textContent.toLowerCase();
                if (text.includes(query)) {
                    row.style.display = '';
                } else {
                    row.style.display = 'none';
                }
            });

            // Recalculate cash table totals if applicable
            if (table.id === 'pendingCashTable' || table.id === 'approvedCashTable' || table.id === 'cashRequestsTable') {
                updateCashTableTotals(table);
            }
        });
    });
}

// ==========================================
// BANK BRANCH LOGIC & 3-DIGIT PREFIX FOR CHECK NUMBER
// ==========================================
function initBankBranchLogic() {
    const bankSelect = document.getElementById('checkBankBranchSelect');
    const prefixDisplay = document.getElementById('bankPrefixDisplay');
    const checkInput = document.getElementById('checkNumberInput') || document.getElementById('checkAccountNumber');

    if (!bankSelect || !checkInput) return;

    bankSelect.addEventListener('change', () => {
        const selectedOpt = bankSelect.options[bankSelect.selectedIndex];
        const code = selectedOpt.getAttribute('data-code') || '';

        if (prefixDisplay) {
            prefixDisplay.value = code || '---';
        }

        if (code) {
            let currentVal = checkInput.value.trim();
            // If already starts with a 3-digit prefix like '001-' or '001 '
            if (/^\d{3}[-\s]/.test(currentVal)) {
                checkInput.value = code + '-' + currentVal.replace(/^\d{3}[-\s]/, '');
            } else if (currentVal === '') {
                checkInput.value = code + '-';
            } else {
                checkInput.value = code + '-' + currentVal;
            }
        }
        checkInput.focus();
    });
}

// ==========================================
// CHECK MATURITY HINT (Dated vs Post-Dated vs Pending Date)
// ==========================================
function initCheckMaturityHint() {
    const issueDateInput = document.getElementById('checkIssueDate');
    const maturityDateInput = document.getElementById('checkMaturityDate');
    const hintEl = document.getElementById('checkMaturityHint');
    const btnClearDate = document.getElementById('btnClearCheckDate');

    if (!issueDateInput || !maturityDateInput || !hintEl) return;

    function updateMaturityHint() {
        const issueVal = issueDateInput.value;
        const maturityVal = maturityDateInput.value;

        if (!maturityVal) {
            hintEl.textContent = 'Tag: Pending Date (Date Unknown Yet)';
            hintEl.style.color = '#d97706'; // warning amber
            return;
        }

        if (issueVal && maturityVal > issueVal) {
            hintEl.textContent = 'Tag: Post-Dated Check (PDC)';
            hintEl.style.color = '#7c3aed'; // purple
        } else {
            hintEl.textContent = 'Tag: Dated Check';
            hintEl.style.color = '#16a34a'; // green
        }
    }

    if (btnClearDate) {
        btnClearDate.addEventListener('click', () => {
            maturityDateInput.value = '';
            updateMaturityHint();
        });
    }

    issueDateInput.addEventListener('change', updateMaturityHint);
    maturityDateInput.addEventListener('change', updateMaturityHint);
    maturityDateInput.addEventListener('input', updateMaturityHint);
    updateMaturityHint();
}

// ==========================================
// CHECK NUMBER 12-DIGIT LIMIT CONTROLLER
// ==========================================
function initCheckNumberLimit() {
    const checkInputs = [
        document.getElementById('checkNumberInput'),
        document.getElementById('editCheckNumber')
    ];

    checkInputs.forEach(input => {
        if (!input) return;

        function enforceDigitLimit() {
            const val = input.value;
            let digitCount = 0;
            let result = '';
            for (let i = 0; i < val.length; i++) {
                const char = val[i];
                if (/\d/.test(char)) {
                    if (digitCount < 12) {
                        result += char;
                        digitCount++;
                    }
                } else {
                    result += char;
                }
            }
            if (val !== result) {
                input.value = result;
            }
        }

        input.addEventListener('input', enforceDigitLimit);
        input.addEventListener('paste', () => {
            setTimeout(enforceDigitLimit, 0);
        });
    });
}


// ==========================================
// FINANCIAL COMPUTATIONS (COLLECTIONS MODAL)
// ==========================================
function initCollectionCalculations() {
    const contractInput = document.getElementById('colContractAmount');
    const netInput      = document.getElementById('colNetAmount');
    const amountInput   = document.getElementById('colAmountCollected');
    const deductionInput = document.getElementById('colDeduction');
    const netColInput   = document.getElementById('colNetCollections');

    const balanceDisplay        = document.getElementById('calcBalanceDisplay');
    const percentDisplay        = document.getElementById('calcPercentDisplay');
    const balancePercentDisplay = document.getElementById('calcBalancePercentDisplay');
    const warningEl             = document.getElementById('colAmountWarning');
    const form                  = document.getElementById('formAddCollection');

    if (!contractInput || !amountInput) return;

    function formatPHP(val) {
        return '₱ ' + (val || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function recalculate() {
        const contract = parseFloat(contractInput.value) || 0;
        const net = parseFloat(netInput ? netInput.value : 0) || 0;
        const amountCollected = parseFloat(amountInput.value) || 0;
        const deduction = parseFloat(deductionInput ? deductionInput.value : 0) || 0;

        // Auto-compute net collections if netColInput exists and active element is amount or deduction
        if (netColInput && (document.activeElement === amountInput || document.activeElement === deductionInput || !netColInput.value)) {
            const netCol = Math.max(0, amountCollected - deduction);
            netColInput.value = (amountCollected > 0 || deduction > 0) ? netCol.toFixed(2) : '';
        }

        // Amount Collected cannot exceed Contract Amount validation
        if (contract > 0 && amountCollected > contract) {
            if (warningEl) warningEl.style.display = 'block';
            amountInput.style.borderColor = '#dc2626';
        } else {
            if (warningEl) warningEl.style.display = 'none';
            amountInput.style.borderColor = '';
        }

        // Balance Collectible = Net Amount - Amount Collected
        const balance = Math.max(0, net - amountCollected);

        // Percentage of collections received against contract amount (Capped at 100%)
        let percentReceived = 0;
        if (contract > 0) {
            percentReceived = Math.min(100, Math.max(0, (amountCollected / contract) * 100));
        } else if (net > 0) {
            percentReceived = Math.min(100, Math.max(0, (amountCollected / net) * 100));
        } else if (amountCollected > 0) {
            percentReceived = 100;
        }

        // Percentage of remaining balance against contract amount
        let percentBalance = 0;
        if (contract > 0) {
            percentBalance = Math.min(100, Math.max(0, (balance / contract) * 100));
        } else if (net > 0) {
            percentBalance = Math.min(100, Math.max(0, (balance / net) * 100));
        }

        if (balanceDisplay) balanceDisplay.textContent = formatPHP(balance);
        if (percentDisplay) percentDisplay.textContent = percentReceived.toFixed(2) + '%';
        if (balancePercentDisplay) balancePercentDisplay.textContent = percentBalance.toFixed(2) + '%';
    }

    [contractInput, netInput, amountInput, deductionInput, netColInput].forEach(inp => {
        if (inp) {
            inp.addEventListener('input', recalculate);
            inp.addEventListener('change', recalculate);
        }
    });

    if (form) {
        form.addEventListener('submit', (e) => {
            const contract = parseFloat(contractInput.value) || 0;
            const amountCollected = parseFloat(amountInput.value) || 0;
            if (contract > 0 && amountCollected > contract) {
                e.preventDefault();
                alert(`Validation Error: Amount Collected (${formatPHP(amountCollected)}) cannot exceed Contract Amount (${formatPHP(contract)}).`);
                amountInput.focus();
            }
        });
    }

    recalculate();
}

// ==========================================
// FUND CHECK MODAL WORKFLOW TRIGGER
// ==========================================
function initFundCheckModal() {
    const fundModal = document.getElementById('modalFundCheck');
    const fundCheckId = document.getElementById('fundCheckId');
    const fundCheckNumberText = document.getElementById('fundCheckNumberText');
    const fundCheckPayeeText = document.getElementById('fundCheckPayeeText');
    const fundCheckAmountText = document.getElementById('fundCheckAmountText');
    const fundCheckIssueDateText = document.getElementById('fundCheckIssueDateText');
    const fundChequeDateInput = document.getElementById('fundChequeDateInput');
    const fundPriorityStatus = document.getElementById('fundPriorityStatus');
    const formFundCheck = document.getElementById('formFundCheck');

    // Trigger modal when clicking .btn-ajax-fund (event delegated)
    document.addEventListener('click', (e) => {
        const btn = e.target.closest('.btn-ajax-fund');
        if (!btn) return;
        e.preventDefault();
        const checkId = btn.getAttribute('data-check-id');
        const checkNum = btn.getAttribute('data-check-num') || '';
        const payee = btn.getAttribute('data-payee') || '';
        const amount = btn.getAttribute('data-amount') || '0';
        const issueDate = btn.getAttribute('data-issue-date') || '';
        const checkDate = btn.getAttribute('data-check-date') || '';
        const priority = btn.getAttribute('data-priority') || 'Standard';

        if (fundModal && fundCheckId && fundChequeDateInput) {
            fundCheckId.value = checkId;
            if (fundCheckNumberText) fundCheckNumberText.textContent = `Check #${checkNum}`;
            if (fundCheckPayeeText) fundCheckPayeeText.textContent = payee;
            if (fundCheckAmountText) fundCheckAmountText.textContent = '₱ ' + parseFloat(amount).toLocaleString('en-US', { minimumFractionDigits: 2 });
            if (fundCheckIssueDateText) fundCheckIssueDateText.textContent = issueDate || '-';
            
            // Default cheque date to current check date or today
            fundChequeDateInput.value = checkDate || new Date().toISOString().split('T')[0];
            if (fundPriorityStatus) fundPriorityStatus.value = priority;

            openModal('modalFundCheck');
        } else {
            // Fallback prompt for cheque date if modal not on page
            const promptDate = prompt(`Confirm Cheque Date for funding Check #${checkNum}:`, checkDate || new Date().toISOString().split('T')[0]);
            if (promptDate) {
                executeFundAjax(checkId, promptDate, btn);
            }
        }
    });

    if (formFundCheck) {
        formFundCheck.addEventListener('submit', async (e) => {
            e.preventDefault();
            const chequeDate = fundChequeDateInput.value;
            const submitBtn = formFundCheck.querySelector('button[type="submit"]');
            const origBtnHtml = submitBtn ? submitBtn.innerHTML : '';

            if (!chequeDate) {
                showModalAlert(fundModal, 'danger', 'Please input the Cheque Date before proceeding with funding.');
                fundChequeDateInput.focus();
                return;
            }

            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = '<span class="spinner"></span> Funding...';
            }

            const formData = new FormData(formFundCheck);
            formData.append('ajax', '1');

            try {
                const response = await fetch('api/actions.php', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: new URLSearchParams(formData)
                });
                const result = await response.json();

                if (result.success) {
                    closeModal('modalFundCheck');
                    await refreshWorkspaceInPlace();
                    showFlashBanner('success', result.message);
                } else {
                    showModalAlert(fundModal, 'danger', result.message || 'Funding failed.');
                }
            } catch (err) {
                console.error(err);
                showModalAlert(fundModal, 'danger', 'Connection error occurred.');
            } finally {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = origBtnHtml;
                }
            }
        });
    }
}

// ==========================================
// EDIT CHECK DATE MODAL CONTROLLER
// ==========================================
function initEditCheckDateModal() {
    const modal = document.getElementById('modalEditCheckDate');
    const form = document.getElementById('formEditCheckDate');
    const checkIdInput = document.getElementById('editCheckDateId');
    const issueDateVal = document.getElementById('editCheckIssueDateVal');
    const dateInput = document.getElementById('editCheckDateInput');
    const hintEl = document.getElementById('editCheckDateHint');
    const btnClear = document.getElementById('btnEditClearDate');

    if (!modal || !form || !dateInput) return;

    function updateModalDateHint() {
        const issueVal = issueDateVal.value;
        const curDate = dateInput.value;

        if (!curDate) {
            hintEl.textContent = 'Tag: Pending Date (Date Unknown Yet)';
            hintEl.style.color = '#d97706';
            return;
        }

        if (issueVal && curDate > issueVal) {
            hintEl.textContent = 'Tag: Post-Dated Check (PDC)';
            hintEl.style.color = '#7c3aed';
        } else {
            hintEl.textContent = 'Tag: Dated Check';
            hintEl.style.color = '#16a34a';
        }
    }

    if (btnClear) {
        btnClear.addEventListener('click', () => {
            dateInput.value = '';
            updateModalDateHint();
        });
    }

    dateInput.addEventListener('change', updateModalDateHint);
    dateInput.addEventListener('input', updateModalDateHint);

    // Bind triggers to open edit modal (event delegated)
    document.addEventListener('click', (e) => {
        const btn = e.target.closest('.btn-edit-check-date');
        if (!btn) return;
        e.preventDefault();
        const checkId = btn.getAttribute('data-check-id');
        const checkNum = btn.getAttribute('data-check-num') || '---';
        const payee = btn.getAttribute('data-payee') || '-';
        const amount = parseFloat(btn.getAttribute('data-amount') || 0);
        const issueDate = btn.getAttribute('data-issue-date') || '';
        const checkDate = btn.getAttribute('data-check-date') || '';

        checkIdInput.value = checkId;
        issueDateVal.value = issueDate;
        dateInput.value = checkDate;

        document.getElementById('editCheckNumberText').textContent = 'Check #' + checkNum;
        document.getElementById('editCheckPayeeText').textContent = payee;
        document.getElementById('editCheckAmountText').textContent = '₱ ' + amount.toLocaleString('en-US', { minimumFractionDigits: 2 });
        document.getElementById('editCheckIssueDateText').textContent = issueDate || '-';

        updateModalDateHint();
        openModal('modalEditCheckDate');
    });

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const submitBtn = form.querySelector('button[type="submit"]');
        const origBtnHtml = submitBtn ? submitBtn.innerHTML : '';
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner"></span> Saving...';
        }

        const formData = new FormData(form);
        formData.append('ajax', '1');

        try {
            const response = await fetch('api/actions.php', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: new URLSearchParams(formData)
            });
            const result = await response.json();

            if (result.success) {
                closeModal('modalEditCheckDate');
                await refreshWorkspaceInPlace();
                showFlashBanner('success', result.message);
            } else {
                showModalAlert(modal, 'danger', result.message || 'Failed to update check date.');
            }
        } catch (err) {
            console.error(err);
            showModalAlert(modal, 'danger', 'Connection error occurred.');
        } finally {
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = origBtnHtml;
            }
        }
    });
}

// Helper to populate dynamic custom fields inside modal dialogs
function populateModalCustomFields(modalEl, customFieldsData) {
    if (!modalEl) return;
    let data = {};
    if (typeof customFieldsData === 'string') {
        try { data = JSON.parse(customFieldsData); } catch (e) { data = {}; }
    } else if (typeof customFieldsData === 'object' && customFieldsData !== null) {
        data = customFieldsData;
    }
    modalEl.querySelectorAll('[data-cf-key]').forEach(input => {
        const key = input.getAttribute('data-cf-key');
        if (data && data[key] !== undefined) {
            input.value = data[key];
        } else {
            input.value = '';
        }
    });
}

// ==========================================
// EDIT COLLECTION MODAL CONTROLLER
// (Requirement: Edit collection after entering & status editable)
// ==========================================
function initEditCollectionModal() {
    const modal = document.getElementById('modalEditCollection');
    const form = document.getElementById('formEditCollection');
    if (!modal || !form) return;

    const idInput           = document.getElementById('editColId');
    const contractIdInput   = document.getElementById('editColContractId');
    const receiptInput      = document.getElementById('editColReceiptNo');
    const dateInput         = document.getElementById('editColDate');
    const expectedDateInput = document.getElementById('editColExpectedDate');
    const clientInput       = document.getElementById('editColClient');
    const projectInput      = document.getElementById('editColProject');
    const districtSelect    = document.getElementById('editColDistrict');
    const contractInput     = document.getElementById('editColContractAmount');
    const netInput          = document.getElementById('editColNetAmount');
    const amountInput       = document.getElementById('editColAmountCollected');
    const deductionInput    = document.getElementById('editColDeduction');
    const netColInput       = document.getElementById('editColNetCollections');
    const billingOnProcessInput = document.getElementById('editColBillingOnProcess');
    const methodSelect      = document.getElementById('editColMethod');
    const statusSelect      = document.getElementById('editColStatus');
    const refInput          = document.getElementById('editColRefNo');
    const receivedInput     = document.getElementById('editColReceivedBy');
    const notesInput        = document.getElementById('editColNotes');

    const balanceDisplay        = document.getElementById('editCalcBalanceDisplay');
    const percentDisplay        = document.getElementById('editCalcPercentDisplay');
    const balancePercentDisplay = document.getElementById('editCalcBalancePercentDisplay');
    const warningEl             = document.getElementById('editColAmountWarning');

    function formatPHP(val) {
        return '₱ ' + (val || 0).toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
    }

    function recalculateEdit() {
        const contract = parseFloat(contractInput ? contractInput.value : 0) || 0;
        const net = parseFloat(netInput ? netInput.value : 0) || 0;
        const amountCollected = parseFloat(amountInput ? amountInput.value : 0) || 0;
        const deduction = parseFloat(deductionInput ? deductionInput.value : 0) || 0;

        // Auto-compute net collections if netColInput exists and active element is amount or deduction
        if (netColInput && (document.activeElement === amountInput || document.activeElement === deductionInput || !netColInput.value)) {
            const netCol = Math.max(0, amountCollected - deduction);
            netColInput.value = (amountCollected > 0 || deduction > 0) ? netCol.toFixed(2) : '';
        }

        // Amount Collected cannot exceed Contract Amount validation
        if (contract > 0 && amountCollected > contract) {
            if (warningEl) warningEl.style.display = 'block';
            if (amountInput) amountInput.style.borderColor = '#dc2626';
        } else {
            if (warningEl) warningEl.style.display = 'none';
            if (amountInput) amountInput.style.borderColor = '';
        }

        // Balance Collectible = Net Amount - Amount Collected
        const balance = Math.max(0, net - amountCollected);

        // Percentage of collections received against contract amount (Capped at 100%)
        let percentReceived = 0;
        if (contract > 0) {
            percentReceived = Math.min(100, Math.max(0, (amountCollected / contract) * 100));
        } else if (net > 0) {
            percentReceived = Math.min(100, Math.max(0, (amountCollected / net) * 100));
        } else if (amountCollected > 0) {
            percentReceived = 100;
        }

        // Percentage of remaining balance against contract amount
        let percentBalance = 0;
        if (contract > 0) {
            percentBalance = Math.min(100, Math.max(0, (balance / contract) * 100));
        } else if (net > 0) {
            percentBalance = Math.min(100, Math.max(0, (balance / net) * 100));
        }

        if (balanceDisplay) balanceDisplay.textContent = formatPHP(balance);
        if (percentDisplay) percentDisplay.textContent = percentReceived.toFixed(2) + '%';
        if (balancePercentDisplay) balancePercentDisplay.textContent = percentBalance.toFixed(2) + '%';
    }

    [contractInput, netInput, amountInput, deductionInput, netColInput].forEach(inp => {
        if (inp) {
            inp.addEventListener('input', recalculateEdit);
            inp.addEventListener('change', recalculateEdit);
        }
    });

    // Populate modal when clicking .btn-edit-collection (event delegated)
    document.addEventListener('click', (e) => {
        const btn = e.target.closest('.btn-edit-collection');
        if (!btn) return;
        e.preventDefault();
        const dataStr = btn.getAttribute('data-collection');
        if (!dataStr) return;

        try {
            const item = JSON.parse(dataStr);
            idInput.value = item.id || '';
            if (contractIdInput) contractIdInput.value = item.contract_id || '';
            receiptInput.value = item.receipt_no || '';
            dateInput.value = item.collection_date || '';
            if (expectedDateInput) expectedDateInput.value = item.expected_collection_date || '';
            clientInput.value = item.client_name || '';
            projectInput.value = item.project_name || '';
            districtSelect.value = item.project_district || '';
            contractInput.value = item.contract_amount || '';
            if (netInput) netInput.value = (item.net_amount !== null && item.net_amount !== undefined && item.net_amount !== '') ? item.net_amount : (item.amount || '');
            amountInput.value = item.amount || '';
            if (deductionInput) deductionInput.value = (item.deduction !== null && item.deduction !== undefined && item.deduction !== '') ? item.deduction : '';
            if (netColInput) netColInput.value = (item.net_collections !== null && item.net_collections !== undefined && item.net_collections !== '') ? item.net_collections : '';
            if (billingOnProcessInput) billingOnProcessInput.value = (item.billing_on_process !== null && item.billing_on_process !== undefined && item.billing_on_process !== '') ? item.billing_on_process : '';
            methodSelect.value = item.payment_method || 'Bank Deposit';
            statusSelect.value = item.status || 'collected';
            refInput.value = item.reference_no || '';
            receivedInput.value = item.received_by || '';
            notesInput.value = item.notes || '';

            recalculateEdit();
            populateModalCustomFields(modal, item.custom_fields);
            openModal('modalEditCollection');
        } catch (err) {
            console.error('Failed to parse collection data:', err);
            showFlashBanner('danger', 'Error opening collection editor.');
        }
    });

    form.addEventListener('submit', async (e) => {
        e.preventDefault();

        const contract = parseFloat(contractInput ? contractInput.value : 0) || 0;
        const amountCollected = parseFloat(amountInput ? amountInput.value : 0) || 0;
        if (contract > 0 && amountCollected > contract) {
            showModalAlert(modal, 'danger', `Validation Error: Amount Collected (${formatPHP(amountCollected)}) cannot exceed Contract Amount (${formatPHP(contract)}).`);
            amountInput.focus();
            return;
        }
        const submitBtn = form.querySelector('button[type="submit"]');
        const origBtnHtml = submitBtn ? submitBtn.innerHTML : '';
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner"></span> Updating...';
        }

        const formData = new FormData(form);
        formData.append('ajax', '1');

        try {
            const response = await fetch('api/actions.php', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: new URLSearchParams(formData)
            });
            const result = await response.json();

            if (result.success) {
                closeModal('modalEditCollection');
                await refreshWorkspaceInPlace();
                showFlashBanner('success', result.message);
            } else {
                showModalAlert(modal, 'danger', result.message || 'Failed to update collection.');
            }
        } catch (err) {
            console.error(err);
            showModalAlert(modal, 'danger', 'Connection error occurred while updating collection.');
        } finally {
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = origBtnHtml;
            }
        }
    });
}

// ==========================================
// EDIT CHECK MODAL CONTROLLER
// (Disbursement Report & Check Management)
// ==========================================
function initEditCheckModal() {
    const modal = document.getElementById('modalEditCheck');
    const form  = document.getElementById('formEditCheck');
    if (!modal || !form) return;

    const idInput        = document.getElementById('editCheckId');
    const numberInput    = document.getElementById('editCheckNumber');
    const voucherInput   = document.getElementById('editCheckVoucher');
    const bankInput      = document.getElementById('editCheckBank');
    const accountInput   = document.getElementById('editCheckAccount');
    const payeeInput     = document.getElementById('editCheckPayee');
    const amountInput    = document.getElementById('editCheckAmount');
    const prioritySelect = document.getElementById('editCheckPriority');
    const issueDateInput = document.getElementById('editCheckIssueDate');
    const checkDateInput = document.getElementById('editCheckMaturityDate');
    const projectInput   = document.getElementById('editCheckProject');
    const districtSelect = document.getElementById('editCheckDistrict');
    const categoryInput  = document.getElementById('editCheckCategory');
    const statusSelect   = document.getElementById('editCheckStatus');
    const remarksInput   = document.getElementById('editCheckRemarks');

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('.btn-edit-check');
        if (!btn) return;
        e.preventDefault();
        const dataStr = btn.getAttribute('data-check');
        if (!dataStr) return;

        try {
            const item = JSON.parse(dataStr);
            idInput.value = item.id || '';
            numberInput.value = item.check_number || '';
            voucherInput.value = item.voucher_number || '';
            bankInput.value = item.bank_name || '';
            accountInput.value = item.account_number || '';
            payeeInput.value = item.payee || '';
            amountInput.value = item.amount || '';
            prioritySelect.value = item.priority_status || 'Standard';
            issueDateInput.value = item.issue_date || '';
            checkDateInput.value = item.check_date || '';
            projectInput.value = item.project_name || '';
            districtSelect.value = item.project_district || '';
            categoryInput.value = item.category || 'Materials';
            statusSelect.value = item.status || 'funded';
            remarksInput.value = item.remarks || '';

            if (typeof populateModalCustomFields === 'function') {
                populateModalCustomFields(modal, item.custom_fields);
            }
            openModal('modalEditCheck');
        } catch (err) {
            console.error('Failed to parse check data:', err);
            showFlashBanner('danger', 'Error opening check editor.');
        }
    });

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const submitBtn = form.querySelector('button[type="submit"]');
        const origBtnHtml = submitBtn ? submitBtn.innerHTML : '';
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner"></span> Saving...';
        }

        const formData = new FormData(form);
        formData.append('ajax', '1');

        try {
            const response = await fetch('api/actions.php', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: new URLSearchParams(formData)
            });
            const result = await response.json();

            if (result.success) {
                closeModal('modalEditCheck');
                await refreshWorkspaceInPlace();
                showFlashBanner('success', result.message);
            } else {
                showModalAlert(modal, 'danger', result.message || 'Failed to update check.');
            }
        } catch (err) {
            console.error(err);
            showModalAlert(modal, 'danger', 'Connection error occurred while updating check.');
        } finally {
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = origBtnHtml;
            }
        }
    });
}

// ==========================================
// EDIT CASH REQUEST / EXPENSE MODAL CONTROLLER
// (Disbursement Report & Cash Requests)
// ==========================================
function initEditCashRequestModal() {
    const modal = document.getElementById('modalEditCashRequest');
    const form  = document.getElementById('formEditCashRequest');
    if (!modal || !form) return;

    const idInput        = document.getElementById('editCashId');
    const voucherInput   = document.getElementById('editCashVoucher');
    const dateInput      = document.getElementById('editCashDate');
    const reqInput       = document.getElementById('editCashRequester');
    const deptInput      = document.getElementById('editCashDept');
    const districtSelect = document.getElementById('editCashDistrict');
    const amountInput    = document.getElementById('editCashAmount');
    const statusSelect   = document.getElementById('editCashStatus');
    const purposeInput   = document.getElementById('editCashPurpose');

    document.addEventListener('click', (e) => {
        const btn = e.target.closest('.btn-edit-cash-request');
        if (!btn) return;
        e.preventDefault();
        const dataStr = btn.getAttribute('data-cash');
        if (!dataStr) return;

        try {
            const item = JSON.parse(dataStr);
            idInput.value = item.id || '';
            voucherInput.value = item.voucher_no || '';
            dateInput.value = item.request_date || '';
            reqInput.value = item.requested_by || '';
            deptInput.value = item.department_or_project || '';
            districtSelect.value = item.project_district || '';
            amountInput.value = item.amount || '';
            statusSelect.value = item.status || 'approved';
            purposeInput.value = item.purpose || '';

            if (typeof populateModalCustomFields === 'function') {
                populateModalCustomFields(modal, item.custom_fields);
            }
            openModal('modalEditCashRequest');
        } catch (err) {
            console.error('Failed to parse cash request data:', err);
            showFlashBanner('danger', 'Error opening cash expense editor.');
        }
    });

    form.addEventListener('submit', async (e) => {
        e.preventDefault();
        const submitBtn = form.querySelector('button[type="submit"]');
        const origBtnHtml = submitBtn ? submitBtn.innerHTML : '';
        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = '<span class="spinner"></span> Saving...';
        }

        const formData = new FormData(form);
        formData.append('ajax', '1');

        try {
            const response = await fetch('api/actions.php', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: new URLSearchParams(formData)
            });
            const result = await response.json();

            if (result.success) {
                closeModal('modalEditCashRequest');
                await refreshWorkspaceInPlace();
                showFlashBanner('success', result.message);
            } else {
                showModalAlert(modal, 'danger', result.message || 'Failed to update cash expense.');
            }
        } catch (err) {
            console.error(err);
            showModalAlert(modal, 'danger', 'Connection error occurred while updating cash expense.');
        } finally {
            if (submitBtn) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = origBtnHtml;
            }
        }
    });
}



async function executeFundAjax(checkId, chequeDate, btn) {
    const origBtnHtml = btn ? btn.innerHTML : 'Fund';
    if (btn) {
        btn.disabled = true;
        btn.innerHTML = 'Funding...';
    }

    try {
        const response = await fetch('api/actions.php', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/x-www-form-urlencoded',
                'X-Requested-With': 'XMLHttpRequest'
            },
            body: new URLSearchParams({
                action: 'fund_check',
                check_id: checkId,
                cheque_date: chequeDate,
                ajax: '1'
            })
        });
        const result = await response.json();
        if (result.success) {
            await refreshWorkspaceInPlace();
            showFlashBanner('success', result.message);
        } else {
            showFlashBanner('danger', result.message || 'Action failed.');
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = origBtnHtml;
            }
        }
    } catch (err) {
        console.error(err);
        showFlashBanner('danger', 'Network error.');
        if (btn) {
            btn.disabled = false;
            btn.innerHTML = origBtnHtml;
        }
    }
}

// ==========================================
// 1-CLICK ACTIONS (APPROVE CASH, ETC - Event Delegated)
// ==========================================
function initAjaxButtons() {
    if (window._ajaxBtnsBound) return;
    window._ajaxBtnsBound = true;

    // 1-Click Approve Cash Request
    document.addEventListener('click', async (e) => {
        const btn = e.target.closest('.btn-ajax-approve-cash');
        if (!btn) return;
        e.preventDefault();
        const reqId = btn.getAttribute('data-request-id');
        const voucher = btn.getAttribute('data-voucher');

        if (!confirm(`Approve cash release for Voucher ${voucher}?`)) {
            return;
        }

        const origBtnHtml = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = 'Approving...';

        try {
            const response = await fetch('api/actions.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: new URLSearchParams({
                    action: 'approve_cash_request',
                    request_id: reqId,
                    ajax: '1'
                })
            });

            const result = await response.json();
            if (result.success) {
                await refreshWorkspaceInPlace();
                showFlashBanner('success', result.message);
            } else {
                showFlashBanner('danger', result.message || 'Approval failed.');
                btn.disabled = false;
                btn.innerHTML = origBtnHtml;
            }
        } catch (err) {
            console.error(err);
            showFlashBanner('danger', 'Connection error occurred.');
            btn.disabled = false;
            btn.innerHTML = origBtnHtml;
        }
    });

    // Check Priority Quick Selector
    document.addEventListener('change', async (e) => {
        const select = e.target.closest('.check-priority-select');
        if (!select) return;
        const checkId = select.getAttribute('data-check-id');
        const newPriority = select.value;

        try {
            const response = await fetch('api/actions.php', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded',
                    'X-Requested-With': 'XMLHttpRequest'
                },
                body: new URLSearchParams({
                    action: 'update_check_priority',
                    check_id: checkId,
                    priority_status: newPriority,
                    ajax: '1'
                })
            });
            const result = await response.json();
            if (result.success) {
                showFlashBanner('success', result.message);
            } else {
                showFlashBanner('danger', result.message || 'Failed to update priority.');
            }
        } catch (err) {
            console.error(err);
        }
    });

    // Quick AJAX Review Voucher Button
    document.addEventListener('submit', async (e) => {
        const form = e.target.closest('.form-review-voucher');
        if (!form) return;
        e.preventDefault();
        const btn = form.querySelector('.btn-review-voucher');
        const origBtnHtml = btn ? btn.innerHTML : 'Review';
        if (btn) {
            btn.disabled = true;
            btn.innerHTML = 'Reviewing...';
        }

        const formData = new FormData(form);
        formData.append('ajax', '1');

        try {
            const response = await fetch('api/actions.php', {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: new URLSearchParams(formData)
            });
            const result = await response.json();
            if (result.success) {
                await refreshWorkspaceInPlace();
                showFlashBanner('success', result.message);
            } else {
                showFlashBanner('danger', result.message || 'Failed to review voucher.');
                if (btn) {
                    btn.disabled = false;
                    btn.innerHTML = origBtnHtml;
                }
            }
        } catch (err) {
            console.error(err);
            showFlashBanner('danger', 'Connection error occurred.');
            if (btn) {
                btn.disabled = false;
                btn.innerHTML = origBtnHtml;
            }
        }
    });
}

// ==========================================
// CASH REQUEST TABLE DYNAMIC FOOTER ROW
// ==========================================
function initCashTableFilteredTotal() {
    const tables = document.querySelectorAll('#cashRequestsTable, #pendingCashTable, #approvedCashTable');
    tables.forEach(table => {
        updateCashTableTotals(table);
    });
}

function updateCashTableTotals(table) {
    if (!table) return;
    const footerTotalEl = table.querySelector('.cash-filtered-total') || document.getElementById('cashFilteredTotal');
    if (!footerTotalEl) return;

    let total = 0;
    const rows = table.querySelectorAll('tbody tr');
    rows.forEach(row => {
        if (row.style.display !== 'none' && !row.classList.contains('empty-row')) {
            const amountCell = row.querySelector('.amount-col, [data-row-amount]');
            if (amountCell) {
                const amountVal = parseFloat(amountCell.getAttribute('data-row-amount') || amountCell.textContent.replace(/[^\d.-]/g, '')) || 0;
                total += amountVal;
            }
        }
    });

    footerTotalEl.textContent = '₱ ' + total.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

// ==========================================
// DYNAMIC REPORT COLUMN TOGGLES (Persistent across reloads)
// ==========================================
function initReportColumnToggles() {
    function getTableForPicker(dropdown) {
        // Find associated table by data-table-search or inside the nearest card/pane container
        const container = dropdown.closest('.excel-sheet-card, .tab-pane, .card') || dropdown.parentElement;
        if (container) {
            const searchInput = container.querySelector('[data-table-search]');
            if (searchInput) {
                const tableSel = searchInput.getAttribute('data-table-search');
                if (tableSel) {
                    const tbl = document.querySelector(tableSel);
                    if (tbl) return tbl;
                }
            }
            const tbl = container.querySelector('table.excel-table') || container.querySelector('table');
            if (tbl) return tbl;
        }
        return document.querySelector('table.excel-table');
    }

    function getStorageKey(dropdown, table) {
        const tableId = table && table.id ? table.id : 'default';
        const pageKey = window.location.pathname.split('/').pop() || 'page';
        return `aarcon_cols_${pageKey}_${tableId}`;
    }

    function closeAllPickers() {
        document.querySelectorAll('.col-picker-dropdown.active').forEach(d => {
            d.classList.remove('active');
            const parentCard = d.closest('.excel-sheet-card');
            if (parentCard) {
                parentCard.classList.remove('card-dropdown-active');
                parentCard.style.zIndex = '';
            }
        });
    }

    // 1. Column Pickers initialization & state restoration
    const pickerDropdowns = document.querySelectorAll('.col-picker-dropdown');
    pickerDropdowns.forEach(dropdown => {
        const table = getTableForPicker(dropdown);
        const storageKey = getStorageKey(dropdown, table);

        let savedPrefs = {};
        try {
            const raw = localStorage.getItem(storageKey);
            if (raw) {
                savedPrefs = JSON.parse(raw);
            }
        } catch (e) {
            savedPrefs = {};
        }

        const checkboxes = dropdown.querySelectorAll('[data-report-toggle]');
        checkboxes.forEach(cb => {
            const colKey = cb.getAttribute('data-report-toggle');
            if (!colKey) return;

            // Restore state from localStorage if user previously changed it
            if (savedPrefs[colKey] !== undefined) {
                cb.checked = Boolean(savedPrefs[colKey]);
            }

            function applyToggle() {
                const isVisible = cb.checked;
                // Scope hiding to the specific table, or document fallback
                const targetCols = (table || document).querySelectorAll(`.col-toggle-${colKey}`);
                targetCols.forEach(el => {
                    if (isVisible) {
                        el.style.display = '';
                        el.classList.remove('col-hidden');
                    } else {
                        el.style.display = 'none';
                        el.classList.add('col-hidden');
                    }
                });

                // Persist current state of all checkboxes in this picker to localStorage
                savedPrefs[colKey] = isVisible;
                try {
                    localStorage.setItem(storageKey, JSON.stringify(savedPrefs));
                } catch (e) {}
            }

            cb.addEventListener('change', applyToggle);

            // Immediately apply visibility on page load according to restored or default state
            const isVisible = cb.checked;
            const targetCols = (table || document).querySelectorAll(`.col-toggle-${colKey}`);
            targetCols.forEach(el => {
                if (isVisible) {
                    el.style.display = '';
                    el.classList.remove('col-hidden');
                } else {
                    el.style.display = 'none';
                    el.classList.add('col-hidden');
                }
            });
        });
    });

    // 2. Col Picker dropdown trigger buttons
    const pickerBtns = document.querySelectorAll('.btn-col-picker');
    pickerBtns.forEach(btn => {
        btn.addEventListener('click', (e) => {
            e.stopPropagation();
            const dropdown = btn.closest('.col-picker-dropdown');
            if (!dropdown) return;
            const wasActive = dropdown.classList.contains('active');
            
            // Close any currently active picker
            closeAllPickers();

            if (!wasActive) {
                dropdown.classList.add('active');
                const parentCard = dropdown.closest('.excel-sheet-card');
                if (parentCard) {
                    parentCard.classList.add('card-dropdown-active');
                    parentCard.style.zIndex = '9999';
                }
            }
        });
    });

    // 3. Reset All Buttons in pickers (restores default visibility and clears stored preference)
    const resetBtns = document.querySelectorAll('.col-picker-reset-btn');
    resetBtns.forEach(btn => {
        btn.addEventListener('click', (e) => {
            e.stopPropagation();
            const dropdown = btn.closest('.col-picker-dropdown');
            if (!dropdown) return;
            const table = getTableForPicker(dropdown);
            const storageKey = getStorageKey(dropdown, table);

            try {
                localStorage.removeItem(storageKey);
            } catch (e) {}

            const checkboxes = dropdown.querySelectorAll('[data-report-toggle]');
            checkboxes.forEach(cb => {
                cb.checked = true;
                const colKey = cb.getAttribute('data-report-toggle');
                const targetCols = (table || document).querySelectorAll(`.col-toggle-${colKey}`);
                targetCols.forEach(el => {
                    el.style.display = '';
                    el.classList.remove('col-hidden');
                });
            });
        });
    });

    // 4. Prevent click inside col-picker-menu from closing dropdown
    document.querySelectorAll('.col-picker-menu').forEach(menu => {
        menu.addEventListener('click', (e) => {
            e.stopPropagation();
        });
    });

    // 5. Global click outside listener & Escape key
    if (!window._colPickerGlobalBound) {
        window._colPickerGlobalBound = true;
        document.addEventListener('click', closeAllPickers);
        document.addEventListener('keydown', (e) => {
            if (e.key === 'Escape') {
                closeAllPickers();
            }
        });
    }
}


// ==========================================
// FLASH ALERT AUTO-DISMISS (5 SECONDS) & BANNER HELPERS
// ==========================================
let _flashDismissTimer = null;

function scheduleFlashAutoDismiss(alertEl, delayMs = 5000) {
    if (!alertEl) return;
    if (_flashDismissTimer) {
        clearTimeout(_flashDismissTimer);
    }
    _flashDismissTimer = setTimeout(() => {
        if (!document.body.contains(alertEl)) return;
        alertEl.style.transition = 'opacity 0.4s ease, transform 0.4s ease';
        alertEl.style.opacity = '0';
        alertEl.style.transform = 'translateY(-6px)';
        setTimeout(() => {
            if (alertEl.parentNode) {
                alertEl.remove();
            }
        }, 400);
    }, delayMs);
}

function initFlashAutoDismiss() {
    const flashAlert = document.getElementById('flashAlert');
    if (flashAlert) {
        scheduleFlashAutoDismiss(flashAlert, 5000);
    }
}

function showFlashBanner(type, message) {
    const main = document.querySelector('main.main-wrapper');
    if (!main) {
        showToast(type, message);
        return;
    }

    const existing = document.getElementById('flashAlert');
    if (existing) existing.remove();

    const alertEl = document.createElement('div');
    alertEl.className = `alert alert-${type}`;
    alertEl.id = 'flashAlert';

    const msgSpan = document.createElement('span');
    msgSpan.textContent = message;

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.style.cssText = 'background:none; border:none; color:inherit; cursor:pointer; font-weight:600;';
    closeBtn.innerHTML = '&times;';
    closeBtn.addEventListener('click', () => alertEl.remove());

    alertEl.appendChild(msgSpan);
    alertEl.appendChild(closeBtn);
    main.insertBefore(alertEl, main.firstChild);

    scheduleFlashAutoDismiss(alertEl, 5000);
}

function showModalAlert(modalEl, type, message) {
    if (!modalEl) {
        showFlashBanner(type, message);
        return;
    }
    const body = modalEl.querySelector('.modal-body');
    if (!body) {
        showFlashBanner(type, message);
        return;
    }

    const existing = body.querySelector('.modal-inline-alert');
    if (existing) existing.remove();

    const alertEl = document.createElement('div');
    alertEl.className = `alert alert-${type} modal-inline-alert`;
    alertEl.style.marginBottom = '0.9rem';

    const msgSpan = document.createElement('span');
    msgSpan.textContent = message;

    const closeBtn = document.createElement('button');
    closeBtn.type = 'button';
    closeBtn.style.cssText = 'background:none; border:none; color:inherit; cursor:pointer; font-weight:600;';
    closeBtn.innerHTML = '&times;';
    closeBtn.addEventListener('click', () => alertEl.remove());

    alertEl.appendChild(msgSpan);
    alertEl.appendChild(closeBtn);
    body.insertBefore(alertEl, body.firstChild);

    setTimeout(() => {
        if (!document.body.contains(alertEl)) return;
        alertEl.style.transition = 'opacity 0.4s ease';
        alertEl.style.opacity = '0';
        setTimeout(() => {
            if (alertEl.parentNode) alertEl.remove();
        }, 400);
    }, 5000);
}

// ==========================================
// IN-PLACE WORKSPACE REFRESH (NO PAGE RELOAD / NO REDIRECT HOME)
// ==========================================
function reinitDynamicUI() {
    initCheckSelection();
    initTableSearch();
    initCashTableFilteredTotal();
    initReportColumnToggles();
}

async function refreshWorkspaceInPlace() {
    const main = document.querySelector('main.main-wrapper');
    if (!main) return;

    // 1. Capture current UI state (scroll, active tab, CMS sub-tab, filter pills, search inputs)
    const scrollX = window.scrollX;
    const scrollY = window.scrollY;
    const activeTabBtn = document.querySelector('.tab-btn.active[data-tab]');
    const activeTabId = activeTabBtn ? activeTabBtn.getAttribute('data-tab') : null;
    const activeCmsBtn = document.querySelector('.cms-sub-tab.active[data-cms-target]');
    const activeCmsTarget = activeCmsBtn ? activeCmsBtn.getAttribute('data-cms-target') : null;
    const activeDdPill = document.querySelector('.filter-dd-cat.btn-primary[data-cat]');
    const activeDdCat = activeDdPill ? activeDdPill.getAttribute('data-cat') : null;
    const activeCfPill = document.querySelector('.filter-cf-mod.btn-primary[data-mod]');
    const activeCfMod = activeCfPill ? activeCfPill.getAttribute('data-mod') : null;

    const searchState = {};
    document.querySelectorAll('[data-table-search]').forEach(inp => {
        const key = inp.getAttribute('data-table-search');
        if (key && inp.value) {
            searchState[key] = inp.value;
        }
    });

    try {
        const res = await fetch(window.location.href, {
            method: 'GET',
            credentials: 'same-origin',
            cache: 'no-store',
            headers: { 'X-Requested-With': 'XMLHttpRequest' }
        });
        if (!res.ok) return;

        const html = await res.text();
        const parser = new DOMParser();
        const doc = parser.parseFromString(html, 'text/html');
        const newMain = doc.querySelector('main.main-wrapper');
        if (!newMain) return;

        // Remove inline scripts and any server-rendered flashAlert inside newMain before swapping
        newMain.querySelectorAll('script, #flashAlert').forEach(el => el.remove());

        // Preserve any active flash banner currently displayed
        const existingFlash = document.getElementById('flashAlert');

        main.innerHTML = newMain.innerHTML;
        if (existingFlash) {
            main.insertBefore(existingFlash, main.firstChild);
        }

        // Sync dynamic chrome (document title, sidebar brand/nav/user, topbar app name, next voucher #)
        if (doc.title) document.title = doc.title;

        const syncSelectors = [
            '.sidebar-title',
            '.breadcrumb-app',
            '.sidebar-nav',
            '.sidebar-footer'
        ];
        syncSelectors.forEach(sel => {
            const curEl = document.querySelector(sel);
            const freshEl = doc.querySelector(sel);
            if (curEl && freshEl) {
                curEl.innerHTML = freshEl.innerHTML;
            }
        });

        const freshVoucherInput = doc.getElementById('checkVoucherNumber');
        const curVoucherInput = document.getElementById('checkVoucherNumber');
        if (freshVoucherInput && curVoucherInput) {
            curVoucherInput.value = freshVoucherInput.value;
            curVoucherInput.defaultValue = freshVoucherInput.value;
        }

        // Sync footer modal projects catalog when projects are added/edited/deleted
        const freshCatalog = doc.getElementById('aarconProjectsCatalog');
        const curCatalog = document.getElementById('aarconProjectsCatalog');
        if (freshCatalog && curCatalog) {
            curCatalog.textContent = freshCatalog.textContent;
            window.dispatchEvent(new CustomEvent('aarcon:projects-updated'));
        }

        // Re-bind dynamic listeners on refreshed elements inside <main>
        reinitDynamicUI();

        // Restore active tab, CMS sub-tab, filter pills, and search queries seamlessly
        if (activeTabId) {
            const tabBtn = document.querySelector(`.tab-btn[data-tab="${activeTabId}"]`);
            if (tabBtn && !tabBtn.classList.contains('active')) {
                tabBtn.click();
            }
        }
        if (activeCmsTarget) {
            const cmsBtn = document.querySelector(`.cms-sub-tab[data-cms-target="${activeCmsTarget}"]`);
            if (cmsBtn && !cmsBtn.classList.contains('active')) {
                cmsBtn.click();
            }
        }
        if (activeDdCat && activeDdCat !== 'all') {
            const ddBtn = document.querySelector(`.filter-dd-cat[data-cat="${activeDdCat}"]`);
            if (ddBtn) ddBtn.click();
        }
        if (activeCfMod && activeCfMod !== 'all') {
            const cfBtn = document.querySelector(`.filter-cf-mod[data-mod="${activeCfMod}"]`);
            if (cfBtn) cfBtn.click();
        }
        Object.entries(searchState).forEach(([sel, val]) => {
            const inp = document.querySelector(`[data-table-search="${sel}"]`);
            if (inp) {
                inp.value = val;
                inp.dispatchEvent(new Event('input', { bubbles: true }));
            }
        });

        // Restore scroll position so page stays exactly where the user was
        window.scrollTo(scrollX, scrollY);
    } catch (err) {
        console.error('In-place workspace refresh failed:', err);
    }
}

// ==========================================
// UNIVERSAL SEAMLESS AJAX FORMS (NO PAGE RELOAD)
// ==========================================
function initAjaxForms() {
    if (window._ajaxFormsBound) return;
    window._ajaxFormsBound = true;

    const dedicatedFormIds = new Set([
        'formFundCheck',
        'formEditCheckDate',
        'formEditCollection',
        'formEditCheck',
        'formEditCashRequest',
        'formAddProject',
        'formEditProject',
        'formRecordPaymentModal',
        'formMarkReceived'
    ]);

    document.addEventListener('submit', async (e) => {
        if (e.defaultPrevented) return;

        const form = e.target;
        if (!form || form.tagName !== 'FORM') return;

        const actionAttr = form.getAttribute('action') || '';
        if (!actionAttr.includes('api/actions.php')) return;

        // Skip forms already handled by dedicated controllers
        if (dedicatedFormIds.has(form.id) || form.classList.contains('form-review-voucher')) return;

        // Allow login/logout to navigate normally
        const actionInput = form.querySelector('input[name="action"]');
        const actionVal = actionInput ? actionInput.value : '';
        if (actionVal === 'login' || actionVal === 'logout') return;

        e.preventDefault();

        const modalEl = form.closest('.modal-overlay');
        const submitBtn = e.submitter || form.querySelector('button[type="submit"]');
        const origBtnHtml = submitBtn ? submitBtn.innerHTML : '';

        if (submitBtn) {
            submitBtn.disabled = true;
            submitBtn.innerHTML = 'Saving...';
        }

        const formData = new FormData(form);
        formData.append('ajax', '1');

        try {
            const response = await fetch(actionAttr, {
                method: 'POST',
                headers: { 'X-Requested-With': 'XMLHttpRequest' },
                body: new URLSearchParams(formData)
            });
            const result = await response.json();

            if (result.success) {
                if (modalEl) {
                    closeModal(modalEl.id);
                    form.reset();
                }
                await refreshWorkspaceInPlace();
                showFlashBanner('success', result.message || 'Changes saved successfully.');
            } else {
                if (modalEl) {
                    showModalAlert(modalEl, 'danger', result.message || 'Action failed.');
                } else {
                    showFlashBanner('danger', result.message || 'Action failed.');
                }
            }
        } catch (err) {
            console.error(err);
            if (modalEl) {
                showModalAlert(modalEl, 'danger', 'Connection error occurred. Please try again.');
            } else {
                showFlashBanner('danger', 'Connection error occurred. Please try again.');
            }
        } finally {
            if (submitBtn && document.body.contains(submitBtn)) {
                submitBtn.disabled = false;
                submitBtn.innerHTML = origBtnHtml;
            }
        }
    });
}

// ==========================================
// EXCEL-STYLE CLICK-TO-EDIT CELLS
// ==========================================
function initExcelInlineEditing() {
    if (window._excelInlineBound) return;
    window._excelInlineBound = true;

    function getVisibleEditableCells(container) {
        const root = container || document;
        return Array.from(root.querySelectorAll('[data-inline-edit="1"]')).filter(el => {
            return el.offsetParent !== null && !el.closest('.col-hidden');
        });
    }

    function openInlineEditor(el) {
        if (!el || el.dataset.editing === '1') return;

        const moduleName = el.getAttribute('data-module');
        const recordId   = el.getAttribute('data-id');
        const field      = el.getAttribute('data-field');
        const type       = el.getAttribute('data-type') || 'text';
        const optionsKey = el.getAttribute('data-options') || '';
        const choicesStr = el.getAttribute('data-choices') || '';
        const originalVal = el.getAttribute('data-value') ?? '';
        const originalHtml = el.innerHTML;

        if (!moduleName || !recordId || !field) return;

        el.dataset.editing = '1';
        el.classList.add('inline-editing');

        let editor;
        if (type === 'select') {
            editor = document.createElement('select');
            editor.className = 'inline-cell-editor';

            let opts = [];
            if (optionsKey && window.AARCON_INLINE_OPTIONS && Array.isArray(window.AARCON_INLINE_OPTIONS[optionsKey])) {
                opts = window.AARCON_INLINE_OPTIONS[optionsKey].slice();
            } else if (choicesStr) {
                opts = [{ value: '', label: '-- Select --' }].concat(
                    choicesStr.split(',').map(s => s.trim()).filter(Boolean).map(s => ({ value: s, label: s }))
                );
            }

            const hasCurrent = opts.some(o => String(o.value) === String(originalVal));
            if (originalVal !== '' && !hasCurrent) {
                opts.unshift({ value: originalVal, label: originalVal });
            }

            opts.forEach(o => {
                const optEl = document.createElement('option');
                optEl.value = o.value;
                optEl.textContent = o.label;
                if (String(o.value) === String(originalVal)) {
                    optEl.selected = true;
                }
                editor.appendChild(optEl);
            });
        } else {
            editor = document.createElement('input');
            editor.type = (type === 'number' || type === 'date') ? type : 'text';
            editor.className = 'inline-cell-editor';
            if (type === 'number') {
                editor.step = '0.01';
                const allowZeroInline = ['deductions', 'deduction', 'net_amount', 'billing_on_process', 'net_collections'].includes(field);
                const maxInline = '999999999999.99';
                editor.min = (allowZeroInline || field === 'contract_amount') ? '0' : '0.01';
                editor.max = maxInline;
                editor.inputMode = 'decimal';
                if (!field.startsWith('cf:')) {
                    editor.setAttribute('data-money-input', '1');
                    if (allowZeroInline) {
                        editor.setAttribute('data-allow-zero', '1');
                    }
                    editor.setAttribute('data-inline-money', '1');
                }
            }
            editor.value = originalVal;
            if (editor.getAttribute('data-money-input') === '1') {
                editor.dataset.lastMoneyVal = originalVal;
            }
        }

        el.innerHTML = '';
        el.appendChild(editor);
        editor.focus();
        if (editor.tagName === 'INPUT' && (editor.type === 'text' || editor.type === 'number')) {
            try { editor.select(); } catch (err) {}
        }

        let finished = false;

        function cancelEdit() {
            if (finished) return;
            finished = true;
            delete el.dataset.editing;
            el.classList.remove('inline-editing', 'inline-saving');
            el.innerHTML = originalHtml;
        }

        async function commitEdit(moveDir = 0) {
            if (finished) return;
            finished = true;

            const newVal = String(editor.value ?? '').trim();
            const oldTrimmed = String(originalVal ?? '').trim();

            // Locate next/prev target cell coordinates before DOM refresh if Tab navigation requested
            let nextCellSelector = null;
            if (moveDir !== 0) {
                const table = el.closest('table');
                const cells = getVisibleEditableCells(table);
                const idx = cells.indexOf(el);
                const targetCell = (idx >= 0) ? cells[idx + moveDir] : null;
                if (targetCell) {
                    nextCellSelector = {
                        tableId: table && table.id ? table.id : null,
                        module: targetCell.getAttribute('data-module'),
                        id: targetCell.getAttribute('data-id'),
                        field: targetCell.getAttribute('data-field')
                    };
                }
            }

            // If unchanged, just restore without making an API call
            if (newVal === oldTrimmed) {
                delete el.dataset.editing;
                el.classList.remove('inline-editing');
                el.innerHTML = originalHtml;
                if (nextCellSelector) {
                    const scope = nextCellSelector.tableId ? document.getElementById(nextCellSelector.tableId) : document;
                    const nextEl = scope && scope.querySelector(
                        `[data-inline-edit="1"][data-module="${nextCellSelector.module}"][data-id="${nextCellSelector.id}"][data-field="${nextCellSelector.field}"]`
                    );
                    if (nextEl) openInlineEditor(nextEl);
                }
                return;
            }

            if (type === 'number' && !field.startsWith('cf:')) {
                const allowZero = ['deductions', 'deduction', 'net_amount', 'billing_on_process', 'net_collections'].includes(field);
                const maxAmt = 999999999999.99;
                const moneyCheck = validateMoneyValue(newVal, 'Amount', allowZero, maxAmt);
                if (!moneyCheck.valid) {
                    finished = false;
                    editor.style.borderColor = '#dc2626';
                    editor.focus();
                    showFlashBanner('danger', moneyCheck.error);
                    return;
                }
            }

            el.classList.add('inline-saving');
            editor.disabled = true;

            try {
                const response = await fetch('api/actions.php', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/x-www-form-urlencoded',
                        'X-Requested-With': 'XMLHttpRequest'
                    },
                    body: new URLSearchParams({
                        action: 'inline_update_cell',
                        module: moduleName,
                        record_id: recordId,
                        field: field,
                        value: newVal,
                        ajax: '1'
                    })
                });
                const result = await response.json();

                if (result.success) {
                    await refreshWorkspaceInPlace();
                    showFlashBanner('success', result.message || 'Cell updated.');

                    // Briefly highlight the updated cell
                    const updatedEl = document.querySelector(
                        `[data-inline-edit="1"][data-module="${moduleName}"][data-id="${recordId}"][data-field="${field}"]`
                    );
                    if (updatedEl) {
                        updatedEl.classList.add('inline-saved-flash');
                        setTimeout(() => updatedEl.classList.remove('inline-saved-flash'), 1200);
                    }

                    // If user pressed Tab / Shift+Tab, move straight to the next editable cell
                    if (nextCellSelector) {
                        const scope = nextCellSelector.tableId ? document.getElementById(nextCellSelector.tableId) : document;
                        const nextEl = scope && scope.querySelector(
                            `[data-inline-edit="1"][data-module="${nextCellSelector.module}"][data-id="${nextCellSelector.id}"][data-field="${nextCellSelector.field}"]`
                        );
                        if (nextEl) openInlineEditor(nextEl);
                    }
                } else {
                    delete el.dataset.editing;
                    el.classList.remove('inline-editing', 'inline-saving');
                    el.innerHTML = originalHtml;
                    showFlashBanner('danger', result.message || 'Failed to update cell.');
                }
            } catch (err) {
                console.error(err);
                delete el.dataset.editing;
                el.classList.remove('inline-editing', 'inline-saving');
                el.innerHTML = originalHtml;
                showFlashBanner('danger', 'Connection error while saving cell.');
            }
        }

        if (type === 'select') {
            editor.addEventListener('change', () => commitEdit(0));
            editor.addEventListener('blur', () => cancelEdit());
            editor.addEventListener('keydown', (ev) => {
                if (ev.key === 'Escape') {
                    ev.preventDefault();
                    cancelEdit();
                } else if (ev.key === 'Tab') {
                    ev.preventDefault();
                    commitEdit(ev.shiftKey ? -1 : 1);
                }
            });
        } else {
            editor.addEventListener('keydown', (ev) => {
                if (ev.key === 'Enter') {
                    ev.preventDefault();
                    commitEdit(0);
                } else if (ev.key === 'Escape') {
                    ev.preventDefault();
                    cancelEdit();
                } else if (ev.key === 'Tab') {
                    ev.preventDefault();
                    commitEdit(ev.shiftKey ? -1 : 1);
                }
            });
            editor.addEventListener('blur', () => commitEdit(0));
        }
    }

    document.addEventListener('click', (e) => {
        // Ignore clicks on interactive controls already inside a cell (buttons, links, inputs, selects)
        if (e.target.closest('button, a, input, select, textarea, form')) return;

        const editable = e.target.closest('[data-inline-edit="1"]');
        if (!editable) return;
        if (editable.dataset.editing === '1') return;

        e.stopPropagation();
        openInlineEditor(editable);
    });
}

// ==========================================
// DEDICATED PRINT STATEMENT LAUNCHER
// ==========================================
function openPrintReport(reportType) {
    const params = new URLSearchParams(window.location.search);
    params.set('type', reportType);

    // Ensure the currently active tab on tabbed pages is accurately forwarded
    const activeTabBtn = document.querySelector('.tab-btn.active[data-tab]');
    if (activeTabBtn && (reportType === 'checks' || reportType === 'cash_requests')) {
        const rawTab = activeTabBtn.getAttribute('data-tab') || '';
        const cleanTab = rawTab.replace(/^tab-/, '');
        if (cleanTab) {
            params.set('tab', cleanTab);
        }
    }

    const url = 'print_report.php?' + params.toString();
    window.open(url, '_blank');
}

// ==========================================
// TOAST NOTIFICATIONS
// ==========================================
function showToast(type, message) {
    const toast = document.createElement('div');
    toast.className = `alert alert-${type}`;
    toast.style.position = 'fixed';
    toast.style.bottom = '20px';
    toast.style.right = '20px';
    toast.style.zIndex = '3000';
    toast.style.boxShadow = 'var(--shadow-lg)';
    toast.style.maxWidth = '380px';
    const span = document.createElement('span');
    span.textContent = message == null ? '' : String(message);
    toast.appendChild(span);
    document.body.appendChild(toast);

    setTimeout(() => {
        toast.style.opacity = '0';
        toast.style.transition = 'opacity 0.5s ease';
        setTimeout(() => toast.remove(), 500);
    }, 3000);
}

function initConfirmForms() {
    if (window._confirmFormsBound) return;
    window._confirmFormsBound = true;

    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!form || form.tagName !== 'FORM') return;
        const msg = form.getAttribute('data-confirm');
        if (!msg) return;
        if (!window.confirm(msg)) {
            e.preventDefault();
            e.stopImmediatePropagation();
        }
    }, true);
}

// ==========================================
// MONEY / CASH INPUT VALIDATION
// ==========================================
function validateMoneyValue(rawVal, label = 'Amount', allowZero = false, maxAmount = 999999999999.99) {
    const cleaned = String(rawVal ?? '').trim().replace(/[,₱$\s]/g, '');
    if (cleaned === '') {
        return { valid: false, error: `${label} is required.` };
    }
    if (!/^(?:\d+(?:\.\d+)?|\.\d+)$/.test(cleaned)) {
        return { valid: false, error: `${label} must be a valid non-negative monetary number (e.g. 1500.00).` };
    }
    const dotIdx = cleaned.indexOf('.');
    if (dotIdx !== -1) {
        const decPart = cleaned.slice(dotIdx + 1).replace(/0+$/, '');
        if (decPart.length > 2) {
            return { valid: false, error: `${label} cannot have more than 2 decimal places (centavos).` };
        }
    }
    const num = parseFloat(cleaned);
    if (!Number.isFinite(num)) {
        return { valid: false, error: `${label} is out of valid numeric range.` };
    }
    if (num < 0) {
        return { valid: false, error: `${label} cannot be negative.` };
    }
    if (!allowZero && num <= 0) {
        return { valid: false, error: `${label} must be greater than ₱0.00 (minimum ₱0.01).` };
    }
    if (num > maxAmount) {
        return { valid: false, error: `${label} cannot exceed ₱ ${maxAmount.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}.` };
    }
    return { valid: true, value: Math.round(num * 100) / 100, error: '' };
}

function getMoneyInputMax(input) {
    const maxAttr = parseFloat(input.getAttribute('max') || '999999999999.99');
    return Number.isFinite(maxAttr) ? maxAttr : 999999999999.99;
}

function formatMoneyCommaPreview(rawVal) {
    const cleaned = String(rawVal ?? '').trim().replace(/[,₱$\s]/g, '');
    if (cleaned === '' || !/^(?:\d+(?:\.\d+)?|\.\d+)$/.test(cleaned)) {
        return '';
    }
    const num = parseFloat(cleaned);
    if (!Number.isFinite(num)) {
        return '';
    }
    return '₱ ' + num.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });
}

function updateMoneyCommaPreview(input, forceHide = false) {
    if (!input || input.getAttribute('data-inline-money') === '1') return;
    const group = input.closest('.form-group') || input.parentElement;
    if (!group) return;

    let previewEl = group.querySelector('.money-input-preview');
    if (forceHide) {
        if (previewEl) previewEl.style.display = 'none';
        return;
    }

    const formatted = formatMoneyCommaPreview(input.value);
    if (!formatted) {
        if (previewEl) previewEl.style.display = 'none';
        return;
    }

    if (!previewEl) {
        previewEl = document.createElement('small');
        previewEl.className = 'money-input-preview';
        previewEl.style.cssText = 'display:block; color:#0f766e; font-family:var(--font-mono); font-size:0.76rem; font-weight:700; margin-top:0.25rem;';
        const errEl = group.querySelector('.money-input-error');
        if (errEl) {
            group.insertBefore(previewEl, errEl);
        } else {
            group.appendChild(previewEl);
        }
    }
    previewEl.textContent = `Amount: ${formatted}`;
    previewEl.style.display = 'block';
}

function refreshFormMoneyPreviews(rootEl) {
    if (!rootEl || typeof rootEl.querySelectorAll !== 'function') return;
    rootEl.querySelectorAll('input[data-money-input="1"]').forEach(inp => {
        if (String(inp.value ?? '').trim() === '') {
            updateMoneyCommaPreview(inp, true);
            const group = inp.closest('.form-group') || inp.parentElement;
            const errEl = group ? group.querySelector('.money-input-error') : null;
            if (errEl) errEl.style.display = 'none';
            inp.setCustomValidity('');
            inp.style.borderColor = '';
        } else {
            validateMoneyInputEl(inp);
        }
    });
}

function showMoneyStopperNotice(input, message) {
    if (!input) return;
    if (input.getAttribute('data-inline-money') === '1') {
        input.style.borderColor = '#dc2626';
        return;
    }
    const group = input.closest('.form-group') || input.parentElement;
    if (!group) return;
    let errEl = group.querySelector('.money-input-error');
    if (!errEl) {
        errEl = document.createElement('small');
        errEl.className = 'money-input-error';
        errEl.style.cssText = 'display:block; color:#dc2626; font-size:0.74rem; font-weight:600; margin-top:0.25rem;';
        group.appendChild(errEl);
    }
    errEl.textContent = message;
    errEl.style.display = 'block';
    input.style.borderColor = '#dc2626';
}

function validateMoneyInputEl(input) {
    if (!input) return true;
    const raw = String(input.value ?? '').trim();
    const isRequired = input.hasAttribute('required');
    const allowZero = input.getAttribute('data-allow-zero') === '1';
    const maxAmt = getMoneyInputMax(input);

    const group = input.closest('.form-group') || input.parentElement;
    let errEl = group ? group.querySelector('.money-input-error') : null;

    if (raw === '' && !isRequired) {
        input.setCustomValidity('');
        input.style.borderColor = '';
        if (errEl) errEl.style.display = 'none';
        updateMoneyCommaPreview(input, true);
        return true;
    }

    const labelEl = group ? group.querySelector('.form-label') : null;
    const labelText = labelEl ? labelEl.textContent.replace('*', '').replace(/\(.*?\)/g, '').trim() : 'Amount';
    const res = validateMoneyValue(raw, labelText || 'Amount', allowZero, maxAmt);

    if (!res.valid) {
        input.setCustomValidity(res.error);
        showMoneyStopperNotice(input, res.error);
        updateMoneyCommaPreview(input, true);
        return false;
    }

    input.setCustomValidity('');
    input.style.borderColor = '';
    if (errEl) errEl.style.display = 'none';
    updateMoneyCommaPreview(input);
    return true;
}

function enforceMoneyInputStopper(input) {
    if (!input || input.readOnly || input.disabled) return;
    const raw = String(input.value ?? '');
    if (raw === '') {
        input.dataset.lastMoneyVal = '';
        updateMoneyCommaPreview(input, true);
        return;
    }

    const maxAmt = getMoneyInputMax(input);
    const maxLabel = '₱ ' + maxAmt.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

    // Strip any stray non-digit/non-dot characters and keep only the first decimal point
    let cleaned = raw.replace(/[^0-9.]/g, '');
    const dotIdx = cleaned.indexOf('.');
    let truncatedDecimals = false;
    if (dotIdx !== -1) {
        const intPart = cleaned.slice(0, dotIdx);
        let decPart = cleaned.slice(dotIdx + 1).replace(/\./g, '');
        if (decPart.length > 2) {
            decPart = decPart.slice(0, 2);
            truncatedDecimals = true;
        }
        cleaned = intPart + '.' + decPart;
    }

    if (cleaned !== raw) {
        input.value = cleaned;
        if (truncatedDecimals) {
            showMoneyStopperNotice(input, 'Stopped at 2 decimal places (centavos).');
        }
    }

    const num = parseFloat(cleaned);
    if (Number.isFinite(num) && num > maxAmt) {
        const prev = input.dataset.lastMoneyVal ?? '';
        const prevNum = parseFloat(prev);
        if (prev !== '' && Number.isFinite(prevNum) && prevNum <= maxAmt) {
            input.value = prev;
        } else {
            input.value = maxAmt.toFixed(2);
        }
        showMoneyStopperNotice(input, `Stopped: Maximum allowed amount is ${maxLabel}.`);
        updateMoneyCommaPreview(input);
        return;
    }

    input.dataset.lastMoneyVal = input.value;
    if (truncatedDecimals) {
        input.setCustomValidity('');
        updateMoneyCommaPreview(input);
        return;
    }
    validateMoneyInputEl(input);
}

function initMoneyInputValidation() {
    if (window._moneyValBound) return;
    window._moneyValBound = true;

    const isMoneyTarget = (el) => el && el.tagName === 'INPUT' && (el.getAttribute('data-money-input') === '1' || (el.classList.contains('inline-cell-editor') && el.type === 'number'));

    // Track initial good value on focus (e.g. when opening Edit modals)
    document.addEventListener('focusin', (e) => {
        const inp = e.target;
        if (!isMoneyTarget(inp)) return;
        inp.dataset.lastMoneyVal = inp.value || '';
        inp.dataset.hasTrailingDot = '0';
    });

    // Hard typing stopper: allow digits, single decimal point, navigation, and shortcuts only
    document.addEventListener('keydown', (e) => {
        const inp = e.target;
        if (!isMoneyTarget(inp) || inp.readOnly || inp.disabled) return;

        if (e.ctrlKey || e.metaKey || e.altKey) return;
        const navKeys = ['Backspace', 'Delete', 'Tab', 'Enter', 'Escape', 'ArrowLeft', 'ArrowRight', 'ArrowUp', 'ArrowDown', 'Home', 'End'];
        if (navKeys.includes(e.key)) {
            if (e.key === 'Backspace' || e.key === 'Delete') {
                inp.dataset.hasTrailingDot = '0';
            }
            return;
        }

        if (e.key.length === 1) {
            if (!/^[0-9.]$/.test(e.key)) {
                e.preventDefault();
                return;
            }
            const curVal = String(inp.value ?? '');
            if (e.key === '.') {
                if (curVal.includes('.') || inp.dataset.hasTrailingDot === '1') {
                    e.preventDefault();
                    return;
                }
                inp.dataset.hasTrailingDot = '1';
                return;
            }
            inp.dataset.hasTrailingDot = '0';

            // Stop typing a 3rd decimal digit when caret isn't replacing a selection
            const dotPos = curVal.indexOf('.');
            if (dotPos !== -1 && curVal.slice(dotPos + 1).length >= 2) {
                // Only block if input value is already 2 decimals and browser isn't replacing full selection
                if (inp.type !== 'text' || inp.selectionStart === inp.selectionEnd) {
                    // Let input stopper clamp/handle selection replacement cleanly if text was selected
                    if (inp.dataset.allSelected !== '1') {
                        // In number inputs, check via enforceMoneyInputStopper on input as safety net
                    }
                }
            }
        }
    });

    // Block invalid / over-limit / >2-decimal pastes immediately
    document.addEventListener('paste', (e) => {
        const inp = e.target;
        if (!isMoneyTarget(inp) || inp.readOnly || inp.disabled) return;

        const pasted = (e.clipboardData || window.clipboardData)?.getData('text') ?? '';
        const cleaned = pasted.trim().replace(/[,₱$\s]/g, '');
        const maxAmt = getMoneyInputMax(inp);
        const maxLabel = '₱ ' + maxAmt.toLocaleString('en-US', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

        if (!/^(?:\d+(?:\.\d{1,2})?|\.\d{1,2})$/.test(cleaned)) {
            e.preventDefault();
            showMoneyStopperNotice(inp, 'Stopped: Paste a valid positive amount with up to 2 decimal places.');
            return;
        }
        const num = parseFloat(cleaned);
        if (!Number.isFinite(num) || num > maxAmt) {
            e.preventDefault();
            showMoneyStopperNotice(inp, `Stopped: Pasted amount exceeds maximum (${maxLabel}).`);
            return;
        }

        e.preventDefault();
        inp.value = cleaned;
        inp.dataset.lastMoneyVal = cleaned;
        inp.dispatchEvent(new Event('input', { bubbles: true }));
    });

    // Real-time input stopper + validation + live comma preview sync
    document.addEventListener('input', (e) => {
        const inp = e.target;
        if (isMoneyTarget(inp)) {
            enforceMoneyInputStopper(inp);
            if (inp.form) {
                setTimeout(() => refreshFormMoneyPreviews(inp.form), 0);
            }
        }
    });

    // Sync auto-computed tax/net previews when tax mode buttons are clicked
    document.addEventListener('click', (e) => {
        const taxBtn = e.target.closest('.tax-mode-btn');
        if (taxBtn) {
            const form = taxBtn.closest('form');
            if (form) {
                setTimeout(() => refreshFormMoneyPreviews(form), 0);
            }
        }
    });

    // Clear stopper errors and comma previews when a form resets
    document.addEventListener('reset', (e) => {
        const form = e.target;
        if (!form || form.tagName !== 'FORM') return;
        form.querySelectorAll('.money-input-error, .money-input-preview').forEach(el => { el.style.display = 'none'; });
        form.querySelectorAll('input[data-money-input="1"]').forEach(inp => {
            inp.setCustomValidity('');
            inp.style.borderColor = '';
            inp.dataset.lastMoneyVal = '';
            inp.dataset.hasTrailingDot = '0';
        });
    });

    document.addEventListener('blur', (e) => {
        const inp = e.target;
        if (inp && inp.tagName === 'INPUT' && inp.getAttribute('data-money-input') === '1') {
            if (validateMoneyInputEl(inp) && !inp.readOnly && inp.value.trim() !== '') {
                const num = parseFloat(inp.value);
                if (Number.isFinite(num)) {
                    inp.value = num.toFixed(2);
                    inp.dataset.lastMoneyVal = inp.value;
                }
            }
        }
    }, true);

    // Capture-phase submit guard across all forms containing money inputs
    document.addEventListener('submit', (e) => {
        const form = e.target;
        if (!form || form.tagName !== 'FORM') return;
        const moneyInputs = form.querySelectorAll('input[data-money-input="1"]');
        if (moneyInputs.length === 0) return;

        let firstInvalid = null;
        moneyInputs.forEach(inp => {
            if (inp.disabled) return;
            if (!validateMoneyInputEl(inp) && !firstInvalid) {
                firstInvalid = inp;
            }
        });

        if (firstInvalid) {
            e.preventDefault();
            e.stopImmediatePropagation();
            const modalEl = form.closest('.modal-overlay');
            if (modalEl && typeof showModalAlert === 'function') {
                showModalAlert(modalEl, 'danger', firstInvalid.validationMessage || 'Please enter a valid monetary amount.');
            }
            firstInvalid.focus();
        }
    }, true);
}

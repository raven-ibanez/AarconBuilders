/**
 * Aarcon Builders ERP - Collections & Payments Interactive Controller
 *
 * Powers:
 *   1. New / Edit Project Modals (Manual VARCHAR(50) PROJECT ID, Public/Private/Manual Tax Toggle, non-zero-prefilled Deductions)
 *   2. Unified + Record Payment / Edit Payment Modal with Searchable Project Combobox & Inline Project Summary Strip
 *   3. Quick "Mark as Received" Confirmation Modal (required Date Received <= TODAY)
 *   4. Per-Project Payment History Pop-up Modal
 *   5. Horizontal Table Scroll Support (Shift+Wheel / Trackpad) on Excel Ledger Cards
 */

(function () {
    'use strict';

    function formatPeso(val) {
        const num = parseFloat(val);
        const safe = isNaN(num) ? 0 : (Math.abs(num) < 0.005 ? 0 : num);
        const sign = safe < 0 ? '-' : '';
        return sign + '₱ ' + Math.abs(safe).toLocaleString('en-US', {
            minimumFractionDigits: 2,
            maximumFractionDigits: 2
        });
    }

    function escapeHtml(str) {
        const div = document.createElement('div');
        div.textContent = str == null ? '' : String(str);
        return div.innerHTML;
    }

    function paymentStatusBadgeClass(status) {
        switch (status) {
            case 'Received': return 'badge-collected';
            case 'For Check Pickup': return 'badge-check-release';
            case 'On Hold': return 'badge-hold';
            case 'For Billing':
            default:
                return 'badge-processing';
        }
    }

    function formatDisplayDate(isoDate) {
        if (!isoDate) return '—';
        const parts = String(isoDate).split('-');
        if (parts.length !== 3) return isoDate;
        const months = ['Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'];
        const y = parseInt(parts[0], 10);
        const m = parseInt(parts[1], 10) - 1;
        const d = parseInt(parts[2], 10);
        if (isNaN(y) || isNaN(m) || isNaN(d) || m < 0 || m > 11) return isoDate;
        return `${months[m]} ${String(d).padStart(2, '0')}, ${y}`;
    }

    function getTodayIso(formEl) {
        if (formEl && formEl.getAttribute('data-today')) {
            return formEl.getAttribute('data-today');
        }
        const now = new Date();
        const y = now.getFullYear();
        const m = String(now.getMonth() + 1).padStart(2, '0');
        const d = String(now.getDate()).padStart(2, '0');
        return `${y}-${m}-${d}`;
    }

    function validateIsoCalendarDate(dateStr, minYear = 2000, maxYear = 2100) {
        if (!dateStr) return { valid: true, error: '' };
        const m = /^(\d{4})-(\d{2})-(\d{2})$/.exec(dateStr);
        if (!m) return { valid: false, error: 'Invalid date format. Expected YYYY-MM-DD.' };
        const y = parseInt(m[1], 10);
        const mo = parseInt(m[2], 10);
        const d = parseInt(m[3], 10);
        if (y < minYear || y > maxYear) {
            return { valid: false, error: `Date year (${y}) must be between ${minYear} and ${maxYear}.` };
        }
        const dt = new Date(y, mo - 1, d);
        if (dt.getFullYear() !== y || dt.getMonth() !== mo - 1 || dt.getDate() !== d) {
            return { valid: false, error: `Invalid calendar date (${dateStr}).` };
        }
        return { valid: true, error: '' };
    }

    function getProjectsCatalog() {
        const el = document.getElementById('aarconProjectsCatalog');
        if (!el) return [];
        try {
            const parsed = JSON.parse(el.textContent || '[]');
            return Array.isArray(parsed) ? parsed : [];
        } catch (err) {
            return [];
        }
    }

    function projectIdExistsInCatalog(projectId, excludeOriginalId = '') {
        const needle = String(projectId || '').trim().toLowerCase();
        const excl   = String(excludeOriginalId || '').trim().toLowerCase();
        if (!needle) return false;
        return getProjectsCatalog().some(p => {
            const pid = String(p.project_id || '').trim().toLowerCase();
            if (excl && pid === excl) return false;
            return pid === needle;
        });
    }

    // Track currently open Project History modal so saving/marking received updates it immediately
    let activeHistoryProjectId = null;

    // =========================================================================
    // 1. NEW & EDIT PROJECT MODALS (Manual PROJECT ID + Blank-Safe Deductions)
    // =========================================================================
    function bindProjectTaxForm(prefix) {
        const modal       = document.getElementById(prefix === 'add' ? 'modalAddProject' : 'modalEditProject');
        const form        = document.getElementById(prefix === 'add' ? 'formAddProject' : 'formEditProject');
        const idInput     = document.getElementById(`${prefix}ProjId`);
        const origIdInput = document.getElementById('editProjOriginalId');
        const idErrEl     = document.getElementById(`${prefix}ProjIdError`);
        const typeInput   = document.getElementById(`${prefix}ProjType`);
        const srcInput    = document.getElementById(`${prefix}ProjManualSource`);
        const amtInput    = document.getElementById(`${prefix}ProjContractAmt`);
        const dedInput    = document.getElementById(`${prefix}ProjDeductions`);
        const netInput    = document.getElementById(`${prefix}ProjNetAmt`);
        const errBox      = document.getElementById(`${prefix}ProjNetErrorBox`);
        const errEl       = document.getElementById(`${prefix}ProjNetError`);
        const submitBtn   = document.getElementById(prefix === 'add' ? 'btnSubmitAddProject' : 'btnSubmitEditProject');
        const toggleWrap  = document.querySelector(`.tax-mode-toggle[data-tax-toggle="${prefix}"]`);

        if (!form || !idInput || !typeInput || !amtInput || !dedInput || !netInput) return null;

        function setIdError(msg) {
            if (!idErrEl) return;
            if (msg) {
                idErrEl.textContent = msg;
                idErrEl.style.display = 'block';
                idInput.style.borderColor = '#dc2626';
            } else {
                idErrEl.textContent = '';
                idErrEl.style.display = 'none';
                idInput.style.borderColor = '';
            }
        }

        function validateProjectId() {
            const val = idInput.value.trim();
            if (!val) {
                setIdError('Project ID is required.');
                return false;
            }
            if (val.length > 50) {
                setIdError('Project ID cannot exceed 50 characters.');
                return false;
            }
            const excl = (prefix === 'edit' && origIdInput) ? origIdInput.value.trim() : '';
            if (projectIdExistsInCatalog(val, excl)) {
                setIdError(`Project ID "${val}" already exists. Please enter a unique Project ID.`);
                return false;
            }
            setIdError('');
            return true;
        }

        function setNetError(msg) {
            if (!errBox || !errEl) return;
            if (msg) {
                errEl.textContent = msg;
                errBox.style.display = 'block';
                netInput.style.borderColor = '#dc2626';
            } else {
                errEl.textContent = '';
                errBox.style.display = 'none';
                netInput.style.borderColor = '';
            }
        }

        function setMode(mode, recalculate = true) {
            typeInput.value = mode;
            if (toggleWrap) {
                toggleWrap.querySelectorAll('.tax-mode-btn').forEach(btn => {
                    btn.classList.toggle('active', btn.getAttribute('data-mode') === mode);
                });
            }

            const isManual = (mode === 'Manual');
            dedInput.readOnly = !isManual;
            netInput.readOnly = !isManual;
            dedInput.style.background = isManual ? '#ffffff' : 'var(--bg-subtle)';
            netInput.style.background = isManual ? '#ffffff' : 'var(--bg-subtle)';
            dedInput.placeholder = (mode === 'Private') ? 'No deductions (0%)' : 'Enter deductions';

            if (recalculate) {
                recalc('mode');
            } else {
                validateAmounts();
            }
        }

        function recalc(changedBy) {
            const mode = typeInput.value || 'Public';
            const rawContract = amtInput.value.trim();
            const contract = rawContract === '' ? NaN : parseFloat(rawContract);

            if (isNaN(contract) || contract <= 0) {
                if (mode !== 'Manual') {
                    dedInput.value = '';
                    netInput.value = '';
                }
                setNetError('');
                return;
            }

            if (mode === 'Public') {
                const ded = Math.round(((contract / 1.12) * 0.07) * 100) / 100;
                const net = Math.round((contract - ded) * 100) / 100;
                dedInput.value = ded > 0.001 ? ded.toFixed(2) : '';
                netInput.value = net.toFixed(2);
            } else if (mode === 'Private') {
                // Never auto-fill 0 or 0.00 into Deductions
                dedInput.value = '';
                netInput.value = contract.toFixed(2);
            } else {
                // Manual Input mode: never auto-inject 0 or 0.00 into an empty Deductions field
                if (changedBy === 'deductions') {
                    if (srcInput) srcInput.value = 'deductions';
                    const rawDed = dedInput.value.trim();
                    const ded = rawDed === '' ? 0 : (parseFloat(rawDed) || 0);
                    const net = Math.round((contract - ded) * 100) / 100;
                    netInput.value = net.toFixed(2);
                } else if (changedBy === 'net') {
                    if (srcInput) srcInput.value = 'net';
                    const rawNet = netInput.value.trim();
                    if (rawNet !== '') {
                        const net = parseFloat(rawNet);
                        if (!isNaN(net)) {
                            const ded = Math.round((contract - net) * 100) / 100;
                            dedInput.value = (ded > 0.001) ? ded.toFixed(2) : '';
                        }
                    }
                } else if (changedBy === 'contract' || changedBy === 'mode') {
                    const src = srcInput ? srcInput.value : 'net';
                    const rawDed = dedInput.value.trim();
                    const rawNet = netInput.value.trim();
                    if (src === 'deductions' || rawNet === '') {
                        const ded = rawDed === '' ? 0 : (parseFloat(rawDed) || 0);
                        netInput.value = Math.round((contract - ded) * 100) / 100 > 0
                            ? (Math.round((contract - ded) * 100) / 100).toFixed(2)
                            : '0.00';
                    } else {
                        const net = parseFloat(rawNet);
                        if (!isNaN(net)) {
                            const ded = Math.round((contract - net) * 100) / 100;
                            dedInput.value = (ded > 0.001) ? ded.toFixed(2) : '';
                        }
                    }
                }
            }

            validateAmounts();
        }

        function validateAmounts() {
            const contract = parseFloat(amtInput.value);
            const rawDed   = dedInput.value.trim();
            const ded      = rawDed === '' ? 0 : parseFloat(rawDed);
            const rawNet   = netInput.value.trim();
            const net      = rawNet === '' ? NaN : parseFloat(rawNet);

            if (amtInput.value.trim() !== '' && (isNaN(contract) || contract <= 0)) {
                setNetError('Contract Amount must be greater than zero.');
                return false;
            }
            if (rawDed !== '' && (isNaN(ded) || ded < 0)) {
                setNetError('Deductions cannot be negative.');
                return false;
            }
            if (!isNaN(net) && net < 0) {
                setNetError('Net Amount cannot be negative.');
                return false;
            }
            if (!isNaN(contract) && contract > 0 && !isNaN(net) && net > contract + 0.005) {
                setNetError(`Net Amount (${formatPeso(net)}) cannot be greater than Contract Amount (${formatPeso(contract)}).`);
                return false;
            }
            if (!isNaN(contract) && contract > 0 && !isNaN(ded) && ded > contract + 0.005) {
                setNetError(`Deductions (${formatPeso(ded)}) cannot exceed Contract Amount (${formatPeso(contract)}).`);
                return false;
            }
            setNetError('');
            return true;
        }

        if (toggleWrap) {
            toggleWrap.addEventListener('click', (e) => {
                const btn = e.target.closest('.tax-mode-btn[data-mode]');
                if (!btn) return;
                const mode = btn.getAttribute('data-mode');
                setMode(mode, true);
            });
        }

        idInput.addEventListener('input', validateProjectId);
        idInput.addEventListener('blur', validateProjectId);
        amtInput.addEventListener('input', () => recalc('contract'));
        dedInput.addEventListener('input', () => recalc('deductions'));
        netInput.addEventListener('input', () => recalc('net'));

        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            const idOk  = validateProjectId();
            const amtOk = validateAmounts();
            if (!idOk) {
                idInput.focus();
                return;
            }
            if (!amtOk) {
                netInput.focus();
                return;
            }

            const origHtml = submitBtn ? submitBtn.innerHTML : '';
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = 'Saving...';
            }

            const formData = new FormData(form);
            formData.append('ajax', '1');

            try {
                const res = await fetch('api/actions.php', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: new URLSearchParams(formData)
                });
                const result = await res.json();

                if (result.success) {
                    closeModal(modal.id);
                    if (prefix === 'add') {
                        form.reset();
                        dedInput.value = '';
                        netInput.value = '';
                        setIdError('');
                        setNetError('');
                        setMode('Public', false);
                    }
                    await refreshWorkspaceInPlace();
                    showFlashBanner('success', result.message);
                } else {
                    if (result.field === 'project_id') {
                        setIdError(result.message || 'Invalid Project ID.');
                        idInput.focus();
                    } else {
                        setNetError(result.message || 'Validation failed.');
                    }
                    showModalAlert(modal, 'danger', result.message || 'Failed to save project.');
                }
            } catch (err) {
                console.error(err);
                showModalAlert(modal, 'danger', 'Connection error occurred.');
            } finally {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = origHtml;
                }
            }
        });

        setMode('Public', false);
        dedInput.value = '';
        netInput.value = '';
        return { setMode, validateProjectId, validateAmounts, recalc, setIdError, setNetError };
    }

    let addProjectCtrl = null;
    let editProjectCtrl = null;

    // =========================================================================
    // 2. SEARCHABLE PROJECT COMBOBOX (Vanilla JS, Keyboard + Live Filter)
    // =========================================================================
    function createProjectCombobox(onSelectCallback) {
        const root       = document.getElementById('mpProjectCombobox');
        const hiddenId   = document.getElementById('mpProjectId');
        const inputEl    = document.getElementById('mpProjectComboInput');
        const clearBtn   = document.getElementById('mpProjectComboClear');
        const toggleBtn  = document.getElementById('mpProjectComboToggle');
        const menuEl     = document.getElementById('mpProjectComboMenu');
        const errEl      = document.getElementById('mpProjectIdError');

        if (!root || !hiddenId || !inputEl || !menuEl) return null;

        let isOpen = false;
        let activeIdx = -1;
        let filteredItems = [];

        function formatOptionDisplay(p) {
            return `[${p.project_id}] — ${p.project_name}`;
        }

        function setError(msg) {
            if (!errEl) return;
            if (msg) {
                errEl.textContent = msg;
                errEl.style.display = 'block';
                inputEl.style.borderColor = '#dc2626';
            } else {
                errEl.textContent = '';
                errEl.style.display = 'none';
                inputEl.style.borderColor = '';
            }
        }

        function updateClearBtn() {
            if (!clearBtn) return;
            clearBtn.style.display = (hiddenId.value || inputEl.value.trim()) ? 'inline-flex' : 'none';
        }

        function renderMenu(filterText = '') {
            const catalog = getProjectsCatalog();
            const q = String(filterText || '').trim().toLowerCase();

            filteredItems = catalog.filter(p => {
                if (!q) return true;
                const hay = `${p.project_id} ${p.project_name} ${p.contract_id || ''}`.toLowerCase();
                return hay.includes(q);
            });

            if (filteredItems.length === 0) {
                menuEl.innerHTML = catalog.length === 0
                    ? `<div class="combobox-empty">No projects yet. Create a project first.</div>`
                    : `<div class="combobox-empty">No matching projects found for &ldquo;${escapeHtml(filterText)}&rdquo;.</div>`;
                activeIdx = -1;
                return;
            }

            const curId = hiddenId.value;
            let html = '';
            filteredItems.forEach((p, idx) => {
                const isSel = (p.project_id === curId);
                const isAct = (idx === activeIdx);
                html += `
                    <div class="combobox-option ${isSel ? 'selected' : ''} ${isAct ? 'active' : ''}"
                        role="option" data-index="${idx}" data-project-id="${escapeHtml(p.project_id)}">
                        <div class="combobox-option-main">
                            <span class="combobox-option-id">${escapeHtml(p.project_id)}</span>
                            <span style="color:#94a3b8;">&mdash;</span>
                            <span class="combobox-option-name">${escapeHtml(p.project_name)}</span>
                        </div>
                        ${p.contract_id ? `<span class="combobox-option-sub">${escapeHtml(p.contract_id)}</span>` : ''}
                    </div>`;
            });
            menuEl.innerHTML = html;
        }

        function openMenu(filterText = '') {
            isOpen = true;
            root.classList.add('open');
            inputEl.setAttribute('aria-expanded', 'true');
            activeIdx = 0;
            renderMenu(filterText);
        }

        function closeMenu(restoreSelected = true) {
            isOpen = false;
            root.classList.remove('open');
            inputEl.setAttribute('aria-expanded', 'false');
            activeIdx = -1;

            if (restoreSelected) {
                if (hiddenId.value) {
                    const match = getProjectsCatalog().find(p => p.project_id === hiddenId.value);
                    if (match) {
                        inputEl.value = formatOptionDisplay(match);
                    }
                } else {
                    inputEl.value = '';
                }
            }
            updateClearBtn();
        }

        function selectProject(projectId, triggerCallback = true) {
            const pid = String(projectId || '').trim();
            if (!pid) {
                hiddenId.value = '';
                inputEl.value = '';
                setError('');
                updateClearBtn();
                if (triggerCallback && typeof onSelectCallback === 'function') {
                    onSelectCallback('', null);
                }
                return;
            }

            const match = getProjectsCatalog().find(p => p.project_id === pid) || null;
            hiddenId.value = pid;
            inputEl.value = match ? formatOptionDisplay(match) : `[${pid}]`;
            setError('');
            updateClearBtn();
            closeMenu(false);

            if (triggerCallback && typeof onSelectCallback === 'function') {
                onSelectCallback(pid, match);
            }
        }

        function highlightOption(idx) {
            if (filteredItems.length === 0) return;
            activeIdx = (idx + filteredItems.length) % filteredItems.length;
            const opts = menuEl.querySelectorAll('.combobox-option');
            opts.forEach((el, i) => {
                el.classList.toggle('active', i === activeIdx);
                if (i === activeIdx) {
                    el.scrollIntoView({ block: 'nearest' });
                }
            });
        }

        inputEl.addEventListener('focus', () => {
            // Select existing text so user can start typing immediately to filter
            inputEl.select();
            openMenu('');
        });

        inputEl.addEventListener('input', () => {
            const q = inputEl.value;
            // Clear hidden ID if user alters text until they pick an option
            if (hiddenId.value) {
                const match = getProjectsCatalog().find(p => p.project_id === hiddenId.value);
                if (!match || formatOptionDisplay(match) !== q) {
                    hiddenId.value = '';
                    if (typeof onSelectCallback === 'function') onSelectCallback('', null);
                }
            }
            openMenu(q);
            updateClearBtn();
        });

        inputEl.addEventListener('keydown', (e) => {
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                if (!isOpen) {
                    openMenu(inputEl.value === '' ? '' : (hiddenId.value ? '' : inputEl.value));
                } else {
                    highlightOption(activeIdx + 1);
                }
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                if (!isOpen) {
                    openMenu('');
                } else {
                    highlightOption(activeIdx - 1);
                }
            } else if (e.key === 'Enter') {
                if (isOpen && filteredItems.length > 0) {
                    e.preventDefault();
                    const pick = filteredItems[activeIdx >= 0 ? activeIdx : 0];
                    if (pick) selectProject(pick.project_id, true);
                }
            } else if (e.key === 'Escape') {
                if (isOpen) {
                    e.preventDefault();
                    e.stopPropagation();
                    closeMenu(true);
                }
            } else if (e.key === 'Tab') {
                if (isOpen) closeMenu(true);
            }
        });

        menuEl.addEventListener('mousedown', (e) => {
            const opt = e.target.closest('.combobox-option[data-project-id]');
            if (!opt) return;
            e.preventDefault();
            selectProject(opt.getAttribute('data-project-id'), true);
        });

        if (clearBtn) {
            clearBtn.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                selectProject('', true);
                inputEl.focus();
                openMenu('');
            });
        }

        if (toggleBtn) {
            toggleBtn.addEventListener('click', (e) => {
                e.preventDefault();
                e.stopPropagation();
                if (isOpen) {
                    closeMenu(true);
                } else {
                    inputEl.focus();
                    openMenu('');
                }
            });
        }

        document.addEventListener('click', (e) => {
            if (isOpen && !root.contains(e.target)) {
                closeMenu(true);
            }
        });

        window.addEventListener('aarcon:projects-updated', () => {
            if (isOpen) {
                renderMenu(hiddenId.value ? '' : inputEl.value);
            } else if (hiddenId.value) {
                const match = getProjectsCatalog().find(p => p.project_id === hiddenId.value);
                if (match) inputEl.value = formatOptionDisplay(match);
            }
        });

        return {
            selectProject,
            getValue: () => hiddenId.value.trim(),
            setError,
            focus: () => inputEl.focus(),
            closeMenu
        };
    }

    // =========================================================================
    // 3. UNIFIED + RECORD PAYMENT / EDIT PAYMENT MODAL
    // =========================================================================
    function initUnifiedRecordPaymentModal() {
        const modal        = document.getElementById('modalRecordPayment');
        const form         = document.getElementById('formRecordPaymentModal');
        if (!modal || !form || form.dataset.v2Bound === '1') return;
        form.dataset.v2Bound = '1';

        const titleEl      = document.getElementById('mpModalTitle');
        const actionInput  = document.getElementById('mpActionInput');
        const paymentIdInp = document.getElementById('mpPaymentId');
        const preservedExp = document.getElementById('mpPreservedExpectedDate');
        const summaryStrip = document.getElementById('mpProjectSummaryStrip');
        const bopInput     = document.getElementById('mpBillingOnProcess');
        const dedInput     = document.getElementById('mpDeductions');
        const netBox       = document.getElementById('mpNetPreviewBox');
        const netValEl     = document.getElementById('mpNetPreviewValue');
        const negNotice    = document.getElementById('mpNegativeNotice');
        const statusSelect = document.getElementById('mpStatus');
        const expGroup     = document.getElementById('mpExpectedDateGroup');
        const expInput     = document.getElementById('mpExpectedDate');
        const expPastWarn  = document.getElementById('mpExpectedPastWarn');
        const recGroup     = document.getElementById('mpDateReceivedGroup');
        const recInput     = document.getElementById('mpDateReceived');
        const recErrEl     = document.getElementById('mpDateReceivedError');
        const remarksInput = document.getElementById('mpRemarks');
        const overBox      = document.getElementById('mpOverCollectionBox');
        const overText     = document.getElementById('mpOverCollectionText');
        const overCheck    = document.getElementById('mpConfirmOverCollection');
        const submitBtn    = document.getElementById('btnSubmitRecordPaymentModal');

        let selectedProjectData = null;
        let editingOriginalReceivedNet = 0;

        function renderProjectSummary(p) {
            if (!summaryStrip) return;
            if (!p) {
                summaryStrip.style.display = 'none';
                return;
            }
            summaryStrip.style.display = 'grid';
            document.getElementById('mpSumContract').textContent  = formatPeso(p.contract_amount);
            document.getElementById('mpSumNet').textContent       = formatPeso(p.net_amount);
            document.getElementById('mpSumCollected').textContent = formatPeso(p.amount_collected);
            document.getElementById('mpSumBalance').textContent   = formatPeso(p.balance_collectible);
            document.getElementById('mpSumPct').textContent       = `${(parseFloat(p.percent_collected) || 0).toFixed(1)}%`;
        }

        async function loadSelectedProject(projectId, instantObj = null) {
            const pid = String(projectId || '').trim();
            if (!pid) {
                selectedProjectData = null;
                renderProjectSummary(null);
                recalcPaymentModal();
                return;
            }

            if (instantObj) {
                selectedProjectData = Object.assign({}, instantObj);
                renderProjectSummary(selectedProjectData);
                recalcPaymentModal();
            }

            try {
                const res = await fetch(`api/collections_lookup.php?action=project_details&project_id=${encodeURIComponent(pid)}`, {
                    credentials: 'same-origin',
                    cache: 'no-store'
                });
                const data = await res.json();
                if (data.success && data.project) {
                    selectedProjectData = data.project;
                    renderProjectSummary(selectedProjectData);
                    recalcPaymentModal();
                }
            } catch (err) {
                // Keep instant preview
            }
        }

        const combobox = createProjectCombobox((pid, obj) => {
            loadSelectedProject(pid, obj);
        });

        function syncDateFieldVisibility() {
            const st = statusSelect ? statusSelect.value : 'For Billing';
            const today = getTodayIso(form);

            if (st === 'Received') {
                if (expGroup) expGroup.style.display = 'none';
                if (recGroup) recGroup.style.display = 'block';
                if (recInput) {
                    recInput.required = true;
                    recInput.max = today;
                    if (!recInput.value) recInput.value = today;
                }
            } else {
                if (expGroup) expGroup.style.display = 'block';
                if (recGroup) recGroup.style.display = 'none';
                if (recInput) recInput.required = false;
                if (recErrEl) {
                    recErrEl.textContent = '';
                    recErrEl.style.display = 'none';
                }
            }
            checkDateWarnings();
            recalcPaymentModal();
        }

        function checkDateWarnings() {
            const today = getTodayIso(form);
            const st = statusSelect ? statusSelect.value : 'For Billing';

            if (st !== 'Received') {
                const expVal = expInput ? expInput.value : '';
                if (expPastWarn) {
                    expPastWarn.style.display = (expVal && expVal < today) ? 'block' : 'none';
                }
                return true;
            }

            const recVal = recInput ? recInput.value : '';
            if (!recVal) {
                if (recErrEl) {
                    recErrEl.textContent = 'Date Received is required when Status is Received.';
                    recErrEl.style.display = 'block';
                }
                return false;
            }
            const v = validateIsoCalendarDate(recVal, 2000, 2100);
            if (!v.valid) {
                if (recErrEl) {
                    recErrEl.textContent = v.error;
                    recErrEl.style.display = 'block';
                }
                return false;
            }
            if (recVal > today) {
                if (recErrEl) {
                    recErrEl.textContent = `Date Received cannot be a future date (max ${formatDisplayDate(today)}).`;
                    recErrEl.style.display = 'block';
                }
                return false;
            }
            if (recErrEl) {
                recErrEl.textContent = '';
                recErrEl.style.display = 'none';
            }
            return true;
        }

        function recalcPaymentModal() {
            const bop = bopInput && bopInput.value.trim() !== '' ? (parseFloat(bopInput.value) || 0) : 0;
            // Blank Deductions safely treated as 0.00 during live calculation without mutating the empty input
            const ded = dedInput && dedInput.value.trim() !== '' ? (parseFloat(dedInput.value) || 0) : 0;
            const netCol = Math.round((bop - ded) * 100) / 100;

            if (netValEl) {
                netValEl.textContent = formatPeso(netCol);
                netValEl.style.color = netCol < 0 ? '#dc2626' : '#15803d';
            }
            if (netBox) {
                if (netCol < 0) {
                    netBox.style.background = 'rgba(220, 38, 38, 0.06)';
                    netBox.style.borderColor = 'rgba(220, 38, 38, 0.28)';
                } else {
                    netBox.style.background = 'rgba(22, 163, 74, 0.06)';
                    netBox.style.borderColor = 'rgba(22, 163, 74, 0.22)';
                }
            }
            if (negNotice) {
                negNotice.style.display = (netCol < -0.001) ? 'block' : 'none';
            }

            if (overBox && overText) {
                const st = statusSelect ? statusSelect.value : 'For Billing';
                if (st === 'Received' && selectedProjectData) {
                    const netAmt = parseFloat(selectedProjectData.net_amount) || 0;
                    const baseCollected = (parseFloat(selectedProjectData.amount_collected) || 0) - editingOriginalReceivedNet;
                    const projected = Math.round((baseCollected + netCol) * 100) / 100;
                    if (netAmt > 0 && projected > netAmt + 0.005) {
                        const overage = Math.round((projected - netAmt) * 100) / 100;
                        overText.textContent = `Marking this entry (${formatPeso(netCol)}) as Received pushes AMOUNT COLLECTED to ${formatPeso(projected)}, exceeding NET AMOUNT (${formatPeso(netAmt)}) by ${formatPeso(overage)}.`;
                        overBox.style.display = 'block';
                    } else {
                        overBox.style.display = 'none';
                        if (overCheck) overCheck.checked = false;
                    }
                } else {
                    overBox.style.display = 'none';
                    if (overCheck) overCheck.checked = false;
                }
            }
        }

        if (bopInput) bopInput.addEventListener('input', recalcPaymentModal);
        if (dedInput) dedInput.addEventListener('input', recalcPaymentModal);
        if (statusSelect) statusSelect.addEventListener('change', syncDateFieldVisibility);
        if (expInput) expInput.addEventListener('change', checkDateWarnings);
        if (recInput) recInput.addEventListener('change', checkDateWarnings);

        window.openRecordPaymentModal = function (opts = {}) {
            const existingAlert = modal.querySelector('.modal-inline-alert');
            if (existingAlert) existingAlert.remove();

            if (opts.mode === 'edit' && opts.payment) {
                const pay = opts.payment;
                if (titleEl) titleEl.textContent = 'Edit Payment';
                if (actionInput) actionInput.value = 'edit_payment';
                if (paymentIdInp) paymentIdInp.value = pay.payment_id || '';
                if (bopInput) bopInput.value = (parseFloat(pay.billing_on_process) || 0).toFixed(2);
                // Never pre-fill Deductions with 0 or 0.00
                const payDed = parseFloat(pay.deductions) || 0;
                if (dedInput) dedInput.value = (payDed > 0.001) ? payDed.toFixed(2) : '';
                if (statusSelect) statusSelect.value = pay.status || 'For Billing';
                if (expInput) expInput.value = pay.expected_date_of_collection || '';
                if (preservedExp) preservedExp.value = pay.expected_date_of_collection || '';
                if (recInput) recInput.value = pay.date_received || '';
                if (remarksInput) remarksInput.value = pay.remarks || '';
                if (overCheck) overCheck.checked = Boolean(Number(pay.over_collection_confirmed));
                editingOriginalReceivedNet = (pay.status === 'Received') ? (parseFloat(pay.net_collection) || 0) : 0;
                if (submitBtn) submitBtn.textContent = 'Update Payment';

                if (combobox) combobox.selectProject(String(pay.project_id || ''), true);
            } else {
                form.reset();
                if (titleEl) titleEl.textContent = 'Record Payment';
                if (actionInput) actionInput.value = 'add_payment';
                if (paymentIdInp) paymentIdInp.value = '';
                if (preservedExp) preservedExp.value = '';
                if (bopInput) bopInput.value = '';
                // Always leave Deductions blank by default (never pre-fill 0)
                if (dedInput) dedInput.value = '';
                if (statusSelect) statusSelect.value = opts.status || 'For Billing';
                if (overCheck) overCheck.checked = false;
                editingOriginalReceivedNet = 0;
                if (submitBtn) submitBtn.textContent = 'Save Payment';

                if (combobox) combobox.selectProject(opts.projectId ? String(opts.projectId) : '', true);
            }

            syncDateFieldVisibility();
            openModal('modalRecordPayment');
        };

        form.addEventListener('submit', async (e) => {
            e.preventDefault();

            const pid = combobox ? combobox.getValue() : '';
            if (!pid) {
                if (combobox) {
                    combobox.setError('Please select an existing Project ID and Project Name.');
                    combobox.focus();
                }
                showModalAlert(modal, 'danger', 'A payment must be linked to an existing Project ID and Project Name.');
                return;
            }

            const bop = parseFloat(bopInput ? bopInput.value : '');
            const rawDed = dedInput ? dedInput.value.trim() : '';
            const ded = rawDed === '' ? 0 : parseFloat(rawDed);

            if (isNaN(bop) || bop < 0) {
                showModalAlert(modal, 'danger', 'BILLING ON PROCESS must be a valid non-negative number.');
                return;
            }
            if (rawDed !== '' && (isNaN(ded) || ded < 0)) {
                showModalAlert(modal, 'danger', 'DEDUCTIONS cannot be negative.');
                return;
            }

            const st = statusSelect ? statusSelect.value : 'For Billing';
            if (st === 'Received') {
                if (!checkDateWarnings()) {
                    if (recInput) recInput.focus();
                    return;
                }
            } else if (expInput && expInput.value) {
                const vExp = validateIsoCalendarDate(expInput.value, 2000, 2100);
                if (!vExp.valid) {
                    showModalAlert(modal, 'danger', `Expected Date of Collection: ${vExp.error}`);
                    return;
                }
            }

            if (overBox && overBox.style.display !== 'none' && overCheck && !overCheck.checked) {
                showModalAlert(modal, 'warning', 'Please confirm the over-collection warning checkbox to proceed.');
                overCheck.focus();
                return;
            }

            const origHtml = submitBtn ? submitBtn.innerHTML : '';
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = 'Saving...';
            }

            const formData = new FormData(form);
            if (st === 'Received' && preservedExp && preservedExp.value && !formData.get('expected_date_of_collection')) {
                formData.set('expected_date_of_collection', preservedExp.value);
            }
            formData.append('ajax', '1');

            try {
                const res = await fetch('api/actions.php', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: new URLSearchParams(formData)
                });
                const result = await res.json();

                if (result.success) {
                    closeModal('modalRecordPayment');
                    await refreshWorkspaceInPlace();
                    if (activeHistoryProjectId && document.getElementById('modalProjectHistory')?.classList.contains('active')) {
                        await window.openProjectHistoryModal(activeHistoryProjectId);
                    }
                    showFlashBanner('success', result.message);
                } else if (result.requires_confirmation) {
                    if (overBox && overText) {
                        overText.textContent = result.message;
                        overBox.style.display = 'block';
                    }
                    showModalAlert(modal, 'warning', result.message);
                } else {
                    showModalAlert(modal, 'danger', result.message || 'Failed to save payment.');
                }
            } catch (err) {
                console.error(err);
                showModalAlert(modal, 'danger', 'Connection error occurred.');
            } finally {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = origHtml;
                }
            }
        });
    }

    // =========================================================================
    // 4. QUICK "MARK AS RECEIVED" CONFIRMATION MODAL
    // =========================================================================
    function initMarkReceivedModal() {
        const modal     = document.getElementById('modalMarkReceived');
        const form      = document.getElementById('formMarkReceived');
        if (!modal || !form || form.dataset.v2Bound === '1') return;
        form.dataset.v2Bound = '1';

        const payIdInp  = document.getElementById('mrPaymentId');
        const dateInp   = document.getElementById('mrDateReceived');
        const dateErr   = document.getElementById('mrDateError');
        const negNotice = document.getElementById('mrNegativeNotice');
        const overBox   = document.getElementById('mrOverCollectionBox');
        const overText  = document.getElementById('mrOverCollectionText');
        const overChk   = document.getElementById('mrConfirmOverCollection');
        const submitBtn = document.getElementById('btnConfirmMarkReceived');

        function validateMrDate() {
            const today = getTodayIso(form);
            const val = dateInp ? dateInp.value : '';
            if (!val) {
                if (dateErr) { dateErr.textContent = 'Date Received is required.'; dateErr.style.display = 'block'; }
                return false;
            }
            const v = validateIsoCalendarDate(val, 2000, 2100);
            if (!v.valid) {
                if (dateErr) { dateErr.textContent = v.error; dateErr.style.display = 'block'; }
                return false;
            }
            if (val > today) {
                if (dateErr) { dateErr.textContent = `Date Received cannot be a future date (max ${formatDisplayDate(today)}).`; dateErr.style.display = 'block'; }
                return false;
            }
            if (dateErr) { dateErr.textContent = ''; dateErr.style.display = 'none'; }
            return true;
        }

        if (dateInp) dateInp.addEventListener('change', validateMrDate);

        window.openMarkReceivedModal = function (pay) {
            const existingAlert = modal.querySelector('.modal-inline-alert');
            if (existingAlert) existingAlert.remove();

            const today = getTodayIso(form);
            const bop = parseFloat(pay.billing_on_process) || 0;
            const ded = parseFloat(pay.deductions) || 0;
            const netCol = Math.round((bop - ded) * 100) / 100;

            if (payIdInp) payIdInp.value = pay.payment_id || '';
            document.getElementById('mrProjectCode').textContent = pay.project_id || '-';
            document.getElementById('mrProjectName').textContent = pay.project_name || '-';
            document.getElementById('mrRemarksText').textContent = pay.remarks || '—';
            document.getElementById('mrBillingAmt').textContent  = formatPeso(bop);
            document.getElementById('mrDeductionsAmt').textContent = formatPeso(ded);
            const netEl = document.getElementById('mrNetColAmt');
            if (netEl) {
                netEl.textContent = formatPeso(netCol);
                netEl.style.color = netCol < 0 ? '#dc2626' : '#16a34a';
            }
            if (negNotice) negNotice.style.display = netCol < -0.001 ? 'block' : 'none';

            if (dateInp) {
                dateInp.value = today;
                dateInp.max = today;
            }
            if (dateErr) { dateErr.textContent = ''; dateErr.style.display = 'none'; }
            if (overBox) overBox.style.display = 'none';
            if (overChk) overChk.checked = false;

            openModal('modalMarkReceived');
        };

        form.addEventListener('submit', async (e) => {
            e.preventDefault();
            if (!validateMrDate()) {
                if (dateInp) dateInp.focus();
                return;
            }

            if (overBox && overBox.style.display !== 'none' && overChk && !overChk.checked) {
                showModalAlert(modal, 'warning', 'Please confirm the over-collection warning checkbox to proceed.');
                overChk.focus();
                return;
            }

            const origHtml = submitBtn ? submitBtn.innerHTML : '';
            if (submitBtn) {
                submitBtn.disabled = true;
                submitBtn.innerHTML = 'Confirming...';
            }

            const formData = new FormData(form);
            formData.append('ajax', '1');

            try {
                const res = await fetch('api/actions.php', {
                    method: 'POST',
                    headers: { 'X-Requested-With': 'XMLHttpRequest' },
                    body: new URLSearchParams(formData)
                });
                const result = await res.json();

                if (result.success) {
                    closeModal('modalMarkReceived');
                    await refreshWorkspaceInPlace();
                    if (activeHistoryProjectId && document.getElementById('modalProjectHistory')?.classList.contains('active')) {
                        await window.openProjectHistoryModal(activeHistoryProjectId);
                    }
                    showFlashBanner('success', result.message);
                } else if (result.requires_confirmation) {
                    if (overBox && overText) {
                        overText.textContent = result.message;
                        overBox.style.display = 'block';
                    }
                    showModalAlert(modal, 'warning', result.message);
                } else {
                    showModalAlert(modal, 'danger', result.message || 'Failed to mark payment as received.');
                }
            } catch (err) {
                console.error(err);
                showModalAlert(modal, 'danger', 'Connection error occurred.');
            } finally {
                if (submitBtn) {
                    submitBtn.disabled = false;
                    submitBtn.innerHTML = origHtml;
                }
            }
        });
    }

    // =========================================================================
    // 5. PER-PROJECT PAYMENT HISTORY POP-UP MODAL
    // =========================================================================
    window.openProjectHistoryModal = async function (projectId) {
        const modal  = document.getElementById('modalProjectHistory');
        const codeEl = document.getElementById('phProjectCode');
        const nameEl = document.getElementById('phProjectName');
        const bodyEl = document.getElementById('phBody');
        const addBtn = document.getElementById('phRecordPaymentBtn');

        if (!modal || !bodyEl) return;

        activeHistoryProjectId = String(projectId);
        if (codeEl) codeEl.textContent = String(projectId);
        if (nameEl) nameEl.textContent = 'Payment History';
        bodyEl.innerHTML = '<div style="text-align:center; padding:2rem; color:var(--text-muted);">Loading...</div>';

        if (addBtn) {
            addBtn.onclick = () => {
                window.openRecordPaymentModal({ mode: 'add', projectId: String(projectId) });
            };
        }

        openModal('modalProjectHistory');

        try {
            const res = await fetch(`api/collections_lookup.php?action=project_details&project_id=${encodeURIComponent(projectId)}`, {
                credentials: 'same-origin',
                cache: 'no-store'
            });
            const data = await res.json();
            if (!data.success || !data.project) {
                bodyEl.innerHTML = `<div class="alert alert-danger">${escapeHtml(data.message || 'Project not found.')}</div>`;
                return;
            }

            const p = data.project;
            const payments = data.payments || [];

            if (codeEl) codeEl.textContent = p.project_id;
            if (nameEl) nameEl.textContent = p.project_name;

            let html = `
                <div class="project-summary-strip" style="margin-top:0; margin-bottom:1.1rem;">
                    <div class="project-summary-cell">
                        <span>CONTRACT AMOUNT</span>
                        <strong>${formatPeso(p.contract_amount)}</strong>
                    </div>
                    <div class="project-summary-cell">
                        <span>NET AMOUNT</span>
                        <strong style="color:#dc2626;">${formatPeso(p.net_amount)}</strong>
                    </div>
                    <div class="project-summary-cell">
                        <span>AMOUNT COLLECTED</span>
                        <strong style="color:#16a34a;">${formatPeso(p.amount_collected)}</strong>
                    </div>
                    <div class="project-summary-cell">
                        <span>BALANCE COLLECTIBLE</span>
                        <strong style="color:${p.balance_collectible < 0 ? '#dc2626' : '#d97706'};">${formatPeso(p.balance_collectible)}</strong>
                    </div>
                    <div class="project-summary-cell">
                        <span>% Collected</span>
                        <strong>${(parseFloat(p.percent_collected) || 0).toFixed(1)}%</strong>
                    </div>
                </div>`;

            if (payments.length === 0) {
                html += `<div class="empty-state" style="padding: 1.5rem 1rem;">No payment entries recorded for this project yet.</div>`;
            } else {
                html += `
                <div class="table-responsive" style="border:1px solid #e2e8f0; border-radius:10px;">
                    <table class="excel-table" style="font-size:0.78rem;">
                        <thead>
                            <tr>
                                <th class="excel-num">BILLING ON PROCESS</th>
                                <th class="excel-num">DEDUCTIONS</th>
                                <th class="excel-num">NET COLLECTION</th>
                                <th>REMARKS</th>
                                <th style="text-align:center;">STATUS</th>
                                <th style="text-align:center;">Expected Date / Date Received</th>
                                <th style="text-align:center;">ACTION</th>
                            </tr>
                        </thead>
                        <tbody>`;

                payments.forEach(pay => {
                    const isRec = pay.status === 'Received';
                    const payJson = escapeHtml(JSON.stringify(pay));
                    const netVal = parseFloat(pay.net_collection) || 0;
                    const dateCell = isRec
                        ? `<span class="date-received-pill">Received: ${escapeHtml(formatDisplayDate(pay.date_received))}</span>` +
                          (pay.expected_date_of_collection ? `<div style="font-size:0.65rem; color:#64748b; margin-top:2px;">Expected: ${escapeHtml(formatDisplayDate(pay.expected_date_of_collection))}</div>` : '')
                        : (pay.expected_date_of_collection
                            ? `<span class="expected-date-pill">Expected: ${escapeHtml(formatDisplayDate(pay.expected_date_of_collection))}</span>`
                            : '<span style="color:#94a3b8;">&mdash;</span>');

                    html += `
                        <tr>
                            <td class="excel-num" style="font-weight:700;">${formatPeso(pay.billing_on_process)}</td>
                            <td class="excel-num" style="color:${pay.deductions > 0 ? '#dc2626' : '#64748b'};">${pay.deductions > 0 ? formatPeso(pay.deductions) : '&mdash;'}</td>
                            <td class="excel-num" style="font-weight:800; color:${netVal < 0 ? '#dc2626' : '#15803d'};">${formatPeso(netVal)}</td>
                            <td>
                                <span style="font-weight:600; color:#0f172a;">${escapeHtml(pay.remarks || '—')}</span>
                            </td>
                            <td style="text-align:center;">
                                <span class="badge ${paymentStatusBadgeClass(pay.status)}" style="font-size:0.66rem;">${escapeHtml(pay.status)}</span>
                            </td>
                            <td style="text-align:center;">${dateCell}</td>
                            <td style="text-align:center; white-space:nowrap;">
                                ${!isRec ? `<button type="button" class="btn btn-success btn-sm btn-mark-received" style="padding:2px 7px; font-size:0.7rem;" data-payment="${payJson}">Mark as Received</button> ` : ''}
                                <button type="button" class="btn btn-outline btn-sm btn-edit-payment" style="padding:2px 7px; font-size:0.7rem;" data-payment="${payJson}">Edit</button>
                                <button type="button" class="btn btn-outline btn-sm btn-delete-payment-ajax" style="padding:2px 7px; font-size:0.7rem; color:#dc2626; border-color:#fecaca;" data-payment-id="${pay.payment_id}">Delete</button>
                            </td>
                        </tr>`;
                });

                html += `
                        </tbody>
                    </table>
                </div>`;
            }

            bodyEl.innerHTML = html;
        } catch (err) {
            console.error(err);
            bodyEl.innerHTML = '<div class="alert alert-danger">Failed to load project history.</div>';
        }
    };

    // =========================================================================
    // 6. HORIZONTAL SCROLL SUPPORT (Shift + Wheel & Trackpad) ON EXCEL TABLES
    // =========================================================================
    function initHorizontalTableScroll() {
        if (window._horizScrollBound) return;
        window._horizScrollBound = true;

        document.addEventListener('wheel', (e) => {
            const container = e.target.closest('.excel-sheet-card .table-responsive');
            if (!container) return;
            if (container.scrollWidth <= container.clientWidth) return;

            // Shift + vertical mouse wheel scrolls table smoothly horizontally
            if (e.shiftKey && Math.abs(e.deltaY) > 0) {
                e.preventDefault();
                container.scrollLeft += e.deltaY;
            }
        }, { passive: false });
    }

    // =========================================================================
    // 7. GLOBAL DELEGATED TRIGGERS
    // =========================================================================
    function bindGlobalTriggers() {
        if (window._collectionsV2Bound) return;
        window._collectionsV2Bound = true;

        document.addEventListener('click', async (e) => {
            // Reset Add Project modal cleanly when opened
            const addProjTrigger = e.target.closest('[data-open-modal="modalAddProject"]');
            if (addProjTrigger && addProjectCtrl) {
                const form = document.getElementById('formAddProject');
                const modal = document.getElementById('modalAddProject');
                const existingAlert = modal?.querySelector('.modal-inline-alert');
                if (existingAlert) existingAlert.remove();
                if (form) form.reset();
                const dedInp = document.getElementById('addProjDeductions');
                const netInp = document.getElementById('addProjNetAmt');
                if (dedInp) dedInp.value = '';
                if (netInp) netInp.value = '';
                addProjectCtrl.setIdError('');
                addProjectCtrl.setNetError('');
                addProjectCtrl.setMode('Public', false);
            }

            // 1. Open "+ Record Payment" modal
            const openPayBtn = e.target.closest('.btn-open-record-payment');
            if (openPayBtn) {
                e.preventDefault();
                const pid = openPayBtn.getAttribute('data-project-id') || '';
                if (typeof window.openRecordPaymentModal === 'function') {
                    window.openRecordPaymentModal({ mode: 'add', projectId: pid });
                }
                return;
            }

            // 2. Open "Edit Payment" modal
            const editPayBtn = e.target.closest('.btn-edit-payment');
            if (editPayBtn) {
                e.preventDefault();
                try {
                    const pay = JSON.parse(editPayBtn.getAttribute('data-payment') || '{}');
                    if (typeof window.openRecordPaymentModal === 'function') {
                        window.openRecordPaymentModal({ mode: 'edit', payment: pay });
                    }
                } catch (err) {
                    console.error(err);
                    showFlashBanner('danger', 'Unable to open payment editor.');
                }
                return;
            }

            // 3. Open quick "Mark as Received" modal
            const markBtn = e.target.closest('.btn-mark-received');
            if (markBtn) {
                e.preventDefault();
                try {
                    const pay = JSON.parse(markBtn.getAttribute('data-payment') || '{}');
                    if (typeof window.openMarkReceivedModal === 'function') {
                        window.openMarkReceivedModal(pay);
                    }
                } catch (err) {
                    console.error(err);
                    showFlashBanner('danger', 'Unable to open Mark as Received dialog.');
                }
                return;
            }

            // 4. Open Per-Project Payment History Pop-up modal
            const histBtn = e.target.closest('.btn-view-project-history');
            if (histBtn) {
                e.preventDefault();
                const pid = histBtn.getAttribute('data-project-id') || '';
                if (pid) {
                    window.openProjectHistoryModal(pid);
                }
                return;
            }

            // 5. Open "Edit Project" modal
            const editProjBtn = e.target.closest('.btn-edit-project');
            if (editProjBtn) {
                e.preventDefault();
                try {
                    const p = JSON.parse(editProjBtn.getAttribute('data-project') || '{}');
                    const modal = document.getElementById('modalEditProject');
                    const existingAlert = modal?.querySelector('.modal-inline-alert');
                    if (existingAlert) existingAlert.remove();

                    document.getElementById('editProjOriginalId').value = p.project_id || '';
                    document.getElementById('editProjId').value = p.project_id || '';
                    document.getElementById('editProjName').value = p.project_name || '';
                    document.getElementById('editProjContractId').value = p.contract_id || '';
                    document.getElementById('editProjContractAmt').value = (parseFloat(p.contract_amount) || 0).toFixed(2);
                    // Never pre-fill Deductions with 0 or 0.00
                    const pDed = parseFloat(p.deductions) || 0;
                    document.getElementById('editProjDeductions').value = (pDed > 0.001) ? pDed.toFixed(2) : '';
                    document.getElementById('editProjNetAmt').value = (parseFloat(p.net_amount) || 0).toFixed(2);

                    if (editProjectCtrl) {
                        editProjectCtrl.setIdError('');
                        editProjectCtrl.setNetError('');
                        editProjectCtrl.setMode(p.project_type || 'Public', false);
                    }
                    if (typeof populateModalCustomFields === 'function' && modal) {
                        populateModalCustomFields(modal, p.custom_fields);
                    }
                    openModal('modalEditProject');
                } catch (err) {
                    console.error(err);
                    showFlashBanner('danger', 'Unable to open project editor.');
                }
                return;
            }

            // 6. AJAX delete payment inside History modal
            const delPayBtn = e.target.closest('.btn-delete-payment-ajax');
            if (delPayBtn) {
                e.preventDefault();
                const payId = delPayBtn.getAttribute('data-payment-id');
                if (!payId || !confirm('Delete this payment entry? Parent project totals will automatically re-sync.')) {
                    return;
                }
                delPayBtn.disabled = true;
                try {
                    const res = await fetch('api/actions.php', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/x-www-form-urlencoded',
                            'X-Requested-With': 'XMLHttpRequest'
                        },
                        body: new URLSearchParams({
                            action: 'delete_payment',
                            payment_id: payId,
                            ajax: '1'
                        })
                    });
                    const result = await res.json();
                    if (result.success) {
                        await refreshWorkspaceInPlace();
                        if (activeHistoryProjectId) {
                            await window.openProjectHistoryModal(activeHistoryProjectId);
                        }
                        showFlashBanner('success', result.message);
                    } else {
                        showFlashBanner('danger', result.message || 'Delete failed.');
                        delPayBtn.disabled = false;
                    }
                } catch (err) {
                    console.error(err);
                    showFlashBanner('danger', 'Connection error occurred.');
                    delPayBtn.disabled = false;
                }
            }
        });
    }

    document.addEventListener('DOMContentLoaded', () => {
        addProjectCtrl = bindProjectTaxForm('add');
        editProjectCtrl = bindProjectTaxForm('edit');
        initUnifiedRecordPaymentModal();
        initMarkReceivedModal();
        initHorizontalTableScroll();
        bindGlobalTriggers();
    });
})();

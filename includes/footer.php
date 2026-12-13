<?php if (empty($hidePrintSignatures)): ?>
    <!-- Official Printable Signatures Block (Nested inside <main> to flow immediately beneath document tables) -->
    <?php $sigUser = current_user(); ?>
    <div class="print-signatures" style="display: none;">
        <div>
            <div class="sig-space" style="height: 30px;"></div>
            <div style="font-size: 8.5pt; font-weight: 800; color: #0f172a; margin-bottom: 3px;">
                <?= e($sigUser['full_name'] ?? 'Finance Officer') ?></div>
            <div class="sig-line">Prepared By</div>
            <div class="sig-sub" style="font-size: 8pt; color: #475569;">Finance Officer / Accounting</div>
        </div>
        <div>
            <div class="sig-space" style="height: 30px;"></div>
            <div style="font-size: 8.5pt; font-weight: 800; color: #0f172a; margin-bottom: 3px;">&nbsp;</div>
            <div class="sig-line">Checked By</div>
            <div class="sig-sub" style="font-size: 8pt; color: #475569;">Internal Audit</div>
        </div>
        <div>
            <div class="sig-space" style="height: 30px;"></div>
            <div style="font-size: 8.5pt; font-weight: 800; color: #0f172a; margin-bottom: 3px;">
                <?= e(get_default_approver()) ?></div>
            <div class="sig-line">Approved By</div>
            <div class="sig-sub" style="font-size: 8pt; color: #475569;">General Manager</div>
        </div>
    </div>
<?php endif; ?>
</main>
</div> <!-- /.app-main -->
</div> <!-- /.app-layout -->

<?php if (!is_admin()): ?>
    <?php
    $footerDb = get_db();
    $districtsList = get_project_districts();
    $bankBranchesList = get_bank_branches();
    $expenseCategoriesList = get_expense_categories();
    $paymentMethodsList = get_payment_methods();
    $priorityStatusesList = get_priority_statuses();
    $voucherSuggestions = [];
    $footerProjectsList = [];
    try {
        $voucherSuggestions = $footerDb->query("SELECT voucher_no, requested_by, amount FROM cash_requests ORDER BY id DESC LIMIT 50")->fetchAll();
        $footerProjectsList = $footerDb->query("SELECT project_id, project_name, contract_id, project_type, contract_amount, deductions, net_amount, amount_collected, balance_collectible, percent_collected FROM projects ORDER BY created_at DESC, project_id ASC")->fetchAll();
    } catch (Exception $e) {
        // Fallback
    }
    $paymentStatusesList = get_payment_statuses();
    $todayIso            = date('Y-m-d');
    $footerProjectsCatalog = [];
    foreach ($footerProjectsList as $fp) {
        $footerProjectsCatalog[] = [
            'project_id'          => (string)$fp['project_id'],
            'project_name'        => (string)$fp['project_name'],
            'contract_id'         => (string)($fp['contract_id'] ?? ''),
            'project_type'        => (string)($fp['project_type'] ?? 'Public'),
            'contract_amount'     => round((float)$fp['contract_amount'], 2),
            'deductions'          => round((float)$fp['deductions'], 2),
            'net_amount'          => round((float)$fp['net_amount'], 2),
            'amount_collected'    => round((float)$fp['amount_collected'], 2),
            'balance_collectible' => round((float)$fp['balance_collectible'], 2),
            'percent_collected'   => round((float)$fp['percent_collected'], 2),
        ];
    }
    ?>

    <script type="application/json" id="aarconProjectsCatalog"><?= json_encode($footerProjectsCatalog, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?></script>

    <!-- Datalist for Remarks / Billing Stage -->
    <datalist id="paymentRemarksDatalist">
        <option value="1st Partial 25%"></option>
        <option value="2nd Partial 50%"></option>
        <option value="2nd and Final"></option>
        <option value="Final Billing"></option>
        <option value="Retention"></option>
        <option value="AP 15%"></option>
        <option value="Variation Order"></option>
    </datalist>

    <!-- Expense Categories Datalist for autocomplete -->
    <datalist id="expenseCategoriesDatalist">
        <?php foreach ($expenseCategoriesList as $cKey => $cLabel): ?>
            <option value="<?= e($cKey) ?>"><?= e($cLabel) ?></option>
        <?php endforeach; ?>
    </datalist>

    <!-- Datalist for Vouchers -->
    <datalist id="voucherDatalist">
        <?php foreach ($voucherSuggestions as $vs): ?>
            <option value="<?= e($vs['voucher_no']) ?>"><?= e($vs['voucher_no']) ?> &bull; <?= e($vs['requested_by']) ?>
                (<?= format_money($vs['amount']) ?>)</option>
        <?php endforeach; ?>
    </datalist>

    <!-- Modal: Add Check & Voucher (Unified Form: Creating a voucher creates the check) -->
    <div class="modal-overlay" id="modalAddCheck">
        <div class="modal-dialog">
            <div class="modal-header">
                <div>
                    <h3 class="modal-title" id="modalAddCheckTitle">New Check &amp; Disbursement Voucher</h3>
                    <p style="margin: 0.2rem 0 0 0; font-size: 0.78rem; color: var(--text-muted);">Creates a physical check
                        record and its linked Check Disbursement Voucher (CDV)</p>
                </div>
                <button type="button" class="modal-close">&times;</button>
            </div>
            <form action="api/actions.php" method="POST" id="formAddCheck">
                <input type="hidden" name="action" value="add_check" id="checkActionInput">
                <div class="modal-body">
                    <div class="form-grid">
                        <!-- Voucher Number (Front & Center) -->
                        <div class="form-group">
                            <label class="form-label">Voucher Number (CDV #) <span class="req">*</span></label>
                            <input type="text" name="voucher_number" id="checkVoucherNumber" class="form-control"
                                style="font-family: var(--font-mono); font-weight: 700; color: #dc2626;"
                                value="<?= e(get_next_voucher_number()) ?>" placeholder="e.g. CV-<?= date('Y') ?>-0001"
                                required>
                            <small style="color: var(--text-muted); font-size: 0.72rem;">Check Disbursement Voucher tracking
                                number</small>
                        </div>

                        <!-- Bank Name & Branch Dropdown (Auto-fills first 3 digits of Check Number) -->
                        <div class="form-group">
                            <label class="form-label">Bank Name &amp; Branch <span class="req">*</span></label>
                            <select name="bank_name" id="checkBankBranchSelect" class="form-control" required>
                                <option value="" disabled selected>-- Select Bank &amp; Branch --</option>
                                <?php foreach ($bankBranchesList as $bb): ?>
                                    <option value="<?= e($bb['bank'] . ' (' . $bb['branch'] . ')') ?>"
                                        data-code="<?= e($bb['code']) ?>">
                                        <?= e($bb['label']) ?>
                                    </option>
                                <?php endforeach; ?>
                                <option value="Other Bank" data-code="">Other Bank (Manual)</option>
                            </select>
                            <small style="color: var(--text-muted); font-size: 0.72rem;">Select branch to prefix check
                                number</small>
                        </div>

                        <!-- Check Number (First 3 digits auto-prefixed by selected Bank & Branch) -->
                        <div class="form-group">
                            <label class="form-label">Check Number <span class="req">*</span></label>
                            <div style="display: flex; gap: 0.35rem; align-items: center;">
                                <input type="text" id="bankPrefixDisplay" class="form-control"
                                    style="width: 70px; text-align: center; font-family: var(--font-mono); font-weight: 700; background: var(--bg-subtle);"
                                    placeholder="000" readonly>
                                <input type="text" name="check_number" id="checkNumberInput" class="form-control"
                                    placeholder="e.g. 001-0019281" maxlength="14"
                                    style="font-family: var(--font-mono); font-weight: 700;" required>
                            </div>
                            <small style="color: var(--text-muted); font-size: 0.72rem;">First 3 digits identify the bank
                                &amp; branch. Maximum 12 digits total.</small>
                        </div>

                        <!-- Amount -->
                        <div class="form-group">
                            <label class="form-label">Amount (<?= CURRENCY_SYMBOL ?>) <span class="req">*</span></label>
                            <input type="number" step="0.01" min="0.01" max="999999999999.99" inputmode="decimal" name="amount" class="form-control" placeholder="0.00" data-money-input="1" required>
                        </div>

                        <!-- Payee / Supplier -->
                        <div class="form-group col-span-2">
                            <label class="form-label">Payee / Supplier <span class="req">*</span></label>
                            <input type="text" name="payee" class="form-control"
                                placeholder="Supplier, contractor or vendor name" required>
                        </div>

                        <!-- Issue Date (MANDATORY & REQUIRED) -->
                        <div class="form-group">
                            <label class="form-label">Issue Date <span class="req">*</span></label>
                            <input type="date" name="issue_date" id="checkIssueDate" class="form-control"
                                value="<?= date('Y-m-d') ?>" required>
                            <small style="color: var(--text-muted); font-size: 0.72rem;">Date voucher &amp; check
                                written/signed</small>
                        </div>

                        <!-- Check Date / Maturity Date (Editable & Optional for Unknown Dates) -->
                        <div class="form-group">
                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <label class="form-label" style="margin-bottom: 0;">Check Date (Post-Date /
                                    Maturity)</label>
                                <button type="button" id="btnClearCheckDate"
                                    style="background: none; border: none; font-size: 0.72rem; color: var(--text-muted); cursor: pointer; text-decoration: underline;"
                                    title="Clear date if unknown yet">
                                    Date Unknown Yet
                                </button>
                            </div>
                            <input type="date" name="check_date" id="checkMaturityDate" class="form-control"
                                style="margin-top: 0.35rem;" value="<?= date('Y-m-d') ?>">
                            <small id="checkMaturityHint"
                                style="font-weight: 600; font-size: 0.72rem; color: var(--color-primary); display: block; margin-top: 2px;">Tag:
                                Dated Check</small>
                            <small style="color: var(--text-muted); font-size: 0.70rem;">Leave blank if maturity date isn't
                                known yet (editable anytime).</small>
                        </div>

                        <!-- Project District Dropdown -->
                        <div class="form-group">
                            <label class="form-label">Project District</label>
                            <select name="project_district" class="form-control">
                                <option value="">-- Select Project District --</option>
                                <?php foreach ($districtsList as $distKey => $distName): ?>
                                    <option value="<?= e($distKey) ?>"><?= e($distKey) ?> &ndash; <?= e($distName) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Priority Status -->
                        <div class="form-group">
                            <label class="form-label">Priority Status</label>
                            <select name="priority_status" class="form-control">
                                <?php foreach ($priorityStatusesList as $pKey => $pLabel): ?>
                                    <option value="<?= e($pKey) ?>" <?= $pKey === 'Standard' ? 'selected' : '' ?>><?= e($pLabel) ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Category</label>
                            <input type="text" name="category" list="expenseCategoriesDatalist" class="form-control"
                                placeholder="Materials, Rental, Subcon" value="Materials">
                        </div>

                        <div class="form-group">
                            <label class="form-label">Project / Site</label>
                            <input type="text" name="project_name" class="form-control" placeholder="Project name or site">
                        </div>

                        <div class="form-group col-span-2">
                            <label class="form-label">Remarks / Particulars</label>
                            <textarea name="remarks" class="form-control"
                                placeholder="Purpose, invoice # or particulars..."></textarea>
                        </div>

                        <!-- Dynamic Custom Fields for Checks & Vouchers -->
                        <?= render_custom_fields_html('checks') ?>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeModal('modalAddCheck')">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="btnSubmitCheck">Save Check &amp; Voucher</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Fund Check Workflow Trigger (Cheque Date input required before funding) -->
    <div class="modal-overlay" id="modalFundCheck">
        <div class="modal-dialog">
            <div class="modal-header">
                <h3 class="modal-title">Approve &amp; Fund Check</h3>
                <button type="button" class="modal-close">&times;</button>
            </div>
            <form action="api/actions.php" method="POST" id="formFundCheck">
                <input type="hidden" name="action" value="fund_check">
                <input type="hidden" name="check_id" id="fundCheckId" value="">
                <div class="modal-body">
                    <div
                        style="background: var(--bg-subtle); border-radius: var(--radius-sm); padding: 0.85rem 1rem; margin-bottom: 1.25rem;">
                        <div
                            style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.35rem;">
                            <span style="font-weight: 700; font-size: 1.05rem;" id="fundCheckNumberText">Check #---</span>
                            <span class="badge badge-pending" id="fundCheckPayeeText">Payee</span>
                        </div>
                        <div
                            style="display: flex; justify-content: space-between; font-size: 0.85rem; color: var(--text-muted);">
                            <span>Amount: <strong id="fundCheckAmountText"
                                    style="color: var(--text-main); font-family: var(--font-mono);">₱0.00</strong></span>
                            <span>Issue Date: <span id="fundCheckIssueDateText">-</span></span>
                        </div>
                    </div>

                    <div class="form-grid">
                        <!-- Required Cheque Date Input -->
                        <div class="form-group col-span-2">
                            <label class="form-label">Cheque Date (Funding / Maturity Date) <span
                                    class="req">*</span></label>
                            <input type="date" name="cheque_date" id="fundChequeDateInput" class="form-control" required>
                            <small style="color: var(--text-muted); font-size: 0.75rem;">
                                Workflow Requirement: Confirm or update the cheque date before status changes to Funded.
                            </small>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Priority Status</label>
                            <select name="priority_status" id="fundPriorityStatus" class="form-control">
                                <option value="Standard">Standard</option>
                                <option value="Prioritized">Prioritized</option>
                                <option value="Hold">Hold</option>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Funded By / Approver</label>
                            <input type="text" name="funded_by" class="form-control"
                                value="<?= e(get_default_approver()) ?>">
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeModal('modalFundCheck')">Cancel</button>
                    <button type="submit" class="btn btn-success">Confirm &amp; Fund Check</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Edit Check Date (Whenever check date is known or changed) -->
    <div class="modal-overlay" id="modalEditCheckDate">
        <div class="modal-dialog">
            <div class="modal-header">
                <div>
                    <h3 class="modal-title">Edit / Update Check Date</h3>
                    <p style="margin: 0.2rem 0 0 0; font-size: 0.78rem; color: var(--text-muted);">Set or modify the check
                        maturity / dated release date</p>
                </div>
                <button type="button" class="modal-close">&times;</button>
            </div>
            <form action="api/actions.php" method="POST" id="formEditCheckDate">
                <input type="hidden" name="action" value="update_check_date">
                <input type="hidden" name="check_id" id="editCheckDateId" value="">
                <input type="hidden" id="editCheckIssueDateVal" value="">
                <div class="modal-body">
                    <div
                        style="background: var(--bg-subtle); border-radius: var(--radius-sm); padding: 0.85rem 1rem; margin-bottom: 1.25rem;">
                        <div
                            style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.35rem;">
                            <span style="font-weight: 700; font-size: 1.05rem;" id="editCheckNumberText">Check #---</span>
                            <span class="badge badge-pending" id="editCheckPayeeText">Payee</span>
                        </div>
                        <div
                            style="display: flex; justify-content: space-between; font-size: 0.85rem; color: var(--text-muted);">
                            <span>Amount: <strong id="editCheckAmountText"
                                    style="color: var(--text-main); font-family: var(--font-mono);">₱0.00</strong></span>
                            <span>Issue Date: <span id="editCheckIssueDateText">-</span></span>
                        </div>
                    </div>

                    <div class="form-grid">
                        <div class="form-group col-span-2">
                            <div style="display: flex; justify-content: space-between; align-items: center;">
                                <label class="form-label" style="margin-bottom: 0;">Check Date (Maturity /
                                    Post-Date)</label>
                                <button type="button" id="btnEditClearDate"
                                    style="background: none; border: none; font-size: 0.72rem; color: var(--text-muted); cursor: pointer; text-decoration: underline;">
                                    Clear (Date Unknown Yet)
                                </button>
                            </div>
                            <input type="date" name="check_date" id="editCheckDateInput" class="form-control"
                                style="margin-top: 0.35rem;">
                            <small id="editCheckDateHint"
                                style="font-weight: 600; font-size: 0.75rem; color: var(--color-primary); display: block; margin-top: 4px;">Tag:
                                Dated Check</small>
                            <small style="color: var(--text-muted); font-size: 0.72rem;">If matching issue date, tags as
                                Dated Check. If future date, tags as Post-Dated Check.</small>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeModal('modalEditCheckDate')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Check Date</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Add Cash Request -->
    <div class="modal-overlay" id="modalAddCashRequest">
        <div class="modal-dialog">
            <div class="modal-header">
                <h3 class="modal-title">New Cash Request / Voucher</h3>
                <button type="button" class="modal-close">&times;</button>
            </div>
            <form action="api/actions.php" method="POST">
                <input type="hidden" name="action" value="add_cash_request">
                <div class="modal-body">
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label">Voucher # (Optional)</label>
                            <input type="text" name="voucher_no" class="form-control"
                                placeholder="Leave blank to auto-create">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Date <span class="req">*</span></label>
                            <input type="date" name="request_date" class="form-control" value="<?= date('Y-m-d') ?>"
                                required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Requested By <span class="req">*</span></label>
                            <input type="text" name="requested_by" class="form-control" placeholder="Name" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Department / Project <span class="req">*</span></label>
                            <input type="text" name="department_or_project" class="form-control"
                                placeholder="Site or Office" required>
                        </div>

                        <!-- District Dropdown -->
                        <div class="form-group col-span-2">
                            <label class="form-label">Project District</label>
                            <select name="project_district" class="form-control">
                                <option value="">-- Select Project District --</option>
                                <?php foreach ($districtsList as $distKey => $distName): ?>
                                    <option value="<?= e($distKey) ?>"><?= e($distKey) ?> &ndash; <?= e($distName) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group col-span-2">
                            <label class="form-label">Amount Needed (<?= CURRENCY_SYMBOL ?>) <span
                                    class="req">*</span></label>
                            <input type="number" step="0.01" min="0.01" max="999999999999.99" inputmode="decimal" name="amount" class="form-control" placeholder="0.00" data-money-input="1" required>
                        </div>
                        <div class="form-group col-span-2">
                            <label class="form-label">Purpose / Description <span class="req">*</span></label>
                            <textarea name="purpose" class="form-control"
                                placeholder="e.g. Office supplies, site fuel, emergency tool repair..." required></textarea>
                        </div>

                        <!-- Dynamic Custom Fields for Petty Cash Requests -->
                        <?= render_custom_fields_html('cash_requests') ?>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline"
                        onclick="closeModal('modalAddCashRequest')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Submit Request</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ======================================================== -->
    <!-- MODAL: + NEW PROJECT (Manual PROJECT ID, Clean UI)       -->
    <!-- ======================================================== -->
    <div class="modal-overlay" id="modalAddProject">
        <div class="modal-dialog">
            <div class="modal-header">
                <h3 class="modal-title">New Project</h3>
                <button type="button" class="modal-close" onclick="closeModal('modalAddProject')">&times;</button>
            </div>
            <form action="api/actions.php" method="POST" id="formAddProject">
                <input type="hidden" name="action" value="add_project">
                <input type="hidden" name="project_type" id="addProjType" value="Public">
                <input type="hidden" name="manual_source" id="addProjManualSource" value="net">
                <div class="modal-body">
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label" for="addProjId">PROJECT ID <span class="req">*</span></label>
                            <input type="text" name="project_id" id="addProjId" class="form-control" maxlength="50"
                                placeholder="Enter Project ID" style="font-family: var(--font-mono); font-weight: 700;" required>
                            <div class="inline-field-error" id="addProjIdError" style="display: none;"></div>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="addProjContractId">CONTRACT ID <span style="font-weight: 400; color: var(--text-muted);">(Optional)</span></label>
                            <input type="text" name="contract_id" id="addProjContractId" class="form-control"
                                placeholder="Optional Contract ID"
                                style="font-family: var(--font-mono);">
                        </div>

                        <div class="form-group col-span-2">
                            <label class="form-label" for="addProjName">PROJECT NAME <span class="req">*</span></label>
                            <input type="text" name="project_name" id="addProjName" class="form-control"
                                placeholder="Enter Project Name" required>
                        </div>

                        <div class="form-group col-span-2">
                            <label class="form-label" for="addProjContractAmt">CONTRACT AMOUNT (<?= CURRENCY_SYMBOL ?>) <span class="req">*</span></label>
                            <input type="number" step="0.01" min="0.01" max="999999999999.99" inputmode="decimal" name="contract_amount" id="addProjContractAmt"
                                class="form-control" placeholder="Enter contract amount" data-money-input="1"
                                style="font-family: var(--font-mono); font-weight: 700; font-size: 1rem;" required>
                        </div>

                        <!-- Tax / Net Amount Segmented Toggle -->
                        <div class="form-group col-span-2">
                            <label class="form-label">Tax / Net Amount Mode</label>
                            <div class="tax-mode-toggle" data-tax-toggle="add">
                                <button type="button" class="tax-mode-btn active" data-mode="Public">Public / Gov&apos;t (6.25%)</button>
                                <button type="button" class="tax-mode-btn" data-mode="Private">Private (0%)</button>
                                <button type="button" class="tax-mode-btn" data-mode="Manual">Manual Input</button>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="addProjDeductions">DEDUCTIONS (<?= CURRENCY_SYMBOL ?>)</label>
                            <input type="number" step="0.01" min="0" max="999999999999.99" inputmode="decimal" name="deductions" id="addProjDeductions"
                                class="form-control" placeholder="Enter deductions" data-money-input="1" data-allow-zero="1" readonly
                                style="font-family: var(--font-mono); background: var(--bg-subtle);">
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="addProjNetAmt">NET AMOUNT (<?= CURRENCY_SYMBOL ?>) <span class="req">*</span></label>
                            <input type="number" step="0.01" min="0" max="999999999999.99" inputmode="decimal" name="net_amount" id="addProjNetAmt"
                                class="form-control" placeholder="Enter net amount" data-money-input="1" data-allow-zero="1" readonly required
                                style="font-family: var(--font-mono); font-weight: 800; color: #dc2626; background: var(--bg-subtle);">
                        </div>

                        <div class="form-group col-span-2" id="addProjNetErrorBox" style="display: none;">
                            <div class="inline-field-error" id="addProjNetError"></div>
                        </div>

                        <?= render_custom_fields_html('collections') ?>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeModal('modalAddProject')">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="btnSubmitAddProject">Save Project</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ======================================================== -->
    <!-- MODAL: EDIT PROJECT (Editable Manual PROJECT ID)         -->
    <!-- ======================================================== -->
    <div class="modal-overlay" id="modalEditProject">
        <div class="modal-dialog">
            <div class="modal-header">
                <h3 class="modal-title">Edit Project</h3>
                <button type="button" class="modal-close" onclick="closeModal('modalEditProject')">&times;</button>
            </div>
            <form action="api/actions.php" method="POST" id="formEditProject">
                <input type="hidden" name="action" value="edit_project">
                <input type="hidden" name="original_project_id" id="editProjOriginalId" value="">
                <input type="hidden" name="project_type" id="editProjType" value="Public">
                <input type="hidden" name="manual_source" id="editProjManualSource" value="net">
                <div class="modal-body">
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label" for="editProjId">PROJECT ID <span class="req">*</span></label>
                            <input type="text" name="project_id" id="editProjId" class="form-control" maxlength="50"
                                placeholder="Enter Project ID" style="font-family: var(--font-mono); font-weight: 700;" required>
                            <div class="inline-field-error" id="editProjIdError" style="display: none;"></div>
                        </div>
                        <div class="form-group">
                            <label class="form-label" for="editProjContractId">CONTRACT ID <span style="font-weight: 400; color: var(--text-muted);">(Optional)</span></label>
                            <input type="text" name="contract_id" id="editProjContractId" class="form-control"
                                placeholder="Optional Contract ID" style="font-family: var(--font-mono);">
                        </div>

                        <div class="form-group col-span-2">
                            <label class="form-label" for="editProjName">PROJECT NAME <span class="req">*</span></label>
                            <input type="text" name="project_name" id="editProjName" class="form-control" placeholder="Enter Project Name" required>
                        </div>

                        <div class="form-group col-span-2">
                            <label class="form-label" for="editProjContractAmt">CONTRACT AMOUNT (<?= CURRENCY_SYMBOL ?>) <span class="req">*</span></label>
                            <input type="number" step="0.01" min="0.01" max="999999999999.99" inputmode="decimal" name="contract_amount" id="editProjContractAmt"
                                class="form-control" placeholder="Enter contract amount" data-money-input="1"
                                style="font-family: var(--font-mono); font-weight: 700; font-size: 1rem;" required>
                        </div>

                        <!-- Tax / Net Amount Segmented Toggle -->
                        <div class="form-group col-span-2">
                            <label class="form-label">Tax / Net Amount Mode</label>
                            <div class="tax-mode-toggle" data-tax-toggle="edit">
                                <button type="button" class="tax-mode-btn" data-mode="Public">Public / Gov&apos;t (6.25%)</button>
                                <button type="button" class="tax-mode-btn" data-mode="Private">Private (0%)</button>
                                <button type="button" class="tax-mode-btn" data-mode="Manual">Manual Input</button>
                            </div>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="editProjDeductions">DEDUCTIONS (<?= CURRENCY_SYMBOL ?>)</label>
                            <input type="number" step="0.01" min="0" max="999999999999.99" inputmode="decimal" name="deductions" id="editProjDeductions"
                                class="form-control" placeholder="Enter deductions" data-money-input="1" data-allow-zero="1" style="font-family: var(--font-mono);">
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="editProjNetAmt">NET AMOUNT (<?= CURRENCY_SYMBOL ?>) <span class="req">*</span></label>
                            <input type="number" step="0.01" min="0" max="999999999999.99" inputmode="decimal" name="net_amount" id="editProjNetAmt"
                                class="form-control" placeholder="Enter net amount" data-money-input="1" data-allow-zero="1"
                                style="font-family: var(--font-mono); font-weight: 800; color: #dc2626;" required>
                        </div>

                        <div class="form-group col-span-2" id="editProjNetErrorBox" style="display: none;">
                            <div class="inline-field-error" id="editProjNetError"></div>
                        </div>

                        <?= render_custom_fields_html('collections', [], 'edit_proj') ?>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeModal('modalEditProject')">Cancel</button>
                    <button type="submit" class="btn btn-primary" id="btnSubmitEditProject">Update Project</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ======================================================== -->
    <!-- MODAL: UNIFIED + RECORD PAYMENT / EDIT PAYMENT           -->
    <!-- ======================================================== -->
    <div class="modal-overlay" id="modalRecordPayment">
        <div class="modal-dialog modal-lg">
            <div class="modal-header">
                <h3 class="modal-title" id="mpModalTitle">Record Payment</h3>
                <button type="button" class="modal-close" onclick="closeModal('modalRecordPayment')">&times;</button>
            </div>
            <form action="api/actions.php" method="POST" id="formRecordPaymentModal" data-today="<?= e($todayIso) ?>">
                <input type="hidden" name="action" id="mpActionInput" value="add_payment">
                <input type="hidden" name="payment_id" id="mpPaymentId" value="">
                <input type="hidden" id="mpPreservedExpectedDate" value="">
                <div class="modal-body">
                    <div class="form-grid">
                        <!-- Searchable Project Combobox (Required — No Direct Payment allowed) -->
                        <div class="form-group col-span-2">
                            <label class="form-label" for="mpProjectComboInput">
                                PROJECT ID &amp; PROJECT NAME <span class="req">*</span>
                            </label>
                            <div class="aarcon-combobox" id="mpProjectCombobox">
                                <input type="hidden" name="project_id" id="mpProjectId" value="">
                                <div class="combobox-control">
                                    <input type="text" id="mpProjectComboInput" class="form-control combobox-input"
                                        placeholder="Type Project ID, Project Name, or Contract ID..." autocomplete="off"
                                        role="combobox" aria-expanded="false" aria-autocomplete="list" aria-controls="mpProjectComboMenu">
                                    <button type="button" class="combobox-clear" id="mpProjectComboClear" title="Clear selection" style="display: none;">&times;</button>
                                    <button type="button" class="combobox-chevron" id="mpProjectComboToggle" title="Toggle project list" tabindex="-1">
                                        <svg width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><polyline points="6 9 12 15 18 9"></polyline></svg>
                                    </button>
                                </div>
                                <div class="combobox-menu" id="mpProjectComboMenu" role="listbox"></div>
                            </div>
                            <div class="inline-field-error" id="mpProjectIdError" style="display: none;"></div>

                            <!-- Inline Project Summary Strip -->
                            <div class="project-summary-strip" id="mpProjectSummaryStrip" style="display: none;">
                                <div class="project-summary-cell">
                                    <span>CONTRACT AMOUNT</span>
                                    <strong id="mpSumContract">₱ 0.00</strong>
                                </div>
                                <div class="project-summary-cell">
                                    <span>NET AMOUNT</span>
                                    <strong id="mpSumNet" style="color: #dc2626;">₱ 0.00</strong>
                                </div>
                                <div class="project-summary-cell">
                                    <span>AMOUNT COLLECTED</span>
                                    <strong id="mpSumCollected" style="color: #16a34a;">₱ 0.00</strong>
                                </div>
                                <div class="project-summary-cell">
                                    <span>BALANCE COLLECTIBLE</span>
                                    <strong id="mpSumBalance" style="color: #d97706;">₱ 0.00</strong>
                                </div>
                                <div class="project-summary-cell">
                                    <span>% Collected</span>
                                    <strong id="mpSumPct">0.0%</strong>
                                </div>
                            </div>
                        </div>

                        <!-- BILLING ON PROCESS & DEDUCTIONS (Blank by default — never auto-set to 0) -->
                        <div class="form-group">
                            <label class="form-label" for="mpBillingOnProcess">BILLING ON PROCESS (<?= CURRENCY_SYMBOL ?>) <span class="req">*</span></label>
                            <input type="number" step="0.01" min="0" max="999999999999.99" inputmode="decimal" name="billing_on_process" id="mpBillingOnProcess"
                                class="form-control" placeholder="Enter billing amount" data-money-input="1" data-allow-zero="1"
                                style="font-family: var(--font-mono); font-weight: 700; font-size: 1rem;" required>
                        </div>

                        <div class="form-group">
                            <label class="form-label" for="mpDeductions">DEDUCTIONS (<?= CURRENCY_SYMBOL ?>)</label>
                            <input type="number" step="0.01" min="0" max="999999999999.99" inputmode="decimal" name="deductions" id="mpDeductions"
                                class="form-control" placeholder="Enter deductions" data-money-input="1" data-allow-zero="1"
                                style="font-family: var(--font-mono);">
                        </div>

                        <!-- Live Signed NET COLLECTION Preview (Allows Negative Values) -->
                        <div class="form-group col-span-2">
                            <div id="mpNetPreviewBox"
                                style="background: rgba(22, 163, 74, 0.06); border: 1px solid rgba(22, 163, 74, 0.22); border-radius: 10px; padding: 0.65rem 0.95rem; display: flex; justify-content: space-between; align-items: center;">
                                <div style="font-size: 0.75rem; font-weight: 800; text-transform: uppercase; letter-spacing: 0.04em; color: #166534;">NET COLLECTION</div>
                                <strong id="mpNetPreviewValue" style="font-family: var(--font-mono); font-size: 1.15rem; font-weight: 800; color: #15803d;">₱ 0.00</strong>
                            </div>
                            <div class="neg-net-notice" id="mpNegativeNotice" style="display: none;">
                                Note: Deductions exceed Billing on Process &mdash; this entry will record a negative Net Collection.
                            </div>
                        </div>

                        <!-- STATUS (Strictly 4 options) -->
                        <div class="form-group">
                            <label class="form-label" for="mpStatus">STATUS <span class="req">*</span></label>
                            <select name="status" id="mpStatus" class="form-control" style="font-weight: 700;" required>
                                <?php foreach ($paymentStatusesList as $st): ?>
                                    <option value="<?= e($st) ?>"><?= e($st) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <!-- Dynamic Date Field: Expected Date of Collection <-> Date Received -->
                        <div class="form-group" id="mpExpectedDateGroup">
                            <label class="form-label" for="mpExpectedDate">Expected Date of Collection</label>
                            <input type="date" name="expected_date_of_collection" id="mpExpectedDate" class="form-control"
                                min="2000-01-01" max="2100-12-31">
                            <div class="soft-date-warning" id="mpExpectedPastWarn" style="display: none;">
                                Expected Date of Collection is in the past.
                            </div>
                        </div>

                        <div class="form-group" id="mpDateReceivedGroup" style="display: none;">
                            <label class="form-label" for="mpDateReceived" style="color: #15803d;">Date Received <span class="req">*</span></label>
                            <input type="date" name="date_received" id="mpDateReceived" class="form-control"
                                min="2000-01-01" max="<?= e($todayIso) ?>">
                            <div class="inline-field-error" id="mpDateReceivedError" style="display: none;"></div>
                        </div>

                        <!-- REMARKS -->
                        <div class="form-group col-span-2">
                            <label class="form-label" for="mpRemarks">REMARKS</label>
                            <input type="text" name="remarks" id="mpRemarks" list="paymentRemarksDatalist" class="form-control"
                                placeholder="e.g. 1st Partial 25%, 2nd and Final, Retention">
                        </div>

                        <!-- Over-Collection Confirmation Warning -->
                        <div class="form-group col-span-2" id="mpOverCollectionBox" style="display: none;">
                            <div class="over-collection-warning">
                                <div style="font-weight: 800; font-size: 0.84rem; margin-bottom: 0.3rem;">
                                    Over-Collection Warning
                                </div>
                                <p id="mpOverCollectionText" style="margin: 0 0 0.55rem; font-size: 0.78rem; line-height: 1.45;"></p>
                                <label style="display: flex; align-items: flex-start; gap: 0.45rem; font-size: 0.78rem; font-weight: 700; cursor: pointer; color: #7f1d1d;">
                                    <input type="checkbox" name="confirm_over_collection" id="mpConfirmOverCollection" value="1" style="margin-top: 2px;">
                                    <span>Confirm over-collection (authorized variation order / adjustment).</span>
                                </label>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeModal('modalRecordPayment')">Cancel</button>
                    <button type="submit" class="btn btn-success" id="btnSubmitRecordPaymentModal">Save Payment</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ======================================================== -->
    <!-- MODAL: QUICK "MARK AS RECEIVED" CONFIRMATION             -->
    <!-- ======================================================== -->
    <div class="modal-overlay" id="modalMarkReceived">
        <div class="modal-dialog" style="max-width: 520px;">
            <div class="modal-header">
                <h3 class="modal-title">Mark Payment as Received</h3>
                <button type="button" class="modal-close" onclick="closeModal('modalMarkReceived')">&times;</button>
            </div>
            <form action="api/actions.php" method="POST" id="formMarkReceived" data-today="<?= e($todayIso) ?>">
                <input type="hidden" name="action" value="mark_received">
                <input type="hidden" name="payment_id" id="mrPaymentId" value="">
                <div class="modal-body">
                    <div style="background: #f8fafc; border: 1px solid #e2e8f0; border-radius: 12px; padding: 0.9rem 1rem; margin-bottom: 1rem;">
                        <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 0.45rem;">
                            <span class="project-id-badge" id="mrProjectCode" style="cursor: default;">-</span>
                            <span style="font-size: 0.78rem; color: #64748b;" id="mrRemarksText">&mdash;</span>
                        </div>
                        <div style="font-weight: 800; font-size: 0.95rem; color: #0f172a; margin-bottom: 0.65rem;" id="mrProjectName">-</div>
                        <div style="display: grid; grid-template-columns: repeat(3, 1fr); gap: 0.5rem; padding-top: 0.55rem; border-top: 1px dashed #cbd5e1;">
                            <div>
                                <div style="font-size: 0.65rem; font-weight: 700; color: #64748b; text-transform: uppercase;">BILLING ON PROCESS</div>
                                <strong class="excel-mono" id="mrBillingAmt" style="font-size: 0.86rem;">₱ 0.00</strong>
                            </div>
                            <div>
                                <div style="font-size: 0.65rem; font-weight: 700; color: #64748b; text-transform: uppercase;">DEDUCTIONS</div>
                                <strong class="excel-mono" id="mrDeductionsAmt" style="font-size: 0.86rem; color: #64748b;">₱ 0.00</strong>
                            </div>
                            <div>
                                <div style="font-size: 0.65rem; font-weight: 700; color: #64748b; text-transform: uppercase;">NET COLLECTION</div>
                                <strong class="excel-mono" id="mrNetColAmt" style="font-size: 0.9rem; color: #16a34a;">₱ 0.00</strong>
                            </div>
                        </div>
                        <div class="neg-net-notice" id="mrNegativeNotice" style="display: none;">
                            Note: Deductions exceed Billing on Process &mdash; this entry will post a negative Net Collection.
                        </div>
                    </div>

                    <div class="form-group">
                        <label class="form-label" for="mrDateReceived" style="color: #15803d; font-weight: 700;">Date Received <span class="req">*</span></label>
                        <input type="date" name="date_received" id="mrDateReceived" class="form-control"
                            value="<?= e($todayIso) ?>" min="2000-01-01" max="<?= e($todayIso) ?>" required>
                        <div class="inline-field-error" id="mrDateError" style="display: none;"></div>
                    </div>

                    <div id="mrOverCollectionBox" style="display: none; margin-top: 0.75rem;">
                        <div class="over-collection-warning">
                            <div style="font-weight: 800; font-size: 0.82rem; margin-bottom: 0.3rem;">Over-Collection Warning</div>
                            <p id="mrOverCollectionText" style="margin: 0 0 0.5rem; font-size: 0.77rem; line-height: 1.4;"></p>
                            <label style="display: flex; align-items: flex-start; gap: 0.45rem; font-size: 0.77rem; font-weight: 700; cursor: pointer; color: #7f1d1d;">
                                <input type="checkbox" name="confirm_over_collection" id="mrConfirmOverCollection" value="1" style="margin-top: 2px;">
                                <span>Confirm over-collection (authorized variation order / adjustment).</span>
                            </label>
                        </div>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeModal('modalMarkReceived')">Cancel</button>
                    <button type="submit" class="btn btn-success" id="btnConfirmMarkReceived">Confirm &amp; Mark as Received</button>
                </div>
            </form>
        </div>
    </div>

    <!-- ======================================================== -->
    <!-- MODAL: PROJECT PAYMENT HISTORY POP-UP (Per Project)      -->
    <!-- ======================================================== -->
    <div class="modal-overlay" id="modalProjectHistory">
        <div class="modal-dialog modal-lg">
            <div class="modal-header">
                <div style="display: flex; align-items: center; gap: 0.5rem; flex-wrap: wrap;">
                    <span class="project-id-badge" id="phProjectCode" style="cursor: default;">-</span>
                    <h3 class="modal-title" id="phProjectName" style="margin: 0;">Payment History</h3>
                </div>
                <div style="display: flex; align-items: center; gap: 0.5rem;">
                    <button type="button" class="btn btn-success btn-sm" id="phRecordPaymentBtn">+ Record Payment</button>
                    <button type="button" class="modal-close" onclick="closeModal('modalProjectHistory')">&times;</button>
                </div>
            </div>
            <div class="modal-body" id="phBody">
                <div style="text-align: center; padding: 2rem; color: var(--text-muted);">Loading...</div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-outline btn-sm" onclick="closeModal('modalProjectHistory')">Close</button>
            </div>
        </div>
    </div>

    <!-- Modal: Edit Funded Check (Editable from Disbursement Report & Checks) -->
    <div class="modal-overlay" id="modalEditCheck">
        <div class="modal-dialog">
            <div class="modal-header">
                <div>
                    <h3 class="modal-title">Edit Check Record</h3>
                    <p style="margin: 0.2rem 0 0; font-size: 0.78rem; color: var(--text-muted);">Update check details,
                        maturity date, bank or amounts</p>
                </div>
                <button type="button" class="modal-close" onclick="closeModal('modalEditCheck')">&times;</button>
            </div>
            <form action="api/actions.php" method="POST" id="formEditCheck">
                <input type="hidden" name="action" value="edit_check">
                <input type="hidden" name="check_id" id="editCheckId" value="">
                <div class="modal-body">
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label">Check # <span class="req">*</span></label>
                            <input type="text" name="check_number" id="editCheckNumber" class="form-control" maxlength="14"
                                required>
                            <small style="color: var(--text-muted); font-size: 0.72rem;">Maximum 12 digits total.</small>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Voucher #</label>
                            <input type="text" name="voucher_number" id="editCheckVoucher" class="form-control">
                        </div>

                        <div class="form-group">
                            <label class="form-label">Bank Name &amp; Branch <span class="req">*</span></label>
                            <input type="text" name="bank_name" id="editCheckBank" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Account #</label>
                            <input type="text" name="account_number" id="editCheckAccount" class="form-control">
                        </div>

                        <div class="form-group col-span-2">
                            <label class="form-label">Payee / Supplier <span class="req">*</span></label>
                            <input type="text" name="payee" id="editCheckPayee" class="form-control" required>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Amount (<?= CURRENCY_SYMBOL ?>) <span class="req">*</span></label>
                            <input type="number" step="0.01" min="0.01" max="999999999999.99" inputmode="decimal" name="amount" id="editCheckAmount" class="form-control"
                                data-money-input="1" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Priority Status</label>
                            <select name="priority_status" id="editCheckPriority" class="form-control">
                                <?php foreach ($priorityStatusesList as $pKey => $pLabel): ?>
                                    <option value="<?= e($pKey) ?>"><?= e($pLabel) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Issue Date <span class="req">*</span></label>
                            <input type="date" name="issue_date" id="editCheckIssueDate" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Cheque Date (Maturity)</label>
                            <input type="date" name="check_date" id="editCheckMaturityDate" class="form-control">
                        </div>

                        <div class="form-group">
                            <label class="form-label">Project / Site</label>
                            <input type="text" name="project_name" id="editCheckProject" class="form-control">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Project District</label>
                            <select name="project_district" id="editCheckDistrict" class="form-control">
                                <option value="">-- Select Project District --</option>
                                <?php foreach ($districtsList as $distKey => $distName): ?>
                                    <option value="<?= e($distKey) ?>"><?= e($distKey) ?> &ndash; <?= e($distName) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Category</label>
                            <input type="text" name="category" id="editCheckCategory" list="expenseCategoriesDatalist"
                                class="form-control">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Status</label>
                            <select name="status" id="editCheckStatus" class="form-control">
                                <option value="funded">Funded</option>
                                <option value="pending">Pending</option>
                                <option value="cancelled">Cancelled</option>
                            </select>
                        </div>

                        <div class="form-group col-span-2">
                            <label class="form-label">Remarks / Particulars</label>
                            <textarea name="remarks" id="editCheckRemarks" class="form-control"></textarea>
                        </div>

                        <!-- Dynamic Custom Fields for Checks & Vouchers (Edit) -->
                        <?= render_custom_fields_html('checks', [], 'edit_chk') ?>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline" onclick="closeModal('modalEditCheck')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal: Edit Cash Request / Expense (Editable from Disbursement Report & Cash Requests) -->
    <div class="modal-overlay" id="modalEditCashRequest">
        <div class="modal-dialog">
            <div class="modal-header">
                <div>
                    <h3 class="modal-title">Edit Cash Expense Record</h3>
                    <p style="margin: 0.2rem 0 0; font-size: 0.78rem; color: var(--text-muted);">Update voucher, requester,
                        amount, or purpose</p>
                </div>
                <button type="button" class="modal-close" onclick="closeModal('modalEditCashRequest')">&times;</button>
            </div>
            <form action="api/actions.php" method="POST" id="formEditCashRequest">
                <input type="hidden" name="action" value="edit_cash_request">
                <input type="hidden" name="request_id" id="editCashId" value="">
                <div class="modal-body">
                    <div class="form-grid">
                        <div class="form-group">
                            <label class="form-label">Voucher #</label>
                            <input type="text" name="voucher_no" id="editCashVoucher" class="form-control">
                        </div>
                        <div class="form-group">
                            <label class="form-label">Date <span class="req">*</span></label>
                            <input type="date" name="request_date" id="editCashDate" class="form-control" required>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Requested By <span class="req">*</span></label>
                            <input type="text" name="requested_by" id="editCashRequester" class="form-control" required>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Department / Project <span class="req">*</span></label>
                            <input type="text" name="department_or_project" id="editCashDept" class="form-control" required>
                        </div>

                        <div class="form-group">
                            <label class="form-label">Project District</label>
                            <select name="project_district" id="editCashDistrict" class="form-control">
                                <option value="">-- Select Project District --</option>
                                <?php foreach ($districtsList as $distKey => $distName): ?>
                                    <option value="<?= e($distKey) ?>"><?= e($distKey) ?> &ndash; <?= e($distName) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="form-group">
                            <label class="form-label">Amount (<?= CURRENCY_SYMBOL ?>) <span class="req">*</span></label>
                            <input type="number" step="0.01" min="0.01" max="999999999999.99" inputmode="decimal" name="amount" id="editCashAmount" class="form-control"
                                data-money-input="1" required>
                        </div>

                        <div class="form-group col-span-2">
                            <label class="form-label">Status</label>
                            <select name="status" id="editCashStatus" class="form-control">
                                <option value="approved">Approved</option>
                                <option value="disbursed">Disbursed</option>
                                <option value="pending">Pending</option>
                                <option value="rejected">Rejected</option>
                            </select>
                        </div>

                        <div class="form-group col-span-2">
                            <label class="form-label">Purpose / Description <span class="req">*</span></label>
                            <textarea name="purpose" id="editCashPurpose" class="form-control" required></textarea>
                        </div>

                        <!-- Dynamic Custom Fields for Petty Cash Requests (Edit) -->
                        <?= render_custom_fields_html('cash_requests', [], 'edit_cash') ?>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-outline"
                        onclick="closeModal('modalEditCashRequest')">Cancel</button>
                    <button type="submit" class="btn btn-primary">Save Changes</button>
                </div>
            </form>
        </div>
    </div>
    <?php
    $inlineBankOptions = [];
    foreach ($bankBranchesList as $bb) {
        $fullBank = $bb['bank'] . ' (' . $bb['branch'] . ')';
        $inlineBankOptions[] = ['value' => $fullBank, 'label' => $bb['label']];
    }
    $inlineDistrictOptions = [['value' => '', 'label' => '-- None --']];
    foreach ($districtsList as $dKey => $dLabel) {
        $inlineDistrictOptions[] = ['value' => $dKey, 'label' => $dKey . ' - ' . $dLabel];
    }
    $inlineCategoryOptions = [];
    foreach ($expenseCategoriesList as $cKey => $cLabel) {
        $inlineCategoryOptions[] = ['value' => $cKey, 'label' => $cKey];
    }
    $inlinePriorityOptions = [];
    foreach ($priorityStatusesList as $pKey => $pLabel) {
        $inlinePriorityOptions[] = ['value' => $pKey, 'label' => $pKey];
    }
    $inlinePaymentOptions = [];
    foreach ($paymentMethodsList as $mKey => $mLabel) {
        $inlinePaymentOptions[] = ['value' => $mKey, 'label' => $mKey];
    }
    $inlineOptionsPayload = [
        'banks' => $inlineBankOptions,
        'districts' => $inlineDistrictOptions,
        'categories' => $inlineCategoryOptions,
        'priorities' => $inlinePriorityOptions,
        'payment_methods' => $inlinePaymentOptions,
        'check_status' => [
            ['value' => 'pending', 'label' => 'Pending'],
            ['value' => 'funded', 'label' => 'Funded'],
            ['value' => 'cancelled', 'label' => 'Cancelled'],
        ],
        'cash_status' => [
            ['value' => 'pending', 'label' => 'Pending'],
            ['value' => 'approved', 'label' => 'Approved'],
            ['value' => 'disbursed', 'label' => 'Disbursed'],
            ['value' => 'rejected', 'label' => 'Rejected'],
        ],
        'collection_status' => [
            ['value' => 'collected', 'label' => 'Collected'],
            ['value' => 'in process', 'label' => 'In Process'],
        ],
        'payment_status' => [
            ['value' => 'For Billing', 'label' => 'For Billing'],
            ['value' => 'For Check Pickup', 'label' => 'For Check Pickup'],
            ['value' => 'On Hold', 'label' => 'On Hold'],
            ['value' => 'Received', 'label' => 'Received'],
        ],
    ];
    ?>
    <script>
        window.AARCON_INLINE_OPTIONS = <?= json_encode($inlineOptionsPayload, JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) ?>;
    </script>
<?php endif; ?>

<script
    src="assets/js/app.js?v=<?= file_exists(__DIR__ . '/../assets/js/app.js') ? filemtime(__DIR__ . '/../assets/js/app.js') : time() ?>"></script>
<script
    src="assets/js/collections_v2.js?v=<?= file_exists(__DIR__ . '/../assets/js/collections_v2.js') ? filemtime(__DIR__ . '/../assets/js/collections_v2.js') : time() ?>"></script>
<script>
    document.addEventListener('DOMContentLoaded', function () {
        const toggleBtn = document.getElementById('sidebarToggle');
        const sidebar = document.getElementById('appSidebar');
        const backdrop = document.getElementById('sidebarBackdrop');
        if (toggleBtn && sidebar && backdrop) {
            toggleBtn.addEventListener('click', function (e) {
                e.stopPropagation();
                sidebar.classList.toggle('sidebar-open');
                backdrop.classList.toggle('active');
            });
            backdrop.addEventListener('click', function () {
                sidebar.classList.remove('sidebar-open');
                backdrop.classList.remove('active');
            });
        }
    });
</script>
</body>

</html>
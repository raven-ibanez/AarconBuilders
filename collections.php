<?php
/**
 * Aarcon Builders ERP - Projected Collections (Master Projects Portfolio)
 * Displays strictly master project figures linked by manual `project_id`.
 * Payment-level details are managed in Record Payment (`record_payment.php`) and the per-project History modal.
 */

$pageTitle = 'Projected Collections';
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/header.php';

$db = get_db();

// Disbursements-style filters (Search, Date Created Range, Sort Order)
$searchQuery = trim($_GET['search'] ?? '');
$startDate   = trim($_GET['start_date'] ?? '');
$endDate     = trim($_GET['end_date'] ?? '');
$sort        = trim($_GET['sort'] ?? 'created_desc');
$validSorts  = ['created_desc', 'created_asc', 'payments_desc', 'payments_asc'];
if (!in_array($sort, $validSorts, true)) {
    $sort = 'created_desc';
}

$data = get_projected_collections_data($db, [
    'search'     => $searchQuery,
    'start_date' => $startDate,
    'end_date'   => $endDate,
    'sort'       => $sort,
]);

$masterRows      = $data['rows'];
$kpis            = $data['kpis'];
$customFieldCnt  = count(get_custom_fields_for_module('collections'));
$hasActiveFilter = ($searchQuery !== '' || $startDate !== '' || $endDate !== '' || $sort !== 'created_desc');
?>

<!-- Page Header -->
<div class="page-header no-print">
    <div>
        <h1 class="page-title">Projected Collections</h1>
    </div>
    <div style="display: flex; gap: 0.5rem; align-items: center; flex-wrap: wrap;">
        <button type="button" class="btn btn-primary btn-sm" data-open-modal="modalAddProject">+ New Project</button>
        <button type="button" class="btn btn-success btn-sm btn-open-record-payment">+ Record Payment</button>
        <a href="cashed_report.php" class="btn btn-outline btn-sm">Cashed Collection Report</a>
        <button type="button" class="btn btn-outline btn-sm" onclick="openPrintReport('collections');">Print Statement</button>
    </div>
</div>

<!-- 4 Project Portfolio KPI Cards -->
<div class="metric-grid no-print"
    style="grid-template-columns: repeat(auto-fit, minmax(215px, 1fr)); margin-bottom: 1.25rem;">
    <div class="metric-card">
        <div class="metric-label">TOTAL CONTRACT AMOUNT</div>
        <div class="metric-amount" style="color: var(--text-main);">
            <?= format_money($kpis['total_contract_amount']) ?>
        </div>
    </div>

    <div class="metric-card">
        <div class="metric-label">TOTAL NET AMOUNT</div>
        <div class="metric-amount" style="color: var(--color-primary);">
            <?= format_money($kpis['total_net_amount']) ?>
        </div>
    </div>

    <div class="metric-card">
        <div class="metric-label">TOTAL AMOUNT COLLECTED</div>
        <div class="metric-amount" style="color: var(--color-success);">
            <?= format_money($kpis['total_amount_collected']) ?>
            <span style="font-size: 0.78rem; font-weight: 700; color: var(--color-success); margin-left: 3px;">
                (<?= number_format($kpis['overall_percent_collected'], 1) ?>%)
            </span>
        </div>
    </div>

    <div class="metric-card">
        <div class="metric-label">TOTAL BALANCE COLLECTIBLE</div>
        <div class="metric-amount" style="color: <?= $kpis['total_balance_collectible'] < 0 ? '#dc2626' : 'var(--color-warning)' ?>;">
            <?= format_money($kpis['total_balance_collectible']) ?>
        </div>
    </div>
</div>

<!-- Disbursements-Style Filter Bar -->
<div class="card no-print" style="padding: 0.85rem 1.25rem; margin-bottom: 1.25rem;">
    <form action="collections.php" method="GET"
        style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin: 0;">
        <!-- Date Created Range & Sort -->
        <div style="display: flex; align-items: center; gap: 0.45rem; flex-wrap: wrap;">
            <span style="font-weight: 600; font-size: 0.82rem; color: var(--text-muted);">Date Created:</span>
            <input type="date" name="start_date" class="form-control"
                style="width: auto; padding: 0.25rem 0.5rem; font-size: 0.82rem;" value="<?= e($startDate) ?>" title="Created From">
            <span style="color: var(--text-muted);">&rarr;</span>
            <input type="date" name="end_date" class="form-control"
                style="width: auto; padding: 0.25rem 0.5rem; font-size: 0.82rem;" value="<?= e($endDate) ?>" title="Created To">

            <select name="sort" class="form-control"
                style="width: auto; padding: 0.25rem 0.5rem; font-size: 0.82rem;" onchange="this.form.submit();">
                <option value="created_desc" <?= $sort === 'created_desc' ? 'selected' : '' ?>>Date Created: Newest First</option>
                <option value="created_asc" <?= $sort === 'created_asc' ? 'selected' : '' ?>>Date Created: Oldest First</option>
                <option value="payments_desc" <?= $sort === 'payments_desc' ? 'selected' : '' ?>>Payments: Most Recent</option>
                <option value="payments_asc" <?= $sort === 'payments_asc' ? 'selected' : '' ?>>Payments: Oldest</option>
            </select>
        </div>

        <!-- Search & Filter/Reset Controls -->
        <div style="display: flex; align-items: center; gap: 0.45rem; flex-wrap: wrap;">
            <input type="text" name="search" class="form-control"
                style="width: 230px; padding: 0.25rem 0.55rem; font-size: 0.82rem;"
                placeholder="Search project, ID, contract, remarks..."
                value="<?= e($searchQuery) ?>" data-table-search="#collectionExcelTable">
            <button type="submit" class="btn btn-outline btn-sm">Filter</button>
            <?php if ($hasActiveFilter): ?>
                <a href="collections.php" class="btn btn-outline btn-sm" style="color: var(--text-muted);">&times; Reset</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- MASTER PROJECTS TABLE CARD (Strictly Project Figures Only) -->
<div class="excel-sheet-card">
    <div class="excel-sheet-header no-print">
        <div class="excel-sheet-title">
            <span class="excel-sheet-icon">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M14 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V8z"></path>
                    <polyline points="14 2 14 8 20 8"></polyline>
                </svg>
            </span>
            PROJECTED COLLECTIONS
        </div>
        <div style="display: flex; align-items: center; gap: 0.6rem; flex-wrap: wrap;">
            <div class="excel-sheet-date"><?= count($masterRows) ?> PROJECT(S)</div>
        </div>
    </div>

    <div class="table-responsive">
        <table class="excel-table" id="collectionExcelTable">
            <thead>
                <tr>
                    <th style="min-width: 108px;">PROJECT ID</th>
                    <th style="min-width: 240px;">PROJECT NAME</th>
                    <th style="min-width: 118px;">CONTRACT ID</th>
                    <th class="col-num" style="min-width: 142px; text-align: right;">CONTRACT AMOUNT</th>
                    <th class="col-num" style="min-width: 138px; text-align: right;">NET AMOUNT</th>
                    <th class="col-num" style="min-width: 142px; text-align: right;">AMOUNT COLLECTED</th>
                    <th class="col-num" style="min-width: 148px; text-align: right;">BALANCE COLLECTIBLE</th>
                    <th class="col-center" style="min-width: 96px; text-align: center;">% Collected</th>
                    <?= render_custom_field_table_headers('collections') ?>
                    <th class="col-center no-print" style="min-width: 235px; text-align: center;">ACTION</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($masterRows)): ?>
                    <tr>
                        <td colspan="<?= 9 + $customFieldCnt ?>" class="empty-state" style="padding: 2.5rem;">
                            No projects match the current filter.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($masterRows as $row): ?>
                        <?php
                        $pid        = (string)$row['project_id'];
                        $isFullyCol = !empty($row['is_fully_collected']);
                        $hasOverage = ($row['overage_amount'] > 0.005);
                        $pctVal     = (float)$row['percent_collected'];

                        $projectPayload = [
                            'project_id'      => $pid,
                            'project_code'    => $pid,
                            'project_name'    => $row['project_name'],
                            'contract_id'     => $row['contract_id'] ?? '',
                            'project_type'    => $row['project_type'],
                            'contract_amount' => $row['contract_amount'],
                            'deduction_rate'  => $row['deduction_rate'],
                            'deductions'      => $row['deductions'],
                            'net_amount'      => $row['net_amount'],
                            'custom_fields'   => $row['custom_fields'] ?? null,
                        ];
                        ?>
                        <tr class="<?= $isFullyCol ? 'row-fully-collected' : '' ?>">
                            <!-- 1. PROJECT ID -->
                            <td>
                                <button type="button" class="project-id-badge btn-view-project-history"
                                    data-project-id="<?= e($pid) ?>" title="View Payment History">
                                    <?= e($pid) ?>
                                </button>
                            </td>

                            <!-- 2. PROJECT NAME -->
                            <td>
                                <button type="button" class="btn-view-project-history"
                                    data-project-id="<?= e($pid) ?>"
                                    style="background: none; border: none; padding: 0; text-align: left; cursor: pointer; font-weight: 700; color: #0f172a; font-size: 0.81rem; line-height: 1.3;">
                                    <?= e($row['project_name']) ?>
                                </button>
                                <div style="font-size: 0.67rem; color: #64748b; margin-top: 2px;">
                                    <?= e($row['project_type']) ?>
                                    <?php if ($row['deduction_rate'] > 0): ?>
                                        (<?= number_format((float)$row['deduction_rate'], 2) ?>%)
                                    <?php elseif ($row['project_type'] === 'Private'): ?>
                                        (0%)
                                    <?php endif; ?>
                                </div>
                            </td>

                            <!-- 3. CONTRACT ID -->
                            <td class="excel-mono"
                                data-inline-edit="1" data-module="projects" data-id="<?= e($pid) ?>"
                                data-field="contract_id" data-type="text"
                                data-value="<?= e($row['contract_id'] ?? '') ?>"
                                title="Click to edit Contract ID">
                                <?php if (!empty($row['contract_id'])): ?>
                                    <span style="font-weight: 600; color: #334155;"><?= e($row['contract_id']) ?></span>
                                <?php else: ?>
                                    <span style="color: #94a3b8;">&mdash;</span>
                                <?php endif; ?>
                            </td>

                            <!-- 4. CONTRACT AMOUNT -->
                            <td class="excel-num" style="font-weight: 600; color: #0f172a;">
                                <?= format_money($row['contract_amount']) ?>
                            </td>

                            <!-- 5. NET AMOUNT -->
                            <td class="excel-num" style="font-weight: 700; color: #1d4ed8;"
                                title="Project Deductions: <?= e(format_money($row['deductions'])) ?>">
                                <?= format_money($row['net_amount']) ?>
                            </td>

                            <!-- 6. AMOUNT COLLECTED -->
                            <td class="excel-num" style="font-weight: 700; color: <?= $row['amount_collected'] < 0 ? '#dc2626' : ($row['amount_collected'] > 0 ? '#15803d' : '#64748b') ?>;">
                                <?= format_money($row['amount_collected']) ?>
                            </td>

                            <!-- 7. BALANCE COLLECTIBLE -->
                            <td class="excel-num" style="font-weight: 700; color: <?= $hasOverage ? '#dc2626' : ($isFullyCol ? '#15803d' : '#b45309') ?>;">
                                <?= format_money($row['balance_collectible']) ?>
                            </td>

                            <!-- 8. % Collected -->
                            <td class="col-center excel-mono" style="text-align: center; font-weight: 700; color: <?= $pctVal >= 100 ? '#15803d' : ($pctVal > 0 ? '#0369a1' : '#64748b') ?>;">
                                <?= number_format($pctVal, 1) ?>%
                            </td>

                            <?= render_custom_field_table_cells('collections', $row['custom_fields'] ?? null) ?>

                            <!-- 9. ACTION -->
                            <td class="col-center no-print" style="text-align: center;">
                                <div class="excel-actions">
                                    <button type="button" class="btn btn-outline btn-xs btn-view-project-history"
                                        data-project-id="<?= e($pid) ?>" title="View Payment History">
                                        History
                                    </button>
                                    <button type="button" class="btn btn-outline btn-xs btn-edit-project"
                                        data-project="<?= e(json_encode($projectPayload, JSON_UNESCAPED_UNICODE)) ?>"
                                        title="Edit Project">
                                        Edit
                                    </button>
                                    <button type="button" class="btn btn-success btn-xs btn-open-record-payment"
                                        data-project-id="<?= e($pid) ?>" title="Record Payment">
                                        + Record Payment
                                    </button>
                                    <form action="api/actions.php" method="POST" style="display: inline; margin: 0;"
                                        onsubmit="return confirm('Delete project <?= e(addslashes($pid . ' - ' . $row['project_name'])) ?>? Projects with existing payments cannot be deleted.');">
                                        <input type="hidden" name="action" value="delete_project">
                                        <input type="hidden" name="project_id" value="<?= e($pid) ?>">
                                        <button type="submit" class="btn btn-outline btn-xs"
                                            style="color: #dc2626; border-color: #fecaca;" title="Delete Project">
                                            Del
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <?php if (!empty($masterRows)): ?>
                <tfoot>
                    <tr class="excel-total-row">
                        <td colspan="3" style="text-align: right; font-weight: 800; letter-spacing: 0.04em;">TOTAL</td>
                        <td class="excel-num"><?= format_money($kpis['total_contract_amount']) ?></td>
                        <td class="excel-num"><?= format_money($kpis['total_net_amount']) ?></td>
                        <td class="excel-num"><?= format_money($kpis['total_amount_collected']) ?></td>
                        <td class="excel-num"><?= format_money($kpis['total_balance_collectible']) ?></td>
                        <td class="col-center excel-mono" style="text-align: center; font-weight: 800; color: #15803d;">
                            <?= number_format($kpis['overall_percent_collected'], 1) ?>%
                        </td>
                        <?php for ($cf = 0; $cf < $customFieldCnt; $cf++): ?>
                            <td></td>
                        <?php endfor; ?>
                        <td class="no-print"></td>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

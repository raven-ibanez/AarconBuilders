<?php
/**
 * Aarcon Builders ERP - Record Payment
 * Full-width unified payments ledger linked strictly by manual `project_id`.
 * - Top KPI cards: TOTAL CONTRACT AMOUNT, TOTAL NET AMOUNT, TOTAL AMOUNT COLLECTED,
 *   TOTAL BALANCE COLLECTIBLE, and NET COLLECTION.
 * - Columns: PROJECT ID | PROJECT NAME | CONTRACT ID | REMARKS | STATUS |
 *   Expected Date / Date Received | BILLING ON PROCESS | DEDUCTIONS | NET COLLECTION | ACTION
 * - Footer TOTAL row alignment:
 *   1. Under BILLING ON PROCESS -> TOTAL NET COLLECTION
 *   2. Under DEDUCTIONS -> TOTAL DEDUCTIONS
 *   3. Immediately after DEDUCTIONS (under NET COLLECTION) -> TOTAL NET RECEIVED (STATUS = 'Received')
 */

$pageTitle = 'Record Payment';
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/header.php';

$db = get_db();

// Disbursements-style filters (Search, Date Range, Sort Order)
$searchQuery = trim($_GET['search'] ?? '');
$filterStart = trim($_GET['start_date'] ?? '');
$filterEnd   = trim($_GET['end_date'] ?? '');
$sort        = trim($_GET['sort'] ?? 'recent_desc');
if (!in_array($sort, ['recent_desc', 'recent_asc'], true)) {
    $sort = 'recent_desc';
}

// Portfolio KPIs (including NET COLLECTION)
$kpis = get_project_portfolio_kpis($db);

$where  = 'WHERE 1=1';
$params = [];

$effectiveDateExpr = "COALESCE(CASE WHEN cp.status = 'Received' THEN cp.date_received ELSE cp.expected_date_of_collection END, DATE(cp.created_at))";

if ($filterStart !== '' && validate_calendar_date($filterStart)['valid']) {
    $where .= " AND {$effectiveDateExpr} >= ?";
    $params[] = $filterStart;
}
if ($filterEnd !== '' && validate_calendar_date($filterEnd)['valid']) {
    $where .= " AND {$effectiveDateExpr} <= ?";
    $params[] = $filterEnd;
}

$orderDir = ($sort === 'recent_asc') ? 'ASC' : 'DESC';

$payStmt = $db->prepare(
    "SELECT cp.*,
            p.project_name,
            p.contract_id,
            p.project_type,
            p.net_amount AS project_net_amount,
            p.amount_collected AS project_amount_collected,
            p.balance_collectible AS project_balance_collectible
     FROM collection_payments cp
     INNER JOIN projects p ON p.project_id = cp.project_id
     {$where}
     ORDER BY {$effectiveDateExpr} {$orderDir}, cp.payment_id {$orderDir}"
);
$payStmt->execute($params);
$allRows = $payStmt->fetchAll(PDO::FETCH_ASSOC);

// Search across PROJECT NAME, PROJECT ID, CONTRACT ID, REMARKS, and STATUS
$payments = [];
foreach ($allRows as $row) {
    $pid = (string)$row['project_id'];
    $row['project_id']   = $pid;
    $row['project_code'] = $pid;

    if ($searchQuery !== '') {
        $hay = mb_strtolower(implode(' ', [
            $pid,
            (string)$row['project_name'],
            (string)($row['contract_id'] ?? ''),
            (string)($row['remarks'] ?? ''),
            (string)$row['status'],
        ]));
        if (mb_strpos($hay, mb_strtolower($searchQuery)) === false) {
            continue;
        }
    }
    $payments[] = $row;
}

// Compute Footer Totals across displayed rows
$totalBopAll           = 0.00;
$totalDeductionsAll    = 0.00;
$totalNetCollectionAll = 0.00;
$receivedRowCount      = 0;
$receivedNetSum        = 0.00;

foreach ($payments as $pRow) {
    $totalBopAll           += (float)$pRow['billing_on_process'];
    $totalDeductionsAll    += (float)$pRow['deductions'];
    $totalNetCollectionAll += (float)$pRow['net_collection'];

    if ($pRow['status'] === 'Received') {
        $receivedRowCount++;
        $receivedNetSum += (float)$pRow['net_collection'];
    }
}
$totalBopAll           = round($totalBopAll, 2);
$totalDeductionsAll    = round($totalDeductionsAll, 2);
$totalNetCollectionAll = round($totalNetCollectionAll, 2);
$receivedNetSum        = round($receivedNetSum, 2);
$todayIso              = date('Y-m-d');
$hasActiveFilter       = ($searchQuery !== '' || $filterStart !== '' || $filterEnd !== '' || $sort !== 'recent_desc');
?>

<!-- Page Header -->
<div class="page-header no-print">
    <div>
        <h1 class="page-title">Record Payment</h1>
    </div>
    <div style="display: flex; gap: 0.5rem; align-items: center; flex-wrap: wrap;">
        <button type="button" class="btn btn-success btn-sm btn-open-record-payment">+ Record Payment</button>
        <button type="button" class="btn btn-primary btn-sm" data-open-modal="modalAddProject">+ New Project</button>
        <a href="collections.php" class="btn btn-outline btn-sm">Projected Collections</a>
        <a href="cashed_report.php" class="btn btn-outline btn-sm">Cashed Collection Report</a>
    </div>
</div>

<!-- 5 Portfolio & Net Collection KPI Cards -->
<div class="metric-grid no-print"
    style="grid-template-columns: repeat(auto-fit, minmax(190px, 1fr)); margin-bottom: 1.25rem;">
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

    <div class="metric-card" style="border-left: 3px solid <?= $kpis['total_net_collection'] < 0 ? '#dc2626' : '#0284c7' ?>;">
        <div class="metric-label">NET COLLECTION</div>
        <div class="metric-amount" style="color: <?= $kpis['total_net_collection'] < 0 ? '#dc2626' : '#0369a1' ?>;">
            <?= format_money($kpis['total_net_collection']) ?>
        </div>
    </div>
</div>

<!-- Disbursements-Style Filter Bar -->
<div class="card no-print" style="padding: 0.85rem 1.25rem; margin-bottom: 1.25rem;">
    <form action="record_payment.php" method="GET"
        style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin: 0;">
        <!-- Date Range & Sort -->
        <div style="display: flex; align-items: center; gap: 0.45rem; flex-wrap: wrap;">
            <span style="font-weight: 600; font-size: 0.82rem; color: var(--text-muted);">Date Range:</span>
            <input type="date" name="start_date" class="form-control"
                style="width: auto; padding: 0.25rem 0.5rem; font-size: 0.82rem;" value="<?= e($filterStart) ?>" title="From Date">
            <span style="color: var(--text-muted);">&rarr;</span>
            <input type="date" name="end_date" class="form-control"
                style="width: auto; padding: 0.25rem 0.5rem; font-size: 0.82rem;" value="<?= e($filterEnd) ?>" title="To Date">

            <select name="sort" class="form-control"
                style="width: auto; padding: 0.25rem 0.5rem; font-size: 0.82rem;" onchange="this.form.submit();">
                <option value="recent_desc" <?= $sort === 'recent_desc' ? 'selected' : '' ?>>Most Recent First</option>
                <option value="recent_asc" <?= $sort === 'recent_asc' ? 'selected' : '' ?>>Oldest First</option>
            </select>
        </div>

        <!-- Search & Filter/Reset Controls -->
        <div style="display: flex; align-items: center; gap: 0.45rem; flex-wrap: wrap;">
            <input type="text" name="search" class="form-control"
                style="width: 240px; padding: 0.25rem 0.55rem; font-size: 0.82rem;"
                placeholder="Search project, ID, remarks, status..."
                value="<?= e($searchQuery) ?>" data-table-search="#paymentsLedgerTable">
            <button type="submit" class="btn btn-outline btn-sm">Filter</button>
            <?php if ($hasActiveFilter): ?>
                <a href="record_payment.php" class="btn btn-outline btn-sm" style="color: var(--text-muted);">&times; Reset</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- FULL-WIDTH PAYMENTS LEDGER CARD (Includes NET COLLECTION Column & Strict Footer Totals) -->
<div class="excel-sheet-card">
    <div class="excel-sheet-header no-print">
        <div class="excel-sheet-title">
            <span class="excel-sheet-icon">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <rect x="2" y="5" width="20" height="14" rx="2"></rect>
                    <line x1="2" y1="10" x2="22" y2="10"></line>
                </svg>
            </span>
            PAYMENTS LEDGER
        </div>
        <div style="display: flex; align-items: center; gap: 0.6rem; flex-wrap: wrap;">
            <div class="excel-sheet-date"><?= count($payments) ?> RECORD(S)</div>
            <div class="excel-sheet-date" style="color: #166534; border-color: #bbf7d0;">
                NET RECEIVED: <?= format_money($receivedNetSum) ?>
            </div>
        </div>
    </div>

    <div class="table-responsive">
        <table class="excel-table" id="paymentsLedgerTable">
            <thead>
                <tr>
                    <th style="min-width: 108px;">PROJECT ID</th>
                    <th style="min-width: 225px;">PROJECT NAME</th>
                    <th style="min-width: 112px;">CONTRACT ID</th>
                    <th style="min-width: 185px;">REMARKS</th>
                    <th class="col-center" style="min-width: 128px; text-align: center;">STATUS</th>
                    <th class="col-center" style="min-width: 185px; text-align: center;">Expected Date / Date Received</th>
                    <th class="col-num" style="min-width: 148px; text-align: right;">BILLING ON PROCESS</th>
                    <th class="col-num" style="min-width: 132px; text-align: right;">DEDUCTIONS</th>
                    <th class="col-num" style="min-width: 152px; text-align: right;">NET COLLECTION</th>
                    <th class="col-center no-print" style="min-width: 225px; text-align: center;">ACTION</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($payments)): ?>
                    <tr>
                        <td colspan="10" class="empty-state" style="padding: 2.5rem;">
                            No payment records match the current filter.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($payments as $pay): ?>
                        <?php
                        $payId      = (int)$pay['payment_id'];
                        $pid        = (string)$pay['project_id'];
                        $bop        = round((float)$pay['billing_on_process'], 2);
                        $ded        = round((float)$pay['deductions'], 2);
                        $netCol     = round((float)$pay['net_collection'], 2);
                        $isReceived = ($pay['status'] === 'Received');
                        $badgeCls   = get_payment_status_badge_class($pay['status']);
                        $expDate    = $pay['expected_date_of_collection'] ?: null;
                        $recDate    = $pay['date_received'] ?: null;
                        $isOverdue  = (!$isReceived && $expDate && $expDate < $todayIso);

                        $payPayload = [
                            'payment_id'                  => $payId,
                            'project_id'                  => $pid,
                            'project_code'                => $pid,
                            'project_name'                => $pay['project_name'],
                            'contract_id'                 => $pay['contract_id'] ?? '',
                            'billing_on_process'          => $bop,
                            'deductions'                  => $ded,
                            'net_collection'              => $netCol,
                            'remarks'                     => $pay['remarks'] ?? '',
                            'status'                      => $pay['status'],
                            'expected_date_of_collection' => $expDate ?? '',
                            'date_received'               => $recDate ?? '',
                            'over_collection_confirmed'   => (int)($pay['over_collection_confirmed'] ?? 0),
                        ];
                        $payJson = e(json_encode($payPayload, JSON_UNESCAPED_UNICODE));
                        ?>
                        <tr class="<?= $isReceived ? 'row-fully-collected' : '' ?>">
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
                                    style="background: none; border: none; padding: 0; text-align: left; cursor: pointer; font-weight: 700; color: #0f172a; font-size: 0.81rem;">
                                    <?= e($pay['project_name']) ?>
                                </button>
                            </td>

                            <!-- 3. CONTRACT ID -->
                            <td class="excel-mono">
                                <?php if (!empty($pay['contract_id'])): ?>
                                    <span style="font-weight: 600; color: #334155;"><?= e($pay['contract_id']) ?></span>
                                <?php else: ?>
                                    <span style="color: #94a3b8;">&mdash;</span>
                                <?php endif; ?>
                            </td>

                            <!-- 4. REMARKS -->
                            <td>
                                <?php if (!empty($pay['remarks'])): ?>
                                    <span style="font-weight: 600; color: #334155;"><?= e($pay['remarks']) ?></span>
                                <?php else: ?>
                                    <span style="color: #94a3b8;">&mdash;</span>
                                <?php endif; ?>
                            </td>

                            <!-- 5. STATUS -->
                            <td class="col-center" style="text-align: center;">
                                <span class="badge <?= e($badgeCls) ?>" style="font-size: 0.68rem;">
                                    <?= e($pay['status']) ?>
                                </span>
                            </td>

                            <!-- 6. Expected Date / Date Received -->
                            <td class="col-center excel-mono" style="text-align: center;">
                                <?php if ($isReceived): ?>
                                    <span class="date-received-pill">Date Received: <?= format_date($recDate) ?></span>
                                    <?php if ($expDate): ?>
                                        <div style="font-size: 0.64rem; color: #64748b; margin-top: 2px;">
                                            Expected: <?= format_date($expDate) ?>
                                        </div>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <?php if ($expDate): ?>
                                        <span class="expected-date-pill" style="<?= $isOverdue ? 'background:#fef2f2; color:#b91c1c; border-color:#fecaca;' : '' ?>">
                                            Expected: <?= format_date($expDate) ?>
                                        </span>
                                    <?php else: ?>
                                        <span style="color: #94a3b8;">&mdash;</span>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </td>

                            <!-- 7. BILLING ON PROCESS -->
                            <td class="excel-num" style="font-weight: 700; color: #0f172a;">
                                <?= format_money($bop) ?>
                            </td>

                            <!-- 8. DEDUCTIONS -->
                            <td class="excel-num" style="color: <?= $ded > 0 ? '#b91c1c' : '#94a3b8' ?>; font-weight: <?= $ded > 0 ? '600' : '400' ?>;">
                                <?= $ded > 0 ? format_money($ded) : '&mdash;' ?>
                            </td>

                            <!-- 9. NET COLLECTION (Signed — negative allowed) -->
                            <td class="excel-num" style="font-weight: 800; color: <?= $netCol < 0 ? '#dc2626' : ($isReceived ? '#15803d' : '#0369a1') ?>;">
                                <?= format_money($netCol) ?>
                            </td>

                            <!-- 10. ACTION -->
                            <td class="col-center no-print" style="text-align: center;">
                                <div class="excel-actions">
                                    <?php if (!$isReceived): ?>
                                        <button type="button" class="btn btn-success btn-xs btn-mark-received"
                                            data-payment="<?= $payJson ?>">
                                            Mark as Received
                                        </button>
                                    <?php endif; ?>
                                    <button type="button" class="btn btn-outline btn-xs btn-edit-payment"
                                        data-payment="<?= $payJson ?>">
                                        Edit
                                    </button>
                                    <form action="api/actions.php" method="POST" style="display: inline; margin: 0;"
                                        onsubmit="return confirm('Delete this payment entry? Parent project totals will automatically re-sync.');">
                                        <input type="hidden" name="action" value="delete_payment">
                                        <input type="hidden" name="payment_id" value="<?= $payId ?>">
                                        <button type="submit" class="btn btn-outline btn-xs"
                                            style="color: #dc2626; border-color: #fecaca;">
                                            Del
                                        </button>
                                    </form>
                                </div>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <?php if (!empty($payments)): ?>
                <tfoot>
                    <tr class="excel-total-row">
                        <td colspan="6" style="text-align: right; font-weight: 800; letter-spacing: 0.04em;">TOTAL</td>
                        <!-- Under BILLING ON PROCESS: Total NET COLLECTION -->
                        <td class="excel-num <?= $totalNetCollectionAll < 0 ? '' : 'tfoot-blue' ?>"
                            title="Sum of Billing on Process: <?= e(format_money($totalBopAll)) ?>">
                            <div class="tfoot-sub-label">TOTAL NET COLLECTION</div>
                            <div><?= format_money($totalNetCollectionAll) ?></div>
                        </td>
                        <!-- Under DEDUCTIONS: Total DEDUCTIONS -->
                        <td class="excel-num">
                            <div class="tfoot-sub-label">TOTAL DEDUCTIONS</div>
                            <div><?= format_money($totalDeductionsAll) ?></div>
                        </td>
                        <!-- Immediately after DEDUCTIONS (under NET COLLECTION): Total NET RECEIVED -->
                        <td class="excel-num <?= $receivedNetSum < 0 ? '' : 'tfoot-green' ?>">
                            <div class="tfoot-sub-label">NET RECEIVED (<?= $receivedRowCount ?>)</div>
                            <div><?= format_money($receivedNetSum) ?></div>
                        </td>
                        <td class="no-print"></td>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

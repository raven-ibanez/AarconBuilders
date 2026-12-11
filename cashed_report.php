<?php
/**
 * Aarcon Builders ERP - Cashed Collection Report
 * Strictly queries `collection_payments WHERE status = 'Received'` joined with `projects` on `project_id`.
 * Excludes all `For Billing`, `For Check Pickup`, and `On Hold` entries completely.
 */

$pageTitle = 'Cashed Collection Report';
require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/header.php';

$db = get_db();

// Disbursements-style filters (Date Received Range, Sort Order, Search)
$startDate   = trim($_GET['start_date'] ?? '');
$endDate     = trim($_GET['end_date'] ?? '');
$searchQuery = trim($_GET['search'] ?? '');
$sort        = trim($_GET['sort'] ?? 'recent_desc');
if (!in_array($sort, ['recent_desc', 'recent_asc'], true)) {
    $sort = 'recent_desc';
}

// STRICT query: ONLY status = 'Received', joined via project_id
$where  = "WHERE cp.status = 'Received'";
$params = [];

if ($startDate !== '' && validate_calendar_date($startDate)['valid']) {
    $where .= ' AND cp.date_received >= ?';
    $params[] = $startDate;
}
if ($endDate !== '' && validate_calendar_date($endDate)['valid']) {
    $where .= ' AND cp.date_received <= ?';
    $params[] = $endDate;
}

$orderDir = ($sort === 'recent_asc') ? 'ASC' : 'DESC';

$stmt = $db->prepare(
    "SELECT cp.*,
            p.project_name,
            p.contract_id,
            p.project_type,
            p.contract_amount,
            p.net_amount AS project_net_amount,
            p.amount_collected AS project_amount_collected,
            p.balance_collectible AS project_balance_collectible
     FROM collection_payments cp
     INNER JOIN projects p ON p.project_id = cp.project_id
     {$where}
     ORDER BY cp.date_received {$orderDir}, cp.payment_id {$orderDir}"
);
$stmt->execute($params);
$rawPayments = $stmt->fetchAll(PDO::FETCH_ASSOC);

// Search across PROJECT NAME, PROJECT ID, CONTRACT ID, and REMARKS
$cashedPayments = [];
foreach ($rawPayments as $row) {
    $pid = (string)$row['project_id'];
    $row['project_id']   = $pid;
    $row['project_code'] = $pid;

    if ($searchQuery !== '') {
        $hay = mb_strtolower(implode(' ', [
            $pid,
            (string)$row['project_name'],
            (string)($row['contract_id'] ?? ''),
            (string)($row['remarks'] ?? ''),
        ]));
        if (mb_strpos($hay, mb_strtolower($searchQuery)) === false) {
            continue;
        }
    }
    $cashedPayments[] = $row;
}

// Distinct per-project totals (avoids double-counting across multiple received payments)
$totalBop           = 0.00;
$totalDeductions    = 0.00;
$totalNetCollection = 0.00;
$seenProjects       = [];
$totalProjectNet    = 0.00;
$totalBalance       = 0.00;

foreach ($cashedPayments as $pay) {
    $totalBop           += (float)$pay['billing_on_process'];
    $totalDeductions    += (float)$pay['deductions'];
    $totalNetCollection += (float)$pay['net_collection'];

    $pid = (string)$pay['project_id'];
    if (!isset($seenProjects[$pid])) {
        $seenProjects[$pid] = true;
        $totalProjectNet += (float)$pay['project_net_amount'];
        $totalBalance    += (float)$pay['project_balance_collectible'];
    }
}
$totalBop           = round($totalBop, 2);
$totalDeductions    = round($totalDeductions, 2);
$totalNetCollection = round($totalNetCollection, 2);
$hasActiveFilter    = ($startDate !== '' || $endDate !== '' || $searchQuery !== '' || $sort !== 'recent_desc');
?>

<!-- Page Header -->
<div class="page-header no-print">
    <div>
        <h1 class="page-title">Cashed Collection Report</h1>
    </div>
    <div style="display: flex; gap: 0.5rem; align-items: center; flex-wrap: wrap;">
        <button type="button" class="btn btn-success btn-sm btn-open-record-payment">+ Record Payment</button>
        <button type="button" class="btn btn-primary btn-sm" onclick="openPrintReport('cashed_report');">Print Report</button>
        <a href="record_payment.php" class="btn btn-outline btn-sm">Record Payment</a>
        <a href="collections.php" class="btn btn-outline btn-sm">Projected Collections</a>
    </div>
</div>

<!-- 4 Summary KPI Cards -->
<div class="metric-grid no-print"
    style="grid-template-columns: repeat(auto-fit, minmax(215px, 1fr)); margin-bottom: 1.25rem;">
    <div class="metric-card">
        <div class="metric-label">TOTAL NET COLLECTION</div>
        <div class="metric-amount" style="color: <?= $totalNetCollection < 0 ? '#dc2626' : 'var(--color-success)' ?>;">
            <?= format_money($totalNetCollection) ?>
        </div>
    </div>

    <div class="metric-card">
        <div class="metric-label">BILLING ON PROCESS</div>
        <div class="metric-amount" style="color: var(--text-main);">
            <?= format_money($totalBop) ?>
        </div>
    </div>

    <div class="metric-card">
        <div class="metric-label">DEDUCTIONS</div>
        <div class="metric-amount" style="color: #b91c1c;">
            <?= format_money($totalDeductions) ?>
        </div>
    </div>

    <div class="metric-card">
        <div class="metric-label">BALANCE COLLECTIBLE</div>
        <div class="metric-amount" style="color: <?= $totalBalance < 0 ? '#dc2626' : 'var(--color-warning)' ?>;">
            <?= format_money($totalBalance) ?>
        </div>
    </div>
</div>

<!-- Disbursements-Style Filter Bar -->
<div class="card no-print" style="padding: 0.85rem 1.25rem; margin-bottom: 1.25rem;">
    <form action="cashed_report.php" method="GET"
        style="display: flex; justify-content: space-between; align-items: center; flex-wrap: wrap; gap: 0.75rem; margin: 0;">
        <!-- Date Received Range & Sort -->
        <div style="display: flex; align-items: center; gap: 0.45rem; flex-wrap: wrap;">
            <span style="font-weight: 600; font-size: 0.82rem; color: var(--text-muted);">Date Received:</span>
            <input type="date" name="start_date" class="form-control"
                style="width: auto; padding: 0.25rem 0.5rem; font-size: 0.82rem;" value="<?= e($startDate) ?>" title="From Date Received">
            <span style="color: var(--text-muted);">&rarr;</span>
            <input type="date" name="end_date" class="form-control"
                style="width: auto; padding: 0.25rem 0.5rem; font-size: 0.82rem;" value="<?= e($endDate) ?>" title="To Date Received">

            <select name="sort" class="form-control"
                style="width: auto; padding: 0.25rem 0.5rem; font-size: 0.82rem;" onchange="this.form.submit();">
                <option value="recent_desc" <?= $sort === 'recent_desc' ? 'selected' : '' ?>>Most Recent First</option>
                <option value="recent_asc" <?= $sort === 'recent_asc' ? 'selected' : '' ?>>Oldest First</option>
            </select>
        </div>

        <!-- Search & Filter/Reset Controls -->
        <div style="display: flex; align-items: center; gap: 0.45rem; flex-wrap: wrap;">
            <input type="text" name="search" class="form-control"
                style="width: 230px; padding: 0.25rem 0.55rem; font-size: 0.82rem;"
                placeholder="Search project, ID, contract, remarks..."
                value="<?= e($searchQuery) ?>" data-table-search="#cashedReportTable">
            <button type="submit" class="btn btn-outline btn-sm">Filter</button>
            <?php if ($hasActiveFilter): ?>
                <a href="cashed_report.php" class="btn btn-outline btn-sm" style="color: var(--text-muted);">&times; Reset</a>
            <?php endif; ?>
        </div>
    </form>
</div>

<!-- CASHED COLLECTION REPORT TABLE CARD (Bounded Horizontal Scroll — Strictly STATUS = 'Received') -->
<div class="excel-sheet-card">
    <div class="excel-sheet-header no-print">
        <div class="excel-sheet-title">
            <span class="excel-sheet-icon">
                <svg width="13" height="13" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                    <path d="M9 11l3 3L22 4"></path>
                    <path d="M21 12v7a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h11"></path>
                </svg>
            </span>
            CASHED COLLECTIONS
        </div>
        <div style="display: flex; align-items: center; gap: 0.6rem; flex-wrap: wrap;">
            <div class="excel-sheet-date" style="color: #166534; border-color: #bbf7d0;">
                <?= count($cashedPayments) ?> RECEIVED
            </div>
        </div>
    </div>

    <div class="table-responsive">
        <table class="excel-table" id="cashedReportTable">
            <thead>
                <tr>
                    <th style="min-width: 110px;">PROJECT ID</th>
                    <th style="min-width: 220px;">PROJECT NAME</th>
                    <th style="min-width: 115px;">CONTRACT ID</th>
                    <th class="col-center" style="min-width: 132px; text-align: center;">Date Received</th>
                    <th class="col-num" style="min-width: 140px; text-align: right;">BILLING ON PROCESS</th>
                    <th class="col-num" style="min-width: 118px; text-align: right;">DEDUCTIONS</th>
                    <th class="col-num" style="min-width: 136px; text-align: right;">NET COLLECTION</th>
                    <th style="min-width: 170px;">REMARKS</th>
                    <th class="col-center no-print" style="min-width: 90px; text-align: center;">ACTION</th>
                </tr>
            </thead>
            <tbody>
                <?php if (empty($cashedPayments)): ?>
                    <tr>
                        <td colspan="9" class="empty-state" style="padding: 2.5rem;">
                            No received collections match the current filter.
                        </td>
                    </tr>
                <?php else: ?>
                    <?php foreach ($cashedPayments as $pay): ?>
                        <?php
                        $payId  = (int)$pay['payment_id'];
                        $pid    = (string)$pay['project_id'];
                        $bop    = round((float)$pay['billing_on_process'], 2);
                        $ded    = round((float)$pay['deductions'], 2);
                        $netCol = round((float)$pay['net_collection'], 2);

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
                            'status'                      => 'Received',
                            'expected_date_of_collection' => $pay['expected_date_of_collection'] ?? '',
                            'date_received'               => $pay['date_received'] ?? '',
                            'over_collection_confirmed'   => (int)($pay['over_collection_confirmed'] ?? 0),
                        ];
                        ?>
                        <tr>
                            <td>
                                <button type="button" class="project-id-badge btn-view-project-history"
                                    data-project-id="<?= e($pid) ?>" title="View Payment History">
                                    <?= e($pid) ?>
                                </button>
                            </td>

                            <td>
                                <button type="button" class="btn-view-project-history"
                                    data-project-id="<?= e($pid) ?>"
                                    style="background: none; border: none; padding: 0; text-align: left; cursor: pointer; font-weight: 700; color: #0f172a; font-size: 0.81rem;">
                                    <?= e($pay['project_name']) ?>
                                </button>
                            </td>

                            <td class="excel-mono">
                                <?php if (!empty($pay['contract_id'])): ?>
                                    <span style="font-weight: 600; color: #334155;"><?= e($pay['contract_id']) ?></span>
                                <?php else: ?>
                                    <span style="color: #94a3b8;">&mdash;</span>
                                <?php endif; ?>
                            </td>

                            <td class="col-center excel-mono" style="text-align: center;">
                                <span class="date-received-pill"><?= format_date($pay['date_received']) ?></span>
                            </td>

                            <td class="excel-num" style="font-weight: 600; color: #0f172a;">
                                <?= format_money($bop) ?>
                            </td>

                            <td class="excel-num" style="color: <?= $ded > 0 ? '#b91c1c' : '#94a3b8' ?>; font-weight: <?= $ded > 0 ? '600' : '400' ?>;">
                                <?= $ded > 0 ? format_money($ded) : '&mdash;' ?>
                            </td>

                            <td class="excel-num" style="font-weight: 800; color: <?= $netCol < 0 ? '#dc2626' : '#15803d' ?>;">
                                <?= format_money($netCol) ?>
                            </td>

                            <td>
                                <?php if (!empty($pay['remarks'])): ?>
                                    <span style="color: #334155; font-weight: 600;"><?= e($pay['remarks']) ?></span>
                                <?php else: ?>
                                    <span style="color: #94a3b8;">&mdash;</span>
                                <?php endif; ?>
                            </td>

                            <td class="col-center no-print" style="text-align: center;">
                                <button type="button" class="btn btn-outline btn-xs btn-edit-payment"
                                    data-payment="<?= e(json_encode($payPayload, JSON_UNESCAPED_UNICODE)) ?>">
                                    Edit
                                </button>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
            </tbody>
            <?php if (!empty($cashedPayments)): ?>
                <tfoot>
                    <tr class="excel-total-row">
                        <td colspan="4" style="text-align: right; font-weight: 800; letter-spacing: 0.04em;">
                            TOTAL (<?= count($cashedPayments) ?> RECEIVED)
                        </td>
                        <td class="excel-num"><?= format_money($totalBop) ?></td>
                        <td class="excel-num"><?= format_money($totalDeductions) ?></td>
                        <td class="excel-num"><?= format_money($totalNetCollection) ?></td>
                        <td colspan="2"></td>
                    </tr>
                </tfoot>
            <?php endif; ?>
        </table>
    </div>
</div>

<?php require_once __DIR__ . '/includes/footer.php'; ?>

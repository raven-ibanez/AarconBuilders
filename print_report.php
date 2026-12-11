<?php
/**
 * Aarcon Builders - Dedicated Official Printable Financial Statement Generator
 * Purpose-built accounting print layouts (Portrait & Landscape) with zero clipping.
 * Supports: vouchers, checks, cash_requests, collections, collection_report, disbursement_report
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/db.php';
require_once __DIR__ . '/includes/auth.php';

require_login();
if (is_admin()) {
    set_flash('info', 'As an Administrator, you only have access to the Administration module.');
    if (php_sapi_name() !== 'cli') {
        header('Location: admin.php');
        exit;
    }
}

$db = get_db();
$currentUser = current_user();
$type = $_GET['type'] ?? 'disbursement_report';
$allowedTypes = ['vouchers', 'checks', 'cash_requests', 'collections', 'cashed_report', 'collection_report', 'disbursement_report'];
if (!in_array($type, $allowedTypes, true)) {
    $type = 'disbursement_report';
}
if ($type === 'collection_report') {
    $type = 'cashed_report';
}

// Default orientation: portrait fits cleanly on Short Bond Paper; user can switch to landscape in 1 click
$orientation = ($_GET['orientation'] ?? 'portrait') === 'landscape' ? 'landscape' : 'portrait';

// Dynamic Company Settings for Letterhead & Signatories
$companyName     = get_app_name();
$companyTagline  = get_system_setting('company_tagline', APP_TAGLINE);
$companyAddress  = get_system_setting('company_address', 'Unit 203, FSS Bldg. I, #20 Sct. Tuazon cor. Sct. Castor Sts., Quezon City');
$companyPhone    = get_system_setting('company_phone', '+63 (02) 8441-8225');
$companyEmail    = get_system_setting('company_email', 'aarconbuilders@gmail.com');
$fiscalYear      = get_system_setting('fiscal_year', date('Y'));
$defaultApprover = get_default_approver();
$preparedByName  = $currentUser['full_name'] ?? 'Finance Officer';

/**
 * Render populated CMS custom fields as compact print metadata lines
 */
function render_print_custom_fields(string $module, $rawJson): string {
    if (empty($rawJson)) return '';
    $values = is_string($rawJson) ? (json_decode($rawJson, true) ?: []) : (is_array($rawJson) ? $rawJson : []);
    if (empty($values)) return '';
    $defs = get_custom_fields_for_module($module);
    $labelMap = [];
    foreach ($defs as $d) {
        $labelMap[$d['field_key']] = $d['field_label'];
    }
    $items = [];
    foreach ($values as $k => $v) {
        $vStr = trim((string)$v);
        if ($vStr === '') continue;
        $lbl = $labelMap[$k] ?? ucwords(str_replace(['_', '-'], ' ', $k));
        $items[] = '<span class="cf-tag"><strong>' . e($lbl) . ':</strong> ' . e($vStr) . '</span>';
    }
    if (empty($items)) return '';
    return '<div class="cf-line">' . implode(' ', $items) . '</div>';
}

// =========================================================================
// FETCH DATA PER REPORT TYPE (Mirroring each module's exact filters)
// =========================================================================
$docTitle    = 'Official Financial Statement';
$docSubtitle = 'All Recorded Transactions';
$filterMeta  = [];
$kpis        = [];
$recordCount = 0;

if ($type === 'vouchers') {
    $docTitle = 'Check Disbursement Vouchers (CDVs) Registry';

    $reviewFilter   = $_GET['review_status'] ?? 'all';
    $statusFilter   = $_GET['status'] ?? 'all';
    $priorityFilter = $_GET['priority'] ?? 'all';
    $startDate      = $_GET['start_date'] ?? '';
    $endDate        = $_GET['end_date'] ?? '';
    $dateField      = ($_GET['date_field'] ?? 'issue_date') === 'check_date' ? 'check_date' : 'issue_date';
    $searchQuery    = trim($_GET['search'] ?? '');

    $where = 'WHERE 1=1';
    $params = [];
    if ($reviewFilter === 'reviewed') {
        $where .= ' AND (is_reviewed = 1 OR is_reviewed IS NULL)';
        $filterMeta[] = 'Reviewed Only';
    } elseif ($reviewFilter === 'pending') {
        $where .= ' AND is_reviewed = 0';
        $filterMeta[] = 'Pending Review Only';
    }
    if ($statusFilter !== 'all') {
        $where .= ' AND status = ?';
        $params[] = $statusFilter;
        $filterMeta[] = 'Status: ' . ucfirst($statusFilter);
    }
    if ($priorityFilter !== 'all') {
        $where .= ' AND priority_status = ?';
        $params[] = $priorityFilter;
        $filterMeta[] = 'Priority: ' . $priorityFilter;
    }
    if (!empty($startDate) && !empty($endDate)) {
        $where .= " AND {$dateField} BETWEEN ? AND ?";
        $params[] = $startDate;
        $params[] = $endDate;
        $filterMeta[] = ($dateField === 'check_date' ? 'Cheque Date: ' : 'Issue Date: ') . format_date($startDate) . ' – ' . format_date($endDate);
    }
    if (!empty($searchQuery)) {
        $where .= ' AND (voucher_number LIKE ? OR check_number LIKE ? OR payee LIKE ? OR bank_name LIKE ? OR project_name LIKE ? OR project_district LIKE ? OR remarks LIKE ?)';
        $params = array_merge($params, array_fill(0, 7, "%{$searchQuery}%"));
        $filterMeta[] = "Search: \"{$searchQuery}\"";
    }

    $stmt = $db->prepare("SELECT * FROM checks {$where} ORDER BY issue_date DESC, id DESC");
    $stmt->execute($params);
    $vouchers = $stmt->fetchAll();
    $recordCount = count($vouchers);
    $totalAmount = array_sum(array_column($vouchers, 'amount'));
    $reviewedCnt = count(array_filter($vouchers, fn($r) => (int)($r['is_reviewed'] ?? 1) === 1));
    $pendingRevCnt = $recordCount - $reviewedCnt;
    $fundedAmt = array_sum(array_map(fn($r) => $r['status'] === 'funded' ? (float)$r['amount'] : 0, $vouchers));

    $docSubtitle = !empty($filterMeta) ? implode(' • ', $filterMeta) : 'Complete Voucher Registry';
    $kpis = [
        ['label' => 'Total Vouchers', 'value' => number_format($recordCount), 'sub' => "{$reviewedCnt} in checks • {$pendingRevCnt} to review", 'tone' => 'dark'],
        ['label' => 'Total Voucher Amount', 'value' => format_money($totalAmount), 'sub' => 'Gross registered disbursements', 'tone' => 'crimson'],
        ['label' => 'Funded Amount', 'value' => format_money($fundedAmt), 'sub' => 'Approved & released checks', 'tone' => 'green'],
    ];

} elseif ($type === 'checks') {
    $activeTab     = $_GET['tab'] ?? 'funding';
    $dateField     = ($_GET['date_field'] ?? 'check_date') === 'issue_date' ? 'issue_date' : 'check_date';
    $chkDateFilter = $_GET['cheque_filter'] ?? 'all';

    $today        = date('Y-m-d');
    $endOfWeek    = date('Y-m-d', strtotime('+7 days'));
    $startOfMonth = date('Y-m-01');
    $endOfMonth   = date('Y-m-t');

    $startDate = trim($_GET['chk_start'] ?? $_GET['start_date'] ?? '');
    $endDate   = trim($_GET['chk_end'] ?? $_GET['end_date'] ?? '');
    if ($chkDateFilter === 'today') {
        $startDate = $today; $endDate = $today;
        $filterMeta[] = 'Today (' . format_date($today) . ')';
    } elseif ($chkDateFilter === 'week') {
        $startDate = $today; $endDate = $endOfWeek;
        $filterMeta[] = 'Next 7 Days';
    } elseif ($chkDateFilter === 'month') {
        $startDate = $startOfMonth; $endDate = $endOfMonth;
        $filterMeta[] = date('F Y');
    } elseif (!empty($startDate) || !empty($endDate)) {
        $filterMeta[] = ($dateField === 'issue_date' ? 'Issue Date: ' : 'Cheque Date: ') . ($startDate ? format_date($startDate) : 'Start') . ' – ' . ($endDate ? format_date($endDate) : 'End');
    }

    $dateConditions = [];
    if (!empty($startDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) && !empty($endDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
        $dateConditions[] = "{$dateField} BETWEEN " . $db->quote($startDate) . ' AND ' . $db->quote($endDate);
    } elseif (!empty($startDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate)) {
        $dateConditions[] = "{$dateField} >= " . $db->quote($startDate);
    } elseif (!empty($endDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
        $dateConditions[] = "{$dateField} <= " . $db->quote($endDate);
    }
    $dateWhereClause = !empty($dateConditions) ? ' AND (' . implode(' AND ', $dateConditions) . ')' : '';

    if ($activeTab === 'funded') {
        $docTitle = 'Funded Cheques Registry';
        $checksList = $db->query("SELECT * FROM checks WHERE status = 'funded' AND (is_reviewed = 1 OR is_reviewed IS NULL) {$dateWhereClause} ORDER BY check_date DESC, id DESC")->fetchAll();
    } elseif ($activeTab === 'holding') {
        $docTitle = 'Checks Holding Area Report (On Hold)';
        $checksList = $db->query("SELECT * FROM checks WHERE priority_status = 'Hold' AND (is_reviewed = 1 OR is_reviewed IS NULL) {$dateWhereClause} ORDER BY check_date ASC, id DESC")->fetchAll();
    } elseif ($activeTab === 'all') {
        $docTitle = 'All Cheques Master Registry';
        $checksList = $db->query("SELECT * FROM checks WHERE (is_reviewed = 1 OR is_reviewed IS NULL) {$dateWhereClause} ORDER BY id DESC")->fetchAll();
    } else {
        $docTitle = 'Checks Pending Funding Queue';
        $checksList = $db->query("SELECT * FROM checks WHERE status = 'pending' AND (is_reviewed = 1 OR is_reviewed IS NULL) AND (priority_status IS NULL OR priority_status != 'Hold') {$dateWhereClause} ORDER BY CASE WHEN priority_status = 'Prioritized' THEN 0 ELSE 1 END, check_date ASC, id ASC")->fetchAll();
    }

    $recordCount = count($checksList);
    $totalAmount = array_sum(array_column($checksList, 'amount'));
    $pdcCount    = count(array_filter($checksList, fn($c) => get_check_maturity_tag($c['issue_date'], $c['check_date']) === 'Post-Dated Check'));
    $datedCount  = count(array_filter($checksList, fn($c) => get_check_maturity_tag($c['issue_date'], $c['check_date']) === 'Dated Check'));

    $docSubtitle = !empty($filterMeta) ? implode(' • ', $filterMeta) : 'All Dates Included';
    $kpis = [
        ['label' => 'Total Cheques', 'value' => number_format($recordCount), 'sub' => "{$datedCount} dated • {$pdcCount} post-dated", 'tone' => 'dark'],
        ['label' => 'Total Amount', 'value' => format_money($totalAmount), 'sub' => $docTitle, 'tone' => $activeTab === 'funded' ? 'green' : 'crimson'],
    ];

} elseif ($type === 'cash_requests') {
    $activeTab = $_GET['tab'] ?? 'pending';
    $startDate = $_GET['start_date'] ?? '';
    $endDate   = $_GET['end_date'] ?? '';
    $dateCond  = '';
    $dateParams = [];
    if (!empty($startDate) && !empty($endDate)) {
        $dateCond = ' AND request_date BETWEEN ? AND ?';
        $dateParams = [$startDate, $endDate];
        $filterMeta[] = 'Period: ' . format_date($startDate) . ' – ' . format_date($endDate);
    }

    if ($activeTab === 'approved') {
        $docTitle = 'Approved Petty Cash Expenses Journal';
        $stmt = $db->prepare("SELECT * FROM cash_requests WHERE status IN ('approved', 'disbursed') {$dateCond} ORDER BY approved_at DESC, id DESC");
    } elseif ($activeTab === 'all') {
        $docTitle = 'All Cash Requests Master Log';
        $stmt = $db->prepare("SELECT * FROM cash_requests WHERE 1=1 {$dateCond} ORDER BY id DESC");
    } else {
        $docTitle = 'Pending Cash Requests Queue';
        $stmt = $db->prepare("SELECT * FROM cash_requests WHERE status = 'pending' {$dateCond} ORDER BY request_date DESC, id DESC");
    }
    $stmt->execute($dateParams);
    $cashList = $stmt->fetchAll();
    $recordCount = count($cashList);
    $totalCash = array_sum(array_column($cashList, 'amount'));
    $approvedSub = array_sum(array_map(fn($r) => in_array($r['status'], ['approved', 'disbursed'], true) ? (float)$r['amount'] : 0, $cashList));
    $pendingSub  = array_sum(array_map(fn($r) => $r['status'] === 'pending' ? (float)$r['amount'] : 0, $cashList));

    $docSubtitle = !empty($filterMeta) ? implode(' • ', $filterMeta) : 'All Recorded Dates';
    $kpis = [
        ['label' => 'Total Vouchers', 'value' => number_format($recordCount), 'sub' => ucfirst($activeTab) . ' queue', 'tone' => 'dark'],
        ['label' => 'Total Cash Value', 'value' => format_money($totalCash), 'sub' => 'Sum of displayed requests', 'tone' => 'crimson'],
        ['label' => 'Approved / Pending', 'value' => format_money($approvedSub), 'sub' => 'Pending: ' . format_money($pendingSub), 'tone' => 'green'],
    ];

} elseif ($type === 'collections') {
    $docTitle = 'Projected Collections Master Statement';

    $startDate   = trim($_GET['start_date'] ?? '');
    $endDate     = trim($_GET['end_date'] ?? '');
    $sort        = trim($_GET['sort'] ?? 'created_desc');
    $searchQuery = trim($_GET['search'] ?? '');

    if ($startDate !== '' || $endDate !== '') {
        $filterMeta[] = 'Date Created: ' . ($startDate ? format_date($startDate) : 'Start') . ' – ' . ($endDate ? format_date($endDate) : 'Present');
    }
    if ($searchQuery !== '') $filterMeta[] = "Search: \"{$searchQuery}\"";

    $projData        = get_projected_collections_data($db, [
        'search'     => $searchQuery,
        'start_date' => $startDate,
        'end_date'   => $endDate,
        'sort'       => $sort,
    ]);
    $projectedRows   = $projData['rows'];
    $projKpis        = $projData['kpis'];
    $recordCount     = count($projectedRows);

    $docSubtitle = !empty($filterMeta) ? implode(' • ', $filterMeta) : 'All Projects';
    $kpis = [
        ['label' => 'TOTAL CONTRACT AMOUNT', 'value' => format_money($projKpis['total_contract_amount']), 'sub' => $recordCount . ' project(s)', 'tone' => 'dark'],
        ['label' => 'TOTAL NET AMOUNT', 'value' => format_money($projKpis['total_net_amount']), 'sub' => 'Net of tax / deductions', 'tone' => 'blue'],
        ['label' => 'TOTAL AMOUNT COLLECTED', 'value' => format_money($projKpis['total_amount_collected']), 'sub' => number_format($projKpis['overall_percent_collected'], 1) . '% Collected', 'tone' => 'green'],
        ['label' => 'TOTAL BALANCE COLLECTIBLE', 'value' => format_money($projKpis['total_balance_collectible']), 'sub' => 'Net Amount - Collected', 'tone' => 'amber'],
    ];

} elseif ($type === 'cashed_report') {
    $docTitle = 'Cashed Collection Report (Received Only)';

    $filterProject = trim((string)($_GET['project_id'] ?? ''));
    $startDate     = trim($_GET['start_date'] ?? '');
    $endDate       = trim($_GET['end_date'] ?? '');
    $searchQuery   = trim($_GET['search'] ?? '');
    $sort          = trim($_GET['sort'] ?? 'recent_desc');
    $orderDir      = ($sort === 'recent_asc') ? 'ASC' : 'DESC';

    $where  = "WHERE cp.status = 'Received'";
    $params = [];
    if ($filterProject !== '') {
        $where .= ' AND cp.project_id = ?';
        $params[] = $filterProject;
        $filterMeta[] = 'Project ID: ' . $filterProject;
    }
    if ($startDate !== '' && validate_calendar_date($startDate)['valid']) {
        $where .= ' AND cp.date_received >= ?';
        $params[] = $startDate;
    }
    if ($endDate !== '' && validate_calendar_date($endDate)['valid']) {
        $where .= ' AND cp.date_received <= ?';
        $params[] = $endDate;
    }
    if ($startDate !== '' || $endDate !== '') {
        $filterMeta[] = 'Date Received: ' . ($startDate ? format_date($startDate) : 'Start') . ' – ' . ($endDate ? format_date($endDate) : 'Present');
    }
    if ($searchQuery !== '') {
        $filterMeta[] = "Search: \"{$searchQuery}\"";
    }

    $stmt = $db->prepare(
        "SELECT cp.*, p.project_name, p.contract_id, p.project_type,
                p.contract_amount, p.net_amount AS project_net_amount,
                p.balance_collectible AS project_balance_collectible
         FROM collection_payments cp
         INNER JOIN projects p ON p.project_id = cp.project_id
         {$where}
         ORDER BY cp.date_received {$orderDir}, cp.payment_id {$orderDir}"
    );
    $stmt->execute($params);
    $rawCashed = $stmt->fetchAll(PDO::FETCH_ASSOC);

    $cashedList = [];
    foreach ($rawCashed as $rRow) {
        $rRow['project_code'] = (string)$rRow['project_id'];
        if ($searchQuery !== '') {
            $hay = mb_strtolower(implode(' ', [
                (string)$rRow['project_id'],
                (string)$rRow['project_name'], (string)($rRow['contract_id'] ?? ''),
                (string)($rRow['remarks'] ?? '')
            ]));
            if (mb_strpos($hay, mb_strtolower($searchQuery)) === false) continue;
        }
        $cashedList[] = $rRow;
    }
    $recordCount = count($cashedList);

    $totBop = 0.00; $totDed = 0.00; $totNetCol = 0.00;
    $seenPids = []; $totNetProjects = 0.00; $totBalProjects = 0.00;
    foreach ($cashedList as $pRow) {
        $totBop    += (float)$pRow['billing_on_process'];
        $totDed    += (float)$pRow['deductions'];
        $totNetCol += (float)$pRow['net_collection'];
        $pid = (string)$pRow['project_id'];
        if (!isset($seenPids[$pid])) {
            $seenPids[$pid] = true;
            $totNetProjects += (float)$pRow['project_net_amount'];
            $totBalProjects += (float)$pRow['project_balance_collectible'];
        }
    }

    $docSubtitle = !empty($filterMeta) ? implode(' • ', $filterMeta) : 'All Received Collections';
    $kpis = [
        ['label' => 'TOTAL NET COLLECTION', 'value' => format_money($totNetCol), 'sub' => $recordCount . ' received entry(ies)', 'tone' => $totNetCol < 0 ? 'crimson' : 'green'],
        ['label' => 'BILLING ON PROCESS', 'value' => format_money($totBop), 'sub' => 'Deductions: ' . format_money($totDed), 'tone' => 'dark'],
        ['label' => 'PROJECT NET AMOUNT', 'value' => format_money($totNetProjects), 'sub' => count($seenPids) . ' distinct project(s)', 'tone' => 'blue'],
        ['label' => 'BALANCE COLLECTIBLE', 'value' => format_money($totBalProjects), 'sub' => 'Across received projects', 'tone' => 'amber'],
    ];

} else {
    // DISBURSEMENT & CASH BALANCE REPORT
    $docTitle = 'Disbursement & Cash Balance Statement';

    $period       = $_GET['period'] ?? 'all';
    $startDate    = $_GET['start_date'] ?? '';
    $endDate      = $_GET['end_date'] ?? '';
    $colProject   = trim((string)($_GET['col_project'] ?? ''));
    $chkPriority  = $_GET['chk_priority'] ?? 'all';
    $chkDistrict  = $_GET['chk_district'] ?? 'all';
    $cashDistrict = $_GET['cash_district'] ?? 'all';
    $cashStatus   = $_GET['cash_status'] ?? 'all';

    $colWhere  = "WHERE cp.status = 'Received'";
    $chkWhere  = "WHERE status = 'funded'";
    $cashWhere = "WHERE status IN ('approved', 'disbursed')";

    if ($period === 'today') {
        $today = date('Y-m-d');
        $colWhere  .= " AND cp.date_received = '{$today}'";
        $chkWhere  .= " AND check_date = '{$today}'";
        $cashWhere .= " AND request_date = '{$today}'";
        $filterMeta[] = 'Period: Today (' . format_date($today) . ')';
    } elseif ($period === 'week') {
        $sw = date('Y-m-d', strtotime('monday this week'));
        $ew = date('Y-m-d', strtotime('sunday this week'));
        $colWhere  .= " AND cp.date_received BETWEEN '{$sw}' AND '{$ew}'";
        $chkWhere  .= " AND check_date BETWEEN '{$sw}' AND '{$ew}'";
        $cashWhere .= " AND request_date BETWEEN '{$sw}' AND '{$ew}'";
        $filterMeta[] = 'Period: This Week';
    } elseif ($period === 'month') {
        $sm = date('Y-m-01');
        $em = date('Y-m-t');
        $colWhere  .= " AND cp.date_received BETWEEN '{$sm}' AND '{$em}'";
        $chkWhere  .= " AND check_date BETWEEN '{$sm}' AND '{$em}'";
        $cashWhere .= " AND request_date BETWEEN '{$sm}' AND '{$em}'";
        $filterMeta[] = 'Period: ' . date('F Y');
    } elseif ($period === 'custom' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $startDate) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $endDate)) {
        $qs = $db->quote($startDate);
        $qe = $db->quote($endDate);
        $colWhere  .= " AND cp.date_received BETWEEN {$qs} AND {$qe}";
        $chkWhere  .= " AND check_date BETWEEN {$qs} AND {$qe}";
        $cashWhere .= " AND request_date BETWEEN {$qs} AND {$qe}";
        $filterMeta[] = 'Period: ' . format_date($startDate) . ' – ' . format_date($endDate);
    } else {
        $filterMeta[] = 'Period: All Time';
    }

    if ($colProject !== '') $colWhere .= ' AND cp.project_id = ' . $db->quote($colProject);

    if ($chkPriority !== 'all' && $chkPriority !== '') $chkWhere .= ' AND priority_status = ' . $db->quote($chkPriority);
    if ($chkDistrict !== 'all' && $chkDistrict !== '') $chkWhere .= ' AND project_district = ' . $db->quote($chkDistrict);

    if ($cashDistrict !== 'all' && $cashDistrict !== '') $cashWhere .= ' AND project_district = ' . $db->quote($cashDistrict);
    if ($cashStatus !== 'all' && $cashStatus !== '')     $cashWhere .= ' AND status = ' . $db->quote($cashStatus);

    $disbCollections = $db->query(
        "SELECT cp.*, p.project_name, p.contract_id, p.project_type
         FROM collection_payments cp
         INNER JOIN projects p ON p.project_id = cp.project_id
         {$colWhere}
         ORDER BY cp.date_received ASC, cp.payment_id ASC"
    )->fetchAll();
    $disbChecks      = $db->query("SELECT * FROM checks {$chkWhere} ORDER BY check_date ASC")->fetchAll();
    $disbCash        = $db->query("SELECT * FROM cash_requests {$cashWhere} ORDER BY request_date ASC")->fetchAll();

    $totalInflow       = array_sum(array_column($disbCollections, 'net_collection'));
    $totalFundedChecks = array_sum(array_column($disbChecks, 'amount'));
    $totalApprovedCash = array_sum(array_column($disbCash, 'amount'));
    $totalOutflow      = $totalFundedChecks + $totalApprovedCash;
    $netCashBalance    = $totalInflow - $totalOutflow;
    $recordCount       = count($disbCollections) + count($disbChecks) + count($disbCash);

    $docSubtitle = implode(' • ', $filterMeta);
    $kpis = [
        ['label' => '1. Total Collections (Received)', 'value' => format_money($totalInflow), 'sub' => count($disbCollections) . ' received entry(ies)', 'tone' => 'green'],
        ['label' => '2. Less: Funded Cheques', 'value' => format_money($totalFundedChecks), 'sub' => count($disbChecks) . ' funded cheque(s)', 'tone' => 'crimson'],
        ['label' => '3. Less: Cash Expenses', 'value' => format_money($totalApprovedCash), 'sub' => count($disbCash) . ' approved voucher(s)', 'tone' => 'amber'],
        ['label' => 'Net Available Cash Balance', 'value' => format_money($netCashBalance), 'sub' => $netCashBalance >= 0 ? 'Positive Cash Surplus' : 'Cash Deficit', 'tone' => $netCashBalance >= 0 ? 'dark' : 'crimson'],
    ];
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($docTitle) ?> | <?= e($companyName) ?></title>
    <link rel="icon" type="image/png" href="img/logo.png">
    <style id="pageOrientationStyle">
        @page {
            size: letter <?= $orientation ?>;
            margin: 0.45in 0.45in 0.5in 0.45in;
        }
    </style>
    <style>
        * {
            box-sizing: border-box;
            margin: 0;
            padding: 0;
        }

        body {
            background: #e2e8f0;
            color: #0f172a;
            font-family: "Segoe UI", -apple-system, BlinkMacSystemFont, Arial, sans-serif;
            font-size: 10.5px;
            line-height: 1.4;
            -webkit-print-color-adjust: exact;
            print-color-adjust: exact;
        }

        /* Top Action Bar (Screen Only) */
        .print-toolbar {
            background: #0f172a;
            color: #ffffff;
            padding: 10px 22px;
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 12px;
            flex-wrap: wrap;
            position: sticky;
            top: 0;
            z-index: 1000;
            box-shadow: 0 2px 10px rgba(15, 23, 42, 0.25);
        }
        .toolbar-left {
            display: flex;
            align-items: center;
            gap: 10px;
        }
        .toolbar-title {
            font-size: 13.5px;
            font-weight: 700;
            letter-spacing: -0.01em;
        }
        .toolbar-pill {
            font-size: 11px;
            font-weight: 600;
            background: rgba(255, 255, 255, 0.14);
            color: #e2e8f0;
            padding: 2px 9px;
            border-radius: 999px;
        }
        .toolbar-actions {
            display: flex;
            align-items: center;
            gap: 8px;
            flex-wrap: wrap;
        }
        .orient-group {
            display: inline-flex;
            background: rgba(255, 255, 255, 0.1);
            border-radius: 7px;
            padding: 2px;
        }
        .btn-tb {
            border: none;
            border-radius: 6px;
            padding: 6px 13px;
            font-size: 12px;
            font-weight: 600;
            cursor: pointer;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: background 0.15s ease, color 0.15s ease;
        }
        .btn-orient {
            background: transparent;
            color: #cbd5e1;
            padding: 5px 10px;
        }
        .btn-orient.active {
            background: #ffffff;
            color: #0f172a;
        }
        .btn-tb-primary {
            background: #dc2626;
            color: #ffffff;
        }
        .btn-tb-primary:hover {
            background: #b91c1c;
        }
        .btn-tb-secondary {
            background: rgba(255, 255, 255, 0.14);
            color: #ffffff;
        }
        .btn-tb-secondary:hover {
            background: rgba(255, 255, 255, 0.24);
        }

        /* Paper Canvas (Preview) */
        .paper-stage {
            padding: 22px 16px 40px;
            display: flex;
            justify-content: center;
        }
        .paper-sheet {
            width: 8.5in;
            min-height: 11in;
            background: #ffffff;
            padding: 0.45in;
            box-shadow: 0 12px 36px rgba(15, 23, 42, 0.18);
            border-radius: 4px;
            overflow: hidden;
        }
        body.mode-landscape .paper-sheet {
            width: 11in;
            min-height: 8.5in;
        }

        /* Official Letterhead */
        .doc-letterhead {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            gap: 16px;
            padding-bottom: 11px;
            border-bottom: 2.5px solid #0f172a;
            position: relative;
            margin-bottom: 14px;
        }
        .doc-letterhead::after {
            content: "";
            position: absolute;
            left: 0;
            right: 0;
            bottom: -5px;
            height: 1.5px;
            background: #dc2626;
        }
        .brand-block {
            display: flex;
            align-items: center;
            gap: 12px;
            max-width: 60%;
        }
        .brand-logo {
            width: 44px;
            height: 44px;
            object-fit: contain;
            flex-shrink: 0;
        }
        .brand-name {
            font-family: Georgia, "Times New Roman", serif;
            font-size: 16.5pt;
            font-weight: 900;
            letter-spacing: 0.03em;
            color: #0f172a;
            text-transform: uppercase;
            line-height: 1.08;
        }
        .brand-sub {
            font-size: 7.5pt;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.09em;
            color: #dc2626;
            margin-top: 2px;
        }
        .brand-contact {
            font-size: 7.3pt;
            color: #475569;
            margin-top: 3px;
            line-height: 1.3;
        }
        .doc-meta-block {
            text-align: right;
            max-width: 39%;
        }
        .doc-title {
            font-size: 11.5pt;
            font-weight: 900;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            color: #0f172a;
            line-height: 1.2;
        }
        .doc-subtitle {
            font-size: 7.8pt;
            font-weight: 700;
            color: #334155;
            margin-top: 3px;
        }
        .doc-timestamp {
            font-size: 7.2pt;
            color: #64748b;
            margin-top: 2px;
        }

        /* Executive KPI Grid */
        .kpi-strip {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(140px, 1fr));
            gap: 8px;
            margin: 14px 0 16px;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .kpi-card {
            border: 1px solid #cbd5e1;
            border-top: 3px solid #0f172a;
            border-radius: 4px;
            padding: 8px 10px;
            background: #f8fafc;
        }
        .kpi-card.tone-green  { border-top-color: #059669; }
        .kpi-card.tone-crimson{ border-top-color: #dc2626; }
        .kpi-card.tone-blue   { border-top-color: #1d4ed8; }
        .kpi-card.tone-amber  { border-top-color: #d97706; }
        .kpi-label {
            font-size: 6.8pt;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #475569;
        }
        .kpi-value {
            font-size: 11.5pt;
            font-weight: 800;
            color: #0f172a;
            margin-top: 3px;
            font-variant-numeric: tabular-nums;
        }
        .kpi-card.tone-green .kpi-value   { color: #047857; }
        .kpi-card.tone-crimson .kpi-value { color: #b91c1c; }
        .kpi-card.tone-blue .kpi-value    { color: #1d4ed8; }
        .kpi-card.tone-amber .kpi-value   { color: #b45309; }
        .kpi-sub {
            font-size: 6.9pt;
            color: #64748b;
            margin-top: 2px;
        }

        /* Section Banner */
        .section-bar {
            display: flex;
            justify-content: space-between;
            align-items: baseline;
            border-bottom: 1.5px solid #0f172a;
            padding-bottom: 4px;
            margin: 16px 0 7px;
            page-break-after: avoid;
            break-after: avoid;
        }
        .section-bar-title {
            font-size: 9.2pt;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #0f172a;
        }
        .section-bar-total {
            font-size: 8.8pt;
            font-weight: 800;
            color: #0f172a;
            font-variant-numeric: tabular-nums;
        }

        /* Fixed-Layout Accounting Table (Guaranteed 100% Fit, Zero Horizontal Overflow) */
        .stmt-table {
            width: 100%;
            table-layout: fixed;
            border-collapse: collapse;
            margin-bottom: 12px;
            border: 1px solid #cbd5e1;
        }
        .stmt-table thead {
            display: table-header-group;
        }
        .stmt-table tfoot {
            display: table-row-group;
        }
        .stmt-table th {
            background: #0f172a;
            color: #ffffff;
            font-size: 7.2pt;
            font-weight: 700;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            padding: 6px 7px;
            text-align: left;
            border: 1px solid #1e293b;
            word-break: normal;
            overflow-wrap: break-word;
        }
        .stmt-table td {
            padding: 6px 7px;
            font-size: 8pt;
            color: #0f172a;
            border: 1px solid #e2e8f0;
            vertical-align: top;
            word-break: normal;
            overflow-wrap: break-word;
        }
        .stmt-table tbody tr {
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .stmt-table tbody tr:nth-child(even) {
            background: #f8fafc;
        }
        .stmt-table tfoot td,
        .stmt-table tfoot th {
            background: #f1f5f9;
            color: #0f172a;
            font-weight: 800;
            font-size: 8.2pt;
            padding: 7px;
            border-top: 2px solid #0f172a;
            border-bottom: 3px double #0f172a;
            border-left: 1px solid #cbd5e1;
            border-right: 1px solid #cbd5e1;
        }

        .num {
            text-align: right !important;
            font-variant-numeric: tabular-nums;
            white-space: nowrap;
        }
        .center {
            text-align: center !important;
        }
        .primary-txt {
            font-weight: 700;
            color: #0f172a;
            font-size: 8.2pt;
        }
        .secondary-txt {
            font-size: 7.2pt;
            color: #475569;
            margin-top: 2px;
            line-height: 1.3;
        }
        .mono-code {
            font-family: "Consolas", "Courier New", monospace;
            font-weight: 700;
            font-size: 7.7pt;
            color: #0f172a;
        }
        .money-main {
            font-weight: 800;
            font-size: 8.4pt;
            color: #0f172a;
        }
        .money-green { color: #047857 !important; }
        .money-red   { color: #b91c1c !important; }
        .money-amber { color: #b45309 !important; }
        .money-sub {
            font-size: 7pt;
            color: #475569;
            margin-top: 2px;
            font-weight: 600;
        }

        /* Subtle Compact Status Pills */
        .pill {
            display: inline-block;
            font-size: 6.7pt;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.03em;
            padding: 1.5px 5px;
            border-radius: 3px;
            border: 1px solid #94a3b8;
            background: #ffffff;
            color: #1e293b;
        }
        .pill-green  { border-color: #059669; color: #047857; background: #ecfdf5; }
        .pill-red    { border-color: #dc2626; color: #b91c1c; background: #fef2f2; }
        .pill-amber  { border-color: #d97706; color: #b45309; background: #fffbeb; }
        .pill-muted  { border-color: #cbd5e1; color: #475569; background: #f8fafc; }

        .cf-line {
            margin-top: 3px;
            display: flex;
            flex-wrap: wrap;
            gap: 3px;
        }
        .cf-tag {
            font-size: 6.8pt;
            color: #334155;
            background: #f1f5f9;
            border: 1px solid #cbd5e1;
            border-radius: 3px;
            padding: 1px 4px;
        }

        .empty-note {
            border: 1px dashed #cbd5e1;
            border-radius: 4px;
            padding: 14px;
            text-align: center;
            color: #64748b;
            font-size: 8.2pt;
            margin-bottom: 12px;
        }

        /* Reconciliation Summary Box (Disbursement Report) */
        .recon-box {
            border: 1.5px solid #0f172a;
            border-radius: 4px;
            padding: 10px 14px;
            margin-top: 14px;
            background: #f8fafc;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .recon-title {
            font-size: 8pt;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.05em;
            color: #475569;
            margin-bottom: 6px;
        }
        .recon-row {
            display: flex;
            justify-content: space-between;
            padding: 4px 0;
            border-bottom: 1px solid #e2e8f0;
            font-size: 8.4pt;
        }
        .recon-row.recon-final {
            border-bottom: none;
            border-top: 2px solid #0f172a;
            margin-top: 4px;
            padding-top: 7px;
            font-size: 9.5pt;
            font-weight: 900;
        }

        /* Official 3-Signatory Footer */
        .signatories {
            display: grid;
            grid-template-columns: repeat(3, 1fr);
            gap: 26px;
            margin-top: 36px;
            page-break-inside: avoid;
            break-inside: avoid;
        }
        .sig-box {
            text-align: center;
        }
        .sig-gap {
            height: 40px;
        }
        .sig-name {
            font-size: 8.5pt;
            font-weight: 800;
            color: #0f172a;
            margin-bottom: 3px;
        }
        .sig-rule {
            border-top: 1.25px solid #0f172a;
            padding-top: 5px;
            font-size: 7.8pt;
            font-weight: 800;
            text-transform: uppercase;
            letter-spacing: 0.04em;
            color: #0f172a;
        }
        .sig-role {
            font-size: 7.2pt;
            color: #475569;
            margin-top: 1px;
        }

        .doc-footer-note {
            margin-top: 20px;
            padding-top: 8px;
            border-top: 1px solid #e2e8f0;
            display: flex;
            justify-content: space-between;
            font-size: 6.9pt;
            color: #64748b;
        }

        @media print {
            body {
                background: #ffffff !important;
            }
            .print-toolbar {
                display: none !important;
            }
            .paper-stage {
                padding: 0 !important;
                display: block !important;
            }
            .paper-sheet {
                width: 100% !important;
                min-height: 0 !important;
                padding: 0 !important;
                box-shadow: none !important;
                border-radius: 0 !important;
                overflow: visible !important;
            }
        }
    </style>
</head>
<body class="mode-<?= $orientation ?>">

    <!-- Interactive Print Preview Toolbar -->
    <div class="print-toolbar">
        <div class="toolbar-left">
            <span class="toolbar-title"><?= e($docTitle) ?></span>
            <span class="toolbar-pill"><?= number_format($recordCount) ?> record(s)</span>
        </div>
        <div class="toolbar-actions">
            <div class="orient-group" role="group" aria-label="Paper Orientation">
                <button type="button" class="btn-tb btn-orient <?= $orientation === 'portrait' ? 'active' : '' ?>" id="btnPortrait" onclick="setOrientation('portrait')">Portrait</button>
                <button type="button" class="btn-tb btn-orient <?= $orientation === 'landscape' ? 'active' : '' ?>" id="btnLandscape" onclick="setOrientation('landscape')">Landscape</button>
            </div>
            <button type="button" class="btn-tb btn-tb-primary" onclick="window.print();">
                Print / Save PDF
            </button>
            <button type="button" class="btn-tb btn-tb-secondary" onclick="if (window.opener) { window.close(); } else { window.history.back(); }">
                Back
            </button>
        </div>
    </div>

    <div class="paper-stage">
        <div class="paper-sheet">

            <!-- Official Dynamic Company Letterhead -->
            <header class="doc-letterhead">
                <div class="brand-block">
                    <img src="img/logo.png" alt="<?= e($companyName) ?> Logo" class="brand-logo">
                    <div>
                        <div class="brand-name"><?= e($companyName) ?></div>
                        <div class="brand-sub"><?= e($companyTagline) ?></div>
                        <div class="brand-contact">
                            <?= e($companyAddress) ?>
                            <?php if (!empty($companyPhone)): ?> &bull; Tel: <?= e($companyPhone) ?><?php endif; ?>
                            <?php if (!empty($companyEmail)): ?> &bull; <?= e($companyEmail) ?><?php endif; ?>
                        </div>
                    </div>
                </div>
                <div class="doc-meta-block">
                    <div class="doc-title"><?= e($docTitle) ?></div>
                    <div class="doc-subtitle"><?= e($docSubtitle) ?></div>
                    <div class="doc-timestamp">
                        FY <?= e($fiscalYear) ?> &bull; Generated <?= date('F d, Y h:i A') ?>
                    </div>
                </div>
            </header>

            <!-- Executive KPI Strip -->
            <?php if (!empty($kpis)): ?>
                <section class="kpi-strip">
                    <?php foreach ($kpis as $kpi): ?>
                        <div class="kpi-card tone-<?= e($kpi['tone']) ?>">
                            <div class="kpi-label"><?= e($kpi['label']) ?></div>
                            <div class="kpi-value"><?= e($kpi['value']) ?></div>
                            <?php if (!empty($kpi['sub'])): ?>
                                <div class="kpi-sub"><?= e($kpi['sub']) ?></div>
                            <?php endif; ?>
                        </div>
                    <?php endforeach; ?>
                </section>
            <?php endif; ?>

            <!-- ============================================================ -->
            <!-- VIEW 1: CHECK DISBURSEMENT VOUCHERS (CDVs) -->
            <!-- ============================================================ -->
            <?php if ($type === 'vouchers'): ?>
                <div class="section-bar">
                    <span class="section-bar-title">Voucher &amp; Cheque Schedule (<?= $recordCount ?>)</span>
                    <span class="section-bar-total">Total: <?= format_money($totalAmount) ?></span>
                </div>

                <?php if (empty($vouchers)): ?>
                    <div class="empty-note">No check vouchers match the selected filters.</div>
                <?php else: ?>
                    <table class="stmt-table">
                        <colgroup>
                            <col style="width: 19%;">
                            <col style="width: 14%;">
                            <col style="width: 21%;">
                            <col style="width: 20%;">
                            <col style="width: 12%;">
                            <col style="width: 14%;">
                        </colgroup>
                        <thead>
                            <tr>
                                <th>Voucher &amp; Check #</th>
                                <th>Dates</th>
                                <th>Payee &amp; Category</th>
                                <th>Project &amp; Particulars</th>
                                <th class="center">Status</th>
                                <th class="num">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($vouchers as $v): ?>
                                <?php
                                    $vNo = !empty($v['voucher_number']) ? $v['voucher_number'] : sprintf('CV-%s-%04d', date('Y'), $v['id']);
                                    $prio = $v['priority_status'] ?: 'Standard';
                                    $reviewed = (int)($v['is_reviewed'] ?? 1) === 1;
                                ?>
                                <tr>
                                    <td>
                                        <div class="mono-code"><?= e($vNo) ?></div>
                                        <div class="secondary-txt">Chk #: <strong class="mono-code"><?= e($v['check_number']) ?></strong></div>
                                        <div class="secondary-txt"><?= e($v['bank_name']) ?></div>
                                    </td>
                                    <td>
                                        <div class="primary-txt" style="font-size: 7.7pt;">Iss: <?= format_date($v['issue_date']) ?></div>
                                        <div class="secondary-txt">
                                            Chq: <?= !empty($v['check_date']) ? format_date($v['check_date']) : '<em>Pending</em>' ?>
                                        </div>
                                        <div class="secondary-txt"><?= e(get_check_maturity_tag($v['issue_date'], $v['check_date'])) ?></div>
                                    </td>
                                    <td>
                                        <div class="primary-txt"><?= e($v['payee']) ?></div>
                                        <div class="secondary-txt">
                                            <span class="pill pill-muted"><?= e($v['category'] ?: 'Materials') ?></span>
                                            <?php if ($prio === 'Prioritized'): ?>
                                                <span class="pill pill-amber">Prioritized</span>
                                            <?php elseif ($prio === 'Hold'): ?>
                                                <span class="pill pill-red">Hold</span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="primary-txt" style="font-size: 7.8pt;"><?= e($v['project_name']) ?></div>
                                        <?php if (!empty($v['project_district'])): ?>
                                            <div class="secondary-txt">District: <?= e($v['project_district']) ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($v['remarks'])): ?>
                                            <div class="secondary-txt"><?= e($v['remarks']) ?></div>
                                        <?php endif; ?>
                                        <?= render_print_custom_fields('checks', $v['custom_fields'] ?? '') ?>
                                    </td>
                                    <td class="center">
                                        <?php if ($v['status'] === 'funded'): ?>
                                            <span class="pill pill-green">Funded</span>
                                        <?php elseif ($v['status'] === 'cancelled'): ?>
                                            <span class="pill pill-red">Void</span>
                                        <?php elseif ($reviewed): ?>
                                            <span class="pill pill-muted">In Checks</span>
                                        <?php else: ?>
                                            <span class="pill pill-amber">To Review</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="num">
                                        <div class="money-main"><?= format_money($v['amount']) ?></div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="5" class="num" style="text-transform: uppercase;">Total Voucher Amount (<?= $recordCount ?> record<?= $recordCount === 1 ? '' : 's' ?>):</td>
                                <td class="num money-red"><?= format_money($totalAmount) ?></td>
                            </tr>
                        </tfoot>
                    </table>
                <?php endif; ?>

            <!-- ============================================================ -->
            <!-- VIEW 2: CHECK MANAGEMENT (PENDING / FUNDED / HOLDING / ALL) -->
            <!-- ============================================================ -->
            <?php elseif ($type === 'checks'): ?>
                <div class="section-bar">
                    <span class="section-bar-title"><?= e($docTitle) ?> (<?= $recordCount ?>)</span>
                    <span class="section-bar-total">Total: <?= format_money($totalAmount) ?></span>
                </div>

                <?php if (empty($checksList)): ?>
                    <div class="empty-note">No cheques found for the selected view and date filter.</div>
                <?php else: ?>
                    <table class="stmt-table">
                        <colgroup>
                            <col style="width: 19%;">
                            <col style="width: 14%;">
                            <col style="width: 20%;">
                            <col style="width: 20%;">
                            <col style="width: 13%;">
                            <col style="width: 14%;">
                        </colgroup>
                        <thead>
                            <tr>
                                <th>Check &amp; Voucher #</th>
                                <th>Dates</th>
                                <th>Payee / Supplier</th>
                                <th>Project &amp; Details</th>
                                <th class="center">Status / Audit</th>
                                <th class="num">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($checksList as $chk): ?>
                                <?php $prio = $chk['priority_status'] ?: 'Standard'; ?>
                                <tr>
                                    <td>
                                        <div class="mono-code"><?= e($chk['check_number']) ?></div>
                                        <?php if (!empty($chk['voucher_number'])): ?>
                                            <div class="secondary-txt">Vch: <strong class="mono-code"><?= e($chk['voucher_number']) ?></strong></div>
                                        <?php endif; ?>
                                        <div class="secondary-txt"><?= e($chk['bank_name']) ?></div>
                                    </td>
                                    <td>
                                        <div class="primary-txt" style="font-size: 7.7pt;">Chq: <?= !empty($chk['check_date']) ? format_date($chk['check_date']) : '<em>Pending</em>' ?></div>
                                        <div class="secondary-txt">Iss: <?= format_date($chk['issue_date']) ?></div>
                                        <div class="secondary-txt"><?= e(get_check_maturity_tag($chk['issue_date'], $chk['check_date'])) ?></div>
                                    </td>
                                    <td>
                                        <div class="primary-txt"><?= e($chk['payee']) ?></div>
                                        <div class="secondary-txt">
                                            <?php if ($prio === 'Prioritized'): ?>
                                                <span class="pill pill-amber">Prioritized</span>
                                            <?php elseif ($prio === 'Hold'): ?>
                                                <span class="pill pill-red">On Hold</span>
                                            <?php else: ?>
                                                <span class="pill pill-muted">Standard</span>
                                            <?php endif; ?>
                                            <?php if (!empty($chk['category'])): ?>
                                                <span><?= e($chk['category']) ?></span>
                                            <?php endif; ?>
                                        </div>
                                    </td>
                                    <td>
                                        <div class="primary-txt" style="font-size: 7.8pt;"><?= e($chk['project_name']) ?></div>
                                        <?php if (!empty($chk['project_district'])): ?>
                                            <div class="secondary-txt">District: <?= e($chk['project_district']) ?></div>
                                        <?php endif; ?>
                                        <?php if (!empty($chk['remarks'])): ?>
                                            <div class="secondary-txt"><?= e($chk['remarks']) ?></div>
                                        <?php endif; ?>
                                        <?= render_print_custom_fields('checks', $chk['custom_fields'] ?? '') ?>
                                    </td>
                                    <td class="center">
                                        <?php if ($chk['status'] === 'funded'): ?>
                                            <span class="pill pill-green">Funded</span>
                                            <?php if (!empty($chk['funded_at'])): ?>
                                                <div class="secondary-txt"><?= format_date($chk['funded_at'], 'M d, Y') ?></div>
                                            <?php endif; ?>
                                            <?php if (!empty($chk['funded_by'])): ?>
                                                <div class="secondary-txt"><?= e($chk['funded_by']) ?></div>
                                            <?php endif; ?>
                                        <?php elseif ($chk['status'] === 'cancelled'): ?>
                                            <span class="pill pill-red">Cancelled</span>
                                        <?php else: ?>
                                            <span class="pill pill-amber">Pending</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="num">
                                        <div class="money-main"><?= format_money($chk['amount']) ?></div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="5" class="num" style="text-transform: uppercase;">Total (<?= $recordCount ?> cheque<?= $recordCount === 1 ? '' : 's' ?>):</td>
                                <td class="num money-red"><?= format_money($totalAmount) ?></td>
                            </tr>
                        </tfoot>
                    </table>
                <?php endif; ?>

            <!-- ============================================================ -->
            <!-- VIEW 3: CASH REQUESTS / PETTY CASH JOURNAL -->
            <!-- ============================================================ -->
            <?php elseif ($type === 'cash_requests'): ?>
                <div class="section-bar">
                    <span class="section-bar-title"><?= e($docTitle) ?> (<?= $recordCount ?>)</span>
                    <span class="section-bar-total">Total: <?= format_money($totalCash) ?></span>
                </div>

                <?php if (empty($cashList)): ?>
                    <div class="empty-note">No petty cash requests found in this period.</div>
                <?php else: ?>
                    <table class="stmt-table">
                        <colgroup>
                            <col style="width: 16%;">
                            <col style="width: 18%;">
                            <col style="width: 14%;">
                            <col style="width: 26%;">
                            <col style="width: 13%;">
                            <col style="width: 13%;">
                        </colgroup>
                        <thead>
                            <tr>
                                <th>Voucher &amp; Date</th>
                                <th>Project / Dept</th>
                                <th>Requested By</th>
                                <th>Purpose / Particulars</th>
                                <th class="center">Status &amp; Audit</th>
                                <th class="num">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($cashList as $req): ?>
                                <tr>
                                    <td>
                                        <div class="mono-code"><?= e($req['voucher_no']) ?></div>
                                        <div class="secondary-txt"><?= format_date($req['request_date']) ?></div>
                                    </td>
                                    <td>
                                        <div class="primary-txt" style="font-size: 7.8pt;"><?= e($req['department_or_project']) ?></div>
                                        <?php if (!empty($req['project_district'])): ?>
                                            <div class="secondary-txt"><span class="pill pill-muted"><?= e($req['project_district']) ?></span></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="primary-txt" style="font-size: 7.8pt;"><?= e($req['requested_by']) ?></div>
                                    </td>
                                    <td>
                                        <div><?= e($req['purpose']) ?></div>
                                        <?= render_print_custom_fields('cash_requests', $req['custom_fields'] ?? '') ?>
                                    </td>
                                    <td class="center">
                                        <?php if ($req['status'] === 'approved' || $req['status'] === 'disbursed'): ?>
                                            <span class="pill pill-green"><?= e(ucfirst($req['status'])) ?></span>
                                            <?php if (!empty($req['approved_at'])): ?>
                                                <div class="secondary-txt"><?= format_date($req['approved_at'], 'M d, Y') ?></div>
                                            <?php endif; ?>
                                            <?php if (!empty($req['approved_by'])): ?>
                                                <div class="secondary-txt"><?= e($req['approved_by']) ?></div>
                                            <?php endif; ?>
                                        <?php elseif ($req['status'] === 'rejected'): ?>
                                            <span class="pill pill-red">Rejected</span>
                                        <?php else: ?>
                                            <span class="pill pill-amber">Pending</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="num">
                                        <div class="money-main"><?= format_money($req['amount']) ?></div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="5" class="num" style="text-transform: uppercase;">Total Cash Requests (<?= $recordCount ?>):</td>
                                <td class="num money-red"><?= format_money($totalCash) ?></td>
                            </tr>
                        </tfoot>
                    </table>
                <?php endif; ?>

            <!-- ============================================================ -->
            <!-- VIEW 4: PROJECTED COLLECTIONS MASTER STATEMENT               -->
            <!-- ============================================================ -->
            <?php elseif ($type === 'collections'): ?>
                <div class="section-bar">
                    <span class="section-bar-title">Projected Collections Master Schedule (<?= $recordCount ?> project<?= $recordCount === 1 ? '' : 's' ?>)</span>
                    <span class="section-bar-total">Collected: <?= format_money($projKpis['total_amount_collected']) ?> (<?= number_format($projKpis['overall_percent_collected'], 1) ?>%)</span>
                </div>

                <?php if (empty($projectedRows)): ?>
                    <div class="empty-note">No projects found matching the active filters.</div>
                <?php else: ?>
                    <table class="stmt-table">
                        <colgroup>
                            <col style="width: 11%;">
                            <col style="width: 26%;">
                            <col style="width: 11%;">
                            <col style="width: 14%;">
                            <col style="width: 13%;">
                            <col style="width: 13%;">
                            <col style="width: 12%;">
                        </colgroup>
                        <thead>
                            <tr>
                                <th>PROJECT ID</th>
                                <th>PROJECT NAME</th>
                                <th>CONTRACT ID</th>
                                <th class="num">CONTRACT AMOUNT</th>
                                <th class="num">NET AMOUNT</th>
                                <th class="num">AMOUNT COLLECTED</th>
                                <th class="num">BALANCE / %</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($projectedRows as $row): ?>
                                <tr>
                                    <td class="mono-code"><?= e($row['project_code']) ?></td>
                                    <td>
                                        <div class="primary-txt"><?= e($row['project_name']) ?></div>
                                        <div class="secondary-txt"><?= e($row['project_type']) ?> (<?= number_format((float)$row['deduction_rate'], 2) ?>%)</div>
                                        <?= render_print_custom_fields('collections', $row['custom_fields'] ?? '') ?>
                                    </td>
                                    <td class="mono-code"><?= !empty($row['contract_id']) ? e($row['contract_id']) : '&mdash;' ?></td>
                                    <td class="num money-main"><?= format_money($row['contract_amount']) ?></td>
                                    <td class="num money-main"><?= format_money($row['net_amount']) ?></td>
                                    <td class="num money-main money-green"><?= format_money($row['amount_collected']) ?></td>
                                    <td class="num">
                                        <div class="money-main <?= !empty($row['is_fully_collected']) ? 'money-green' : 'money-amber' ?>"><?= format_money($row['balance_collectible']) ?></div>
                                        <div class="money-sub"><?= number_format((float)$row['percent_collected'], 1) ?>%</div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="3" style="text-transform: uppercase;">TOTAL (<?= $recordCount ?> Projects)</td>
                                <td class="num"><?= format_money($projKpis['total_contract_amount']) ?></td>
                                <td class="num"><?= format_money($projKpis['total_net_amount']) ?></td>
                                <td class="num money-green"><?= format_money($projKpis['total_amount_collected']) ?></td>
                                <td class="num money-amber">
                                    <div><?= format_money($projKpis['total_balance_collectible']) ?></div>
                                    <div class="money-sub"><?= number_format((float)$projKpis['overall_percent_collected'], 1) ?>%</div>
                                </td>
                            </tr>
                        </tfoot>
                    </table>
                <?php endif; ?>

            <!-- ============================================================ -->
            <!-- VIEW 5: CASHED COLLECTION REPORT (STATUS = 'Received' ONLY)  -->
            <!-- ============================================================ -->
            <?php elseif ($type === 'cashed_report'): ?>
                <div class="section-bar">
                    <span class="section-bar-title">Cashed Collections Statement &mdash; Received Only (<?= $recordCount ?> entr<?= $recordCount === 1 ? 'y' : 'ies' ?>)</span>
                    <span class="section-bar-total <?= $totNetCol < 0 ? 'money-red' : 'money-green' ?>">TOTAL NET COLLECTION: <?= format_money($totNetCol) ?></span>
                </div>

                <?php if (empty($cashedList)): ?>
                    <div class="empty-note">No received collections found matching the active filters.</div>
                <?php else: ?>
                    <table class="stmt-table">
                        <colgroup>
                            <col style="width: 12%;">
                            <col style="width: 12%;">
                            <col style="width: 26%;">
                            <col style="width: 16%;">
                            <col style="width: 17%;">
                            <col style="width: 17%;">
                        </colgroup>
                        <thead>
                            <tr>
                                <th>PROJECT ID</th>
                                <th>Date Received</th>
                                <th>PROJECT NAME &amp; CONTRACT ID</th>
                                <th>REMARKS</th>
                                <th class="num">BILLING / DEDUCTIONS</th>
                                <th class="num">NET COLLECTION</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($cashedList as $pay): ?>
                                <?php $netVal = round((float)$pay['net_collection'], 2); ?>
                                <tr>
                                    <td class="mono-code"><?= e($pay['project_code']) ?></td>
                                    <td class="mono-code"><?= format_date($pay['date_received']) ?></td>
                                    <td>
                                        <div class="primary-txt"><?= e($pay['project_name']) ?></div>
                                        <?php if (!empty($pay['contract_id'])): ?>
                                            <div class="secondary-txt">Contract ID: <span class="mono-code"><?= e($pay['contract_id']) ?></span></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div><?= !empty($pay['remarks']) ? e($pay['remarks']) : '&mdash;' ?></div>
                                        <div class="secondary-txt">Bal: <?= format_money($pay['project_balance_collectible']) ?></div>
                                    </td>
                                    <td class="num">
                                        <div class="money-main"><?= format_money($pay['billing_on_process']) ?></div>
                                        <?php if ((float)$pay['deductions'] > 0): ?>
                                            <div class="money-sub">Ded: <?= format_money($pay['deductions']) ?></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="num money-main <?= $netVal < 0 ? 'money-red' : 'money-green' ?>"><?= format_money($netVal) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="4" style="text-transform: uppercase;">GRAND TOTAL (<?= $recordCount ?> RECEIVED)</td>
                                <td class="num">
                                    <div><?= format_money($totBop) ?></div>
                                    <?php if ($totDed > 0): ?>
                                        <div class="money-sub">Ded: <?= format_money($totDed) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="num <?= $totNetCol < 0 ? 'money-red' : 'money-green' ?>"><?= format_money($totNetCol) ?></td>
                            </tr>
                        </tfoot>
                    </table>
                <?php endif; ?>

            <!-- ============================================================ -->
            <!-- VIEW 6: DISBURSEMENT & CASH BALANCE REPORT -->
            <!-- ============================================================ -->
            <?php else: ?>

                <!-- Section 1: Inflow Collections (Received Only) -->
                <div class="section-bar">
                    <span class="section-bar-title">1. Inflow: Received Collections (<?= count($disbCollections) ?>)</span>
                    <span class="section-bar-total money-green">Subtotal: <?= format_money($totalInflow) ?></span>
                </div>
                <?php if (empty($disbCollections)): ?>
                    <div class="empty-note">No received collections recorded for this period.</div>
                <?php else: ?>
                    <table class="stmt-table">
                        <colgroup>
                            <col style="width: 14%;">
                            <col style="width: 15%;">
                            <col style="width: 31%;">
                            <col style="width: 22%;">
                            <col style="width: 18%;">
                        </colgroup>
                        <thead>
                            <tr>
                                <th>Date Received</th>
                                <th>PROJECT ID</th>
                                <th>PROJECT NAME &amp; CONTRACT ID</th>
                                <th>REMARKS</th>
                                <th class="num">NET COLLECTION</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($disbCollections as $col): ?>
                                <?php $colCode = (string)$col['project_id']; $colNet = round((float)$col['net_collection'], 2); ?>
                                <tr>
                                    <td class="mono-code"><?= format_date($col['date_received']) ?></td>
                                    <td class="mono-code"><?= e($colCode) ?></td>
                                    <td>
                                        <div class="primary-txt" style="font-size: 7.8pt;"><?= e($col['project_name']) ?></div>
                                        <?php if (!empty($col['contract_id'])): ?>
                                            <div class="secondary-txt">Contract ID: <span class="mono-code"><?= e($col['contract_id']) ?></span></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="primary-txt"><?= !empty($col['remarks']) ? e($col['remarks']) : '&mdash;' ?></div>
                                        <div class="secondary-txt"><span class="pill pill-green">Received</span></div>
                                    </td>
                                    <td class="num money-main <?= $colNet < 0 ? 'money-red' : 'money-green' ?>"><?= format_money($colNet) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="4" class="num" style="text-transform: uppercase;">Total Collections (Received Inflow):</td>
                                <td class="num <?= $totalInflow < 0 ? 'money-red' : 'money-green' ?>"><?= format_money($totalInflow) ?></td>
                            </tr>
                        </tfoot>
                    </table>
                <?php endif; ?>

                <!-- Section 2: Outflow Funded Cheques -->
                <div class="section-bar">
                    <span class="section-bar-title">2. Outflow: Funded Cheques (<?= count($disbChecks) ?>)</span>
                    <span class="section-bar-total money-red">Subtotal: <?= format_money($totalFundedChecks) ?></span>
                </div>
                <?php if (empty($disbChecks)): ?>
                    <div class="empty-note">No funded cheques recorded for this period.</div>
                <?php else: ?>
                    <table class="stmt-table">
                        <colgroup>
                            <col style="width: 15%;">
                            <col style="width: 24%;">
                            <col style="width: 23%;">
                            <col style="width: 22%;">
                            <col style="width: 16%;">
                        </colgroup>
                        <thead>
                            <tr>
                                <th>Dates</th>
                                <th>Check #, Voucher &amp; Bank</th>
                                <th>Payee / Supplier</th>
                                <th>Project &amp; District</th>
                                <th class="num">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($disbChecks as $chk): ?>
                                <tr>
                                    <td>
                                        <div class="mono-code">Chq: <?= format_date($chk['check_date']) ?></div>
                                        <div class="secondary-txt">Iss: <?= format_date($chk['issue_date']) ?></div>
                                    </td>
                                    <td>
                                        <div class="mono-code"><?= e($chk['check_number']) ?></div>
                                        <?php if (!empty($chk['voucher_number'])): ?>
                                            <div class="secondary-txt">Vch: <strong class="mono-code"><?= e($chk['voucher_number']) ?></strong></div>
                                        <?php endif; ?>
                                        <div class="secondary-txt"><?= e($chk['bank_name']) ?></div>
                                    </td>
                                    <td>
                                        <div class="primary-txt"><?= e($chk['payee']) ?></div>
                                        <?php if (($chk['priority_status'] ?? '') === 'Prioritized'): ?>
                                            <div class="secondary-txt"><span class="pill pill-amber">Prioritized</span></div>
                                        <?php endif; ?>
                                    </td>
                                    <td>
                                        <div class="primary-txt" style="font-size: 7.8pt;"><?= e($chk['project_name']) ?></div>
                                        <?php if (!empty($chk['project_district'])): ?>
                                            <div class="secondary-txt"><span class="pill pill-muted"><?= e($chk['project_district']) ?></span></div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="num money-main money-red"><?= format_money($chk['amount']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="4" class="num" style="text-transform: uppercase;">Total Funded Cheques (Outflow):</td>
                                <td class="num money-red"><?= format_money($totalFundedChecks) ?></td>
                            </tr>
                        </tfoot>
                    </table>
                <?php endif; ?>

                <!-- Section 3: Outflow Approved Cash Expenses -->
                <div class="section-bar">
                    <span class="section-bar-title">3. Outflow: Approved Cash Expenses (<?= count($disbCash) ?>)</span>
                    <span class="section-bar-total money-red">Subtotal: <?= format_money($totalApprovedCash) ?></span>
                </div>
                <?php if (empty($disbCash)): ?>
                    <div class="empty-note">No approved cash expenses recorded for this period.</div>
                <?php else: ?>
                    <table class="stmt-table">
                        <colgroup>
                            <col style="width: 15%;">
                            <col style="width: 17%;">
                            <col style="width: 22%;">
                            <col style="width: 30%;">
                            <col style="width: 16%;">
                        </colgroup>
                        <thead>
                            <tr>
                                <th>Date &amp; Voucher</th>
                                <th>Requester</th>
                                <th>Project &amp; District</th>
                                <th>Purpose</th>
                                <th class="num">Amount</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($disbCash as $cash): ?>
                                <tr>
                                    <td>
                                        <div class="mono-code"><?= e($cash['voucher_no']) ?></div>
                                        <div class="secondary-txt"><?= format_date($cash['request_date']) ?></div>
                                    </td>
                                    <td class="primary-txt" style="font-size: 7.8pt;"><?= e($cash['requested_by']) ?></td>
                                    <td>
                                        <div class="primary-txt" style="font-size: 7.8pt;"><?= e($cash['department_or_project']) ?></div>
                                        <?php if (!empty($cash['project_district'])): ?>
                                            <div class="secondary-txt"><span class="pill pill-muted"><?= e($cash['project_district']) ?></span></div>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= e($cash['purpose']) ?></td>
                                    <td class="num money-main money-red"><?= format_money($cash['amount']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                        <tfoot>
                            <tr>
                                <td colspan="4" class="num" style="text-transform: uppercase;">Total Cash Expenses (Outflow):</td>
                                <td class="num money-red"><?= format_money($totalApprovedCash) ?></td>
                            </tr>
                        </tfoot>
                    </table>
                <?php endif; ?>

                <!-- Executive Cash Flow Reconciliation -->
                <div class="recon-box">
                    <div class="recon-title">Cash Balance Reconciliation Summary</div>
                    <div class="recon-row">
                        <span>Total Collections (Inflow)</span>
                        <span class="num money-green" style="font-weight: 700;">+ <?= format_money($totalInflow) ?></span>
                    </div>
                    <div class="recon-row">
                        <span>Less: Total Funded Cheques (Outflow)</span>
                        <span class="num money-red" style="font-weight: 700;">&minus; <?= format_money($totalFundedChecks) ?></span>
                    </div>
                    <div class="recon-row">
                        <span>Less: Total Approved Cash Expenses (Outflow)</span>
                        <span class="num money-red" style="font-weight: 700;">&minus; <?= format_money($totalApprovedCash) ?></span>
                    </div>
                    <div class="recon-row recon-final">
                        <span>NET REMAINING CASH BALANCE</span>
                        <span class="num <?= $netCashBalance >= 0 ? 'money-green' : 'money-red' ?>"><?= format_money($netCashBalance) ?></span>
                    </div>
                </div>
            <?php endif; ?>

            <!-- Official 3-Signatory Block -->
            <section class="signatories">
                <div class="sig-box">
                    <div class="sig-gap"></div>
                    <div class="sig-name"><?= e($preparedByName) ?></div>
                    <div class="sig-rule">Prepared By</div>
                    <div class="sig-role">Finance Officer / Accounting</div>
                </div>
                <div class="sig-box">
                    <div class="sig-gap"></div>
                    <div class="sig-name">&nbsp;</div>
                    <div class="sig-rule">Checked By</div>
                    <div class="sig-role">Internal Audit</div>
                </div>
                <div class="sig-box">
                    <div class="sig-gap"></div>
                    <div class="sig-name"><?= e($defaultApprover) ?></div>
                    <div class="sig-rule">Approved By</div>
                    <div class="sig-role">General Manager</div>
                </div>
            </section>

            <footer class="doc-footer-note">
                <span><?= e($companyName) ?> &bull; Official Financial Management &amp; Disbursement Statement</span>
                <span>Printed on <?= date('M d, Y h:i A') ?></span>
            </footer>

        </div>
    </div>

    <script>
        function setOrientation(mode) {
            const isLand = (mode === 'landscape');
            document.body.classList.toggle('mode-landscape', isLand);
            document.body.classList.toggle('mode-portrait', !isLand);

            const btnP = document.getElementById('btnPortrait');
            const btnL = document.getElementById('btnLandscape');
            if (btnP) btnP.classList.toggle('active', !isLand);
            if (btnL) btnL.classList.toggle('active', isLand);

            const styleEl = document.getElementById('pageOrientationStyle');
            if (styleEl) {
                styleEl.textContent = `@page { size: letter ${isLand ? 'landscape' : 'portrait'}; margin: 0.45in 0.45in 0.5in 0.45in; }`;
            }

            try {
                const url = new URL(window.location.href);
                url.searchParams.set('orientation', isLand ? 'landscape' : 'portrait');
                window.history.replaceState({}, '', url.toString());
            } catch (e) {}
        }
    </script>
</body>
</html>

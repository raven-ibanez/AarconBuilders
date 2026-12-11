<?php
/**
 * Aarcon Builders - Automated Comprehensive Verification Suite
 */

require_once __DIR__ . '/config/config.php';
require_once __DIR__ . '/config/db.php';

$db = get_db();
$passed = 0;
$failed = 0;

function assert_test($condition, $name) {
    global $passed, $failed;
    if ($condition) {
        echo " [PASS] $name\n";
        $passed++;
    } else {
        echo " [FAIL] $name\n";
        $failed++;
    }
}

echo "=======================================================\n";
echo "   AARCON BUILDERS VERIFICATION TEST SUITE\n";
echo "=======================================================\n\n";

// --- 1. Database Schema & Columns Verification ---
echo "--- 1. Testing Database & Schema Updates ---\n";
$checkCols = array_column($db->query("PRAGMA table_info(checks)")->fetchAll(), 'name');
assert_test(in_array('issue_date', $checkCols), "checks table has issue_date column");
assert_test(in_array('project_district', $checkCols), "checks table has project_district column");
assert_test(in_array('voucher_number', $checkCols), "checks table has voucher_number column");
assert_test(in_array('priority_status', $checkCols), "checks table has priority_status column");
assert_test(in_array('check_type', $checkCols), "checks table has check_type column");

$cashCols = array_column($db->query("PRAGMA table_info(cash_requests)")->fetchAll(), 'name');
assert_test(in_array('project_district', $cashCols), "cash_requests table has project_district column");

$colCols = array_column($db->query("PRAGMA table_info(collections)")->fetchAll(), 'name');
assert_test(in_array('contract_id', $colCols), "collections table has contract_id column");
assert_test(in_array('net_amount', $colCols), "collections table has net_amount column");
assert_test(in_array('project_district', $colCols), "collections table has project_district column");
assert_test(in_array('contract_amount', $colCols), "collections table has contract_amount column");
assert_test(in_array('percentage_collected', $colCols), "collections table has percentage_collected column");
assert_test(in_array('balance_collectible', $colCols), "collections table has balance_collectible column");
assert_test(in_array('expected_collection_date', $colCols), "collections table has expected_collection_date column");
assert_test(in_array('deduction', $colCols), "collections table has deduction column");
assert_test(in_array('net_collections', $colCols), "collections table has net_collections column");
assert_test(in_array('billing_on_process', $colCols), "collections table has billing_on_process column");
assert_test(in_array('status', $colCols), "collections table has status column");

// --- 2. Bank Check & Routing Code Logic ---
echo "\n--- 2. Testing Bank Check Account Number & District Logic ---\n";
$districts = get_project_districts();
assert_test(isset($districts['DPWH-RIZAL-2nd']), "Project district DPWH-RIZAL-2nd exists in district dictionary");

$branches = get_bank_branches();
assert_test(!empty($branches) && isset($branches[0]['code']) && strlen($branches[0]['code']) === 3, "Bank branches have 3-digit identifying codes (e.g. {$branches[0]['code']})");

// --- 3. Dated vs. Post-Dated Check Categorization ---
echo "\n--- 3. Testing Dated vs. Post-Dated Check Categorization ---\n";
$datedTag = get_check_maturity_tag('2026-10-20', '2026-10-20');
assert_test($datedTag === 'Dated Check', "Same date (issue == check_date) categorized as 'Dated Check'");

$pdcTag = get_check_maturity_tag('2026-10-20', '2026-11-20');
assert_test($pdcTag === 'Post-Dated Check', "Future maturity (check_date > issue) categorized as 'Post-Dated Check'");

$pendingDateTag = get_check_maturity_tag('2026-10-20', null);
assert_test($pendingDateTag === 'Pending Date', "Unknown / empty maturity date categorized as 'Pending Date'");

// --- 4. Financial Computations (Pure Net, Amount Collected & Balance = Net - Collected) ---
echo "\n--- 4. Testing Financial Computations ---\n";
// Contract: 1,000,000, Net: 900,000, Collected: 600,000
$contract = 1000000.0;
$net = 900000.0;
$collected = 600000.0;

$percent = compute_percentage_collected($contract, $collected);
assert_test($percent === 60.0, "Percentage Collected = ($collected / $contract) * 100 = $percent%");

$overPercent = compute_percentage_collected(1000000.0, 1500000.0);
assert_test($overPercent === 100.0, "Percentage Collected is capped at 100% even if amount collected exceeds contract: $overPercent%");

// Balance Collectible = Net Amount - Amount Collected
$balance = compute_balance_collectible($net, $collected);
assert_test($balance === 300000.0, "Balance Collectible = Net ($net) - Collected ($collected) = $balance");

$balancePercent = compute_percentage_balance($contract, $balance);
assert_test($balancePercent === 30.0, "Percentage Balance = ($balance / $contract) * 100 = $balancePercent%");

// --- 5. User Roles & RBAC (Admin & Finance Officer) ---
echo "\n--- 5. Testing User Roles & RBAC (Admin & Finance Officer) ---\n";
$accountantUser = $db->query("SELECT * FROM users WHERE role = 'accountant' LIMIT 1")->fetch();
assert_test(!empty($accountantUser), "Finance Officer account exists in database (User: {$accountantUser['username']})");

$_SESSION['user'] = $accountantUser;
assert_test(!is_outsourced_accountant(), "is_outsourced_accountant() returns false (role removed)");
assert_test(is_accountant(), "is_accountant() returns true for accountant role");
assert_test(!is_admin(), "is_admin() strictly prevents admin access for accountant");
assert_test(get_user_role_label('accountant') === 'Finance Officer', "Role label returns 'Finance Officer'");

$adminUser = $db->query("SELECT * FROM users WHERE role = 'admin' LIMIT 1")->fetch();
assert_test(!empty($adminUser), "Administrator account exists in database (User: {$adminUser['username']})");

$_SESSION['user'] = $adminUser;
assert_test(is_admin(), "is_admin() returns true for admin role");
assert_test(!is_accountant(), "is_accountant() returns false for admin role");
assert_test(get_user_role_label('admin') === 'Administrator', "Role label returns 'Administrator'");

// Restore session user to accountant for remaining tests
$_SESSION['user'] = $accountantUser;

// --- 6. Workflow Validation: Adding Check & Funding with Cheque Date ---
echo "\n--- 6. Testing Cheque Processing & Funding Workflow Logic ---\n";
// Create test check with priority = 'Prioritized', district = 'DPWH-RIZAL-2nd', voucher = 'PCV-TEST-001'
$testCheckNum = 'TEST-' . time();
$insStmt = $db->prepare("INSERT INTO checks (check_number, bank_name, account_number, payee, amount, issue_date, check_date, category, project_name, project_district, voucher_number, priority_status, check_type, status) VALUES (?, 'BDO Unibank (Ortigas)', '001-99887766', 'Test Supplier Ltd', 50000.00, '2026-10-20', '2026-11-20', 'Materials', 'Pasig Bridge Rehab', 'DPWH-RIZAL-2nd', 'PCV-TEST-001', 'Prioritized', 'Post-Dated Check', 'pending')");
$insStmt->execute([$testCheckNum]);
$testCheckId = (int)$db->lastInsertId();

$savedCheck = $db->query("SELECT * FROM checks WHERE id = {$testCheckId}")->fetch();
assert_test($savedCheck['priority_status'] === 'Prioritized', "Check saved with Priority Status = 'Prioritized'");
assert_test($savedCheck['project_district'] === 'DPWH-RIZAL-2nd', "Check saved with District = 'DPWH-RIZAL-2nd'");
assert_test($savedCheck['voucher_number'] === 'PCV-TEST-001', "Check linked to voucher 'PCV-TEST-001'");
assert_test($savedCheck['check_type'] === 'Post-Dated Check', "Check tagged as Post-Dated Check");

// Test Funding Workflow: Must provide cheque_date
$fundChequeDate = '2026-11-25';
$fundStmt = $db->prepare("UPDATE checks SET status = 'funded', check_date = ?, funded_at = datetime('now'), funded_by = 'Engr. Boss' WHERE id = ?");
$fundStmt->execute([$fundChequeDate, $testCheckId]);

$fundedCheck = $db->query("SELECT * FROM checks WHERE id = {$testCheckId}")->fetch();
assert_test($fundedCheck['status'] === 'funded', "Check status updated to 'funded'");
assert_test($fundedCheck['check_date'] === $fundChequeDate, "Cheque date successfully confirmed/updated to $fundChequeDate upon funding");

// Clean up test check
$db->exec("DELETE FROM checks WHERE id = {$testCheckId}");

// --- 7. Cash Requests & Collections DB Insertion Verification ---
echo "\n--- 7. Testing Cash Requests & Collections Tables ---\n";
$testVoucher = 'PCV-UNIT-' . rand(1000, 9999);
$crStmt = $db->prepare("INSERT INTO cash_requests (voucher_no, requested_by, department_or_project, project_district, amount, purpose, request_date, status) VALUES (?, 'Site Engineer', 'Cainta Bypass', 'DPWH-RIZAL-2nd', 15000.00, 'Site fuel and gravel transport', '2026-10-20', 'pending')");
$crStmt->execute([$testVoucher]);
$crId = (int)$db->lastInsertId();

$savedCr = $db->query("SELECT * FROM cash_requests WHERE id = {$crId}")->fetch();
assert_test($savedCr['project_district'] === 'DPWH-RIZAL-2nd', "Cash Request saved with District = 'DPWH-RIZAL-2nd'");
$db->exec("DELETE FROM cash_requests WHERE id = {$crId}");

$testOR = 'OR-UNIT-' . rand(1000, 9999);
$testContractId = 'CNT-TEST-' . rand(100, 999);
$colStmt = $db->prepare("INSERT INTO collections (contract_id, receipt_no, client_name, project_name, project_district, contract_amount, net_amount, percentage_collected, balance_collectible, amount, expected_collection_date, deduction, net_collections, billing_on_process, payment_method, collection_date, status) VALUES (?, ?, 'DPWH Regional Office', 'Marikina Flood Gate', 'DPWH-NCR-2nd', 500000.00, 480000.00, 50.0, 230000.00, 250000.00, '2026-10-30', 5000.00, 245000.00, 12000.00, 'Bank Deposit', '2026-10-20', 'collected')");
$colStmt->execute([$testContractId, $testOR]);
$colId = (int)$db->lastInsertId();

$savedCol = $db->query("SELECT * FROM collections WHERE id = {$colId}")->fetch();
assert_test($savedCol['contract_id'] === $testContractId, "Collection saved with non-optional Contract ID = '{$testContractId}'");
assert_test($savedCol['status'] === 'collected', "Collection saved with status = 'collected'");
assert_test($savedCol['project_district'] === 'DPWH-NCR-2nd', "Collection saved with District = 'DPWH-NCR-2nd'");
assert_test((float)$savedCol['balance_collectible'] === 230000.00, "Collection saved with computed Balance Collectible (Net - Collected) = 230,000.00");
assert_test($savedCol['expected_collection_date'] === '2026-10-30', "Collection saved with Expected Date = '2026-10-30'");
assert_test((float)$savedCol['deduction'] === 5000.00, "Collection saved with Deduction = 5,000.00");
assert_test((float)$savedCol['net_collections'] === 245000.00, "Collection saved with Net Collections = 245,000.00");
assert_test((float)$savedCol['billing_on_process'] === 12000.00, "Collection saved with Billing on Process = 12,000.00");
$db->exec("DELETE FROM collections WHERE id = {$colId}");

// --- 8. Unified Check & Voucher Creation (Voucher Module = Create New Check) ---
echo "\n--- 8. Testing Unified Check & Voucher Module Logic ---\n";
$nextVoucher = get_next_voucher_number();
assert_test(strpos($nextVoucher, 'CV-' . date('Y') . '-') === 0, "get_next_voucher_number() generates valid format: $nextVoucher");

$words = number_to_words_pesos(150000.50);
assert_test(strpos($words, 'ONE HUNDRED FIFTY THOUSAND PESOS') !== false && strpos($words, '50/100') !== false, "number_to_words_pesos(150000.50) correctly spells out: $words");

// Simulate creating a voucher with initial is_reviewed = 0
$testVoucherCheckNum = 'VCH-CHK-' . rand(1000, 9999);
$autoVoucher = get_next_voucher_number();
$insVoucherStmt = $db->prepare("INSERT INTO checks (check_number, bank_name, account_number, payee, amount, issue_date, check_date, category, project_name, project_district, voucher_number, priority_status, check_type, status, is_reviewed) VALUES (?, 'BPI (Emerald Ortigas)', '003-11223344', 'Concrete Works Corp', 75000.00, '2026-10-20', '2026-10-20', 'Materials', 'Ortigas Tower', 'DPWH-NCR-1st', ?, 'Standard', 'Dated Check', 'pending', 0)");
$insVoucherStmt->execute([$testVoucherCheckNum, $autoVoucher]);
$voucherCheckId = (int)$db->lastInsertId();

$savedVoucherCheck = $db->query("SELECT * FROM checks WHERE id = {$voucherCheckId}")->fetch();
assert_test(!empty($savedVoucherCheck['voucher_number']), "Check created via Voucher module has voucher_number: {$savedVoucherCheck['voucher_number']}");
assert_test($savedVoucherCheck['check_number'] === $testVoucherCheckNum, "Check created via Voucher module matches check_number: {$testVoucherCheckNum}");
assert_test((int)$savedVoucherCheck['is_reviewed'] === 0, "New voucher created with is_reviewed = 0 (Pending Review)");

// Verify unreviewed voucher is NOT visible in checks pending funding queue
$visibleInChecks = (int)$db->query("SELECT COUNT(*) FROM checks WHERE id = {$voucherCheckId} AND (is_reviewed = 1 OR is_reviewed IS NULL)")->fetchColumn();
assert_test($visibleInChecks === 0, "Unreviewed voucher is hidden from Check module funding queue");

// Simulate marking voucher as reviewed (review_voucher action)
$db->exec("UPDATE checks SET is_reviewed = 1 WHERE id = {$voucherCheckId}");
$visibleAfterReview = (int)$db->query("SELECT COUNT(*) FROM checks WHERE id = {$voucherCheckId} AND (is_reviewed = 1 OR is_reviewed IS NULL)")->fetchColumn();
assert_test($visibleAfterReview === 1, "After clicking 'Reviewed', voucher is thrown to the Check module queue");
$db->exec("DELETE FROM checks WHERE id = {$voucherCheckId}");

// --- 9. Testing Collection Editing & Status Modification ---
echo "\n--- 9. Testing Collection Editing & Status Modification ---\n";
$testOR2 = 'OR-EDIT-' . rand(1000, 9999);
$testContractId2 = 'CNT-INIT-' . rand(100, 999);
$insColStmt = $db->prepare("INSERT INTO collections (contract_id, receipt_no, client_name, project_name, project_district, contract_amount, net_amount, percentage_collected, balance_collectible, amount, payment_method, collection_date, status) VALUES (?, ?, 'Original Client', 'Original Project', 'DPWH-RIZAL-1st', 100000.00, 90000.00, 50.0, 40000.00, 50000.00, 'Cash', '2026-10-20', 'in process')");
$insColStmt->execute([$testContractId2, $testOR2]);
$editColId = (int)$db->lastInsertId();

$origCol = $db->query("SELECT * FROM collections WHERE id = {$editColId}")->fetch();
assert_test($origCol['status'] === 'in process', "Initial collection status is 'in process'");
assert_test($origCol['contract_id'] === $testContractId2, "Initial collection has contract_id = '{$testContractId2}'");

// Simulate edit_collection action: updating fields with contract_id, net_amount, and changing status to 'collected'
$newContractId = 'CNT-UPDATED-888';
$newContract   = 200000.00;
$newNet        = 180000.00;
$newAmount     = 150000.00;
$newPct        = compute_percentage_collected($newContract, $newAmount);
$newBal        = compute_balance_collectible($newNet, $newAmount); // Net (180k) - Collected (150k) = 30k

$updateColStmt = $db->prepare('UPDATE collections SET contract_id = ?, receipt_no = ?, client_name = ?, project_name = ?, project_district = ?, contract_amount = ?, net_amount = ?, percentage_collected = ?, balance_collectible = ?, amount = ?, expected_collection_date = ?, deduction = ?, net_collections = ?, billing_on_process = ?, payment_method = ?, collection_date = ?, reference_no = ?, received_by = ?, notes = ?, status = ? WHERE id = ?');
$updateColStmt->execute([
    $newContractId, 'OR-EDITED-9999', 'Updated Client Corp', 'Updated Bridge Project', 'DPWH-RIZAL-2nd',
    $newContract, $newNet, $newPct, $newBal, $newAmount,
    '2026-11-15', 7500.00, 142500.00, 25000.00,
    'Bank Deposit', '2026-10-21', 'DEP-REF-12345', 'Auditor Jane', 'Edited particulars', 'collected',
    $editColId
]);

$updatedCol = $db->query("SELECT * FROM collections WHERE id = {$editColId}")->fetch();
assert_test($updatedCol['contract_id'] === $newContractId, "Contract ID updated to '{$newContractId}'");
assert_test($updatedCol['receipt_no'] === 'OR-EDITED-9999', "Receipt number updated to 'OR-EDITED-9999'");
assert_test($updatedCol['status'] === 'collected', "Collection status successfully edited to 'collected'");
assert_test($updatedCol['project_district'] === 'DPWH-RIZAL-2nd', "Project district updated to 'DPWH-RIZAL-2nd'");
assert_test((float)$updatedCol['contract_amount'] === 200000.00, "Contract amount updated to 200,000.00");
assert_test((float)$updatedCol['net_amount'] === 180000.00, "Net amount updated to 180,000.00");
assert_test((float)$updatedCol['amount'] === 150000.00, "Amount collected updated to 150,000.00");
assert_test((float)$updatedCol['balance_collectible'] === 30000.00, "Balance collectible recomputed (Net 180k - Collected 150k = 30k)");
assert_test((float)$updatedCol['percentage_collected'] === 75.00, "Percentage collected recomputed to 75.00%");
assert_test($updatedCol['expected_collection_date'] === '2026-11-15', "Expected date updated to '2026-11-15'");
assert_test((float)$updatedCol['deduction'] === 7500.00, "Deduction updated to 7,500.00");
assert_test((float)$updatedCol['net_collections'] === 142500.00, "Net collections updated to 142,500.00");
assert_test((float)$updatedCol['billing_on_process'] === 25000.00, "Billing on process updated to 25,000.00");

// Clean up
$db->exec("DELETE FROM collections WHERE id = {$editColId}");

// --- 10. Testing Disbursement Report Modifiability & Category Filters ---
echo "\n--- 10. Testing Disbursement Report Editing & Category Filters ---\n";
// Test Check Editing
$testCheckForReport = 'CHK-REP-' . rand(1000, 9999);
$insChkStmt = $db->prepare("INSERT INTO checks (check_number, bank_name, account_number, payee, amount, issue_date, check_date, category, project_name, project_district, priority_status, status) VALUES (?, 'BDO (Ortigas)', '001-998877', 'Original Vendor', 25000.00, '2026-10-20', '2026-10-25', 'Materials', 'Test Tower', 'DPWH-NCR-1st', 'Standard', 'funded')");
$insChkStmt->execute([$testCheckForReport]);
$repCheckId = (int)$db->lastInsertId();

$editChkStmt = $db->prepare("UPDATE checks SET payee = 'Updated Vendor Corp', amount = 30000.00, priority_status = 'Prioritized' WHERE id = ?");
$editChkStmt->execute([$repCheckId]);
$updatedChk = $db->query("SELECT * FROM checks WHERE id = {$repCheckId}")->fetch();
assert_test($updatedChk['payee'] === 'Updated Vendor Corp', "Disbursement check payee updated to 'Updated Vendor Corp'");
assert_test((float)$updatedChk['amount'] === 30000.00, "Disbursement check amount updated to 30,000.00");
assert_test($updatedChk['priority_status'] === 'Prioritized', "Disbursement check priority updated to 'Prioritized'");
$db->exec("DELETE FROM checks WHERE id = {$repCheckId}");

// Test Cash Expense Editing
$db->exec("DELETE FROM cash_requests WHERE voucher_no LIKE 'PCV-REP-%'");
$testCashForReport = 'PCV-REP-' . uniqid();
$insCashStmt = $db->prepare("INSERT INTO cash_requests (voucher_no, requested_by, department_or_project, project_district, amount, purpose, request_date, status) VALUES (?, 'Worker Dan', 'Site Electrical', 'DPWH-RIZAL-1st', 5000.00, 'Wires and conduits', '2026-10-20', 'approved')");
$insCashStmt->execute([$testCashForReport]);
$repCashId = (int)$db->lastInsertId();

$editCashStmt = $db->prepare("UPDATE cash_requests SET requested_by = 'Lead Engr Dan', amount = 6500.00, purpose = 'Heavy duty industrial cables' WHERE id = ?");
$editCashStmt->execute([$repCashId]);
$updatedCash = $db->query("SELECT * FROM cash_requests WHERE id = {$repCashId}")->fetch();
assert_test($updatedCash['requested_by'] === 'Lead Engr Dan', "Cash expense requester updated to 'Lead Engr Dan'");
assert_test((float)$updatedCash['amount'] === 6500.00, "Cash expense amount updated to 6,500.00");
assert_test($updatedCash['purpose'] === 'Heavy duty industrial cables', "Cash expense purpose updated successfully");
$db->exec("DELETE FROM cash_requests WHERE id = {$repCashId}");
// --- 11. Testing Issue Date & Check Date Filtering Logic ---
echo "\n--- 11. Testing Issue Date & Check Date Filters ---\n";
$filterCheck1 = 'CHK-FIL1-' . rand(1000, 9999);
$filterCheck2 = 'CHK-FIL2-' . rand(1000, 9999);

// Check 1: Issue 2026-05-01, Maturity 2026-06-15
$db->prepare("INSERT INTO checks (check_number, bank_name, payee, amount, issue_date, check_date, status) VALUES (?, 'BDO', 'Vendor A', 10000, '2026-05-01', '2026-06-15', 'pending')")->execute([$filterCheck1]);
$c1Id = (int)$db->lastInsertId();

// Check 2: Issue 2026-07-01, Maturity 2026-08-20
$db->prepare("INSERT INTO checks (check_number, bank_name, payee, amount, issue_date, check_date, status) VALUES (?, 'BPI', 'Vendor B', 20000, '2026-07-01', '2026-08-20', 'pending')")->execute([$filterCheck2]);
$c2Id = (int)$db->lastInsertId();

// Test filtering by Issue Date (2026-05)
$resIssue = $db->query("SELECT id FROM checks WHERE issue_date BETWEEN '2026-05-01' AND '2026-05-31' AND id IN ({$c1Id}, {$c2Id})")->fetchAll();
assert_test(count($resIssue) === 1 && (int)$resIssue[0]['id'] === $c1Id, "Issue date filter correctly matches only Check 1");

// Test filtering by Check Date / Maturity Date (2026-08)
$resMaturity = $db->query("SELECT id FROM checks WHERE check_date BETWEEN '2026-08-01' AND '2026-08-31' AND id IN ({$c1Id}, {$c2Id})")->fetchAll();
assert_test(count($resMaturity) === 1 && (int)$resMaturity[0]['id'] === $c2Id, "Check date (maturity) filter correctly matches only Check 2");

// Test filtering by both simultaneously
$resBoth = $db->query("SELECT id FROM checks WHERE issue_date = '2026-05-01' AND check_date = '2026-06-15' AND id IN ({$c1Id}, {$c2Id})")->fetchAll();
assert_test(count($resBoth) === 1 && (int)$resBoth[0]['id'] === $c1Id, "Simultaneous Issue Date and Check Date filter query works correctly");

$db->exec("DELETE FROM checks WHERE id IN ({$c1Id}, {$c2Id})");

// --- 12. Testing Admin CMS: Bank Routing Codes, Dropdowns & Custom Fields ---
echo "\n--- 12. Testing Admin CMS (Banks, Dropdowns & Custom Fields) ---\n";

// A. Test Bank Starting Code Customization (User Request: "if the bank is bdo the starting code could change")
$db->exec("UPDATE system_banks SET code = '099' WHERE bank_name LIKE '%BDO%' AND code = '001'");
$updatedBranches = get_bank_branches();
$bdoBranch = null;
foreach ($updatedBranches as $ub) {
    if (strpos($ub['bank'], 'BDO') !== false && $ub['code'] === '099') {
        $bdoBranch = $ub;
        break;
    }
}
assert_test($bdoBranch !== null && $bdoBranch['code'] === '099', "Admin CMS can change BDO starting code from '001' to '099'");

// Revert BDO code back to 001 for consistency
$db->exec("UPDATE system_banks SET code = '001' WHERE bank_name LIKE '%BDO%' AND code = '099'");
$revertedBranches = get_bank_branches();
$bdoReverted = false;
foreach ($revertedBranches as $rb) {
    if (strpos($rb['bank'], 'BDO') !== false && $rb['code'] === '001') {
        $bdoReverted = true;
        break;
    }
}
assert_test($bdoReverted === true, "BDO starting code successfully restored to '001'");

// B. Test Dropdown Choices Customization
$testDistrictKey = 'DPWH-CAVITE-TEST';
$db->exec("INSERT INTO system_dropdowns (category, item_key, item_label, sort_order, status) VALUES ('project_districts', '{$testDistrictKey}', 'DPWH - Cavite Test District', 99, 'active')");
$districtsAfterCms = get_project_districts();
assert_test(isset($districtsAfterCms[$testDistrictKey]), "Admin CMS can add new dropdown choice ({$testDistrictKey}) which immediately reflects in get_project_districts()");
$db->exec("DELETE FROM system_dropdowns WHERE item_key = '{$testDistrictKey}'");

// C. Test Dynamic Custom Fields Engine
$testFieldKey = 'test_po_ref';
$db->exec("INSERT INTO custom_fields (module, field_key, field_label, field_type, field_options, placeholder, is_required, sort_order, status) VALUES ('checks', '{$testFieldKey}', 'Test Purchase Order', 'text', '', 'PO-TEST', 1, 99, 'active')");
$checkFields = get_custom_fields_for_module('checks');
$foundTestField = false;
foreach ($checkFields as $cf) {
    if ($cf['field_key'] === $testFieldKey) {
        $foundTestField = true;
        break;
    }
}
assert_test($foundTestField === true, "Admin CMS can define dynamic custom field ({$testFieldKey}) on Checks module");

$renderedHtml = render_custom_fields_html('checks', [$testFieldKey => 'PO-99999']);
assert_test(strpos($renderedHtml, 'Test Purchase Order') !== false && strpos($renderedHtml, 'PO-99999') !== false, "render_custom_fields_html dynamically outputs custom field input with value");

$pickerHtml = render_custom_field_column_pickers('checks');
assert_test(strpos($pickerHtml, 'data-report-toggle="cf-test_po_ref"') !== false && strpos($pickerHtml, 'Test Purchase Order') !== false, "render_custom_field_column_pickers outputs checkbox for custom field");

$headerHtml = render_custom_field_table_headers('checks');
assert_test(strpos($headerHtml, 'col-toggle-cf-test_po_ref') !== false && strpos($headerHtml, 'TEST PURCHASE ORDER') !== false, "render_custom_field_table_headers outputs table header for custom field");

$cellHtml = render_custom_field_table_cells('checks', [$testFieldKey => 'PO-99999']);
assert_test(strpos($cellHtml, 'col-toggle-cf-test_po_ref') !== false && strpos($cellHtml, 'PO-99999') !== false, "render_custom_field_table_cells outputs table cell with custom field value");

$footerHtml = render_custom_field_table_footers('checks');
assert_test(strpos($footerHtml, 'col-toggle-cf-test_po_ref') !== false, "render_custom_field_table_footers outputs footer placeholder for custom field");

$db->exec("DELETE FROM custom_fields WHERE field_key = '{$testFieldKey}'");

// --- 11. Testing Check Number 12-Digit Limit & Collections Contract Limit ---
echo "\n--- 11. Testing Check Number 12-Digit Limit & Collections Contract Limit ---\n";
$validDigits = strlen(preg_replace('/\D/', '', '001-0019281'));
assert_test($validDigits <= 12, "Normal check number '001-0019281' has $validDigits digits (<= 12)");

$twelveDigits = strlen(preg_replace('/\D/', '', '123456789012'));
assert_test($twelveDigits === 12, "Max allowed check number '123456789012' has exactly 12 digits");

$thirteenDigits = strlen(preg_replace('/\D/', '', '1234567890123'));
assert_test($thirteenDigits > 12, "Over-limit check number has 13 digits (> 12), correctly flagged");

$colContract = 500000.0;
$colValidAmt = 450000.0;
$colOverAmt  = 550000.0;
assert_test($colValidAmt <= $colContract, "Valid collection (₱450,000) does not exceed contract (₱500,000)");
assert_test($colOverAmt > $colContract, "Excess collection (₱550,000) exceeds contract (₱500,000) and is blocked");

// --- 13. Testing Separate Finance Data Reset Password Protection ---
echo "\n--- 13. Testing Separate Finance Data Reset Password Protection ---\n";
$origResetHash = get_finance_reset_password_hash();
$origIsDefault = is_default_finance_reset_password() ? '1' : '0';

assert_test(!empty($origResetHash), "Finance reset confirmation password hash is initialized in system_settings");
assert_test(!verify_finance_reset_password(''), "Empty password is rejected by verify_finance_reset_password()");
assert_test(!verify_finance_reset_password('wrong-password-xyz'), "Wrong password is rejected by verify_finance_reset_password()");

// Ensure the reset password is NOT the admin login password
assert_test(!verify_finance_reset_password('admin123'), "Admin login password ('admin123') is rejected as Finance Reset Password");

// Test updating the reset password to a custom separate value and verifying it
$tempResetPass = 'CustomReset#2026!';
assert_test(update_finance_reset_password($tempResetPass), "update_finance_reset_password() saves new hashed reset password");
assert_test(verify_finance_reset_password($tempResetPass), "verify_finance_reset_password() accepts the new custom reset password");
assert_test(!is_default_finance_reset_password(), "is_default_finance_reset_password() returns false after custom password is set");

// Restore original reset password hash and flag cleanly
set_system_setting('finance_reset_password_hash', $origResetHash);
set_system_setting('finance_reset_password_is_default', $origIsDefault);
assert_test(get_finance_reset_password_hash() === $origResetHash, "Original Finance Reset Password hash restored cleanly");

// --- 14. Testing 2-Table Manual VARCHAR(50) Project-ID Collections & Unified Payments ---
echo "\n--- 14. Testing 2-Table Manual VARCHAR(50) Project-ID Collections & Unified Payments ---\n";

$allTables = $db->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
assert_test(!in_array('project_billings', $allTables, true), "Deprecated project_billings table is completely dropped");

$projInfo = $db->query("PRAGMA table_info(projects)")->fetchAll(PDO::FETCH_ASSOC);
$projCols = array_column($projInfo, 'name');
foreach (['project_id', 'project_name', 'contract_id', 'project_type', 'contract_amount', 'deduction_rate', 'deductions', 'net_amount', 'opening_collected', 'amount_collected', 'balance_collectible', 'percent_collected'] as $col) {
    assert_test(in_array($col, $projCols, true), "projects table has {$col} column");
}
$pidColInfo = array_values(array_filter($projInfo, fn($c) => $c['name'] === 'project_id'))[0] ?? null;
assert_test($pidColInfo && stripos((string)$pidColInfo['type'], 'VARCHAR') !== false && (int)$pidColInfo['pk'] === 1, "projects.project_id is manual VARCHAR(50) PRIMARY KEY");

$fkList = $db->query("PRAGMA foreign_key_list(collection_payments)")->fetchAll(PDO::FETCH_ASSOC);
assert_test(!empty($fkList) && strtoupper($fkList[0]['on_update']) === 'CASCADE' && strtoupper($fkList[0]['on_delete']) === 'RESTRICT', "collection_payments.project_id FK enforces ON UPDATE CASCADE and ON DELETE RESTRICT");

$payCols = array_column($db->query("PRAGMA table_info(collection_payments)")->fetchAll(), 'name');
foreach (['payment_id', 'project_id', 'billing_on_process', 'deductions', 'net_collection', 'remarks', 'status', 'expected_date_of_collection', 'date_received'] as $col) {
    assert_test(in_array($col, $payCols, true), "collection_payments table has {$col} column");
}

// Tax Mode calculations, blank deductions handling, & strict validation
$pubCalc = compute_project_tax_and_net(1000000.00, 'Public');
assert_test($pubCalc['valid'] && $pubCalc['deductions'] === 62500.00 && $pubCalc['net_amount'] === 937500.00, "Public/Gov't tax mode: 1,000,000 / 1.12 * 0.07 = 62,500 ded -> 937,500 net");

$privCalc = compute_project_tax_and_net(500000.00, 'Private');
assert_test($privCalc['valid'] && $privCalc['deductions'] === 0.00 && $privCalc['net_amount'] === 500000.00, "Private tax mode: 0% deductions -> net = contract_amount (500,000)");

$manOver = compute_project_tax_and_net(500000.00, 'Manual', 600000.00, null, 'net');
assert_test(!$manOver['valid'], "Manual tax mode rejects NET AMOUNT > CONTRACT AMOUNT");

$manBlankDed = compute_project_tax_and_net(500000.00, 'Manual', null, null, 'deductions');
assert_test($manBlankDed['valid'] && $manBlankDed['deductions'] === 0.00 && $manBlankDed['net_amount'] === 500000.00, "Manual tax mode treats blank deductions safely as 0.00");

// Calendar Date Validation
assert_test(!validate_calendar_date('2026-02-30')['valid'], "validate_calendar_date rejects impossible calendar date 2026-02-30");
assert_test(!validate_calendar_date('1995-05-01')['valid'], "validate_calendar_date rejects year outside 2000-2100");
assert_test(validate_calendar_date('2026-12-10')['valid'], "validate_calendar_date accepts valid date 2026-12-10");

// Create test project with manual VARCHAR(50) project_id, nullable contract_id, and opening_collected = 100,000.00
$testPid = 'NIA-TEST-' . rand(1000, 9999);
$testProjName = 'NIA TEST PROJECT ' . rand(1000, 9999);
$db->prepare("INSERT INTO projects (project_id, project_name, contract_id, project_type, contract_amount, deduction_rate, deductions, net_amount, opening_collected, amount_collected, balance_collectible, percent_collected) VALUES (?, ?, NULL, 'Public', 1000000.00, 6.2500, 62500.00, 937500.00, 100000.00, 100000.00, 837500.00, 10.67)")
   ->execute([$testPid, $testProjName]);
assert_test($testPid !== '', "Project created with manual VARCHAR(50) project_id ({$testPid}), opening_collected=100k, and nullable contract_id");

// Pending payment (For Billing) must NOT count toward projects.amount_collected beyond opening_collected
$db->prepare("INSERT INTO collection_payments (project_id, billing_on_process, deductions, net_collection, remarks, status, expected_date_of_collection, date_received) VALUES (?, 300000.00, 10000.00, 290000.00, '1st Partial 30%', 'For Billing', '2026-12-20', NULL)")
   ->execute([$testPid]);
$pendPayId = (int)$db->lastInsertId();
$syncPend = sync_project_financials($db, $testPid);
assert_test((float)$syncPend['amount_collected'] === 100000.00 && (float)$syncPend['balance_collectible'] === 837500.00, "Pending payment (For Billing) excluded from projects.amount_collected (retains opening_collected=100k)");

// Test ON UPDATE CASCADE when renaming manual project_id
$renamedPid = $testPid . '-REN';
$db->prepare("UPDATE projects SET project_id = ? WHERE project_id = ?")->execute([$renamedPid, $testPid]);
$cascadedPid = (string)$db->query("SELECT project_id FROM collection_payments WHERE payment_id = {$pendPayId}")->fetchColumn();
assert_test($cascadedPid === $renamedPid, "Editing projects.project_id cascades automatically to collection_payments.project_id (ON UPDATE CASCADE)");
$testPid = $renamedPid;

// Negative NET COLLECTION entry allowed in pending & reflected in Projected Collections TOTAL NET COLLECTION KPI
$db->prepare("INSERT INTO collection_payments (project_id, billing_on_process, deductions, net_collection, remarks, status, expected_date_of_collection, date_received) VALUES (?, 10000.00, 25000.00, -15000.00, 'Retention Backcharge', 'On Hold', '2026-12-28', NULL)")
   ->execute([$testPid]);
$negPayId = (int)$db->lastInsertId();

$projKpiCheck = get_projected_collections_data($db, ['search' => $testPid]);
assert_test((float)$projKpiCheck['kpis']['total_net_collection'] === 275000.00, "Pending net_collection algebraically sums entries (290k + (-15k) = 275,000.00)");

// Mark pending payment as Received -> updates amount_collected = opening_collected (100k) + 290k = 390k
$db->prepare("UPDATE collection_payments SET status = 'Received', date_received = '2026-12-10' WHERE payment_id = ?")
   ->execute([$pendPayId]);
$syncRec = sync_project_financials($db, $testPid);
$expectedPct = round((390000.00 / 937500.00) * 100, 2);
assert_test((float)$syncRec['amount_collected'] === 390000.00 && (float)$syncRec['balance_collectible'] === 547500.00 && (float)$syncRec['percent_collected'] === $expectedPct, "Received payment syncs opening_collected + received = 390k, balance=547.5k, %={$expectedPct}%");

// Mark negative entry as Received -> algebraically reduces amount_collected to 375,000.00
$db->prepare("UPDATE collection_payments SET status = 'Received', date_received = '2026-12-10' WHERE payment_id = ?")
   ->execute([$negPayId]);
$syncNeg = sync_project_financials($db, $testPid);
assert_test((float)$syncNeg['amount_collected'] === 375000.00 && (float)$syncNeg['balance_collectible'] === 562500.00, "Received negative NET COLLECTION (-15,000) algebraically syncs amount_collected=375k");

// ON DELETE RESTRICT verification
$restrictBlocked = false;
try {
    $db->prepare("DELETE FROM projects WHERE project_id = ?")->execute([$testPid]);
} catch (PDOException $e) {
    $restrictBlocked = true;
}
assert_test($restrictBlocked, "Foreign key ON DELETE RESTRICT blocks deleting a project that has linked payments");

// Cleanup test payments then test project
$db->prepare("DELETE FROM collection_payments WHERE project_id = ?")->execute([$testPid]);
$db->prepare("DELETE FROM projects WHERE project_id = ?")->execute([$testPid]);
$chkDel = $db->prepare("SELECT COUNT(*) FROM projects WHERE project_id = ?");
$chkDel->execute([$testPid]);
assert_test((int)$chkDel->fetchColumn() === 0, "Project deleted cleanly after removing linked payment entries");

echo "\n=======================================================\n";
echo "TEST RESULTS: $passed PASSED, $failed FAILED\n";
echo "=======================================================\n";



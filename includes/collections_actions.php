<?php
/**
 * Aarcon Builders ERP - Unified 2-Table Project-ID-Centric Collections & Payments Action Handlers
 * Supports manually inputted VARCHAR(50) `project_id` PK with ON UPDATE CASCADE / ON DELETE RESTRICT,
 * blank-safe Deductions handling, and strict HTTP 422 validations.
 */

function handle_collections_v2_action(PDO $db, string $action, string $redirectUrl): bool {
    switch ($action) {

        // ==========================================
        // 1. ADD PROJECT (Manual VARCHAR(50) project_id PK)
        // ==========================================
        case 'add_project':
            $projectId   = trim((string)($_POST['project_id'] ?? ''));
            $projectName = trim((string)($_POST['project_name'] ?? ''));
            $contractId  = trim((string)($_POST['contract_id'] ?? ''));
            $contractId  = ($contractId !== '') ? $contractId : null;
            $projectType = trim((string)($_POST['project_type'] ?? 'Public'));

            if ($projectId === '') {
                respond(false, 'Project ID is required.', [], $redirectUrl, 422);
            }
            if (strlen($projectId) > 50) {
                respond(false, 'Project ID cannot exceed 50 characters.', [], $redirectUrl, 422);
            }
            if ($projectName === '') {
                respond(false, 'Project Name is required.', [], $redirectUrl, 422);
            }
            $contractCheck = validate_money_amount($_POST['contract_amount'] ?? '', 'Contract Amount', true, false, false, 999999999999.99);
            if (!$contractCheck['valid']) {
                respond(false, 'Validation Error: ' . $contractCheck['error'], [], $redirectUrl, 422);
            }

            // Enforce uniqueness (case-insensitive)
            $dupStmt = $db->prepare('SELECT COUNT(*) FROM projects WHERE LOWER(project_id) = LOWER(?)');
            $dupStmt->execute([$projectId]);
            if ((int)$dupStmt->fetchColumn() > 0) {
                respond(false, "Project ID '{$projectId}' already exists. Please enter a unique Project ID.", ['field' => 'project_id'], $redirectUrl, 422);
            }

            $contractAmount = $contractCheck['value'];

            // Blank deductions safely treated as null (-> 0.00 in compute_project_tax_and_net)
            $netCheck = validate_money_amount($_POST['net_amount'] ?? '', 'Net Amount', false, true, false, 999999999999.99);
            if (!$netCheck['valid']) {
                respond(false, 'Validation Error: ' . $netCheck['error'], [], $redirectUrl, 422);
            }
            $dedCheck = validate_money_amount($_POST['deductions'] ?? '', 'Deductions', false, true, false, 999999999999.99);
            if (!$dedCheck['valid']) {
                respond(false, 'Validation Error: ' . $dedCheck['error'], [], $redirectUrl, 422);
            }
            $manualNet        = !$netCheck['is_blank'] ? $netCheck['value'] : null;
            $manualDeductions = !$dedCheck['is_blank'] ? $dedCheck['value'] : null;
            $manualSource     = trim((string)($_POST['manual_source'] ?? 'net'));

            $calc = compute_project_tax_and_net($contractAmount, $projectType, $manualNet, $manualDeductions, $manualSource);
            if (!$calc['valid']) {
                respond(false, 'Validation Error: ' . $calc['error'], [], $redirectUrl, 422);
            }

            // Dynamic CMS custom fields (collections module)
            $customFields = [];
            if (!empty($_POST['custom_fields']) && is_array($_POST['custom_fields'])) {
                foreach ($_POST['custom_fields'] as $k => $v) {
                    $cleanK = preg_replace('/[^a-zA-Z0-9_-]/', '', $k);
                    if ($cleanK !== '') {
                        $customFields[$cleanK] = trim((string)$v);
                    }
                }
            }
            $customFieldsJson = json_encode($customFields, JSON_UNESCAPED_UNICODE);

            $db->beginTransaction();
            try {
                $stmt = $db->prepare(
                    'INSERT INTO projects
                        (project_id, project_name, contract_id, project_type, contract_amount, deduction_rate, deductions, net_amount, amount_collected, balance_collectible, percent_collected, custom_fields)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0.00, ?, 0.00, ?)'
                );
                $stmt->execute([
                    $projectId,
                    $projectName,
                    $contractId,
                    $calc['project_type'],
                    $calc['contract_amount'],
                    $calc['deduction_rate'],
                    $calc['deductions'],
                    $calc['net_amount'],
                    $calc['net_amount'],
                    $customFieldsJson
                ]);

                $synced = sync_project_financials($db, $projectId);

                $log = $db->prepare('INSERT INTO audit_logs (action_type, module, record_id, description) VALUES ("ADD_PROJECT", "PROJECTS", 0, ?)');
                $log->execute([
                    "Created project [{$projectId}] {$projectName}" . ($contractId ? " (Contract: {$contractId})" : '')
                    . " — Mode: {$calc['project_type']}, Contract: " . format_money($calc['contract_amount'])
                    . ", Deductions: " . format_money($calc['deductions'])
                    . ", Net: " . format_money($calc['net_amount'])
                ]);

                $db->commit();
                respond(
                    true,
                    "Project [{$projectId}] {$projectName} created! Net Amount: " . format_money($calc['net_amount']) . ".",
                    ['project_id' => $projectId, 'project' => $synced],
                    $redirectUrl
                );
            } catch (Exception $txEx) {
                if ($db->inTransaction()) $db->rollBack();
                respond(false, 'Failed to create project: ' . $txEx->getMessage(), [], $redirectUrl, 500);
            }
            return true;

        // ==========================================
        // 2. EDIT PROJECT (Supports renaming project_id via ON UPDATE CASCADE)
        // ==========================================
        case 'edit_project':
            $originalId  = trim((string)($_POST['original_project_id'] ?? $_POST['project_id'] ?? ''));
            $newId       = trim((string)($_POST['project_id'] ?? $originalId));
            $projectName = trim((string)($_POST['project_name'] ?? ''));
            $contractId  = trim((string)($_POST['contract_id'] ?? ''));
            $contractId  = ($contractId !== '') ? $contractId : null;
            $projectType = trim((string)($_POST['project_type'] ?? 'Public'));

            if ($originalId === '' || $newId === '') {
                respond(false, 'Project ID is required.', ['field' => 'project_id'], $redirectUrl, 422);
            }
            if (strlen($newId) > 50) {
                respond(false, 'Project ID cannot exceed 50 characters.', ['field' => 'project_id'], $redirectUrl, 422);
            }
            if ($projectName === '') {
                respond(false, 'Project Name is required.', [], $redirectUrl, 422);
            }
            $contractCheck = validate_money_amount($_POST['contract_amount'] ?? '', 'Contract Amount', true, false, false, 999999999999.99);
            if (!$contractCheck['valid']) {
                respond(false, 'Validation Error: ' . $contractCheck['error'], [], $redirectUrl, 422);
            }

            $existStmt = $db->prepare('SELECT * FROM projects WHERE project_id = ? LIMIT 1');
            $existStmt->execute([$originalId]);
            $existing = $existStmt->fetch(PDO::FETCH_ASSOC);
            if (!$existing) {
                respond(false, 'Project not found.', [], $redirectUrl, 404);
            }

            // If user changed project_id, verify new ID is unique
            if (strcasecmp($newId, $originalId) !== 0) {
                $dupStmt = $db->prepare('SELECT COUNT(*) FROM projects WHERE LOWER(project_id) = LOWER(?) AND project_id != ?');
                $dupStmt->execute([$newId, $originalId]);
                if ((int)$dupStmt->fetchColumn() > 0) {
                    respond(false, "Project ID '{$newId}' already exists. Please enter a unique Project ID.", ['field' => 'project_id'], $redirectUrl, 422);
                }
            }

            $contractAmount = $contractCheck['value'];
            $netCheck = validate_money_amount($_POST['net_amount'] ?? '', 'Net Amount', false, true, false, 999999999999.99);
            if (!$netCheck['valid']) {
                respond(false, 'Validation Error: ' . $netCheck['error'], [], $redirectUrl, 422);
            }
            $dedCheck = validate_money_amount($_POST['deductions'] ?? '', 'Deductions', false, true, false, 999999999999.99);
            if (!$dedCheck['valid']) {
                respond(false, 'Validation Error: ' . $dedCheck['error'], [], $redirectUrl, 422);
            }
            $manualNet        = !$netCheck['is_blank'] ? $netCheck['value'] : null;
            $manualDeductions = !$dedCheck['is_blank'] ? $dedCheck['value'] : null;
            $manualSource     = trim((string)($_POST['manual_source'] ?? 'net'));

            $calc = compute_project_tax_and_net($contractAmount, $projectType, $manualNet, $manualDeductions, $manualSource);
            if (!$calc['valid']) {
                respond(false, 'Validation Error: ' . $calc['error'], [], $redirectUrl, 422);
            }

            $customFields = json_decode($existing['custom_fields'] ?? '{}', true);
            if (!is_array($customFields)) $customFields = [];
            if (!empty($_POST['custom_fields']) && is_array($_POST['custom_fields'])) {
                foreach ($_POST['custom_fields'] as $k => $v) {
                    $cleanK = preg_replace('/[^a-zA-Z0-9_-]/', '', $k);
                    if ($cleanK !== '') {
                        $customFields[$cleanK] = trim((string)$v);
                    }
                }
            }
            $customFieldsJson = json_encode($customFields, JSON_UNESCAPED_UNICODE);

            $db->beginTransaction();
            try {
                // ON UPDATE CASCADE automatically updates collection_payments.project_id if project_id changed
                $upd = $db->prepare(
                    'UPDATE projects
                     SET project_id = ?, project_name = ?, contract_id = ?, project_type = ?,
                         contract_amount = ?, deduction_rate = ?, deductions = ?, net_amount = ?,
                         custom_fields = ?, updated_at = CURRENT_TIMESTAMP
                     WHERE project_id = ?'
                );
                $upd->execute([
                    $newId,
                    $projectName,
                    $contractId,
                    $calc['project_type'],
                    $calc['contract_amount'],
                    $calc['deduction_rate'],
                    $calc['deductions'],
                    $calc['net_amount'],
                    $customFieldsJson,
                    $originalId
                ]);

                $synced = sync_project_financials($db, $newId);

                $renameNote = ($newId !== $originalId) ? " (ID changed from {$originalId} to {$newId})" : '';
                $log = $db->prepare('INSERT INTO audit_logs (action_type, module, record_id, description) VALUES ("EDIT_PROJECT", "PROJECTS", 0, ?)');
                $log->execute([
                    "Updated project [{$newId}] {$projectName}{$renameNote} — Mode: {$calc['project_type']}, Contract: " . format_money($calc['contract_amount'])
                    . ", Net: " . format_money($synced['net_amount']) . ", Balance: " . format_money($synced['balance_collectible'])
                ]);

                $db->commit();
                respond(true, "Project [{$newId}] {$projectName} updated & synced.", ['project_id' => $newId, 'project' => $synced], $redirectUrl);
            } catch (Exception $txEx) {
                if ($db->inTransaction()) $db->rollBack();
                respond(false, 'Failed to update project: ' . $txEx->getMessage(), [], $redirectUrl, 500);
            }
            return true;

        // ==========================================
        // 3. DELETE PROJECT (Enforces ON DELETE RESTRICT)
        // ==========================================
        case 'delete_project':
            $projectId = trim((string)($_POST['project_id'] ?? ''));
            if ($projectId === '') {
                respond(false, 'Valid Project ID is required.', [], $redirectUrl, 422);
            }

            $projStmt = $db->prepare('SELECT * FROM projects WHERE project_id = ? LIMIT 1');
            $projStmt->execute([$projectId]);
            $proj = $projStmt->fetch(PDO::FETCH_ASSOC);
            if (!$proj) {
                respond(false, 'Project not found.', [], $redirectUrl, 404);
            }

            // Enforce ON DELETE RESTRICT cleanly with actionable message
            $cntStmt = $db->prepare('SELECT COUNT(*) FROM collection_payments WHERE project_id = ?');
            $cntStmt->execute([$projectId]);
            $payCount = (int)$cntStmt->fetchColumn();
            if ($payCount > 0) {
                respond(
                    false,
                    "Cannot delete [{$projectId}] {$proj['project_name']} because it has {$payCount} linked payment record(s). Please delete its payment records first.",
                    ['payment_count' => $payCount],
                    $redirectUrl,
                    422
                );
            }

            $db->beginTransaction();
            try {
                $db->prepare('DELETE FROM projects WHERE project_id = ?')->execute([$projectId]);

                $log = $db->prepare('INSERT INTO audit_logs (action_type, module, record_id, description) VALUES ("DELETE_PROJECT", "PROJECTS", 0, ?)');
                $log->execute(["Deleted project [{$projectId}] {$proj['project_name']}."]);

                $db->commit();
                respond(true, "Project [{$projectId}] {$proj['project_name']} deleted.", [], $redirectUrl);
            } catch (Exception $txEx) {
                if ($db->inTransaction()) $db->rollBack();
                respond(false, 'Failed to delete project: ' . $txEx->getMessage(), [], $redirectUrl, 500);
            }
            return true;

        // ==========================================
        // 4. ADD PAYMENT / UNIFIED BILLING ENTRY (collection_payments)
        // ==========================================
        case 'add_payment':
            $projectId = trim((string)($_POST['project_id'] ?? ''));
            if ($projectId === '') {
                respond(false, 'A payment must be linked to an existing Project ID and Project Name.', [], $redirectUrl, 422);
            }

            $bopCheck = validate_money_amount($_POST['billing_on_process'] ?? '', 'BILLING ON PROCESS', true, true, false, 999999999999.99);
            if (!$bopCheck['valid']) {
                respond(false, 'Validation Error: ' . $bopCheck['error'], [], $redirectUrl, 422);
            }
            $billingOnProcess = $bopCheck['value'];

            // Blank deductions safely treated as 0.00
            $dedCheck = validate_money_amount($_POST['deductions'] ?? '', 'DEDUCTIONS', false, true, false, 999999999999.99);
            if (!$dedCheck['valid']) {
                respond(false, 'Validation Error: ' . $dedCheck['error'], [], $redirectUrl, 422);
            }
            $deductions = $dedCheck['value'];

            // Signed NET COLLECTION = BILLING ON PROCESS - DEDUCTIONS (NEGATIVE VALUES ALLOWED)
            $netCollection = round($billingOnProcess - $deductions, 2);

            $status = trim((string)($_POST['status'] ?? 'For Billing'));
            if (!in_array($status, get_payment_statuses(), true)) {
                respond(false, 'Invalid STATUS. Allowed values: For Billing, For Check Pickup, On Hold, Received.', [], $redirectUrl, 422);
            }

            $remarks     = trim((string)($_POST['remarks'] ?? ''));
            $remarks     = ($remarks !== '') ? $remarks : null;
            $expDateRaw  = trim((string)($_POST['expected_date_of_collection'] ?? ''));
            $recDateRaw  = trim((string)($_POST['date_received'] ?? ''));
            $confirmOver = !empty($_POST['confirm_over_collection']) && $_POST['confirm_over_collection'] !== '0';

            $today        = date('Y-m-d');
            $expectedDate = null;
            $dateReceived = null;

            if ($status === 'Received') {
                if ($recDateRaw === '') {
                    respond(false, 'Validation Error: Date Received is required when Status is Received.', [], $redirectUrl, 422);
                }
                $recCheck = validate_calendar_date($recDateRaw, 2000, 2100);
                if (!$recCheck['valid']) {
                    respond(false, 'Validation Error (Date Received): ' . $recCheck['error'], [], $redirectUrl, 422);
                }
                if ($recCheck['date'] > $today) {
                    respond(false, 'Validation Error: Date Received cannot be a future date (max ' . format_date($today) . ').', [], $redirectUrl, 422);
                }
                $dateReceived = $recCheck['date'];

                if ($expDateRaw !== '') {
                    $expCheck = validate_calendar_date($expDateRaw, 2000, 2100);
                    if (!$expCheck['valid']) {
                        respond(false, 'Validation Error (Expected Date of Collection): ' . $expCheck['error'], [], $redirectUrl, 422);
                    }
                    $expectedDate = $expCheck['date'];
                }
            } else {
                if ($expDateRaw !== '') {
                    $expCheck = validate_calendar_date($expDateRaw, 2000, 2100);
                    if (!$expCheck['valid']) {
                        respond(false, 'Validation Error (Expected Date of Collection): ' . $expCheck['error'], [], $redirectUrl, 422);
                    }
                    $expectedDate = $expCheck['date'];
                }
                $dateReceived = null;
            }

            $db->beginTransaction();
            try {
                $projStmt = $db->prepare('SELECT * FROM projects WHERE project_id = ? LIMIT 1');
                $projStmt->execute([$projectId]);
                $project = $projStmt->fetch(PDO::FETCH_ASSOC);
                if (!$project) {
                    $db->rollBack();
                    respond(false, 'A payment must be linked to an existing Project ID and Project Name.', [], $redirectUrl, 422);
                }

                // Over-Collection Confirmation Guard when marking Received (includes opening_collected)
                $exceedsNet = false;
                if ($status === 'Received') {
                    $curStmt = $db->prepare("SELECT COALESCE(SUM(net_collection), 0) FROM collection_payments WHERE project_id = ? AND status = 'Received'");
                    $curStmt->execute([$projectId]);
                    $openingCol     = round((float)($project['opening_collected'] ?? 0.00), 2);
                    $curCollected   = round($openingCol + (float)$curStmt->fetchColumn(), 2);
                    $netAmount      = round((float)$project['net_amount'], 2);
                    $projectedTotal = round($curCollected + $netCollection, 2);

                    if ($netAmount > 0 && $projectedTotal > ($netAmount + 0.005)) {
                        $exceedsNet = true;
                        if (!$confirmOver) {
                            $overage = round($projectedTotal - $netAmount, 2);
                            $db->rollBack();
                            respond(
                                false,
                                "Over-Collection Warning: Marking this payment as Received (" . format_money($netCollection) . ") will push AMOUNT COLLECTED for [{$projectId}] {$project['project_name']} to " . format_money($projectedTotal) . ", exceeding NET AMOUNT (" . format_money($netAmount) . ") by " . format_money($overage) . ". Please confirm explicitly if this is due to a variation order or adjustment.",
                                [
                                    'requires_confirmation' => true,
                                    'net_amount'            => $netAmount,
                                    'current_collected'     => $curCollected,
                                    'projected_total'       => $projectedTotal,
                                    'overage_amount'        => $overage
                                ],
                                $redirectUrl,
                                422
                            );
                        }
                    }
                }

                $ins = $db->prepare(
                    'INSERT INTO collection_payments
                        (project_id, billing_on_process, deductions, net_collection, remarks, status, expected_date_of_collection, date_received, over_collection_confirmed)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $ins->execute([
                    $projectId,
                    $billingOnProcess,
                    $deductions,
                    $netCollection,
                    $remarks,
                    $status,
                    $expectedDate,
                    $dateReceived,
                    $exceedsNet ? 1 : 0
                ]);
                $paymentId = (int)$db->lastInsertId();

                $synced = sync_project_financials($db, $projectId);

                $log = $db->prepare('INSERT INTO audit_logs (action_type, module, record_id, description) VALUES ("ADD_PAYMENT", "COLLECTION_PAYMENTS", ?, ?)');
                $log->execute([
                    $paymentId,
                    "Recorded entry #{$paymentId} on [{$projectId}] {$project['project_name']} — Billing: " . format_money($billingOnProcess)
                    . ", Deductions: " . format_money($deductions)
                    . ", Net Collection: " . format_money($netCollection)
                    . ", Status: {$status}"
                    . ($exceedsNet ? ' [Over-Collection Confirmed]' : '')
                ]);

                $db->commit();

                $msg = ($status === 'Received')
                    ? "Payment received (" . format_money($netCollection) . ") saved & synced for [{$projectId}] {$project['project_name']}."
                    : "Payment entry (" . format_money($billingOnProcess) . ", Status: {$status}) saved for [{$projectId}] {$project['project_name']}.";

                respond(true, $msg, ['payment_id' => $paymentId, 'net_collection' => $netCollection, 'project' => $synced], $redirectUrl);
            } catch (Exception $txEx) {
                if ($db->inTransaction()) $db->rollBack();
                respond(false, 'Payment transaction failed: ' . $txEx->getMessage(), [], $redirectUrl, 500);
            }
            return true;

        // ==========================================
        // 5. EDIT PAYMENT / UNIFIED BILLING ENTRY
        // ==========================================
        case 'edit_payment':
            $paymentId = intval($_POST['payment_id'] ?? 0);
            $projectId = trim((string)($_POST['project_id'] ?? ''));
            if ($paymentId <= 0) {
                respond(false, 'Valid Payment ID is required.', [], $redirectUrl, 422);
            }
            if ($projectId === '') {
                respond(false, 'A payment must be linked to an existing Project ID and Project Name.', [], $redirectUrl, 422);
            }

            $bopCheck = validate_money_amount($_POST['billing_on_process'] ?? '', 'BILLING ON PROCESS', true, true, false, 999999999999.99);
            if (!$bopCheck['valid']) {
                respond(false, 'Validation Error: ' . $bopCheck['error'], [], $redirectUrl, 422);
            }
            $billingOnProcess = $bopCheck['value'];

            $dedCheck = validate_money_amount($_POST['deductions'] ?? '', 'DEDUCTIONS', false, true, false, 999999999999.99);
            if (!$dedCheck['valid']) {
                respond(false, 'Validation Error: ' . $dedCheck['error'], [], $redirectUrl, 422);
            }
            $deductions = $dedCheck['value'];

            $netCollection = round($billingOnProcess - $deductions, 2);

            $status = trim((string)($_POST['status'] ?? 'For Billing'));
            if (!in_array($status, get_payment_statuses(), true)) {
                respond(false, 'Invalid STATUS. Allowed values: For Billing, For Check Pickup, On Hold, Received.', [], $redirectUrl, 422);
            }

            $remarks     = trim((string)($_POST['remarks'] ?? ''));
            $remarks     = ($remarks !== '') ? $remarks : null;
            $expDateRaw  = trim((string)($_POST['expected_date_of_collection'] ?? ''));
            $recDateRaw  = trim((string)($_POST['date_received'] ?? ''));
            $confirmOver = !empty($_POST['confirm_over_collection']) && $_POST['confirm_over_collection'] !== '0';
            $today       = date('Y-m-d');

            $db->beginTransaction();
            try {
                $oldStmt = $db->prepare('SELECT * FROM collection_payments WHERE payment_id = ? LIMIT 1');
                $oldStmt->execute([$paymentId]);
                $oldPay = $oldStmt->fetch(PDO::FETCH_ASSOC);
                if (!$oldPay) {
                    $db->rollBack();
                    respond(false, 'Payment record not found.', [], $redirectUrl, 404);
                }

                $oldProjectId = (string)$oldPay['project_id'];

                $projStmt = $db->prepare('SELECT * FROM projects WHERE project_id = ? LIMIT 1');
                $projStmt->execute([$projectId]);
                $project = $projStmt->fetch(PDO::FETCH_ASSOC);
                if (!$project) {
                    $db->rollBack();
                    respond(false, 'A payment must be linked to an existing Project ID and Project Name.', [], $redirectUrl, 422);
                }

                $expectedDate = $oldPay['expected_date_of_collection'] ?: null;
                $dateReceived = null;

                if ($status === 'Received') {
                    if ($recDateRaw === '') {
                        $db->rollBack();
                        respond(false, 'Validation Error: Date Received is required when Status is Received.', [], $redirectUrl, 422);
                    }
                    $recCheck = validate_calendar_date($recDateRaw, 2000, 2100);
                    if (!$recCheck['valid']) {
                        $db->rollBack();
                        respond(false, 'Validation Error (Date Received): ' . $recCheck['error'], [], $redirectUrl, 422);
                    }
                    if ($recCheck['date'] > $today) {
                        $db->rollBack();
                        respond(false, 'Validation Error: Date Received cannot be a future date.', [], $redirectUrl, 422);
                    }
                    $dateReceived = $recCheck['date'];
                    if ($expDateRaw !== '') {
                        $expCheck = validate_calendar_date($expDateRaw, 2000, 2100);
                        if (!$expCheck['valid']) {
                            $db->rollBack();
                            respond(false, 'Validation Error (Expected Date of Collection): ' . $expCheck['error'], [], $redirectUrl, 422);
                        }
                        $expectedDate = $expCheck['date'];
                    }
                } else {
                    if ($expDateRaw !== '') {
                        $expCheck = validate_calendar_date($expDateRaw, 2000, 2100);
                        if (!$expCheck['valid']) {
                            $db->rollBack();
                            respond(false, 'Validation Error (Expected Date of Collection): ' . $expCheck['error'], [], $redirectUrl, 422);
                        }
                        $expectedDate = $expCheck['date'];
                    } else {
                        $expectedDate = null;
                    }
                    $dateReceived = null;
                }

                $exceedsNet = false;
                if ($status === 'Received') {
                    $otherStmt = $db->prepare("SELECT COALESCE(SUM(net_collection), 0) FROM collection_payments WHERE project_id = ? AND status = 'Received' AND payment_id != ?");
                    $otherStmt->execute([$projectId, $paymentId]);
                    $openingCol     = round((float)($project['opening_collected'] ?? 0.00), 2);
                    $otherCollected = round($openingCol + (float)$otherStmt->fetchColumn(), 2);
                    $netAmount      = round((float)$project['net_amount'], 2);
                    $projectedTotal = round($otherCollected + $netCollection, 2);

                    if ($netAmount > 0 && $projectedTotal > ($netAmount + 0.005)) {
                        $exceedsNet = true;
                        if (!$confirmOver) {
                            $overage = round($projectedTotal - $netAmount, 2);
                            $db->rollBack();
                            respond(
                                false,
                                "Over-Collection Warning: Saving this payment pushes AMOUNT COLLECTED for [{$projectId}] to " . format_money($projectedTotal) . ", exceeding NET AMOUNT (" . format_money($netAmount) . ") by " . format_money($overage) . ". Check the confirmation box to proceed.",
                                [
                                    'requires_confirmation' => true,
                                    'net_amount'            => $netAmount,
                                    'current_collected'     => $otherCollected,
                                    'projected_total'       => $projectedTotal,
                                    'overage_amount'        => $overage
                                ],
                                $redirectUrl,
                                422
                            );
                        }
                    }
                }

                $upd = $db->prepare(
                    'UPDATE collection_payments
                     SET project_id = ?, billing_on_process = ?, deductions = ?, net_collection = ?,
                         remarks = ?, status = ?, expected_date_of_collection = ?, date_received = ?,
                         over_collection_confirmed = ?, updated_at = CURRENT_TIMESTAMP
                     WHERE payment_id = ?'
                );
                $upd->execute([
                    $projectId,
                    $billingOnProcess,
                    $deductions,
                    $netCollection,
                    $remarks,
                    $status,
                    $expectedDate,
                    $dateReceived,
                    $exceedsNet ? 1 : 0,
                    $paymentId
                ]);

                if ($oldProjectId !== $projectId) {
                    sync_project_financials($db, $oldProjectId);
                }
                $synced = sync_project_financials($db, $projectId);

                $log = $db->prepare('INSERT INTO audit_logs (action_type, module, record_id, description) VALUES ("EDIT_PAYMENT", "COLLECTION_PAYMENTS", ?, ?)');
                $log->execute([
                    $paymentId,
                    "Updated payment #{$paymentId} on [{$projectId}] {$project['project_name']} — Net Collection: " . format_money($netCollection) . ", Status: {$status}"
                ]);

                $db->commit();
                respond(true, "Payment #{$paymentId} updated & synced for [{$projectId}] {$project['project_name']}.", ['payment_id' => $paymentId, 'project' => $synced], $redirectUrl);
            } catch (Exception $txEx) {
                if ($db->inTransaction()) $db->rollBack();
                respond(false, 'Failed to update payment: ' . $txEx->getMessage(), [], $redirectUrl, 500);
            }
            return true;

        // ==========================================
        // 6. DEDICATED QUICK ACTION: MARK AS RECEIVED
        // ==========================================
        case 'mark_received':
            $paymentId   = intval($_POST['payment_id'] ?? 0);
            $recDateRaw  = trim((string)($_POST['date_received'] ?? ''));
            $confirmOver = !empty($_POST['confirm_over_collection']) && $_POST['confirm_over_collection'] !== '0';
            $today       = date('Y-m-d');

            if ($paymentId <= 0) {
                respond(false, 'Valid Payment ID is required.', [], $redirectUrl, 422);
            }
            if ($recDateRaw === '') {
                respond(false, 'Validation Error: Date Received is required to mark a payment as Received.', [], $redirectUrl, 422);
            }

            $recCheck = validate_calendar_date($recDateRaw, 2000, 2100);
            if (!$recCheck['valid']) {
                respond(false, 'Validation Error (Date Received): ' . $recCheck['error'], [], $redirectUrl, 422);
            }
            if ($recCheck['date'] > $today) {
                respond(false, 'Validation Error: Date Received cannot be a future date (max ' . format_date($today) . ').', [], $redirectUrl, 422);
            }
            $dateReceived = $recCheck['date'];

            $db->beginTransaction();
            try {
                $pStmt = $db->prepare('SELECT * FROM collection_payments WHERE payment_id = ? LIMIT 1');
                $pStmt->execute([$paymentId]);
                $pay = $pStmt->fetch(PDO::FETCH_ASSOC);
                if (!$pay) {
                    $db->rollBack();
                    respond(false, 'Payment entry not found.', [], $redirectUrl, 404);
                }

                $projectId     = (string)$pay['project_id'];
                $netCollection = round((float)$pay['net_collection'], 2);

                $projStmt = $db->prepare('SELECT * FROM projects WHERE project_id = ? LIMIT 1');
                $projStmt->execute([$projectId]);
                $project = $projStmt->fetch(PDO::FETCH_ASSOC);
                if (!$project) {
                    $db->rollBack();
                    respond(false, 'Linked parent project not found.', [], $redirectUrl, 404);
                }

                $otherStmt = $db->prepare("SELECT COALESCE(SUM(net_collection), 0) FROM collection_payments WHERE project_id = ? AND status = 'Received' AND payment_id != ?");
                $otherStmt->execute([$projectId, $paymentId]);
                $openingCol     = round((float)($project['opening_collected'] ?? 0.00), 2);
                $otherCollected = round($openingCol + (float)$otherStmt->fetchColumn(), 2);
                $netAmount      = round((float)$project['net_amount'], 2);
                $projectedTotal = round($otherCollected + $netCollection, 2);
                $exceedsNet     = ($netAmount > 0 && $projectedTotal > ($netAmount + 0.005));

                if ($exceedsNet && !$confirmOver) {
                    $overage = round($projectedTotal - $netAmount, 2);
                    $db->rollBack();
                    respond(
                        false,
                        "Over-Collection Warning: Marking this entry (" . format_money($netCollection) . ") as Received brings AMOUNT COLLECTED for [{$projectId}] {$project['project_name']} to " . format_money($projectedTotal) . ", exceeding NET AMOUNT (" . format_money($netAmount) . ") by " . format_money($overage) . ". Confirm explicitly to proceed (Variation Order / adjustment).",
                        [
                            'requires_confirmation' => true,
                            'net_amount'            => $netAmount,
                            'current_collected'     => $otherCollected,
                            'projected_total'       => $projectedTotal,
                            'overage_amount'        => $overage
                        ],
                        $redirectUrl,
                        422
                    );
                }

                $upd = $db->prepare(
                    "UPDATE collection_payments
                     SET status = 'Received',
                         date_received = ?,
                         over_collection_confirmed = ?,
                         updated_at = CURRENT_TIMESTAMP
                     WHERE payment_id = ?"
                );
                $upd->execute([$dateReceived, $exceedsNet ? 1 : 0, $paymentId]);

                $synced = sync_project_financials($db, $projectId);

                $log = $db->prepare('INSERT INTO audit_logs (action_type, module, record_id, description) VALUES ("MARK_RECEIVED", "COLLECTION_PAYMENTS", ?, ?)');
                $log->execute([
                    $paymentId,
                    "Marked entry #{$paymentId} on [{$projectId}] {$project['project_name']} as RECEIVED on {$dateReceived} (Net Collection: " . format_money($netCollection) . ")."
                ]);

                $db->commit();
                respond(
                    true,
                    "Marked as Received on " . format_date($dateReceived) . "! [{$projectId}] Amount Collected: " . format_money($synced['amount_collected']) . " (" . number_format($synced['percent_collected'], 1) . "%).",
                    ['payment_id' => $paymentId, 'project' => $synced],
                    $redirectUrl
                );
            } catch (Exception $txEx) {
                if ($db->inTransaction()) $db->rollBack();
                respond(false, 'Failed to mark payment as received: ' . $txEx->getMessage(), [], $redirectUrl, 500);
            }
            return true;

        // ==========================================
        // 7. DELETE PAYMENT (Transactional Re-Sync)
        // ==========================================
        case 'delete_payment':
            $paymentId = intval($_POST['payment_id'] ?? 0);
            if ($paymentId <= 0) {
                respond(false, 'Valid Payment ID is required.', [], $redirectUrl, 422);
            }

            $db->beginTransaction();
            try {
                $oldStmt = $db->prepare('SELECT * FROM collection_payments WHERE payment_id = ? LIMIT 1');
                $oldStmt->execute([$paymentId]);
                $oldPay = $oldStmt->fetch(PDO::FETCH_ASSOC);
                if (!$oldPay) {
                    $db->rollBack();
                    respond(false, 'Payment entry not found.', [], $redirectUrl, 404);
                }

                $projectId = (string)$oldPay['project_id'];

                $db->prepare('DELETE FROM collection_payments WHERE payment_id = ?')->execute([$paymentId]);
                $synced = sync_project_financials($db, $projectId);

                $log = $db->prepare('INSERT INTO audit_logs (action_type, module, record_id, description) VALUES ("DELETE_PAYMENT", "COLLECTION_PAYMENTS", ?, ?)');
                $log->execute([$paymentId, "Deleted payment entry #{$paymentId} (" . format_money($oldPay['net_collection']) . ", {$oldPay['status']}) from [{$projectId}] and re-synced project totals."]);

                $db->commit();
                respond(true, "Payment entry removed and [{$projectId}] totals re-synced.", ['project' => $synced], $redirectUrl);
            } catch (Exception $txEx) {
                if ($db->inTransaction()) $db->rollBack();
                respond(false, 'Failed to delete payment: ' . $txEx->getMessage(), [], $redirectUrl, 500);
            }
            return true;
    }

    return false;
}

/**
 * Handle Excel-style inline cell edits for `projects` (VARCHAR(50) PK) and `collection_payments` (INT PK).
 */
function handle_inline_collections_v2_cell(PDO $db, string $module, string $recordIdRaw, string $field, string $value, string $redirectUrl): void {
    $recordIdRaw = trim($recordIdRaw);
    if ($recordIdRaw === '') {
        respond(false, 'Invalid record ID.', [], $redirectUrl, 422);
    }

    if ($module === 'projects') {
        $stmt = $db->prepare('SELECT * FROM projects WHERE project_id = ? LIMIT 1');
        $stmt->execute([$recordIdRaw]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            respond(false, 'Project not found.', [], $redirectUrl, 404);
        }

        // Dynamic CMS custom fields on projects
        if (strpos($field, 'cf:') === 0) {
            $cfKey = preg_replace('/[^a-zA-Z0-9_-]/', '', substr($field, 3));
            if ($cfKey === '') respond(false, 'Invalid custom field key.', [], $redirectUrl, 422);

            $cfStmt = $db->prepare("SELECT * FROM custom_fields WHERE module = 'collections' AND field_key = ? LIMIT 1");
            $cfStmt->execute([$cfKey]);
            $cfDef = $cfStmt->fetch(PDO::FETCH_ASSOC);
            if ($cfDef && !empty($cfDef['is_required']) && $value === '') {
                respond(false, "Field '{$cfDef['field_label']}' is required.", [], $redirectUrl, 422);
            }

            $customFields = json_decode($row['custom_fields'] ?? '{}', true);
            if (!is_array($customFields)) $customFields = [];
            $customFields[$cfKey] = $value;
            $db->prepare('UPDATE projects SET custom_fields = ?, updated_at = CURRENT_TIMESTAMP WHERE project_id = ?')
               ->execute([json_encode($customFields, JSON_UNESCAPED_UNICODE), $recordIdRaw]);

            $label = $cfDef ? $cfDef['field_label'] : ucwords(str_replace(['_', '-'], ' ', $cfKey));
            respond(true, "[{$recordIdRaw}] {$label} updated.", ['module' => $module, 'record_id' => $recordIdRaw], $redirectUrl);
        }

        $allowed = ['project_name', 'contract_id', 'contract_amount', 'net_amount'];
        if (!in_array($field, $allowed, true)) {
            respond(false, 'This project column cannot be edited inline.', [], $redirectUrl, 422);
        }

        $db->beginTransaction();
        try {
            if ($field === 'project_name') {
                if ($value === '') {
                    $db->rollBack();
                    respond(false, 'Project Name cannot be empty.', [], $redirectUrl, 422);
                }
                $db->prepare('UPDATE projects SET project_name = ?, updated_at = CURRENT_TIMESTAMP WHERE project_id = ?')->execute([$value, $recordIdRaw]);
            } elseif ($field === 'contract_id') {
                $cidVal = ($value !== '') ? $value : null;
                $db->prepare('UPDATE projects SET contract_id = ?, updated_at = CURRENT_TIMESTAMP WHERE project_id = ?')->execute([$cidVal, $recordIdRaw]);
            } elseif ($field === 'contract_amount') {
                $amtCheck = validate_money_amount($value, 'Contract Amount', true, false, false, 999999999999.99);
                if (!$amtCheck['valid']) {
                    $db->rollBack();
                    respond(false, 'Validation Error: ' . $amtCheck['error'], [], $redirectUrl, 422);
                }
                $num = $amtCheck['value'];
                $pType = $row['project_type'] ?? 'Public';
                $manualNet = ($pType === 'Manual') ? min($num, (float)$row['net_amount']) : null;
                $calc = compute_project_tax_and_net($num, $pType, $manualNet, null, 'net');
                if (!$calc['valid']) {
                    $db->rollBack();
                    respond(false, 'Validation Error: ' . $calc['error'], [], $redirectUrl, 422);
                }
                $db->prepare('UPDATE projects SET contract_amount = ?, deduction_rate = ?, deductions = ?, net_amount = ?, updated_at = CURRENT_TIMESTAMP WHERE project_id = ?')
                   ->execute([$calc['contract_amount'], $calc['deduction_rate'], $calc['deductions'], $calc['net_amount'], $recordIdRaw]);
            } elseif ($field === 'net_amount') {
                $amtCheck = validate_money_amount($value, 'Net Amount', true, true, false, 999999999999.99);
                if (!$amtCheck['valid']) {
                    $db->rollBack();
                    respond(false, 'Validation Error: ' . $amtCheck['error'], [], $redirectUrl, 422);
                }
                $num = $amtCheck['value'];
                $calc = compute_project_tax_and_net((float)$row['contract_amount'], 'Manual', $num, null, 'net');
                if (!$calc['valid']) {
                    $db->rollBack();
                    respond(false, 'Validation Error: ' . $calc['error'], [], $redirectUrl, 422);
                }
                $db->prepare('UPDATE projects SET project_type = ?, deduction_rate = ?, deductions = ?, net_amount = ?, updated_at = CURRENT_TIMESTAMP WHERE project_id = ?')
                   ->execute(['Manual', $calc['deduction_rate'], $calc['deductions'], $calc['net_amount'], $recordIdRaw]);
            }

            $synced = sync_project_financials($db, $recordIdRaw);
            $db->commit();
            respond(true, "[{$recordIdRaw}] updated & synced.", ['project' => $synced], $redirectUrl);
        } catch (Exception $txEx) {
            if ($db->inTransaction()) $db->rollBack();
            respond(false, 'Update failed: ' . $txEx->getMessage(), [], $redirectUrl, 500);
        }
    }

    if ($module === 'collection_payments') {
        $payId = intval($recordIdRaw);
        if ($payId <= 0) {
            respond(false, 'Invalid payment ID.', [], $redirectUrl, 422);
        }
        $stmt = $db->prepare('SELECT * FROM collection_payments WHERE payment_id = ? LIMIT 1');
        $stmt->execute([$payId]);
        $row = $stmt->fetch(PDO::FETCH_ASSOC);
        if (!$row) {
            respond(false, 'Payment record not found.', [], $redirectUrl, 404);
        }

        $allowed = ['remarks', 'expected_date_of_collection'];
        if (!in_array($field, $allowed, true)) {
            respond(false, 'Use Edit or Mark as Received for this column.', [], $redirectUrl, 422);
        }

        if ($field === 'expected_date_of_collection') {
            if ($value !== '') {
                $dc = validate_calendar_date($value, 2000, 2100);
                if (!$dc['valid']) {
                    respond(false, 'Validation Error: ' . $dc['error'], [], $redirectUrl, 422);
                }
                $value = $dc['date'];
            } else {
                $value = null;
            }
        } elseif ($field === 'remarks' && $value === '') {
            $value = null;
        }

        $db->prepare("UPDATE collection_payments SET {$field} = ?, updated_at = CURRENT_TIMESTAMP WHERE payment_id = ?")
           ->execute([$value, $payId]);

        respond(true, 'Payment entry updated.', ['payment_id' => $payId], $redirectUrl);
    }
}

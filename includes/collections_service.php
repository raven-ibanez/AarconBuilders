<?php
/**
 * Aarcon Builders ERP - Unified 2-Table Project-ID-Centric Collections & Payments Service
 *
 * Single source of truth for:
 *   1. `projects` (Parent Table — Manual PK: project_id VARCHAR(50) NOT NULL)
 *   2. `collection_payments` (Unified Billings & Payments Child Table — FK: project_id VARCHAR(50) NOT NULL
 *      ON UPDATE CASCADE ON DELETE RESTRICT)
 *
 * `project_billings` is completely removed.
 */

require_once __DIR__ . '/../config/config.php';

/**
 * Validate and calculate project-level Tax Mode, Deductions, Deduction Rate, and Net Amount.
 * Enforces: contract_amount > 0, deductions >= 0, 0 <= net_amount <= contract_amount.
 * Treats blank/null Deductions cleanly as 0.00.
 */
function compute_project_tax_and_net(
    float $contractAmount,
    string $projectType = 'Public',
    ?float $manualNet = null,
    ?float $manualDeductions = null,
    string $manualSource = 'net'
): array {
    $contractAmount = round($contractAmount, 2);
    if ($contractAmount <= 0) {
        return ['valid' => false, 'error' => 'Contract Amount must be greater than zero.'];
    }

    if (!in_array($projectType, get_project_types(), true)) {
        return ['valid' => false, 'error' => 'Invalid project tax mode. Must be Public, Private, or Manual.'];
    }

    if ($projectType === 'Public') {
        $deductionRate = 6.2500;
        $deductions    = compute_public_tax_deduction($contractAmount);
        $netAmount     = round($contractAmount - $deductions, 2);
    } elseif ($projectType === 'Private') {
        $deductionRate = 0.0000;
        $deductions    = 0.00;
        $netAmount     = $contractAmount;
    } else {
        // Manual Input mode: validate strictly 0 <= net_amount <= contract_amount and deductions >= 0
        if ($manualDeductions !== null && $manualDeductions < 0) {
            return ['valid' => false, 'error' => 'Deductions cannot be negative.'];
        }
        if ($manualNet !== null && $manualNet < 0) {
            return ['valid' => false, 'error' => 'Net Amount cannot be negative.'];
        }
        if ($manualNet !== null && $manualNet > $contractAmount + 0.005) {
            return ['valid' => false, 'error' => 'Net Amount cannot be greater than Contract Amount (' . format_money($contractAmount) . ').'];
        }

        if ($manualSource === 'deductions') {
            // Blank deductions safely defaults to 0.00
            $deductions = round($manualDeductions ?? 0.00, 2);
            if ($deductions > $contractAmount + 0.005) {
                return ['valid' => false, 'error' => 'Deductions cannot exceed Contract Amount (Net Amount cannot be negative).'];
            }
            $netAmount = round($contractAmount - $deductions, 2);
        } elseif ($manualNet !== null) {
            $netAmount  = round($manualNet, 2);
            $deductions = round(max(0.0, $contractAmount - $netAmount), 2);
        } else {
            // Blank net & blank/filled deductions -> treat blank deductions as 0.00
            $deductions = round($manualDeductions ?? 0.00, 2);
            if ($deductions > $contractAmount + 0.005) {
                return ['valid' => false, 'error' => 'Deductions cannot exceed Contract Amount.'];
            }
            $netAmount = round($contractAmount - $deductions, 2);
        }

        $deductionRate = $contractAmount > 0 ? round(($deductions / $contractAmount) * 100.0, 4) : 0.0000;
    }

    if ($netAmount < -0.001 || $netAmount > $contractAmount + 0.005) {
        return ['valid' => false, 'error' => 'Net Amount must be between ₱0.00 and Contract Amount (' . format_money($contractAmount) . ').'];
    }
    if ($deductions < -0.001) {
        return ['valid' => false, 'error' => 'Deductions cannot be negative.'];
    }

    return [
        'valid'           => true,
        'error'           => '',
        'project_type'    => $projectType,
        'contract_amount' => $contractAmount,
        'deduction_rate'  => $deductionRate,
        'deductions'      => round(max(0.0, $deductions), 2),
        'net_amount'      => round(max(0.0, min($contractAmount, $netAmount)), 2),
    ];
}

/**
 * Recalculate and sync a parent `projects` row from its `collection_payments` entries
 * matched strictly by `project_id` (VARCHAR(50)).
 *
 * Only entries with `status = 'Received'` contribute to `amount_collected` (algebraic sum
 * of `net_collection`, handling negative net collections accurately).
 */
function sync_project_financials(PDO $db, string $projectId): ?array {
    $projectId = trim($projectId);
    if ($projectId === '') {
        return null;
    }

    $ownTx = !$db->inTransaction();
    if ($ownTx) {
        $db->beginTransaction();
    }

    try {
        $stmt = $db->prepare('SELECT * FROM projects WHERE project_id = ? LIMIT 1');
        $stmt->execute([$projectId]);
        $project = $stmt->fetch(PDO::FETCH_ASSOC);

        if (!$project) {
            if ($ownTx && $db->inTransaction()) {
                $db->commit();
            }
            return null;
        }

        $netAmount        = round((float)$project['net_amount'], 2);
        $openingCollected = round((float)($project['opening_collected'] ?? 0.00), 2);

        $sumStmt = $db->prepare(
            "SELECT COALESCE(SUM(net_collection), 0)
             FROM collection_payments
             WHERE project_id = ? AND status = 'Received'"
        );
        $sumStmt->execute([$projectId]);
        $receivedPaymentsSum = round((float)$sumStmt->fetchColumn(), 2);

        // amount_collected = opening_collected + SUM(collection_payments.net_collection WHERE status = 'Received')
        $amountCollected    = round($openingCollected + $receivedPaymentsSum, 2);
        $balanceCollectible = round($netAmount - $amountCollected, 2);
        $percentCollected   = compute_percent_collected($netAmount, $amountCollected);

        $upd = $db->prepare(
            'UPDATE projects
             SET amount_collected = ?,
                 balance_collectible = ?,
                 percent_collected = ?,
                 updated_at = CURRENT_TIMESTAMP
             WHERE project_id = ?'
        );
        $upd->execute([
            $amountCollected,
            $balanceCollectible,
            $percentCollected,
            $projectId
        ]);

        if ($ownTx && $db->inTransaction()) {
            $db->commit();
        }

        return [
            'project_id'          => $projectId,
            'project_code'        => $projectId,
            'project_name'        => $project['project_name'],
            'contract_id'         => $project['contract_id'],
            'project_type'        => $project['project_type'],
            'contract_amount'     => round((float)$project['contract_amount'], 2),
            'deduction_rate'      => (float)$project['deduction_rate'],
            'deductions'          => round((float)$project['deductions'], 2),
            'net_amount'          => $netAmount,
            'opening_collected'   => $openingCollected,
            'amount_collected'    => $amountCollected,
            'balance_collectible' => $balanceCollectible,
            'percent_collected'   => $percentCollected,
            'is_fully_collected'  => ($netAmount > 0 && $balanceCollectible <= 0.005) ? 1 : 0,
            'overage_amount'      => ($netAmount > 0 && $amountCollected > $netAmount + 0.005)
                ? round($amountCollected - $netAmount, 2)
                : 0.00,
        ];
    } catch (Exception $e) {
        if ($ownTx && $db->inTransaction()) {
            $db->rollBack();
        }
        throw $e;
    }
}

/**
 * Fetch 1-row-per-project master table rows & all 5 KPI totals for Projected Collections (`collections.php`).
 *
 * Filters:
 *   - search     : searches PROJECT NAME, PROJECT ID, CONTRACT ID, and REMARKS
 *   - start_date : Date Created from (YYYY-MM-DD against DATE(p.created_at))
 *   - end_date   : Date Created to   (YYYY-MM-DD against DATE(p.created_at))
 *   - sort       : created_desc | created_asc | payments_desc | payments_asc
 */
function get_projected_collections_data(PDO $db, array $filters = []): array {
    $searchQuery = trim($filters['search'] ?? '');
    $startDate   = trim($filters['start_date'] ?? '');
    $endDate     = trim($filters['end_date'] ?? '');
    $sort        = trim($filters['sort'] ?? 'created_desc');

    $allowedSorts = ['created_desc', 'created_asc', 'payments_desc', 'payments_asc'];
    if (!in_array($sort, $allowedSorts, true)) {
        $sort = 'created_desc';
    }

    $where  = 'WHERE 1=1';
    $params = [];

    if ($startDate !== '' && validate_calendar_date($startDate)['valid']) {
        $where .= ' AND DATE(p.created_at) >= ?';
        $params[] = $startDate;
    }
    if ($endDate !== '' && validate_calendar_date($endDate)['valid']) {
        $where .= ' AND DATE(p.created_at) <= ?';
        $params[] = $endDate;
    }

    $orderSql = ($sort === 'created_asc')
        ? 'ORDER BY p.created_at ASC, p.project_id ASC'
        : 'ORDER BY p.created_at DESC, p.project_id DESC';

    $stmt = $db->prepare("SELECT p.* FROM projects p {$where} {$orderSql}");
    $stmt->execute($params);
    $projects = $stmt->fetchAll(PDO::FETCH_ASSOC);

    // Preload all collection_payments grouped by project_id (latest first)
    $allPayRows = $db->query(
        'SELECT * FROM collection_payments ORDER BY payment_id DESC'
    )->fetchAll(PDO::FETCH_ASSOC);

    $paymentsByProject = [];
    foreach ($allPayRows as $pay) {
        $pid = (string)$pay['project_id'];
        $paymentsByProject[$pid][] = $pay;
    }

    $masterRows = [];
    foreach ($projects as $p) {
        $pid     = trim((string)$p['project_id']);
        $entries = $paymentsByProject[$pid] ?? [];

        $pendingEntries  = [];
        $receivedEntries = [];
        $latestPayDate   = null;

        foreach ($entries as $eRow) {
            $eRow['payment_id']         = (int)$eRow['payment_id'];
            $eRow['project_id']         = $pid;
            $eRow['billing_on_process'] = round((float)$eRow['billing_on_process'], 2);
            $eRow['deductions']         = round((float)$eRow['deductions'], 2);
            $eRow['net_collection']     = round((float)$eRow['net_collection'], 2);

            // Track latest payment activity date for payment-date sorting
            $effDate = ($eRow['status'] === 'Received')
                ? ($eRow['date_received'] ?: substr((string)($eRow['created_at'] ?? ''), 0, 10))
                : ($eRow['expected_date_of_collection'] ?: substr((string)($eRow['created_at'] ?? ''), 0, 10));
            if ($effDate && ($latestPayDate === null || strcmp($effDate, $latestPayDate) > 0)) {
                $latestPayDate = $effDate;
            }

            if ($eRow['status'] === 'Received') {
                $receivedEntries[] = $eRow;
            } else {
                $pendingEntries[] = $eRow;
            }
        }

        // Sum active pending entries (On Process, For Check Pickup, On Hold)
        $activeBop        = 0.00;
        $activeDeductions = 0.00;
        $activeNetCol     = 0.00;

        foreach ($pendingEntries as $pe) {
            $activeBop        += $pe['billing_on_process'];
            $activeDeductions += $pe['deductions'];
            $activeNetCol     += $pe['net_collection'];
        }

        $latestActive   = $pendingEntries[0] ?? null;
        $latestReceived = $receivedEntries[0] ?? null;

        $contractAmount = round((float)$p['contract_amount'], 2);
        $netAmount      = round((float)$p['net_amount'], 2);
        $amtCollected   = round((float)$p['amount_collected'], 2);
        $balCollectible = round((float)$p['balance_collectible'], 2);
        $pctCollected   = round((float)$p['percent_collected'], 2);
        $isFullyCol     = ($netAmount > 0 && $balCollectible <= 0.005);

        if ($latestActive) {
            $masterRemarks      = (string)($latestActive['remarks'] ?? '');
            $masterStatus       = (string)$latestActive['status'];
            $masterExpectedDate = $latestActive['expected_date_of_collection'] ?: null;
        } elseif ($latestReceived) {
            $masterRemarks      = (string)($latestReceived['remarks'] ?? ($isFullyCol ? 'Fully Collected' : ''));
            $masterStatus       = 'Received';
            $masterExpectedDate = null;
        } else {
            $masterRemarks      = '';
            $masterStatus       = '';
            $masterExpectedDate = null;
        }

        // Search across PROJECT NAME, PROJECT ID, CONTRACT ID, and REMARKS
        if ($searchQuery !== '') {
            $q = mb_strtolower($searchQuery);
            $parts = [
                $pid,
                (string)$p['project_name'],
                (string)($p['contract_id'] ?? ''),
                $masterRemarks,
            ];
            foreach ($entries as $er) {
                $parts[] = (string)($er['remarks'] ?? '');
            }
            if (mb_strpos(mb_strtolower(implode(' ', $parts)), $q) === false) {
                continue;
            }
        }

        $p['project_id']            = $pid;
        $p['project_code']          = $pid;
        $p['contract_amount']       = $contractAmount;
        $p['deduction_rate']        = (float)$p['deduction_rate'];
        $p['deductions']            = round((float)$p['deductions'], 2);
        $p['net_amount']            = $netAmount;
        $p['amount_collected']      = $amtCollected;
        $p['balance_collectible']   = $balCollectible;
        $p['percent_collected']     = $pctCollected;
        $p['is_fully_collected']    = $isFullyCol ? 1 : 0;
        $p['overage_amount']        = ($netAmount > 0 && $amtCollected > $netAmount + 0.005)
            ? round($amtCollected - $netAmount, 2)
            : 0.00;

        $p['active_bop']            = round($activeBop, 2);
        $p['active_deductions']     = round($activeDeductions, 2);
        $p['active_net_collection'] = round($activeNetCol, 2);
        $p['pending_count']         = count($pendingEntries);
        $p['received_count']        = count($receivedEntries);
        $p['total_entries_count']   = count($entries);
        $p['latest_active']         = $latestActive;
        $p['latest_payment_date']   = $latestPayDate;
        $p['master_remarks']        = $masterRemarks;
        $p['master_status']         = $masterStatus;
        $p['master_expected_date']  = $masterExpectedDate;

        $masterRows[] = $p;
    }

    // Apply payment-date sorting if requested (projects with no payments always appear at the bottom)
    if ($sort === 'payments_desc' || $sort === 'payments_asc') {
        usort($masterRows, function ($a, $b) use ($sort) {
            $da = $a['latest_payment_date'];
            $db = $b['latest_payment_date'];
            if ($da === null && $db === null) {
                return strcmp((string)($b['created_at'] ?? ''), (string)($a['created_at'] ?? ''));
            }
            if ($da === null) return 1;
            if ($db === null) return -1;
            $cmp = strcmp($da, $db);
            if ($cmp === 0) {
                return strcmp((string)$a['project_id'], (string)$b['project_id']);
            }
            return ($sort === 'payments_desc') ? -$cmp : $cmp;
        });
    }

    // Compute exact 5 KPI Totals across filtered projects
    $totContract   = 0.00;
    $totNet        = 0.00;
    $totCollected  = 0.00;
    $totActiveBop  = 0.00;
    $totActiveDed  = 0.00;
    $totNetCol     = 0.00;

    foreach ($masterRows as $row) {
        $totContract  += $row['contract_amount'];
        $totNet       += $row['net_amount'];
        $totCollected += $row['amount_collected'];
        $totActiveBop += $row['active_bop'];
        $totActiveDed += $row['active_deductions'];
        $totNetCol    += $row['active_net_collection'];
    }

    $totContract  = round($totContract, 2);
    $totNet       = round($totNet, 2);
    $totCollected = round($totCollected, 2);
    $totBalance   = round($totNet - $totCollected, 2);
    $overallPct   = compute_percent_collected($totNet, $totCollected);

    return [
        'rows' => $masterRows,
        'kpis' => [
            'total_contract_amount'     => $totContract,
            'total_net_amount'          => $totNet,
            'total_amount_collected'    => $totCollected,
            'overall_percent_collected' => $overallPct,
            'total_balance_collectible' => $totBalance,
            'total_net_collection'      => round($totNetCol, 2),
            'total_active_bop'          => round($totActiveBop, 2),
            'total_active_deductions'   => round($totActiveDed, 2),
            'project_count'             => count($masterRows),
        ]
    ];
}

/**
 * Portfolio-level KPI totals for Record Payment (`record_payment.php`) & Dashboard (`index.php`).
 * Includes TOTAL CONTRACT AMOUNT, TOTAL NET AMOUNT, TOTAL AMOUNT COLLECTED,
 * TOTAL BALANCE COLLECTIBLE, and TOTAL NET COLLECTION (signed sum of collection_payments.net_collection).
 */
function get_project_portfolio_kpis(PDO $db): array {
    $row = $db->query(
        'SELECT COUNT(*) AS project_count,
                COALESCE(SUM(contract_amount), 0) AS total_contract_amount,
                COALESCE(SUM(net_amount), 0) AS total_net_amount,
                COALESCE(SUM(amount_collected), 0) AS total_amount_collected
         FROM projects'
    )->fetch(PDO::FETCH_ASSOC);

    $payRow = $db->query(
        "SELECT COALESCE(SUM(billing_on_process), 0) AS total_bop,
                COALESCE(SUM(deductions), 0) AS total_deductions,
                COALESCE(SUM(net_collection), 0) AS total_net_collection,
                COALESCE(SUM(CASE WHEN status = 'Received' THEN net_collection ELSE 0 END), 0) AS total_net_received,
                COALESCE(SUM(CASE WHEN status != 'Received' THEN net_collection ELSE 0 END), 0) AS total_pending_net_collection
         FROM collection_payments"
    )->fetch(PDO::FETCH_ASSOC);

    $totContract  = round((float)($row['total_contract_amount'] ?? 0), 2);
    $totNet       = round((float)($row['total_net_amount'] ?? 0), 2);
    $totCollected = round((float)($row['total_amount_collected'] ?? 0), 2);
    $totBalance   = round($totNet - $totCollected, 2);

    return [
        'project_count'                => (int)($row['project_count'] ?? 0),
        'total_contract_amount'        => $totContract,
        'total_net_amount'             => $totNet,
        'total_amount_collected'       => $totCollected,
        'total_balance_collectible'    => $totBalance,
        'overall_percent_collected'    => compute_percent_collected($totNet, $totCollected),
        'total_bop'                    => round((float)($payRow['total_bop'] ?? 0), 2),
        'total_deductions'             => round((float)($payRow['total_deductions'] ?? 0), 2),
        'total_net_collection'         => round((float)($payRow['total_net_collection'] ?? 0), 2),
        'total_net_received'           => round((float)($payRow['total_net_received'] ?? 0), 2),
        'total_pending_net_collection' => round((float)($payRow['total_pending_net_collection'] ?? 0), 2),
    ];
}

/**
 * Lossless automatic upgrade into the 2-table manual `VARCHAR(50)` `project_id` schema
 * with `FOREIGN KEY (project_id) REFERENCES projects(project_id) ON UPDATE CASCADE ON DELETE RESTRICT`.
 *
 * Handles:
 *   - Fresh DB creation
 *   - Upgrade from v2 (`projects.project_id` INTEGER AUTOINCREMENT -> VARCHAR(50) manual PK)
 *   - Upgrade from legacy v1 (`projects` with `contract_id` PK + `project_billings`) or flat `collections`
 */
function ensure_collections_v2_schema(PDO $pdo): void {
    $autoInc = (DB_DRIVER === 'mysql') ? 'AUTO_INCREMENT' : 'AUTOINCREMENT';

    $tables = [];
    if (DB_DRIVER === 'sqlite') {
        $tables = $pdo->query("SELECT name FROM sqlite_master WHERE type='table'")->fetchAll(PDO::FETCH_COLUMN);
    }

    $hasProjectsTable = in_array('projects', $tables, true);
    $hasBillingsTable = in_array('project_billings', $tables, true);
    $hasPaymentsTable = in_array('collection_payments', $tables, true);

    $projectsV2Int    = false;
    $projectsV3Str    = false;
    $paymentsV2Int    = false;
    $paymentsV3Str    = false;

    if ($hasProjectsTable && DB_DRIVER === 'sqlite') {
        $pInfo = $pdo->query('PRAGMA table_info(projects)')->fetchAll(PDO::FETCH_ASSOC);
        $pCols = [];
        foreach ($pInfo as $col) {
            $pCols[$col['name']] = strtoupper((string)$col['type']);
        }
        if (isset($pCols['project_id']) && isset($pCols['project_type'])) {
            if (strpos($pCols['project_id'], 'CHAR') !== false || strpos($pCols['project_id'], 'TEXT') !== false) {
                $projectsV3Str = true;
            } else {
                $projectsV2Int = true;
            }
        }
    }

    if ($hasPaymentsTable && DB_DRIVER === 'sqlite') {
        $cInfo = $pdo->query('PRAGMA table_info(collection_payments)')->fetchAll(PDO::FETCH_ASSOC);
        $cCols = [];
        foreach ($cInfo as $col) {
            $cCols[$col['name']] = strtoupper((string)$col['type']);
        }
        if (isset($cCols['project_id']) && isset($cCols['billing_on_process']) && isset($cCols['date_received'])) {
            if (strpos($cCols['project_id'], 'CHAR') !== false || strpos($cCols['project_id'], 'TEXT') !== false) {
                $paymentsV3Str = true;
            } else {
                $paymentsV2Int = true;
            }
        }
    }

    // Already on clean v3 VARCHAR(50) schema with project_billings dropped -> verify opening_collected & For Billing enum
    if ($projectsV3Str && $paymentsV3Str && !$hasBillingsTable) {
        if (DB_DRIVER === 'sqlite') {
            $pdo->exec('CREATE INDEX IF NOT EXISTS idx_projects_created_at ON projects(created_at)');
            // Ensure opening_collected exists on projects
            $pColsNow = array_column($pdo->query('PRAGMA table_info(projects)')->fetchAll(PDO::FETCH_ASSOC), 'name');
            if (!in_array('opening_collected', $pColsNow, true)) {
                $pdo->exec('ALTER TABLE projects ADD COLUMN opening_collected DECIMAL(15, 2) NOT NULL DEFAULT 0.00');
            }
            // Check if collection_payments CHECK constraint still uses old 'On Process' instead of 'For Billing'
            $cpSql = (string)$pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='collection_payments'")->fetchColumn();
            if (strpos($cpSql, "'For Billing'") === false) {
                $pdo->exec('PRAGMA foreign_keys = OFF;');
                $pdo->beginTransaction();
                try {
                    $existingPays = $pdo->query('SELECT * FROM collection_payments ORDER BY payment_id ASC')->fetchAll(PDO::FETCH_ASSOC);
                    $pdo->exec('DROP TABLE IF EXISTS collection_payments');
                    $pdo->exec("CREATE TABLE collection_payments (
                        payment_id INTEGER PRIMARY KEY {$autoInc},
                        project_id VARCHAR(50) NOT NULL,
                        billing_on_process DECIMAL(15, 2) NOT NULL DEFAULT 0.00 CHECK (billing_on_process >= 0),
                        deductions DECIMAL(15, 2) NOT NULL DEFAULT 0.00 CHECK (deductions >= 0),
                        net_collection DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
                        remarks VARCHAR(255) DEFAULT NULL,
                        status VARCHAR(30) NOT NULL DEFAULT 'For Billing'
                            CHECK (status IN ('For Billing', 'For Check Pickup', 'On Hold', 'Received')),
                        expected_date_of_collection DATE DEFAULT NULL,
                        date_received DATE DEFAULT NULL,
                        over_collection_confirmed INTEGER NOT NULL DEFAULT 0,
                        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
                        FOREIGN KEY (project_id) REFERENCES projects(project_id)
                            ON UPDATE CASCADE
                            ON DELETE RESTRICT
                    )");
                    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_payments_project_id ON collection_payments(project_id)');
                    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_payments_status ON collection_payments(status)');
                    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_payments_date_received ON collection_payments(date_received)');
                    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_payments_expected_date ON collection_payments(expected_date_of_collection)');

                    $reIns = $pdo->prepare(
                        'INSERT INTO collection_payments
                            (payment_id, project_id, billing_on_process, deductions, net_collection, remarks, status, expected_date_of_collection, date_received, over_collection_confirmed, created_at, updated_at)
                         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
                    );
                    foreach ($existingPays as $ep) {
                        $st = ($ep['status'] === 'On Process' || empty($ep['status'])) ? 'For Billing' : $ep['status'];
                        $reIns->execute([
                            (int)$ep['payment_id'],
                            (string)$ep['project_id'],
                            round((float)$ep['billing_on_process'], 2),
                            round((float)$ep['deductions'], 2),
                            round((float)$ep['net_collection'], 2),
                            $ep['remarks'] ?: null,
                            $st,
                            $ep['expected_date_of_collection'] ?: null,
                            $ep['date_received'] ?: null,
                            (int)($ep['over_collection_confirmed'] ?? 0),
                            $ep['created_at'] ?? date('Y-m-d H:i:s'),
                            $ep['updated_at'] ?? date('Y-m-d H:i:s'),
                        ]);
                    }
                    $pdo->commit();
                } catch (Exception $e) {
                    if ($pdo->inTransaction()) $pdo->rollBack();
                    throw $e;
                } finally {
                    $pdo->exec('PRAGMA foreign_keys = ON;');
                }
            }
        }
        return;
    }

    if (DB_DRIVER === 'sqlite') {
        $pdo->exec('PRAGMA foreign_keys = OFF;');
    }

    $pdo->beginTransaction();
    try {
        // CASE A: Lossless upgrade from v2 (INT project_id) -> v3 (VARCHAR(50) manual project_id)
        if ($projectsV2Int && $paymentsV2Int) {
            $v2Projects = $pdo->query('SELECT * FROM projects ORDER BY project_id ASC')->fetchAll(PDO::FETCH_ASSOC);
            $v2Payments = $pdo->query('SELECT * FROM collection_payments ORDER BY payment_id ASC')->fetchAll(PDO::FETCH_ASSOC);

            if ($hasBillingsTable) {
                $pdo->exec('DROP TABLE IF EXISTS project_billings');
            }
            $pdo->exec('DROP TABLE IF EXISTS collection_payments');
            $pdo->exec('DROP TABLE IF EXISTS projects');

            create_v3_collections_tables($pdo, $autoInc);

            $intToStrPid = [];
            $insProj = $pdo->prepare(
                'INSERT INTO projects
                    (project_id, project_name, contract_id, project_type, contract_amount, deduction_rate, deductions, net_amount, amount_collected, balance_collectible, percent_collected, custom_fields, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );

            foreach ($v2Projects as $vp) {
                $oldInt = (int)$vp['project_id'];
                $newPid = sprintf('PRJ-%04d', $oldInt);
                $intToStrPid[$oldInt] = $newPid;

                $insProj->execute([
                    $newPid,
                    $vp['project_name'],
                    $vp['contract_id'] !== '' ? $vp['contract_id'] : null,
                    $vp['project_type'] ?: 'Public',
                    round((float)$vp['contract_amount'], 2),
                    (float)$vp['deduction_rate'],
                    round((float)$vp['deductions'], 2),
                    round((float)$vp['net_amount'], 2),
                    round((float)$vp['amount_collected'], 2),
                    round((float)$vp['balance_collectible'], 2),
                    round((float)$vp['percent_collected'], 2),
                    $vp['custom_fields'] ?? '{}',
                    $vp['created_at'] ?? date('Y-m-d H:i:s'),
                    $vp['updated_at'] ?? date('Y-m-d H:i:s'),
                ]);
            }

            $insPay = $pdo->prepare(
                'INSERT INTO collection_payments
                    (payment_id, project_id, billing_on_process, deductions, net_collection, remarks, status, expected_date_of_collection, date_received, over_collection_confirmed, created_at, updated_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );

            foreach ($v2Payments as $vpay) {
                $oldInt = (int)$vpay['project_id'];
                if (!isset($intToStrPid[$oldInt])) continue;

                $insPay->execute([
                    (int)$vpay['payment_id'],
                    $intToStrPid[$oldInt],
                    round((float)$vpay['billing_on_process'], 2),
                    round((float)$vpay['deductions'], 2),
                    round((float)$vpay['net_collection'], 2),
                    $vpay['remarks'] ?: null,
                    ($vpay['status'] === 'On Process' || empty($vpay['status'])) ? 'For Billing' : $vpay['status'],
                    $vpay['expected_date_of_collection'] ?: null,
                    $vpay['date_received'] ?: null,
                    (int)($vpay['over_collection_confirmed'] ?? 0),
                    $vpay['created_at'] ?? date('Y-m-d H:i:s'),
                    $vpay['updated_at'] ?? date('Y-m-d H:i:s'),
                ]);
            }

            foreach ($intToStrPid as $strPid) {
                sync_project_financials($pdo, $strPid);
            }

            $pdo->prepare("INSERT OR REPLACE INTO system_settings (setting_key, setting_value) VALUES ('collections_v3_migrated', '1')")->execute();
            $pdo->commit();
            return;
        }

        // CASE B: Fresh creation or upgrade from legacy v1 / flat collections
        $oldProjects       = [];
        $oldBillings       = [];
        $oldPayments       = [];
        $legacyCollections = [];

        if ($hasProjectsTable && !$projectsV3Str) {
            try { $oldProjects = $pdo->query('SELECT * FROM projects ORDER BY created_at ASC')->fetchAll(PDO::FETCH_ASSOC); } catch (Exception $e) {}
        }
        if ($hasBillingsTable) {
            try { $oldBillings = $pdo->query('SELECT * FROM project_billings ORDER BY billing_id ASC')->fetchAll(PDO::FETCH_ASSOC); } catch (Exception $e) {}
        }
        if ($hasPaymentsTable && !$paymentsV3Str) {
            try { $oldPayments = $pdo->query('SELECT * FROM collection_payments ORDER BY payment_id ASC')->fetchAll(PDO::FETCH_ASSOC); } catch (Exception $e) {}
        }
        if (empty($oldProjects) && !$projectsV3Str && in_array('collections', $tables, true)) {
            $alreadyMig = (int)$pdo->query("SELECT COUNT(*) FROM system_settings WHERE setting_key IN ('collections_v2_migrated', 'collections_v3_migrated')")->fetchColumn();
            if ($alreadyMig === 0) {
                try { $legacyCollections = $pdo->query('SELECT * FROM collections ORDER BY id ASC')->fetchAll(PDO::FETCH_ASSOC); } catch (Exception $e) {}
            }
        }

        if ($hasBillingsTable) {
            $pdo->exec('DROP TABLE IF EXISTS project_billings');
        }
        if ($hasPaymentsTable && !$paymentsV3Str) {
            $pdo->exec('DROP TABLE IF EXISTS collection_payments');
        }
        if ($hasProjectsTable && !$projectsV3Str) {
            $pdo->exec('DROP TABLE IF EXISTS projects');
        }

        create_v3_collections_tables($pdo, $autoInc);

        $contractToProjectId = [];
        $migratedProjectIds  = [];
        $seqCounter          = 1;

        $insProj = $pdo->prepare(
            'INSERT INTO projects
                (project_id, project_name, contract_id, project_type, contract_amount, deduction_rate, deductions, net_amount, amount_collected, balance_collectible, percent_collected, custom_fields, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, 0.00, ?, 0.00, ?, ?)'
        );

        $insPay = $pdo->prepare(
            'INSERT INTO collection_payments
                (project_id, billing_on_process, deductions, net_collection, remarks, status, expected_date_of_collection, date_received, over_collection_confirmed, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );

        if (!empty($oldProjects)) {
            $billById = [];
            foreach ($oldBillings as $ob) {
                $billById[(int)$ob['billing_id']] = $ob;
            }

            foreach ($oldProjects as $op) {
                $cid = trim((string)($op['contract_id'] ?? ''));
                $newPid = sprintf('PRJ-%04d', $seqCounter++);

                $contractAmt = round(max(0.0, (float)($op['contract_amount'] ?? 0)), 2);
                $netAmt      = round(max(0.0, min($contractAmt, (float)($op['net_amount'] ?? $contractAmt))), 2);
                $deductions  = round(max(0.0, $contractAmt - $netAmt), 2);
                $whtRateFrac = (float)($op['withholding_tax_rate'] ?? 0.0625);
                $dedRatePct  = $contractAmt > 0 ? round(($deductions / $contractAmt) * 100.0, 4) : round($whtRateFrac * 100.0, 4);

                if (abs($dedRatePct - 6.25) < 0.05) {
                    $pType = 'Public';
                    $dedRatePct = 6.2500;
                } elseif ($deductions < 0.01) {
                    $pType = 'Private';
                    $dedRatePct = 0.0000;
                } else {
                    $pType = 'Manual';
                }

                $insProj->execute([
                    $newPid,
                    trim((string)($op['project_name'] ?? 'Untitled Project')) ?: 'Untitled Project',
                    $cid !== '' ? $cid : null,
                    $pType,
                    $contractAmt,
                    $dedRatePct,
                    $deductions,
                    $netAmt,
                    $netAmt,
                    $op['custom_fields'] ?? '{}',
                    $op['created_at'] ?? date('Y-m-d H:i:s')
                ]);
                $contractToProjectId[$cid] = $newPid;
                $migratedProjectIds[] = $newPid;
            }

            foreach ($oldPayments as $pay) {
                $cid = trim((string)($pay['contract_id'] ?? ''));
                if (!isset($contractToProjectId[$cid])) continue;
                $pid = $contractToProjectId[$cid];
                $linkedBill = (!empty($pay['billing_id']) && isset($billById[(int)$pay['billing_id']]))
                    ? $billById[(int)$pay['billing_id']]
                    : null;

                $bop     = round(max(0.0, (float)($pay['amount_paid'] ?? 0)), 2);
                $ded     = round(max(0.0, (float)($pay['deductions'] ?? 0)), 2);
                $netCol  = round($bop - $ded, 2);
                $remarks = trim((string)($linkedBill['remarks'] ?? $pay['notes'] ?? ''));
                $expDate = $linkedBill['expected_collection_date'] ?? null;
                $dateRec = !empty($pay['payment_date']) ? $pay['payment_date'] : date('Y-m-d');

                $insPay->execute([
                    $pid, $bop, $ded, $netCol,
                    $remarks !== '' ? $remarks : null,
                    'Received',
                    $expDate ?: null,
                    $dateRec,
                    (int)($pay['over_collection_confirmed'] ?? 0),
                    $pay['created_at'] ?? date('Y-m-d H:i:s')
                ]);
            }

            foreach ($oldBillings as $ob) {
                if (($ob['status'] ?? '') === 'Collected') continue;
                $cid = trim((string)($ob['contract_id'] ?? ''));
                if (!isset($contractToProjectId[$cid])) continue;
                $pid = $contractToProjectId[$cid];

                $bop    = round(max(0.0, (float)($ob['billing_on_process'] ?? $ob['gross_billing_amount'] ?? 0)), 2);
                $ded    = round(max(0.0, (float)($ob['deductions'] ?? 0)), 2);
                $netCol = round($bop - $ded, 2);

                $oldSt = (string)($ob['status'] ?? 'For Billing');
                $newSt = ($oldSt === 'For Check Release') ? 'For Check Pickup' : (($oldSt === 'On Hold') ? 'On Hold' : 'For Billing');

                $insPay->execute([
                    $pid, $bop, $ded, $netCol,
                    trim((string)($ob['remarks'] ?? '')) ?: null,
                    $newSt,
                    !empty($ob['expected_collection_date']) ? $ob['expected_collection_date'] : null,
                    null,
                    0,
                    $ob['created_at'] ?? date('Y-m-d H:i:s')
                ]);
            }
        } elseif (!empty($legacyCollections)) {
            foreach ($legacyCollections as $row) {
                $cid = trim((string)($row['contract_id'] ?? ''));
                $key = $cid !== '' ? $cid : ('LEGACY-' . $row['id']);
                if (!isset($contractToProjectId[$key])) {
                    $newPid = sprintf('PRJ-%04d', $seqCounter++);
                    $cAmt = round(max(0.0, (float)($row['contract_amount'] > 0 ? $row['contract_amount'] : $row['amount'])), 2);
                    $nAmt = round(max(0.0, min($cAmt, (float)($row['net_amount'] > 0 ? $row['net_amount'] : $cAmt))), 2);
                    $ded  = round(max(0.0, $cAmt - $nAmt), 2);
                    $rate = $cAmt > 0 ? round(($ded / $cAmt) * 100.0, 4) : 0.0000;
                    $type = abs($rate - 6.25) < 0.05 ? 'Public' : ($ded < 0.01 ? 'Private' : 'Manual');

                    $insProj->execute([
                        $newPid,
                        trim((string)($row['project_name'] ?? 'Untitled Project')) ?: 'Untitled Project',
                        $cid !== '' ? $cid : null,
                        $type,
                        $cAmt,
                        $rate,
                        $ded,
                        $nAmt,
                        $nAmt,
                        $row['custom_fields'] ?? '{}',
                        $row['created_at'] ?? date('Y-m-d H:i:s')
                    ]);
                    $contractToProjectId[$key] = $newPid;
                    $migratedProjectIds[] = $newPid;
                }

                $pid    = $contractToProjectId[$key];
                $isRec  = strtolower(trim((string)($row['status'] ?? 'collected'))) === 'collected';
                $bop    = round(max(0.0, (float)($row['amount'] ?? 0)), 2);
                $ded    = round(max(0.0, (float)($row['deduction'] ?? 0)), 2);
                $netCol = round($bop - $ded, 2);

                $insPay->execute([
                    $pid, $bop, $ded, $netCol,
                    trim((string)($row['notes'] ?? '')) ?: '1st Progress Billing',
                    $isRec ? 'Received' : 'For Billing',
                    !empty($row['expected_collection_date']) ? $row['expected_collection_date'] : null,
                    $isRec ? ($row['collection_date'] ?? date('Y-m-d')) : null,
                    0,
                    $row['created_at'] ?? date('Y-m-d H:i:s')
                ]);
            }
        }

        foreach ($migratedProjectIds as $mpid) {
            sync_project_financials($pdo, $mpid);
        }

        $pdo->prepare("INSERT OR REPLACE INTO system_settings (setting_key, setting_value) VALUES ('collections_v3_migrated', '1')")->execute();
        $pdo->commit();
    } catch (Exception $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        throw $ex;
    } finally {
        if (DB_DRIVER === 'sqlite') {
            $pdo->exec('PRAGMA foreign_keys = ON;');
        }
    }
}

/**
 * Helper: Create the clean 2-table manual VARCHAR(50) project_id schema & indexes
 */
function create_v3_collections_tables(PDO $pdo, string $autoInc): void {
    $pdo->exec("CREATE TABLE IF NOT EXISTS projects (
        project_id VARCHAR(50) NOT NULL PRIMARY KEY,
        project_name VARCHAR(255) NOT NULL,
        contract_id VARCHAR(100) DEFAULT NULL,
        project_type VARCHAR(20) NOT NULL DEFAULT 'Public'
            CHECK (project_type IN ('Public', 'Private', 'Manual')),
        contract_amount DECIMAL(15, 2) NOT NULL DEFAULT 0.00
            CHECK (contract_amount >= 0),
        deduction_rate DECIMAL(6, 4) DEFAULT 6.2500,
        deductions DECIMAL(15, 2) NOT NULL DEFAULT 0.00
            CHECK (deductions >= 0),
        net_amount DECIMAL(15, 2) NOT NULL DEFAULT 0.00
            CHECK (net_amount >= 0 AND net_amount <= contract_amount),
        opening_collected DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
        amount_collected DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
        balance_collectible DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
        percent_collected DECIMAL(6, 2) NOT NULL DEFAULT 0.00,
        custom_fields TEXT DEFAULT '{}',
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP
    )");

    $pdo->exec("CREATE TABLE IF NOT EXISTS collection_payments (
        payment_id INTEGER PRIMARY KEY {$autoInc},
        project_id VARCHAR(50) NOT NULL,
        billing_on_process DECIMAL(15, 2) NOT NULL DEFAULT 0.00
            CHECK (billing_on_process >= 0),
        deductions DECIMAL(15, 2) NOT NULL DEFAULT 0.00
            CHECK (deductions >= 0),
        net_collection DECIMAL(15, 2) NOT NULL DEFAULT 0.00,
        remarks VARCHAR(255) DEFAULT NULL,
        status VARCHAR(30) NOT NULL DEFAULT 'For Billing'
            CHECK (status IN ('For Billing', 'For Check Pickup', 'On Hold', 'Received')),
        expected_date_of_collection DATE DEFAULT NULL,
        date_received DATE DEFAULT NULL,
        over_collection_confirmed INTEGER NOT NULL DEFAULT 0,
        created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        updated_at DATETIME DEFAULT CURRENT_TIMESTAMP,
        FOREIGN KEY (project_id) REFERENCES projects(project_id)
            ON UPDATE CASCADE
            ON DELETE RESTRICT
    )");

    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_projects_name ON projects(project_name)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_projects_contract_id ON projects(contract_id)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_projects_created_at ON projects(created_at)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_payments_project_id ON collection_payments(project_id)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_payments_status ON collection_payments(status)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_payments_date_received ON collection_payments(date_received)');
    $pdo->exec('CREATE INDEX IF NOT EXISTS idx_payments_expected_date ON collection_payments(expected_date_of_collection)');
}

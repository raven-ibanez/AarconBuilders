<?php
/**
 * Aarcon Builders ERP - Project-ID-Centric Collections & Payments JSON Lookup API
 * Keyed strictly by manual `project_id` (VARCHAR(50)).
 */

require_once __DIR__ . '/../config/config.php';
require_once __DIR__ . '/../config/db.php';

header('Content-Type: application/json; charset=utf-8');

if (!is_logged_in()) {
    http_response_code(401);
    echo json_encode(['success' => false, 'message' => 'Authentication required.']);
    exit;
}

if (is_admin()) {
    http_response_code(403);
    echo json_encode(['success' => false, 'message' => 'Access restricted to Finance Officers.']);
    exit;
}

$db     = get_db();
$action = trim($_GET['action'] ?? 'list_projects');

try {
    if ($action === 'project_details') {
        $projectId = trim((string)($_GET['project_id'] ?? ''));
        if ($projectId === '') {
            http_response_code(422);
            echo json_encode(['success' => false, 'message' => 'Valid Project ID is required.']);
            exit;
        }

        $projStmt = $db->prepare('SELECT * FROM projects WHERE project_id = ? LIMIT 1');
        $projStmt->execute([$projectId]);
        $project = $projStmt->fetch(PDO::FETCH_ASSOC);

        if (!$project) {
            http_response_code(404);
            echo json_encode(['success' => false, 'message' => 'Project not found.']);
            exit;
        }

        $netAmt = round((float)$project['net_amount'], 2);
        $colAmt = round((float)$project['amount_collected'], 2);

        $project['project_id']          = (string)$project['project_id'];
        $project['project_code']        = (string)$project['project_id'];
        $project['contract_amount']     = round((float)$project['contract_amount'], 2);
        $project['deduction_rate']      = (float)$project['deduction_rate'];
        $project['deductions']          = round((float)$project['deductions'], 2);
        $project['net_amount']          = $netAmt;
        $project['amount_collected']    = $colAmt;
        $project['balance_collectible'] = round((float)$project['balance_collectible'], 2);
        $project['percent_collected']   = round((float)$project['percent_collected'], 2);
        $project['is_fully_collected']  = ($netAmt > 0 && ($netAmt - $colAmt) <= 0.005) ? 1 : 0;
        $project['overage_amount']      = ($netAmt > 0 && $colAmt > $netAmt + 0.005) ? round($colAmt - $netAmt, 2) : 0.00;

        // Fetch all collection_payments entries for this project_id (pending first, then received)
        $payStmt = $db->prepare(
            "SELECT * FROM collection_payments
             WHERE project_id = ?
             ORDER BY CASE WHEN status = 'Received' THEN 1 ELSE 0 END ASC,
                      payment_id DESC"
        );
        $payStmt->execute([$projectId]);
        $payments             = [];
        $pendingNetCollection = 0.00;
        $pendingBop           = 0.00;
        $pendingDeductions    = 0.00;
        $receivedCount        = 0;
        $pendingCount         = 0;

        foreach ($payStmt->fetchAll(PDO::FETCH_ASSOC) as $pay) {
            $pay['payment_id']                = (int)$pay['payment_id'];
            $pay['project_id']                = (string)$pay['project_id'];
            $pay['project_code']              = (string)$pay['project_id'];
            $pay['project_name']              = $project['project_name'];
            $pay['contract_id']               = $project['contract_id'];
            $pay['billing_on_process']        = round((float)$pay['billing_on_process'], 2);
            $pay['deductions']                = round((float)$pay['deductions'], 2);
            $pay['net_collection']            = round((float)$pay['net_collection'], 2);
            $pay['over_collection_confirmed'] = (int)$pay['over_collection_confirmed'];

            if ($pay['status'] === 'Received') {
                $receivedCount++;
            } else {
                $pendingCount++;
                $pendingBop           += $pay['billing_on_process'];
                $pendingDeductions    += $pay['deductions'];
                $pendingNetCollection += $pay['net_collection'];
            }
            $payments[] = $pay;
        }

        echo json_encode([
            'success'                => true,
            'project'                => $project,
            'payments'               => $payments,
            'pending_count'          => $pendingCount,
            'received_count'         => $receivedCount,
            'pending_bop'            => round($pendingBop, 2),
            'pending_deductions'     => round($pendingDeductions, 2),
            'pending_net_collection' => round($pendingNetCollection, 2),
            'today'                  => date('Y-m-d'),
        ], JSON_UNESCAPED_UNICODE);
        exit;
    }

    // Check uniqueness helper for live frontend Project ID validation
    if ($action === 'check_project_id') {
        $pid       = trim((string)($_GET['project_id'] ?? ''));
        $excludeId = trim((string)($_GET['exclude_id'] ?? ''));
        if ($pid === '') {
            echo json_encode(['success' => true, 'exists' => false]);
            exit;
        }
        if ($excludeId !== '') {
            $stmt = $db->prepare('SELECT COUNT(*) FROM projects WHERE LOWER(project_id) = LOWER(?) AND project_id != ?');
            $stmt->execute([$pid, $excludeId]);
        } else {
            $stmt = $db->prepare('SELECT COUNT(*) FROM projects WHERE LOWER(project_id) = LOWER(?)');
            $stmt->execute([$pid]);
        }
        echo json_encode(['success' => true, 'exists' => ((int)$stmt->fetchColumn() > 0)]);
        exit;
    }

    // Default: list_projects
    $q      = trim($_GET['q'] ?? '');
    $where  = 'WHERE 1=1';
    $params = [];
    if ($q !== '') {
        $where .= " AND (p.project_name LIKE ? OR COALESCE(p.contract_id, '') LIKE ? OR p.project_id LIKE ?)";
        $like   = "%{$q}%";
        $params = [$like, $like, $like];
    }

    $stmt = $db->prepare(
        "SELECT p.*,
                COALESCE((SELECT COUNT(*) FROM collection_payments cp WHERE cp.project_id = p.project_id AND cp.status != 'Received'), 0) AS pending_count,
                COALESCE((SELECT COUNT(*) FROM collection_payments cp WHERE cp.project_id = p.project_id AND cp.status = 'Received'), 0) AS received_count
         FROM projects p
         {$where}
         ORDER BY p.created_at DESC, p.project_id ASC"
    );
    $stmt->execute($params);

    $projects = [];
    foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $pid = (string)$row['project_id'];
        $row['project_id']          = $pid;
        $row['project_code']        = $pid;
        $row['contract_amount']     = round((float)$row['contract_amount'], 2);
        $row['deduction_rate']      = (float)$row['deduction_rate'];
        $row['deductions']          = round((float)$row['deductions'], 2);
        $row['net_amount']          = round((float)$row['net_amount'], 2);
        $row['amount_collected']    = round((float)$row['amount_collected'], 2);
        $row['balance_collectible'] = round((float)$row['balance_collectible'], 2);
        $row['percent_collected']   = round((float)$row['percent_collected'], 2);
        $row['pending_count']       = (int)$row['pending_count'];
        $row['received_count']      = (int)$row['received_count'];
        $projects[] = $row;
    }

    echo json_encode([
        'success'  => true,
        'projects' => $projects,
        'today'    => date('Y-m-d'),
    ], JSON_UNESCAPED_UNICODE);
} catch (Exception $e) {
    http_response_code(500);
    echo json_encode(['success' => false, 'message' => 'Lookup error: ' . $e->getMessage()]);
}

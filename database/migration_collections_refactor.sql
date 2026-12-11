-- ============================================================================
-- Aarcon Builders ERP (Treasury & Cash Flow Management System)
-- Migration v4: Opening Collected Support, `For Billing` Status Enum &
--               Client Excel Data Seed (20 Projects + 20 Payments)
--
-- Architecture:
--   1. `projects` (Parent Table — Manual PK: `project_id` VARCHAR(50) NOT NULL)
--      Includes `opening_collected` DECIMAL(15,2) NOT NULL DEFAULT 0.00 to
--      preserve prior historical collections cleanly without creating fake rows
--      in `collection_payments` or `cashed_report.php`.
--      Auto-sync formula:
--        amount_collected    = opening_collected + COALESCE(SUM(net_collection WHERE status = 'Received'), 0)
--        balance_collectible = net_amount - amount_collected
--        percent_collected   = ROUND((amount_collected / NULLIF(net_amount, 0)) * 100, 2)
--   2. `collection_payments` (Unified Billings & Payments Child Table)
--      Status enum: 'For Billing', 'For Check Pickup', 'On Hold', 'Received'
--      FK: FOREIGN KEY (project_id) REFERENCES projects(project_id)
--          ON UPDATE CASCADE ON DELETE RESTRICT
--
-- Compatible with SQLite 3.x (default) and MySQL 8.x (replace AUTOINCREMENT
-- with AUTO_INCREMENT for MySQL).
-- ============================================================================

PRAGMA foreign_keys = OFF;

DROP TABLE IF EXISTS project_billings;
DROP TABLE IF EXISTS collection_payments;
DROP TABLE IF EXISTS projects;

-- ----------------------------------------------------------------------------
-- 1. projects (Parent Master Table — Manual VARCHAR(50) PK + opening_collected)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS projects (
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
);

-- ----------------------------------------------------------------------------
-- 2. collection_payments (Unified Billings & Payments Child Table)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS collection_payments (
    payment_id INTEGER PRIMARY KEY AUTOINCREMENT,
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
);

CREATE INDEX IF NOT EXISTS idx_projects_name ON projects(project_name);
CREATE INDEX IF NOT EXISTS idx_projects_contract_id ON projects(contract_id);
CREATE INDEX IF NOT EXISTS idx_projects_created_at ON projects(created_at);
CREATE INDEX IF NOT EXISTS idx_payments_project_id ON collection_payments(project_id);
CREATE INDEX IF NOT EXISTS idx_payments_status ON collection_payments(status);
CREATE INDEX IF NOT EXISTS idx_payments_date_received ON collection_payments(date_received);
CREATE INDEX IF NOT EXISTS idx_payments_expected_date ON collection_payments(expected_date_of_collection);

-- ----------------------------------------------------------------------------
-- 3. Seed Client Excel Data — Dataset A (4 Received Projects) & Dataset B (16 Pending Projects)
-- ----------------------------------------------------------------------------
INSERT INTO projects (
    project_id, project_name, contract_id, project_type,
    contract_amount, deduction_rate, deductions, net_amount,
    opening_collected, amount_collected, balance_collectible, percent_collected,
    created_at
) VALUES
    -- Dataset A: Received (December 2026 Collection Report)
    ('PRJ-0001', 'ESCALA BAGUIO', NULL, 'Private', 243000000.00, 0.0000, 0.00, 243000000.00, 20000000.00, 0.00, 243000000.00, 0.00, '2026-12-01 08:01:00'),
    ('PRJ-0002', 'DPWH NMED - AURORA 25-91', '25OE0091', 'Public', 20405425.78, 6.2500, 1275339.11, 19130086.67, 17217078.00, 0.00, 19130086.67, 0.00, '2026-12-01 08:02:00'),
    ('PRJ-0003', 'DPWH NMED - NEPOMUCENO 25-87', '25OE0087', 'Public', 3735304.43, 6.2500, 233456.53, 3501847.90, 3151663.11, 0.00, 3501847.90, 0.00, '2026-12-01 08:03:00'),
    ('PRJ-0004', 'DPWH NMED - LACSON 25-97', '25OE0097', 'Public', 26641860.55, 6.2500, 1665116.28, 24976744.27, 22479069.85, 0.00, 24976744.27, 0.00, '2026-12-01 08:04:00'),

    -- Dataset B: Pending / Active (Projected Collection)
    ('PRJ-0005', 'DPWH PAM - PULO', '20C00050', 'Public', 72096377.18, 6.2500, 4506023.57, 67590353.61, 56550107.35, 0.00, 67590353.61, 0.00, '2026-12-01 08:05:00'),
    ('PRJ-0006', 'DPWH MM 2ND - CLOVERLEAF 25-30', '25OC0030', 'Public', 3312472.90, 6.2500, 207029.56, 3105443.34, 2468985.32, 0.00, 3105443.34, 0.00, '2026-12-01 08:06:00'),
    ('PRJ-0007', 'DPWH MM 2ND - CLOVERLEAF 25-52', '25OC0052', 'Public', 3055957.78, 6.2500, 190997.36, 2864960.42, 2277876.98, 0.00, 2864960.42, 0.00, '2026-12-01 08:07:00'),
    ('PRJ-0008', 'DPWH MM 2ND - SUCAT RD 25-11', '25OC0011', 'Public', 19012144.19, 6.2500, 1188259.01, 17823885.18, 0.00, 0.00, 17823885.18, 0.00, '2026-12-01 08:08:00'),
    ('PRJ-0009', 'DPWH MM 2ND - SAN DIONISIO 24-111', '24OC0111', 'Public', 70207716.91, 6.2500, 4387982.31, 65819734.60, 30107545.93, 0.00, 65819734.60, 0.00, '2026-12-01 08:09:00'),
    ('PRJ-0010', 'DPWH SMED - P BURGOS 26-41', '26OH0041', 'Public', 7452125.31, 6.2500, 465757.83, 6986367.48, 0.00, 0.00, 6986367.48, 0.00, '2026-12-01 08:10:00'),
    ('PRJ-0011', 'DPWH REGION 4A - MARAGONDON 25-197', '25D00197', 'Public', 141792748.41, 6.2500, 8862046.78, 132930701.63, 96172209.08, 0.00, 132930701.63, 0.00, '2026-12-01 08:11:00'),
    ('PRJ-0012', 'DPWH CAVITE 1ST - TAGUILID RIVER', '23DF0201', 'Public', 28660290.30, 6.2500, 1791268.14, 26869022.16, 21597393.90, 0.00, 26869022.16, 0.00, '2026-12-01 08:12:00'),
    ('PRJ-0013', 'DPWH LAGUNA 2ND - TIWAY 25-03', '25DI0003', 'Public', 48184446.22, 6.2500, 3011527.89, 45172918.33, 28073080.34, 0.00, 45172918.33, 0.00, '2026-12-01 08:13:00'),
    ('PRJ-0014', 'DPWH LAGUNA 2ND - TIWAY 25-13', '25DI0013', 'Public', 20656389.00, 6.2500, 1291024.31, 19365364.69, 12208698.52, 0.00, 19365364.69, 0.00, '2026-12-01 08:14:00'),
    ('PRJ-0015', 'NIA REGION 4A - LILIW', NULL, 'Public', 56998212.92, 6.2500, 3562388.31, 53435824.61, 42882045.58, 0.00, 53435824.61, 0.00, '2026-12-01 08:15:00'),
    ('PRJ-0016', 'NIA REGION 4A - AGOS P1', NULL, 'Public', 22672581.20, 6.2500, 1417036.32, 21255544.88, 16698942.66, 0.00, 21255544.88, 0.00, '2026-12-01 08:16:00'),
    ('PRJ-0017', 'NIA REGION 4A - AGOS P2', NULL, 'Public', 33205134.18, 6.2500, 2075320.89, 31129813.29, 24489799.17, 0.00, 31129813.29, 0.00, '2026-12-01 08:17:00'),
    ('PRJ-0018', 'DPWH CAVITE 1ST - NOVELETA 25-36', '25DF0036', 'Public', 103872378.33, 6.2500, 6492023.65, 97380354.68, 78293805.40, 0.00, 97380354.68, 0.00, '2026-12-01 08:18:00'),
    ('PRJ-0019', 'DPWH RIZAL 2ND - MANILA EAST 24-58', '24DO0058', 'Public', 14700000.00, 6.2500, 918750.00, 13781250.00, 12311250.00, 0.00, 13781250.00, 0.00, '2026-12-01 08:19:00'),
    ('PRJ-0020', 'NIA BBMP - CLUSTER 1', NULL, 'Public', 21371832.70, 6.2500, 1335739.54, 20036093.16, 9241627.35, 0.00, 20036093.16, 0.00, '2026-12-01 08:20:00');

INSERT INTO collection_payments (
    project_id, billing_on_process, deductions, net_collection,
    remarks, status, expected_date_of_collection, date_received, created_at
) VALUES
    -- Dataset A: Received Entries (date_received = '2026-12-02')
    ('PRJ-0001', 14300000.00, 0.00, 14300000.00, 'AP 20% - FP', 'Received', NULL, '2026-12-02', '2026-12-02 09:01:00'),
    ('PRJ-0002', 1913008.67, 4282994.20, -2369985.53, 'Retention', 'Received', NULL, '2026-12-02', '2026-12-02 09:02:00'),
    ('PRJ-0003', 350184.79, 689320.00, -339135.21, 'Retention', 'Received', NULL, '2026-12-02', '2026-12-02 09:03:00'),
    ('PRJ-0004', 2497674.42, 0.00, 2497674.42, 'Retention', 'Received', NULL, '2026-12-02', '2026-12-02 09:04:00'),

    -- Dataset B: Pending / Active Entries
    ('PRJ-0005', 11265547.43, 0.00, 11265547.43, 'Final', 'On Hold', NULL, NULL, '2026-12-02 09:05:00'),
    ('PRJ-0006', 341653.80, 0.00, 341653.80, '2nd and Final', 'For Billing', NULL, NULL, '2026-12-02 09:06:00'),
    ('PRJ-0007', 315098.13, 0.00, 315098.13, '2nd and Final', 'For Billing', NULL, NULL, '2026-12-02 09:07:00'),
    ('PRJ-0008', 17823885.18, 5048997.40, 12774887.78, '1st and Final', 'For Billing', NULL, NULL, '2026-12-02 09:08:00'),
    ('PRJ-0009', 28691416.98, 0.00, 28691416.98, '2nd and Final (As-Built Revision)', 'On Hold', NULL, NULL, '2026-12-02 09:09:00'),
    ('PRJ-0010', 6986367.48, 0.00, 6986367.48, '1st and Final', 'For Billing', NULL, NULL, '2026-12-02 09:10:00'),
    ('PRJ-0011', 22579217.71, 0.00, 22579217.71, '3rd and Final', 'For Billing', NULL, NULL, '2026-12-02 09:11:00'),
    ('PRJ-0012', 2692834.96, 0.00, 2692834.96, '2nd and Final', 'For Billing', NULL, NULL, '2026-12-02 09:12:00'),
    ('PRJ-0013', 17099837.99, 0.00, 17099837.99, '3rd and Final (For Rectification)', 'On Hold', NULL, NULL, '2026-12-02 09:13:00'),
    ('PRJ-0014', 7156666.17, 0.00, 7156666.17, '3rd and Final (For Rectification)', 'On Hold', NULL, NULL, '2026-12-02 09:14:00'),
    ('PRJ-0015', 4723882.81, 0.00, 4723882.81, '4th and Final', 'For Check Pickup', NULL, NULL, '2026-12-02 09:15:00'),
    ('PRJ-0016', 2562698.63, 0.00, 2562698.63, '3rd and Final', 'For Billing', NULL, NULL, '2026-12-02 09:16:00'),
    ('PRJ-0017', 3715859.04, 0.00, 3715859.04, '3rd and Final', 'For Billing', NULL, NULL, '2026-12-02 09:17:00'),
    ('PRJ-0018', 9738028.25, 0.00, 9738028.25, '2nd and Final', 'For Billing', NULL, NULL, '2026-12-02 09:18:00'),
    ('PRJ-0019', 1470000.00, 0.00, 1470000.00, 'Retention', 'For Billing', NULL, NULL, '2026-12-02 09:19:00'),
    ('PRJ-0020', 8926093.60, 0.00, 8926093.60, '2nd and Final', 'For Billing', NULL, NULL, '2026-12-02 09:20:00');

-- ----------------------------------------------------------------------------
-- 4. Recalculate & Sync Every Project's amount_collected, balance_collectible, percent_collected
-- ----------------------------------------------------------------------------
UPDATE projects
SET amount_collected = ROUND(
        opening_collected + COALESCE((
            SELECT SUM(cp.net_collection)
            FROM collection_payments cp
            WHERE cp.project_id = projects.project_id AND cp.status = 'Received'
        ), 0.00),
        2
    );

UPDATE projects
SET balance_collectible = ROUND(net_amount - amount_collected, 2),
    percent_collected = CASE
        WHEN ABS(net_amount) < 0.005 THEN 0.00
        ELSE ROUND((amount_collected / net_amount) * 100.0, 2)
    END,
    updated_at = CURRENT_TIMESTAMP;

PRAGMA foreign_keys = ON;

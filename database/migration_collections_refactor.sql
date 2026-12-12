-- ============================================================================
-- Aarcon Builders ERP (Treasury & Cash Flow Management System)
-- Migration v4: Opening Collected Support, Manual VARCHAR(50) Project ID PK
--               & `For Billing` Status Enum (Schema Only — No Seed Data)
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

-- Deprecate & remove legacy project_billings table
DROP TABLE IF EXISTS project_billings;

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

-- ----------------------------------------------------------------------------
-- 3. Indexes
-- ----------------------------------------------------------------------------
CREATE INDEX IF NOT EXISTS idx_projects_name ON projects(project_name);
CREATE INDEX IF NOT EXISTS idx_projects_contract_id ON projects(contract_id);
CREATE INDEX IF NOT EXISTS idx_projects_created_at ON projects(created_at);
CREATE INDEX IF NOT EXISTS idx_payments_project_id ON collection_payments(project_id);
CREATE INDEX IF NOT EXISTS idx_payments_status ON collection_payments(status);
CREATE INDEX IF NOT EXISTS idx_payments_date_received ON collection_payments(date_received);
CREATE INDEX IF NOT EXISTS idx_payments_expected_date ON collection_payments(expected_date_of_collection);

PRAGMA foreign_keys = ON;

-- =============================================================================
-- Fathia Events Management System — database schema
-- MySQL 5.7+/8.0 · MariaDB 10.4+ · InnoDB · utf8mb4
--
-- Run once to provision the database:
--     mysql -u root -p < database/schema.sql
--
-- The file is non-destructive: every object is CREATE ... IF NOT EXISTS and
-- every seed is INSERT ... ON DUPLICATE KEY UPDATE, so re-running it on a live
-- database only fills in what is missing. To rebuild from scratch, drop the
-- database first (see database/reset.sql).
--
-- Sections
--   1. Access control  (users · roles · permissions · overrides · audit)
--   2. Business data   (customers · items · quotes · invoices · payments · expenses)
--   3. Settings
--   4. Seed data       (permission registry · roles · role grants · admin · lookups)
-- =============================================================================

CREATE DATABASE IF NOT EXISTS `fathia_sys`
    CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE `fathia_sys`;

-- =============================================================================
-- 1. ACCESS CONTROL
-- -----------------------------------------------------------------------------
-- Model:  user --> role --> permissions, plus per-user overrides.
--
--   effective(user) = is_super ? ALL
--                   : (role grants + user 'allow' overrides) - user 'deny' overrides
--
-- Every action in the app has exactly one permission code (module.action), so
-- an admin can block any single action for any single user without touching
-- that user's role. DENY always wins — that is the "block this action" switch.
-- =============================================================================

-- ---- Permission registry ----------------------------------------------------
-- One row per protectable action. `code` is what the PHP layer checks:
-- can('invoices.delete'). Adding a feature = adding a row here + a can() call.
CREATE TABLE IF NOT EXISTS `permissions` (
    `id`          SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code`        VARCHAR(60)  NOT NULL,                 -- 'customers.create'
    `module`      VARCHAR(40)  NOT NULL,                 -- matches app_modules() slug
    `action`      VARCHAR(40)  NOT NULL,                 -- 'view','create','update',…
    `label`       VARCHAR(120) NOT NULL,                 -- shown on the permission matrix
    `description` VARCHAR(255) DEFAULT NULL,
    `group_label` VARCHAR(60)  NOT NULL,                 -- matrix section heading
    `sort_order`  SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_permissions_code` (`code`),
    KEY `idx_permissions_module` (`module`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- Roles ------------------------------------------------------------------
-- `is_super` bypasses every check (the Administrator role) — this is the
-- lock-out safety valve. `is_system` roles cannot be renamed or deleted in UI.
CREATE TABLE IF NOT EXISTS `roles` (
    `id`          SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name`        VARCHAR(60)  NOT NULL,
    `slug`        VARCHAR(60)  NOT NULL,
    `description` VARCHAR(255) DEFAULT NULL,
    `is_system`   TINYINT(1) NOT NULL DEFAULT 0,
    `is_super`    TINYINT(1) NOT NULL DEFAULT 0,
    `created_at`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_roles_slug` (`slug`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- Role grants ------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `role_permissions` (
    `role_id`       SMALLINT UNSIGNED NOT NULL,
    `permission_id` SMALLINT UNSIGNED NOT NULL,
    PRIMARY KEY (`role_id`, `permission_id`),
    KEY `idx_rp_permission` (`permission_id`),
    CONSTRAINT `fk_rp_role`       FOREIGN KEY (`role_id`)       REFERENCES `roles` (`id`)       ON DELETE CASCADE,
    CONSTRAINT `fk_rp_permission` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- Users ------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `users` (
    `id`                   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name`                 VARCHAR(120) NOT NULL,
    `email`                VARCHAR(160) NOT NULL,
    `phone`                VARCHAR(40)  DEFAULT NULL,
    `password_hash`        VARCHAR(255) NOT NULL,
    `role_id`              SMALLINT UNSIGNED DEFAULT NULL,
    -- The way this person usually takes money, so their payment form opens on
    -- it. A preference, not history: ON DELETE SET NULL below, unlike the
    -- RESTRICT the same table carries from `payments`.
    -- Declared without its foreign key here and given one just after
    -- `payment_methods` is created, since that table cannot exist yet: it
    -- points back at this one through `created_by`.
    `default_method_id`    SMALLINT UNSIGNED DEFAULT NULL,
    `status`               ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `must_change_password` TINYINT(1) NOT NULL DEFAULT 0,
    `last_login_at`        DATETIME DEFAULT NULL,
    `last_login_ip`        VARCHAR(45) DEFAULT NULL,
    `created_by`           INT UNSIGNED DEFAULT NULL,
    `created_at`           TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`           TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_users_email` (`email`),
    KEY `idx_users_role` (`role_id`),
    KEY `idx_users_status` (`status`),
    CONSTRAINT `fk_users_role`    FOREIGN KEY (`role_id`)    REFERENCES `roles` (`id`) ON DELETE SET NULL,
    CONSTRAINT `fk_users_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- Per-user permission overrides ------------------------------------------
-- The granular switch: 'deny' blocks a single action for a single user even
-- when their role allows it; 'allow' grants an extra action without a new role.
CREATE TABLE IF NOT EXISTS `user_permissions` (
    `user_id`       INT UNSIGNED NOT NULL,
    `permission_id` SMALLINT UNSIGNED NOT NULL,
    `effect`        ENUM('allow','deny') NOT NULL,
    `note`          VARCHAR(255) DEFAULT NULL,          -- why it was blocked
    `granted_by`    INT UNSIGNED DEFAULT NULL,
    `created_at`    TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`user_id`, `permission_id`),
    KEY `idx_up_permission` (`permission_id`),
    CONSTRAINT `fk_up_user`       FOREIGN KEY (`user_id`)       REFERENCES `users` (`id`)       ON DELETE CASCADE,
    CONSTRAINT `fk_up_permission` FOREIGN KEY (`permission_id`) REFERENCES `permissions` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_up_granter`    FOREIGN KEY (`granted_by`)    REFERENCES `users` (`id`)       ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- Activity log (audit trail) ---------------------------------------------
-- Written on every state-changing action and on every denied attempt.
CREATE TABLE IF NOT EXISTS `activity_log` (
    `id`          BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`     INT UNSIGNED DEFAULT NULL,
    `permission`  VARCHAR(60)  DEFAULT NULL,            -- the action code attempted
    `entity`      VARCHAR(40)  DEFAULT NULL,            -- 'invoice','customer',…
    `entity_id`   INT UNSIGNED DEFAULT NULL,
    `description` VARCHAR(255) NOT NULL,
    `outcome`     ENUM('success','denied','failed') NOT NULL DEFAULT 'success',
    `ip`          VARCHAR(45)  DEFAULT NULL,
    `user_agent`  VARCHAR(255) DEFAULT NULL,
    `created_at`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_log_user` (`user_id`),
    KEY `idx_log_created` (`created_at`),
    KEY `idx_log_entity` (`entity`, `entity_id`),
    CONSTRAINT `fk_log_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- Login attempts (throttling / lockout) ----------------------------------
CREATE TABLE IF NOT EXISTS `login_attempts` (
    `id`           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `email`        VARCHAR(160) NOT NULL,
    `ip`           VARCHAR(45)  DEFAULT NULL,
    `successful`   TINYINT(1)   NOT NULL DEFAULT 0,
    `attempted_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_attempts_email` (`email`, `attempted_at`),
    KEY `idx_attempts_ip` (`ip`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- Password reset tokens --------------------------------------------------
CREATE TABLE IF NOT EXISTS `password_resets` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `user_id`    INT UNSIGNED NOT NULL,
    `token_hash` CHAR(64) NOT NULL,                     -- sha256 of the emailed token
    `expires_at` DATETIME NOT NULL,
    `used_at`    DATETIME DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_reset_token` (`token_hash`),
    KEY `idx_reset_user` (`user_id`),
    CONSTRAINT `fk_reset_user` FOREIGN KEY (`user_id`) REFERENCES `users` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =============================================================================
-- 2. BUSINESS DATA
-- -----------------------------------------------------------------------------
-- `created_by` on every record answers "who entered this?" and backs a future
-- "own records only" scope on the view permissions.
-- =============================================================================

-- ---- Customers --------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `customers` (
    `id`         INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name`       VARCHAR(160) NOT NULL,
    `company`    VARCHAR(160) DEFAULT NULL,
    `email`      VARCHAR(160) DEFAULT NULL,
    `phone`      VARCHAR(40)  DEFAULT NULL,
    `address`    VARCHAR(255) DEFAULT NULL,
    `city`       VARCHAR(80)  DEFAULT NULL,
    `notes`      TEXT         DEFAULT NULL,
    `status`     ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by` INT UNSIGNED DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_customers_name` (`name`),
    KEY `idx_customers_status` (`status`),
    CONSTRAINT `fk_customers_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- Items (services / products, no inventory) ------------------------------
CREATE TABLE IF NOT EXISTS `items` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name`        VARCHAR(160) NOT NULL,
    `description` TEXT DEFAULT NULL,
    `type`        ENUM('service','product') NOT NULL DEFAULT 'service',
    `unit`        VARCHAR(40) DEFAULT 'each',
    `unit_price`  DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `status`      ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by`  INT UNSIGNED DEFAULT NULL,
    `created_at`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_items_name` (`name`),
    CONSTRAINT `fk_items_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- Quotations -------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `quotations` (
    `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `quote_no`     VARCHAR(30) NOT NULL,
    `customer_id`  INT UNSIGNED NOT NULL,
    `quote_date`   DATE NOT NULL,
    `valid_until`  DATE DEFAULT NULL,
    `status`       ENUM('draft','sent','accepted','declined','converted') NOT NULL DEFAULT 'draft',
    `subtotal`     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `tax_rate`     DECIMAL(5,2)  NOT NULL DEFAULT 0.00,
    `tax_amount`   DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `discount`     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `total`        DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `notes`        TEXT DEFAULT NULL,
    `created_by`   INT UNSIGNED DEFAULT NULL,
    `created_at`   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_quote_no` (`quote_no`),
    KEY `idx_quotations_customer` (`customer_id`),
    KEY `idx_quotations_status` (`status`),
    CONSTRAINT `fk_quote_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`),
    CONSTRAINT `fk_quote_creator`  FOREIGN KEY (`created_by`)  REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `quotation_items` (
    `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `quotation_id` INT UNSIGNED NOT NULL,
    `item_id`      INT UNSIGNED DEFAULT NULL,
    `description`  VARCHAR(255) NOT NULL,
    `quantity`     DECIMAL(10,2) NOT NULL DEFAULT 1.00,
    `unit_price`   DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    -- Discount on THIS line. The document-level discount lives on `quotations`.
    -- line_total = (quantity × unit_price) − discount, floored at 0.
    `discount`     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `line_total`   DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    PRIMARY KEY (`id`),
    KEY `idx_qitems_quote` (`quotation_id`),
    CONSTRAINT `fk_qitems_quote` FOREIGN KEY (`quotation_id`) REFERENCES `quotations` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- Invoices ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `invoices` (
    `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `invoice_no`   VARCHAR(30) NOT NULL,
    `customer_id`  INT UNSIGNED NOT NULL,
    `quotation_id` INT UNSIGNED DEFAULT NULL,      -- set when converted from a quote
    `invoice_date` DATE NOT NULL,
    `due_date`     DATE DEFAULT NULL,
    `status`       ENUM('unpaid','partial','paid') NOT NULL DEFAULT 'unpaid',
    `subtotal`     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `tax_rate`     DECIMAL(5,2)  NOT NULL DEFAULT 0.00,
    `tax_amount`   DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `discount`     DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `total`        DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `amount_paid`  DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `notes`        TEXT DEFAULT NULL,
    `created_by`   INT UNSIGNED DEFAULT NULL,
    `created_at`   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_invoice_no` (`invoice_no`),
    KEY `idx_invoices_customer` (`customer_id`),
    KEY `idx_invoices_status` (`status`),
    CONSTRAINT `fk_invoice_customer` FOREIGN KEY (`customer_id`)  REFERENCES `customers` (`id`),
    -- RESTRICT, not SET NULL: a quotation that has been invoiced must not be
    -- deletable, or the invoice is left with no record of where its figures
    -- came from. includes/quote.php checks for the invoice before trying.
    CONSTRAINT `fk_invoice_quote`    FOREIGN KEY (`quotation_id`) REFERENCES `quotations` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_invoice_creator`  FOREIGN KEY (`created_by`)   REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS `invoice_items` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `invoice_id`  INT UNSIGNED NOT NULL,
    `item_id`     INT UNSIGNED DEFAULT NULL,
    `description` VARCHAR(255) NOT NULL,
    `quantity`    DECIMAL(10,2) NOT NULL DEFAULT 1.00,
    `unit_price`  DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    -- Discount on THIS line, exactly as on `quotation_items` — a converted
    -- quotation has to reconcile against its invoice line for line.
    -- line_total = (quantity × unit_price) − discount, floored at 0.
    `discount`    DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    `line_total`  DECIMAL(12,2) NOT NULL DEFAULT 0.00,
    PRIMARY KEY (`id`),
    KEY `idx_iitems_invoice` (`invoice_id`),
    CONSTRAINT `fk_iitems_invoice` FOREIGN KEY (`invoice_id`) REFERENCES `invoices` (`id`) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- Payment methods --------------------------------------------------------
-- HOW money moves, in or out: Cash, EVC, Bank - Salaam, Bank - Dahabshiil…
-- Both `payments` and `expenses` point at this one list, because a channel is a
-- channel whichever direction the money goes, and a report totalling "by
-- method" wants one set of names across both.
--
-- NOT to be confused with `expense_accounts` below, which is what an expense
-- was FOR (Rent, Internet, Fuel). An expense carries both.
--
-- This used to be an ENUM on each of those tables, which meant adding a method
-- was an ALTER TABLE. It is now maintained by the office on the Payment methods
-- tab of /settings (includes/paymentMethod.php).
--
-- A method is just a name: no code, no key, no ordering. Which one a given
-- person's payment form opens on is a property of that person
-- (`users.default_method_id`), not of this list. `status` retires a method — it
-- stops being offered on new entries while everything already recorded against
-- it still reads correctly, which is why the two foreign keys on the money
-- tables are RESTRICT rather than SET NULL.
CREATE TABLE IF NOT EXISTS `payment_methods` (
    `id`         SMALLINT UNSIGNED NOT NULL AUTO_INCREMENT,
    `name`       VARCHAR(60) NOT NULL,
    `status`     ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by` INT UNSIGNED DEFAULT NULL,
    `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_pm_name` (`name`),
    KEY `idx_pm_status` (`status`),
    CONSTRAINT `fk_pm_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- The other half of `users.default_method_id`: the two tables reference each
-- other, so one of the keys has to be added after both exist. Guarded rather
-- than plain, because this file is safe to re-run and ADD CONSTRAINT is not.
SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE `users`
             ADD CONSTRAINT `fk_users_default_method` FOREIGN KEY (`default_method_id`)
                 REFERENCES `payment_methods` (`id`) ON DELETE SET NULL',
        'SELECT ''fk_users_default_method already in place'' AS note')
    FROM information_schema.REFERENTIAL_CONSTRAINTS
    WHERE CONSTRAINT_SCHEMA = DATABASE() AND TABLE_NAME = 'users'
      AND CONSTRAINT_NAME = 'fk_users_default_method'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---- Payments ---------------------------------------------------------------
CREATE TABLE IF NOT EXISTS `payments` (
    `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    -- PAY-2026-0001 — the receipt the customer is given, prefixed from the
    -- `payment_prefix` setting and restarted each year. Nullable only so the
    -- migration could add it to a table that already held rows; the app always
    -- writes one. uq_receipt_no is what actually keeps them distinct.
    `receipt_no`   VARCHAR(30) DEFAULT NULL,
    `invoice_id`   INT UNSIGNED NOT NULL,
    -- Copied from the invoice at the time of the payment, never posted by the
    -- form. It is why invoice_lock() freezes an invoice's customer from the
    -- first payment: moving the invoice would split a receipt from its invoice.
    `customer_id`  INT UNSIGNED NOT NULL,
    `payment_date` DATE NOT NULL,
    `amount`       DECIMAL(12,2) NOT NULL,
    `method_id`    SMALLINT UNSIGNED NOT NULL,
    `reference`    VARCHAR(80) DEFAULT NULL,
    `notes`        VARCHAR(255) DEFAULT NULL,
    `created_by`   INT UNSIGNED DEFAULT NULL,
    `created_at`   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_receipt_no` (`receipt_no`),
    KEY `idx_payments_invoice` (`invoice_id`),
    KEY `idx_payments_date` (`payment_date`),
    KEY `idx_payments_method` (`method_id`),
    CONSTRAINT `fk_payment_invoice`  FOREIGN KEY (`invoice_id`)  REFERENCES `invoices` (`id`) ON DELETE CASCADE,
    CONSTRAINT `fk_payment_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`),
    -- RESTRICT: a method a receipt was issued on must not be deletable. Retire
    -- it instead (payment_methods.status) — see includes/paymentMethod.php.
    CONSTRAINT `fk_payment_method`   FOREIGN KEY (`method_id`)   REFERENCES `payment_methods` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_payment_creator`  FOREIGN KEY (`created_by`)  REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---- Expense accounts & expenses --------------------------------------------
-- An expense account is the line spending lands on in the profit & loss report:
-- an optional `code` for whoever keeps the books, a name, a description of what
-- belongs in it, and a status so a retired account can stop being offered
-- without deleting the history filed under it.
CREATE TABLE IF NOT EXISTS `expense_accounts` (
    `id`          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `code`        VARCHAR(20)  DEFAULT NULL,
    `name`        VARCHAR(120) NOT NULL,
    `description` VARCHAR(255) DEFAULT NULL,
    `status`      ENUM('active','inactive') NOT NULL DEFAULT 'active',
    `created_by`  INT UNSIGNED DEFAULT NULL,
    `created_at`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`  TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_expacct_name` (`name`),
    -- A code is optional, so this only stops two accounts claiming the same one.
    UNIQUE KEY `uq_expacct_code` (`code`),
    CONSTRAINT `fk_expacct_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- An expense points at ONE thing: the account it is booked to. There is no
-- customer_id and there will not be one — rent, fuel and a staff lunch belong
-- to nobody. `payee` is who was paid, typed as free text rather than chosen,
-- because most of the people a business pays are never customers of it.
CREATE TABLE IF NOT EXISTS `expenses` (
    `id`           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    -- EXP-2026-0001 — the voucher number, prefixed from the `expense_prefix`
    -- setting and restarted each year. Nullable only so the migration could add
    -- it to a table that already held rows; the app always writes one, and
    -- uq_expense_no is what keeps two of them apart under a concurrent save.
    `expense_no`   VARCHAR(30) DEFAULT NULL,
    `account_id`   INT UNSIGNED DEFAULT NULL,
    `expense_date` DATE NOT NULL,
    `description`  VARCHAR(255) NOT NULL,
    `amount`       DECIMAL(12,2) NOT NULL,
    `payee`        VARCHAR(160) DEFAULT NULL,
    -- The same managed list the payments side uses: money leaves by the same
    -- channels it arrives by, and a "by method" report wants one set of names.
    `method_id`    SMALLINT UNSIGNED NOT NULL,
    `reference`    VARCHAR(80) DEFAULT NULL,
    `notes`        VARCHAR(255) DEFAULT NULL,
    `created_by`   INT UNSIGNED DEFAULT NULL,
    `created_at`   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    `updated_at`   TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    UNIQUE KEY `uq_expense_no` (`expense_no`),
    KEY `idx_expenses_date` (`expense_date`),
    KEY `idx_expenses_account` (`account_id`),
    KEY `idx_expenses_method` (`method_id`),
    -- RESTRICT, not SET NULL: an account with spending filed against it must not
    -- be deletable. Emptying `account_id` would drop those expenses out of every
    -- report that groups by account, and the money would stop appearing at all.
    -- includes/expenseAccount.php refuses the delete before the database has to.
    CONSTRAINT `fk_expense_account` FOREIGN KEY (`account_id`) REFERENCES `expense_accounts` (`id`) ON DELETE RESTRICT,
    -- RESTRICT for the same reason as on `payments`: retire a method, never
    -- delete one that spending has been recorded against.
    CONSTRAINT `fk_expense_method`  FOREIGN KEY (`method_id`)  REFERENCES `payment_methods` (`id`) ON DELETE RESTRICT,
    CONSTRAINT `fk_expense_creator` FOREIGN KEY (`created_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =============================================================================
-- 3. SETTINGS  (company details, tax, document numbering — editable in the UI)
-- =============================================================================
CREATE TABLE IF NOT EXISTS `settings` (
    `key`        VARCHAR(60) NOT NULL,
    `value`      TEXT DEFAULT NULL,
    `updated_by` INT UNSIGNED DEFAULT NULL,
    `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (`key`),
    CONSTRAINT `fk_settings_user` FOREIGN KEY (`updated_by`) REFERENCES `users` (`id`) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- =============================================================================
-- 4. SEED DATA
-- =============================================================================

-- ---- 4.1 Permission registry ------------------------------------------------
-- Every protectable action in the system. Keep in sync with permissions() in
-- includes/permission.php.
INSERT INTO `permissions` (`code`, `module`, `action`, `label`, `description`, `group_label`, `sort_order`) VALUES
    -- Dashboard
    ('dashboard.view',            'dashboard', 'view',            'Open dashboard',            'See the dashboard page.',                              'Dashboard', 10),
    ('dashboard.view_financials', 'dashboard', 'view_financials', 'See financial figures',     'Revenue, expenses, profit and outstanding tiles.',      'Dashboard', 20),

    -- Customers
    ('customers.view',   'customers', 'view',   'View customers',   'Open the customer list and customer profiles.', 'Customers', 110),
    ('customers.create', 'customers', 'create', 'Add customers',    'Create a new customer record.',                 'Customers', 120),
    ('customers.update', 'customers', 'update', 'Edit customers',   'Change details of an existing customer.',       'Customers', 130),
    ('customers.delete', 'customers', 'delete', 'Delete customers', 'Permanently remove a customer.',                'Customers', 140),
    ('customers.export', 'customers', 'export', 'Export customers', 'Download the customer list as CSV.',            'Customers', 150),

    -- Items
    ('items.view',   'items', 'view',   'View items',   'Open the services/products catalogue.', 'Items', 210),
    ('items.create', 'items', 'create', 'Add items',    'Create a new service or product.',      'Items', 220),
    ('items.update', 'items', 'update', 'Edit items',   'Change an item name, unit or price.',   'Items', 230),
    ('items.delete', 'items', 'delete', 'Delete items', 'Permanently remove an item.',           'Items', 240),

    -- Quotes
    ('quotes.view',          'quotes', 'view',          'View quotations',      'Open the quotation list and details.',        'Quotes', 310),
    ('quotes.create',        'quotes', 'create',        'Create quotations',    'Draft a new quotation.',                      'Quotes', 320),
    ('quotes.update',        'quotes', 'update',        'Edit quotations',      'Change a quotation and its line items.',      'Quotes', 330),
    ('quotes.delete',        'quotes', 'delete',        'Delete quotations',    'Permanently remove a quotation.',             'Quotes', 340),
    ('quotes.change_status', 'quotes', 'change_status', 'Change quote status',  'Mark sent, accepted or declined.',            'Quotes', 350),
    ('quotes.print',         'quotes', 'print',         'Print quotations',     'Open the quotation PDF, to print or save.',   'Quotes', 360),
    ('quotes.convert',       'quotes', 'convert',       'Convert to invoice',   'Turn an accepted quotation into an invoice.', 'Quotes', 370),

    -- Invoices
    ('invoices.view',           'invoices', 'view',           'View invoices',    'Open the invoice list and details.',           'Invoices', 410),
    ('invoices.create',         'invoices', 'create',         'Create invoices',  'Raise a new invoice.',                         'Invoices', 420),
    ('invoices.update',         'invoices', 'update',         'Edit invoices',    'Change an invoice and its line items.',        'Invoices', 430),
    ('invoices.delete',         'invoices', 'delete',         'Delete invoices',  'Permanently remove an invoice.',               'Invoices', 440),
    ('invoices.print',          'invoices', 'print',          'Print invoices',   'Open the invoice PDF, to print or save.',      'Invoices', 450),
    ('invoices.record_payment', 'invoices', 'record_payment', 'Receive payment',  'Record a payment from the invoice screen.',    'Invoices', 460),

    -- Payments
    ('payments.view',   'payments', 'view',   'View payments',   'Open the payments register.',            'Payments', 510),
    ('payments.create', 'payments', 'create', 'Record payments', 'Add a payment against an invoice.',      'Payments', 520),
    ('payments.update', 'payments', 'update', 'Edit payments',   'Correct a recorded payment.',            'Payments', 530),
    ('payments.delete', 'payments', 'delete', 'Delete payments', 'Reverse and remove a payment.',          'Payments', 540),
    ('payments.print',  'payments', 'print',  'Print receipts',  'Open the payment receipt PDF, to print or send.', 'Payments', 550),

    -- Expenses
    ('expenses.view',            'expenses', 'view',            'View expenses',           'Open the expense register.',                                  'Expenses', 610),
    ('expenses.create',          'expenses', 'create',          'Record expenses',         'Add a business expense.',                                     'Expenses', 620),
    ('expenses.update',          'expenses', 'update',          'Edit expenses',           'Change a recorded expense.',                                  'Expenses', 630),
    ('expenses.delete',          'expenses', 'delete',          'Delete expenses',         'Permanently remove an expense.',                              'Expenses', 640),
    ('expenses.manage_accounts', 'expenses', 'manage_accounts', 'Manage expense accounts', 'Add, rename or retire the accounts expenses are booked to.',  'Expenses', 650),
    ('expenses.print',           'expenses', 'print',           'Print expense vouchers',  'Open the expense voucher PDF, to print or file.',             'Expenses', 660),

    -- Reports
    ('reports.view',               'reports', 'view',               'Open reports',            'Access the reports section.',        'Reports', 710),
    ('reports.sales',              'reports', 'sales',              'Sales report',            'Invoices raised over a period.',     'Reports', 720),
    ('reports.payments',           'reports', 'payments',           'Payments report',         'Money received over a period.',      'Reports', 730),
    ('reports.expenses',           'reports', 'expenses',           'Expenses report',         'Spending by category.',              'Reports', 740),
    ('reports.profit_loss',        'reports', 'profit_loss',        'Profit & loss',           'Income vs expenses.',                'Reports', 750),
    ('reports.customer_statement', 'reports', 'customer_statement', 'Customer statement',      'Per-customer account statement.',    'Reports', 760),
    ('reports.export',             'reports', 'export',             'Export / print reports',  'Download CSV or print any report.',  'Reports', 770),

    -- Users & access control
    ('users.view',               'users', 'view',               'View users',              'See the staff list and profiles.',                     'Users & access', 810),
    ('users.create',             'users', 'create',             'Add users',               'Create a staff account.',                              'Users & access', 820),
    ('users.update',             'users', 'update',             'Edit users',              'Change a user name, email, phone or role.',            'Users & access', 830),
    ('users.delete',             'users', 'delete',             'Delete users',            'Permanently remove a user account.',                   'Users & access', 840),
    ('users.toggle_status',      'users', 'toggle_status',      'Activate / suspend users','Block or restore sign-in for a user.',                 'Users & access', 850),
    ('users.reset_password',     'users', 'reset_password',     'Reset passwords',         'Set a new password for another user.',                 'Users & access', 860),
    ('users.assign_permissions', 'users', 'assign_permissions', 'Block / allow actions',   'Set per-user permission overrides.',                   'Users & access', 870),
    ('roles.view',               'roles', 'view',               'View roles',              'See roles and their permissions.',                     'Users & access', 880),
    ('roles.create',             'roles', 'create',             'Create roles',            'Add a new role.',                                      'Users & access', 890),
    ('roles.update',             'roles', 'update',             'Edit roles',              'Rename a role or change its permissions.',             'Users & access', 900),
    ('roles.delete',             'roles', 'delete',             'Delete roles',            'Remove a role that is not in use.',                    'Users & access', 910),

    -- System
    ('settings.view',   'settings', 'view',   'View settings',       'Open company & document settings.',        'System', 1010),
    ('settings.update', 'settings', 'update', 'Change settings',     'Edit company details, tax and numbering.', 'System', 1020),
    ('audit.view',      'audit',    'view',   'View activity log',   'Read the audit trail of user actions.',    'System', 1030)
ON DUPLICATE KEY UPDATE
    `module` = VALUES(`module`), `action` = VALUES(`action`), `label` = VALUES(`label`),
    `description` = VALUES(`description`), `group_label` = VALUES(`group_label`),
    `sort_order` = VALUES(`sort_order`);

-- ---- 4.2 Roles --------------------------------------------------------------
INSERT INTO `roles` (`name`, `slug`, `description`, `is_system`, `is_super`) VALUES
    ('Administrator', 'admin',      'Full access to everything, including users and settings.', 1, 1),
    ('Manager',       'manager',    'Runs day-to-day operations and sees all reports.',         1, 0),
    ('Accountant',    'accountant', 'Handles invoices, payments, expenses and reports.',        1, 0),
    ('Staff',         'staff',      'Enters customers, items and quotations.',                  1, 0),
    ('Viewer',        'viewer',     'Read-only access — can look, cannot change anything.',     1, 0)
ON DUPLICATE KEY UPDATE `name` = VALUES(`name`), `description` = VALUES(`description`);

-- ---- 4.3 Role grants --------------------------------------------------------
-- Administrator is is_super so it bypasses checks, but grant everything anyway
-- so the permission matrix shows it accurately.
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id` FROM `roles` r CROSS JOIN `permissions` p WHERE r.`slug` = 'admin';

-- Manager: everything except user/role administration and system settings.
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id` FROM `roles` r JOIN `permissions` p
WHERE r.`slug` = 'manager'
  AND p.`module` NOT IN ('users', 'roles')
  AND p.`code` <> 'settings.update';

-- Manager also gets read-only sight of staff and the audit trail.
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id` FROM `roles` r JOIN `permissions` p
WHERE r.`slug` = 'manager' AND p.`code` IN ('users.view', 'roles.view');

-- Accountant: money modules in full, catalogue read-only, no deletes of invoices.
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id` FROM `roles` r JOIN `permissions` p
WHERE r.`slug` = 'accountant'
  AND p.`code` IN (
      'dashboard.view', 'dashboard.view_financials',
      'customers.view', 'customers.update',
      'items.view',
      'quotes.view', 'quotes.print',
      'invoices.view', 'invoices.create', 'invoices.update', 'invoices.print', 'invoices.record_payment',
      'payments.view', 'payments.create', 'payments.update', 'payments.print',
      'expenses.view', 'expenses.create', 'expenses.update', 'expenses.manage_accounts', 'expenses.print',
      'reports.view', 'reports.sales', 'reports.payments', 'reports.expenses',
      'reports.profit_loss', 'reports.customer_statement', 'reports.export'
  );

-- Staff: front-office data entry, no money out, no deletes.
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id` FROM `roles` r JOIN `permissions` p
WHERE r.`slug` = 'staff'
  AND p.`code` IN (
      'dashboard.view',
      'customers.view', 'customers.create', 'customers.update',
      'items.view', 'items.create', 'items.update',
      'quotes.view', 'quotes.create', 'quotes.update', 'quotes.change_status', 'quotes.print',
      'invoices.view', 'invoices.print',
      'payments.view', 'payments.print',
      'expenses.view', 'expenses.create', 'expenses.print'
  );

-- Viewer: read-only everywhere the business data lives.
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id` FROM `roles` r JOIN `permissions` p
WHERE r.`slug` = 'viewer'
  AND p.`action` = 'view'
  AND p.`module` NOT IN ('users', 'roles', 'settings', 'audit');

-- ---- 4.4 Default administrator ----------------------------------------------
-- Email: admin@fathiaevents.com   Password: Admin@123
-- must_change_password = 1 forces a new password at first sign-in.
INSERT INTO `users` (`name`, `email`, `password_hash`, `role_id`, `status`, `must_change_password`)
SELECT 'Administrator', 'admin@fathiaevents.com',
       '$2y$10$TtaYewdxrJ4yq0ans8oAh.Ym0742bIhB2AlSk6hxn3lL7ybU9DIO2',
       r.`id`, 'active', 1
FROM `roles` r WHERE r.`slug` = 'admin'
ON DUPLICATE KEY UPDATE `role_id` = VALUES(`role_id`);

-- ---- 4.5 Lookups & settings -------------------------------------------------
-- The payment methods the ENUM used to hold, so a fresh install offers the same
-- six on day one. A starting point, not a fixture: rename them, retire them and
-- add the ones this business actually uses at /settings/methods.
INSERT INTO `payment_methods` (`name`) VALUES
    ('Cash'), ('M-Pesa'), ('Bank transfer'), ('Cheque'), ('Card'), ('Other')
ON DUPLICATE KEY UPDATE `name` = `name`;

-- The starting chart of expense accounts. Editable at /settings/accounts by
-- anyone holding `expenses.manage_accounts` — codes and all.
-- The running costs are one per account — Rent, Electricity, Water, Internet —
-- rather than rolled into a single "Utilities": a report can always add two
-- lines together, but it can never take one apart.
INSERT INTO `expense_accounts` (`code`, `name`, `description`) VALUES
    ('5100', 'Venue & Decor',      'Venue hire, staging, flowers, lighting and dressing.'),
    ('5200', 'Catering',           'Food, drink and the catering staff that come with them.'),
    ('5300', 'Equipment Hire',     'Sound, seating, marquees and anything else hired in for an event.'),
    ('5400', 'Transport',          'Fuel, vehicle hire, deliveries and courier runs.'),
    ('5500', 'Staff & Labour',     'Casual crew, setup labour and event-day staff.'),
    ('5600', 'Marketing',          'Advertising, printing, photography and the website.'),
    ('5700', 'Rent',               'Office and store rent.'),
    ('5710', 'Electricity',        'Power bills and generator fuel.'),
    ('5720', 'Water',              'Water bills and deliveries.'),
    ('5730', 'Internet & Airtime', 'Internet, phone bundles and airtime.'),
    ('5800', 'Bank & Charges',     'Bank charges, transfer fees and mobile money costs.'),
    ('5900', 'Miscellaneous',      'Anything with no better home — keep this one small.')
ON DUPLICATE KEY UPDATE `name` = `name`;

-- Everything here except permissions_version is managed on the Settings screen
-- (/settings). The registry that drives that screen — labels, types, validation
-- and defaults — is setting_definitions() in includes/setting.php; a key added
-- here needs an entry there to become editable.
INSERT INTO `settings` (`key`, `value`) VALUES
    -- Organization (the document letterhead)
    ('company_name',    'Fathia Events'),
    ('company_email',   'info@fathiaevents.com'),
    ('company_phone',   ''),
    ('company_website', ''),
    ('company_address', ''),
    -- Tax & currency
    ('tax_label',       'VAT'),
    ('tax_rate',        '16'),
    ('tax_number',      ''),
    ('currency',        '$'),
    ('currency_code',   'USD'),
    -- Documents & numbering
    ('invoice_prefix',  'INV'),
    ('quote_prefix',    'QUO'),
    ('payment_prefix',  'PAY'),
    ('expense_prefix',  'EXP'),
    ('quote_validity_days', '30'),
    ('quote_terms',     ''),
    ('invoice_due_days', '14'),
    ('invoice_terms',   ''),
    ('document_footer', ''),
    -- Bumped by any role/override change (includes/permission.php). Live
    -- sessions compare their cached copy against this and re-resolve, so a
    -- blocked action takes effect without waiting for the user to sign out.
    -- NOT a managed setting: it is deliberately absent from the registry, so
    -- the Settings screen can neither show it nor write it.
    ('permissions_version', '1')
ON DUPLICATE KEY UPDATE `key` = `key`;

-- ---------------------------------------------------------------------------
-- Payment methods: drop `slug` and `sort_order`, give the DEFAULT to the user.
--
-- Three corrections to 2026_08_08_payment_methods_lookup.sql:
--
--   1. `slug` goes. A payment method is a name — "EVC", "Bank - Salaam",
--      "Bank - Dahabshiil" — and nothing in the app matches on a key, so a
--      second identifier was one more thing to explain and keep in step for no
--      return. `uq_pm_name` already keeps two methods from sharing a name.
--
--   2. `sort_order` goes with it. It only existed to decide which method a new
--      payment started on, and that answer belongs to the person recording the
--      payment, not to a global list. The list now reads alphabetically.
--
--   3. `users.default_method_id` is where that answer lives instead. Whoever
--      takes money at the counter takes it the same way nearly every time, so
--      their payment form opens on THEIR method: it is set on the user, chosen
--      when the account is created or edited, and simply left blank for someone
--      with no usual channel.
--
-- ON DELETE SET NULL, not RESTRICT, unlike the two FKs on the money tables: a
-- preference is not history. A method nothing has been recorded against can
-- still be deleted, and anyone defaulting to it just goes back to having no
-- default. Deleting one that HAS been used is still refused, by those FKs.
--
-- Safe to re-run: every step is conditional on the current shape of the table.
-- ---------------------------------------------------------------------------

-- ---- 1. users.default_method_id ---------------------------------------------
SET @sql = (
    SELECT IF(COUNT(*) = 0,
        'ALTER TABLE `users` ADD COLUMN `default_method_id` SMALLINT UNSIGNED DEFAULT NULL AFTER `role_id`',
        'SELECT ''users.default_method_id already exists'' AS note')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'users' AND COLUMN_NAME = 'default_method_id'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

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

-- ---- 2. payment_methods.slug ------------------------------------------------
-- Dropping the column takes uq_pm_slug with it.
SET @sql = (
    SELECT IF(COUNT(*) = 1,
        'ALTER TABLE `payment_methods` DROP COLUMN `slug`',
        'SELECT ''payment_methods.slug already dropped'' AS note')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payment_methods' AND COLUMN_NAME = 'slug'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---- 3. payment_methods.sort_order ------------------------------------------
-- idx_pm_status covers (status, sort_order); rebuild it on status alone first,
-- or the DROP COLUMN silently reshapes the index behind it.
SET @sql = (
    SELECT IF(COUNT(*) > 0,
        'ALTER TABLE `payment_methods` DROP INDEX `idx_pm_status`',
        'SELECT ''idx_pm_status not present'' AS note')
    FROM information_schema.STATISTICS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payment_methods' AND INDEX_NAME = 'idx_pm_status'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

ALTER TABLE `payment_methods` ADD KEY `idx_pm_status` (`status`);

SET @sql = (
    SELECT IF(COUNT(*) = 1,
        'ALTER TABLE `payment_methods` DROP COLUMN `sort_order`',
        'SELECT ''payment_methods.sort_order already dropped'' AS note')
    FROM information_schema.COLUMNS
    WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'payment_methods' AND COLUMN_NAME = 'sort_order'
);
PREPARE stmt FROM @sql; EXECUTE stmt; DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------------------
-- Settings screen (/settings).
--
-- The `settings` table and the settings.view / settings.update permissions were
-- already in schema.sql — this migration only fills in the keys the new screen
-- manages that older installs do not have yet:
--
--   company_website       letterhead line, next to phone and email
--   tax_label             what the tax is called on documents (VAT / GST / …)
--   tax_number            VAT / PIN registration number, printed when set
--   quote_validity_days   pre-fills "Valid until" on a new quotation
--   quote_terms           default notes & terms on a new quotation
--   document_footer       one line along the bottom of every printed page/PDF
--
-- Safe to re-run: INSERT IGNORE leaves any value already set alone, and never
-- touches the keys that were seeded before. `permissions_version` is
-- deliberately not among them — it is internal and the screen cannot write it.
-- ---------------------------------------------------------------------------

INSERT IGNORE INTO `settings` (`key`, `value`) VALUES
    ('company_website',     ''),
    ('tax_label',           'VAT'),
    ('tax_number',          ''),
    ('quote_validity_days', '30'),
    ('quote_terms',         ''),
    ('document_footer',     '');

-- The two permissions the screen runs on, in case this database predates them.
INSERT INTO `permissions` (`code`, `module`, `action`, `label`, `description`, `group_label`, `sort_order`) VALUES
    ('settings.view',   'settings', 'view',   'View settings',   'Open company & document settings.',        'System', 1010),
    ('settings.update', 'settings', 'update', 'Change settings', 'Edit company details, tax and numbering.', 'System', 1020)
ON DUPLICATE KEY UPDATE
    `label` = VALUES(`label`), `description` = VALUES(`description`),
    `group_label` = VALUES(`group_label`), `sort_order` = VALUES(`sort_order`);

-- Administrator holds everything; Manager may look but not change.
INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id` FROM `roles` r JOIN `permissions` p
WHERE r.`slug` = 'admin' AND p.`module` = 'settings';

INSERT IGNORE INTO `role_permissions` (`role_id`, `permission_id`)
SELECT r.`id`, p.`id` FROM `roles` r JOIN `permissions` p
WHERE r.`slug` = 'manager' AND p.`code` = 'settings.view';

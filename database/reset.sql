-- =============================================================================
-- DESTRUCTIVE — drops the whole Fathia database and everything in it.
-- Only for a clean rebuild during development:
--
--     mysql -u root -p < database/reset.sql
--     mysql -u root -p < database/schema.sql
--
-- Never run this against a live installation. Take a dump first:
--     mysqldump -u root -p fathia_sys > backup.sql
-- =============================================================================

DROP DATABASE IF EXISTS `fathia_sys`;

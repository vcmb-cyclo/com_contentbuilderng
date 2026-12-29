ALTER TABLE `#__contentbuilderng_forms`
    ADD COLUMN `version` INT UNSIGNED NOT NULL DEFAULT 0 AFTER `modified_by`;

-- ---------------------------------------------------------------------
-- 2.3.0: the language of the text of each review and whether Guaranteed Reviews translated it (`lang` and `transl`
-- of the API), on the product and store reviews.
--
-- Adds the two columns when they are missing, and may be run again. The rows already imported have no value until the
-- next import of their language.
-- Each statement ends with ";" and a line break: Thelia splits the file there, so no stored procedure is used.
-- ---------------------------------------------------------------------

SET @guaranteed_opinion_sql = IF(
    (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'guaranteed_opinion_product_review' AND column_name = 'language') = 0,
    'ALTER TABLE `guaranteed_opinion_product_review` ADD `language` VARCHAR(10) NULL AFTER `reply_date`',
    'DO 0'
);
PREPARE guaranteed_opinion_statement FROM @guaranteed_opinion_sql;
EXECUTE guaranteed_opinion_statement;
DEALLOCATE PREPARE guaranteed_opinion_statement;

SET @guaranteed_opinion_sql = IF(
    (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'guaranteed_opinion_product_review' AND column_name = 'translated') = 0,
    'ALTER TABLE `guaranteed_opinion_product_review` ADD `translated` TINYINT(1) NULL AFTER `language`',
    'DO 0'
);
PREPARE guaranteed_opinion_statement FROM @guaranteed_opinion_sql;
EXECUTE guaranteed_opinion_statement;
DEALLOCATE PREPARE guaranteed_opinion_statement;

SET @guaranteed_opinion_sql = IF(
    (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'guaranteed_opinion_site_review' AND column_name = 'language') = 0,
    'ALTER TABLE `guaranteed_opinion_site_review` ADD `language` VARCHAR(10) NULL AFTER `reply_date`',
    'DO 0'
);
PREPARE guaranteed_opinion_statement FROM @guaranteed_opinion_sql;
EXECUTE guaranteed_opinion_statement;
DEALLOCATE PREPARE guaranteed_opinion_statement;

SET @guaranteed_opinion_sql = IF(
    (SELECT COUNT(*) FROM information_schema.columns WHERE table_schema = DATABASE() AND table_name = 'guaranteed_opinion_site_review' AND column_name = 'translated') = 0,
    'ALTER TABLE `guaranteed_opinion_site_review` ADD `translated` TINYINT(1) NULL AFTER `language`',
    'DO 0'
);
PREPARE guaranteed_opinion_statement FROM @guaranteed_opinion_sql;
EXECUTE guaranteed_opinion_statement;
DEALLOCATE PREPARE guaranteed_opinion_statement;

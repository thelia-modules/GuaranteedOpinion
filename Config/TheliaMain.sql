
# This is a fix for InnoDB in MySQL >= 4.1.x
# It "suspends judgement" for fkey relationships until are tables are set.
SET FOREIGN_KEY_CHECKS = 0;

-- ---------------------------------------------------------------------
-- guaranteed_opinion_product_review
-- ---------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `guaranteed_opinion_product_review`
(
    `product_review_id` VARCHAR(55) NOT NULL,
    `locale` VARCHAR(5) NOT NULL,
    `name` VARCHAR(255),
    `rate` DECIMAL(2,1) DEFAULT 0,
    `review` VARBINARY(10000),
    `review_date` DATETIME,
    `product_id` INTEGER,
    `order_date` DATETIME,
    `reply` VARBINARY(10000),
    `reply_date` DATETIME,
    `language` VARCHAR(10),
    `translated` TINYINT(1),
    PRIMARY KEY (`product_review_id`,`locale`),
    INDEX `idx_guaranteed_opinion_product_review_product_locale` (`product_id`, `locale`, `review_date`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- guaranteed_opinion_order_queue
-- ---------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `guaranteed_opinion_order_queue`
(
    `id` INTEGER NOT NULL AUTO_INCREMENT,
    `order_id` INTEGER NOT NULL,
    `treated_at` DATETIME,
    `status` INTEGER,
    PRIMARY KEY (`id`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- guaranteed_opinion_site_review
-- ---------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `guaranteed_opinion_site_review`
(
    `site_review_id` INTEGER NOT NULL,
    `locale` VARCHAR(5) NOT NULL,
    `name` VARCHAR(255),
    `rate` DECIMAL(2,1) DEFAULT 0,
    `review` VARBINARY(10000),
    `review_date` DATETIME,
    `order_date` DATETIME,
    `reply` VARBINARY(10000),
    `reply_date` DATETIME,
    `language` VARCHAR(10),
    `translated` TINYINT(1),
    PRIMARY KEY (`site_review_id`,`locale`),
    INDEX `idx_guaranteed_opinion_site_review_locale_date` (`locale`, `review_date`)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- guaranteed_opinion_product_rating
-- ---------------------------------------------------------------------

CREATE TABLE IF NOT EXISTS `guaranteed_opinion_product_rating`
(
    `product_id` INTEGER NOT NULL,
    `locale` VARCHAR(5) NOT NULL,
    `total` INTEGER,
    `average` VARCHAR(255),
    PRIMARY KEY (`product_id`,`locale`)
) ENGINE=InnoDB;

# This restores the fkey checks, after having unset them earlier
SET FOREIGN_KEY_CHECKS = 1;

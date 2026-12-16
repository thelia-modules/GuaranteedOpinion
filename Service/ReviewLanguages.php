<?php

declare(strict_types=1);

/*
 * This file is part of the Thelia package.
 * http://www.thelia.net
 *
 * (c) OpenStudio <info@thelia.net>
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace GuaranteedOpinion\Service;

use GuaranteedOpinion\GuaranteedOpinion;
use GuaranteedOpinion\Model\GuaranteedOpinionProductReviewQuery;
use GuaranteedOpinion\Model\GuaranteedOpinionSiteReviewQuery;

/**
 * Which stored reviews a language shows.
 *
 * Guaranteed Reviews gives the account of each language the reviews of the other accounts, under the same review id,
 * translated or not. By default a language shows the reviews of its own account. With the "same reviews in every
 * language" setting, every language shows every review once: the row of its own account when there is one (the text in
 * its language), else the original text (a row not translated), else the row of the first locale in alphabetical
 * order; `language` tells the language the review was written in. Every language then shows the same reviews, and as many.
 */
final class ReviewLanguages
{
    /**
     * Keeps a row when no better row of the same review exists: the row of the language asked for is the best, then
     * a row not translated (unknown counts as translated), then the first locale in alphabetical order. %1$s: table,
     * %2$s: review id column, %3$s, %4$s and %5$s: id, locale and translated columns of the outer query. Propel binds
     * the parameters with the type of the first column named: the locale comes first, an integer binding would make
     * 'de_DE' = 0 true.
     */
    private const ONE_ROW_PER_REVIEW = 'NOT EXISTS (SELECT 1 FROM `%1$s` `other` WHERE `other`.`locale` <> %4$s'
        .' AND `other`.`%2$s` = %3$s AND (`other`.`locale` = ? OR (%4$s <> ?'
        .' AND (COALESCE(`other`.`translated`, 1), `other`.`locale`) < (COALESCE(%5$s, 1), %4$s))))';

    public static function shared(): bool
    {
        return '1' === GuaranteedOpinion::getConfigValue(GuaranteedOpinion::SHARED_REVIEWS_CONFIG_KEY);
    }

    public static function filterProductReviews(GuaranteedOpinionProductReviewQuery $query, string $locale): GuaranteedOpinionProductReviewQuery
    {
        if (!self::shared()) {
            return $query->filterByLocale($locale);
        }

        $query->where(
            \sprintf(self::ONE_ROW_PER_REVIEW, 'guaranteed_opinion_product_review', 'product_review_id', 'GuaranteedOpinionProductReview.ProductReviewId', 'GuaranteedOpinionProductReview.Locale', 'GuaranteedOpinionProductReview.Translated'),
            [$locale, $locale],
        );

        return $query;
    }

    public static function filterSiteReviews(GuaranteedOpinionSiteReviewQuery $query, string $locale): GuaranteedOpinionSiteReviewQuery
    {
        if (!self::shared()) {
            return $query->filterByLocale($locale);
        }

        $query->where(
            \sprintf(self::ONE_ROW_PER_REVIEW, 'guaranteed_opinion_site_review', 'site_review_id', 'GuaranteedOpinionSiteReview.SiteReviewId', 'GuaranteedOpinionSiteReview.Locale', 'GuaranteedOpinionSiteReview.Translated'),
            [$locale, $locale],
        );

        return $query;
    }
}

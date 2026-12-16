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
use GuaranteedOpinion\Model\GuaranteedOpinionProductRating;
use GuaranteedOpinion\Model\GuaranteedOpinionProductRatingQuery;
use GuaranteedOpinion\Model\GuaranteedOpinionProductReview;
use GuaranteedOpinion\Model\GuaranteedOpinionProductReviewQuery;
use GuaranteedOpinion\Model\GuaranteedOpinionSiteReview;
use GuaranteedOpinion\Model\GuaranteedOpinionSiteReviewQuery;
use Propel\Runtime\ActiveQuery\Criteria;
use Thelia\Model\ModuleConfigI18nQuery;
use Thelia\Model\ModuleConfigQuery;

/**
 * Reviews and ratings shown in one language, newest first: those of its own account, or with the "same reviews in
 * every language" setting those of every account (ReviewLanguages). Every method runs a single query, whatever the
 * number of products asked for, except the store rating of the shared setting (two).
 */
final readonly class ReviewReader
{
    public const MAXIMUM_PRODUCTS = 100;

    /**
     * @return list<GuaranteedOpinionProductReview>
     */
    public function productReviews(int $productId, string $locale, int $offset, int $limit): array
    {
        return array_values(iterator_to_array(
            ReviewLanguages::filterProductReviews(GuaranteedOpinionProductReviewQuery::create()->filterByProductId($productId), $locale)
                ->orderByReviewDate(Criteria::DESC)
                ->orderByProductReviewId(Criteria::DESC)
                ->offset($offset)
                ->limit($limit)
                ->find(),
        ));
    }

    public function countProductReviews(int $productId, string $locale): int
    {
        return ReviewLanguages::filterProductReviews(GuaranteedOpinionProductReviewQuery::create()->filterByProductId($productId), $locale)
            ->count();
    }

    /**
     * @param list<int> $productIds
     *
     * With the shared setting, the rating of a product is the one of the account that counts the most reviews (the
     * language asked for on a tie): never a sum, which would count a translated review twice
     *
     * @return array<int, GuaranteedOpinionProductRating> product id => rating, products without a rating left out
     */
    public function productRatings(array $productIds, string $locale): array
    {
        $productIds = array_values(array_unique(array_filter($productIds, static fn (int $productId): bool => $productId > 0)));

        if ([] === $productIds) {
            return [];
        }

        if (\count($productIds) > self::MAXIMUM_PRODUCTS) {
            throw new \InvalidArgumentException(\sprintf('At most %d products at once', self::MAXIMUM_PRODUCTS));
        }

        $query = GuaranteedOpinionProductRatingQuery::create()->filterByProductId($productIds, Criteria::IN);

        if (!ReviewLanguages::shared()) {
            $query->filterByLocale($locale);
        }

        $ratings = [];

        foreach ($query->orderByLocale()->find() as $rating) {
            $productId = (int) $rating->getProductId();
            $best = $ratings[$productId] ?? null;

            if (null === $best || $rating->getTotal() > $best->getTotal() || ($rating->getTotal() === $best->getTotal() && $locale === $rating->getLocale())) {
                $ratings[$productId] = $rating;
            }
        }

        return $ratings;
    }

    /**
     * @return list<GuaranteedOpinionSiteReview>
     */
    public function siteReviews(string $locale, int $offset, int $limit): array
    {
        return array_values(iterator_to_array(
            ReviewLanguages::filterSiteReviews(GuaranteedOpinionSiteReviewQuery::create(), $locale)
                ->orderByReviewDate(Criteria::DESC)
                ->orderBySiteReviewId(Criteria::DESC)
                ->offset($offset)
                ->limit($limit)
                ->find(),
        ));
    }

    public function countSiteReviews(string $locale): int
    {
        return ReviewLanguages::filterSiteReviews(GuaranteedOpinionSiteReviewQuery::create(), $locale)->count();
    }

    /**
     * @return array{total: int|null, average: float|null, reviewsUrl: string|null, widget: string|null, widgetIframe: string|null}
     */
    public function siteRating(string $locale): array
    {
        $ratingLocale = ReviewLanguages::shared() ? $this->siteRatingLocale($locale) : $locale;
        $total = GuaranteedOpinion::getConfigValue(GuaranteedOpinion::SITE_RATING_TOTAL_CONFIG_KEY, null, $ratingLocale);
        $average = GuaranteedOpinion::getConfigValue(GuaranteedOpinion::SITE_RATING_AVERAGE_CONFIG_KEY, null, $ratingLocale);
        $reviewsUrl = GuaranteedOpinion::getConfigValue(GuaranteedOpinion::SHOW_RATING_URL_CONFIG_KEY, null, $locale);

        return [
            'total' => is_numeric($total) ? (int) $total : null,
            'average' => is_numeric($average) ? (float) $average : null,
            'reviewsUrl' => null !== $reviewsUrl && '' !== $reviewsUrl ? $reviewsUrl : (GuaranteedOpinion::MAPPING_DEFAULT_URL[$locale] ?? null),
            'widget' => $this->widgetCode(GuaranteedOpinion::SITE_REVIEW_WIDGET_CONFIG_KEY),
            'widgetIframe' => $this->widgetCode(GuaranteedOpinion::SITE_REVIEW_WIDGET_IFRAME_CONFIG_KEY),
        ];
    }

    /**
     * The language whose account counts the most store reviews, the language asked for on a tie. The reviews page
     * and the widgets stay those of the language asked for.
     */
    private function siteRatingLocale(string $locale): string
    {
        $best = $locale;
        $bestTotal = (int) GuaranteedOpinion::getConfigValue(GuaranteedOpinion::SITE_RATING_TOTAL_CONFIG_KEY, '0', $locale);
        $config = ModuleConfigQuery::create()
            ->filterByModuleId(GuaranteedOpinion::getModuleId())
            ->filterByName(GuaranteedOpinion::SITE_RATING_TOTAL_CONFIG_KEY)
            ->findOne();

        if (null === $config) {
            return $locale;
        }

        foreach (ModuleConfigI18nQuery::create()->filterById($config->getId())->orderByLocale()->find() as $value) {
            if (is_numeric($value->getValue()) && (int) $value->getValue() > $bestTotal) {
                $best = (string) $value->getLocale();
                $bestTotal = (int) $value->getValue();
            }
        }

        return $best;
    }

    /**
     * The configuration page saves the code escaped.
     */
    private function widgetCode(string $configKey): ?string
    {
        $code = trim(htmlspecialchars_decode((string) GuaranteedOpinion::getConfigValue($configKey)));

        return '' === $code ? null : $code;
    }
}

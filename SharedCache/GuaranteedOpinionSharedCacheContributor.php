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

namespace GuaranteedOpinion\SharedCache;

use Thelia\Core\SharedCache\SharedCacheContributorInterface;

/**
 * The reviews and ratings are the same for every visitor: a page that reads them may be shared.
 * It is purged when they are imported or the settings that are shown with them change
 * ({@see GuaranteedOpinionSharedCacheInvalidation}).
 *
 * Registered only on a core that has the shared cache (Thelia 3.3 and later).
 */
final readonly class GuaranteedOpinionSharedCacheContributor implements SharedCacheContributorInterface
{
    public const SITE_KEY = 'guaranteed_opinion_site_reviews';

    public const PRODUCT_KEY = 'guaranteed_opinion_product_reviews';

    public function readableResources(): array
    {
        return [
            '/api/front/guaranteed_opinion/site_rating' => [self::SITE_KEY],
            '/api/front/guaranteed_opinion/site_reviews' => [self::SITE_KEY],
            '/api/front/guaranteed_opinion/product_ratings' => [self::PRODUCT_KEY],
            '/api/front/guaranteed_opinion/product_reviews' => [self::PRODUCT_KEY],
        ];
    }

    public function shareableViews(): array
    {
        return [];
    }
}

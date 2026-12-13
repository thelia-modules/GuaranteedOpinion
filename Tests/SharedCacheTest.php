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

namespace GuaranteedOpinion\Tests;

use GuaranteedOpinion\GuaranteedOpinion;
use GuaranteedOpinion\Model\GuaranteedOpinionSiteReview;
use GuaranteedOpinion\SharedCache\GuaranteedOpinionSharedCacheInvalidation;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Console\Output\NullOutput;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;
use Thelia\Api\Service\API\ResourceCache;
use Thelia\Api\Service\API\ResourceCacheInvalidationListener;
use Thelia\Core\SharedCache\SharedCacheContributorInterface;
use Thelia\Core\SharedCache\SharedCacheInvalidator;
use Thelia\Core\SharedCache\SharedCacheKeyCollector;
use Thelia\Core\SharedCache\SharedCachePurgeQueue;
use Thelia\Core\SharedCache\SharedCachePurgerInterface;
use Thelia\Model\ModuleConfigQuery;
use Thelia\Test\IntegrationTestCase;

/**
 * Runs on a disposable database (`php bin/test-prepare` with DATABASE_NAME ending in `_test`), never on the shop's.
 */
final class SharedCacheTest extends IntegrationTestCase
{
    private SharedCachePurgerInterface $purger;

    private SharedCachePurgeQueue $queue;

    private GuaranteedOpinionSharedCacheInvalidation $invalidation;

    protected function setUp(): void
    {
        if (!interface_exists(SharedCacheContributorInterface::class)) {
            self::markTestSkipped('The core has no shared cache (Thelia 3.3 and later).');
        }

        $databaseName = $_SERVER['DATABASE_NAME'] ?? getenv('DATABASE_NAME');
        if (!\is_string($databaseName) || !str_ends_with($databaseName, '_test')) {
            self::fail(\sprintf('Refusing to run on the database "%s": use a *_test database.', (string) $databaseName));
        }

        parent::setUp();

        $this->purger = new class implements SharedCachePurgerInterface {
            /** @var list<list<string>> */
            public array $calls = [];

            public function purge(array $keys): void
            {
                $this->calls[] = $keys;
            }
        };
        $this->queue = new SharedCachePurgeQueue($this->purger);
        $this->invalidation = new GuaranteedOpinionSharedCacheInvalidation(new SharedCacheInvalidator($this->queue, new ResourceCacheInvalidationListener($this->createStub(ResourceCache::class))));
        $this->dispatcher()->addSubscriber($this->invalidation);
    }

    protected function tearDown(): void
    {
        if (isset($this->invalidation)) {
            $this->dispatcher()->removeSubscriber($this->invalidation);
        }

        ModuleConfigQuery::resetConfigCache();

        parent::tearDown();
    }

    public function testAPageThatReadsTheReviewsMayBeSharedAndCarriesTheirKeys(): void
    {
        /** @var SharedCacheKeyCollector $collector */
        $collector = $this->getService(SharedCacheKeyCollector::class);
        $collector->reset();

        try {
            $collector->record('/api/front/guaranteed_opinion/site_rating?locale=fr_FR');
            $collector->record('/api/front/guaranteed_opinion/site_reviews');
            $collector->record('/api/front/guaranteed_opinion/product_ratings?productIds[]=3');
            $collector->record('/api/front/guaranteed_opinion/product_reviews?productId=3');

            self::assertTrue($collector->isComplete());
            self::assertEqualsCanonicalizing(['guaranteed_opinion_site_reviews', 'guaranteed_opinion_product_reviews'], $collector->keys());
        } finally {
            $collector->reset();
        }
    }

    public function testAnImportedStoreReviewPurgesThePagesThatShowTheStoreReviews(): void
    {
        (new GuaranteedOpinionSiteReview())
            ->setSiteReviewId(987654321)
            ->setLocale('fr_FR')
            ->setRate('5')
            ->save();
        $this->queue->flush();

        self::assertSame([['guaranteed_opinion_site_reviews']], $this->purger->calls);
    }

    public function testASettingOfTheModulePurgesEveryPageThatShowsTheReviews(): void
    {
        GuaranteedOpinion::setConfigValue(GuaranteedOpinion::SITE_RATING_AVERAGE_CONFIG_KEY, '4.8', 'fr_FR');
        $this->queue->flush();

        self::assertCount(1, $this->purger->calls);
        self::assertEqualsCanonicalizing(['guaranteed_opinion_site_reviews', 'guaranteed_opinion_product_reviews'], $this->purger->calls[0]);
    }

    public function testTheEndOfAProductImportPurgesThePagesThatShowTheProductReviews(): void
    {
        $this->dispatcher()->dispatch(new ConsoleTerminateEvent(new Command('module:GuaranteedOpinion:GetProductReview'), new ArrayInput([]), new NullOutput(), Command::SUCCESS), ConsoleEvents::TERMINATE);
        $this->dispatcher()->dispatch(new ConsoleTerminateEvent(new Command('cache:clear'), new ArrayInput([]), new NullOutput(), Command::SUCCESS), ConsoleEvents::TERMINATE);
        $this->queue->flush();

        self::assertSame([['guaranteed_opinion_product_reviews']], $this->purger->calls);
    }

    private function dispatcher(): EventDispatcherInterface
    {
        /** @var EventDispatcherInterface $dispatcher */
        $dispatcher = $this->getService('event_dispatcher');

        return $dispatcher;
    }
}

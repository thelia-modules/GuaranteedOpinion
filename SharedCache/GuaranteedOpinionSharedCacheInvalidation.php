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

use GuaranteedOpinion\GuaranteedOpinion;
use Symfony\Component\Console\ConsoleEvents;
use Symfony\Component\Console\Event\ConsoleTerminateEvent;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Thelia\Core\SharedCache\SharedCacheInvalidator;
use Thelia\Model\ModuleConfig;
use Thelia\Model\ModuleConfigI18n;

/**
 * Purges the shared pages that show the reviews when they change: a review written, a rating or a
 * setting of the module saved (the store rating, its page and widgets are settings), and at the
 * end of an import, which also deletes the product reviews the service no longer returns with
 * one query, that no model event tells.
 */
final readonly class GuaranteedOpinionSharedCacheInvalidation implements EventSubscriberInterface
{
    public const IMPORTS = [
        'module:GuaranteedOpinion:GetSiteReview' => GuaranteedOpinionSharedCacheContributor::SITE_KEY,
        'module:GuaranteedOpinion:GetProductReview' => GuaranteedOpinionSharedCacheContributor::PRODUCT_KEY,
    ];

    /** The tables whose generated models dispatch `propel.post.save.<table>` and `propel.post.delete.<table>`, with the key they purge. */
    public const TABLES = [
        'guaranteed_opinion_site_review' => GuaranteedOpinionSharedCacheContributor::SITE_KEY,
        'guaranteed_opinion_product_review' => GuaranteedOpinionSharedCacheContributor::PRODUCT_KEY,
        'guaranteed_opinion_product_rating' => GuaranteedOpinionSharedCacheContributor::PRODUCT_KEY,
    ];

    public function __construct(private SharedCacheInvalidator $invalidator)
    {
    }

    public static function getSubscribedEvents(): array
    {
        $events = [
            // Before the core sends the purges of the command, at priority 0.
            ConsoleEvents::TERMINATE => ['onCommandEnd', 16],
            'propel.post.save.module_config' => ['onSettingWrite', -255],
            'propel.post.delete.module_config' => ['onSettingWrite', -255],
            'propel.post.save.module_config_i18n' => ['onSettingWrite', -255],
            'propel.post.delete.module_config_i18n' => ['onSettingWrite', -255],
        ];

        foreach (array_keys(self::TABLES) as $table) {
            $events['propel.post.save.'.$table] = ['onReviewWrite', -255];
            $events['propel.post.delete.'.$table] = ['onReviewWrite', -255];
        }

        return $events;
    }

    public function onReviewWrite(object $event, string $eventName): void
    {
        $table = substr($eventName, (int) strrpos($eventName, '.') + 1);

        if (isset(self::TABLES[$table])) {
            $this->invalidator->purge([self::TABLES[$table]]);
        }
    }

    public function onSettingWrite(object $event): void
    {
        $model = method_exists($event, 'getModel') ? $event->getModel() : null;
        $setting = $model instanceof ModuleConfigI18n ? $model->getModuleConfig() : $model;

        if (!$setting instanceof ModuleConfig || GuaranteedOpinion::getModuleCode() !== $setting->getModule()?->getCode()) {
            return;
        }

        $this->invalidator->purge([GuaranteedOpinionSharedCacheContributor::SITE_KEY, GuaranteedOpinionSharedCacheContributor::PRODUCT_KEY]);
    }

    public function onCommandEnd(ConsoleTerminateEvent $event): void
    {
        $key = self::IMPORTS[$event->getCommand()?->getName() ?? ''] ?? null;

        if (null !== $key) {
            $this->invalidator->purge([$key]);
        }
    }
}

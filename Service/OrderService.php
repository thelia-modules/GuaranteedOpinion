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

use GuaranteedOpinion\Event\GuaranteedOpinionEvents;
use GuaranteedOpinion\Event\ProductReviewEvent;
use GuaranteedOpinion\GuaranteedOpinion;
use GuaranteedOpinion\Model\GuaranteedOpinionOrderQueueQuery;
use Propel\Runtime\ActiveQuery\Criteria;
use Propel\Runtime\Exception\PropelException;
use Symfony\Contracts\EventDispatcher\EventDispatcherInterface;
use Thelia\Model\Lang;
use Thelia\Model\LangQuery;
use Thelia\Model\Order;
use Thelia\Model\OrderProduct;
use Thelia\Model\OrderQuery;
use Thelia\Model\ProductSaleElementsQuery;
use Thelia\Tools\URL;

/**
 * The queue holds the orders of every language; each language is sent with the key of its own account, so a batch
 * only takes the orders placed in that language and only its rows are marked as sent.
 */
class OrderService
{
    public const STATUS_PENDING = 0;
    public const STATUS_SENT = 1;

    public function __construct(
        protected EventDispatcherInterface $eventDispatcher,
    ) {
    }

    /**
     * The orders a run sends to the Guaranteed Reviews account of $locale: those placed in its language, and with the
     * default language of the shop those of every language that has no order key of its own (no account), described
     * in the default language. A language without a key of its own sends nothing: its orders go with the default one.
     *
     * @throws PropelException
     * @throws \RuntimeException when the language is unknown
     */
    public function prepareOrderBatch(string $locale): OrderBatch
    {
        $lang = LangQuery::create()->findOneByLocale($locale);

        if (null === $lang) {
            throw new \RuntimeException(\sprintf('Unknown language %s', $locale));
        }

        $languageIds = $this->languagesSentWith($lang);

        if ([] === $languageIds) {
            return new OrderBatch($locale, [], []);
        }

        $pendingRows = GuaranteedOpinionOrderQueueQuery::create()
            ->filterByTreatedAt(null, Criteria::ISNULL)
            ->filterByStatus(self::STATUS_PENDING)
            ->orderById()
            ->find();

        $orderIds = [];
        foreach ($pendingRows as $pendingRow) {
            $orderIds[] = $pendingRow->getOrderId();
        }

        if ([] === $orderIds) {
            return new OrderBatch($locale, [], []);
        }

        $ordersOfLanguage = [];
        foreach (OrderQuery::create()->filterById(array_values(array_unique($orderIds)), Criteria::IN)->filterByLangId($languageIds, Criteria::IN)->find() as $order) {
            $ordersOfLanguage[$order->getId()] = $order;
        }

        $jsonOrders = [];
        $queueIds = [];

        foreach ($pendingRows as $pendingRow) {
            $order = $ordersOfLanguage[$pendingRow->getOrderId()] ?? null;

            if (null === $order) {
                continue;
            }

            $queueIds[] = $pendingRow->getId();
            $jsonOrders[$order->getId()] ??= $this->orderToJsonObject($order, $locale);
        }

        return new OrderBatch($locale, array_values($jsonOrders), $queueIds);
    }

    /**
     * The default language of the shop, whose account receives the orders of the languages without one.
     */
    public function defaultLocale(): string
    {
        $default = LangQuery::create()->filterByByDefault(1)->orderById()->findOne() ?? LangQuery::create()->orderById()->findOne();

        return (string) ($default?->getLocale() ?? 'fr_FR');
    }

    /**
     * Whether the language has a Guaranteed Reviews account of its own: an order key, other than the one of the default
     * language (a language that shares the default key is the default account, its orders go with the default run).
     */
    public function hasOwnAccount(string $locale): bool
    {
        $key = self::orderKey($locale);

        if ('' === $key) {
            return false;
        }

        $defaultLocale = $this->defaultLocale();

        return $locale === $defaultLocale || $key !== self::orderKey($defaultLocale);
    }

    /**
     * @throws PropelException
     */
    public function setOrdersAsSend(OrderBatch $batch): void
    {
        if ([] === $batch->queueIds) {
            return;
        }

        $rows = GuaranteedOpinionOrderQueueQuery::create()
            ->filterById($batch->queueIds, Criteria::IN)
            ->filterByStatus(self::STATUS_PENDING)
            ->find();

        foreach ($rows as $row) {
            $row
                ->setTreatedAt(new \DateTime())
                ->setStatus(self::STATUS_SENT)
                ->save();
        }
    }

    /**
     * @return list<int> the languages whose orders the run of $lang sends
     */
    private function languagesSentWith(Lang $lang): array
    {
        if ($this->defaultLocale() !== $lang->getLocale()) {
            return $this->hasOwnAccount((string) $lang->getLocale()) ? [(int) $lang->getId()] : [];
        }

        $languageIds = [(int) $lang->getId()];

        foreach (LangQuery::create()->filterById($lang->getId(), Criteria::NOT_EQUAL)->find() as $other) {
            if (!$this->hasOwnAccount((string) $other->getLocale())) {
                $languageIds[] = (int) $other->getId();
            }
        }

        return $languageIds;
    }

    private static function orderKey(string $locale): string
    {
        return trim((string) GuaranteedOpinion::getConfigValue(GuaranteedOpinion::API_ORDER_CONFIG_KEY, null, $locale));
    }

    /**
     * @return array<string, mixed>
     *
     * @throws PropelException
     */
    private function orderToJsonObject(Order $order, string $locale): array
    {
        $jsonProduct = [];

        foreach ($order->getOrderProducts() as $orderProduct) {
            $product = $this->productToJsonObject($orderProduct, $locale);

            if ([] !== $product) {
                $jsonProduct[] = $product;
            }
        }

        $customer = $order->getCustomer();

        return [
            'id_order' => $order->getId(),
            'order_date' => $order->getCreatedAt()?->format('Y-m-d H:i:s'),
            'firstname' => $customer?->getFirstname(),
            'lastname' => $customer?->getLastname(),
            'email' => $customer?->getEmail(),
            'reference' => $order->getRef(),
            'products' => $jsonProduct,
        ];
    }

    /**
     * @return array<string, mixed>
     *
     * @throws PropelException
     */
    private function productToJsonObject(OrderProduct $orderProduct, string $locale): array
    {
        $pse = ProductSaleElementsQuery::create()->findOneById($orderProduct->getProductSaleElementsId());
        $product = $pse?->getProduct();

        if (null === $pse || null === $product) {
            return [];
        }

        $category = GuaranteedOpinionOrderQueueQuery::getCategoryByProductSaleElements($pse);
        $productReviewEvent = new ProductReviewEvent($product);
        $this->eventDispatcher->dispatch($productReviewEvent, GuaranteedOpinionEvents::SEND_ORDER_PRODUCT_EVENT);
        $url = GuaranteedOpinionOrderQueueQuery::getProductUrl($pse->getProductId(), $locale)?->getUrl();

        return [
            'id' => $productReviewEvent->getGuaranteedOpinionProductId(),
            'name' => $product->getRef(),
            'category_id' => $category?->getId(),
            'category_name' => $category?->getTitle(),
            'qty' => $orderProduct->getQuantity(),
            'unit_price' => $orderProduct->getPrice(),
            'mpn' => null,
            'ean13' => $pse->getEanCode(),
            'sku' => null,
            'upc' => null,
            'url' => $url ? URL::getInstance()->absoluteUrl($url) : null,
        ];
    }
}

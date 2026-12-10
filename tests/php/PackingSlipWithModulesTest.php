<?php

declare(strict_types=1);

namespace SilverShop\ShippingLabels\Tests;

use SilverShop\Checkout\OrderProcessor;
use SilverShop\Model\Order;
use SilverShop\Page\Product;
use SilverShop\ShippingLabels\PackingSlipService;
use SilverStripe\Control\Email\Email;
use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Core\Manifest\ModuleLoader;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\ORM\DataObject;
use SilverStripe\ORM\DB;

/**
 * The same as {@see PackingSlipTest} with the real optional modules. Each test is skipped when its module isn't installed.
 */
class PackingSlipWithModulesTest extends SapphireTest
{
    protected $usesDatabase = true;

    public function testBundleWithAChoice(): void
    {
        $this->requireModule('silvershop-suite/product-bundles');
        $bundle = \SilverShop\ProductBundles\Page\BundleProduct::create(['Title' => 'Breakfast set', 'BasePrice' => 40]);
        $bundle->write();
        $items = [];
        foreach (['Mug' => [2, false], 'Green tea' => [1, true], 'Coffee' => [1, true]] as $title => [$quantity, $optional]) {
            $items[$title] = \SilverShop\ProductBundles\Model\BundleItem::create([
                'BundleID' => $bundle->ID,
                'ProductID' => $this->product($title, ['InternalItemID' => 'SKU-' . $title])->ID,
                'Quantity' => $quantity,
                'Optional' => $optional,
            ]);
            $items[$title]->write();
        }
        $bundle->publishRecursive();
        $order = $this->place($bundle, 2, ['SelectedItemIDs' => [$items['Green tea']->ID]]);

        $sold = ['Breakfast set', 'Bundle: take the products below. The numbers are totals.', '2',
            'Green tea', 'SKU SKU-Green tea', '1 in each bundle', '2', 'Mug', 'SKU SKU-Mug', '2 in each bundle', '4'];
        $this->assertSame($sold, $this->products($order));

        // The order keeps its own record of what was sold.
        $items['Mug']->Product()->doArchive();
        $items['Mug']->delete();
        $bundle->doArchive();
        $this->assertSame($sold, $this->products($this->reload($order)));

        // An order from before product-bundles 1.2 has no record, and what is in the bundle now proves nothing.
        DB::query('UPDATE "SilverShop_BundleOrderItem" SET "PlacedContents" = NULL');
        $this->assertStringContainsString(
            'This order does not say everything',
            implode(' ', $this->products($this->reload($order)))
        );
    }

    public function testEngravedProduct(): void
    {
        $this->requireModule('silvershop-suite/personalisation');
        $order = $this->place($this->product('Pen'), 1, [
            'PersonalisationHash' => md5('x'),
            'PersonalisationData' => '[{"key":"pf1","label":"Name","type":"Text","value":"Zoë & Łukasz"}]',
        ]);

        $this->assertSame(['Pen', 'Name: Zoë & Łukasz', '1'], $this->products($order));
    }

    public function testProductSoldByMeasure(): void
    {
        $this->requireModule('silvershop-suite/decimal-quantity');
        $carpet = $this->product('Carpet', ['QuantityIsDecimal' => true, 'QuantityUnit' => 'm²', 'QuantityPrecision' => 3]);

        $this->assertMatchesRegularExpression(
            '/^2[.,]375 m²$/u',
            $this->products($this->place($carpet, 3, ['QuantityDecimal' => 2.375]))[1]
        );
    }

    public function testGiftWrapping(): void
    {
        $this->requireModule('silvershop-suite/gift-wrap');
        $option = \SilverShop\GiftWrap\Model\GiftWrapOption::create(['Title' => 'Gold paper', 'Price' => 3.45, 'Active' => true]);
        $option->write();
        $order = $this->place(
            $this->product('Pen'),
            1,
            [],
            ['IsGift' => true, 'GiftWrapOptionID' => $option->ID, 'GiftMessage' => 'With love']
        );
        $this->assertStringContainsString('Gift wrapping (Gold paper)', $this->slip($order));
        $this->assertStringContainsString('With love', $this->slip($order));
        $this->assertDoesNotMatchRegularExpression('/3[.,]45/', $this->slip($order), 'no prices');

        // No longer for sale, but this customer has it.
        $option->Active = false;
        $option->write();
        $this->assertStringContainsString('Gift wrapping (Gold paper)', $this->slip($this->reload($order)));
    }

    public function testChosenTime(): void
    {
        $this->requireModule('silvershop-suite/delivery-scheduling');
        $order = $this->place($this->product('Pen'), 1, [], ['RequestedDate' => '2026-12-18']);

        $this->assertStringContainsString('18 December 2026', $this->slip($order));
    }

    public function testPickup(): void
    {
        $this->requireModule('silvershop-suite/click-and-collect');
        $method = \SilverShop\ClickAndCollect\Model\PickupShippingMethod::create(['Name' => 'Pick up', 'Enabled' => true]);
        $method->write();
        $order = $this->place($this->product('Pen'), 1, [], ['FirstName' => 'Anna', 'ShippingMethodID' => $method->ID]);

        $this->assertMatchesRegularExpression('#Customer picks up</h3>\s*Anna#', $this->slip($order));
        $this->assertStringNotContainsString('Ship to', $this->slip($order));
    }

    private function requireModule(string $name): void
    {
        if (!ModuleLoader::inst()->getManifest()->moduleExists($name)) {
            $this->markTestSkipped($name . ' is not installed');
        }
    }

    private function slip(Order $order): string
    {
        return Injector::inst()->get(PackingSlipService::class)->html($order);
    }

    /**
     * @return list<string> the texts in the list of products
     */
    private function products(Order $order): array
    {
        $list = (string) preg_replace('#^.*<tbody>|</tbody>.*$#s', '', $this->slip($order));
        $texts = explode("\n", strip_tags(str_replace('</div>', "\n", $list)));

        return array_values(array_filter(array_map(
            static fn (string $text): string => html_entity_decode(trim($text)),
            $texts
        ), 'strlen'));
    }

    /**
     * @param array<string, mixed> $fields
     */
    private function product(string $title, array $fields = []): Product
    {
        $product = Product::create(['Title' => $title, 'BasePrice' => 10] + $fields);
        $product->write();
        $product->publishRecursive();

        return $product;
    }

    /**
     * @param array<string, mixed> $itemFields
     * @param array<string, mixed> $orderFields
     */
    private function place(Product $product, int $quantity, array $itemFields = [], array $orderFields = []): Order
    {
        Config::modify()->set(Email::class, 'admin_email', 'shop@example.com');
        $order = Order::create(['Email' => 'customer@example.com'] + $orderFields);
        $order->write();
        $item = $product->createItem($quantity, $itemFields);
        $item->OrderID = $order->ID;
        $item->write();
        $processor = OrderProcessor::create($order);
        $this->assertTrue($processor->placeOrder(), (string) $processor->getError());

        return $this->reload($order);
    }

    private function reload(Order $order): Order
    {
        DataObject::flush_and_destroy_cache();

        return Order::get()->byID($order->ID);
    }
}

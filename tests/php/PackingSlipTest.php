<?php

declare(strict_types=1);

namespace SilverShop\ShippingLabels\Tests;

use DOMDocument;
use DOMXPath;
use SilverShop\Checkout\OrderProcessor;
use SilverShop\Model\Order;
use SilverShop\Model\OrderItem;
use SilverShop\Model\Variation\AttributeType;
use SilverShop\Model\Variation\AttributeValue;
use SilverShop\Model\Variation\Variation;
use SilverShop\ORM\FieldType\ShopCurrency;
use SilverShop\Page\Product;
use SilverShop\ShippingLabels\PackingSlipService;
use SilverStripe\Control\Email\Email;
use SilverStripe\Core\Config\Config;
use SilverStripe\Core\Injector\Injector;
use SilverStripe\Dev\SapphireTest;
use SilverStripe\ORM\DataObject;

/**
 * Whoever packs from the slip packs the right thing. The order items of optional modules are stand-ins here;
 * {@see PackingSlipWithModulesTest} has the real ones.
 */
class PackingSlipTest extends SapphireTest
{
    protected $usesDatabase = true;

    protected static $extra_dataobjects = [TestDetailedOrderItem::class, TestBundleOrderItem::class];

    protected function setUp(): void
    {
        parent::setUp();
        Config::modify()->set(Email::class, 'admin_email', 'shop@example.com');
        Config::modify()->set(ShopCurrency::class, 'decimal_delimiter', ',');
    }

    public function testPlainProduct(): void
    {
        $order = $this->place($this->product()->createItem(3));

        $this->assertSame([['Test product SKU PLAIN', '3']], $this->rows($order));
        $this->assertDoesNotMatchRegularExpression('/17[.,]35|52[.,]05/', $this->slip($order), 'no prices');
    }

    public function testVariationHasItsOptionsAndItsOwnSku(): void
    {
        $this->assertSame(
            [['T-shirt Size:L, Colour:Red SKU SHIRT-L-RED', '1']],
            $this->rows($this->place($this->variation()->createItem(1)))
        );
    }

    public function testBundleCountsWhatToTake(): void
    {
        $order = $this->place($this->item(TestBundleOrderItem::class, 2, ['PlacedContents' => json_encode([
            ['Title' => 'Green tea', 'Quantity' => 1, 'SKU' => 'TEA'],
            ['Title' => 'Mug <L>', 'Quantity' => 2, 'SKU' => 'MUG'],
        ])]));

        $this->assertSame([
            ['Test product SKU PLAIN Bundle: take the products below. The numbers are totals.', '2'],
            ['Green tea SKU TEA 1 in each bundle', '2'],
            ['Mug <L> SKU MUG 2 in each bundle', '4'],
        ], $this->rows($order));
    }

    public function testOneBundle(): void
    {
        $order = $this->place($this->item(TestBundleOrderItem::class, 1, ['PlacedContents' => json_encode([
            ['Title' => 'Mug', 'Quantity' => 2, 'SKU' => ''],
        ])]));

        $this->assertSame(['Mug', '2'], $this->rows($order)[1]);
    }

    public function testLongBundleIsNamedOnEveryRow(): void
    {
        $part = ['Title' => 'Mug', 'Quantity' => 1, 'SKU' => ''];
        $short = $this->item(TestBundleOrderItem::class, 1, ['PlacedContents' => json_encode(array_fill(0, 12, $part))]);
        $long = $this->item(TestBundleOrderItem::class, 1, ['PlacedContents' => json_encode(array_fill(0, 13, $part))]);

        $this->assertSame(['Mug', '1'], $this->rows($this->place($short))[12]);
        $this->assertSame(['Mug Test product', '1'], $this->rows($this->place($long))[13]);
    }

    public function testBundleWithoutARecordSaysSo(): void
    {
        $warning = 'This order does not say everything that was in the bundle. Check the contents before packing.';
        $known = $this->place($this->item(TestBundleOrderItem::class, 2, [
            'StillKnown' => json_encode([['Title' => 'Green tea', 'Quantity' => 1, 'SKU' => 'TEA']]),
        ]));
        $unknown = $this->place($this->item(TestBundleOrderItem::class, 2));

        $this->assertStringContainsString($warning, $this->rows($known)[0][0]);
        $this->assertSame(['Green tea SKU TEA 1 in each bundle', '2'], $this->rows($known)[1]);
        $this->assertSame([['Test product SKU PLAIN ' . $warning, '2']], $this->rows($unknown));
    }

    public function testEngravingIsThereAndEscaped(): void
    {
        $order = $this->place(
            $this->item(TestDetailedOrderItem::class, 1, ['Engraving' => '<script>x</script> Zoë & Łukasz'])
        );

        $this->assertSame(
            [['Test product SKU PLAIN Name: <script>x</script> Zoë & Łukasz', '1']],
            $this->rows($order)
        );
        $this->assertStringNotContainsString('<script>', $this->slip($order));
    }

    public function testSoldByMeasure(): void
    {
        $order = $this->place($this->item(TestDetailedOrderItem::class, 3, ['Measure' => 2.375]));
        $this->assertSame('2,375 m²', $this->rows($order)[0][1]);

        // As in the prices of the shop, whatever that is.
        Config::modify()->set(ShopCurrency::class, 'decimal_delimiter', '.');
        $this->assertSame('2.375 m²', $this->rows($order)[0][1]);
    }

    public function testAfterTheShopChangedOrDeletedTheProduct(): void
    {
        $variation = $this->variation();
        $order = $this->place($variation->createItem(1));
        $sold = [['T-shirt Size:L, Colour:Red SKU SHIRT-L-RED', '1']];

        $product = $variation->Product();
        $product->Title = 'Something else';
        $product->write();
        $product->publishRecursive();
        $variation->InternalItemID = 'OTHER';
        $variation->write();
        $variation->publishRecursive();
        $this->assertSame($sold, $this->rows($this->reload($order)));

        $product->doArchive();
        $this->assertSame($sold, $this->rows($this->reload($order)));
    }

    public function testNoteAndGiftAreEscaped(): void
    {
        $order = $this->place($this->product()->createItem(1));
        $this->assertStringNotContainsString('class="box"', $this->slip($order));

        $order->Notes = "Back door <b>please</b>\nThe bell is broken";
        $order->IsGift = true;
        $order->GiftTo = 'Opa & Oma';
        $order->GiftMessage = 'With <i>love</i>';
        $slip = $this->slip($order);

        $this->assertMatchesRegularExpression(
            '#Back door &lt;b&gt;please&lt;/b&gt;<br ?/?>\s*The bell is broken#',
            $slip
        );
        $this->assertStringContainsString('Opa &amp; Oma', $slip);
        $this->assertStringContainsString('With &lt;i&gt;love&lt;/i&gt;', $slip);
    }

    public function testLongTextsMakeAPdf(): void
    {
        $order = $this->place($this->item(
            TestDetailedOrderItem::class,
            1,
            ['Engraving' => str_repeat('W', 500) . str_repeat(' ever', 200)]
        ));
        $order->Notes = str_repeat('A long note. ', 500);

        $this->assertStringStartsWith('%PDF', Injector::inst()->get(PackingSlipService::class)->pdf($order));
    }

    private function slip(Order $order): string
    {
        return Injector::inst()->get(PackingSlipService::class)->html($order);
    }

    /**
     * @return list<list<string>> the text in each cell of the list of products
     */
    private function rows(Order $order): array
    {
        $document = new DOMDocument();
        $document->loadHTML($this->slip($order), LIBXML_NOERROR);
        $xpath = new DOMXPath($document);
        $rows = [];
        foreach ($xpath->query('//table[@class="items"]/tbody/tr') as $row) {
            $cells = [];
            foreach ($xpath->query('td', $row) as $cell) {
                $cells[] = trim((string) preg_replace('/\s+/u', ' ', $cell->textContent));
            }
            $rows[] = $cells;
        }

        return $rows;
    }

    private function product(string $title = 'Test product', string $sku = 'PLAIN'): Product
    {
        $product = Product::create(['Title' => $title, 'InternalItemID' => $sku, 'BasePrice' => 17.35]);
        $product->write();
        $product->publishRecursive();

        return $product;
    }

    private function variation(): Variation
    {
        $product = $this->product('T-shirt', 'SHIRT-PARENT');
        $variation = Variation::create(['ProductID' => $product->ID, 'InternalItemID' => 'SHIRT-L-RED', 'Price' => 10]);
        $variation->write();
        foreach (['Size' => 'L', 'Colour' => 'Red'] as $name => $value) {
            $type = AttributeType::create(['Name' => $name, 'Label' => $name]);
            $type->write();
            $product->VariationAttributeTypes()->add($type);
            $attribute = AttributeValue::create(['Value' => $value, 'TypeID' => $type->ID]);
            $attribute->write();
            $variation->AttributeValues()->add($attribute);
        }
        $variation->publishRecursive();

        return $variation;
    }

    /**
     * @param class-string<OrderItem> $class
     * @param array<string, mixed> $fields
     */
    private function item(string $class, int $quantity, array $fields = []): OrderItem
    {
        return $class::create(['ProductID' => $this->product()->ID, 'Quantity' => $quantity] + $fields);
    }

    private function place(OrderItem $item): Order
    {
        $order = Order::create(['Email' => 'customer@example.com']);
        $order->write();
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

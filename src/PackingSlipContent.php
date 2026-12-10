<?php

declare(strict_types=1);

namespace SilverShop\ShippingLabels;

use SilverShop\Model\Order;
use SilverShop\Model\OrderItem;
use SilverShop\ORM\FieldType\ShopCurrency;
use SilverStripe\Core\Injector\Injectable;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;
use SilverStripe\ORM\DataObject;

/**
 * What the packing slip tells the person who packs: which product, how many of it, and what has to be done with it. The
 * details come from core and from modules a shop may or may not have, so those are only asked when they are there.
 */
class PackingSlipContent
{
    use Injectable;

    /** A bundle with more products than this may not fit on one page. */
    private const LONG_BUNDLE = 12;

    /**
     * The order's lines, for the slip's template:
     *  - Title, SKU (of the variation, when there is one) and Quantity (text, with the unit if it has one);
     *  - Options: size, colour and such. Empty for a bundle, which has Parts instead;
     *  - Personalisation: what the customer had put on it, as Label and Value;
     *  - Parts: the products in a bundle, as Title, SKU, Quantity (to take for the whole line), PerBundle, and for a long
     *    bundle its name as InBundle;
     *  - PartsIncomplete: the order doesn't say everything that was in the bundle.
     *
     * @return ArrayList<ArrayData>
     */
    public function lines(Order $order): ArrayList
    {
        $lines = ArrayList::create();
        foreach ($order->Items() as $item) {
            $parts = $this->parts($item);
            $incomplete = $this->hasUnknownParts($item, $order);
            $buyable = $item->Buyable();

            $lines->push(ArrayData::create([
                'Title' => (string) $item->getTableTitle(),
                'SKU' => $buyable instanceof DataObject ? (string) $buyable->getField('InternalItemID') : '',
                'Quantity' => $this->quantity($item),
                'Options' => !$parts->exists() && !$incomplete && $item->hasMethod('SubTitle')
                    ? (string) $item->SubTitle()
                    : '',
                'Personalisation' => $item->hasMethod('PersonalisationSummary') ? $item->PersonalisationSummary() : null,
                'Parts' => $parts,
                'PartsIncomplete' => $incomplete,
            ]));
        }

        return $lines;
    }

    /**
     * The chosen gift wrapping in words (silvershop-suite/gift-wrap). Also when the shop no longer offers it: this
     * customer chose it.
     */
    public function giftWrapping(Order $order): string
    {
        if (!$order->hasMethod('GiftWrapLabel') || !$order->IsGift || !$order->GiftWrapOptionID) {
            return '';
        }

        $label = (string) $order->GiftWrapLabel();
        $name = $order->hasMethod('GiftWrapOption') ? trim((string) $order->GiftWrapOption()->Title) : '';

        return $name === '' || mb_stripos($label, $name) !== false ? $label : sprintf('%s (%s)', $label, $name);
    }

    /**
     * The products in a bundle (silvershop-suite/product-bundles 1.2 or newer), counted for all the bundles on the line:
     * two sets with two mugs each are four mugs to take.
     *
     * @return ArrayList<ArrayData>
     */
    private function parts(OrderItem $item): ArrayList
    {
        $parts = ArrayList::create();
        if (!$item->hasMethod('LineContents')) {
            return $parts;
        }

        $bundles = (int) $item->Quantity;
        $contents = $item->LineContents();
        // Short bundles stay on one page. A long one can go on to the next page, where its name isn't in sight.
        $bundleTitle = $contents->count() > self::LONG_BUNDLE ? (string) $item->getTableTitle() : '';
        foreach ($contents as $part) {
            $parts->push(ArrayData::create([
                'Title' => (string) $part->Title,
                'SKU' => (string) $part->SKU,
                'Quantity' => (int) $part->Quantity * $bundles,
                // Only where it explains the total.
                'PerBundle' => $bundles > 1 ? (int) $part->Quantity : 0,
                'InBundle' => $bundleTitle,
            ]));
        }

        return $parts;
    }

    /**
     * An order from before product-bundles 1.2 has no record of its contents, only of the choices that are still known.
     */
    private function hasUnknownParts(OrderItem $item, Order $order): bool
    {
        return $item->hasMethod('LineContents')
            && $item->hasField('PlacedContents')
            && !$order->IsCart()
            && (string) $item->getField('PlacedContents') === '';
    }

    /**
     * "3", or "2,375 m²" for a product sold by measure (silvershop-suite/decimal-quantity).
     */
    private function quantity(OrderItem $item): string
    {
        $number = rtrim(rtrim(number_format((float) $item->Quantity, 4, '.', ''), '0'), '.');
        $isMeasured = $item->hasMethod('isDecimalLine') && $item->isDecimalLine();
        $unit = $isMeasured && $item->hasMethod('DecimalQuantityUnit') ? (string) $item->DecimalQuantityUnit() : '';

        return trim(str_replace('.', $this->decimalSign(), $number) . ' ' . $unit);
    }

    /**
     * The one in the shop's prices. Taken from a price, because where it comes from differs: core has a setting for it,
     * silvershop-suite/currency-format follows the language.
     */
    private function decimalSign(): string
    {
        $price = ShopCurrency::create()->setValue(1.5)->Nice();

        return preg_match('/1(\D)5/u', $price, $match)
            ? $match[1]
            : (string) ShopCurrency::config()->get('decimal_delimiter');
    }
}

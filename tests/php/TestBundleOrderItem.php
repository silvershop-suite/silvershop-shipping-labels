<?php

declare(strict_types=1);

namespace SilverShop\ShippingLabels\Tests;

use SilverShop\Model\Product\OrderItem;
use SilverStripe\Dev\TestOnly;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;

/**
 * Says what the order item of product-bundles says, without that module.
 *
 * @property ?string $PlacedContents
 * @property ?string $StillKnown what LineContents() has for an order without a record
 */
class TestBundleOrderItem extends OrderItem implements TestOnly
{
    private static string $table_name = 'ShippingLabelsTest_BundleOrderItem';

    private static array $db = [
        'PlacedContents' => 'Text',
        'StillKnown' => 'Text',
    ];

    public function LineContents(): ArrayList
    {
        $list = ArrayList::create();
        foreach ((array) json_decode((string) ($this->PlacedContents ?: $this->StillKnown), true) as $part) {
            $list->push(ArrayData::create($part));
        }

        return $list;
    }

    public function SubTitle(): string
    {
        return 'The contents in one line';
    }
}

<?php

declare(strict_types=1);

namespace SilverShop\ShippingLabels\Tests;

use SilverShop\Model\Product\OrderItem;
use SilverStripe\Dev\TestOnly;
use SilverStripe\Model\ArrayData;
use SilverStripe\Model\List\ArrayList;

/**
 * Says what the order items of personalisation and decimal-quantity say, without those modules.
 *
 * @property ?string $Engraving
 * @property float $Measure
 */
class TestDetailedOrderItem extends OrderItem implements TestOnly
{
    private static string $table_name = 'ShippingLabelsTest_DetailedOrderItem';

    private static array $db = [
        'Engraving' => 'Text',
        'Measure' => 'Decimal(12,4)',
    ];

    public function PersonalisationSummary(): ArrayList
    {
        $list = ArrayList::create();
        if ($this->Engraving) {
            $list->push(ArrayData::create(['Label' => 'Name', 'Value' => $this->Engraving, 'Type' => 'Text']));
        }

        return $list;
    }

    public function isDecimalLine(): bool
    {
        return (float) $this->getField('Measure') > 0;
    }

    public function getQuantity(): float|int
    {
        return $this->isDecimalLine() ? (float) $this->getField('Measure') : (int) $this->getField('Quantity');
    }

    public function DecimalQuantityUnit(): string
    {
        return 'm²';
    }
}

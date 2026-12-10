# SilverShop Shipping Labels

Carrier-connected **shipping label** generation for [SilverShop](https://github.com/silvershop/silvershop-core), with a
pluggable **provider** layer so multiple shipping services can be connected.

SilverShop can calculate shipping *cost* (`silvershop/shipping`) but has no way to create the label you stick on the
parcel. This module adds that: a `ShippingLabel` record per order (carrier, tracking, status, and the label PDF), a
provider interface that carriers/aggregators implement, and CMS actions to create and print labels.

## What it adds

- A **`ShippingLabelProvider`** interface + a config-driven **`ProviderRegistry`**, so providers plug in without code
  changes and are selectable per order.
- A **Manual** provider (built in): record a tracking number / upload a label PDF for a shipment created out-of-band.
- A **`ShippingLabel`** model (immutable; stores the PDF as a `File`) — `Order has_many ShippingLabels`.
- **Settings → Shop → Shipping labels**: the default provider + the shop's **sender / return address**.
- CMS actions to create and print a label (single label per order; bulk/batch printing is planned).
- A **packing slip** (PDF, no prices) for each order, see below.

Carrier adapters ship as separate packages, e.g. **`silvershop-suite/shipping-myparcel`** (MyParcel → PostNL/DHL). Add more
by implementing `ShippingLabelProvider` and registering it:

```yaml
SilverShop\ShippingLabels\Provider\ProviderRegistry:
  providers:
    myparcel: 'SilverShop\ShippingMyParcel\MyParcelProvider'
```

## Installation

```bash
composer require silvershop-suite/shipping-labels
```

Then run `dev/build?flush=all`. Provider **API keys come from the environment** (`.env`), never from config/SiteConfig.

## Usage

```php
// Create a label for an order with the default provider (or pass a provider name).
$label = $order->createShippingLabel();                     // default provider
$label = $order->createShippingLabel('manual', ['TrackingNumber' => '3STBJG...']);

$order->getTrackingNumber();      // '' or the primary label's tracking number
$order->ShippingLabels();         // all labels for the order
```

## Packing slip

For the person who packs: each line has the size and colour, the SKU (of the variation, if there is one) and the quantity.
The slip also shows the order's note. With these modules it shows more; none of them is required:

| Module | On the slip |
| --- | --- |
| `silvershop-suite/product-bundles` 1.2 or newer | The products in a bundle as rows of their own, with the total to take: 4 mugs for 2 bundles with 2 mugs each |
| `silvershop-suite/personalisation` | The engraving or other text |
| `silvershop-suite/decimal-quantity` | The quantity with its unit, such as 2.375 m² |
| `silvershop-suite/gift-wrap` | The wrapping, the names and the message |
| `silvershop-suite/delivery-scheduling` | The chosen time |
| `silvershop-suite/click-and-collect` | That the customer picks it up, and where, instead of the address |

To change the slip, copy `templates/SilverShop/ShippingLabels/PackingSlip.ss` to the same path in your project or theme. The
order is in scope, so a copy from before version 1.2 with `<% loop $Items %>` keeps working, without the details. Loop over
`$PackingLines` to have them; `PackingSlipContent::lines()` says what is in it.

## Licence

BSD-3-Clause.

## Credits

Built and maintained by **Remy Vaartjes** (<remy@xd.nl>) — part of the **SilverShop-Suite**.

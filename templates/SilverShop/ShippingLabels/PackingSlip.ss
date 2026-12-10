<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <style>
        body { font-family: "DejaVu Sans", sans-serif; font-size: 12px; color: #222; }
        h1 { font-size: 20px; margin: 0 0 2px; }
        .meta { color: #666; margin-bottom: 20px; }
        table.addresses { width: 100%; margin-bottom: 22px; }
        table.addresses td { vertical-align: top; width: 50%; }
        h3 { font-size: 10px; text-transform: uppercase; color: #888; margin: 0 0 4px; letter-spacing: .5px; }
        table.items { width: 100%; border-collapse: collapse; }
        table.items th { text-align: left; border-bottom: 2px solid #333; padding: 6px 4px; font-size: 10px; text-transform: uppercase; }
        table.items td { border-bottom: 1px solid #ddd; padding: 6px 4px; vertical-align: top; overflow-wrap: anywhere; }
        table.items .qty { text-align: right; width: 90px; white-space: nowrap; }
        table.items td.qty { font-size: 15px; font-weight: bold; }
        .title { font-weight: bold; }
        .small { font-size: 10px; color: #444; }
        .box { border: 1px solid #333; padding: 6px 8px; margin-bottom: 14px; overflow-wrap: anywhere; }
        .box p { margin: 0; }
        .personalisation { border: 1px solid #333; padding: 3px 6px; margin: 4px 0 2px; }
        /* A bundle: its own number is not something to take, so that is small. Its products stay with it on
           one page, unless there are many. */
        table.items tr.bundle td { border-bottom-color: #fff; }
        table.items tr.bundle td.qty { font-size: 12px; font-weight: normal; }
        table.items tr.part td.name { padding-left: 24px; }
        table.items tr.keep { page-break-after: avoid; }
    </style>
</head>
<body>
    <h1><%t SilverShop\ShippingLabels\PackingSlip.TITLE 'Packing slip' %></h1>
    <div class="meta">$Reference<% if $Placed %> &middot; $Placed.Nice<% end_if %></div>

    <table class="addresses">
        <tr>
            <td>
                <h3><%t SilverShop\ShippingLabels\PackingSlip.FROM 'From' %></h3>
                <% with $SiteConfig %>
                    $LabelSenderName<br>
                    $LabelSenderAddressHTML
                <% end_with %>
            </td>
            <td>
                <% if $IsPickup %>
                <h3><%t SilverShop\ShippingLabels\PackingSlip.PICKUP 'Customer picks up' %></h3>
                $Name<br>
                $PickupLocationSummary.RAW
                <% else %>
                <h3><%t SilverShop\ShippingLabels\PackingSlip.SHIPTO 'Ship to' %></h3>
                <% with $ShippingAddress %>
                    $Name<br>
                    <% if $Company %>$Company<br><% end_if %>
                    $Address<br>
                    <% if $AddressLine2 %>$AddressLine2<br><% end_if %>
                    $PostalCode $City<br>
                    <% if $State %>$State<br><% end_if %>
                    $Country
                <% end_with %>
                <% end_if %>
            </td>
        </tr>
    </table>

    <% if $SelectedWindowSummary %>
    <div class="box">
        <h3><%t SilverShop\ShippingLabels\PackingSlip.MOMENT 'Chosen time' %></h3>
        <p>$SelectedWindowSummary</p>
    </div>
    <% end_if %>
    <% if $Notes %>
    <div class="box">
        <h3><%t SilverShop\ShippingLabels\PackingSlip.NOTE 'Note with this order' %></h3>
        <p>$Notes</p>
    </div>
    <% end_if %>
    <% if $IsGift %>
    <div class="box">
        <h3><%t SilverShop\ShippingLabels\PackingSlip.GIFT 'This is a gift' %></h3>
        <% if $GiftWrapping %><p class="title">$GiftWrapping</p><% end_if %>
        <% if $GiftTo %><p><%t SilverShop\ShippingLabels\PackingSlip.GIFTTO 'To' %>: $GiftTo</p><% end_if %>
        <% if $GiftFrom %><p><%t SilverShop\ShippingLabels\PackingSlip.GIFTFROM 'From' %>: $GiftFrom</p><% end_if %>
        <% if $GiftMessage %><p><%t SilverShop\ShippingLabels\PackingSlip.GIFTMESSAGE 'Message' %>: $GiftMessage</p><% end_if %>
    </div>
    <% end_if %>

    <table class="items">
        <thead>
            <tr>
                <th><%t SilverShop\ShippingLabels\PackingSlip.PRODUCT 'Product' %></th>
                <th class="qty"><%t SilverShop\ShippingLabels\PackingSlip.QTY 'Qty' %></th>
            </tr>
        </thead>
        <tbody>
            <% loop $PackingLines %>
                <tr<% if $Parts %> class="bundle keep"<% end_if %>>
                    <td>
                        <div class="title">$Title</div>
                        <% if $Options %><div>$Options</div><% end_if %>
                        <% if $SKU %><div class="small"><%t SilverShop\ShippingLabels\PackingSlip.SKU 'SKU' %> $SKU</div><% end_if %>
                        <% if $Personalisation %>
                        <div class="personalisation">
                            <% loop $Personalisation %><div>$Label: <strong>$Value</strong></div><% end_loop %>
                        </div>
                        <% end_if %>
                        <% if $PartsIncomplete %><div class="personalisation"><%t SilverShop\ShippingLabels\PackingSlip.INCOMPLETE 'This order does not say everything that was in the bundle. Check the contents before packing.' %></div><% end_if %>
                        <% if $Parts %><div class="small"><%t SilverShop\ShippingLabels\PackingSlip.BUNDLE 'Bundle: take the products below. The numbers are totals.' %></div><% end_if %>
                    </td>
                    <td class="qty">$Quantity</td>
                </tr>
                <% loop $Parts %>
                <tr class="part<% if not $IsLast && not $InBundle %> keep<% end_if %>">
                    <td class="name">
                        <div class="title">$Title</div>
                        <% if $SKU %><div class="small"><%t SilverShop\ShippingLabels\PackingSlip.SKU 'SKU' %> $SKU</div><% end_if %>
                        <% if $InBundle %><div class="small">$InBundle</div><% end_if %>
                        <% if $PerBundle %><div class="small"><%t SilverShop\ShippingLabels\PackingSlip.PERBUNDLE '{count} in each bundle' count=$PerBundle %></div><% end_if %>
                    </td>
                    <td class="qty">$Quantity</td>
                </tr>
                <% end_loop %>
            <% end_loop %>
        </tbody>
    </table>
</body>
</html>

# All Orders Report

Free Magento 2 extension by [Slova](https://slova.tech) · `slova/module-all-orders-report` · Magento Open Source and Adobe Commerce 2.4.8 and 2.4.9 · PHP 8.3 – 8.5 · MIT

All Orders Report adds one page to the Admin, **Reports → Sales → All Orders**, that tells you what your store sold in any date range: how many orders, how many units, the products and the shipping without VAT, the VAT, the total, the discounts given, what has been paid and what has been refunded. It counts **every order status**, including orders that are not invoiced yet, and it reads the orders directly, so the figures are right the moment an order is placed. Group them per day, month or year, and see the same figures per order status, per payment method and, if you sell on marketplaces, per sales channel. Export to CSV or Excel. No account, no external service, nothing on the storefront.

![Reports → Sales → All Orders, per month](docs/images/by-month.png)

## Why

Magento's own *Reports → Sales → Orders* leaves out orders in the `new` and `pending_payment` states
(`o.state NOT IN (pending_payment, new)` in `Magento\Sales\Model\ResourceModel\Report\Order\Createdat`):
cash-on-delivery orders that are not invoiced yet and card orders waiting for payment never show up. It also
reads aggregated tables that are only as fresh as the last *Refresh Statistics*. This report has neither limit.

## Installation

```sh
composer require slova/module-all-orders-report
bin/magento module:enable Slova_SalesReport
bin/magento setup:upgrade
bin/magento setup:di:compile                  # production mode
bin/magento setup:static-content:deploy       # production mode
bin/magento cache:flush
```

The package is `slova/module-all-orders-report`; the Magento module inside it is `Slova_SalesReport`.
Nothing to configure: open **Reports → Sales → All Orders**.

## What it does

- **Every order, any date range**, with quick ranges: Today, Last 7 days, This month, Last month, This year, Last year.
- **Per day, per month or per year**, empty periods shown as zero rows, and a totals row.
- **Per status and per payment method** for the same range.
- **Per sales channel**: your own website and each marketplace whose orders are imported into Magento (see [Sales channels](#sales-channels)).
- **Net figures that add up** on every row: products without VAT (after discounts) + shipping without VAT + VAT = total, whether catalog prices include VAT or not.
- **Canceled orders out by default**, one tick away. Only statuses your orders actually have are listed.
- **Store-local days**, daylight saving changes included; a store view filter when there is more than one.
- **CSV and Excel export** of what you are looking at.
- **Own ACL resource** `Slova_SalesReport::all_orders` (*Reports → Sales → All Orders (Slova)*).

![The filter](docs/images/filters.png)

## The columns

| Column | Meaning |
|---|---|
| Order count | Orders placed |
| Units | Units ordered |
| Products excl. VAT | Products after discounts, without VAT |
| Shipping excl. VAT | Shipping after shipping discounts, without VAT |
| VAT | VAT on products and shipping |
| Total | Grand total: products + shipping + VAT |
| Discounts excl. VAT | Discounts given, without VAT (already taken off the products) |
| Paid so far | `total_paid` (invoiced as paid) |
| Refunded amount | `total_refunded` (credit memos) |

How the net figures are computed, from `sales_order` in the base currency:

- shipping excl. VAT = shipping amount − shipping discount + the VAT hidden in that discount
- products excl. VAT = grand total − VAT − shipping excl. VAT
- discounts excl. VAT = discount amount − the VAT hidden in it (Magento's *discount tax compensation*)

![Per day, October: the daylight saving change on the 25th](docs/images/by-day.png)

![Per status](docs/images/by-status.png)

## Sales channels

When your store sells on marketplaces and imports their orders into Magento, a **By channel** table splits the range into your own website and each marketplace. Marketplace connectors give imported orders a payment method of their own, so the channel is read from the order's payment method: every method not mapped to a marketplace counts as your own website.

Trendyol (`slova_trendyol`) and eMAG (`slova_emag`), from Slova's connectors, are mapped already. The table appears once a mapped payment method is installed; a marketplace with no orders in the range shows as a zero row. To add another connector, map its payment method code in a `di.xml` of your own module:

```xml
<type name="Slova\SalesReport\Model\ChannelSource">
    <arguments>
        <argument name="marketplaces" xsi:type="array">
            <item name="payment_method_code" xsi:type="string">Marketplace name</item>
        </argument>
    </arguments>
</type>
```

Several payment methods can share one marketplace name; their orders add up in one row.

## Export

- **CSV**: UTF-8 with BOM, laid out for Excel in the Admin user's language: `;` and decimal comma where the locale writes decimals with a comma (ro_RO, de_DE, fr_FR…), otherwise `,` and decimal point.
- **Excel XML** (SpreadsheetML 2003): numbers typed, opens correctly in any locale.

## Good to know

- Orders are counted by the date they were placed, not by invoice date.
- Amounts are in the base currency. With different base currencies per website, filter by store view.
- No database tables, no cron, no storefront output. Uninstall: `module:disable`, `composer remove`, `setup:upgrade`.

## Support

contact@slova.tech · [slova.tech](https://slova.tech)

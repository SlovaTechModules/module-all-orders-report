# All Orders and Products Report

Free Magento 2 extension by [Slova](https://slova.tech) · `slova/module-all-orders-report` · Magento Open Source and Adobe Commerce 2.4.8 and 2.4.9 · PHP 8.3 – 8.5 · MIT

All Orders and Products Report adds a page to the Admin, **Reports → Sales → All Orders**, that tells you what your store sold in any date range: how many orders, how many units, the products and the shipping without VAT, the VAT, the total, what was lost to canceled, failed, returned or refunded orders and what you keep, the discounts given and what has been paid. It counts **every order status**, including orders that are not invoiced yet, and it reads the orders directly, so the figures are right the moment an order is placed. Group them per day, month or year, and see the same figures per order status, per payment method and, if you sell on marketplaces, per sales channel. A second page, **Reports → Products → All Ordered Products**, lists the products of the same orders with their value without and with VAT, and the products given free apart. Export to CSV or Excel. No account, no external service, nothing on the storefront.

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

The package is `slova/module-all-orders-report` (the extension was called All Orders Report until 1.3.0); the Magento module inside it is `Slova_SalesReport`.
Nothing to configure: open **Reports → Sales → All Orders**. To choose which statuses are unticked when the report opens, see [Statuses left out by default](#statuses-left-out-by-default); to choose which mean the money is lost, see [Lost or refunded](#lost-or-refunded).

## What it does

- **Every order, any date range**, with quick ranges: Today, Last 7 days, This month, Last month, This year, Last year, and a **Reset Filters** button back to this month and the default statuses.
- **Per day, per month or per year**, empty periods shown as zero rows, and a totals row.
- **Per status and per payment method** for the same range.
- **Per sales channel**: your own website and each marketplace whose orders are imported into Magento, as a table and as a filter on both pages (see [Sales channels](#sales-channels)).
- **Net figures that add up** on every row: products without VAT (after discounts) + shipping without VAT + VAT = total, whether catalog prices include VAT or not.
- **What you keep**: the money of canceled, failed and returned orders and every credit memo refund is taken off the total in a column of its own, so the total kept is the same whether you tick those statuses or not.
- **Only money you collect, by default**: canceled, unpaid and refunded orders are unticked when the report opens, one tick away, and you choose which statuses that means. Every order status is listed, always in the same place; those no order has now are grey, so an order that reaches one later counts.
- **Store-local days**, daylight saving changes included; a store view filter when there is more than one.
- **CSV and Excel export** of what you are looking at.
- **Per product**, on a second page with the same filter, the products given free apart (see [All Ordered Products](#all-ordered-products)).
- **Own ACL resources** `Slova_SalesReport::all_orders` (*Reports → Sales → All Orders (Slova)*) and `Slova_SalesReport::ordered_products` (*Reports → Products → All Ordered Products (Slova)*).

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
| Lost or refunded | Negative: the whole total of orders in a [lost status](#lost-or-refunded), `total_refunded` (credit memos) of the others |
| Total kept | Total + Lost or refunded |
| Discounts excl. VAT | Discounts given, without VAT (already taken off the products) |
| Paid so far | `total_paid` (invoiced as paid) |

How the net figures are computed, from `sales_order` in the base currency:

- shipping excl. VAT = shipping amount − shipping discount + the VAT hidden in that discount
- products excl. VAT = grand total − VAT − shipping excl. VAT
- discounts excl. VAT = discount amount − the VAT hidden in it (Magento's *discount tax compensation*)

![Per day, October: the daylight saving change on the 25th](docs/images/by-day.png)

![Per status](docs/images/by-status.png)

## All Ordered Products

**Reports → Products → All Ordered Products** takes the same filter (days, statuses, store view, channel) and lists the products of those orders, the largest value first:

![Reports → Products → All Ordered Products, with the products given free apart](docs/images/products.png)

| Column | Meaning |
|---|---|
| Units | Units ordered |
| Value excl. VAT | After discounts, without VAT |
| Value incl. VAT | After discounts, with VAT |
| Lost or refunded | Negative: the whole value incl. VAT of the product in orders with a [lost status](#lost-or-refunded), what credit memos refunded on it in the others |
| Value kept | Value incl. VAT + Lost or refunded: the same whether the lost statuses are ticked or not |

Below it, **Given free** lists the products whose discount took their whole price, with the units: free gifts, and any product a cart rule gave away. They are not in the first table, so its units are the units customers paid for.

- The total value excl. VAT equals *Products excl. VAT* on All Orders for the same filter.
- *Lost or refunded* here counts the products only; on All Orders it also counts the shipping of those orders.
- A configurable or bundle product is one row with its own SKU (the current one in the catalog); its parts are not counted again.
- Magento's own *Reports → Products → Ordered* counts every unit, given free or not, and has no values.

Links above the filter switch between the two pages and keep the range and the statuses.

## Statuses left out by default

When the report opens, the statuses whose money is not collected are unticked, so the first figures you see are what the store actually sells. Out of the box these are the statuses of five Magento states:

- `canceled`;
- `closed` (refunded);
- `holded` (on hold);
- `pending_payment` (waiting for an online payment);
- `payment_review` (a payment the gateway is still checking).

Custom statuses you assigned to those states count with them.

To choose them yourself, for example to also leave out pre-orders not shipped yet, go to **Stores → Configuration → Sales → Sales → All Orders and Products Report → Statuses Left Out by Default**:

- Save a selection to use it instead of the states.
- Save it with nothing selected and every status is ticked.
- Tick *Use system value* to go back to the states.

The setting only decides what is ticked when the page opens: any status is one tick away, and links you made earlier keep their own selection.

## Lost or refunded

Some orders bring no money and never will: canceled, payment failed, refused at delivery, returned. When you tick them, they count in *Order count* and *Total* like any order, and their whole total counts again, as a minus, in *Lost or refunded*. *Total kept* = *Total* + *Lost or refunded*, so it stays the same whether those statuses are ticked or not; ticked, you also see how much was lost.

Credit memo refunds count in *Lost or refunded* for every order, so a partial refund on a delivered order is taken off too, and an order is never taken off twice.

Out of the box the lost statuses are those of the `canceled` and `closed` states, custom statuses included; they are drawn red in the filter. Statuses waiting for money that may still come (pending payment, payment review, on hold, pre-orders) are not lost: ticked, they count in the total kept.

To choose them yourself, for example to add a "payment failed" status assigned to the pending payment state, go to **Stores → Configuration → Sales → Sales → All Orders and Products Report → Statuses Whose Money Is Lost**. Saved with nothing selected, only credit memos count as lost.

## Sales channels

When your store sells on marketplaces and imports their orders into Magento, a **By channel** table splits the range into your own website and each marketplace. Marketplace connectors give imported orders a payment method of their own, so the channel is read from the order's payment method: every method not mapped to a marketplace counts as your own website.

The same channels make a **Channel** filter on both pages: every channel, your own website, or one marketplace. On All Ordered Products it separates, for example, the gifts your website gives with a product from the marketplace orders of that product, which come without them. The exports name the channel shown.

Trendyol (`slova_trendyol`) and eMAG (`slova_emag`), from Slova's connectors, are mapped already. The table and the filter appear once a mapped payment method is installed; a marketplace with no orders in the range shows as a zero row. To add another connector, map its payment method code in a `di.xml` of your own module:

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

# All Orders Report for Magento 2

Free Magento 2 module by [Slova](https://slova.tech). Adds **Reports > Sales > All Orders**: what was
ordered in any date range, every order status included, read live from the orders.

Magento's own *Reports > Sales > Orders* skips orders in the `new` and `pending_payment` states
(`o.state NOT IN (pending_payment, new)` in `Magento\Sales\Model\ResourceModel\Report\Order\Createdat`),
so cash-on-delivery orders that are not invoiced yet and card orders waiting for payment never show up.
It also reads aggregated tables that are only as fresh as the last *Refresh Statistics*.
This report has neither limit.

## Installation

```sh
composer require slova/module-all-orders-report
bin/magento module:enable Slova_SalesReport
bin/magento setup:upgrade
bin/magento setup:di:compile                                  # production mode
bin/magento setup:static-content:deploy --area adminhtml      # production mode, with your admin locales
bin/magento cache:flush
```

The package is `slova/module-all-orders-report`; the Magento module inside it is `Slova_SalesReport`.

## What it shows

For the chosen range (store-local days, daylight saving handled), grouped per day, month or year, then
per order status and per payment method:

| Column | Meaning |
|---|---|
| Order count | Orders placed |
| Units | Units ordered |
| Products excl. VAT | Products after discounts, without VAT |
| Shipping excl. VAT | Shipping after shipping discounts, without VAT |
| VAT | VAT on products and shipping |
| Total | Grand total: products + shipping + VAT |
| Discounts excl. VAT | Discounts given (already taken off the products) |
| Paid so far | `total_paid` (invoiced as paid) |
| Refunded amount | `total_refunded` (credit memos) |

The first six columns add up: products + shipping + VAT = total, whether catalog prices include VAT or
not (the VAT hidden in a discount, Magento's "discount tax compensation", is accounted for).

Amounts are in the base currency. Stores with different base currencies per website: filter by store
view, otherwise the figures of the currencies are added together.

## Filters

- First and last day, with quick ranges (today, last 7 days, this/last month, this/last year).
- Order statuses: only statuses that orders actually have are listed. By default every status except the
  ones assigned to the *canceled* state. Nothing ticked = every status.
- Store view (shown only when there is more than one).

## Export

- **CSV**: UTF-8 with BOM. Follows the admin user's locale so Excel opens it right: `;` and decimal comma
  where the locale writes decimals with a comma (ro_RO, de_DE, fr_FR…), otherwise `,` and decimal point.
- **Excel XML** (SpreadsheetML 2003): numbers typed, opens correctly in any locale.

## Permissions

ACL resource `Slova_SalesReport::all_orders` (Reports > Sales > All Orders (Slova)).

## Compatibility

Written for Magento Open Source / Adobe Commerce 2.4.8 and 2.4.9, PHP 8.3–8.5; tested so far on
2.4.8-p5 with PHP 8.4. No database tables, no cron.

# Changelog

## 1.4.0 – 2026-12-08

- Unticked by default: every status whose money is not collected, not only the canceled ones.
  - Out of the box these are the statuses of the canceled, closed (refunded), on hold, pending payment and payment review states, custom statuses included.
  - Choose them yourself in Stores > Configuration > Sales > Sales > All Orders and Products Report > Statuses Left Out by Default.
  - Upgrading changes the figures the report opens with when your store has orders in those states; tick them to see the figures as before.
- A status added later counts in older links unless it is one of those left out by default (before: unless it was a canceled status).
- New columns after Total: **Lost or refunded**, as a negative amount, and **Total kept** = Total + Lost or refunded, also shown above the tables.
  - Lost or refunded is the whole total of orders whose money will never come, plus the credit memo refunds of the other orders. Ticking those statuses or not, the total kept stays the same.
  - Out of the box these are the statuses of the canceled and closed states. Choose them in Stores > Configuration > Sales > Sales > All Orders and Products Report > Statuses Whose Money Is Lost, for example to add a "payment failed" status assigned to another state.
  - The lost statuses are the red ones in the filter (before: the canceled ones).
- The Refunded amount column is gone: its credit memos are in Lost or refunded. Exports change the same way.
- **Reset Filters** button on both pages: back to this month, the default statuses, every store view and channel.
- All Ordered Products does the same after Value incl. VAT: **Lost or refunded** (the products' value incl. VAT, without the shipping) and **Value kept**, in the table, above it and in the exports.

## 1.3.1 – 2026-12-07

- The filter lists every order status, not only those orders have now; a status no order has is grey, ticked like the others. Before, a short-lived status (such as a "received" status orders leave within the hour) could be missing from the form when you sent it, and later orders in that status were left out of the links made from that page (quick ranges, the other page, exports).
- The form and its links also remember the statuses they listed, so a status created later counts like in the default selection, unless it is a canceled status.

## 1.3.0 – 2026-12-06

- Channel filter, on both pages: every channel, your own website or one marketplace. It appears when a marketplace is installed, like the By channel table, and the exports name the channel shown. With one channel chosen, All Orders leaves out the By channel table.

## 1.2.0 – 2026-12-06

- Reports > Products > All Ordered Products: every product of the orders in the filter, with units, value excl. VAT and value incl. VAT after discounts, and apart from them the products given free (a line whose discount takes its whole price, such as a free gift). Same filter as All Orders; the value excl. VAT adds up to its Products excl. VAT. CSV and Excel export.
- Links between the two pages above the filter, keeping the range and the statuses.
- Own ACL resource `Slova_SalesReport::ordered_products`.

## 1.1.0 – 2026-12-04

- By channel: your own website and each marketplace whose orders are imported into Magento, read from the order's payment method. Trendyol and eMAG (Slova's connectors) are known; other connectors are added in di.xml. The table appears only when a marketplace is installed, and in the exports too.
- Rows with no orders are drawn grey in every table, not only per period.

## 1.0.0 – 2026-12-03

- Reports > Sales > All Orders: every order status, live from the orders, local days with daylight saving.
- Per day / month / year, per status, per payment method; totals row and summary.
- Net products, net shipping, VAT, total (reconciled), net discounts, paid, refunded.
- CSV (locale-aware separators) and Excel XML export.
- English admin, Romanian translation.

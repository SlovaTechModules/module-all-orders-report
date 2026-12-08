<?php
/**
 * Slova_SalesReport
 * Copyright © Slova. All rights reserved.
 */

declare(strict_types=1);

namespace Slova\SalesReport\Model;

use Magento\Framework\Phrase;

/**
 * Headings of the report columns, shared by the page and the exports.
 */
class Columns
{
    /**
     * @return array<string, Phrase>
     */
    public function getHeadings(): array
    {
        return [
            'orders' => __('Order count'),
            'qty' => __('Units'),
            'products_net' => __('Products excl. VAT'),
            'shipping_net' => __('Shipping excl. VAT'),
            'tax' => __('VAT'),
            'grand_total' => __('Total'),
            'lost' => __('Lost or refunded'),
            'kept' => __('Total kept'),
            'discount_net' => __('Discounts excl. VAT'),
            'paid' => __('Paid so far'),
        ];
    }

    /**
     * Headings of the products page's figures (ProductReportProvider::COLUMNS).
     *
     * @return array<string, Phrase>
     */
    public function getProductHeadings(): array
    {
        return [
            'qty' => __('Units'),
            'net' => __('Value excl. VAT'),
            'gross' => __('Value incl. VAT'),
            'lost' => __('Lost or refunded'),
            'kept' => __('Value kept'),
        ];
    }

    /**
     * Tooltips of the products page where they differ from the orders page's.
     *
     * @return array<string, Phrase>
     */
    public function getProductHints(): array
    {
        return [
            'lost' => __('The whole value incl. VAT of the products of orders whose money is lost (canceled, failed, returned: chosen in the configuration), plus what credit memos refunded on the products of the other orders.'),
            'kept' => __('Value incl. VAT minus what was lost or refunded. The same whether the lost statuses are ticked or not.'),
        ] + $this->getHints();
    }

    /**
     * Explanations shown as tooltips on the headings.
     *
     * @return array<string, Phrase>
     */
    public function getHints(): array
    {
        return [
            'qty' => __('Units ordered.'),
            'products_net' => __('Products after discounts, without VAT.'),
            'shipping_net' => __('Shipping after shipping discounts, without VAT.'),
            'tax' => __('VAT on products and shipping.'),
            'grand_total' => __('What the customers were asked to pay. Products + shipping + VAT = total.'),
            'discount_net' => __('Discounts given, without VAT. Already taken off the products.'),
            'lost' => __('The whole total of orders whose money is lost (canceled, failed, returned: chosen in the configuration), plus credit memo refunds of the other orders.'),
            'kept' => __('Total minus what was lost or refunded. The same whether the lost statuses are ticked or not.'),
            'paid' => __('Invoiced as paid so far.'),
            'net' => __('After discounts, without VAT.'),
            'gross' => __('After discounts, with VAT.'),
        ];
    }

    /**
     * Columns that hold money (the others are counts).
     *
     * @param string $column
     * @return bool
     */
    public function isAmount(string $column): bool
    {
        return !in_array($column, ['orders', 'qty'], true);
    }
}

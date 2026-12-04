<?php
/**
 * Slova_SalesReport
 * Copyright © Slova. All rights reserved.
 */

declare(strict_types=1);

namespace Slova\SalesReport\Model;

/**
 * The report's figures. Every row is a map of ReportProvider::COLUMNS => number, plus 'key' and 'label'.
 */
class ReportResult
{
    /**
     * @param array<int, array<string, mixed>> $periods One row per period, empty periods included
     * @param array<string, float|int> $totals The whole range
     * @param array<int, array<string, mixed>> $statuses One row per order status, largest total first
     * @param array<int, array<string, mixed>> $payments One row per payment method, largest total first
     * @param string $currency Base currency code of the amounts
     * @param array<int, array<string, mixed>> $channels One row per sales channel, own website first;
     *     empty when the store sells on no marketplace
     */
    public function __construct(
        public readonly array $periods,
        public readonly array $totals,
        public readonly array $statuses,
        public readonly array $payments,
        public readonly string $currency,
        public readonly array $channels = []
    ) {
    }
}

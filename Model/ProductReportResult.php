<?php
/**
 * Slova_SalesReport
 * Copyright © Slova. All rights reserved.
 */

declare(strict_types=1);

namespace Slova\SalesReport\Model;

/**
 * The products page's figures. Every row has 'key', 'sku', 'label' (product name) and
 * ProductReportProvider::COLUMNS => number.
 */
class ProductReportResult
{
    /**
     * @param array<int, array<string, mixed>> $sold Products ordered, the largest value first
     * @param array<string, float> $soldTotals
     * @param array<int, array<string, mixed>> $gifts Products given free, the most units first
     * @param array<string, float> $giftTotals
     * @param string $currency Base currency code of the amounts
     */
    public function __construct(
        public readonly array $sold,
        public readonly array $soldTotals,
        public readonly array $gifts,
        public readonly array $giftTotals,
        public readonly string $currency
    ) {
    }
}

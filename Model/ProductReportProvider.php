<?php
/**
 * Slova_SalesReport
 * Copyright © Slova. All rights reserved.
 */

declare(strict_types=1);

namespace Slova\SalesReport\Model;

use Magento\Framework\App\ResourceConnection;

/**
 * Products of the orders in the filter, read from sales_order_item, apart from the products given free.
 *
 * Only top-level lines count (parent_item_id IS NULL): a configurable or bundle line carries the
 * amounts of its children, so counting the children too would count them twice. The sums therefore
 * equal the orders' figures: value excl. VAT = "Products excl. VAT" of the All Orders page.
 *
 * - value excl. VAT = row total - discount + the VAT inside the discount (tax compensation), so it is
 *   after discounts and without VAT whether catalog prices include VAT or not
 * - value incl. VAT = value excl. VAT + the line's VAT
 * - a gift is a line with a price whose discount takes all of it (value excl. VAT is zero): free gifts,
 *   and any product a cart rule gave away
 * - lost or refunded (negative) = the whole value incl. VAT of lines whose order is in a lost status
 *   ({@see StatusSource::getLostStatuses()}), the value incl. VAT refunded with credit memos for the others
 * - value kept = value incl. VAT + lost or refunded, the same whether the lost statuses are ticked or not
 */
class ProductReportProvider
{
    public const COLUMNS = ['qty', 'net', 'gross', 'lost', 'kept'];

    private const NET = '(IFNULL(i.base_row_total, 0) - IFNULL(i.base_discount_amount, 0)'
        . ' + IFNULL(i.base_discount_tax_compensation_amount, 0))';

    /**
     * What credit memos gave back on the line, incl. VAT: the same terms as NET + VAT, refunded.
     */
    private const REFUNDED = '(IFNULL(i.base_amount_refunded, 0) - IFNULL(i.base_discount_refunded, 0)'
        . ' + IFNULL(i.base_discount_tax_compensation_refunded, 0) + IFNULL(i.base_tax_refunded, 0))';

    /**
     * @param ResourceConnection $resource
     * @param LocalTime $localTime
     * @param ReportProvider $reportProvider
     * @param StatusSource $statusSource
     */
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly LocalTime $localTime,
        private readonly ReportProvider $reportProvider,
        private readonly StatusSource $statusSource
    ) {
    }

    /**
     * @param ReportFilter $filter
     * @return ProductReportResult
     */
    public function fetch(ReportFilter $filter): ProductReportResult
    {
        $connection = $this->resource->getConnection('sales');
        [$utcStart, $utcEnd] = $this->localTime->utcBounds(
            $filter->from,
            $filter->to,
            $this->localTime->getZone()
        );

        $net = self::NET;
        $gross = "($net + IFNULL(i.base_tax_amount, 0))";
        $refunded = self::REFUNDED;
        $lostStatuses = $this->statusSource->getLostStatuses();
        $lost = $lostStatuses
            ? $connection->quoteInto('CASE WHEN o.status IN (?)', $lostStatuses)
                . " THEN GREATEST($gross, $refunded) ELSE $refunded END"
            : $refunded;
        $select = $this->reportProvider->selectOrders($connection, $filter, $utcStart, $utcEnd)
            ->join(
                ['i' => $this->resource->getTableName('sales_order_item', 'sales')],
                'i.order_id = o.entity_id AND i.parent_item_id IS NULL',
                []
            )
            ->columns([
                'is_gift' => new \Zend_Db_Expr("(IFNULL(i.base_row_total, 0) > 0 AND ABS($net) < 0.01)"),
                // One row per product; a line whose product id is gone is grouped by its SKU.
                'product_key' => new \Zend_Db_Expr("IFNULL(CAST(i.product_id AS CHAR), CONCAT('sku:', i.sku))"),
                'product_id' => new \Zend_Db_Expr('MAX(i.product_id)'),
                'sku' => new \Zend_Db_Expr('MAX(i.sku)'),
                'name' => new \Zend_Db_Expr('MAX(i.name)'),
                'qty' => new \Zend_Db_Expr('SUM(IFNULL(i.qty_ordered, 0))'),
                'net' => new \Zend_Db_Expr("SUM($net)"),
                'gross' => new \Zend_Db_Expr("SUM($gross)"),
                'lost' => new \Zend_Db_Expr("-SUM($lost)"),
                'kept' => new \Zend_Db_Expr("SUM($gross - ($lost))"),
            ])
            ->group(['is_gift', 'product_key']);

        $rows = $connection->fetchAll($select);
        $catalogSkus = $this->catalogSkus(array_filter(array_column($rows, 'product_id')));

        $sold = [];
        $gifts = [];
        foreach ($rows as $row) {
            $line = [
                'key' => (string)$row['product_key'],
                // The order line's SKU of a bundle lists its parts and that of a configurable is the
                // variant's: the product's own SKU reads better, while the product still exists.
                'sku' => $catalogSkus[(int)$row['product_id']] ?? (string)$row['sku'],
                'label' => (string)$row['name'],
                'qty' => round((float)$row['qty'], 4),
                'net' => round((float)$row['net'], 4),
                'gross' => round((float)$row['gross'], 4),
                // + 0.0 turns -0.0 (nothing lost) into 0.0, so no "-0" in the exports.
                'lost' => round((float)$row['lost'], 4) + 0.0,
                'kept' => round((float)$row['kept'], 4),
            ];
            if ((int)$row['is_gift']) {
                $gifts[] = $line;
            } else {
                $sold[] = $line;
            }
        }

        usort($sold, static fn (array $a, array $b): int => [$b['net'], $b['qty'], $a['label']]
            <=> [$a['net'], $a['qty'], $b['label']]);
        usort($gifts, static fn (array $a, array $b): int => [$b['qty'], $a['label']] <=> [$a['qty'], $b['label']]);

        return new ProductReportResult(
            $sold,
            $this->sum($sold),
            $gifts,
            $this->sum($gifts),
            $this->reportProvider->currency($filter)
        );
    }

    /**
     * Current catalog SKUs of the products, read on the catalog's own connection.
     *
     * @param array<int, mixed> $productIds
     * @return array<int, string> product id => SKU
     */
    private function catalogSkus(array $productIds): array
    {
        $ids = array_values(array_unique(array_map('intval', $productIds)));
        if (!$ids) {
            return [];
        }
        $connection = $this->resource->getConnection();
        $select = $connection->select()
            ->from($this->resource->getTableName('catalog_product_entity'), ['entity_id', 'sku'])
            ->where('entity_id IN (?)', $ids);

        return array_map('strval', $connection->fetchPairs($select));
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<string, float>
     */
    private function sum(array $rows): array
    {
        $totals = array_fill_keys(self::COLUMNS, 0.0);
        foreach ($rows as $row) {
            foreach (self::COLUMNS as $column) {
                $totals[$column] += $row[$column];
            }
        }

        return $totals;
    }
}

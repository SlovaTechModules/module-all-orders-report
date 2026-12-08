<?php
/**
 * Slova_SalesReport
 * Copyright © Slova. All rights reserved.
 */

declare(strict_types=1);

namespace Slova\SalesReport\Model;

use Magento\Directory\Model\Currency;
use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Framework\DB\Adapter\AdapterInterface;
use Magento\Framework\DB\Select;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Reads the figures straight from sales_order (no aggregated tables, nothing to refresh).
 *
 * Amounts are in the base currency. Net columns are reconciled: products + shipping + VAT = total.
 * - shipping (net) = shipping amount - shipping discount + its tax compensation
 * - products (net, after discounts) = total - VAT - shipping (net)
 * - discounts (net) = discount amount - the VAT inside it (tax compensation), so it is net whether
 *   catalog prices include VAT or not
 * - lost or refunded (negative) = the whole total of orders in a lost status (canceled, failed,
 *   returned: {@see StatusSource::getLostStatuses()}), credit memo refunds of the others
 * - total kept = total + lost or refunded, the same whether the lost statuses are ticked or not
 */
class ReportProvider
{
    public const COLUMNS = [
        'orders',
        'qty',
        'products_net',
        'shipping_net',
        'tax',
        'grand_total',
        'lost',
        'kept',
        'discount_net',
        'paid',
    ];

    private const SHIPPING_NET = '(IFNULL(o.base_shipping_amount, 0)'
        . ' - ABS(IFNULL(o.base_shipping_discount_amount, 0))'
        . ' + IFNULL(o.base_shipping_discount_tax_compensation_amnt, 0))';

    /**
     * @param ResourceConnection $resource
     * @param LocalTime $localTime
     * @param StatusSource $statusSource
     * @param ScopeConfigInterface $scopeConfig
     * @param StoreManagerInterface $storeManager
     * @param ChannelSource $channelSource
     */
    public function __construct(
        private readonly ResourceConnection $resource,
        private readonly LocalTime $localTime,
        private readonly StatusSource $statusSource,
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly StoreManagerInterface $storeManager,
        private readonly ChannelSource $channelSource
    ) {
    }

    /**
     * @param ReportFilter $filter
     * @return ReportResult
     */
    public function fetch(ReportFilter $filter): ReportResult
    {
        $connection = $this->resource->getConnection('sales');
        $zone = $this->localTime->getZone();
        [$utcStart, $utcEnd] = $this->localTime->utcBounds($filter->from, $filter->to, $zone);

        $periodExpr = $this->localTime->periodExpression('o.created_at', $filter->period, $utcStart, $utcEnd, $zone);
        $byPeriod = $this->rows($connection, $this->selectOrders($connection, $filter, $utcStart, $utcEnd), $periodExpr);

        $periods = [];
        foreach ($this->localTime->periodKeys($filter->from, $filter->to, $filter->period) as $key) {
            $periods[] = ['key' => $key, 'label' => $key] + ($byPeriod[$key] ?? $this->emptyRow());
        }

        $statuses = [];
        $statusSelect = $this->selectOrders($connection, $filter, $utcStart, $utcEnd);
        foreach ($this->rows($connection, $statusSelect, 'o.status') as $code => $row) {
            $statuses[] = ['key' => $code, 'label' => $this->statusSource->getLabel((string)$code)] + $row;
        }

        $paymentSelect = $this->selectOrders($connection, $filter, $utcStart, $utcEnd)
            ->joinLeft(
                ['p' => $this->resource->getTableName('sales_order_payment', 'sales')],
                'p.parent_id = o.entity_id',
                []
            );
        $payments = [];
        foreach ($this->rows($connection, $paymentSelect, "IFNULL(p.method, '')") as $code => $row) {
            $payments[] = ['key' => $code, 'label' => $this->paymentLabel((string)$code)] + $row;
        }

        $byTotal = static fn (array $a, array $b): int => $b['grand_total'] <=> $a['grand_total'];
        usort($statuses, $byTotal);
        usort($payments, $byTotal);
        // Filtered to one channel, the table per channel would only repeat the totals.
        $channels = $filter->channel === null
            ? $this->channelSource->group($payments, self::COLUMNS, (string)__('Own website'))
            : [];

        return new ReportResult(
            $periods,
            $this->sum($periods),
            $statuses,
            $payments,
            $this->currency($filter),
            $channels
        );
    }

    /**
     * Orders of the filter, no columns yet.
     *
     * @param AdapterInterface $connection
     * @param ReportFilter $filter
     * @param string $utcStart
     * @param string $utcEnd
     * @return Select
     */
    public function selectOrders(
        AdapterInterface $connection,
        ReportFilter $filter,
        string $utcStart,
        string $utcEnd
    ): Select
    {
        $select = $connection->select()
            ->from(['o' => $this->resource->getTableName('sales_order', 'sales')], [])
            ->where('o.created_at >= ?', $utcStart)
            ->where('o.created_at < ?', $utcEnd);

        if ($filter->statuses) {
            $select->where('o.status IN (?)', $filter->statuses);
        }
        if ($filter->storeId !== null) {
            $select->where('o.store_id = ?', $filter->storeId);
        }
        if ($filter->channel !== null) {
            $this->channelSource->restrict(
                $select,
                $filter->channel,
                $this->resource->getTableName('sales_order_payment', 'sales')
            );
        }

        return $select;
    }

    /**
     * Aggregated rows keyed by the grouping expression.
     *
     * @param AdapterInterface $connection
     * @param Select $select
     * @param string $groupExpr
     * @return array<string, array<string, float|int>>
     */
    private function rows(AdapterInterface $connection, Select $select, string $groupExpr): array
    {
        $columns = ['group_key' => new \Zend_Db_Expr($groupExpr)];
        foreach ($this->aggregates($connection) as $alias => $expr) {
            $columns[$alias] = new \Zend_Db_Expr($expr);
        }
        $select->columns($columns)->group('group_key');

        $rows = [];
        foreach ($connection->fetchAll($select) as $row) {
            $key = (string)$row['group_key'];
            unset($row['group_key']);
            $rows[$key] = $this->normalize($row);
        }

        return $rows;
    }

    /**
     * SQL of each column.
     *
     * @param AdapterInterface $connection
     * @return array<string, string>
     */
    private function aggregates(AdapterInterface $connection): array
    {
        $ship = self::SHIPPING_NET;
        $refunded = 'IFNULL(o.base_total_refunded, 0)';
        $lostStatuses = $this->statusSource->getLostStatuses();
        $lost = $lostStatuses
            ? $connection->quoteInto('CASE WHEN o.status IN (?)', $lostStatuses)
                . " THEN GREATEST(IFNULL(o.base_grand_total, 0), $refunded) ELSE $refunded END"
            : $refunded;

        return [
            'orders' => 'COUNT(o.entity_id)',
            'qty' => 'SUM(IFNULL(o.total_qty_ordered, 0))',
            'products_net' => "SUM(IFNULL(o.base_grand_total, 0) - IFNULL(o.base_tax_amount, 0) - $ship)",
            'shipping_net' => "SUM($ship)",
            'tax' => 'SUM(IFNULL(o.base_tax_amount, 0))',
            'grand_total' => 'SUM(IFNULL(o.base_grand_total, 0))',
            'lost' => "-SUM($lost)",
            'kept' => "SUM(IFNULL(o.base_grand_total, 0) - ($lost))",
            'discount_net' => 'SUM(ABS(IFNULL(o.base_discount_amount, 0))'
                . ' - IFNULL(o.base_discount_tax_compensation_amount, 0)'
                . ' - IFNULL(o.base_shipping_discount_tax_compensation_amnt, 0))',
            'paid' => 'SUM(IFNULL(o.base_total_paid, 0))',
        ];
    }

    /**
     * Cast a DB row to numbers, amounts rounded to cents.
     *
     * @param array<string, mixed> $row
     * @return array<string, float|int>
     */
    private function normalize(array $row): array
    {
        $out = [];
        foreach (self::COLUMNS as $column) {
            $value = $row[$column] ?? 0;
            // + 0.0 turns -0.0 (no loss in the row) into 0.0, so no "-0" in the exports.
            $out[$column] = $column === 'orders' ? (int)$value : round((float)$value, 4) + 0.0;
        }

        return $out;
    }

    /**
     * @return array<string, float|int>
     */
    private function emptyRow(): array
    {
        return array_fill_keys(self::COLUMNS, 0);
    }

    /**
     * @param array<int, array<string, mixed>> $rows
     * @return array<string, float|int>
     */
    private function sum(array $rows): array
    {
        $totals = $this->emptyRow();
        foreach ($rows as $row) {
            foreach (self::COLUMNS as $column) {
                $totals[$column] += $row[$column];
            }
        }

        return $totals;
    }

    /**
     * Title of a payment method as set in configuration; the code when the method has no title.
     *
     * @param string $code
     * @return string
     */
    private function paymentLabel(string $code): string
    {
        if ($code === '') {
            return (string)__('No payment method');
        }
        $title = $this->scopeConfig->getValue('payment/' . $code . '/title');

        return is_string($title) && $title !== '' ? $title : $code;
    }

    /**
     * @param ReportFilter $filter
     * @return string
     */
    public function currency(ReportFilter $filter): string
    {
        if ($filter->storeId !== null) {
            return (string)$this->storeManager->getStore($filter->storeId)->getBaseCurrencyCode();
        }

        return (string)$this->scopeConfig->getValue(Currency::XML_PATH_CURRENCY_BASE);
    }
}

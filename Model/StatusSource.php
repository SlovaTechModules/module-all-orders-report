<?php
/**
 * Slova_SalesReport
 * Copyright © Slova. All rights reserved.
 */

declare(strict_types=1);

namespace Slova\SalesReport\Model;

use Magento\Framework\App\ResourceConnection;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Config as OrderConfig;
use Magento\Sales\Model\ResourceModel\Order\Status\CollectionFactory as StatusCollectionFactory;

/**
 * Order statuses for the filter, and which of them mean "canceled".
 */
class StatusSource
{
    /**
     * @var array<string, string>|null
     */
    private ?array $labels = null;

    /**
     * @param StatusCollectionFactory $statusCollectionFactory
     * @param OrderConfig $orderConfig
     * @param ResourceConnection $resource
     */
    public function __construct(
        private readonly StatusCollectionFactory $statusCollectionFactory,
        private readonly OrderConfig $orderConfig,
        private readonly ResourceConnection $resource
    ) {
    }

    /**
     * The statuses orders actually have (a status no order ever had cannot change the figures):
     * code => admin label, in label order. Two statuses with the same label get their code added.
     *
     * @return array<string, string>
     */
    public function getLabels(): array
    {
        if ($this->labels === null) {
            $all = [];
            foreach ($this->statusCollectionFactory->create()->toOptionArray() as $option) {
                $all[(string)$option['value']] = (string)$option['label'];
            }

            $connection = $this->resource->getConnection('sales');
            $used = $connection->fetchCol(
                $connection->select()->distinct()
                    ->from($this->resource->getTableName('sales_order', 'sales'), ['status'])
                    ->where('status IS NOT NULL')
            );

            $labels = [];
            foreach ($used as $code) {
                $labels[(string)$code] = $all[(string)$code] ?? (string)$code;
            }
            $counts = array_count_values($labels);
            foreach ($labels as $code => $label) {
                if ($counts[$label] > 1) {
                    $labels[$code] = $label . ' (' . $code . ')';
                }
            }
            asort($labels, SORT_NATURAL | SORT_FLAG_CASE);
            $this->labels = $labels;
        }

        return $this->labels;
    }

    /**
     * Label of a status code; the code itself when the status no longer exists.
     *
     * @param string $code
     * @return string
     */
    public function getLabel(string $code): string
    {
        return $this->getLabels()[$code] ?? $code;
    }

    /**
     * Statuses assigned to the "canceled" state (left out of the report by default).
     *
     * @return string[]
     */
    public function getCanceledStatuses(): array
    {
        return array_map('strval', array_keys($this->orderConfig->getStateStatuses(Order::STATE_CANCELED)));
    }

    /**
     * The default selection: every status except the canceled ones.
     *
     * @return string[]
     */
    public function getDefaultStatuses(): array
    {
        return array_values(array_diff(array_keys($this->getLabels()), $this->getCanceledStatuses()));
    }
}

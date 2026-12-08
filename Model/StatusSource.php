<?php
/**
 * Slova_SalesReport
 * Copyright © Slova. All rights reserved.
 */

declare(strict_types=1);

namespace Slova\SalesReport\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Sales\Model\Order;
use Magento\Sales\Model\Order\Config as OrderConfig;
use Magento\Sales\Model\ResourceModel\Order\Status\CollectionFactory as StatusCollectionFactory;

/**
 * Order statuses for the filter, which of them mean "canceled", and which are left out by default.
 */
class StatusSource
{
    /**
     * Stores > Configuration > Sales > Sales > All Orders and Products Report: the statuses left
     * out by default. Not set: the statuses of {@see UNCOLLECTED_STATES}. Saved empty: none.
     */
    public const XML_PATH_EXCLUDED = 'sales/slova_salesreport/excluded_statuses';

    /**
     * Order states whose money is not (or no longer) collected: canceled, refunded (closed), on hold,
     * waiting for the payment, payment under review.
     */
    public const UNCOLLECTED_STATES = [
        Order::STATE_CANCELED,
        Order::STATE_CLOSED,
        Order::STATE_HOLDED,
        Order::STATE_PENDING_PAYMENT,
        Order::STATE_PAYMENT_REVIEW,
    ];

    /**
     * @var array<string, string>|null
     */
    private ?array $labels = null;

    /**
     * @param StatusCollectionFactory $statusCollectionFactory
     * @param OrderConfig $orderConfig
     * @param ResourceConnection $resource
     * @param ScopeConfigInterface $scopeConfig
     */
    public function __construct(
        private readonly StatusCollectionFactory $statusCollectionFactory,
        private readonly OrderConfig $orderConfig,
        private readonly ResourceConnection $resource,
        private readonly ScopeConfigInterface $scopeConfig
    ) {
    }

    /**
     * @var string[]|null
     */
    private ?array $used = null;

    /**
     * The statuses of the filter: code => admin label, in label order. Every status assigned to an
     * order state, so the list stays the same while orders move between statuses, plus any status
     * orders have that is not assigned (any more). Two statuses with the same label get their code added.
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
            $assigned = $connection->fetchCol(
                $connection->select()->distinct()
                    ->from($this->resource->getTableName('sales_order_status_state', 'sales'), ['status'])
            );

            $labels = [];
            foreach (array_unique(array_merge($assigned, $this->getUsed())) as $code) {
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
     * The statuses orders have now; the others are drawn grey in the filter.
     *
     * @return string[]
     */
    public function getUsed(): array
    {
        if ($this->used === null) {
            $connection = $this->resource->getConnection('sales');
            $this->used = array_map('strval', $connection->fetchCol(
                $connection->select()->distinct()
                    ->from($this->resource->getTableName('sales_order', 'sales'), ['status'])
                    ->where('status IS NOT NULL')
            ));
        }

        return $this->used;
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
     * Statuses left out of the default selection (unticked on the first visit).
     *
     * Set in the configuration; not set, the statuses of the states whose money is not collected.
     *
     * @return string[]
     */
    public function getExcludedStatuses(): array
    {
        $value = $this->scopeConfig->getValue(self::XML_PATH_EXCLUDED);
        if ($value === null) {
            $excluded = [];
            foreach (self::UNCOLLECTED_STATES as $state) {
                $excluded[] = array_map('strval', array_keys($this->orderConfig->getStateStatuses($state)));
            }

            return array_values(array_unique(array_merge($this->getCanceledStatuses(), ...$excluded)));
        }

        return array_values(array_filter(array_map('trim', explode(',', (string)$value)), 'strlen'));
    }

    /**
     * The default selection: every status except the excluded ones.
     *
     * @return string[]
     */
    public function getDefaultStatuses(): array
    {
        return array_values(array_diff(array_keys($this->getLabels()), $this->getExcludedStatuses()));
    }
}

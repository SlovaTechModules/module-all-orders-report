<?php
/**
 * Slova_SalesReport
 * Copyright © Slova. All rights reserved.
 */

declare(strict_types=1);

namespace Slova\SalesReport\Model;

/**
 * What the report is asked for: a local date range, a grouping, the order statuses to count, and
 * optionally a store view and a sales channel.
 */
class ReportFilter
{
    public const PERIOD_DAY = 'day';
    public const PERIOD_MONTH = 'month';
    public const PERIOD_YEAR = 'year';

    public const PERIODS = [self::PERIOD_DAY, self::PERIOD_MONTH, self::PERIOD_YEAR];

    /**
     * @param string $from First day, Y-m-d, in the store's time zone
     * @param string $to Last day (included), Y-m-d, in the store's time zone
     * @param string $period One of PERIODS
     * @param string[] $statuses Order status codes; empty = every status
     * @param int|null $storeId Store view; null = all store views
     * @param string|null $channel ChannelSource::WEBSITE or a marketplace name; null = every channel
     */
    public function __construct(
        public readonly string $from,
        public readonly string $to,
        public readonly string $period,
        public readonly array $statuses,
        public readonly ?int $storeId,
        public readonly ?string $channel = null
    ) {
    }

    /**
     * Query parameters that reproduce this filter (for links and exports).
     *
     * @return array<string, mixed>
     */
    public function toQuery(): array
    {
        $query = [
            'from' => $this->from,
            'to' => $this->to,
            'period' => $this->period,
            'applied' => 1,
            'status' => array_values($this->statuses),
        ];
        if ($this->storeId !== null) {
            $query['store'] = $this->storeId;
        }
        if ($this->channel !== null) {
            $query['channel'] = $this->channel;
        }

        return $query;
    }
}

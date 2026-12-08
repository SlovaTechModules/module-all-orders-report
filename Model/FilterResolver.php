<?php
/**
 * Slova_SalesReport
 * Copyright © Slova. All rights reserved.
 */

declare(strict_types=1);

namespace Slova\SalesReport\Model;

use DateTimeImmutable;
use Magento\Framework\App\RequestInterface;
use Magento\Store\Model\StoreManagerInterface;

/**
 * Reads the report filter from the request; anything missing or malformed falls back to a default.
 *
 * Default: this month so far, by day, every status except those whose money is not collected
 * (canceled, unpaid, refunded; see {@see StatusSource::getExcludedStatuses()}), all store views,
 * every channel.
 */
class FilterResolver
{
    /**
     * @param LocalTime $localTime
     * @param StatusSource $statusSource
     * @param StoreManagerInterface $storeManager
     * @param ChannelSource $channelSource
     */
    public function __construct(
        private readonly LocalTime $localTime,
        private readonly StatusSource $statusSource,
        private readonly StoreManagerInterface $storeManager,
        private readonly ChannelSource $channelSource
    ) {
    }

    /**
     * @param RequestInterface $request
     * @return ReportFilter
     */
    public function resolve(RequestInterface $request): ReportFilter
    {
        $today = $this->localTime->today($this->localTime->getZone());

        $to = $this->date($request->getParam('to')) ?? $today;
        $from = $this->date($request->getParam('from')) ?? substr($to, 0, 8) . '01';
        if ($from > $to) {
            [$from, $to] = [$to, $from];
        }

        $period = (string)$request->getParam('period');
        if (!in_array($period, ReportFilter::PERIODS, true)) {
            $period = ReportFilter::PERIOD_DAY;
        }

        return new ReportFilter(
            $from,
            $to,
            $period,
            $this->statuses($request),
            $this->storeId($request),
            $this->channel($request),
            array_map('strval', array_keys($this->statusSource->getLabels()))
        );
    }

    /**
     * A channel the store has (own website or an installed marketplace), or null for every channel.
     *
     * @param RequestInterface $request
     * @return string|null
     */
    private function channel(RequestInterface $request): ?string
    {
        $channel = $request->getParam('channel');

        return is_string($channel) && in_array($channel, $this->channelSource->getChannels(), true)
            ? $channel
            : null;
    }

    /**
     * A valid Y-m-d date, or null.
     *
     * @param mixed $value
     * @return string|null
     */
    private function date(mixed $value): ?string
    {
        if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $value, $m)) {
            return null;
        }
        if (!checkdate((int)$m[2], (int)$m[3], (int)$m[1])) {
            return null;
        }

        return (new DateTimeImmutable($value))->format('Y-m-d');
    }

    /**
     * Statuses ticked in the form. On the first visit (form not applied yet) the default selection;
     * an applied form with nothing ticked means every status.
     *
     * The filter lists only the statuses orders have, so a status can appear after the form was sent
     * (an order reaches a status no order had then). The form and the links carry the statuses it
     * showed ("shown"); a status missing from them counts, like in the default selection, unless it
     * is one the default selection leaves out.
     *
     * @param RequestInterface $request
     * @return string[]
     */
    private function statuses(RequestInterface $request): array
    {
        if (!$request->getParam('applied')) {
            return $this->statusSource->getDefaultStatuses();
        }

        $known = $this->statusSource->getLabels();
        $statuses = $this->codes($request->getParam('status', []), $known);
        if (!$statuses) {
            return [];
        }

        $shown = $this->codes($request->getParam('shown', []), $known);
        if ($shown) {
            $excluded = $this->statusSource->getExcludedStatuses();
            foreach (array_keys($known) as $code) {
                $code = (string)$code;
                if (!in_array($code, $shown, true) && !in_array($code, $excluded, true)) {
                    $statuses[] = $code;
                }
            }
            $statuses = array_values(array_unique($statuses));
        }

        return count($statuses) === count($known) ? [] : $statuses;
    }

    /**
     * Status codes of a request parameter that orders have.
     *
     * @param mixed $value
     * @param array<string, string> $known
     * @return string[]
     */
    private function codes(mixed $value, array $known): array
    {
        return array_values(array_filter(
            array_map('strval', array_filter((array)$value, 'is_scalar')),
            static fn (string $code): bool => isset($known[$code])
        ));
    }

    /**
     * @param RequestInterface $request
     * @return int|null
     */
    private function storeId(RequestInterface $request): ?int
    {
        $storeId = (int)$request->getParam('store');
        if ($storeId <= 0) {
            return null;
        }
        foreach ($this->storeManager->getStores() as $store) {
            if ((int)$store->getId() === $storeId) {
                return $storeId;
            }
        }

        return null;
    }
}

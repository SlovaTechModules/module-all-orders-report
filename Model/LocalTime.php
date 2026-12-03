<?php
/**
 * Slova_SalesReport
 * Copyright © Slova. All rights reserved.
 */

declare(strict_types=1);

namespace Slova\SalesReport\Model;

use DateInterval;
use DatePeriod;
use DateTimeImmutable;
use DateTimeZone;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;

/**
 * Orders are stored in UTC; the report speaks in the store's local days.
 *
 * Converts local day ranges to UTC bounds, and builds the SQL that turns a UTC column into the local date,
 * with the right offset on each side of a daylight saving change.
 */
class LocalTime
{
    private const SQL_FORMATS = [
        ReportFilter::PERIOD_DAY => '%Y-%m-%d',
        ReportFilter::PERIOD_MONTH => '%Y-%m',
        ReportFilter::PERIOD_YEAR => '%Y',
    ];

    private const PHP_FORMATS = [
        ReportFilter::PERIOD_DAY => 'Y-m-d',
        ReportFilter::PERIOD_MONTH => 'Y-m',
        ReportFilter::PERIOD_YEAR => 'Y',
    ];

    private const STEPS = [
        ReportFilter::PERIOD_DAY => 'P1D',
        ReportFilter::PERIOD_MONTH => 'P1M',
        ReportFilter::PERIOD_YEAR => 'P1Y',
    ];

    /**
     * @param TimezoneInterface $timezone
     */
    public function __construct(private readonly TimezoneInterface $timezone)
    {
    }

    /**
     * The store's time zone (default scope, as Magento's own reports use).
     *
     * @return DateTimeZone
     */
    public function getZone(): DateTimeZone
    {
        return new DateTimeZone((string)($this->timezone->getConfigTimezone() ?: 'UTC'));
    }

    /**
     * Today in the given zone, Y-m-d.
     *
     * @param DateTimeZone $zone
     * @return string
     */
    public function today(DateTimeZone $zone): string
    {
        return (new DateTimeImmutable('now', $zone))->format('Y-m-d');
    }

    /**
     * UTC bounds of a local day range: [start, end), both 'Y-m-d H:i:s'.
     *
     * @param string $from Y-m-d, first local day
     * @param string $to Y-m-d, last local day (included)
     * @param DateTimeZone $zone
     * @return array{0: string, 1: string}
     */
    public function utcBounds(string $from, string $to, DateTimeZone $zone): array
    {
        $utc = new DateTimeZone('UTC');
        $start = new DateTimeImmutable($from . ' 00:00:00', $zone);
        $end = (new DateTimeImmutable($to . ' 00:00:00', $zone))->modify('+1 day');

        return [
            $start->setTimezone($utc)->format('Y-m-d H:i:s'),
            $end->setTimezone($utc)->format('Y-m-d H:i:s'),
        ];
    }

    /**
     * SQL giving the local period key (Y-m-d, Y-m or Y) of a UTC datetime column.
     *
     * Only the offsets in force between the bounds are used, so the CASE stays short.
     *
     * @param string $column Quoted column, e.g. "o.created_at"
     * @param string $period One of ReportFilter::PERIODS
     * @param string $utcStart 'Y-m-d H:i:s'
     * @param string $utcEnd 'Y-m-d H:i:s'
     * @param DateTimeZone $zone
     * @return string
     */
    public function periodExpression(
        string $column,
        string $period,
        string $utcStart,
        string $utcEnd,
        DateTimeZone $zone
    ): string {
        $local = $this->localExpression($column, $utcStart, $utcEnd, $zone);

        return sprintf("DATE_FORMAT(%s, '%s')", $local, self::SQL_FORMATS[$period]);
    }

    /**
     * SQL that shifts a UTC datetime column to local time.
     *
     * @param string $column
     * @param string $utcStart
     * @param string $utcEnd
     * @param DateTimeZone $zone
     * @return string
     */
    public function localExpression(string $column, string $utcStart, string $utcEnd, DateTimeZone $zone): string
    {
        $utc = new DateTimeZone('UTC');
        $begin = (new DateTimeImmutable($utcStart, $utc))->getTimestamp();
        $end = (new DateTimeImmutable($utcEnd, $utc))->getTimestamp();
        $transitions = $zone->getTransitions($begin, $end) ?: [['ts' => $begin, 'offset' => 0]];

        $shift = static fn (int $offset): string => sprintf('DATE_ADD(%s, INTERVAL %d SECOND)', $column, $offset);
        if (count($transitions) === 1) {
            return $shift((int)$transitions[0]['offset']);
        }

        $sql = 'CASE';
        $count = count($transitions);
        for ($i = 0; $i < $count - 1; $i++) {
            $until = gmdate('Y-m-d H:i:s', (int)$transitions[$i + 1]['ts']);
            $sql .= sprintf(" WHEN %s < '%s' THEN %s", $column, $until, $shift((int)$transitions[$i]['offset']));
        }

        return $sql . ' ELSE ' . $shift((int)$transitions[$count - 1]['offset']) . ' END';
    }

    /**
     * Every period key from the first to the last local day, in order (so empty periods show as zero rows).
     *
     * @param string $from Y-m-d
     * @param string $to Y-m-d
     * @param string $period
     * @return string[]
     */
    public function periodKeys(string $from, string $to, string $period): array
    {
        $format = self::PHP_FORMATS[$period];
        $start = new DateTimeImmutable($from);
        $start = match ($period) {
            ReportFilter::PERIOD_MONTH => $start->modify('first day of this month'),
            ReportFilter::PERIOD_YEAR => $start->setDate((int)$start->format('Y'), 1, 1),
            default => $start,
        };
        $last = (new DateTimeImmutable($to))->format($format);

        $range = new DatePeriod(
            $start,
            new DateInterval(self::STEPS[$period]),
            new DateTimeImmutable($to . ' 00:00:01')
        );
        $keys = [];
        foreach ($range as $date) {
            $key = $date->format($format);
            $keys[] = $key;
            if ($key === $last) {
                break;
            }
        }

        return $keys;
    }
}

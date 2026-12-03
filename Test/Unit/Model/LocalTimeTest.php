<?php
/**
 * Slova_SalesReport
 * Copyright © Slova. All rights reserved.
 */

declare(strict_types=1);

namespace Slova\SalesReport\Test\Unit\Model;

use DateTimeZone;
use Magento\Framework\Stdlib\DateTime\TimezoneInterface;
use PHPUnit\Framework\TestCase;
use Slova\SalesReport\Model\LocalTime;
use Slova\SalesReport\Model\ReportFilter;

class LocalTimeTest extends TestCase
{
    private LocalTime $localTime;
    private DateTimeZone $bucharest;

    protected function setUp(): void
    {
        $this->localTime = new LocalTime($this->createMock(TimezoneInterface::class));
        $this->bucharest = new DateTimeZone('Europe/Bucharest');
    }

    public function testUtcBoundsFollowTheLocalOffsetOnEachSide(): void
    {
        // 1 Jul is summer time (UTC+3); 1 Dec is winter time (UTC+2).
        $this->assertSame(
            ['2026-06-30 21:00:00', '2026-07-31 21:00:00'],
            $this->localTime->utcBounds('2026-07-01', '2026-07-31', $this->bucharest)
        );
        $this->assertSame(
            ['2026-10-31 22:00:00', '2026-11-30 22:00:00'],
            $this->localTime->utcBounds('2026-11-01', '2026-11-30', $this->bucharest)
        );
    }

    public function testExpressionWithoutDstChangeIsASingleShift(): void
    {
        [$start, $end] = $this->localTime->utcBounds('2026-11-01', '2026-11-30', $this->bucharest);

        $this->assertSame(
            'DATE_ADD(o.created_at, INTERVAL 7200 SECOND)',
            $this->localTime->localExpression('o.created_at', $start, $end, $this->bucharest)
        );
    }

    public function testExpressionSwitchesOffsetAtTheDstChange(): void
    {
        // Summer time ends on 25 Oct 2026 at 01:00 UTC.
        [$start, $end] = $this->localTime->utcBounds('2026-10-01', '2026-10-31', $this->bucharest);

        $this->assertSame(
            "CASE WHEN o.created_at < '2026-10-25 01:00:00' THEN DATE_ADD(o.created_at, INTERVAL 10800 SECOND)"
            . ' ELSE DATE_ADD(o.created_at, INTERVAL 7200 SECOND) END',
            $this->localTime->localExpression('o.created_at', $start, $end, $this->bucharest)
        );
    }

    public function testPeriodExpressionFormatsTheLocalDate(): void
    {
        $sql = $this->localTime->periodExpression(
            'o.created_at',
            ReportFilter::PERIOD_MONTH,
            '2026-10-31 22:00:00',
            '2026-11-30 22:00:00',
            $this->bucharest
        );

        $this->assertSame("DATE_FORMAT(DATE_ADD(o.created_at, INTERVAL 7200 SECOND), '%Y-%m')", $sql);
    }

    public function testPeriodKeysCoverTheWholeRange(): void
    {
        $this->assertSame(
            ['2026-02-27', '2026-02-28', '2026-03-01'],
            $this->localTime->periodKeys('2026-02-27', '2026-03-01', ReportFilter::PERIOD_DAY)
        );
        // Starting mid-month (and on the 31st) still lists every month once.
        $this->assertSame(
            ['2026-01', '2026-02', '2026-03'],
            $this->localTime->periodKeys('2026-01-31', '2026-03-02', ReportFilter::PERIOD_MONTH)
        );
        $this->assertSame(
            ['2025', '2026'],
            $this->localTime->periodKeys('2025-12-31', '2026-01-01', ReportFilter::PERIOD_YEAR)
        );
        $this->assertSame(
            ['2026-12-03'],
            $this->localTime->periodKeys('2026-12-03', '2026-12-03', ReportFilter::PERIOD_DAY)
        );
    }
}

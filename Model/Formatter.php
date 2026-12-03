<?php
/**
 * Slova_SalesReport
 * Copyright © Slova. All rights reserved.
 */

declare(strict_types=1);

namespace Slova\SalesReport\Model;

use DateTimeImmutable;
use IntlDateFormatter;
use Magento\Framework\Locale\ResolverInterface;
use NumberFormatter;

/**
 * Numbers and period labels in the admin user's locale.
 */
class Formatter
{
    private ?NumberFormatter $amount = null;
    private ?NumberFormatter $quantity = null;

    /**
     * @param ResolverInterface $localeResolver
     */
    public function __construct(private readonly ResolverInterface $localeResolver)
    {
    }

    /**
     * 1234.5 → "1.234,50" (ro_RO) / "1,234.50" (en_US); no currency sign, the table says the currency once.
     *
     * @param float|int $value
     * @return string
     */
    public function amount(float|int $value): string
    {
        $this->amount ??= $this->numberFormatter(2);

        return (string)$this->amount->format(round((float)$value, 2) + 0.0);
    }

    /**
     * Whole numbers as such, fractional quantities with up to 2 decimals.
     *
     * @param float|int $value
     * @return string
     */
    public function quantity(float|int $value): string
    {
        $this->quantity ??= $this->numberFormatter(0, 2);

        return (string)$this->quantity->format($value);
    }

    /**
     * "2026-12-03" → "3 dec. 2026", "2026-12" → "decembrie 2026", "2026" → "2026".
     *
     * @param string $key
     * @param string $period
     * @return string
     */
    public function period(string $key, string $period): string
    {
        $pattern = match ($period) {
            ReportFilter::PERIOD_DAY => 'EEE, d MMM y',
            ReportFilter::PERIOD_MONTH => 'LLLL y',
            default => null,
        };
        if ($pattern === null) {
            return $key;
        }

        $date = new DateTimeImmutable($period === ReportFilter::PERIOD_MONTH ? $key . '-01' : $key);
        $formatter = new IntlDateFormatter(
            $this->localeResolver->getLocale(),
            IntlDateFormatter::NONE,
            IntlDateFormatter::NONE,
            'UTC',
            IntlDateFormatter::GREGORIAN,
            $pattern
        );
        $label = (string)$formatter->format($date->setTime(12, 0));

        return mb_strtoupper(mb_substr($label, 0, 1)) . mb_substr($label, 1);
    }

    /**
     * Decimal separator of the admin user's locale ("," for ro_RO, "." for en_US).
     *
     * @return string
     */
    public function decimalSeparator(): string
    {
        $formatter = new NumberFormatter($this->localeResolver->getLocale(), NumberFormatter::DECIMAL);

        return (string)$formatter->getSymbol(NumberFormatter::DECIMAL_SEPARATOR_SYMBOL) ?: '.';
    }

    /**
     * @param int $min
     * @param int|null $max
     * @return NumberFormatter
     */
    private function numberFormatter(int $min, ?int $max = null): NumberFormatter
    {
        $formatter = new NumberFormatter($this->localeResolver->getLocale(), NumberFormatter::DECIMAL);
        $formatter->setAttribute(NumberFormatter::MIN_FRACTION_DIGITS, $min);
        $formatter->setAttribute(NumberFormatter::MAX_FRACTION_DIGITS, $max ?? $min);

        return $formatter;
    }
}

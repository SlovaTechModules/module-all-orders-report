<?php
/**
 * Slova_SalesReport
 * Copyright © Slova. All rights reserved.
 */

declare(strict_types=1);

namespace Slova\SalesReport\Model;

/**
 * The report as a spreadsheet: CSV, or Excel 2003 XML (numbers typed, so Excel reads them in any locale).
 */
class Exporter
{
    /**
     * @param Columns $columns
     * @param Formatter $formatter
     * @param StatusSource $statusSource
     */
    public function __construct(
        private readonly Columns $columns,
        private readonly Formatter $formatter,
        private readonly StatusSource $statusSource
    ) {
    }

    /**
     * CSV the way Excel opens it in the admin user's locale: where the decimal separator is a comma
     * (ro_RO, de_DE, fr_FR…) columns are separated by ";" and decimals use ","; elsewhere "," and ".".
     *
     * @param ReportFilter $filter
     * @param ReportResult $result
     * @return string UTF-8 with BOM, so Excel shows diacritics
     */
    public function toCsv(ReportFilter $filter, ReportResult $result): string
    {
        $decimal = $this->formatter->decimalSeparator() === ',' ? ',' : '.';
        $delimiter = $decimal === ',' ? ';' : ',';

        $stream = fopen('php://temp', 'r+');
        foreach ($this->table($filter, $result) as $row) {
            fputcsv($stream, array_map(
                static fn ($cell): string => is_float($cell) ? number_format($cell, 2, $decimal, '') : (string)$cell,
                $row
            ), $delimiter, '"', '');
        }
        rewind($stream);
        $csv = (string)stream_get_contents($stream);
        fclose($stream);

        return "\xEF\xBB\xBF" . $csv;
    }

    /**
     * @param ReportFilter $filter
     * @param ReportResult $result
     * @return string
     */
    public function toExcelXml(ReportFilter $filter, ReportResult $result): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<?mso-application progid="Excel.Sheet"?>' . "\n"
            . '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"'
            . ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">'
            . '<Styles><Style ss:ID="money"><NumberFormat ss:Format="#,##0.00"/></Style>'
            . '<Style ss:ID="bold"><Font ss:Bold="1"/></Style></Styles>'
            . '<Worksheet ss:Name="' . $this->xml((string)__('All Orders')) . '"><Table>';

        foreach ($this->table($filter, $result) as $row) {
            $bold = isset($row[0]) && is_string($row[0]) && in_array($row[0], $this->boldLabels(), true);
            $xml .= '<Row>';
            foreach ($row as $cell) {
                if (is_float($cell)) {
                    $xml .= '<Cell ss:StyleID="money"><Data ss:Type="Number">' . round($cell, 2) . '</Data></Cell>';
                } elseif (is_int($cell)) {
                    $xml .= '<Cell><Data ss:Type="Number">' . $cell . '</Data></Cell>';
                } else {
                    $style = $bold ? ' ss:StyleID="bold"' : '';
                    $xml .= '<Cell' . $style . '><Data ss:Type="String">'
                        . $this->xml((string)$cell) . '</Data></Cell>';
                }
            }
            $xml .= '</Row>';
        }

        return $xml . '</Table></Worksheet></Workbook>';
    }

    /**
     * File name without extension, e.g. "all-orders-2026-11-01-2026-11-30".
     *
     * @param ReportFilter $filter
     * @return string
     */
    public function fileName(ReportFilter $filter): string
    {
        return 'all-orders-' . $filter->from . '-' . $filter->to;
    }

    /**
     * Rows of the export: filter summary, then the tables (channel when the store sells on a marketplace, status, payment method). Amounts are floats, counts ints.
     *
     * @param ReportFilter $filter
     * @param ReportResult $result
     * @return array<int, array<int, string|int|float>>
     */
    private function table(ReportFilter $filter, ReportResult $result): array
    {
        $headings = array_map('strval', $this->columns->getHeadings());
        $statuses = $filter->statuses
            ? implode(', ', array_map([$this->statusSource, 'getLabel'], $filter->statuses))
            : (string)__('All statuses');

        $rows = [
            [(string)__('All Orders')],
            [(string)__('First day'), $filter->from, (string)__('Last day'), $filter->to],
            [(string)__('Order statuses'), $statuses],
            [(string)__('Amounts in %1, base currency', $result->currency)],
            [],
            array_merge([(string)__('Period')], $headings),
        ];
        foreach ($result->periods as $row) {
            $rows[] = $this->line($this->formatter->period($row['key'], $filter->period), $row);
        }
        $rows[] = $this->line((string)__('Total'), $result->totals);

        $tables = [[__('Status'), $result->statuses], [__('Payment method'), $result->payments]];
        if ($result->channels) {
            array_unshift($tables, [__('Channel'), $result->channels]);
        }
        foreach ($tables as [$title, $data]) {
            $rows[] = [];
            $rows[] = array_merge([(string)$title], $headings);
            foreach ($data as $row) {
                $rows[] = $this->line((string)$row['label'], $row);
            }
        }

        return $rows;
    }

    /**
     * @param string $label
     * @param array<string, mixed> $row
     * @return array<int, string|int|float>
     */
    private function line(string $label, array $row): array
    {
        $line = [$label];
        foreach (array_keys($this->columns->getHeadings()) as $column) {
            $value = (float)$row[$column];
            $whole = $column === 'orders' || ($column === 'qty' && floor($value) === $value);
            $line[] = $whole ? (int)$value : $value;
        }

        return $line;
    }

    /**
     * Row labels drawn in bold in Excel.
     *
     * @return string[]
     */
    private function boldLabels(): array
    {
        return [
            (string)__('All Orders'),
            (string)__('Period'),
            (string)__('Total'),
            (string)__('Channel'),
            (string)__('Status'),
            (string)__('Payment method'),
        ];
    }

    /**
     * @param string $value
     * @return string
     */
    private function xml(string $value): string
    {
        return htmlspecialchars($value, ENT_XML1 | ENT_QUOTES, 'UTF-8');
    }
}

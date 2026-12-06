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
     * @param ChannelSource $channelSource
     */
    public function __construct(
        private readonly Columns $columns,
        private readonly Formatter $formatter,
        private readonly StatusSource $statusSource,
        private readonly ChannelSource $channelSource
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
        return $this->csv($this->table($filter, $result));
    }

    /**
     * @param ReportFilter $filter
     * @param ReportResult $result
     * @return string
     */
    public function toExcelXml(ReportFilter $filter, ReportResult $result): string
    {
        return $this->excelXml($this->table($filter, $result), (string)__('All Orders'));
    }

    /**
     * The products page as CSV, laid out like toCsv().
     *
     * @param ReportFilter $filter
     * @param ProductReportResult $result
     * @return string
     */
    public function productsToCsv(ReportFilter $filter, ProductReportResult $result): string
    {
        return $this->csv($this->productTable($filter, $result));
    }

    /**
     * @param ReportFilter $filter
     * @param ProductReportResult $result
     * @return string
     */
    public function productsToExcelXml(ReportFilter $filter, ProductReportResult $result): string
    {
        return $this->excelXml($this->productTable($filter, $result), (string)__('All Ordered Products'));
    }

    /**
     * @param array<int, array<int, string|int|float>> $rows
     * @return string UTF-8 with BOM, so Excel shows diacritics
     */
    private function csv(array $rows): string
    {
        $decimal = $this->formatter->decimalSeparator() === ',' ? ',' : '.';
        $delimiter = $decimal === ',' ? ';' : ',';

        $stream = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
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
     * Excel 2003 XML: amounts and counts typed as numbers, so Excel reads them in any locale.
     *
     * @param array<int, array<int, string|int|float>> $rows
     * @param string $sheet Worksheet name
     * @return string
     */
    private function excelXml(array $rows, string $sheet): string
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<?mso-application progid="Excel.Sheet"?>' . "\n"
            . '<Workbook xmlns="urn:schemas-microsoft-com:office:spreadsheet"'
            . ' xmlns:ss="urn:schemas-microsoft-com:office:spreadsheet">'
            . '<Styles><Style ss:ID="money"><NumberFormat ss:Format="#,##0.00"/></Style>'
            . '<Style ss:ID="bold"><Font ss:Bold="1"/></Style></Styles>'
            . '<Worksheet ss:Name="' . $this->xml(mb_substr($sheet, 0, 31)) . '"><Table>';

        foreach ($rows as $row) {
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
     * File name of the products export, without extension.
     *
     * @param ReportFilter $filter
     * @return string
     */
    public function productsFileName(ReportFilter $filter): string
    {
        return 'all-ordered-products-' . $filter->from . '-' . $filter->to;
    }

    /**
     * Rows of the products export: filter summary, the products ordered with their total, then the
     * products given free with theirs.
     *
     * @param ReportFilter $filter
     * @param ProductReportResult $result
     * @return array<int, array<int, string|int|float>>
     */
    private function productTable(ReportFilter $filter, ProductReportResult $result): array
    {
        $headings = array_map('strval', $this->columns->getProductHeadings());
        $rows = $this->header((string)__('All Ordered Products'), $filter, $result->currency);
        $rows[] = array_merge([(string)__('Ordered product'), 'SKU'], array_values($headings));
        foreach ($result->sold as $row) {
            $rows[] = $this->productLine($row['label'], $row['sku'], $row, array_keys($headings));
        }
        $rows[] = $this->productLine((string)__('Total'), '', $result->soldTotals, array_keys($headings));

        $rows[] = [];
        $rows[] = [(string)__('Product given free'), 'SKU', $headings['qty']];
        foreach ($result->gifts as $row) {
            $rows[] = $this->productLine($row['label'], $row['sku'], $row, ['qty']);
        }
        $rows[] = $this->productLine((string)__('Total'), '', $result->giftTotals, ['qty']);

        return $rows;
    }

    /**
     * @param string $label
     * @param string $sku
     * @param array<string, mixed> $row
     * @param string[] $columns
     * @return array<int, string|int|float>
     */
    private function productLine(string $label, string $sku, array $row, array $columns): array
    {
        $line = [$label, $sku];
        foreach ($columns as $column) {
            $value = (float)$row[$column];
            $line[] = $column === 'qty' && floor($value) === $value ? (int)$value : $value;
        }

        return $line;
    }

    /**
     * Title, range, statuses, channel (when filtered) and currency: the first lines of every export.
     *
     * @param string $title
     * @param ReportFilter $filter
     * @param string $currency
     * @return array<int, array<int, string>>
     */
    private function header(string $title, ReportFilter $filter, string $currency): array
    {
        $statuses = $filter->statuses
            ? implode(', ', array_map([$this->statusSource, 'getLabel'], $filter->statuses))
            : (string)__('All statuses');

        $rows = [
            [$title],
            [(string)__('First day'), $filter->from, (string)__('Last day'), $filter->to],
            [(string)__('Order statuses'), $statuses],
        ];
        if ($filter->channel !== null) {
            $rows[] = [(string)__('Sales channel'), $this->channelSource->getLabel($filter->channel)];
        }
        $rows[] = [(string)__('Amounts in %1, base currency', $currency)];
        $rows[] = [];

        return $rows;
    }

    /**
     * Rows of the export: filter summary, then the tables (channel when the store sells on a
     * marketplace, status, payment method). Amounts are floats, counts ints.
     *
     * @param ReportFilter $filter
     * @param ReportResult $result
     * @return array<int, array<int, string|int|float>>
     */
    private function table(ReportFilter $filter, ReportResult $result): array
    {
        $headings = array_map('strval', $this->columns->getHeadings());
        $rows = $this->header((string)__('All Orders'), $filter, $result->currency);
        $rows[] = array_merge([(string)__('Period')], $headings);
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
            (string)__('All Ordered Products'),
            (string)__('Ordered product'),
            (string)__('Product given free'),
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

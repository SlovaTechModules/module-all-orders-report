<?php
/**
 * Slova_SalesReport
 * Copyright © Slova. All rights reserved.
 */

declare(strict_types=1);

namespace Slova\SalesReport\ViewModel;

use DateTimeImmutable;
use Magento\Backend\Model\UrlInterface;
use Magento\Framework\App\RequestInterface;
use Magento\Framework\AuthorizationInterface;
use Magento\Framework\Phrase;
use Magento\Framework\View\Element\Block\ArgumentInterface;
use Magento\Store\Model\StoreManagerInterface;
use Slova\SalesReport\Model\ChannelSource;
use Slova\SalesReport\Model\Columns;
use Slova\SalesReport\Model\FilterResolver;
use Slova\SalesReport\Model\Formatter;
use Slova\SalesReport\Model\LocalTime;
use Slova\SalesReport\Model\ProductReportProvider;
use Slova\SalesReport\Model\ProductReportResult;
use Slova\SalesReport\Model\ReportFilter;
use Slova\SalesReport\Model\ReportProvider;
use Slova\SalesReport\Model\ReportResult;
use Slova\SalesReport\Model\StatusSource;

/**
 * Everything the two pages show: All Orders (report.phtml) and All Ordered Products (products.phtml),
 * with the filter they share (filter.phtml).
 */
class Report implements ArgumentInterface
{
    public const PAGE_ORDERS = 'orders';
    public const PAGE_PRODUCTS = 'products';

    private const PAGES = [
        self::PAGE_ORDERS => 'Slova_SalesReport::all_orders',
        self::PAGE_PRODUCTS => 'Slova_SalesReport::ordered_products',
    ];

    private ?ReportFilter $filter = null;
    private ?ReportResult $result = null;
    private ?ProductReportResult $productResult = null;

    /**
     * @param RequestInterface $request
     * @param FilterResolver $filterResolver
     * @param ReportProvider $reportProvider
     * @param StatusSource $statusSource
     * @param Columns $columns
     * @param Formatter $formatter
     * @param LocalTime $localTime
     * @param StoreManagerInterface $storeManager
     * @param UrlInterface $url
     * @param ProductReportProvider $productReportProvider
     * @param AuthorizationInterface $authorization
     * @param ChannelSource $channelSource
     */
    public function __construct(
        private readonly RequestInterface $request,
        private readonly FilterResolver $filterResolver,
        private readonly ReportProvider $reportProvider,
        private readonly StatusSource $statusSource,
        private readonly Columns $columns,
        private readonly Formatter $formatter,
        private readonly LocalTime $localTime,
        private readonly StoreManagerInterface $storeManager,
        private readonly UrlInterface $url,
        private readonly ProductReportProvider $productReportProvider,
        private readonly AuthorizationInterface $authorization,
        private readonly ChannelSource $channelSource
    ) {
    }

    /**
     * Channels for the filter (value => label); empty when the store sells on no marketplace.
     *
     * @return array<string, string>
     */
    public function getChannelOptions(): array
    {
        $options = [];
        foreach ($this->channelSource->getChannels() as $channel) {
            $options[$channel] = $this->channelSource->getLabel($channel);
        }

        return $options;
    }

    /**
     * The page being shown: orders or products (the controller of the request).
     *
     * @return string
     */
    public function getPage(): string
    {
        return $this->request->getControllerName() === self::PAGE_PRODUCTS ? self::PAGE_PRODUCTS : self::PAGE_ORDERS;
    }

    /**
     * Links between the two pages, keeping the filter; empty when the role may open only one of them.
     *
     * @return array<int, array{label: string, url: string, current: bool}>
     */
    public function getTabs(): array
    {
        $labels = [self::PAGE_ORDERS => __('All Orders'), self::PAGE_PRODUCTS => __('All Ordered Products')];
        $tabs = [];
        foreach (self::PAGES as $page => $resource) {
            if (!$this->authorization->isAllowed($resource)) {
                return [];
            }
            $tabs[] = [
                'label' => (string)$labels[$page],
                'url' => $this->url->getUrl(
                    'slova_salesreport/' . $page . '/index',
                    ['_query' => $this->getFilter()->toQuery()]
                ),
                'current' => $page === $this->getPage(),
            ];
        }

        return $tabs;
    }

    /**
     * @return ProductReportResult
     */
    public function getProductResult(): ProductReportResult
    {
        return $this->productResult ??= $this->productReportProvider->fetch($this->getFilter());
    }

    /**
     * @return array<string, Phrase>
     */
    public function getProductHeadings(): array
    {
        return $this->columns->getProductHeadings();
    }

    /**
     * @return ReportFilter
     */
    public function getFilter(): ReportFilter
    {
        return $this->filter ??= $this->filterResolver->resolve($this->request);
    }

    /**
     * @return ReportResult
     */
    public function getResult(): ReportResult
    {
        return $this->result ??= $this->reportProvider->fetch($this->getFilter());
    }

    /**
     * @return array<string, Phrase>
     */
    public function getHeadings(): array
    {
        return $this->columns->getHeadings();
    }

    /**
     * @param string $column
     * @return string
     */
    public function getHint(string $column): string
    {
        $hints = $this->getPage() === self::PAGE_PRODUCTS
            ? $this->columns->getProductHints()
            : $this->columns->getHints();

        return (string)($hints[$column] ?? '');
    }

    /**
     * Columns after the total, drawn lighter (extra information, not part of the sum).
     *
     * @param string $column
     * @return bool
     */
    public function isSecondary(string $column): bool
    {
        return in_array($column, ['discount_net', 'paid'], true);
    }

    /**
     * @param string $column
     * @param float|int $value
     * @return string
     */
    public function formatCell(string $column, float|int $value): string
    {
        if ($column === 'orders') {
            return (string)(int)$value;
        }

        return $this->columns->isAmount($column)
            ? $this->formatter->amount($value)
            : $this->formatter->quantity($value);
    }

    /**
     * Extra classes of a column's cells: secondary columns are lighter, the first of them has a divider;
     * a loss is red, the total kept bold.
     *
     * @param string $column
     * @param float|int $value The cell's figure; none for headings
     * @return string
     */
    public function getCellClass(string $column, float|int $value = 0): string
    {
        $class = $this->isSecondary($column) ? ' slova-sr__secondary' : '';

        return $class . match (true) {
            $column === 'discount_net' => ' slova-sr__split',
            $column === 'lost' && $value < 0 => ' slova-sr__lost',
            $column === 'kept' => ' slova-sr__kept',
            default => '',
        };
    }

    /**
     * @param string $key
     * @return string
     */
    public function formatPeriod(string $key): string
    {
        return $this->formatter->period($key, $this->getFilter()->period);
    }

    /**
     * True for weekend days in the day view (drawn shaded).
     *
     * @param string $key
     * @return bool
     */
    public function isWeekend(string $key): bool
    {
        return $this->getFilter()->period === ReportFilter::PERIOD_DAY
            && (int)(new DateTimeImmutable($key))->format('N') >= 6;
    }

    /**
     * @return array<string, string>
     */
    public function getStatusOptions(): array
    {
        return $this->statusSource->getLabels();
    }

    /**
     * @param string $code
     * @return bool
     */
    public function isStatusSelected(string $code): bool
    {
        $statuses = $this->getFilter()->statuses;

        return !$statuses || in_array($code, $statuses, true);
    }

    /**
     * Does any order have this status now? The others are drawn grey.
     *
     * @param string $code
     * @return bool
     */
    public function isStatusUsed(string $code): bool
    {
        return in_array($code, $this->statusSource->getUsed(), true);
    }

    /**
     * Statuses whose money is lost (drawn red in the filter).
     *
     * @return string[]
     */
    public function getLostStatuses(): array
    {
        return $this->statusSource->getLostStatuses();
    }

    /**
     * Store views for the filter; empty when there is only one (no select then).
     *
     * @return array<int, string>
     */
    public function getStoreOptions(): array
    {
        if ($this->storeManager->isSingleStoreMode()) {
            return [];
        }
        $options = [];
        foreach ($this->storeManager->getStores() as $store) {
            $options[(int)$store->getId()] = $store->getWebsite()->getName() . ' / ' . $store->getName();
        }

        return count($options) > 1 ? $options : [];
    }

    /**
     * @return array<string, Phrase>
     */
    public function getPeriodOptions(): array
    {
        return [
            ReportFilter::PERIOD_DAY => __('Per day'),
            ReportFilter::PERIOD_MONTH => __('Per month'),
            ReportFilter::PERIOD_YEAR => __('Per year'),
        ];
    }

    /**
     * One-click ranges: label => [from, to]. "Last month" and "Last year" are whole periods.
     *
     * @return array<string, array{0: string, 1: string}>
     */
    public function getQuickRanges(): array
    {
        $today = new DateTimeImmutable($this->localTime->today($this->localTime->getZone()));
        $lastMonth = $today->modify('first day of last month');

        return [
            (string)__('Today') => [$today->format('Y-m-d'), $today->format('Y-m-d')],
            (string)__('Last 7 days') => [$today->modify('-6 days')->format('Y-m-d'), $today->format('Y-m-d')],
            (string)__('This month') => [$today->format('Y-m-01'), $today->format('Y-m-d')],
            (string)__('Last month') => [$lastMonth->format('Y-m-d'), $lastMonth->format('Y-m-t')],
            (string)__('This year') => [$today->format('Y-01-01'), $today->format('Y-m-d')],
            (string)__('Last year') => [
                $today->modify('-1 year')->format('Y-01-01'),
                $today->modify('-1 year')->format('Y-12-31'),
            ],
        ];
    }

    /**
     * Link to a quick range, keeping the other filters.
     *
     * @param string $from
     * @param string $to
     * @return string
     */
    public function getRangeUrl(string $from, string $to): string
    {
        $query = ['from' => $from, 'to' => $to] + $this->getFilter()->toQuery();

        return $this->url->getUrl('slova_salesreport/' . $this->getPage() . '/index', ['_query' => $query]);
    }

    /**
     * Is this quick range the one shown now?
     *
     * @param string $from
     * @param string $to
     * @return bool
     */
    public function isCurrentRange(string $from, string $to): bool
    {
        return $this->getFilter()->from === $from && $this->getFilter()->to === $to;
    }

    /**
     * @return string
     */
    public function getFormUrl(): string
    {
        return $this->url->getUrl('slova_salesreport/' . $this->getPage() . '/index');
    }

    /**
     * @param string $format csv|xml
     * @return string
     */
    public function getExportUrl(string $format): string
    {
        $query = ['format' => $format] + $this->getFilter()->toQuery();

        return $this->url->getUrl('slova_salesreport/' . $this->getPage() . '/export', ['_query' => $query]);
    }
}

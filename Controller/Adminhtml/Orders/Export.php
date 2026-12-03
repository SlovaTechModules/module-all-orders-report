<?php
/**
 * Slova_SalesReport
 * Copyright © Slova. All rights reserved.
 */

declare(strict_types=1);

namespace Slova\SalesReport\Controller\Adminhtml\Orders;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\ResultFactory;
use Slova\SalesReport\Model\Exporter;
use Slova\SalesReport\Model\FilterResolver;
use Slova\SalesReport\Model\ReportProvider;

/**
 * Downloads the report with the current filter: ?format=csv (default) or ?format=xml (Excel).
 */
class Export extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Slova_SalesReport::all_orders';

    /**
     * @param Context $context
     * @param FilterResolver $filterResolver
     * @param ReportProvider $reportProvider
     * @param Exporter $exporter
     */
    public function __construct(
        Context $context,
        private readonly FilterResolver $filterResolver,
        private readonly ReportProvider $reportProvider,
        private readonly Exporter $exporter
    ) {
        parent::__construct($context);
    }

    /**
     * @inheritdoc
     */
    public function execute(): Raw
    {
        $filter = $this->filterResolver->resolve($this->getRequest());
        $result = $this->reportProvider->fetch($filter);
        $excel = $this->getRequest()->getParam('format') === 'xml';

        $body = $excel ? $this->exporter->toExcelXml($filter, $result) : $this->exporter->toCsv($filter, $result);
        $fileName = $this->exporter->fileName($filter) . ($excel ? '.xml' : '.csv');

        /** @var Raw $raw */
        $raw = $this->resultFactory->create(ResultFactory::TYPE_RAW);
        $contentType = $excel ? 'application/vnd.ms-excel; charset=UTF-8' : 'text/csv; charset=UTF-8';
        $raw->setHeader('Content-Type', $contentType, true)
            ->setHeader('Content-Disposition', 'attachment; filename="' . $fileName . '"', true)
            ->setHeader('Cache-Control', 'no-store', true)
            ->setContents($body);

        return $raw;
    }
}

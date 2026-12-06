<?php
/**
 * Slova_SalesReport
 * Copyright © Slova. All rights reserved.
 */

declare(strict_types=1);

namespace Slova\SalesReport\Controller\Adminhtml\Products;

use Magento\Backend\App\Action;
use Magento\Backend\App\Action\Context;
use Magento\Framework\App\Action\HttpGetActionInterface;
use Magento\Framework\Controller\Result\Raw;
use Magento\Framework\Controller\ResultFactory;
use Slova\SalesReport\Model\Exporter;
use Slova\SalesReport\Model\FilterResolver;
use Slova\SalesReport\Model\ProductReportProvider;

/**
 * Downloads the products page with the current filter: ?format=csv (default) or ?format=xml (Excel).
 */
class Export extends Action implements HttpGetActionInterface
{
    public const ADMIN_RESOURCE = 'Slova_SalesReport::ordered_products';

    /**
     * @param Context $context
     * @param FilterResolver $filterResolver
     * @param ProductReportProvider $productReportProvider
     * @param Exporter $exporter
     */
    public function __construct(
        Context $context,
        private readonly FilterResolver $filterResolver,
        private readonly ProductReportProvider $productReportProvider,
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
        $result = $this->productReportProvider->fetch($filter);
        $excel = $this->getRequest()->getParam('format') === 'xml';

        $body = $excel
            ? $this->exporter->productsToExcelXml($filter, $result)
            : $this->exporter->productsToCsv($filter, $result);
        $fileName = $this->exporter->productsFileName($filter) . ($excel ? '.xml' : '.csv');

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

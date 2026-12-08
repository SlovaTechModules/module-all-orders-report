<?php
/**
 * Slova_SalesReport
 * Copyright © Slova. All rights reserved.
 */

declare(strict_types=1);

namespace Slova\SalesReport\Test\Unit\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;
use Magento\Framework\App\ResourceConnection;
use Magento\Sales\Model\Order\Config as OrderConfig;
use Magento\Sales\Model\ResourceModel\Order\Status\CollectionFactory as StatusCollectionFactory;
use PHPUnit\Framework\TestCase;
use Slova\SalesReport\Model\StatusSource;

class StatusSourceTest extends TestCase
{
    /**
     * Statuses per state of a store with a custom "payment failed" status and a custom return status.
     */
    private const STATES = [
        'canceled' => ['canceled' => 'Canceled'],
        'closed' => ['closed' => 'Closed', 'returned' => 'Returned'],
        'holded' => ['holded' => 'On Hold'],
        'pending_payment' => ['pending_payment' => 'Pending Payment', 'payment_failed' => 'Payment Failed'],
        'payment_review' => ['payment_review' => 'Payment Review'],
        'processing' => ['processing' => 'Processing'],
    ];

    private function excluded(mixed $configValue): array
    {
        $orderConfig = $this->createStub(OrderConfig::class);
        $orderConfig->method('getStateStatuses')->willReturnCallback(
            static fn ($state): array => self::STATES[$state] ?? []
        );
        $scopeConfig = $this->createStub(ScopeConfigInterface::class);
        $scopeConfig->method('getValue')->willReturn($configValue);

        $source = new StatusSource(
            $this->createStub(StatusCollectionFactory::class),
            $orderConfig,
            $this->createStub(ResourceConnection::class),
            $scopeConfig
        );
        $excluded = $source->getExcludedStatuses();
        sort($excluded);

        return $excluded;
    }

    public function testNotConfiguredLeavesOutTheStatesWhoseMoneyIsNotCollected(): void
    {
        $this->assertSame(
            ['canceled', 'closed', 'holded', 'payment_failed', 'payment_review', 'pending_payment', 'returned'],
            $this->excluded(null)
        );
    }

    public function testSavedEmptyLeavesOutNothing(): void
    {
        $this->assertSame([], $this->excluded(''));
    }

    public function testConfiguredListIsTakenAsIs(): void
    {
        $this->assertSame(['canceled', 'preorder'], $this->excluded('preorder,canceled'));
    }
}

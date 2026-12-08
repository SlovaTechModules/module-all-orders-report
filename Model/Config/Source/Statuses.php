<?php
/**
 * Slova_SalesReport
 * Copyright © Slova. All rights reserved.
 */

declare(strict_types=1);

namespace Slova\SalesReport\Model\Config\Source;

use Magento\Framework\Data\OptionSourceInterface;
use Slova\SalesReport\Model\StatusSource;

/**
 * The statuses the report's filter lists, for the "left out by default" setting.
 */
class Statuses implements OptionSourceInterface
{
    /**
     * @param StatusSource $statusSource
     */
    public function __construct(
        private readonly StatusSource $statusSource
    ) {
    }

    /**
     * Code => label of every status the filter lists.
     *
     * @return array<int, array{value: string, label: string}>
     */
    public function toOptionArray(): array
    {
        $options = [];
        foreach ($this->statusSource->getLabels() as $code => $label) {
            $options[] = ['value' => (string)$code, 'label' => $label];
        }

        return $options;
    }
}

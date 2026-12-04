<?php
/**
 * Slova_SalesReport
 * Copyright © Slova. All rights reserved.
 */

declare(strict_types=1);

namespace Slova\SalesReport\Model;

use Magento\Framework\App\Config\ScopeConfigInterface;

/**
 * Sales channels: the store's own website, and each marketplace whose orders are imported into Magento.
 *
 * Marketplace connectors give their imported orders a payment method of their own, so the channel of
 * an order is read from its payment method. The map (payment method code => marketplace name) comes
 * from di.xml; a connector not listed there is added with a di.xml in any module:
 *
 *     <type name="Slova\SalesReport\Model\ChannelSource">
 *         <arguments>
 *             <argument name="marketplaces" xsi:type="array">
 *                 <item name="payment_method_code" xsi:type="string">Marketplace name</item>
 *             </argument>
 *         </arguments>
 *     </type>
 */
class ChannelSource
{
    /**
     * @param ScopeConfigInterface $scopeConfig
     * @param array<string, string> $marketplaces Payment method code => marketplace name
     */
    public function __construct(
        private readonly ScopeConfigInterface $scopeConfig,
        private readonly array $marketplaces = []
    ) {
    }

    /**
     * Marketplaces whose payment method is installed (it has a model in configuration).
     *
     * @return string[] Marketplace names, each once
     */
    public function getInstalled(): array
    {
        $names = [];
        foreach ($this->marketplaces as $code => $name) {
            if ($this->scopeConfig->getValue('payment/' . $code . '/model')) {
                $names[] = (string)$name;
            }
        }

        return array_values(array_unique($names));
    }

    /**
     * Rows per channel, from the rows per payment method: the store's own website first, then each
     * marketplace, the largest total first. Installed marketplaces with no orders in the range are
     * kept as zero rows. Empty when no marketplace is installed and no order came from one: the
     * table would only repeat the totals.
     *
     * @param array<int, array<string, mixed>> $payments Rows keyed 'key' (payment method code)
     * @param string[] $columns The numeric columns of a row
     * @param string $websiteLabel Name of the store's own website
     * @return array<int, array<string, mixed>>
     */
    public function group(array $payments, array $columns, string $websiteLabel): array
    {
        $installed = $this->getInstalled();
        $website = ['key' => '', 'label' => $websiteLabel] + array_fill_keys($columns, 0);
        $marketplaces = [];
        foreach ($installed as $name) {
            $marketplaces[$name] = ['key' => $name, 'label' => $name] + array_fill_keys($columns, 0);
        }

        foreach ($payments as $row) {
            $name = $this->marketplaces[(string)$row['key']] ?? null;
            if ($name === null) {
                $target = &$website;
            } else {
                $name = (string)$name;
                $marketplaces[$name] ??= ['key' => $name, 'label' => $name] + array_fill_keys($columns, 0);
                $target = &$marketplaces[$name];
            }
            foreach ($columns as $column) {
                $target[$column] += $row[$column];
            }
            unset($target);
        }

        if (!$marketplaces) {
            return [];
        }
        $marketplaces = array_values($marketplaces);
        usort($marketplaces, static fn (array $a, array $b): int => $b['grand_total'] <=> $a['grand_total']);

        return array_merge([$website], $marketplaces);
    }
}

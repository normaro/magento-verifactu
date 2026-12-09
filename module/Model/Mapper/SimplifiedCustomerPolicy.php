<?php
/**
 * Copyright (c) Iurii Tkachenko. Licensed under OSL-3.0, see LICENSE.
 */
declare(strict_types=1);

namespace Normaro\Verifactu\Model\Mapper;

use Normaro\Verifactu\Model\Config;
use Normaro\Verifactu\Model\Provider\CustomerData;

/**
 * Marks the customer of a sale that must become a simplified invoice: a Spanish sale without NIF
 * below the simplified invoice limit. It must not use a provider contact that has a tax ID.
 *
 * No provider call here: the contact is chosen when the sale is sent, see Model\SimplifiedContact.
 */
class SimplifiedCustomerPolicy
{
    /**
     * @param Config $config
     */
    public function __construct(
        private readonly Config $config
    ) {
    }

    /**
     * The customer, marked when the sale must be a simplified invoice.
     *
     * @param CustomerData $customer
     * @param float $grandTotal sale total incl. IVA
     * @param int $storeId
     * @return CustomerData
     */
    public function apply(CustomerData $customer, float $grandTotal, int $storeId): CustomerData
    {
        if ($customer->country !== 'ES'
            || ($customer->taxId !== null && $customer->taxId !== '')
            || $grandTotal >= $this->config->getThreshold($storeId)
        ) {
            return $customer;
        }
        return $customer->asSimplified();
    }
}

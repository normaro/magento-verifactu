<?php
/**
 * Copyright (c) Iurii Tkachenko. Licensed under OSL-3.0, see LICENSE.
 */
declare(strict_types=1);

namespace Normaro\Verifactu\Model;

use Magento\Sales\Model\Order;
use Normaro\Verifactu\Api\ProviderInterface;
use Normaro\Verifactu\Model\Provider\DocumentData;
use Normaro\Verifactu\Model\Provider\Exception\PermanentException;
use Normaro\Verifactu\Model\Provider\Exception\TransientException;
use Normaro\Verifactu\Model\ResourceModel\CustomerContact;

/**
 * Gives a simplified sale a provider contact without a tax ID, right before it is sent.
 *
 * Quaderno issues a full invoice when the contact has a tax ID, even if the sale has none, and
 * without a contact ID it looks for a contact by email. So the sale always carries the ID of a
 * contact that has just been checked: a sale with a tax ID for the same email may have written the
 * tax ID on it. A registered customer keeps one such contact; a guest gets a new one per sale.
 */
class SimplifiedContact
{
    /**
     * @param ProviderInterface $provider
     * @param CustomerContact $customerContact
     * @param DocumentRepository $documentRepository
     * @param Config $config
     */
    public function __construct(
        private readonly ProviderInterface $provider,
        private readonly CustomerContact $customerContact,
        private readonly DocumentRepository $documentRepository,
        private readonly Config $config
    ) {
    }

    /**
     * The document with its checked contact; any other document is returned as it is.
     *
     * The contact ID is saved on the row before the sale is sent, so a retry or Resend uses it again.
     *
     * @param Document $row
     * @param DocumentData $data
     * @param Order $order
     * @return DocumentData
     * @throws TransientException
     * @throws PermanentException
     */
    public function prepare(Document $row, DocumentData $data, Order $order): DocumentData
    {
        if (!$data->customer->simplified) {
            return $data;
        }
        $customerId = $order->getCustomerIsGuest() ? 0 : (int)$order->getCustomerId();
        $environment = $this->config->getEnvironment($data->storeId);
        $stored = $customerId > 0 ? $this->customerContact->getSimplified($customerId, $environment) : null;

        $contactId = $this->firstUsable([(string)$row->getData('quaderno_contact_id'), (string)$stored], $data->storeId)
            ?? $this->provider->createContact($data->customer, $data->storeId);

        if ($customerId > 0 && $contactId !== $stored) {
            $this->customerContact->saveSimplified($customerId, $environment, $contactId);
        }
        if ($contactId !== (string)$row->getData('quaderno_contact_id')) {
            $row->setData('quaderno_contact_id', $contactId);
            $this->documentRepository->save($row);
        }
        return $data->withCustomer($data->customer->withContact($contactId));
    }

    /**
     * First contact that still exists and has no tax ID.
     *
     * @param string[] $contactIds
     * @param int $storeId
     * @return string|null
     * @throws TransientException
     * @throws PermanentException
     */
    private function firstUsable(array $contactIds, int $storeId): ?string
    {
        foreach (array_unique(array_filter($contactIds)) as $contactId) {
            if ($this->provider->contactHasTaxId($contactId, $storeId) === false) {
                return $contactId;
            }
        }
        return null;
    }
}

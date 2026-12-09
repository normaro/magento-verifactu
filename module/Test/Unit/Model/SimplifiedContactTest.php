<?php
/**
 * Copyright (c) Iurii Tkachenko. Licensed under OSL-3.0, see LICENSE.
 */
declare(strict_types=1);

namespace Normaro\Verifactu\Test\Unit\Model;

use Magento\Sales\Model\Order;
use Normaro\Verifactu\Api\ProviderInterface;
use Normaro\Verifactu\Model\Config;
use Normaro\Verifactu\Model\Document;
use Normaro\Verifactu\Model\DocumentRepository;
use Normaro\Verifactu\Model\Provider\CustomerData;
use Normaro\Verifactu\Model\Provider\DocumentData;
use Normaro\Verifactu\Model\Provider\Exception\TransientException;
use Normaro\Verifactu\Model\ResourceModel\CustomerContact;
use Normaro\Verifactu\Model\SimplifiedContact;
use PHPUnit\Framework\MockObject\MockObject;
use PHPUnit\Framework\TestCase;

/**
 * A simplified sale is sent with a contact that has just been checked to have no tax ID.
 */
class SimplifiedContactTest extends TestCase
{
    private const CUSTOMER_ID = 7;

    /**
     * @var ProviderInterface&MockObject
     */
    private ProviderInterface $provider;

    /**
     * @var CustomerContact&MockObject
     */
    private CustomerContact $contacts;

    /**
     * @var DocumentRepository&MockObject
     */
    private DocumentRepository $repository;

    /**
     * @var SimplifiedContact
     */
    private SimplifiedContact $simplifiedContact;

    /**
     * @inheritdoc
     */
    protected function setUp(): void
    {
        $this->provider = $this->createMock(ProviderInterface::class);
        $this->contacts = $this->createMock(CustomerContact::class);
        $this->repository = $this->createMock(DocumentRepository::class);
        $config = $this->createStub(Config::class);
        $config->method('getEnvironment')->willReturn('sandbox');
        $this->simplifiedContact = new SimplifiedContact(
            $this->provider,
            $this->contacts,
            $this->repository,
            $config
        );
    }

    /**
     * Registered customer, first simplified sale: a contact is created and stored, on the row too.
     *
     * @return void
     */
    public function testFirstSaleOfACustomerCreatesAndStoresAContact(): void
    {
        $this->contacts->method('getSimplified')->willReturn(null);
        $this->provider->expects($this->never())->method('contactHasTaxId');
        $this->provider->expects($this->once())->method('createContact')->willReturn('200');
        $this->contacts->expects($this->once())->method('saveSimplified')->with(self::CUSTOMER_ID, 'sandbox', '200');

        $result = $this->simplifiedContact->prepare($this->row(null, '200'), $this->sale(), $this->order());

        $this->assertSame('200', $result->customer->contactId);
        $this->assertSame('ana@example.com', $result->customer->email);
        $this->assertSame('000000001', $result->processorId);
    }

    /**
     * The stored contact still has no tax ID: used again, nothing is created.
     *
     * @return void
     */
    public function testStoredContactWithoutTaxIdIsUsedAgain(): void
    {
        $this->contacts->method('getSimplified')->willReturn('100');
        $this->provider->expects($this->once())->method('contactHasTaxId')->with('100', 1)->willReturn(false);
        $this->provider->expects($this->never())->method('createContact');
        $this->contacts->expects($this->never())->method('saveSimplified');

        $result = $this->simplifiedContact->prepare($this->row(null, '100'), $this->sale(), $this->order());

        $this->assertSame('100', $result->customer->contactId);
    }

    /**
     * The stored contact got a tax ID: replaced by a new one.
     *
     * @return void
     */
    public function testStoredContactThatGotATaxIdIsReplaced(): void
    {
        $this->assertStoredContactIsReplaced(true);
    }

    /**
     * The stored contact was deleted in Quaderno: replaced by a new one.
     *
     * @return void
     */
    public function testDeletedContactIsReplaced(): void
    {
        $this->assertStoredContactIsReplaced(null);
    }

    /**
     * Guest: a new contact for the sale, nothing is read or stored per customer.
     *
     * @return void
     */
    public function testGuestGetsANewContact(): void
    {
        $this->contacts->expects($this->never())->method('getSimplified');
        $this->contacts->expects($this->never())->method('saveSimplified');
        $this->provider->expects($this->once())->method('createContact')->willReturn('300');

        $result = $this->simplifiedContact->prepare($this->row(null, '300'), $this->sale(), $this->order(0));

        $this->assertSame('300', $result->customer->contactId);
    }

    /**
     * Retry / Resend of a guest's sale: the contact of the row is checked and used again.
     *
     * @return void
     */
    public function testRetryUsesTheContactOfTheRow(): void
    {
        $this->provider->expects($this->once())->method('contactHasTaxId')->with('300', 1)->willReturn(false);
        $this->provider->expects($this->never())->method('createContact');

        $result = $this->simplifiedContact->prepare($this->row('300'), $this->sale(), $this->order(0));

        $this->assertSame('300', $result->customer->contactId);
    }

    /**
     * The check failed (network, 5xx): nothing is created and the error reaches the sender, which retries.
     *
     * @return void
     */
    public function testFailedCheckDoesNotFallBackToANewContact(): void
    {
        $this->contacts->method('getSimplified')->willReturn('100');
        $this->provider->method('contactHasTaxId')->willThrowException(new TransientException(__('not reachable')));
        $this->provider->expects($this->never())->method('createContact');

        $this->expectException(TransientException::class);
        $this->simplifiedContact->prepare($this->row(null), $this->sale(), $this->order());
    }

    /**
     * Any other document is not touched and makes no provider call.
     *
     * @return void
     */
    public function testOtherDocumentsAreUnchanged(): void
    {
        $this->provider->expects($this->never())->method($this->anything());
        $data = $this->document(new CustomerData('person', 'Ana', 'Prueba', 'ES', '12345678Z'));

        $this->assertSame($data, $this->simplifiedContact->prepare($this->row(null), $data, $this->order()));
    }

    /**
     * Contact 100 is stored but not usable: 200 is created and stored.
     *
     * @param bool|null $hasTaxId
     * @return void
     */
    private function assertStoredContactIsReplaced(?bool $hasTaxId): void
    {
        $this->contacts->method('getSimplified')->willReturn('100');
        $this->provider->method('contactHasTaxId')->willReturn($hasTaxId);
        $this->provider->expects($this->once())->method('createContact')->willReturn('200');
        $this->contacts->expects($this->once())->method('saveSimplified')->with(self::CUSTOMER_ID, 'sandbox', '200');

        // the row has the same contact (a retry): it is checked once and replaced too
        $result = $this->simplifiedContact->prepare($this->row('100', '200'), $this->sale(), $this->order());

        $this->assertSame('200', $result->customer->contactId);
    }

    /**
     * Document row with a contact; $saved is the contact it must be saved with (null: not saved).
     *
     * @param string|null $contactId
     * @param string|null $saved
     * @return Document
     */
    private function row(?string $contactId, ?string $saved = null): Document
    {
        $row = $this->createMock(Document::class);
        $row->method('getData')->willReturnMap([['quaderno_contact_id', null, $contactId]]);
        $row->expects($saved === null ? $this->never() : $this->once())->method('setData')
            ->with('quaderno_contact_id', $saved);
        $this->repository->expects($saved === null ? $this->never() : $this->once())->method('save')->with($row);
        return $row;
    }

    /**
     * Order of a registered customer, or of a guest (0).
     *
     * @param int $customerId
     * @return Order
     */
    private function order(int $customerId = self::CUSTOMER_ID): Order
    {
        $order = $this->createStub(Order::class);
        $order->method('getCustomerId')->willReturn($customerId ?: null);
        $order->method('getCustomerIsGuest')->willReturn($customerId === 0);
        return $order;
    }

    /**
     * Simplified sale of a customer with an email.
     *
     * @return DocumentData
     */
    private function sale(): DocumentData
    {
        $customer = new CustomerData(
            'person',
            'Ana',
            'Prueba',
            'ES',
            null,
            null,
            null,
            null,
            null,
            null,
            'ana@example.com'
        );
        return $this->document($customer->asSimplified());
    }

    /**
     * Sale document of this customer.
     *
     * @param CustomerData $customer
     * @return DocumentData
     */
    private function document(CustomerData $customer): DocumentData
    {
        return new DocumentData(DocumentData::TRANSACTION_SALE, '000000001', 'EUR', $customer, [], 29.04, 1);
    }
}

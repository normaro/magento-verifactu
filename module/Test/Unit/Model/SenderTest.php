<?php
/**
 * Copyright (c) Iurii Tkachenko. Licensed under OSL-3.0, see LICENSE.
 */
declare(strict_types=1);

namespace Normaro\Verifactu\Test\Unit\Model;

use Magento\Framework\Stdlib\DateTime\DateTime;
use Normaro\Verifactu\Api\ProviderInterface;
use Normaro\Verifactu\Model\AdminNotifier;
use Normaro\Verifactu\Model\ContactRecorder;
use Normaro\Verifactu\Model\CustomerEmail\Dispatcher;
use Normaro\Verifactu\Model\Document;
use Normaro\Verifactu\Model\DocumentRepository;
use Normaro\Verifactu\Model\Log\Logger;
use Normaro\Verifactu\Model\Provider\ProviderResult;
use Normaro\Verifactu\Model\Scheduler;
use Normaro\Verifactu\Model\Sender;
use Normaro\Verifactu\Model\SimplifiedContact;
use Normaro\Verifactu\Model\SourceCheck;
use PHPUnit\Framework\TestCase;

/**
 * A full invoice instead of the expected simplified one: noted on the row, notified once, still issued.
 */
class SenderTest extends TestCase
{
    private const NOTE = 'Expected a simplified invoice, Quaderno issued a full invoice';

    /**
     * The note survives later refreshes (the AEAT state is polled); the notification is raised once.
     *
     * @return void
     */
    public function testUnexpectedInvoiceIsNotedOnEveryRefreshAndNotifiedOnce(): void
    {
        $notifier = $this->createMock(AdminNotifier::class);
        $notifier->expects($this->once())->method('notifyUnexpectedInvoice');
        $notifier->expects($this->never())->method('notify');
        $row = $this->row(Document::TYPE_RECEIPT);
        $sender = $this->sender($notifier, Document::TYPE_INVOICE);

        $sender->refresh($row);
        $sender->refresh($row);

        $this->assertSame(Document::STATUS_ISSUED, $row->getData('status'));
        $this->assertStringContainsString(self::NOTE, (string)$row->getData('last_error'));
    }

    /**
     * A receipt, as expected: no note, no notification.
     *
     * @return void
     */
    public function testExpectedReceiptHasNoNote(): void
    {
        $this->assertNoNote(Document::TYPE_RECEIPT, Document::TYPE_RECEIPT);
    }

    /**
     * An invoice of a sale that was not simplified (or was sent before 0.2.0): no note, no notification.
     *
     * @return void
     */
    public function testInvoiceWithoutExpectationHasNoNote(): void
    {
        $this->assertNoNote(null, Document::TYPE_INVOICE);
    }

    /**
     * Refreshing the row adds neither a note nor a notification.
     *
     * @param string|null $expected
     * @param string $type
     * @return void
     */
    private function assertNoNote(?string $expected, string $type): void
    {
        $notifier = $this->createMock(AdminNotifier::class);
        $notifier->expects($this->never())->method('notifyUnexpectedInvoice');
        $row = $this->row($expected);

        $this->sender($notifier, $type)->refresh($row);

        $this->assertNull($row->getData('last_error'));
    }

    /**
     * Queued row that the provider already knows.
     *
     * @param string|null $expected
     * @return Document
     */
    private function row(?string $expected): Document
    {
        $row = $this->createPartialMock(Document::class, ['getId']);
        $row->method('getId')->willReturn(17);
        $row->setData([
            'status' => Document::STATUS_QUEUED,
            'type' => Document::TYPE_INVOICE,
            'expected_type' => $expected,
            'quaderno_id' => '637456',
            'store_id' => 1,
        ]);
        return $row;
    }

    /**
     * Sender whose provider returns an issued document of this type.
     *
     * @param AdminNotifier $notifier
     * @param string $type
     * @return Sender
     */
    private function sender(AdminNotifier $notifier, string $type): Sender
    {
        $provider = $this->createStub(ProviderInterface::class);
        $provider->method('fetch')->willReturn(
            new ProviderResult(providerId: '637456', type: $type, status: Document::STATUS_ISSUED)
        );
        return new Sender(
            $this->createStub(DocumentRepository::class),
            $provider,
            $this->createStub(SourceCheck::class),
            $this->createStub(Scheduler::class),
            $this->createStub(ContactRecorder::class),
            $notifier,
            $this->createStub(DateTime::class),
            $this->createStub(Logger::class),
            $this->createStub(Dispatcher::class),
            $this->createStub(SimplifiedContact::class)
        );
    }
}

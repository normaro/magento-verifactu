<?php
/**
 * Copyright (c) Iurii Tkachenko. Licensed under OSL-3.0, see LICENSE.
 */
declare(strict_types=1);

namespace Normaro\Verifactu\Test\Unit\Model;

use Normaro\Verifactu\Model\Document;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class DocumentTest extends TestCase
{
    private const PERMALINK = 'https://provider.example.com/verify/abc';
    private const QR = 'https://prewww2.aeat.es/wlpl/TIKE-CONT/ValidarQR?nif=B00000000&numserie=F2026-00001';

    /**
     * Cases: permalink of an issued record; QR URL only (accepted with errors); nothing yet.
     *
     * @return array<string,array{0:array<string,string|null>,1:string|null}>
     */
    public static function verificationCases(): array
    {
        return [
            'issued: permalink' => [
                ['status' => Document::STATUS_ISSUED, 'verification_permalink' => self::PERMALINK,
                    'aeat_qr_url' => self::QR],
                self::PERMALINK,
            ],
            'issued with warning: AEAT QR URL' => [
                ['status' => Document::STATUS_ISSUED_WITH_WARNING, 'verification_permalink' => null,
                    'aeat_qr_url' => self::QR],
                self::QR,
            ],
            'empty permalink string: AEAT QR URL' => [
                ['status' => Document::STATUS_ISSUED_WITH_WARNING, 'verification_permalink' => ' ',
                    'aeat_qr_url' => self::QR],
                self::QR,
            ],
            'no link yet' => [
                ['status' => Document::STATUS_ISSUED, 'verification_permalink' => null, 'aeat_qr_url' => null],
                null,
            ],
        ];
    }

    /**
     * The customer link falls back to the AEAT QR URL.
     *
     * @dataProvider verificationCases
     * @param array<string,string|null> $data
     * @param string|null $expected
     * @return void
     */
    #[DataProvider('verificationCases')]
    public function testVerificationUrl(array $data, ?string $expected): void
    {
        $document = $this->createPartialMock(Document::class, ['getId']);
        $document->setData($data);

        $this->assertSame($expected, $document->getVerificationUrl());
    }
}

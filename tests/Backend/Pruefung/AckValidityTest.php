<?php

declare(strict_types=1);

namespace Lohndruckerei\Proba\Tests\Backend\Pruefung;

use Lohndruckerei\Proba\Service\Cart\CartArtworkService;
use PHPUnit\Framework\TestCase;

class AckValidityTest extends TestCase
{
    public function testAcknowledgementHoldsOnlyForTheSameNotice(): void
    {
        $results = [['key' => 'format.size', 'message' => 'Format 500 × 500 mm statt 600 × 600 mm']];
        $check = md5($results[0]['message']);

        self::assertTrue(CartArtworkService::ackStillValid(['key' => 'format.size', 'check' => $check], $results));
        self::assertFalse(CartArtworkService::ackStillValid(['key' => 'format.size', 'check' => md5('anderer Hinweis')], $results));
        self::assertFalse(CartArtworkService::ackStillValid(['key' => 'format.size', 'check' => $check], []));
        self::assertTrue(CartArtworkService::ackStillValid(['key' => 'format.size'], $results), 'ältere Bestätigung ohne Stand');
    }
}

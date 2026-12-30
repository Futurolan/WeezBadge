<?php

namespace App\Tests\Service;

use App\Service\WeezeventCatalog;
use App\Weezevent\WeezeventClient;
use App\Weezevent\WeezeventException;
use PHPUnit\Framework\TestCase;
use Symfony\Component\Cache\Adapter\ArrayAdapter;

final class WeezeventCatalogTest extends TestCase
{
    public function testEachListIsReadOnceUntilForgotten(): void
    {
        $client = $this->createMock(WeezeventClient::class);
        $client->expects(self::exactly(3))->method('getParticipantsByTicket')->willReturn([]);
        $catalog = new WeezeventCatalog($client, new ArrayAdapter());

        $catalog->participants('1');
        $catalog->participants('1');
        $catalog->participants('2');
        $catalog->forgetParticipants('1');
        $catalog->participants('1');
        $catalog->participants('2');
    }

    public function testReadStartedBeforeAChangeIsNotKept(): void
    {
        $client = $this->createMock(WeezeventClient::class);
        $catalog = new WeezeventCatalog($client, new ArrayAdapter());
        // La modification d'une autre personne aboutit pendant la première lecture.
        $client->expects(self::exactly(2))->method('getParticipantsByTicket')->willReturnCallback(static function () use ($catalog): array {
            static $first = true;
            if ($first) {
                $first = false;
                $catalog->forgetTicket('100', '1');
            }

            return [];
        });

        $catalog->participants('1');
        $catalog->participants('1');
        $catalog->participants('1');
    }

    public function testErrorsAndMissingEventsAreNotKept(): void
    {
        $client = $this->createMock(WeezeventClient::class);
        $client->expects(self::exactly(2))->method('getEventTickets')->willReturn(null);
        $client->expects(self::exactly(2))->method('getParticipantsByTicket')->willThrowException(new WeezeventException('panne'));
        $catalog = new WeezeventCatalog($client, new ArrayAdapter());

        for ($i = 0; $i < 2; ++$i) {
            self::assertNull($catalog->tickets('100'));
            try {
                $catalog->participants('1');
                self::fail('Une erreur était attendue.');
            } catch (WeezeventException) {
            }
        }
    }
}

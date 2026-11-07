<?php
declare(strict_types=1);

namespace App\Test\Pures\TSS\OHTSistemi;

use App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\Izbire\TipPlinskiKotel;
use App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\Izbire\VrstaRegulacijeKotla;
use PHPUnit\Framework\TestCase;

final class KotelRegresijaTest extends TestCase
{
    /**
     * Faktor regulacije kotla s spremenljivo temperaturo: fc = (θe − θe,proj) / (θi − θe,proj)
     */
    public function testFaktorRegulacijeSpremenljivaTemperatura(): void
    {
        $cona = new \stdClass();
        $cona->notranjaTOgrevanje = 20;
        $okolje = new \stdClass();
        $okolje->projektnaZunanjaT = -13;
        $okolje->zunanjaT = [-1, 1, 5, 9, 14, 17, 19, 19, 15, 10, 4, 0];

        $regulacija = VrstaRegulacijeKotla::SpremenljivaTemperatura;
        $this->assertEqualsWithDelta(12 / 33, $regulacija->faktorRegulacije(0, $cona, $okolje), 1e-9);
        $this->assertEqualsWithDelta(32 / 33, $regulacija->faktorRegulacije(6, $cona, $okolje), 1e-9);

        $konstantna = VrstaRegulacijeKotla::KonstantnaTemperatura;
        $this->assertSame(0, $konstantna->faktorRegulacije(0, $cona, $okolje));
    }

    /**
     * Izkoristek kondenzacijskega kotla pri TSV po tabeli 13 (91 + log Pn), pri ogrevanju (94 + log Pn).
     */
    public function testIzkoristekKondenzacijskegaKotlaTSV(): void
    {
        $tip = TipPlinskiKotel::Kondenzacijski;

        $this->assertEqualsWithDelta((91 + log10(100)) / 100, $tip->izkoristekPolneObremenitveTSV(100), 1e-9);
        $this->assertEqualsWithDelta((94 + log10(100)) / 100, $tip->izkoristekPolneObremenitve(100), 1e-9);

        $standardni = TipPlinskiKotel::StandardniVentilatorski;
        $this->assertEqualsWithDelta(
            $standardni->izkoristekPolneObremenitve(50),
            $standardni->izkoristekPolneObremenitveTSV(50),
            1e-9
        );
    }

    /**
     * Sodobni kondenzacijski kotel (od 1999): pri TSV (94 + log Pn) kot pri ogrevanju, ostali parametri kot pri
     * kondenzacijskem kotlu. EN 15316-4-1:2008, tabela B.1; excel (list W): "Kondenzacijski sodobni (po 1999)".
     */
    public function testSodobniKondenzacijskiKotel(): void
    {
        $star = TipPlinskiKotel::Kondenzacijski;
        $sodobni = TipPlinskiKotel::KondenzacijskiSodobni;

        $this->assertEqualsWithDelta((94 + log10(100)) / 100, $sodobni->izkoristekPolneObremenitveTSV(100), 1e-9);
        $this->assertEqualsWithDelta(
            $star->izkoristekPolneObremenitve(100),
            $sodobni->izkoristekPolneObremenitveTSV(100),
            1e-9
        );
        $this->assertGreaterThan($star->izkoristekPolneObremenitveTSV(100), $sodobni->izkoristekPolneObremenitveTSV(100));

        // ostali parametri so enaki kot pri kondenzacijskem kotlu
        foreach (['izkoristekPolneObremenitve', 'izkoristekVmesneObremenitve', 'izgubeStandBy', 'izgube70'] as $ime) {
            $this->assertEqualsWithDelta($star->$ime(100), $sodobni->$ime(100), 1e-12, $ime);
        }
        $this->assertEqualsWithDelta(
            $star->mocPomoznihElektricnihNaprav(100, 'polna'),
            $sodobni->mocPomoznihElektricnihNaprav(100, 'polna'),
            1e-12
        );
        foreach (
            [
                'korekcijskiFaktorIzkoristkaPolneObremenitve', 'korekcijskiFaktorIzkoristkaVmesneObremenitve',
                'temperaturnaOmejitev', 'temperaturaKotlaVmesneObremenitve', 'faktorIzgubSkoziOvoj',
            ] as $ime
        ) {
            $this->assertEquals($star->$ime(), $sodobni->$ime(), $ime);
        }
        $this->assertSame('Kondenzacijski kotel, sodobni (po 1999)', $sodobni->toString());
    }

    public function testIzkoristekVmesneObremenitveKondenzacijskegaKotlaTSV(): void
    {
        // EN 15316-4-1:2008, tabela B.1: razred 1987–1994 (c1 = 91) ima c3 = 97,5; sodobni (c1 = 94) c3 = 103
        $star = TipPlinskiKotel::Kondenzacijski;
        $sodobni = TipPlinskiKotel::KondenzacijskiSodobni;

        $this->assertEqualsWithDelta((97.5 + log10(100)) / 100, $star->izkoristekVmesneObremenitveTSV(100), 1e-9);
        $this->assertEqualsWithDelta((103 + log10(100)) / 100, $sodobni->izkoristekVmesneObremenitveTSV(100), 1e-9);
        // ogrevanje ostane nespremenjeno
        $this->assertEqualsWithDelta((103 + log10(100)) / 100, $star->izkoristekVmesneObremenitve(100), 1e-9);
    }
}

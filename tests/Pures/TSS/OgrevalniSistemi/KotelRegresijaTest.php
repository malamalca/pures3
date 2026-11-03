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
}

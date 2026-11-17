<?php
declare(strict_types=1);

namespace App\Test\Pures\TSS\PrezracevalniSistemi;

use App\Calc\GF\TSS\PrezracevalniSistemi\LokalniPrezracevalniSistem;
use App\Lib\Calc;
use PHPUnit\Framework\TestCase;

final class LokalniPrezracevalniSistemTest extends TestCase
{
    /**
     * TSG-1-004:2022, točka 8.3.2.1 (2): število ur delovanja t_V,m po projektni dokumentaciji.
     */
    public function testUreDelovanja(): void
    {
        $cona = new \stdClass();
        $cona->id = 'Cona1';

        $sistem = new LokalniPrezracevalniSistem(json_decode(
            '{"id": "P", "idCone": "Cona1", "vrsta": "lokalni", "mocVentilatorja": 0.02, "stevilo": 2}'
        ));
        $sistem->analiza([], $cona, null);
        foreach (array_keys(Calc::MESECI) as $mesec) {
            $this->assertEqualsWithDelta(Calc::steviloDni($mesec) * 24, $sistem->steviloUrDelovanja($mesec), 1e-9);
        }
        $this->assertEqualsWithDelta(0.02 * 2 * 8760, $sistem->skupnaPotrebnaEnergija, 1e-6);

        $sistem = new LokalniPrezracevalniSistem(json_decode(
            '{"id": "P", "idCone": "Cona1", "vrsta": "lokalni", "mocVentilatorja": 0.02, "stevilo": 2,
              "urNaDan": 10, "dniNaTeden": 5}'
        ));
        $sistem->analiza([], $cona, null);
        $this->assertEqualsWithDelta(0.02 * 2 * 365 * 10 * 5 / 7, $sistem->skupnaPotrebnaEnergija, 1e-6);
        $this->assertCount(12, $sistem->export()->urDelovanja);
    }

    public function testUreMesecnoNestevilske(): void
    {
        $this->expectException(\Exception::class);
        new LokalniPrezracevalniSistem(json_decode(
            '{"id": "P", "idCone": "Cona1", "vrsta": "lokalni", "mocVentilatorja": 0.02,
              "urMesecno": [1, 2, 3, 4, 5, 6, 7, 8, 9, 10, 11, "abc"]}'
        ));
    }
}

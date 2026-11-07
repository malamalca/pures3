<?php
declare(strict_types=1);

namespace App\Test\Pures\TSS\KoncniPrenosniki;

use App\Calc\GF\TSS\OHTSistemi\Podsistemi\KoncniPrenosniki\Radiator;
use PHPUnit\Framework\TestCase;

final class RadiatorTest extends TestCase
{
    public function testToplotneIzgube(): void
    {
        $okolje = new \stdClass();
        $okolje->zunanjaT = [ -1, 1, 5, 9, 14, 17, 19, 19, 15, 10, 4, 0];

        $cona = new \stdClass();
        $cona->notranjaTOgrevanje = 20;

        $config = <<<EOT
        {
            "id": "RADIATORJI",
            "vrsta": "radiatorji",

            "namestitev": "zunanjeStene",

            "hidravlicnoUravnotezenje": "staticnoDviznihVodov",
            "regulacijaTemperature": "P-krmilnik",

            "mocRegulatorja": 1,
            "steviloRegulatorjev": 1
        }
        EOT;

        $sistem = new \App\Calc\GF\TSS\OHTSistemi\ToplovodniOHTSistem();
        $sistem->ogrevanje = new \App\Calc\GF\TSS\OHTSistemi\Sistemi\Ogrevanje();
        $sistem->ogrevanje->rezim = \App\Calc\GF\TSS\OHTSistemi\Izbire\VrstaRezima::Rezim_40_30;

        $koncniPrenosnik = new Radiator(json_decode($config));

        $this->assertEquals(0.2, $koncniPrenosnik->deltaT_hydr);
        //$this->assertEquals(0.4, $koncniPrenosnik->deltaT_str);
        $this->assertEquals(0.7, $koncniPrenosnik->deltaT_ctr);
        $this->assertEquals(0.0, $koncniPrenosnik->deltaT_emb);
        $this->assertEquals(0.0, $koncniPrenosnik->deltaT_sol);
        $this->assertEquals(0.0, $koncniPrenosnik->deltaT_im);

        $preneseneIzgube = [1206.707, 746.368, 390.117, 135.734, 19.220, 0.000, 0.000, 0.000, 17.903, 179.496, 761.644, 1208.785];

        $izgube = $koncniPrenosnik->toplotneIzgube($preneseneIzgube, $sistem, $cona, $okolje, ['namen' => 'ogrevanje']);

        $this->assertEquals(0.4, $koncniPrenosnik->deltaT_str);

        $roundedResult = array_map(fn($el) => round($el, 2), $izgube['ogrevanje']);
        $expected = [74.70, 51.07, 33.81, 16.04, 4.16, 0.00, 0.00, 0.00, 4.65, 23.33, 61.88, 78.57];
        $this->assertEquals($expected, $roundedResult);
    }

    /**
     * V coni z mehanskim prezračevanjem je Δθstr,1 = 0,2 K (FprEN 15316-2:2016, tabela B.2; Excel, list H, E22 = Da);
     * režim 55/45, radiator ob zunanjem zidu: Δθstr = (0,3 + 0,2) / 2 = 0,25 K, Δθ = 0,2 + 0,25 + 1,6 = 2,05 K.
     * Vrednost izgub za januar (Q = 874,21 kWh, θe = -1 °C) je iz orodja Excel (85,34 kWh).
     *
     * @return void
     */
    public function testDeltaTStrPriMehanskemPrezracevanju(): void
    {
        $config = json_decode(
            '{"id": "RAD", "vrsta": "radiatorji", "namestitev": "zunanjeStene", ' .
            '"hidravlicnoUravnotezenje": "staticnoDviznihVodov", "regulacijaTemperature": "referencniProstor", ' .
            '"mocRegulatorja": 1, "steviloRegulatorjev": 1}'
        );
        $okolje = new \stdClass();
        $okolje->zunanjaT = [-1, 1, 5, 9, 14, 17, 19, 19, 15, 10, 4, 0];
        $sistem = new \App\Calc\GF\TSS\OHTSistemi\ToplovodniOHTSistem();
        $sistem->ogrevanje = new \App\Calc\GF\TSS\OHTSistemi\Sistemi\Ogrevanje();
        $sistem->ogrevanje->rezim = \App\Calc\GF\TSS\OHTSistemi\Izbire\VrstaRezima::Rezim_55_45;
        $izgube = array_fill(0, 12, 0.0);
        $izgube[0] = 874.21;

        $rezultati = [];
        foreach ([null, 'naravno', 'mehansko', 'rekuperacija'] as $prezracevanje) {
            $cona = new \stdClass();
            $cona->notranjaTOgrevanje = 20;
            if ($prezracevanje) {
                $cona->prezracevanje = (object)['vrsta' => $prezracevanje];
            }
            $radiator = new Radiator($config);
            $radiator->toplotneIzgube($izgube, $sistem, $cona, $okolje, ['namen' => 'ogrevanje']);
            $rezultati[(string)$prezracevanje] = [$radiator->deltaT_str, round($radiator->toplotneIzgube['ogrevanje'][0], 2)];
        }

        // brez mehanskega prezračevanja: Δθstr,1 po režimu (0,7 K pri 55/45)
        $this->assertEquals([0.5, 95.75], $rezultati['']);
        $this->assertEquals([0.5, 95.75], $rezultati['naravno']);
        // mehansko prezračevanje: Δθstr,1 = 0,2 K
        $this->assertEquals([0.25, 85.34], $rezultati['mehansko']);
        $this->assertEquals([0.25, 85.34], $rezultati['rekuperacija']);
    }
}

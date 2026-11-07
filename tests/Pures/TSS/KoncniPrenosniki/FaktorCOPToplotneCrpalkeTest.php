<?php
declare(strict_types=1);

namespace App\Test\Pures\TSS\KoncniPrenosniki;

use App\Calc\GF\TSS\OHTSistemi\Podsistemi\KoncniPrenosniki\Konvektor;
use App\Calc\GF\TSS\OHTSistemi\Podsistemi\KoncniPrenosniki\PloskovnoOgrevalo;
use App\Calc\GF\TSS\OHTSistemi\Podsistemi\KoncniPrenosniki\Radiator;
use PHPUnit\Framework\TestCase;

/**
 * Korekcijski faktor COP toplotne črpalke glede na končni prenosnik (ft,TČ); vrednosti iz orodja Excel
 * (list H, `AO401:AZ401` za radiatorje in `AF325:AF329` za ploskovna ogrevala).
 */
final class FaktorCOPToplotneCrpalkeTest extends TestCase
{
    public function testRadiatorjiInKonvektorji(): void
    {
        $radiator = new Radiator(json_decode(
            '{"id": "R", "vrsta": "radiatorji", "namestitev": "zunanjeStene"}'
        ));
        $konvektor = new Konvektor(json_decode('{"id": "K", "vrsta": "konvektorji"}'));

        // FC se zaokroži na desetinke in omeji na 1,0
        $pricakovano = [
            [0.0, 0.801], [0.04, 0.801], [0.3, 0.801], [0.5, 0.801], [0.54, 0.801], [0.56, 0.848],
            [0.65, 0.891], [0.75, 0.922], [0.8, 0.922], [0.9, 0.955], [1.0, 0.955], [1.7, 0.955],
        ];
        foreach ($pricakovano as [$fc, $ft]) {
            $this->assertSame($ft, $radiator->faktorCOPToplotneCrpalke($fc), "radiator FC $fc");
            $this->assertSame($ft, $konvektor->faktorCOPToplotneCrpalke($fc), "konvektor FC $fc");
        }
    }

    public function testPloskovnaOgrevala(): void
    {
        $pricakovano = [
            'talno_mokri' => 0.985,
            'talno_suhi' => 0.975,
            'talno_suhiTankaObloga' => 0.975,
            'stensko' => 0.975,
            'stropno' => 0.975,
            'stopno' => 0.975, // stara (napačna) oblika vhoda
        ];
        foreach ($pricakovano as $sistem => $ft) {
            $ogrevalo = new PloskovnoOgrevalo(json_decode(
                '{"id": "P", "vrsta": "ploskovnaOgrevala", "sistem": "' . $sistem . '", "izolacija": "100%"}'
            ));
            // ploskovna ogrevala niso odvisna od faktorja obremenitve
            $this->assertSame($ft, $ogrevalo->faktorCOPToplotneCrpalke(0.2), $sistem);
            $this->assertSame($ft, $ogrevalo->faktorCOPToplotneCrpalke(1.0), $sistem);
        }
    }
}

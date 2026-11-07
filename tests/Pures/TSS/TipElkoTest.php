<?php
declare(strict_types=1);

namespace App\Test\Pures\TSS;

use App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\Izbire\TipElko;
use App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\Izbire\TipPlinskiKotel;
use PHPUnit\Framework\TestCase;

/**
 * Standardni kotel na kurilno olje z ventilatorskim gorilnikom mora imeti enake parametre kot standardni
 * kotel z ventilatorskim gorilnikom na plin (Tabele 13 do 18 in 24 metodologije).
 */
final class TipElkoTest extends TestCase
{
    public function testParametriKotlaNaKurilnoOlje(): void
    {
        $elko = TipElko::StandardniZAvtomatskimDodajanjemGoriva;
        $plin = TipPlinskiKotel::StandardniVentilatorski;

        // Tabela 15: testna temperatura in razmerje obremenitve pri vmesni obremenitvi
        $this->assertSame(50, $elko->temperaturaKotlaVmesneObremenitve());
        $this->assertSame(0.3, $elko->vmesnaObremenitev());
        $this->assertEquals($plin->temperaturaKotlaVmesneObremenitve(), $elko->temperaturaKotlaVmesneObremenitve());
        $this->assertEquals($plin->vmesnaObremenitev(), $elko->vmesnaObremenitev());

        foreach ([10, 25, 100, 400] as $moc) {
            // Tabela 17: pomožna električna moč ventilatorskega gorilnika
            $this->assertEqualsWithDelta($plin->mocPomoznihElektricnihNaprav($moc, 'polna'), $elko->mocPomoznihElektricnihNaprav($moc, 'polna'), 1e-9);
            $this->assertEqualsWithDelta($plin->mocPomoznihElektricnihNaprav($moc, 'vmesna'), $elko->mocPomoznihElektricnihNaprav($moc, 'vmesna'), 1e-9);
            $this->assertEqualsWithDelta($plin->mocPomoznihElektricnihNaprav($moc, 'min'), $elko->mocPomoznihElektricnihNaprav($moc, 'min'), 1e-9);
            // Tabela 24: specifične izgube pri 70 °C
            $this->assertEqualsWithDelta($plin->izgube70($moc), $elko->izgube70($moc), 1e-9);
            // Tabela 16: izgube v pripravljenosti
            $this->assertEqualsWithDelta($plin->izgubeStandBy($moc), $elko->izgubeStandBy($moc), 1e-9);
        }

        // vrednosti za 25 kW (Excel orodje PURES 3: 0,211 kW; 0,0703 kW)
        $this->assertEqualsWithDelta(0.2110, $elko->mocPomoznihElektricnihNaprav(25, 'polna'), 1e-4);
        $this->assertEqualsWithDelta(0.0703, $elko->mocPomoznihElektricnihNaprav(25, 'vmesna'), 1e-4);
    }
}

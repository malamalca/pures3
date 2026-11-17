<?php
declare(strict_types=1);

namespace App\Test\Pures;

use App\Calc\GF\Stavbe\ManjzahtevnaStavba;
use App\Calc\GF\TSS\TSSVrstaEnergenta;
use PHPUnit\Framework\TestCase;

/**
 * PURES-3, Priloga 1, tabela 13: kontrolni faktor oddanega energenta k_exp.
 * Leto se določi iz datuma projekta (kot X_OVE in X_p).
 */
final class KontrolniFaktorKexpTest extends TestCase
{
    private function stavba(int $leto, array $sistemi): ManjzahtevnaStavba
    {
        $config = (object)[
            'naziv' => 'Test', 'lokacija' => '', 'KO' => '', 'parcele' => [],
            'koordinate' => (object)['X' => 100000, 'Y' => 460000], 'klasifikacija' => '12510',
            'tip' => 'nova', 'vrsta' => 'manjzahtevna', 'javna' => false,
        ];
        $stavba = new ManjzahtevnaStavba($config, $leto);
        $stavba->ogrevanaPovrsina = 100;
        $stavba->sistemi = $sistemi;
        $stavba->analizaTSS();

        return $stavba;
    }

    private function pv(float $oddano, bool $baterija): \stdClass
    {
        return (object)[
            'id' => 'PV', 'tss' => 'fotovoltaika',
            'vgrajenHranilnik' => $baterija,
            'energijaPoEnergentih' => (object)[],
            'oddanaEnergijaPoEnergentih' => (object)['elektrika' => $oddano],
        ];
    }

    public function testTabela13(): void
    {
        $s = $this->stavba(2026, []);
        $this->assertSame(1.0, (float)$s->k_exp('elektrika', 2025));
        $this->assertSame(0.8, (float)$s->k_exp('elektrika', 2026));
        $this->assertSame(1.0, (float)$s->k_exp('elektrikaSHranilnikom', 2026));
        $this->assertSame(1.0, (float)$s->k_exp('toplota', 2026));
    }

    public function testOddanaElektrikaPoLetuInBateriji(): void
    {
        $fp = TSSVrstaEnergenta::Elektrika->utezniFaktor('tot');

        $s = $this->stavba(2026, [$this->pv(1000, false)]);
        $this->assertEqualsWithDelta(-1000 * 0.8 * $fp, $s->skupnaPrimarnaEnergija, 1e-6);
        $this->assertEqualsWithDelta(0.8, $s->export()->k_exp, 1e-9);

        $s = $this->stavba(2025, [$this->pv(1000, false)]);
        $this->assertEqualsWithDelta(-1000 * 1.0 * $fp, $s->skupnaPrimarnaEnergija, 1e-6);
        $this->assertEqualsWithDelta(1.0, $s->export()->k_exp, 1e-9);

        $s = $this->stavba(2026, [$this->pv(1000, true)]);
        $this->assertEqualsWithDelta(-1000 * 1.0 * $fp, $s->skupnaPrimarnaEnergija, 1e-6);
        $this->assertEqualsWithDelta(1.0, $s->export()->k_exp, 1e-9);

        // tehtano: 1000 kWh brez baterije (0,8) + 1000 kWh z baterijo (1,0)
        $s = $this->stavba(2026, [$this->pv(1000, false), $this->pv(1000, true)]);
        $this->assertEqualsWithDelta(0.9, $s->export()->k_exp, 1e-9);
    }

    /**
     * TSG-1-004:2022, t. 9.2 (2): ROVE = E_Pren,an / E_Ptot,an iz koraka A (brez odbitka oddanih energentov).
     */
    public function testRoveIzKorakaA(): void
    {
        $e = TSSVrstaEnergenta::Elektrika;
        $o = TSSVrstaEnergenta::Okolje;
        $s = TSSVrstaEnergenta::Sonce;

        $oht = (object)[
            'id' => 'OHT', 'tss' => 'oht',
            'energijaPoEnergentih' => (object)['elektrika' => 1000, 'okolje' => 2000],
        ];
        $pv = (object)[
            'id' => 'PV', 'tss' => 'fotovoltaika', 'vgrajenHranilnik' => false,
            'energijaPoEnergentih' => (object)['elektrika' => -300],
            'proizvedenaEnergijaPoEnergentih' => (object)['sonce' => 800],
            'oddanaEnergijaPoEnergentih' => (object)['elektrika' => 500],
        ];
        $stavba = $this->stavba(2026, [$oht, $pv]);

        $ren = 700 * $e->utezniFaktor('ren') + 2000 * $o->utezniFaktor('ren') + 800 * $s->utezniFaktor('ren');
        $totA = 700 * $e->utezniFaktor('tot') + 2000 * $o->utezniFaktor('tot') + 800 * $s->utezniFaktor('tot');
        $totB = $totA - 500 * 0.8 * $e->utezniFaktor('tot');

        $this->assertEqualsWithDelta($totA, $stavba->skupnaPrimarnaEnergijaKorakA, 1e-6);
        $this->assertEqualsWithDelta($totB, $stavba->skupnaPrimarnaEnergija, 1e-6);
        $this->assertEqualsWithDelta(min(100, $ren / $totA * 100), $stavba->ROVE, 1e-6);
    }

    /**
     * PURES-3, 14. člen, 3. odstavek: oddaljeni sistem (lastniški delež) se upošteva le pri ROVE.
     */
    public function testOddaljeniSistemSamoZaROVE(): void
    {
        $e = TSSVrstaEnergenta::Elektrika;
        $o = TSSVrstaEnergenta::Okolje;
        $s = TSSVrstaEnergenta::Sonce;

        $oht = (object)[
            'id' => 'OHT', 'tss' => 'oht',
            'energijaPoEnergentih' => (object)['elektrika' => 1000, 'okolje' => 2000],
        ];
        $brez = $this->stavba(2026, [clone $oht]);

        $pv = (object)[
            'id' => 'PV', 'tss' => 'fotovoltaika', 'lokacija' => 'oddaljen', 'vgrajenHranilnik' => false,
            'energijaPoEnergentih' => (object)['elektrika' => -300],
            'proizvedenaEnergijaPoEnergentih' => (object)['sonce' => 800],
            'oddanaEnergijaPoEnergentih' => (object)['elektrika' => 500],
            'faktorUjemanja' => array_fill(0, 12, 0.5),
        ];
        $z = $this->stavba(2026, [clone $oht, $pv]);

        // bilanca primarne energije in izkaz se ne spremenita
        $this->assertEqualsWithDelta($brez->skupnaPrimarnaEnergija, $z->skupnaPrimarnaEnergija, 1e-9);
        $this->assertEqualsWithDelta($brez->specificnaPrimarnaEnergija, $z->specificnaPrimarnaEnergija, 1e-9);
        $this->assertEqualsWithDelta(0, $z->skupnaOddanaElektricnaEnergija, 1e-9);
        $this->assertEqualsWithDelta(0, $z->skupnaProizvedenaElektricnaEnergija, 1e-9);

        // ROVE pa vključuje prispevek oddaljenega sistema
        $renOdd = -300 * $e->utezniFaktor('ren') + 800 * $s->utezniFaktor('ren');
        $totOdd = -300 * $e->utezniFaktor('tot') + 800 * $s->utezniFaktor('tot');
        $ren = 1000 * $e->utezniFaktor('ren') + 2000 * $o->utezniFaktor('ren');
        $tot = 1000 * $e->utezniFaktor('tot') + 2000 * $o->utezniFaktor('tot');
        $this->assertEqualsWithDelta(min(100, ($ren + $renOdd) / ($tot + $totOdd) * 100), $z->ROVE, 1e-6);
        $this->assertGreaterThan($brez->ROVE, $z->ROVE);
    }

    public function testBrezOddajeKexpPoDatumu(): void
    {
        $this->assertEqualsWithDelta(0.8, $this->stavba(2026, [])->export()->k_exp, 1e-9);
        $this->assertEqualsWithDelta(1.0, $this->stavba(2024, [])->export()->k_exp, 1e-9);
    }
}

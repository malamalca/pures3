<?php
declare(strict_types=1);

namespace App\Test\Pures\TSS;

use App\Calc\GF\TSS\FotonapetostniSistemi\FotonapetostniSistem;
use App\Lib\Calc;
use PHPUnit\Framework\TestCase;

/**
 * Validacija mesečne metode za fotonapetostni sistem brez baterije.
 * TSG-1-004:2022, tabela 9.3: faktor ujemanja fmatch,m in v stavbi porabljena energija
 * Eel,pr-use,m = MIN(Eel,pr,on-site,m; Eel,use,m) * fmatch,m.
 */
final class FotonapetostniSistemTest extends TestCase
{
    public function testValidacijaTSG93FaktorUjemanja(): void
    {
        // TSG tabela 9.3
        $proizvodnja = [136, 213, 323, 400, 469, 470, 517, 478, 357, 229, 120, 98]; // Eel,pr,on-site,m
        $poraba = [148, 123, 106, 89, 77, 72, 79, 78, 78, 105, 130, 149]; // Eel,use,m
        $expectedFmatch = [0.5, 0.57, 0.7, 0.79, 0.84, 0.85, 0.85, 0.84, 0.79, 0.62, 0.5, 0.54];
        $expectedPrUse = [68, 70, 75, 70, 65, 61, 67, 66, 62, 65, 60, 53]; // Eel,pr-use,m

        // PV sistem brez baterije, brez oddaje v omrežje -> upošteva se faktor ujemanja (vplivUjemanja = true)
        $cfg = (object)[
            'id' => 'PV',
            'orientacija' => 'J',
            'naklon' => 30,
            'povrsina' => 1,
            'vrsta' => 'polikristalne',
            'vgradnja' => 'dobroPrezracevani',
            'oddajaVOmrezje' => false,
        ];
        $pv = new FotonapetostniSistem(clone $cfg);

        // sestavi okolje tako, da mesečna proizvodnja ustreza tabeli 9.3
        $kpk = $pv->vrsta->koeficientMoci();
        $fperf = $pv->vgradnja->koeficientVgradnje();
        $obsevanje = [];
        foreach (array_keys(Calc::MESECI) as $mesec) {
            $stDni = cal_days_in_month(CAL_GREGORIAN, $mesec + 1, 2023);
            // proizvodnja = povrsina * (stDni * obsevanje / 1000) * kpk * fperf  =>  obsevanje
            $obsevanje[$mesec] = $proizvodnja[$mesec] * 1000 / ($stDni * $kpk * $fperf);
        }
        $okolje = new \stdClass();
        $okolje->obsevanje = [(object)['orientacija' => 'J', 'naklon' => 30, 'obsevanje' => $obsevanje]];

        $pv->analiza($poraba, $okolje);

        $this->assertTrue($pv->vplivUjemanja, 'PV brez baterije in brez oddaje: upošteva se faktor ujemanja');

        // proizvodnja se mora ujemati z vhodom (kontrola sestave okolja)
        $this->assertEquals(
            $proizvodnja,
            array_map(fn($el) => (int)round($el), $pv->proizvedenaElektricnaEnergija)
        );

        // faktor ujemanja fmatch,m
        $this->assertEquals(
            $expectedFmatch,
            array_map(fn($el) => round($el, 2), $pv->faktorUjemanja)
        );

        // v stavbi porabljena (samooskrbna) energija Eel,pr-use,m
        $this->assertEquals(
            $expectedPrUse,
            array_map(fn($el) => (int)round($el), $pv->porabljenaEnergija)
        );
    }

    /**
     * Pripravi PV sistem in okolje, pri katerem mesečna proizvodnja ustreza podanim vrednostim.
     *
     * @param array $proizvodnja Mesečna proizvodnja [kWh]
     * @param array $dodatno Dodatni konfiguracijski parametri
     * @return array
     */
    private function pvInOkolje(array $proizvodnja, array $dodatno): array
    {
        $cfg = (object)array_merge([
            'id' => 'PV', 'orientacija' => 'J', 'naklon' => 30, 'povrsina' => 1,
            'vrsta' => 'polikristalne', 'vgradnja' => 'dobroPrezracevani',
        ], $dodatno);
        $pv = new FotonapetostniSistem($cfg);

        $kpk = $pv->vrsta->koeficientMoci();
        $fperf = $pv->vgradnja->koeficientVgradnje();
        $obsevanje = [];
        foreach (array_keys(Calc::MESECI) as $mesec) {
            $obsevanje[$mesec] = $proizvodnja[$mesec] * 1000 / (Calc::steviloDni($mesec) * $kpk * $fperf);
        }
        $okolje = new \stdClass();
        $okolje->obsevanje = [(object)['orientacija' => 'J', 'naklon' => 30, 'obsevanje' => $obsevanje]];

        return [$pv, $okolje];
    }

    /**
     * TSG-1-004:2022, t. 9.3 (1) in tab. 9.4: povezava z omrežjem brez baterije ne pomeni fmatch,m = 1.
     * Presežek se odda v omrežje.
     */
    public function testOmrezjeBrezBaterijeUpostevaFaktorUjemanja(): void
    {
        $proizvodnja = [136, 213, 323, 400, 469, 470, 517, 478, 357, 229, 120, 98];
        $poraba = [148, 123, 106, 89, 77, 72, 79, 78, 78, 105, 130, 149];

        [$pv, $okolje] = $this->pvInOkolje($proizvodnja, ['oddajaVOmrezje' => true]);
        $pv->analiza($poraba, $okolje);

        $this->assertTrue($pv->vplivUjemanja);
        $this->assertEquals(
            [0.5, 0.57, 0.7, 0.79, 0.84, 0.85, 0.85, 0.84, 0.79, 0.62, 0.5, 0.54],
            array_map(fn($el) => round($el, 2), $pv->faktorUjemanja)
        );
        foreach (array_keys(Calc::MESECI) as $mesec) {
            $this->assertEqualsWithDelta(
                $pv->proizvedenaElektricnaEnergija[$mesec] - $pv->porabljenaEnergija[$mesec],
                $pv->oddanaElektricnaEnergija[$mesec],
                1e-9
            );
        }
        $this->assertEqualsWithDelta(
            array_sum($proizvodnja),
            $pv->proizvedenaEnergijaPoEnergentih['sonce'],
            1e-6
        );
    }

    public function testBaterijaAliHranilnikToploteFaktorUjemanja1(): void
    {
        $proizvodnja = array_fill(0, 12, 100);
        $poraba = array_fill(0, 12, 80);

        foreach (['vgrajenHranilnik', 'ogrevanjeTSV'] as $parameter) {
            [$pv, $okolje] = $this->pvInOkolje($proizvodnja, ['oddajaVOmrezje' => true, $parameter => true]);
            $pv->analiza($poraba, $okolje);

            $this->assertFalse($pv->vplivUjemanja, $parameter);
            $this->assertEquals(array_fill(0, 12, 1), $pv->faktorUjemanja, $parameter);
            $this->assertEqualsWithDelta(80 * 12, array_sum($pv->porabljenaEnergija), 1e-6, $parameter);
            $this->assertEqualsWithDelta(20 * 12, array_sum($pv->oddanaElektricnaEnergija), 1e-6, $parameter);
        }
    }

    /**
     * PURES-3, 14. člen, 3. odstavek: stavbi se pripiše lastniški delež proizvodnje.
     */
    public function testLastniskiDelez(): void
    {
        $proizvodnja = array_fill(0, 12, 100);
        [$pv, $okolje] = $this->pvInOkolje($proizvodnja, [
            'lokacija' => 'oddaljen',
            'lastnistvo' => (object)['vrsta' => 'solastnik', 'delez' => 0.4, 'opis' => 'pogodba'],
        ]);
        $pv->analiza(array_fill(0, 12, 1000), $okolje);

        $this->assertEqualsWithDelta(0.4 * 1200, array_sum($pv->proizvedenaElektricnaEnergija), 1e-6);
        $this->assertSame('solastnik', $pv->lastnistvoVrsta);
        $this->assertSame('oddaljen', $pv->lokacija->value);
        $this->assertStringContainsString('14. člen, 3. odstavek', $pv->lokacijaPravnaPodlaga);
    }

    public function testIstaTPBrezLastnistva(): void
    {
        [$pv, $okolje] = $this->pvInOkolje(array_fill(0, 12, 100), ['lokacija' => 'istaTP']);
        $pv->analiza(array_fill(0, 12, 1000), $okolje);

        $this->assertEqualsWithDelta(1200, array_sum($pv->proizvedenaElektricnaEnergija), 1e-6);
        $this->assertStringContainsString('14. člen, 2. odstavek, 4. alineja', $pv->lokacijaPravnaPodlaga);
    }

    public function testOddaljenBrezLastnistvaNiDovoljen(): void
    {
        $this->expectException(\Exception::class);
        $this->pvInOkolje(array_fill(0, 12, 100), ['lokacija' => 'oddaljen']);
    }

    public function testNapacenDelez(): void
    {
        $this->expectException(\Exception::class);
        $this->pvInOkolje(array_fill(0, 12, 100), ['lastnistvo' => (object)['delez' => 1.5]]);
    }

    /**
     * Pri več fotonapetostnih sistemih vsak naslednji pokriva le porabo, ki je prejšnji niso pokrili
     * (IzracunTSS). Pred popravkom je drugi sistem dobil celotno porabo, skupna samooskrba pa je
     * presegla porabo stavbe.
     */
    public function testVecSistemovPokrivaSamoPreostaloPorabo(): void
    {
        $poraba = array_fill(0, 12, 150);
        $porabaStavbe = $poraba;
        $skupajPorabljeno = 0;
        $porabljeno = [];

        foreach (['PV1', 'PV2'] as $id) {
            [$pv, $okolje] = $this->pvInOkolje(array_fill(0, 12, 100), ['id' => $id, 'vgrajenHranilnik' => true]);
            $pv->analiza($poraba, $okolje);
            $porabljeno[$id] = array_sum($pv->porabljenaEnergija);
            $skupajPorabljeno += $porabljeno[$id];

            $poraba = FotonapetostniSistem::preostalaPotrebnaEnergija($poraba, $pv->porabljenaEnergija);
        }

        $this->assertEqualsWithDelta(1200, $porabljeno['PV1'], 1e-6);
        $this->assertEqualsWithDelta(600, $porabljeno['PV2'], 1e-6);
        $this->assertEqualsWithDelta(array_sum($porabaStavbe), $skupajPorabljeno, 1e-6);
        $this->assertEquals(array_fill(0, 12, 0.0), $poraba);
    }

    public function testPreostalaPotrebnaEnergijaNiNegativna(): void
    {
        $this->assertSame(
            [0 => 0.0, 1 => 30.0, 2 => 0.0],
            FotonapetostniSistem::preostalaPotrebnaEnergija([0 => 50, 1 => 40, 2 => 0], [0 => 80, 1 => 10])
        );
    }

    public function testBrezPorabeNiDeljenjaZNic(): void
    {
        [$pv, $okolje] = $this->pvInOkolje(array_fill(0, 12, 100), ['oddajaVOmrezje' => true]);
        $pv->analiza(array_fill(0, 12, 0), $okolje);

        $this->assertEqualsWithDelta(0, array_sum($pv->porabljenaEnergija), 1e-9);
        $this->assertEqualsWithDelta(1200, array_sum($pv->oddanaElektricnaEnergija), 1e-6);
    }
}

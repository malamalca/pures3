<?php
declare(strict_types=1);

namespace App\Test\Pures\TSS\OHTSistemi;

use App\Calc\GF\TSS\OHTSistemi\HladilniSistemSHladnoVodo;
use App\Calc\GF\TSS\OHTSistemi\OHTSistem;
use App\Calc\GF\TSS\SistemOHTFactory;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Razvlaževanje pri sistemu s hladno vodo (Excel, list C, I101):
 * - izgube končnih prenosnikov vedno od QC,nd + QDHU,nd (I124),
 * - razvod in generator od QC,nd + QDHU,nd * I101 (I25, I35), ure delovanja od tega z izgubami
 *   prenosnika in razvoda (I107; makro prepiše I26:T27 iz I108:T109),
 * - I101 = 1 pri ventilatorskih konvektorjih, 0 pri ploskovnem hlajenju.
 */
final class RazvlazevanjeHlajenjaTest extends TestCase
{
    public function testMejaKorekcijeEER(): void
    {
        // Pri izstopu 20 °C in ΔT 6 + 10 K je mejna temperatura okolice 4 °C.
        foreach ([-1, 4, 5] as $t) {
            [$cona, $okolje] = $this->conaInOkolje([100, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0, 0]);
            $okolje->zunanjaT[0] = $t;
            $sistem = $this->sistem(['vrsta' => 'hladilniStenskiKonvektor']);
            try {
                $sistem->analiza($cona, $okolje);
                $this->assertGreaterThan(4, $t);
                $this->assertGreaterThan(0, $sistem->energijaZaFotovoltaiko[0]);
            } catch (\DomainException $e) {
                $this->assertLessThanOrEqual(4, $t);
                $this->assertStringContainsString('EER', $e->getMessage());
                $this->assertStringContainsString('jan', $e->getMessage());
            }
        }
    }

    public function testVzporednaPrenosnika(): void
    {
        [$cona, $okolje] = $this->conaInOkolje([0, 0, 0, 0, 0, 0, 200, 0, 0, 0, 0, 0]);
        $sistem = $this->sistem(['vrsta' => 'hladilniStenskiKonvektor']);
        $strop = $this->sistem(['vrsta' => 'ploskovnoHlajenje', 'sistem' => 'stropno'])->koncniPrenosniki[0];
        $strop->id = 'STROP';
        $sistem->koncniPrenosniki[] = $strop;
        foreach ([['PRENOSNIK', 'STROP'], ['STROP', 'PRENOSNIK']] as $vrstniRed) {
            $sistem->hlajenje->prenosniki = $vrstniRed;
            $sistem->analiza($cona, $okolje);
            $this->assertEqualsWithDelta(
                127.46635 / 2,
                $sistem->koncniPrenosniki[0]->toplotneIzgube['hlajenje'][6],
                0.001
            );
            $this->assertEqualsWithDelta(118.0244 / 2, $strop->toplotneIzgube['hlajenje'][6], 0.001);
        }
    }

    /**
     * Pričakovane vrednosti za julij in avgust (QC iz TestniProjekt = 36,0488 / 37,1845; QDHU = 200 / 12; θi - θe - Δθsol = -5 K)
     *
     * @return array
     */
    public static function prenosnikiProvider(): array
    {
        return [
            // ΣΔθ = -0,2 - 1,8 - 0,4 + 0 - 0,3 = -2,7 → faktor 0,54; generator pokriva QDHU
            'stenski konvektor' => [
                ['vrsta' => 'hladilniStenskiKonvektor'],
                true,
                [127.46635, 26.55964],
                [18.17576, 3.78721],
                [381.69092, 79.53137],
                // ure (I107) od vhoda generatorja z izgubami: 381,69 / 31 / 6 = 2,05 → 3
                [3, 1],
            ],
            // ΣΔθ = -0,2 - 1,8 + 0 - 0,2 - 0,3 = -2,5 → faktor 0,5; generator QDHU ne pokriva
            'stropno hlajenje' => [
                ['vrsta' => 'ploskovnoHlajenje', 'sistem' => 'stropno'],
                false,
                [118.0244, 24.59226],
                [7.70366, 3.08884],
                [161.77687, 64.86562],
                [1, 1],
            ],
        ];
    }

    #[DataProvider('prenosnikiProvider')]
    public function testRazvlazevanje(
        array $prenosnik,
        bool $upostevaRazvlazevanje,
        array $izgubePrenosnika,
        array $izgubeRazvoda,
        array $vhodGeneratorja,
        array $urNaDan
    ): void {
        [$cona, $okolje] = $this->conaInOkolje([0, 0, 0, 0, 0, 0, 200, 12, 0, 0, 0, 0]);
        $sistem = $this->sistem($prenosnik);
        $this->assertSame($upostevaRazvlazevanje, $sistem->upostevaRazvlazevanjeHlajenja());

        $sistem->analiza($cona, $okolje);
        $koncniPrenosnik = $sistem->koncniPrenosniki[0];
        $razvod = $sistem->razvodi[0];
        $generator = $sistem->generatorji[0];

        $this->assertEqualsWithDelta($izgubePrenosnika[0], $koncniPrenosnik->toplotneIzgube['hlajenje'][6], 0.001);
        $this->assertEqualsWithDelta($izgubePrenosnika[1], $koncniPrenosnik->toplotneIzgube['hlajenje'][7], 0.001);

        $this->assertEqualsWithDelta($izgubeRazvoda[0], $razvod->toplotneIzgube['hlajenje'][6], 0.001);
        $this->assertEqualsWithDelta($izgubeRazvoda[1], $razvod->toplotneIzgube['hlajenje'][7], 0.001);

        $this->assertEqualsWithDelta($vhodGeneratorja[0], $generator->vneseneIzgube['hlajenje'][6], 0.001);
        $this->assertEqualsWithDelta($vhodGeneratorja[1], $generator->vneseneIzgube['hlajenje'][7], 0.001);

        $this->assertEquals($urNaDan, [$generator->stUrDelovanjaNaDan[6], $generator->stUrDelovanjaNaDan[7]]);
        $this->assertEquals($urNaDan[0] * 31, $sistem->steviloUrDelovanja(6, $cona, $okolje));
    }

    /**
     * Sistem z vrsto iz sheme nastane prek tovarne
     */
    public function testSistemIzTovarne(): void
    {
        $this->assertInstanceOf(
            HladilniSistemSHladnoVodo::class,
            $this->sistem(['vrsta' => 'hladilniStenskiKonvektor'])
        );
    }

    /**
     * Razvlaževanje v mesecu, ko je θi - θe - Δθsol > 0 (april: 26 - 13 - 12 = 1 K): faktor izgub
     * prenosnika bi bil negativen (-2,7), Excel I124 pa ga omeji na 0. Razvod: 0,05 × 100 (I25).
     */
    public function testRazvlazevanjeBrezNegativnihIzgub(): void
    {
        $zunanjaT = [-1, 1, 5, 13, 14, 17, 19, 19, 15, 10, 4, 0];
        [$cona, $okolje] = $this->conaInOkolje([0, 0, 0, 100, 0, 0, 0, 0, 0, 0, 0, 0], $zunanjaT);
        $this->assertEqualsWithDelta(0.0, $cona->energijaHlajenje[3], 1e-9);

        $sistem = $this->sistem(['vrsta' => 'hladilniStenskiKonvektor']);
        $sistem->analiza($cona, $okolje);

        $this->assertEqualsWithDelta(0.0, $sistem->koncniPrenosniki[0]->toplotneIzgube['hlajenje'][3], 1e-9);
        $this->assertEqualsWithDelta(5.0, $sistem->razvodi[0]->toplotneIzgube['hlajenje'][3], 1e-9);
        $this->assertEqualsWithDelta(105.0, $sistem->generatorji[0]->vneseneIzgube['hlajenje'][3], 1e-9);

        // ploskovno hlajenje razvlaževanja ne pokriva: brez hlajenja ni izgub, ur in elektrike
        $sistem = $this->sistem(['vrsta' => 'ploskovnoHlajenje', 'sistem' => 'stropno']);
        $sistem->analiza($cona, $okolje);

        $this->assertEqualsWithDelta(0.0, $sistem->koncniPrenosniki[0]->toplotneIzgube['hlajenje'][3], 1e-9);
        $this->assertEqualsWithDelta(0.0, $sistem->generatorji[0]->vneseneIzgube['hlajenje'][3], 1e-9);
        $this->assertEqualsWithDelta(0.0, $sistem->steviloUrDelovanja(3, $cona, $okolje), 1e-9);
        $this->assertEqualsWithDelta(0.0, $sistem->energijaZaFotovoltaiko[3], 1e-9);
    }

    /**
     * Ure delovanja so omejene na 24 na dan (Excel I109): 4909,29 kWh / 31 / 6 kW = 26,4 → 27 h, a največ 24,
     * torej 744 h v juliju; črpalka 12 W × 744 h = 8,928 kWh. Mesec brez obremenitve ima 0 ur.
     */
    public function testUreDelovanjaNajvec24NaDan(): void
    {
        [$cona, $okolje] = $this->conaInOkolje([0, 0, 0, 0, 0, 0, 3000, 0, 0, 0, 0, 0]);

        $sistem = $this->sistem(['vrsta' => 'hladilniStenskiKonvektor']);
        $sistem->analiza($cona, $okolje);
        $generator = $sistem->generatorji[0];

        $this->assertEqualsWithDelta(4909.29, $generator->vneseneIzgube['hlajenje'][6], 0.01);
        $this->assertEquals(24, $generator->stUrDelovanjaNaDan[6]);
        $this->assertEquals(744, $sistem->steviloUrDelovanja(6, $cona, $okolje));
        $this->assertEqualsWithDelta(8.928, $sistem->razvodi[0]->potrebnaElektricnaEnergija['hlajenje'][6], 1e-9);

        $this->assertEquals(0, $generator->stUrDelovanjaNaDan[0]);
        $this->assertEquals(0, $sistem->steviloUrDelovanja(0, $cona, $okolje));
        $this->assertEqualsWithDelta(0.0, $sistem->razvodi[0]->potrebnaElektricnaEnergija['hlajenje'][0], 1e-9);

        $this->assertEquals(0.0, OHTSistem::urDelovanjaHlajenjaNaDan(0, 6, 6));
        $this->assertEquals(1.0, OHTSistem::urDelovanjaHlajenjaNaDan(1, 6, 6));
        $this->assertEquals(24.0, OHTSistem::urDelovanjaHlajenjaNaDan(1e6, 6, 6));
    }

    /**
     * Izračunu fotovoltaike se posreduje električna energija, ne toplota na vhodu generatorja hladu
     * (pred popravkom 382,81 namesto 21,09 kWh v juliju pri 200 kWh razvlaževanja).
     */
    public function testEnergijaZaFotovoltaiko(): void
    {
        [$cona, $okolje] = $this->conaInOkolje([0, 0, 0, 0, 0, 0, 200, 0, 0, 0, 0, 0]);

        $sistem = $this->sistem(['vrsta' => 'hladilniStenskiKonvektor']);
        $sistem->analiza($cona, $okolje);

        $hlajenje = $sistem->hlajenje;
        $elektrikaJulij = $hlajenje->potrebnaEnergija[6] - $hlajenje->obnovljivaEnergija[6] +
            $hlajenje->potrebnaElektricnaEnergija[6];
        $this->assertEqualsWithDelta(21.09, $elektrikaJulij, 0.005);
        $this->assertEqualsWithDelta($elektrikaJulij, $sistem->energijaZaFotovoltaiko[6], 1e-9);
        $this->assertEqualsWithDelta(
            $sistem->energijaPoEnergentih['elektrika'],
            array_sum($sistem->energijaZaFotovoltaiko),
            1e-9
        );

        $split = SistemOHTFactory::create('splitHlajenje', json_decode(
            '{"id":"HLA","idCone":"Cona1","vrsta":"splitHlajenje","regulacija":"prilagodljivoDelovanje",' .
            '"nazivnaMoc":6,"EER":4}'
        ));
        $split->analiza($cona, $okolje);

        foreach ([0, 3000] as $ogrevanje) {
            $cona->energijaOgrevanje = array_fill(0, 12, $ogrevanje);
            $this->assertSame(0.0, $split->steviloUrDelovanja(0, $cona, $okolje));
            $this->assertSame(62.0, $split->steviloUrDelovanja(6, $cona, $okolje));
            $this->assertEquals(
                $split->generatorji[0]->stUrDelovanjaNaDan[6] * 31,
                $split->steviloUrDelovanja(6, $cona, $okolje)
            );
        }

        $this->assertEqualsWithDelta(35.26, $split->energijaZaFotovoltaiko[6], 0.005);
        $this->assertEqualsWithDelta(
            $split->energijaPoEnergentih['elektrika'],
            array_sum($split->energijaZaFotovoltaiko),
            1e-9
        );
    }

    /**
     * Cona TestniProjekt z danim razvlaževanjem in okolje
     *
     * @param array $razvlazevanje Mesečna energija za razvlaževanje (kWh)
     * @param array|null $zunanjaT Mesečne zunanje temperature
     * @return array
     */
    private function conaInOkolje(array $razvlazevanje, ?array $zunanjaT = null): array
    {
        /** @var array $coneIn */
        $coneIn = json_decode(file_get_contents(PROJECTS . 'Pures' . DS . 'TestniProjekt' . DS . 'izracuni' . DS . 'cone.json'));
        $cona = $coneIn[0];
        $cona->energijaRazvlazevanje = $razvlazevanje;

        $okolje = new \stdClass();
        $okolje->projektnaZunanjaT = -13;
        $okolje->zunanjaT = $zunanjaT ?? [-1, 1, 5, 9, 14, 17, 19, 19, 15, 10, 4, 0];
        $okolje->zunanjaVlaga = [82, 78, 74, 72, 73, 74, 75, 77, 81, 83, 85, 85];

        return [$cona, $okolje];
    }

    /**
     * Sistem s hladno vodo (6 kW, EER 4, črpalka 12 W) z enim končnim prenosnikom
     *
     * @param array $prenosnik Dodatni podatki končnega prenosnika
     * @return \App\Calc\GF\TSS\OHTSistemi\HladilniSistemSHladnoVodo
     */
    private function sistem(array $prenosnik): HladilniSistemSHladnoVodo
    {
        $config = json_decode(<<<EOT
        {
            "id": "HLA",
            "idCone": "Cona1",
            "vrsta": "hladilni",
            "tip": "zracnoHlajen",
            "energent": "elektrika",
            "hlajenje": {
                "generatorji": ["KOMPRESOR"],
                "prenosniki": ["PRENOSNIK"],
                "razvodi": ["RAZVODHLAJENJA"]
            },
            "generatorji": [
                {"id": "KOMPRESOR", "vrsta": "hladilniKompresor", "tip": "batni",
                    "vrstaRegulacije": "vecstopenjsko", "nazivnaMoc": 6, "EER": 4}
            ],
            "razvodi": [
                {"id": "RAZVODHLAJENJA", "vrsta": "hlajenje", "idPrenosnika": "PRENOSNIK", "crpalka": {"moc": 12}}
            ],
            "prenosniki": [
                {"id": "PRENOSNIK", "hidravlicnoUravnotezenje": "staticnoDviznihVodov",
                    "regulacijaTemperature": "referencniProstor"}
            ]
        }
        EOT);
        foreach ($prenosnik as $kljuc => $vrednost) {
            $config->prenosniki[0]->$kljuc = $vrednost;
        }

        $sistem = SistemOHTFactory::create($config->vrsta, $config);
        $this->assertInstanceOf(HladilniSistemSHladnoVodo::class, $sistem);

        return $sistem;
    }
}

<?php
declare(strict_types=1);

namespace App\Test\Pures\TSS\KoncniPrenosniki;

use App\Calc\GF\TSS\OHTSistemi\Podsistemi\KoncniPrenosniki\ToplozracniPrenosnik;
use App\Calc\GF\TSS\OHTSistemi\ToplozracniOHTSistem;
use PHPUnit\Framework\TestCase;

/**
 * Končni prenosnik toplote toplozračnega ogrevalnega sistema.
 *
 * Pričakovane vrednosti izhajajo iz lista H1 v resources/TestniProjekt200.xlsm:
 * - `G244` za AA219 = 3 (toplozračni sistem): Δθint = Δθctr; hidravlično uravnoteženje,
 *   razvrstitev po višini, sevanje in izolacija vgrajenih ogreval ne nastopajo,
 * - `H245`: QH,em,ls = QH,nd · Δθint / (θint − θe),
 * - `G226:G230`: Δθctr po vrsti regulacije temperature prostora (2,5 / 1,6 / 0,7 / 0,7 / 0,5),
 * - `AC300`: eksponent ogrevala n = 1 in ΔpFBH = 0 kPa.
 */
final class ToplozracniPrenosnikTest extends TestCase
{
    /**
     * Upošteva se samo Δθctr, ostali prispevki so nič
     *
     * @return void
     */
    public function testUposteviSamoDeltaTCtr(): void
    {
        $okolje = new \stdClass();
        $okolje->zunanjaT = [-1, 1, 5, 9, 14, 17, 19, 19, 15, 10, 4, 0];

        $cona = new \stdClass();
        $cona->notranjaTOgrevanje = 20;
        $cona->steviloEtaz = 3;

        // hidravlično uravnoteženje in število prenosnikov na izračun ne vplivata
        $config = <<<EOT
        {
            "id": "ZRAK",
            "vrsta": "toplozracniPrenosnik",

            "hidravlicnoUravnotezenje": "neuravnotezeno",
            "regulacijaTemperature": "referencniProstor",
            "stevilo": 20
        }
        EOT;

        $prenosnik = new ToplozracniPrenosnik(json_decode($config));

        $this->assertEquals(0.0, $prenosnik->deltaT_hydr);
        $this->assertEquals(0.0, $prenosnik->deltaT_str);
        $this->assertEquals(1.6, $prenosnik->deltaT_ctr);
        $this->assertEquals(0.0, $prenosnik->deltaT_emb);
        $this->assertEquals(0.0, $prenosnik->deltaT_sol);
        $this->assertEquals(0.0, $prenosnik->deltaT_im);

        // Excel H1 AC300
        $this->assertEquals(1.0, $prenosnik->exponentOgrevala);
        $this->assertEquals(0.0, $prenosnik->deltaP_FBH);

        $sistem = new ToplozracniOHTSistem();

        $preneseneIzgube =
            [1253.581, 783.880, 418.836, 148.943, 21.690, 0.000, 0.000, 0.000, 20.555, 199.631, 804.207, 1256.303];

        $izgube = $prenosnik->toplotneIzgube($preneseneIzgube, $sistem, $cona, $okolje, ['namen' => 'ogrevanje']);

        // QH,em,ls = QH,nd · 1,6 / (20 − θe)
        $roundedResult = array_map(fn($el) => round($el, 2), $izgube['ogrevanje']);
        $expected = [95.51, 66.01, 44.68, 21.66, 5.78, 0.00, 0.00, 0.00, 6.58, 31.94, 80.42, 100.50];
        $this->assertEquals($expected, $roundedResult);
    }

    /**
     * Δθctr po tabeli H1 G226:G230
     *
     * @return void
     */
    public function testDeltaTCtrPoVrstiRegulacije(): void
    {
        $pricakovano = [
            'centralna' => 2.5,
            'referencniProstor' => 1.6,
            'P-krmilnik' => 0.7,
            'PI-krmilnik' => 0.7,
            'PI-krmilnikZOptimizacijo' => 0.5,
        ];

        foreach ($pricakovano as $regulacija => $deltaT_ctr) {
            $config = sprintf('{"id": "ZRAK", "regulacijaTemperature": "%s"}', $regulacija);
            $prenosnik = new ToplozracniPrenosnik(json_decode($config));

            $this->assertEquals($deltaT_ctr, $prenosnik->deltaT_ctr, 'Regulacija ' . $regulacija);
        }
    }

    /**
     * Brez podane regulacije velja centralna regulacija
     *
     * @return void
     */
    public function testPrivzetaRegulacija(): void
    {
        $prenosnik = new ToplozracniPrenosnik(json_decode('{"id": "ZRAK"}'));

        $this->assertEquals(2.5, $prenosnik->deltaT_ctr);
    }

    /**
     * Regulaciji peči na drva pri toplozračnem prenosniku nista podprti
     *
     * @return void
     */
    public function testNepodprtaRegulacija(): void
    {
        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('za toplozračni končni prenosnik ni podprta');

        new ToplozracniPrenosnik(json_decode('{"id": "ZRAK", "regulacijaTemperature": "sobniTermostat"}'));
    }

    /**
     * Celoten toplozračni sistem: končni prenosnik in toplotna črpalka zrak/zrak
     *
     * @return void
     */
    public function testToplozracniSistemSToplotnoCrpalkoZrakZrak(): void
    {
        /** @var array $coneIn */
        $coneIn = json_decode(
            file_get_contents(PROJECTS . 'Pures' . DS . 'TestniProjekt' . DS . 'izracuni' . DS . 'cone.json')
        );
        $cona = $coneIn[0];

        $okolje = new \stdClass();
        $okolje->projektnaZunanjaT = -13;
        $okolje->zunanjaT = [-1, 1, 5, 9, 14, 17, 19, 19, 15, 10, 4, 0];

        $config = <<<EOT
        {
            "id": "TOPLOZRACNI",
            "idCone": "Cona1",
            "vrsta": "toplozracni",
            "energent": "elektrika",

            "ogrevanje": {
                "generatorji": ["TC"],
                "prenosniki": ["Zrak"]
            },

            "generatorji": [
                {
                    "id": "TC",
                    "vrsta": "TC_zrakzrak",
                    "podnebje": "celinsko",
                    "nazivnaMoc": 6,
                    "elektricnaMocNaPrimarnemKrogu": 6,
                    "elektricnaMocNaSekundarnemKrogu": 3
                }
            ],

            "prenosniki": [
                {
                    "id": "Zrak",
                    "vrsta": "toplozracniPrenosnik",
                    "regulacijaTemperature": "referencniProstor"
                }
            ]
        }
        EOT;

        $sistem = new ToplozracniOHTSistem($config);
        $sistem->analiza($cona, $okolje);

        // QH,em,ls (H1 H245)
        $roundedResult = array_map(fn($el) => round($el, 2), $sistem->koncniPrenosniki[0]->toplotneIzgube['ogrevanje']);
        $expected = [95.51, 66.01, 44.68, 21.66, 5.78, 0.00, 0.00, 0.00, 6.58, 31.94, 80.42, 100.50];
        $this->assertEquals($expected, $roundedResult);

        // QH,in,em = QH,nd + QH,em,ls (H1 BH208); toplozračni sistem nima razvoda in hranilnika
        $roundedResult = array_map(fn($el) => round($el, 2), $sistem->ogrevanje->potrebnaEnergija);
        $expected = [1349.09, 849.89, 463.51, 170.61, 27.47, 0.00, 0.00, 0.00, 27.13, 231.57, 884.63, 1356.81];
        $this->assertEquals($expected, $roundedResult);

        // ETČ (H1 BH291) pri tabeliranih grelnih številih za ponor 20 °C
        $roundedResult = array_map(fn($el) => round($el, 2), $sistem->generatorji[0]->E_tc['ogrevanje']);
        $expected = [344.56, 213.43, 107.62, 37.14, 5.74, 0.00, 0.00, 0.00, 5.69, 50.19, 205.39, 334.69];
        $this->assertEquals($expected, $roundedResult);

        // WTČ,aux (H1 BH309)
        $roundedResult = array_map(fn($el) => round($el, 2), $sistem->ogrevanje->potrebnaElektricnaEnergija);
        $expected = [2.22, 1.37, 0.68, 0.23, 0.04, 0.00, 0.00, 0.00, 0.04, 0.32, 1.31, 2.14];
        $this->assertEquals($expected, $roundedResult);

        $roundedResult = array_map(fn($el) => round($el, 2), $sistem->ogrevanje->obnovljivaEnergija);
        $expected = [1004.53, 636.46, 355.89, 133.46, 21.74, 0.00, 0.00, 0.00, 21.44, 181.38, 679.24, 1022.12];
        $this->assertEquals($expected, $roundedResult);
    }
}

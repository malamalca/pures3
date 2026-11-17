<?php
declare(strict_types=1);

namespace App\Test\Pures\TSS\OHTSistemi;

use App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\ToplotnaCrpalkaZrakZrak;
use App\Calc\GF\TSS\OHTSistemi\ToplozracniOHTSistem;
use PHPUnit\Framework\TestCase;

/**
 * Toplotna črpalka zrak/zrak v toplozračnem ogrevalnem sistemu na električno energijo.
 *
 * Pričakovane vrednosti so izračunane po modelu lista H1 iz resources/TestniProjekt200.xlsm za
 * AA223 = 31 (toplozračni sistem + električna energija):
 * - Qh,in,d,i = Qh,in,d · wh,i (delitev po trajanju temperaturnih razredov, list TRL),
 * - QTČ,dej,i = Pn,gen · rel.moč,i, kjer rel.moč za ponor 20 °C znaša 0,76 / 0,92 / 1,08 / 1,15
 *   (H1 AF425:AJ425),
 * - COPt,i = COPΔθ,i · 1 · 1 (H1 BH283: pri AA223 = 31 ni korekcije fΔθ,TČ niti ft,TČ),
 * - ETČ = Σ Qh,in,d,i / COPt,i (H1 BH287:BH291),
 * - WTČ,aux = (Pprim,aux + Psek,aux) · 0,001 · Σ tON,TČ,i (H1 BH309).
 */
final class ToplozracniOHTSistemZrakZrakTest extends TestCase
{
    /**
     * Podatki cone in okolja, enaki kot pri ostalih testih ogrevalnih sistemov
     *
     * @return array
     */
    private function podatki(): array
    {
        /** @var array $coneIn */
        $coneIn = json_decode(
            file_get_contents(PROJECTS . 'Pures' . DS . 'TestniProjekt' . DS . 'izracuni' . DS . 'cone.json')
        );

        $okolje = new \stdClass();
        $okolje->projektnaZunanjaT = -13;
        $okolje->zunanjaT = [-1, 1, 5, 9, 14, 17, 19, 19, 15, 10, 4, 0];

        return [$coneIn[0], $okolje];
    }

    /**
     * Konfiguracija toplozračnega sistema z eno samo toplotno črpalko zrak/zrak
     *
     * @param string $podatkiGeneratorja Dodatni podatki generatorja (json brez uvodne vejice)
     * @return string
     */
    private function config(string $podatkiGeneratorja): string
    {
        return <<<EOT
        {
            "id": "TCZrakZrak",
            "idCone": "Cona1",
            "vrsta": "toplozracni",
            "energent": "elektrika",

            "ogrevanje": {
                "generatorji": ["TC"]
            },

            "generatorji": [
                {
                    "id": "TC",
                    "vrsta": "TC_zrakzrak",
                    "podnebje": "celinsko",
                    "nazivnaMoc": 6,
                    "elektricnaMocNaPrimarnemKrogu": 6,
                    "elektricnaMocNaSekundarnemKrogu": 3
                    {$podatkiGeneratorja}
                }
            ]
        }
        EOT;
    }

    /**
     * Brez vnesenega nazivnega COP veljajo tabelirane vrednosti za ponor 20 °C (H1 AG420:AJ420)
     *
     * @return void
     */
    public function testTabeliranCOP(): void
    {
        [$cona, $okolje] = $this->podatki();

        $sistem = new ToplozracniOHTSistem($this->config(''));
        $sistem->analiza($cona, $okolje);

        /** @var \App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\ToplotnaCrpalkaZrakZrak $generator */
        $generator = $sistem->generatorji[0];

        $this->assertEquals(ToplotnaCrpalkaZrakZrak::PRIVZETI_COP, $generator->cop);

        $roundedResult = array_map(fn($el) => round($el, 2), $generator->E_tc['ogrevanje']);
        $expected = [320.17, 196.85, 97.25, 32.43, 4.53, 0.00, 0.00, 0.00, 4.31, 43.27, 186.71, 309.90];
        $this->assertEquals($expected, $roundedResult);

        $roundedResult = array_map(fn($el) => round($el, 2), $generator->potrebnaElektricnaEnergija['ogrevanje']);
        $expected = [2.07, 1.26, 0.62, 0.20, 0.03, 0.00, 0.00, 0.00, 0.03, 0.27, 1.19, 1.98];
        $this->assertEquals($expected, $roundedResult);

        // generator sam ne povzroča toplotnih izgub, potrebna energija ostane energija ogrevanja cone
        $roundedResult = array_map(fn($el) => round($el, 2), $sistem->ogrevanje->potrebnaEnergija);
        $expected = [1253.58, 783.88, 418.84, 148.94, 21.69, 0.00, 0.00, 0.00, 20.56, 199.63, 804.21, 1256.30];
        $this->assertEquals($expected, $roundedResult);

        $roundedResult = array_map(fn($el) => round($el, 2), $sistem->ogrevanje->obnovljivaEnergija);
        $expected = [933.41, 587.03, 321.59, 116.52, 17.16, 0.00, 0.00, 0.00, 16.24, 156.36, 617.49, 946.40];
        $this->assertEquals($expected, $roundedResult);
    }

    /**
     * Z vnesenim nazivnim COP se grelna števila izračunajo po H1 AN420:AN423 pri θout = 20 °C
     *
     * @return void
     */
    public function testIzracunanCOP(): void
    {
        [$cona, $okolje] = $this->podatki();

        $sistem = new ToplozracniOHTSistem($this->config(', "nazivniCOP": 3'));
        $sistem->analiza($cona, $okolje);

        /** @var \App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\ToplotnaCrpalkaZrakZrak $generator */
        $generator = $sistem->generatorji[0];

        $this->assertEquals([], $generator->cop);

        $roundedResult = array_map(fn($el) => round($el, 2), $generator->E_tc['ogrevanje']);
        $expected = [249.73, 147.07, 64.46, 19.08, 2.34, 0.00, 0.00, 0.00, 2.28, 24.74, 123.37, 225.64];
        $this->assertEquals($expected, $roundedResult);

        // aux energija je neodvisna od COP, odvisna je od relativnih moči po razredih
        $roundedResult = array_map(fn($el) => round($el, 2), $generator->potrebnaElektricnaEnergija['ogrevanje']);
        $expected = [2.07, 1.26, 0.62, 0.20, 0.03, 0.00, 0.00, 0.00, 0.03, 0.27, 1.19, 1.98];
        $this->assertEquals($expected, $roundedResult);

        $roundedResult = array_map(fn($el) => round($el, 2), $sistem->ogrevanje->obnovljivaEnergija);
        $expected = [1003.85, 636.81, 354.37, 129.87, 19.35, 0.00, 0.00, 0.00, 18.28, 174.89, 680.84, 1030.67];
        $this->assertEquals($expected, $roundedResult);
    }

    /**
     * Vneseno grelno število ima prednost pred izračunom iz nazivnega COP
     *
     * @return void
     */
    public function testVnesenaGrelnaStevila(): void
    {
        [$cona, $okolje] = $this->podatki();

        $config = ', "nazivniCOP": 3, "cop": {"w-7": 3.4, "w2": 3.9, "w7": 4.6, "w10": 4.8}';
        $sistem = new ToplozracniOHTSistem($this->config($config));
        $sistem->analiza($cona, $okolje);

        $generator = $sistem->generatorji[0];

        $roundedResult = array_map(fn($el) => round($el, 2), $generator->E_tc['ogrevanje']);
        $expected = [320.17, 196.85, 97.25, 32.43, 4.53, 0.00, 0.00, 0.00, 4.31, 43.27, 186.71, 309.90];
        $this->assertEquals($expected, $roundedResult);
    }

    /**
     * Brez nazivne moči izračuna relativnih moči po temperaturnih razredih ni mogoče izvesti
     *
     * @return void
     */
    public function testManjkajocaNazivnaMoc(): void
    {
        [$cona, $okolje] = $this->podatki();

        $config = <<<EOT
        {
            "id": "TCZrakZrak",
            "idCone": "Cona1",
            "vrsta": "toplozracni",
            "energent": "elektrika",

            "ogrevanje": {
                "generatorji": ["TC"]
            },

            "generatorji": [
                {
                    "id": "TC",
                    "vrsta": "TC_zrakzrak",
                    "podnebje": "celinsko"
                }
            ]
        }
        EOT;

        $sistem = new ToplozracniOHTSistem($config);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('nima vnesene nazivne moči');

        $sistem->analiza($cona, $okolje);
    }

    /**
     * Model velja samo za ogrevanje
     *
     * @return void
     */
    public function testTSVNiPodprta(): void
    {
        [$cona, $okolje] = $this->podatki();

        $config = <<<EOT
        {
            "id": "TCZrakZrak",
            "idCone": "Cona1",
            "vrsta": "toplozracni",
            "energent": "elektrika",

            "tsv": {
                "rezim": "55/45",
                "generatorji": ["TC"]
            },

            "generatorji": [
                {
                    "id": "TC",
                    "vrsta": "TC_zrakzrak",
                    "podnebje": "celinsko",
                    "nazivnaMoc": 6
                }
            ]
        }
        EOT;

        $sistem = new ToplozracniOHTSistem($config);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('je namenjena samo ogrevanju');

        $sistem->analiza($cona, $okolje);
    }
}

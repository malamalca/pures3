<?php
declare(strict_types=1);

namespace App\Test\Pures\TSS\OHTSistemi;

use App\Calc\GF\TSS\OHTSistemi\ToplovodniOHTSistem;
use PHPUnit\Framework\TestCase;

final class ToplovodniOHTSistemOgrevanjeTCTest extends TestCase
{
    public function testTCZrakVoda(): void
    {
        /** @var array $coneIn */
        $coneIn = json_decode(file_get_contents(PROJECTS . 'Pures' . DS . 'TestniProjekt' . DS . 'izracuni' . DS . 'cone.json'));
        $cona = $coneIn[0];

        $okolje = new \stdClass();
        $okolje->projektnaZunanjaT = -13;
        $okolje->zunanjaT = [-1, 1, 5, 9, 14, 17, 19, 19, 15, 10, 4, 0];

        $config = <<<EOT
        {
            "id": "TC",
            "idCone": "Cona1",
            "vrsta": "toplovodni",
            "energent": "elektrika",
            
            "ogrevanje": {
                "rezim": "40/30",
                "generatorji": ["TC"],
                "razvodi": ["Ogrevanje"],
                "prenosniki": ["Talno"]
            },
    
            "generatorji": [
                {
                    "id": "TC",
                    "vrsta": "TC_zrakvoda",
                    "podnebje": "celinsko",
                    "nazivnaMoc": 6,
                    "nazivniCOP": 3,
                    "elektricnaMocNaPrimarnemKrogu": 6,
                    "elektricnaMocNaSekundarnemKrogu": 3
                }
            ],
    
            "razvodi": [
                {
                    "vrsta": "dvocevni",
                    "id": "Ogrevanje",
                    "idPrenosnika": "Talno",
                    "crpalka": {},
                    "ceviHorizontaliVodi": {
                        "delezVOgrevaniConi": 0.8
                    },
                    "ceviDvizniVodi": {
                        "delezVOgrevaniConi": 0.8
                    },
                    "ceviPrikljucniVodi": {
                    }
                }
            ],

            "prenosniki": [
                {
                    "id": "Talno",
                    "vrsta": "ploskovnaOgrevala",
    
                    "sistem": "talno_mokri",
                    "izolacija": "100%",
    
                    "hidravlicnoUravnotezenje": "staticnoDviznihVodov",
                    "regulacijaTemperature": "referencniProstor",
    
                    "mocRegulatorja": 1,
                    "steviloRegulatorjev": 1
                }
            ]
        }
        EOT;

        $sistem = new ToplovodniOHTSistem($config);

        $sistem->analiza($cona, $okolje);

        $izgubePrenosnikov = $sistem->koncniPrenosniki[0]->toplotneIzgube['ogrevanje'];
        $roundedResult = array_map(fn($el) => round($el, 2), $izgubePrenosnikov);
        $expected = [93.78, 65.54, 45.73, 23.31, 6.59, 0.00, 0.00, 0.00, 7.47, 33.26, 78.89, 98.38];
        $this->assertEquals($expected, $roundedResult);

        $izgubeRazvoda = $sistem->razvodi[0]->toplotneIzgube['ogrevanje'];
        $roundedResult = array_map(fn($el) => round($el, 2), $izgubeRazvoda);
        $expected = [220.90, 148.98, 96.00, 44.38, 7.40, 0.00, 0.00, 0.00, 7.23, 58.14, 154.55, 221.50];
        $this->assertEquals($expected, $roundedResult);

        $potrebnaElektricnaEnergija = $sistem->razvodi[0]->potrebnaElektricnaEnergija['ogrevanje'];
        $roundedResult = array_map(fn($el) => round($el, 2), $potrebnaElektricnaEnergija);
        $expected = [27.79, 24.41, 26.12, 19.06, 2.94, 0.00, 0.00, 0.00, 2.79, 24.73, 26.08, 27.79];
        $this->assertEquals($expected, $roundedResult);

        $potrebnaEnergija = $sistem->generatorji[0]->E_tc['ogrevanje'];
        $roundedResult = array_map(fn($el) => round($el, 2), $potrebnaEnergija);
        $expected = [513.28, 321.05, 169.76, 63.50, 10.23, 0.00, 0.00, 0.00, 10.20, 82.46, 302.88, 490.35];
        $this->assertEquals($expected, $roundedResult);

        $potrebnaElektricnaEnergija = $sistem->generatorji[0]->potrebnaElektricnaEnergija['ogrevanje'];
        $roundedResult = array_map(fn($el) => round($el, 2), $potrebnaElektricnaEnergija);
        $expected = [2.41, 1.51, 0.79, 0.30, 0.05, 0.00, 0.00, 0.00, 0.05, 0.39, 1.42, 2.30];
        $this->assertEquals($expected, $roundedResult);

        $potrebnaToplotaZaGenerator = $sistem->ogrevanje->potrebnaEnergija;
        $roundedResult = array_map(fn($el) => round($el, 2), $potrebnaToplotaZaGenerator);
        $expected = [1379.15, 887.67, 512.54, 206.28, 35.34, 0.00, 0.00, 0.00, 34.89, 271.18, 915.74, 1383.44];
        $this->assertEquals($expected, $roundedResult);

        $potrebnaElektricnaEnergijaSistema = $sistem->ogrevanje->potrebnaElektricnaEnergija;
        $roundedResult = array_map(fn($el) => round($el, 2), $potrebnaElektricnaEnergijaSistema);
        $expected = [30.94, 26.59, 27.66, 19.91, 3.08, 0.00, 0.00, 0.00, 2.91, 25.83, 28.22, 30.84];
        $this->assertEquals($expected, $roundedResult);

        $obnovljivaEnergija = $sistem->ogrevanje->obnovljivaEnergija;
        $roundedResult = array_map(fn($el) => round($el, 2), $obnovljivaEnergija);
        $expected = [865.87, 566.62, 342.78, 142.78, 25.11, 0.00, 0.00, 0.00, 24.69, 188.72, 612.86, 893.09];
        $this->assertEquals($expected, $roundedResult);
    }

    public function testTCVodaVoda(): void
    {
        $coneIn = json_decode(file_get_contents(PROJECTS . 'Pures' . DS . 'TestniProjekt' . DS . 'izracuni' . DS . 'cone.json'));
        $cona = $coneIn[0];

        $okolje = new \stdClass();
        $okolje->projektnaZunanjaT = -13;
        $okolje->zunanjaT = [-1, 1, 5, 9, 14, 17, 19, 19, 15, 10, 4, 0];

        $config = <<<EOT
        {
            "id": "TC",
            "idCone": "Cona1",
            "vrsta": "toplovodni",
            "energent": "elektrika",

            "ogrevanje": {
                "rezim": "40/30",
                "generatorji": ["TC"],
                "razvodi": ["Ogrevanje"],
                "prenosniki": ["Talno"]
            },

            "generatorji": [
                {
                    "id": "TC",
                    "vrsta": "TC_vodavoda",
                    "nazivnaMoc": 6,
                    "nazivniCOP": 3,
                    "elektricnaMocNaPrimarnemKrogu": 6,
                    "elektricnaMocNaSekundarnemKrogu": 3
                }
            ],

            "razvodi": [
                {
                    "vrsta": "dvocevni",
                    "id": "Ogrevanje",
                    "idPrenosnika": "Talno",
                    "crpalka": {},
                    "ceviHorizontaliVodi": {
                        "delezVOgrevaniConi": 0.8
                    },
                    "ceviDvizniVodi": {
                        "delezVOgrevaniConi": 0.8
                    },
                    "ceviPrikljucniVodi": {
                    }
                }
            ],

            "prenosniki": [
                {
                    "id": "Talno",
                    "vrsta": "ploskovnaOgrevala",

                    "sistem": "talno_mokri",
                    "izolacija": "100%",

                    "hidravlicnoUravnotezenje": "staticnoDviznihVodov",
                    "regulacijaTemperature": "referencniProstor",

                    "mocRegulatorja": 1,
                    "steviloRegulatorjev": 1
                }
            ]
        }
        EOT;

        $sistem = new ToplovodniOHTSistem($config);

        $sistem->analiza($cona, $okolje);

        $izgubePrenosnikov = $sistem->koncniPrenosniki[0]->toplotneIzgube['ogrevanje'];
        $roundedResult = array_map(fn($el) => round($el, 2), $izgubePrenosnikov);
        $expected = [93.78, 65.54, 45.73, 23.31, 6.59, 0.00, 0.00, 0.00, 7.47, 33.26, 78.89, 98.38];
        $this->assertEquals($expected, $roundedResult);

        $izgubeRazvoda = $sistem->razvodi[0]->toplotneIzgube['ogrevanje'];
        $roundedResult = array_map(fn($el) => round($el, 2), $izgubeRazvoda);
        $expected = [220.90, 148.98, 96.00, 44.38, 7.40, 0.00, 0.00, 0.00, 7.23, 58.14, 154.55, 221.50];
        $this->assertEquals($expected, $roundedResult);

        $potrebnaElektricnaEnergija = $sistem->razvodi[0]->potrebnaElektricnaEnergija['ogrevanje'];
        $roundedResult = array_map(fn($el) => round($el, 2), $potrebnaElektricnaEnergija);
        $expected = [27.79, 24.41, 26.12, 19.06, 2.94, 0.00, 0.00, 0.00, 2.79, 24.73, 26.08, 27.79];
        $this->assertEquals($expected, $roundedResult);

        $potrebnaEnergija = $sistem->generatorji[0]->E_tc['ogrevanje'];
        $roundedResult = array_map(fn($el) => round($el, 2), $potrebnaEnergija);
        $expected = [524.37, 337.51, 194.87, 78.43, 13.44, 0.00, 0.00, 0.00, 13.27, 103.11, 348.18, 526.01];
        $this->assertEquals($expected, $roundedResult);

        $potrebnaElektricnaEnergija = $sistem->generatorji[0]->potrebnaElektricnaEnergija['ogrevanje'];
        $roundedResult = array_map(fn($el) => round($el, 2), $potrebnaElektricnaEnergija);
        $expected = [1.97, 1.27, 0.73, 0.29, 0.05, 0.00, 0.00, 0.00, 0.05, 0.39, 1.31, 1.98];
        $this->assertEquals($expected, $roundedResult);

        $potrebnaElektricnaEnergijaSistema = $sistem->ogrevanje->potrebnaElektricnaEnergija;
        $roundedResult = array_map(fn($el) => round($el, 2), $potrebnaElektricnaEnergijaSistema);
        $expected = [30.50, 26.35, 27.59, 19.91, 3.08, 0.00, 0.00, 0.00, 2.92, 25.84, 28.11, 30.51];
        $this->assertEquals($expected, $roundedResult);

        $obnovljivaEnergija = $sistem->ogrevanje->obnovljivaEnergija;
        $roundedResult = array_map(fn($el) => round($el, 2), $obnovljivaEnergija);
        $expected = [854.77, 550.16, 317.66, 127.85, 21.91, 0.00, 0.00, 0.00, 21.62, 168.07, 567.56, 857.43];
        $this->assertEquals($expected, $roundedResult);
    }

    /**
     * Toplotna črpalka zemlja/voda; pričakovane vrednosti so iz orodja Excel (list H, vrstice 76 in 77)
     *
     * @return void
     */
    public function testTCZemljaVoda(): void
    {
        $coneIn = json_decode(file_get_contents(PROJECTS . 'Pures' . DS . 'TestniProjekt' . DS . 'izracuni' . DS . 'cone.json'));

        $okolje = new \stdClass();
        $okolje->projektnaZunanjaT = -13;
        $okolje->zunanjaT = [-1, 1, 5, 9, 14, 17, 19, 19, 15, 10, 4, 0];

        $pricakovano = [
            // površinski kolektor: θso = 1,5 + 0,15 θe
            'povrsinskiKolektor' => [
                [482.55, 308.18, 175.16, 69.37, 11.65, 0.00, 0.00, 0.00, 11.45, 90.83, 314.19, 482.17],
                [2.05, 1.28, 0.74, 0.29, 0.05, 0.00, 0.00, 0.00, 0.05, 0.38, 1.32, 2.00],
            ],
            // globinski sistem: θso = 10 °C
            'globinskiSistem' => [
                [374.55, 241.08, 139.20, 56.02, 9.60, 0.00, 0.00, 0.00, 9.48, 73.65, 248.70, 375.72],
                [1.68, 1.08, 0.63, 0.25, 0.04, 0.00, 0.00, 0.00, 0.04, 0.33, 1.12, 1.69],
            ],
        ];

        foreach ($pricakovano as $sistemVira => [$energijaTC, $pomoznaEnergija]) {
            $config = <<<EOT
            {
                "id": "TC",
                "idCone": "Cona1",
                "vrsta": "toplovodni",
                "energent": "elektrika",
                "ogrevanje": {
                    "rezim": "40/30",
                    "generatorji": ["TC"],
                    "razvodi": ["Ogrevanje"],
                    "prenosniki": ["Talno"]
                },
                "generatorji": [
                    {
                        "id": "TC",
                        "vrsta": "TC_zemljavoda",
                        "sistemVira": "$sistemVira",
                        "nazivnaMoc": 6,
                        "nazivniCOP": 3,
                        "elektricnaMocNaPrimarnemKrogu": 6,
                        "elektricnaMocNaSekundarnemKrogu": 3
                    }
                ],
                "razvodi": [
                    {
                        "vrsta": "dvocevni",
                        "id": "Ogrevanje",
                        "idPrenosnika": "Talno",
                        "crpalka": {},
                        "ceviHorizontaliVodi": {"delezVOgrevaniConi": 0.8},
                        "ceviDvizniVodi": {"delezVOgrevaniConi": 0.8},
                        "ceviPrikljucniVodi": {}
                    }
                ],
                "prenosniki": [
                    {
                        "id": "Talno",
                        "vrsta": "ploskovnaOgrevala",
                        "sistem": "talno_mokri",
                        "izolacija": "100%",
                        "hidravlicnoUravnotezenje": "staticnoDviznihVodov",
                        "regulacijaTemperature": "referencniProstor",
                        "mocRegulatorja": 1,
                        "steviloRegulatorjev": 1
                    }
                ]
            }
            EOT;

            $sistem = new ToplovodniOHTSistem($config);
            $sistem->analiza($coneIn[0], $okolje);

            $zaokrozeno = fn(array $v) => array_map(fn($el) => round($el, 2), $v);
            $this->assertEquals($energijaTC, $zaokrozeno($sistem->generatorji[0]->E_tc['ogrevanje']), $sistemVira);
            $this->assertEquals(
                $pomoznaEnergija,
                $zaokrozeno($sistem->generatorji[0]->potrebnaElektricnaEnergija['ogrevanje']),
                $sistemVira
            );
        }
    }

    /**
     * Korekcija COP po vrsti prenosnika (radiatorji, režim 55/45, podmerjena TČ voda/voda 2,5 kW), da faktor
     * obremenitve preide več razredov tabele. Razmerje E_TČ / Q je iz orodja Excel (list H, vrstica 76 / vrstica 227);
     * razmerje ni odvisno od toplote, ki jo dobi generator, zato se ujema tudi ob razlikah v izgubah prenosnikov.
     *
     * @return void
     */
    public function testTCVodaVodaRadiatorjiKorekcijaCOP(): void
    {
        $coneIn = json_decode(file_get_contents(PROJECTS . 'Pures' . DS . 'TestniProjekt' . DS . 'izracuni' . DS . 'cone.json'));

        $okolje = new \stdClass();
        $okolje->projektnaZunanjaT = -13;
        $okolje->zunanjaT = [-1, 1, 5, 9, 14, 17, 19, 19, 15, 10, 4, 0];

        $config = <<<EOT
        {
            "id": "TC",
            "idCone": "Cona1",
            "vrsta": "toplovodni",
            "energent": "elektrika",
            "ogrevanje": {
                "rezim": "55/45",
                "generatorji": ["TC"],
                "razvodi": ["Ogrevanje"],
                "prenosniki": ["Radiatorji"]
            },
            "generatorji": [
                {
                    "id": "TC",
                    "vrsta": "TC_vodavoda",
                    "nazivnaMoc": 2.5,
                    "nazivniCOP": 3
                }
            ],
            "razvodi": [
                {
                    "vrsta": "dvocevni",
                    "id": "Ogrevanje",
                    "idPrenosnika": "Radiatorji",
                    "crpalka": {},
                    "ceviHorizontaliVodi": {"delezVOgrevaniConi": 0.8},
                    "ceviDvizniVodi": {"delezVOgrevaniConi": 0.8},
                    "ceviPrikljucniVodi": {}
                }
            ],
            "prenosniki": [
                {
                    "id": "Radiatorji",
                    "vrsta": "radiatorji",
                    "namestitev": "zunanjeStene",
                    "hidravlicnoUravnotezenje": "staticnoDviznihVodov",
                    "regulacijaTemperature": "referencniProstor",
                    "mocRegulatorja": 1,
                    "steviloRegulatorjev": 1
                }
            ]
        }
        EOT;

        $sistem = new ToplovodniOHTSistem($config);
        $sistem->analiza($coneIn[0], $okolje);

        $generator = $sistem->generatorji[0];
        $razmerja = [];
        foreach ($generator->E_tc['ogrevanje'] as $mesec => $energija) {
            $toplota = $generator->vneseneIzgube['ogrevanje'][$mesec];
            if ($toplota > 0) {
                $razmerja[] = round($energija / $toplota, 4);
            }
        }

        // januar, december: FC 0,75 → ft 0,922; februar: 0,848; ostali meseci: 0,801
        $this->assertEquals([0.5814, 0.6322, 0.6693, 0.6693, 0.6693, 0.6693, 0.6693, 0.6693, 0.5814], $razmerja);
    }

    /**
     * Standardna moč je manjša od projektne moči in nazivne moči generatorja (Excel, list H, `BE210`)
     *
     * @return void
     */
    public function testStandardnaMocPodmerjeniGenerator(): void
    {
        $cona = new \stdClass();
        $cona->specTransmisijskeIzgube = 143.877;
        $cona->specVentilacijskeIzgube = 8.184;
        $cona->notranjaTOgrevanje = 20;
        $okolje = new \stdClass();
        $okolje->projektnaZunanjaT = -13;

        // projektna moč: (143,877 + 8,184) · 33 / 1000 = 5,018 kW
        $projektnaMoc = (143.877 + 8.184) * 33 / 1000;

        $sistem = fn(?float $moc) => new ToplovodniOHTSistem(json_encode([
            'id' => 'S',
            'idCone' => 'Cona1',
            'vrsta' => 'toplovodni',
            'energent' => 'elektrika',
            'ogrevanje' => ['rezim' => '40/30', 'generatorji' => ['TC']],
            'generatorji' => [['id' => 'TC', 'vrsta' => 'TC_vodavoda', 'nazivniCOP' => 3] + ($moc ? ['nazivnaMoc' => $moc] : [])],
        ]));

        $this->assertEqualsWithDelta(2.5, $sistem(2.5)->standardnaMoc($cona, $okolje), 1e-9);
        $this->assertEqualsWithDelta($projektnaMoc, $sistem(6)->standardnaMoc($cona, $okolje), 1e-9);
        // brez podane moči generatorja velja projektna moč
        $this->assertEqualsWithDelta($projektnaMoc, $sistem(null)->standardnaMoc($cona, $okolje), 1e-9);
    }

    /**
     * Podmerjena TČ zemlja/voda (2,5 kW) z radiatorji 55/45: faktor obremenitve preide več razredov ft, obratovalne ure
     * se računajo z nazivno močjo generatorja. Razmerje E_TČ / Q je iz orodja Excel (list H, vrstica 76 / vrstica 227).
     *
     * @return void
     */
    public function testTCZemljaVodaRadiatorjiPodmerjena(): void
    {
        $coneIn = json_decode(file_get_contents(PROJECTS . 'Pures' . DS . 'TestniProjekt' . DS . 'izracuni' . DS . 'cone.json'));

        $okolje = new \stdClass();
        $okolje->projektnaZunanjaT = -13;
        $okolje->zunanjaT = [-1, 1, 5, 9, 14, 17, 19, 19, 15, 10, 4, 0];

        $config = json_encode([
            'id' => 'TC',
            'idCone' => 'Cona1',
            'vrsta' => 'toplovodni',
            'energent' => 'elektrika',
            'ogrevanje' => ['rezim' => '55/45', 'generatorji' => ['TC'], 'razvodi' => ['Ogrevanje'], 'prenosniki' => ['Radiatorji']],
            'generatorji' => [[
                'id' => 'TC', 'vrsta' => 'TC_zemljavoda', 'sistemVira' => 'povrsinskiKolektor', 'nazivnaMoc' => 2.5, 'nazivniCOP' => 3,
            ]],
            'razvodi' => [[
                'vrsta' => 'dvocevni', 'id' => 'Ogrevanje', 'idPrenosnika' => 'Radiatorji', 'crpalka' => new \stdClass(),
                'ceviHorizontaliVodi' => ['delezVOgrevaniConi' => 0.8], 'ceviDvizniVodi' => ['delezVOgrevaniConi' => 0.8],
                'ceviPrikljucniVodi' => new \stdClass(),
            ]],
            'prenosniki' => [[
                'id' => 'Radiatorji', 'vrsta' => 'radiatorji', 'namestitev' => 'zunanjeStene',
                'hidravlicnoUravnotezenje' => 'staticnoDviznihVodov', 'regulacijaTemperature' => 'referencniProstor',
                'mocRegulatorja' => 1, 'steviloRegulatorjev' => 1,
            ]],
        ]);

        $sistem = new ToplovodniOHTSistem($config);
        $sistem->analiza($coneIn[0], $okolje);

        $generator = $sistem->generatorji[0];
        $razmerja = [];
        foreach ($generator->E_tc['ogrevanje'] as $mesec => $energija) {
            $toplota = $generator->vneseneIzgube['ogrevanje'][$mesec];
            if ($toplota > 0) {
                $razmerja[] = round($energija / $toplota, 4);
            }
        }

        $this->assertEquals([0.4951, 0.5353, 0.5604, 0.554, 0.546, 0.5445, 0.5524, 0.562, 0.5109], $razmerja);
    }

    /**
     * TČ zemlja/voda za TSV (posredno ogrevan hranilnik 250 l, razvod s cirkulacijo 24 h). Razmerje E_TČ / Q je iz
     * orodja Excel (list W, vrstica 96 / vrstica 84; površinski kolektor in globinski sistem, 6 kW, COP 3, 55/45).
     * Razmerje ne zavisi od izgub razvoda in hranilnika, zato se ujema tudi ob razlikah v teh izgubah (PHP: −0,3 %).
     *
     * @return void
     */
    public function testTCZemljaVodaTSV(): void
    {
        $coneIn = json_decode(file_get_contents(PROJECTS . 'Pures' . DS . 'TestniProjekt' . DS . 'izracuni' . DS . 'cone.json'));

        $okolje = new \stdClass();
        $okolje->projektnaZunanjaT = -13;
        $okolje->zunanjaT = [-1, 1, 5, 9, 14, 17, 19, 19, 15, 10, 4, 0];

        $pricakovano = [
            'povrsinskiKolektor' => [
                0.4798, 0.4771, 0.4718, 0.4664, 0.4597, 0.4557, 0.4530, 0.4530, 0.4583, 0.4651, 0.4731, 0.4785,
            ],
            'globinskiSistem' => array_fill(0, 12, 0.4025),
        ];

        foreach ($pricakovano as $sistemVira => $razmerje) {
            $config = <<<EOT
            {
                "id": "TC",
                "idCone": "Cona1",
                "vrsta": "toplovodni",
                "energent": "elektrika",
                "tsv": {
                    "steviloIteracij": 1,
                    "rezim": "55/45",
                    "generatorji": ["TC"],
                    "razvodi": ["TSV"],
                    "hranilniki": ["TSV"]
                },
                "generatorji": [
                    {
                        "id": "TC",
                        "vrsta": "TC_zemljavoda",
                        "sistemVira": "$sistemVira",
                        "nazivnaMoc": 6,
                        "nazivniCOP": 3,
                        "elektricnaMocNaPrimarnemKrogu": 6,
                        "elektricnaMocNaSekundarnemKrogu": 6
                    }
                ],
                "razvodi": [
                    {
                        "vrsta": "toplavoda",
                        "id": "TSV",
                        "crpalka": {"casDelovanja": 24},
                        "ceviHorizontaliVodi": {},
                        "ceviDvizniVodi": {},
                        "ceviPrikljucniVodi": {}
                    }
                ],
                "hranilniki": [
                    {
                        "id": "TSV",
                        "vrsta": "posrednoOgrevan",
                        "volumen": 250,
                        "istiProstorKotGrelnik": true,
                        "znotrajOvoja": true
                    }
                ]
            }
            EOT;

            $sistem = new ToplovodniOHTSistem($config);
            $sistem->analiza($coneIn[0], $okolje);

            $generator = $sistem->generatorji[0];
            foreach ($generator->E_tc['tsv'] as $mesec => $energija) {
                $this->assertEqualsWithDelta(
                    $razmerje[$mesec],
                    $energija / $generator->vneseneIzgube['tsv'][$mesec],
                    0.0002,
                    "$sistemVira, mesec $mesec"
                );
            }
        }
    }
}

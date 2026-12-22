<?php
declare(strict_types=1);

namespace App\Test\Pures\TSS\Razvodi;

use App\Calc\GF\TSS\OHTSistemi\Podsistemi\Razvodi\Izbire\VrstaRazvodnihCevi;
use App\Calc\GF\TSS\OHTSistemi\Podsistemi\Razvodi\RazvodTSV;
use PHPUnit\Framework\TestCase;

final class RazvodTSVTest extends TestCase
{
    public function testDolzinaCevi(): void
    {
        $cona = new \stdClass();
        $cona->dolzina = 10;
        $cona->sirina = 8;
        $cona->steviloEtaz = 3;
        $cona->etaznaVisina = 3;

        $config = <<<EOT
        {
            "vrsta": "toplavoda",
            "crpalka": {},
            "ceviHorizontaliVodi": {
            },
            "ceviDvizniVodi": {
            },
            "ceviPrikljucniVodi": {
            }
        }
        EOT;

        $razvodTSV = new RazvodTSV($config);

        $dolzina = $razvodTSV->dolzinaCevi(VrstaRazvodnihCevi::HorizontalniRazvod, $cona);
        $this->assertEquals(21, $dolzina);

        $dolzina = $razvodTSV->dolzinaCevi(VrstaRazvodnihCevi::DvizniVod, $cona);
        $this->assertEquals(54, $dolzina);

        $dolzina = $razvodTSV->dolzinaCevi(VrstaRazvodnihCevi::PrikljucniVod, $cona);
        $this->assertEquals(18, $dolzina);
    }

    public function testHidravlicnaMocCrpalke(): void
    {
        $sistem = new \stdClass();

        $cona = new \stdClass();
        $cona->dolzina = 10;
        $cona->sirina = 8;
        $cona->steviloEtaz = 3;
        $cona->etaznaVisina = 3;
        $cona->notranjaTOgrevanje = 20;

        $okolje = new \stdClass();
        $okolje->projektnaZunanjaT = -13;

        $config = <<<EOT
        {
            "vrsta": "toplavoda",
            "crpalka": {},
            "ceviHorizontaliVodi": {
            },
            "ceviDvizniVodi": {
            },
            "ceviPrikljucniVodi": {
            }
        }
        EOT;

        $razvodTSV = new RazvodTSV($config);

        $hidravlicnaMoc = $razvodTSV->izracunHidravlicneMoci($cona, $okolje);

        $this->assertEquals(0.844, round($hidravlicnaMoc, 3));
    }

    public function testFaktorRabeEnergijeCrpalke(): void
    {
        $sistem = new \stdClass();

        $cona = new \stdClass();
        $cona->dolzina = 10;
        $cona->sirina = 8;
        $cona->steviloEtaz = 3;
        $cona->etaznaVisina = 3;
        $cona->notranjaTOgrevanje = 20;

        $okolje = new \stdClass();
        $okolje->projektnaZunanjaT = -13;

        $config = <<<EOT
        {
            "vrsta": "toplavoda",
            "crpalka": {},
            "ceviHorizontaliVodi": {
            },
            "ceviDvizniVodi": {
            },
            "ceviPrikljucniVodi": {
            }
        }
        EOT;

        $razvodTSV = new RazvodTSV($config);

        $faktor_fe = $razvodTSV->izracunFaktorjaRabeEnergijeCrpalke($cona, $okolje);

        $this->assertEquals(16.642, round($faktor_fe, 3));
    }

    public function testCasDelovanjaCrpalke(): void
    {
        $sistem = new \stdClass();

        $cona = new \stdClass();
        $cona->dolzina = 10;
        $cona->sirina = 8;
        $cona->steviloEtaz = 3;
        $cona->etaznaVisina = 3;
        $cona->notranjaTOgrevanje = 20;

        $config = <<<EOT
        {
            "vrsta": "toplavoda",
            "crpalka": {},
            "ceviHorizontaliVodi": {
            },
            "ceviDvizniVodi": {
            },
            "ceviPrikljucniVodi": {
            }
        }
        EOT;

        $razvodTSV = new RazvodTSV($config);

        $casH = $razvodTSV->izracunCasaDelovanjaCrpalke($cona);

        $this->assertEquals(13.484, round($casH, 3));
    }

    public function testToplotneIzgube(): void
    {
        $sistem = new \stdClass();

        $cona = new \stdClass();
        $cona->dolzina = 10;
        $cona->sirina = 8;
        $cona->steviloEtaz = 3;
        $cona->etaznaVisina = 3;
        $cona->notranjaTOgrevanje = 20;

        $config = <<<EOT
        {
            "vrsta": "toplavoda",
            "crpalka": {},
            "ceviHorizontaliVodi": {
            },
            "ceviDvizniVodi": {
            },
            "ceviPrikljucniVodi": {
            }
        }
        EOT;

        $razvodTSV = new RazvodTSV($config);

        $izgube = $razvodTSV->toplotneIzgube(null, null, $cona, null, ['namen' => 'tsv']);
        $roundedResult = array_map(fn($el) => round($el, 2), $izgube['tsv']);

        $expected = [457.26, 413.00, 457.26, 442.51, 457.26, 442.51, 457.26, 457.26, 442.51, 457.26, 442.51, 457.26];

        $this->assertEquals($expected, $roundedResult);
    }

    public function testTemperaturaOkoliceCeviGledeNaMesecnoPotreboPoOgrevanju(): void
    {
        $cona = (object)[
            'notranjaTOgrevanje' => 19,
            'energijaOgrevanje' => [0 => 150, 6 => 0, 7 => 1],
        ];
        $razvod = new RazvodTSV((object)[
            'vrsta' => 'toplavoda',
            'crpalka' => (object)['casDelovanja' => 6],
            'ceviHorizontaliVodi' => (object)['dolzina' => 10, 'Ucevi' => 1, 'delezVOgrevaniConi' => 0.5],
            'ceviDvizniVodi' => (object)['dolzina' => 3, 'Ucevi' => 1],
            'ceviPrikljucniVodi' => (object)['dolzina' => 2, 'Ucevi' => 1],
        ]);
        $izgube = $razvod->toplotneIzgube([], null, $cona, null, ['namen' => 'tsv']);

        // Vsi izbrani meseci imajo 31 dni. Pri U = 1 je temperatura vode brez cirkulacije 25 °C.
        $zunaj = 5 * 31 * (6 * (50 - 13) + 18 * (25 - 13)) / 1000;
        foreach ([0 => 19, 6 => 22, 7 => 19, 11 => 19] as $mesec => $temperatura) {
            $znotraj = 10 * 31 * (6 * (50 - $temperatura) + 18 * (25 - $temperatura)) / 1000;
            $this->assertEqualsWithDelta($znotraj, $razvod->vracljiveIzgube['tsv'][$mesec], 1e-8);
            $this->assertEqualsWithDelta($znotraj + $zunaj, $izgube['tsv'][$mesec], 1e-8);
        }
    }

    public function testPotrebnaElektricnaEnergija(): void
    {
        $sistem = new \stdClass();

        $cona = new \stdClass();
        $cona->dolzina = 10;
        $cona->sirina = 8;
        $cona->steviloEtaz = 3;
        $cona->etaznaVisina = 3;
        $cona->notranjaTOgrevanje = 20;

        $config = <<<EOT
        {
            "vrsta": "toplavoda",
            "crpalka": {},
            "ceviHorizontaliVodi": {
            },
            "ceviDvizniVodi": {
            },
            "ceviPrikljucniVodi": {
            }
        }
        EOT;

        $razvodTSV = new RazvodTSV($config);

        $izgube = $razvodTSV->potrebnaElektricnaEnergija(null, null, $cona, null, ['namen' => 'tsv']);
        $roundedResult = array_map(fn($el) => round($el, 2), $izgube['tsv']);

        $expected = [6.99, 6.31, 6.99, 6.76, 6.99, 6.76, 6.99, 6.99, 6.76, 6.99, 6.76, 6.99];

        $this->assertEquals($expected, $roundedResult);
    }

    public function testToplotneIzgubeZVnesenimCasomDelovanja(): void
    {
        $cona = new \stdClass();
        $cona->dolzina = 10;
        $cona->sirina = 8;
        $cona->steviloEtaz = 3;
        $cona->etaznaVisina = 3;
        $cona->notranjaTOgrevanje = 20;

        $config = <<<EOT
        {
            "vrsta": "toplavoda",
            "crpalka": {
                "casDelovanja": 6
            },
            "ceviHorizontaliVodi": {
            },
            "ceviDvizniVodi": {
            },
            "ceviPrikljucniVodi": {
            }
        }
        EOT;

        $razvodTSV = new RazvodTSV($config);

        $izgube = $razvodTSV->toplotneIzgube(null, null, $cona, null, ['namen' => 'tsv']);
        $roundedResult = array_map(fn($el) => round($el, 2), $izgube['tsv']);

        $expected = [339.49, 306.63, 339.49, 328.54, 339.49, 328.54, 339.49, 339.49, 328.54, 339.49, 328.54, 339.49];

        $this->assertEquals($expected, $roundedResult);

        // vnesena vrednost se ne sme prepisati z izračunom po enačbi (142)
        $this->assertEquals(6, $razvodTSV->crpalka->casDelovanja);
    }

    public function testPotrebnaElektricnaEnergijaZVnesenimCasomDelovanja(): void
    {
        $cona = new \stdClass();
        $cona->dolzina = 10;
        $cona->sirina = 8;
        $cona->steviloEtaz = 3;
        $cona->etaznaVisina = 3;
        $cona->notranjaTOgrevanje = 20;

        $config = <<<EOT
        {
            "vrsta": "toplavoda",
            "crpalka": {
                "casDelovanja": 6
            },
            "ceviHorizontaliVodi": {
            },
            "ceviDvizniVodi": {
            },
            "ceviPrikljucniVodi": {
            }
        }
        EOT;

        $razvodTSV = new RazvodTSV($config);

        $elektrika = $razvodTSV->potrebnaElektricnaEnergija(null, null, $cona, null, ['namen' => 'tsv']);
        $roundedResult = array_map(fn($el) => round($el, 2), $elektrika['tsv']);

        $expected = [3.11, 2.81, 3.11, 3.01, 3.11, 3.01, 3.11, 3.11, 3.01, 3.11, 3.01, 3.11];

        $this->assertEquals($expected, $roundedResult);
    }

    public function testToplotneIzgubePonovniKlicVrneEnakRezultat(): void
    {
        $cona = new \stdClass();
        $cona->dolzina = 10;
        $cona->sirina = 8;
        $cona->steviloEtaz = 3;
        $cona->etaznaVisina = 3;
        $cona->notranjaTOgrevanje = 20;

        $config = <<<EOT
        {
            "vrsta": "toplavoda",
            "crpalka": {},
            "ceviHorizontaliVodi": {
            },
            "ceviDvizniVodi": {
            },
            "ceviPrikljucniVodi": {
            }
        }
        EOT;

        $razvodTSV = new RazvodTSV($config);

        $prvi = $razvodTSV->toplotneIzgube(null, null, $cona, null, ['namen' => 'tsv']);
        $prviRounded = array_map(fn($el) => round($el, 2), $prvi['tsv']);

        // izračunan čas delovanja se shrani v črpalko; ponoven klic ga mora uporabiti,
        // ne pa pasti na privzetih 2 h kroženja vode
        $drugi = $razvodTSV->toplotneIzgube(null, null, $cona, null, ['namen' => 'tsv']);
        $drugiRounded = array_map(fn($el) => round($el, 2), $drugi['tsv']);

        $expected = [457.26, 413.00, 457.26, 442.51, 457.26, 442.51, 457.26, 457.26, 442.51, 457.26, 442.51, 457.26];

        $this->assertEquals($expected, $prviRounded);
        $this->assertEquals($expected, $drugiRounded);
    }

    public function testPotrebnaElektricnaEnergijaJeLinearnaZVnesenoMocjoCrpalke(): void
    {
        $cona = new \stdClass();
        $cona->dolzina = 10;
        $cona->sirina = 8;
        $cona->steviloEtaz = 3;
        $cona->etaznaVisina = 3;
        $cona->notranjaTOgrevanje = 20;

        $letnaEnergija = function (int $moc) use ($cona): float {
            $config = '{"vrsta": "toplavoda", "crpalka": {"moc": ' . $moc . ', "casDelovanja": 2},
                "ceviHorizontaliVodi": {}, "ceviDvizniVodi": {}, "ceviPrikljucniVodi": {}}';
            $razvodTSV = new RazvodTSV($config);
            $energija = $razvodTSV->potrebnaElektricnaEnergija(null, null, $cona, null, ['namen' => 'tsv']);

            return array_sum($energija['tsv']);
        };

        // E = P_pump / 1000 * dnevi * ure * 1,19 (brez regulacije); sorazmerna z močjo, ne s kvadratom moči
        $this->assertEqualsWithDelta(20 / 1000 * 365 * 2 * 1.19, $letnaEnergija(20), 0.01);
        $this->assertEqualsWithDelta(2 * $letnaEnergija(20), $letnaEnergija(40), 0.01);
    }

    public function testToplotneIzgubeZVnesenimiDolzinamiCeviUporabiDejanskoPovprecnoU(): void
    {
        $cona = new \stdClass();
        $cona->dolzina = 12;
        $cona->sirina = 8;
        $cona->steviloEtaz = 2;
        $cona->etaznaVisina = 2.98;
        $cona->notranjaTOgrevanje = 20;

        $config = <<<EOT
        {
            "vrsta": "toplavoda",
            "crpalka": {"moc": 10, "casDelovanja": 1},
            "ceviHorizontaliVodi": {"izolacija": "izolirane", "Ucevi": 0.23, "dolzina": 39.5},
            "ceviDvizniVodi": {"izolacija": "izolirane", "Ucevi": 0.23, "dolzina": 6.8},
            "ceviPrikljucniVodi": {"izolacija": "izolirane", "Ucevi": 0.23, "dolzina": 9}
        }
        EOT;

        $razvodTSV = new RazvodTSV($config);
        $izgube = $razvodTSV->toplotneIzgube(null, null, $cona, null, ['namen' => 'tsv']);

        // vse cevi so v ogrevani coni, povprečni U je enak vneseni vrednosti (ne glede na privzete dolžine)
        $vsotaUL = 0.23 * (39.5 + 6.8 + 9);
        $tBrezCirkulacije = 25 * pow(0.23, -0.2);
        $pricakovano = $vsotaUL * 365 * (1 * (50 - 20) + 23 * ($tBrezCirkulacije - 20)) / 1000;

        $this->assertEqualsWithDelta($pricakovano, array_sum($izgube['tsv']), 0.01);
    }

    public function testVracljiveIzgubeCrpalkeVOgrevaniConiInIzvenNje(): void
    {
        $cona = new \stdClass();
        $cona->dolzina = 10;
        $cona->sirina = 8;
        $cona->steviloEtaz = 3;
        $cona->etaznaVisina = 3;
        $cona->notranjaTOgrevanje = 20;

        $konfiguracija = fn(string $crpalka) => <<<EOT
        {
            "vrsta": "toplavoda",
            "crpalka": $crpalka,
            "ceviHorizontaliVodi": {},
            "ceviDvizniVodi": {},
            "ceviPrikljucniVodi": {}
        }
        EOT;

        // privzeto je črpalka v ogrevani coni: 25 % pomožne energije se vrne v cono
        $razvod = new RazvodTSV($konfiguracija('{}'));
        $energija = $razvod->potrebnaElektricnaEnergija(null, null, $cona, null, ['namen' => 'tsv']);
        $this->assertGreaterThan(0, array_sum($energija['tsv']));
        $this->assertEqualsWithDelta(0.25 * array_sum($energija['tsv']), array_sum($razvod->vracljiveIzgubeAux['tsv']), 1e-9);
        $this->assertEqualsWithDelta(0.25 * array_sum($energija['tsv']), array_sum($razvod->vracljiveIzgubeTSV['tsv']), 1e-9);

        // črpalka izven ogrevane cone: v cono se ne vrne nič, vrne se le v sistem TSV
        $razvod = new RazvodTSV($konfiguracija('{"vOgrevaniConi": false}'));
        $energija = $razvod->potrebnaElektricnaEnergija(null, null, $cona, null, ['namen' => 'tsv']);
        $this->assertSame(0.0, (float)array_sum($razvod->vracljiveIzgubeAux['tsv']));
        $this->assertEqualsWithDelta(0.25 * array_sum($energija['tsv']), array_sum($razvod->vracljiveIzgubeTSV['tsv']), 1e-9);
    }
}

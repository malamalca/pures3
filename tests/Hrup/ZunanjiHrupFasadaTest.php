<?php
declare(strict_types=1);

namespace App\Test\Hrup;

use App\Calc\Hrup\Elementi\Konstrukcija;
use App\Calc\Hrup\ZunanjiHrup\Fasada;
use App\Calc\Hrup\ZunanjiHrup\Prostor;
use App\Lib\Calc;
use PHPUnit\Framework\TestCase;

class ZunanjiHrupFasadaTest extends TestCase
{
    public function testPrimerStandard12354_3(): void
    {
        $konstrukcijeLib = json_decode(<<<EOT
        [
            {
                "id": "dvojnastena",
                "naziv": "Dvojna opeka (120-50-100) mm",
                "povrsinskaMasa": 400,
                "Rw": 57,
                "R": {"500":57},
                "C": -2,
                "Ctr": -6
            }
        ]
        EOT);
        $oknaVrataLib = json_decode(<<<EOT
        [
            {
                "id": "okno_6-12-6",
                "naziv": "Okna (les) s stekli (6-12-4) mm",
                "vrsta": "okno",
                "Rw": 33,
                "R": {"500":33},
                "C": -1,
                "Ctr": -4,
                "dR": 0
            },
            {
                "id": "okno_6",
                "naziv": "Okno 6 mm",
                "vrsta": "okno",
                "Rw": 32,
                "R": {"500":32},
                "C": -1,
                "Ctr": -2,
                "dR": 0
            }
        ]
        EOT);
        $maliElementiLib = json_decode(<<<EOT
        [
            {
                "id": "prezracevalnaOdprtina1m",
                "naziv": "Vstopna odprtina za zrak; 6 dm³/s, 1 m",
                "Rw": 37,
                "R": {"500":37},
                "C": -1,
                "Ctr": -3
            }
        ]
        EOT);

        $fasada = json_decode(<<<EOT
        {
            "vplivPrometa": true,
            "deltaL_fasada": 0,
            "konstrukcije": [
                {
                    "idKonstrukcije": "dvojnastena",
                    "povrsina": 6
                }
            ],
            "oknaVrata": [
                {
                    "idOknaVrata": "okno_6-12-6",
                    "povrsina": 4.5
                },
                {
                    "idOknaVrata": "okno_6",
                    "povrsina": 0.5
                }
            ],
            "maliElementi": [
                {
                    "idMaliElement": "prezracevalnaOdprtina1m",
                    "dolzina": 3,
                    "povrsina": 0.3
                }
            ]
        }
        EOT);

        $elementiLib = new \stdClass();
        $elementiLib->konstrukcije = $konstrukcijeLib;
        $elementiLib->oknaVrata = $oknaVrataLib;
        $elementiLib->maliElementi = $maliElementiLib;
        $hrup = new Fasada($elementiLib, $fasada);

        $this->assertEquals(28.0, round($hrup->Rw, 0));
    }

    /**
     * Sestavi fasado z enim tipom stene in enim tipom okna.
     *
     * @param array $konstrukcija ["povrsina" => float, "stevilo" => int]
     * @param array $okno ["povrsina" => float, "stevilo" => int]
     * @return \App\Calc\Hrup\ZunanjiHrup\Fasada
     */
    private function fasada(array $konstrukcija, array $okno): Fasada
    {
        $elementiLib = new \stdClass();
        $elementiLib->konstrukcije = json_decode(
            '[{"id":"stena","naziv":"Stena","povrsinskaMasa":400,"Rw":57,"R":{"500":57},"C":-2,"Ctr":-6}]'
        );
        $elementiLib->oknaVrata = json_decode(
            '[{"id":"okno","naziv":"Okno","vrsta":"okno","Rw":33,"R":{"500":33},"C":-1,"Ctr":-4,"dR":0}]'
        );
        $elementiLib->maliElementi = [];

        $config = new \stdClass();
        $config->vplivPrometa = true;
        $config->deltaL_fasada = 0;
        $config->oblikaFasade = 'ravna';
        $config->konstrukcije = [(object)(['idKonstrukcije' => 'stena'] + $konstrukcija)];
        $config->oknaVrata = [(object)(['idOknaVrata' => 'okno'] + $okno)];

        return new Fasada($elementiLib, $config);
    }

    /**
     * Več enakih elementov, zapisanih s "stevilo", mora dati enak rezultat kot
     * en element s skupno površino. Prispevek elementa k tau je
     * (S * n / Sf) * 10^(-R/10) -- "stevilo" nastopa samo enkrat.
     *
     * @return void
     */
    public function testSteviloNiUpostevanoDvakrat(): void
    {
        $skupno = $this->fasada(
            ['povrsina' => 6.0, 'stevilo' => 1],
            ['povrsina' => 5.0, 'stevilo' => 1]
        );
        $razdeljeno = $this->fasada(
            ['povrsina' => 3.0, 'stevilo' => 2],
            ['povrsina' => 2.5, 'stevilo' => 2]
        );

        $this->assertEquals(11.0, $skupno->povrsina);
        $this->assertEquals(11.0, $razdeljeno->povrsina);
        $this->assertEqualsWithDelta($skupno->Rw, $razdeljeno->Rw, 0.0001);
    }

    /**
     * Kontrolna vrednost, izračunana ročno po SIST EN 12354-3:
     *
     *     tau = Sum( S_i * n_i / Sf * 10^(-(R_i + Ctr_i)/10) )
     *
     * Stena: Rw 57, deklariran Ctr -6 iz knjižnice (ZunanjaKonstrukcija pri
     * deklariranem Rw prevzame Ctr iz knjižnice), torej R_c = 51 dB.
     * Okno: Rw 33, Ctr -4 (dR = 0, zato korekcija vgradnje ni uporabljena),
     * torej R_c = 29 dB.
     *
     * @return void
     */
    public function testPrispevekElementovPoPovrsini(): void
    {
        $fasada = $this->fasada(
            ['povrsina' => 3.0, 'stevilo' => 2],
            ['povrsina' => 5.0, 'stevilo' => 1]
        );

        $tau = 6 / 11 * pow(10, -51 / 10) + 5 / 11 * pow(10, -29 / 10);
        $this->assertEqualsWithDelta(-10 * log10($tau), $fasada->Rw, 0.0001);
    }

    /**
     * Stena s spektrom 50 Hz do 5000 Hz (zahteven izračun iz materiala) in okno z [500 => Rw]:
     * poenostavljen model upošteva okno in steno po enoštevilčnih vrednostih. Rezultat je enak kot
     * pri steni, podani samo s temi 16 tercami.
     *
     * @return void
     */
    public function testStenaSSirsimSpektrom(): void
    {
        $stena = [
            'id' => 'stena', 'naziv' => 'Stena', 'zahtevnost' => 'zahtevna', 'povrsinskaMasa' => 460,
            'lastnosti' => ['gostota' => 2300, 'debelina' => 0.2, 'hitrostLongitudinalnihValov' => 3500,
                'faktorNotranjegaDusenja' => 0.006],
        ];
        $siroka = $this->fasadaZSteno($stena);
        $Rstene = $this->izracunanaKonstrukcija($stena)->R;
        $this->assertCount(21, $Rstene);

        $terce = ['id' => 'stena', 'naziv' => 'Stena', 'povrsinskaMasa' => 460,
            'R' => Calc::terceVrednotenja($Rstene)];
        $ozka = $this->fasadaZSteno($terce);

        $zid = $siroka->konstrukcije[0];
        $tau = 6 / 8 * pow(10, -($zid->Rw + $zid->Ctr) / 10) + 2 / 8 * pow(10, -(33 - 4) / 10);
        $this->assertEqualsWithDelta(-10 * log10($tau), $siroka->Rw, 1e-9);
        $this->assertSame([500], array_keys($siroka->R));
        $this->assertEquals($ozka->R, $siroka->R);
        $this->assertEquals($ozka->Rw, $siroka->Rw);
        $this->assertGreaterThan(0, $siroka->Rw);
    }

    /**
     * Podroben model (SIST EN 12354-3, 4.2): tau se sešteva po tercah brez prilagoditvenih faktorjev,
     * Rw, C in Ctr fasade so iz spektra.
     *
     * @return void
     */
    public function testPodrobenModelFasade(): void
    {
        $stena = array_combine(Calc::FREKVENCE_TERCE, [40, 41, 42, 44, 46, 48, 50, 52, 54, 56, 58, 60, 62, 64, 65, 66]);
        $okno = array_combine(Calc::FREKVENCE_TERCE, [25, 25, 22, 14, 15, 23, 27, 33, 39, 43, 45, 47, 48, 45, 45, 40]);
        $fasada = $this->fasadaPodrobna($stena, $okno);

        $this->assertSame('podroben', $fasada->model);
        $this->assertSame(Calc::FREKVENCE_TERCE, array_keys($fasada->R));
        foreach (Calc::FREKVENCE_TERCE as $fq) {
            $tau = 6 / 8 * pow(10, -$stena[$fq] / 10) + 2 / 8 * pow(10, -$okno[$fq] / 10);
            $this->assertEqualsWithDelta(-10 * log10($tau), $fasada->R[$fq], 1e-9);
        }
        $this->assertEquals(Calc::Rw($fasada->R), $fasada->Rw);
        $this->assertEquals(Calc::C($fasada->R), $fasada->C);
        $this->assertEquals(Calc::Ctr($fasada->R), $fasada->Ctr);
    }

    /**
     * Podroben model brez spektra elementa ne ugiba: izračun se ustavi z napako.
     *
     * @return void
     */
    public function testPodrobenModelBrezSpektra(): void
    {
        $okno = array_combine(Calc::FREKVENCE_TERCE, array_fill(0, 16, 30));

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('nima izolirnosti po tercah');
        $this->fasadaPodrobna([500 => 57], $okno);
    }

    /**
     * Podroben model prostora: R'(f) = R_fasade(f) - 10 log(Sf/Af); Rw prostora = Rw(spekter) + Ctr
     * (vpliv prometa).
     *
     * @return void
     */
    public function testPodrobenModelProstora(): void
    {
        $stena = array_combine(Calc::FREKVENCE_TERCE, [40, 41, 42, 44, 46, 48, 50, 52, 54, 56, 58, 60, 62, 64, 65, 66]);
        $okno = array_combine(Calc::FREKVENCE_TERCE, [25, 25, 22, 14, 15, 23, 27, 33, 39, 43, 45, 47, 48, 45, 45, 40]);

        $prostor = new Prostor($this->elementiPodrobno($stena, $okno), (object)[
            'id' => 'P.1', 'naziv' => 'Soba', 'prostornina' => 37.2, 'odmevniCas' => 0.5,
            'Lzunaj' => 60, 'Lmax' => 35, 'model' => 'podroben',
            'fasade' => [$this->fasadaConfig()],
        ]);
        $prostor->analiza();

        $fasada = $prostor->fasade[0];
        $Af = 0.163 * 37.2 / 0.5;
        foreach (Calc::FREKVENCE_TERCE as $fq) {
            $this->assertEqualsWithDelta($fasada->R[$fq] - 10 * log10(8 / $Af), $prostor->R[$fq], 1e-9);
        }
        $this->assertEquals(Calc::Rw($prostor->R), $prostor->RwSpekter);
        $this->assertSame('Ctr', $prostor->prilagoditveniFaktor);
        $this->assertEqualsWithDelta($prostor->RwSpekter + $prostor->Ctr, $prostor->Rw, 1e-9);
    }

    /**
     * Fasada (podroben model) s steno 6 m² in oknom 2 m², vpliv prometa
     *
     * @param array $stena R stene
     * @param array $okno R okna
     * @return \App\Calc\Hrup\ZunanjiHrup\Fasada
     */
    private function fasadaPodrobna(array $stena, array $okno): Fasada
    {
        return new Fasada($this->elementiPodrobno($stena, $okno), $this->fasadaConfig(), ['model' => 'podroben']);
    }

    /**
     * Knjižnica elementov s podanima spektroma stene in okna
     *
     * @param array $stena R stene
     * @param array $okno R okna
     * @return \stdClass
     */
    private function elementiPodrobno(array $stena, array $okno): \stdClass
    {
        $elementiLib = new \stdClass();
        $elementiLib->konstrukcije = [json_decode((string)json_encode([
            'id' => 'stena', 'naziv' => 'Stena', 'povrsinskaMasa' => 400, 'Rw' => Calc::Rw($stena), 'R' => $stena,
        ]))];
        $elementiLib->oknaVrata = [json_decode((string)json_encode([
            'id' => 'okno', 'naziv' => 'Okno', 'vrsta' => 'okno', 'Rw' => Calc::Rw($okno), 'R' => array_values($okno),
            'C' => -1, 'Ctr' => -4, 'dR' => 0,
        ]))];
        $elementiLib->maliElementi = [];

        return $elementiLib;
    }

    /**
     * Konfiguracija fasade: stena 6 m², okno 2 m², ravna, vpliv prometa, dL_fs = 0
     *
     * @return \stdClass
     */
    private function fasadaConfig(): \stdClass
    {
        return (object)[
            'vplivPrometa' => true,
            'deltaL_fasada' => 0,
            'oblikaFasade' => 'ravna',
            'konstrukcije' => [(object)['idKonstrukcije' => 'stena', 'povrsina' => 6.0, 'stevilo' => 1]],
            'oknaVrata' => [(object)['idOknaVrata' => 'okno', 'povrsina' => 2.0, 'stevilo' => 1]],
        ];
    }

    /**
     * Izračunana konstrukcija, kot jo jedro izvozi v knjižnico konstrukcij za zunanji hrup
     *
     * @param array $config Vhod konstrukcije
     * @return \App\Calc\Hrup\Elementi\Konstrukcija
     */
    private function izracunanaKonstrukcija(array $config): Konstrukcija
    {
        $konstrukcija = new Konstrukcija(json_decode((string)json_encode($config)));
        $konstrukcija->analiza();

        return $konstrukcija;
    }

    /**
     * Fasada z eno steno (izračunana konstrukcija v knjižnici) in enim oknom z [500 => 33].
     *
     * @param array $stena Vhod konstrukcije stene
     * @return \App\Calc\Hrup\ZunanjiHrup\Fasada
     */
    private function fasadaZSteno(array $stena): Fasada
    {
        $elementiLib = new \stdClass();
        $elementiLib->konstrukcije = [
            json_decode((string)json_encode($this->izracunanaKonstrukcija($stena)->export())),
        ];
        $elementiLib->oknaVrata = json_decode(
            '[{"id":"okno","naziv":"Okno","vrsta":"okno","Rw":33,"R":{"500":33},"C":-1,"Ctr":-4,"dR":0}]'
        );
        $elementiLib->maliElementi = [];

        $config = new \stdClass();
        $config->vplivPrometa = true;
        $config->deltaL_fasada = 0;
        $config->oblikaFasade = 'ravna';
        $config->konstrukcije = [(object)['idKonstrukcije' => 'stena', 'povrsina' => 6.0, 'stevilo' => 1]];
        $config->oknaVrata = [(object)['idOknaVrata' => 'okno', 'povrsina' => 2.0, 'stevilo' => 1]];

        return new Fasada($elementiLib, $config);
    }
}

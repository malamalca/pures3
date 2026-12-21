<?php
declare(strict_types=1);

namespace App\Test\Hrup\Elementi;

use App\Calc\Hrup\Elementi\Konstrukcija;
use App\Calc\Hrup\ZunanjiHrup\ZunanjaKonstrukcija;
use App\Lib\Calc;
use PHPUnit\Framework\TestCase;

class KonstrukcijaTest extends TestCase
{
    public function testPrimerStandard12354_1(): void
    {
        $konstrukcijaConfig = json_decode(<<<EOT
        {
            "id": "T.1",
            "naziv": "Testni primer",
            "povrsinskaMasa": 598,
            "lastnosti": {
                "gostota": 2300,
                "debelina": 0.26,
                "hitrostLongitudinalnihValov": 3500,
                "faktorNotranjegaDusenja": 0.006
            }
        }
        EOT);

        $konstrukcija = new Konstrukcija($konstrukcijaConfig);
        $konstrukcija->analiza();

        $this->assertEquals(62, $konstrukcija->Rw);
        // enostaven izračun nima spektra
        $this->assertSame([500], array_keys($konstrukcija->R));
        $this->assertSame([], $konstrukcija->Roktave);
    }

    /**
     * Zahteven izračun iz materiala: terce 50 Hz do 5000 Hz, oktave 63 Hz do 4000 Hz,
     * vrednotenje Rw ostane na tercah 100 Hz do 3150 Hz.
     */
    public function testZahtevnaSpekter63do4000(): void
    {
        $konstrukcija = new Konstrukcija($this->betonZahtevna());
        $konstrukcija->analiza();

        $this->assertSame(Calc::FREKVENCE_TERCE_RAZSIRJENE, array_keys($konstrukcija->R));
        $this->assertSame([63, 125, 250, 500, 1000, 2000, 4000], array_keys($konstrukcija->Roktave));
        foreach ($konstrukcija->R as $R) {
            $this->assertIsFloat($R);
            $this->assertFalse(is_nan($R));
        }

        // terce 100 Hz do 3150 Hz so enake kot pri izračunu brez razširitve
        $samoTerce = $konstrukcija->tipKonstrukcije->R(598, $this->betonZahtevna()->lastnosti);
        foreach (Calc::FREKVENCE_TERCE as $fq) {
            $this->assertEqualsWithDelta($samoTerce[$fq], $konstrukcija->R[$fq], 1e-9);
        }
        $this->assertEquals(Calc::Rw($samoTerce), $konstrukcija->Rw);

        // oktava je energijsko povprečje treh terc
        $tau = 0;
        foreach ([400, 500, 630] as $fq) {
            $tau += pow(10, -$konstrukcija->R[$fq] / 10);
        }
        $this->assertEqualsWithDelta(-10 * log10($tau / 3), $konstrukcija->Roktave[500], 0.05);
    }

    /**
     * Obloga z izmerjenim spektrom dR: dRw po EN ISO 717-1 in spekter konstrukcije z oblogo.
     */
    public function testOblogaSpekter(): void
    {
        $config = $this->betonZahtevna();
        $dR = [];
        foreach (Calc::FREKVENCE_TERCE_RAZSIRJENE as $i => $fq) {
            $dR[(string)$fq] = $i < 4 ? -2.0 : 10.0;
        }
        $config->dodatniSloji = [(object)[
            'id' => 'D1',
            'vrsta' => 'elasticen',
            'naziv' => 'Obloga',
            'povrsinskaMasa' => 10,
            'dR' => (object)$dR,
        ]];

        $konstrukcija = new Konstrukcija($config);
        $konstrukcija->analiza();

        $Rz = [];
        foreach (Calc::FREKVENCE_TERCE as $fq) {
            $Rz[$fq] = $konstrukcija->R[$fq] + $dR[(string)$fq];
        }
        $pricakovano = Calc::Rw($Rz) - $konstrukcija->Rw;

        $this->assertEquals($pricakovano, $konstrukcija->dR);
        $this->assertEquals($pricakovano, $konstrukcija->dodatniSloji[0]->dR);
        $this->assertSame([], $konstrukcija->opozorila);
        $this->assertEqualsWithDelta($konstrukcija->R[50] - 2, $konstrukcija->RSkupaj[50], 1e-9);
        $this->assertEqualsWithDelta($konstrukcija->R[5000] + 10, $konstrukcija->RSkupaj[5000], 1e-9);
        $this->assertEqualsWithDelta($konstrukcija->Roktave[1000] + 10, $konstrukcija->RoktaveSkupaj[1000], 0.05);
    }

    /**
     * Dve oblogi s spektrom: dR se po tercah sešteje; obloga z manjkajočo terco 100 Hz do 3150 Hz
     * se ne upošteva in prekine spekter z oblogami.
     */
    public function testVecOblogInManjkajocaTerca(): void
    {
        $config = $this->betonZahtevna();
        $dR1 = [];
        $dR2 = [];
        foreach (Calc::FREKVENCE_TERCE_RAZSIRJENE as $fq) {
            $dR1[(string)$fq] = 5.0;
            $dR2[(string)$fq] = 3.0;
        }
        $config->dodatniSloji = [
            (object)['id' => 'D1', 'vrsta' => 'elasticen', 'naziv' => 'O1', 'povrsinskaMasa' => 10, 'dR' => (object)$dR1],
            (object)['id' => 'D2', 'vrsta' => 'nepritrjen', 'naziv' => 'O2', 'povrsinskaMasa' => 10, 'dR' => (object)$dR2],
        ];
        $konstrukcija = new Konstrukcija($config);
        $konstrukcija->analiza();

        $this->assertSame([], $konstrukcija->opozorila);
        $this->assertEqualsWithDelta($konstrukcija->R[63] + 8, $konstrukcija->RSkupaj[63], 1e-9);
        $this->assertEqualsWithDelta($konstrukcija->Roktave[4000] + 8, $konstrukcija->RoktaveSkupaj[4000], 0.05);

        // obloga brez terce 500 Hz
        $config = $this->betonZahtevna();
        unset($dR2['500']);
        $config->dodatniSloji = [
            (object)['id' => 'D2', 'vrsta' => 'nepritrjen', 'naziv' => 'O2', 'povrsinskaMasa' => 10, 'dR' => (object)$dR2],
        ];
        $konstrukcija = new Konstrukcija($config);
        $konstrukcija->analiza();

        $this->assertEquals(0, $konstrukcija->dR);
        $this->assertSame([], $konstrukcija->RSkupaj);
        $this->assertNotEmpty($konstrukcija->opozorila);
    }

    /**
     * Obloga brez spektra pri zahtevnem izračunu: enoštevilčni dR ostane, spekter z oblogo ni izračunan.
     */
    public function testOblogaBrezSpektra(): void
    {
        $config = $this->betonZahtevna();
        $config->dodatniSloji = [(object)[
            'id' => 'D1',
            'vrsta' => 'elasticen',
            'naziv' => 'Obloga',
            'povrsinskaMasa' => 10,
            'dinamicnaTogost' => 10,
        ]];

        $konstrukcija = new Konstrukcija($config);
        $konstrukcija->analiza();

        $this->assertIsNumeric($konstrukcija->dR);
        $this->assertSame([], $konstrukcija->RSkupaj);
        $this->assertCount(1, $konstrukcija->opozorila);
    }

    /**
     * Spekter obloge pri enostavnem izračunu: ni spektra osnovne konstrukcije, izboljšanje se ne upošteva.
     */
    public function testOblogaSpekterEnostavna(): void
    {
        $dR = [];
        foreach (Calc::FREKVENCE_TERCE as $fq) {
            $dR[(string)$fq] = 10.0;
        }
        $config = (object)[
            'id' => 'T.3',
            'naziv' => 'Enostavna',
            'povrsinskaMasa' => 400,
            'dodatniSloji' => [(object)[
                'id' => 'D1',
                'vrsta' => 'nepritrjen',
                'naziv' => 'Obloga',
                'povrsinskaMasa' => 10,
                'dR' => (object)$dR,
            ]],
        ];

        $konstrukcija = new Konstrukcija($config);
        $konstrukcija->analiza();

        $this->assertEquals(0, $konstrukcija->dR);
        $this->assertCount(1, $konstrukcija->opozorila);
    }

    /**
     * Ln,w,eq zahtevne konstrukcije po SIST EN 12354-2, enačba B.5 (primer iz standarda: m' = 322 kg/m2 → 76 dB);
     * prej je bil 0.
     */
    public function testLnwZahtevna(): void
    {
        $config = $this->betonZahtevna();
        $config->povrsinskaMasa = 322;
        $konstrukcija = new Konstrukcija($config);
        $konstrukcija->analiza();

        $this->assertEqualsWithDelta(76.2, $konstrukcija->Lnw, 0.05);
    }

    /**
     * R podan z 21 tercami (50 Hz do 5000 Hz): R je cel spekter, Rw iz terc 100 Hz do 3150 Hz.
     */
    public function testRPodanZ21Tercami(): void
    {
        $izracunana = new Konstrukcija($this->betonZahtevna());
        $izracunana->analiza();

        $konstrukcija = new Konstrukcija((object)[
            'id' => 'T.4',
            'naziv' => 'Podan spekter',
            'povrsinskaMasa' => 598,
            'R' => array_values($izracunana->R),
        ]);
        $konstrukcija->analiza();

        $this->assertSame(Calc::FREKVENCE_TERCE_RAZSIRJENE, array_keys($konstrukcija->R));
        $this->assertEquals($izracunana->Rw, $konstrukcija->Rw);
        $this->assertEquals($izracunana->Roktave, $konstrukcija->Roktave);
    }

    /**
     * Zunanja konstrukcija prevzame spekter z oblogo (RSkupaj), ne R + dRw.
     */
    public function testZunanjaKonstrukcijaSpekterZOblogo(): void
    {
        $config = $this->betonZahtevna();
        $dR = [];
        foreach (Calc::FREKVENCE_TERCE_RAZSIRJENE as $i => $fq) {
            $dR[(string)$fq] = $i < 8 ? 0.0 : 12.0;
        }
        $config->dodatniSloji = [(object)[
            'id' => 'D1', 'vrsta' => 'elasticen', 'naziv' => 'Obloga', 'povrsinskaMasa' => 10, 'dR' => (object)$dR,
        ]];
        $konstrukcija = new Konstrukcija($config);
        $konstrukcija->analiza();

        $zunanja = new ZunanjaKonstrukcija($konstrukcija, (object)['idKonstrukcije' => 'T.2', 'povrsina' => 10]);

        $this->assertEquals($konstrukcija->RSkupaj, $zunanja->R);
        $this->assertEquals(Calc::Rw($konstrukcija->RSkupaj), $zunanja->Rw);
    }

    /**
     * 260 mm beton, zahteven izračun iz materiala
     *
     * @return \stdClass
     */
    private function betonZahtevna(): \stdClass
    {
        return json_decode(<<<EOT
        {
            "id": "T.2",
            "naziv": "Beton 260 mm",
            "zahtevnost": "zahtevna",
            "povrsinskaMasa": 598,
            "lastnosti": {
                "gostota": 2300,
                "debelina": 0.26,
                "hitrostLongitudinalnihValov": 3500,
                "faktorNotranjegaDusenja": 0.006
            }
        }
        EOT);
    }

    public function testPonovnaAnalizaInIzvoz(): void
    {
        $vhod = json_decode((string)file_get_contents(PROJECTS . 'Hrup/TestniProjekt/podatki/elementi/konstrukcije.json'));
        $vhod[1]->dodatniSloji = [(object)['vrsta' => 'pritrjen', 'povrsinskaMasa' => 20, 'naziv' => 'Plošča']];
        foreach ([$vhod[1], $vhod[7], $vhod[0]] as $config) {
            $k = new Konstrukcija($config);
            $k->analiza();
            $prvi = $k->export();
            $this->assertEquals($prvi, $k->export());
            $k->analiza();
            $this->assertEquals($prvi, $k->export());
        }
    }

    public function testDeklariranePrilagoditve(): void
    {
        $vhod = (object)['id' => 'Z', 'povrsinskaMasa' => 500, 'Rw' => 55];
        foreach ([[null, null, -2, -7], [0, 0, 0, 0], [-3, -5, -3, -5]] as [$c, $ctr, $prvi, $drugi]) {
            $vhod->C = $c;
            $vhod->Ctr = $ctr;
            $k = new Konstrukcija($vhod);
            $k->analiza();
            $z = new ZunanjaKonstrukcija($k);
            $this->assertEquals([$prvi, $drugi], [$k->C, $k->Ctr]);
            $this->assertEquals([$prvi, $drugi], [$z->C, $z->Ctr]);
        }
    }

    public function testRazsirjeniSpekterOkna(): void
    {
        $r = array_combine(Calc::FREKVENCE_TERCE_RAZSIRJENE, range(20, 40));
        $vhod = (object)['id' => 'O', 'vrsta' => 'okno', 'R' => (object)$r];
        $okno = new \App\Calc\Hrup\Elementi\OknaVrata($vhod);
        $this->assertSame(Calc::FREKVENCE_TERCE, array_keys($okno->R));
        $vhod->R = Calc::terceVrednotenja($r);
        $osnovno = new \App\Calc\Hrup\Elementi\OknaVrata($vhod);
        $this->assertSame($osnovno->R, $okno->R);
        unset($r[500]);
        $vhod->R = (object)$r;
        $this->expectException(\InvalidArgumentException::class);
        new \App\Calc\Hrup\Elementi\OknaVrata($vhod);
    }
}

<?php
declare(strict_types=1);

namespace App\Test\Pures;

use App\Calc\GF\Stavbe\MerilaStavbe;
use App\Core\App;
use App\Core\View;
use PHPUnit\Framework\TestCase;

/** Vsak ukaz dobi lastni proces, brez dostopa do starih rezultatov vzorčnega projekta. */
final class PonovniIzracunTest extends TestCase
{
    private string $mapa;
    private const PV = '{"id":"PV1","idCone":"Cona1","vrsta":"monokristalne","nazivnaMoc":30,
        "orientacija":"J","naklon":30,"vgrajenHranilnik":true}';

    protected function setUp(): void
    {
        $this->mapa = sys_get_temp_dir() . DS . 'pures-' . bin2hex(random_bytes(8));
        mkdir($this->mapa);
    }

    protected function tearDown(): void
    {
        $datoteke = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->mapa, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($datoteke as $file) {
            if ($file->isDir()) {
                rmdir($file->getPathname());
            } else {
                unlink($file->getPathname());
            }
        }
        rmdir($this->mapa);
    }

    private function pripravi(bool $zahtevna = false): void
    {
        $vir = PROJECTS . 'Pures/TestniProjekt/podatki';
        foreach (['', '/TSS', '/konstrukcije'] as $pot) {
            $cilj = $this->mapa . '/podatki' . $pot;
            mkdir($cilj);
            foreach (glob($vir . $pot . '/*.json') as $file) {
                copy($file, $cilj . '/' . basename($file));
            }
        }

        if ($zahtevna) {
            $podatki = $this->preberi('podatki/splosniPodatki');
            $podatki->stavba->vrsta = 'zahtevna';
            $podatki->stavba->klasifikacija = '12100';
            $this->vhod('splosniPodatki', $podatki);

            [$tsv, $tc] = $this->preberi('podatki/TSS/_ogrevanje+TSV');
            $tc->tsv = $tsv->tsv;
            $tc->hranilniki = $tsv->hranilniki;
            $tc->razvodi = array_merge($tc->razvodi, $tsv->razvodi);
            $this->vhod('TSS/ogrevanje', [$tc]);
        }
    }

    private function preberi(string $ime): mixed
    {
        return json_decode(file_get_contents($this->mapa . '/' . $ime . '.json'), false, 512, JSON_THROW_ON_ERROR);
    }

    private function vhod(string $ime, mixed $podatki): void
    {
        file_put_contents(
            $this->mapa . '/podatki/' . $ime . '.json',
            json_encode($podatki, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION)
        );
    }

    private function ukaz(string $ukaz = 'IzracunProjekta', int $koda = 0): string
    {
        $proces = proc_open(
            [PHP_BINARY, ROOT . '/bin/pures.php', $ukaz, '--no-pdf'],
            [1 => ['pipe', 'w'], 2 => ['redirect', 1]],
            $pipes,
            $this->mapa
        );
        $izpis = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $this->assertSame($koda, proc_close($proces), $izpis);
        $this->assertDoesNotMatchRegularExpression('/Warning:|Notice:|Fatal error:|Deprecated:/i', $izpis, $izpis);

        return $izpis;
    }

    public function testOdstranitevSistemov(): void
    {
        $this->pripravi(zahtevna: true);
        $this->ukaz();
        $sveza = $this->preberi('izracuni/stavba');
        $pv = json_decode(self::PV);
        $pv2 = clone $pv;
        $pv2->id = 'PV2';
        foreach ([false, true] as $odstrani) {
            $this->vhod('TSS/fotovoltaika', [$pv, $pv2]);
            $this->ukaz();
            $this->assertCount(2, $this->preberi('izracuni/TSS/fotovoltaika'));
            if ($odstrani) {
                unlink($this->mapa . '/podatki/TSS/fotovoltaika.json');
            } else {
                $this->vhod('TSS/fotovoltaika', []);
            }
            $this->ukaz();
            $this->assertSame([], $this->preberi('izracuni/TSS/fotovoltaika'));
            $this->assertEquals($sveza, $this->preberi('izracuni/stavba'));
        }

        foreach (['ogrevanje', 'prezracevanje', 'razsvetljava'] as $vrsta) {
            $this->vhod('TSS/' . $vrsta, []);
        }
        $this->ukaz('IzracunTSS');
        foreach (['TSS/', 'Ref/TSS/'] as $pot) {
            foreach (['ogrevanje', 'prezracevanje', 'razsvetljava', 'fotovoltaika'] as $vrsta) {
                $this->assertSame([], $this->preberi('izracuni/' . $pot . $vrsta));
            }
        }
    }

    public function testNapakaOhraniPrejsnjiIzracun(): void
    {
        $this->pripravi();
        $this->ukaz();
        $stavba = $this->preberi('izracuni/stavba');
        $okolje = $this->preberi('izracuni/okolje');
        $podatki = $this->preberi('podatki/splosniPodatki');
        $podatki->stavba->naziv = 'POSODOBLJENO';
        $podatki->stavba->koordinate->X = 0;
        $this->vhod('splosniPodatki', $podatki);
        $this->ukaz('IzracunProjekta', 1);
        $this->assertEquals($stavba, $this->preberi('izracuni/stavba'));

        $podatki->stavba->koordinate->X = 80000;
        $this->vhod('splosniPodatki', $podatki);
        $k = $this->preberi('podatki/konstrukcije/netransparentne');
        foreach ([0, null] as $lambda) {
            $k[0]->materiali[1]->lambda = $lambda;
            if ($lambda === null) {
                unset($k[0]->materiali[1]->lambda);
            }
            $this->vhod('konstrukcije/netransparentne', $k);
            $izpis = $this->ukaz('IzracunProjekta', 1);
            $this->assertStringContainsString('EPS Grafit', $izpis);
            $this->assertStringContainsString('Z1', $izpis);
            $this->assertEquals($okolje, $this->preberi('izracuni/okolje'));
            $this->assertEquals($stavba, $this->preberi('izracuni/stavba'));
            $this->assertSame([], glob($this->mapa . '/.izracuni-*'));
        }
    }

    public function testNapakaKodiranjaNePrepiseDatoteke(): void
    {
        $root = App::getProjectFolder('Pures', 'TestniProjekt');
        App::withCalculationFolder($root, $this->mapa, function () {
            App::saveProjectCalculation('Pures', 'TestniProjekt', 'test', [1]);
            try {
                App::saveProjectCalculation('Pures', 'TestniProjekt', 'test', [INF]);
                $this->fail('Pričakovana napaka kodiranja.');
            } catch (\JsonException $e) {
                $this->assertSame([1], $this->preberi('test'));
            }
        });
    }

    public function testPlinInIzvoz(): void
    {
        $this->pripravi();
        $cone = $this->preberi('podatki/cone');
        $cone[0]->infiltracija->lega = 'visokaStavbaVMestu';
        $this->vhod('cone', $cone);

        [, $sistem] = $this->preberi('podatki/TSS/ogrevanje');
        $sistem->id = 'PLINSKIKOTEL';
        $sistem->energent = 'zemeljskiPlin';
        $sistem->ogrevanje->generatorji = ['KOTEL'];
        $sistem->generatorji = [(object)[
            'id' => 'KOTEL',
            'vrsta' => 'plinskiKotel',
            'tip' => 'kondenzacijski',
            'nazivnaMoc' => 12,
            'regulacija' => 'konstantnaTemperatura',
        ]];
        $this->vhod('TSS/ogrevanje', [$sistem]);
        $podatki = $this->preberi('podatki/splosniPodatki');
        $podatki->stavba->naziv = 'A & B <C> ]]>';
        $this->vhod('splosniPodatki', $podatki);
        $this->vhod('TSS/fotovoltaika', [json_decode(self::PV)]);
        $this->ukaz();
        $pv = $this->preberi('izracuni/TSS/fotovoltaika')[0];
        $kotel = $this->preberi('izracuni/TSS/ogrevanje')[0];
        $this->assertEqualsWithDelta(3391.35, array_sum($pv->potrebnaEnergija), 0.01);
        foreach ($pv->potrebnaEnergija as $m => $breme) {
            $this->assertLessThanOrEqual($breme, $pv->porabljenaEnergija[$m]);
        }
        $this->ukaz('XmlIzvoz');
        $ei = simplexml_load_file($this->mapa . '/xml/ei.xml');
        $this->assertSame($podatki->stavba->naziv, (string)$ei->nazivStavbe);
        $this->assertEqualsWithDelta(array_sum($kotel->potrebnaElektricnaEnergija), (float)$ei->Qfaux, 0.051);
        $projekt = simplexml_load_file($this->mapa . '/xml/export.xml');
        $this->assertTrue(isset($projekt->konstrukcije->netransparentne, $projekt->konstrukcije->transparentne));
    }

    public function testNezahtevna(): void
    {
        $this->pripravi();
        $podatki = $this->preberi('podatki/splosniPodatki');
        $podatki->stavba->vrsta = 'nezahtevna';
        $this->vhod('splosniPodatki', $podatki);
        $this->ukaz('IzracunProjekta', 1);
        $podatki->stavba->ogrevanaPovrsina = 160;
        $podatki->stavba->vgrajeniSistemi = (object)['ogrevanje' => ['elektrika']];
        $this->vhod('splosniPodatki', $podatki);
        $this->ukaz();
        mkdir($this->mapa . '/xml');
        file_put_contents($this->mapa . '/xml/ei.xml', '<prejsnji/>');
        $this->assertStringContainsString('nezahtevno', $this->ukaz('XmlIzvoz'));
        $this->assertFileExists($this->mapa . '/xml/export.xml');
        $this->assertFileDoesNotExist($this->mapa . '/xml/ei.xml');
        $this->assertCount(1, glob($this->mapa . '/xml/ei-prejsnji-*.xml'));
    }

    public function testPretokInVlaga(): void
    {
        $this->pripravi();
        $cona = $this->preberi('podatki/cone')[0];
        $cona->uravnavanjeVlage = new \stdClass();
        $primerjava = null;
        $vhodi = [
            ['volumenDovedenegaZraka' => 200],
            ['volumenDovedenegaZraka' => 200.0],
            ['volumenDovedenegaZraka' => (object)['ogrevanje' => 200, 'hlajenje' => 200]],
            ['izmenjava' => 0.5],
            ['izmenjava' => (object)['ogrevanje' => 0.5, 'hlajenje' => 0.5]],
        ];
        foreach ($vhodi as $vhod) {
            $cona->prezracevanje = (object)(['vrsta' => 'naravno'] + $vhod);
            $this->vhod('cone', [$cona]);
            $this->ukaz();
            $c = $this->preberi('izracuni/cone')[0];
            $this->assertEquals(66, $c->Hve_ogrevanje);
            $this->assertGreaterThan(0, array_sum($c->energijaNavlazevanje));
            $primerjava ??= $c;
            foreach (['energijaOgrevanje', 'energijaHlajenje', 'energijaNavlazevanje', 'energijaRazvlazevanje'] as $k) {
                $this->assertCount(12, $c->$k);
                $this->assertEqualsWithDelta($primerjava->$k, $c->$k, 1e-8);
            }
        }
        $cona->prezracevanje = (object)['vrsta' => 'naravno', 'izmenjava' => 1];
        $this->vhod('cone', [$cona]);
        $this->ukaz();
        $this->assertEquals(132, $this->preberi('izracuni/cone')[0]->Hve_ogrevanje);
    }

    public function testPonovitveSteneInMereOkna(): void
    {
        $this->pripravi();
        $cona = $this->preberi('podatki/cone')[0];
        $stena = $cona->ovoj->netransparentneKonstrukcije[0];
        $vrata = $cona->ovoj->transparentneKonstrukcije[0];
        $vrata->idElementaVgradnje = $stena->id;
        $okno = (object)['id' => 'O1', 'idKonstrukcije' => 'O1', 'orientacija' => 'V', 'naklon' => 90,
            'A' => '1+1', 'B' => 2, 'sirinaOkvirja' => 0.1];
        $cona->ovoj->transparentneKonstrukcije[1] = $okno;
        foreach ([1, 2] as $n) {
            $stena->stevilo = $n;
            $stena->povrsina = 486 / $n;
            $this->vhod('cone', [$cona]);
            $this->ukaz();
            $c = $this->preberi('izracuni/cone')[0];
            $o = $c->ovoj->transparentneKonstrukcije[1];
            $this->assertEquals(4, $o->povrsina);
            $this->assertEqualsWithDelta(0.19, $o->delezOkvirja, 1e-9);
            $prva ??= $c;
            $this->assertEquals($prva->povrsinaOvoja, $c->povrsinaOvoja);
            $this->assertEqualsWithDelta($prva->energijaOgrevanje, $c->energijaOgrevanje, 1e-7);
            $okno->A = 2;
        }
        $vrata->stevilo = 200;
        $this->vhod('cone', [$cona]);
        $this->assertStringContainsString('K1', $this->ukaz('IzracunProjekta', 1));
        $vrata->stevilo = 1;
        $okno->A = '1-1';
        $this->vhod('cone', [$cona]);
        $this->assertStringContainsString('O1', $this->ukaz('IzracunProjekta', 1));
    }

    public function testPrikaziPriMeji(): void
    {
        $this->pripravi(zahtevna: true);
        $this->ukaz();
        $this->ukaz('XmlIzvoz');
        $stavba = $this->preberi('izracuni/stavba');
        $ref = $this->preberi('izracuni/Ref/stavba');
        $ref->specificnaPrimarnaEnergija = 80;
        $ref->korigiranaSpecificnaPrimarnaEnergija = 100;
        $stavba->minROVE = 50;
        $oht = $this->preberi('izracuni/TSS/ogrevanje');
        $luc = $this->preberi('izracuni/TSS/razsvetljava');
        $zrak = $this->preberi('izracuni/TSS/prezracevanje');
        $vars = [
            'projectId' => 'TestniProjekt',
            'stavba' => $stavba,
            'refStavba' => $ref,
            'splosniPodatki' => $this->preberi('podatki/splosniPodatki'),
            'cone' => $this->preberi('izracuni/cone'),
            'sistemi' => array_merge($oht, $luc, $zrak),
            'sistemiOHT' => $oht,
            'sistemiRazsvetljave' => $luc,
            'sistemiPrezracevanja' => $zrak,
        ];
        foreach ([-0.4, 0, 0.4] as $razlika) {
            $stavba->ROVE = 50 + $razlika;
            $stavba->korigiranaSpecificnaPrimarnaEnergija = 100 + $razlika;
            $energija = $razlika <= 0 ? 'DA' : 'NE';
            $rove = $razlika >= 0 ? 'DA' : 'NE';
            foreach (['kazalniki', 'snes', 'podrocjeSNES'] as $predloga) {
                $view = new View($vars);
                $view->area = 'Pures';
                $view->layout = false;
                $html = $view->render($predloga === 'podrocjeSNES' ? 'Izkazi' : 'Projekti', $predloga);
                preg_match_all('/<b class="(?:red|green)">\s*(DA|NE)\s*<\/b>/', $html, $odgovori);
                $this->assertSame(
                    $predloga === 'snes' ? [$rove, $energija] : [$energija, $rove],
                    array_slice($odgovori[1], -2),
                    $predloga
                );
            }
        }
    }

    public function testMejeManjZahtevneStavbe(): void
    {
        $s = (object)[
            'vrsta' => 'manjzahtevna',
            'dovoljenaKorigiranaSpecificnaPrimarnaEnergija' => 100,
            'specificnaPrimarnaEnergija' => 80,
            'ROVE' => 50,
            'minROVE' => 50,
            'izpustCO2' => 0,
            'dovoljenSpecKoeficientTransmisijskihIzgub' => 0.4,
            'X_Htr' => 1.25,
        ];
        foreach ([-0.00001, 0, 0.00001] as $razlika) {
            $s->korigiranaSpecificnaPrimarnaEnergija = 100 + $razlika;
            $s->specKoeficientTransmisijskihIzgub = 0.5 + $razlika;
            $this->assertSame($razlika <= 0, MerilaStavbe::snes($s, null)->energijaUstreza);
            $h = MerilaStavbe::transmisija($s, $s->X_Htr);
            $this->assertSame(0.5, $h->meja);
            $this->assertSame($razlika <= 0, $h->ustreza);
        }
        $s->korigiranaSpecificnaPrimarnaEnergija = 90;
        $s->prekoracitevQHndDopustna = false;
        $this->assertFalse(MerilaStavbe::snes($s, null)->energijaUstreza);
    }

    public function testReferencneCone(): void
    {
        $this->pripravi(zahtevna: true);
        $a = $this->preberi('podatki/cone')[0];
        $b = clone $a;
        $b->id = 'Cona2';
        $b->klasifikacija = 'Po-1';
        $this->vhod('cone', [$a, $b]);
        $this->ukaz();
        $ref = $this->preberi('izracuni/Ref/stavba');
        $pv = $this->preberi('izracuni/Ref/TSS/fotovoltaika');
        $this->assertCount(1, $pv);
        $this->assertEqualsWithDelta(6.4, $pv[0]->povrsina, 1e-8);
        $elektrika = 0;
        foreach (['ogrevanje', 'prezracevanje', 'razsvetljava'] as $vrsta) {
            foreach ($this->preberi('izracuni/Ref/TSS/' . $vrsta) as $sistem) {
                $elektrika += $sistem->energijaPoEnergentih->elektrika ?? 0;
            }
        }
        $this->assertEqualsWithDelta($elektrika, array_sum($pv[0]->potrebnaEnergija), 1e-8);
        $this->vhod('cone', [$b, $a]);
        $this->ukaz();
        $this->assertEquals($pv, $this->preberi('izracuni/Ref/TSS/fotovoltaika'));
        $this->assertEqualsWithDelta(
            $ref->specificnaPrimarnaEnergija,
            $this->preberi('izracuni/Ref/stavba')->specificnaPrimarnaEnergija,
            1e-8
        );
        $a->prezracevanje->volumenDovedenegaZraka->ogrevanje = 400;
        $this->vhod('cone', [$a, $b]);
        $this->ukaz();
        $this->assertEquals($ref, $this->preberi('izracuni/Ref/stavba'));

        $a->klasifikacija = 'Po-1';
        $this->vhod('cone', [$a, $b]);
        $this->ukaz();
        $pv = $this->preberi('izracuni/Ref/TSS/fotovoltaika');
        $this->assertEqualsWithDelta(12.8, array_sum(array_column($pv, 'povrsina')), 1e-8);
    }
}

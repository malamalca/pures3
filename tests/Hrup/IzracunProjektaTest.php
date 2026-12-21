<?php
declare(strict_types=1);

namespace App\Test\Hrup;

use App\Command\Hrup\ObjavaRezultatov;
use App\Core\View;
use PHPUnit\Framework\TestCase;

/** Integracijski preizkusi na ločenih kopijah vhodov, brez predhodnih rezultatov. */
final class IzracunProjektaTest extends TestCase
{
    private string $mapa;

    protected function setUp(): void
    {
        $this->mapa = sys_get_temp_dir() . DS . 'hrup-' . bin2hex(random_bytes(8));
        mkdir($this->mapa . '/podatki/elementi', 0777, true);
        foreach (['', '/elementi'] as $pot) {
            foreach (glob(PROJECTS . 'Hrup/TestniProjekt/podatki' . $pot . '/*.json') as $vir) {
                copy($vir, $this->mapa . '/podatki' . $pot . '/' . basename($vir));
            }
        }
    }

    protected function tearDown(): void
    {
        $iterator = new \RecursiveIteratorIterator(
            new \RecursiveDirectoryIterator($this->mapa, \FilesystemIterator::SKIP_DOTS),
            \RecursiveIteratorIterator::CHILD_FIRST
        );
        foreach ($iterator as $file) {
            if ($file->isDir()) {
                rmdir($file->getPathname());
            } else {
                unlink($file->getPathname());
            }
        }
        rmdir($this->mapa);
    }

    private function preberi(string $ime): mixed
    {
        return json_decode(file_get_contents($this->mapa . '/' . $ime . '.json'), false, 512, JSON_THROW_ON_ERROR);
    }

    private function vhod(string $ime, mixed $podatki): void
    {
        file_put_contents($this->mapa . '/podatki/' . $ime . '.json', json_encode($podatki, JSON_THROW_ON_ERROR));
    }

    private function izracun(int $koda = 0): string
    {
        $p = proc_open(
            [PHP_BINARY, ROOT . '/bin/hrup.php', 'IzracunProjekta', '--no-pdf'],
            [1 => ['pipe', 'w'], 2 => ['redirect', 1]],
            $pipes,
            $this->mapa
        );
        $izpis = stream_get_contents($pipes[1]);
        fclose($pipes[1]);
        $this->assertSame($koda, proc_close($p), $izpis);
        $this->assertDoesNotMatchRegularExpression('/Warning:|Notice:|Fatal error:|Deprecated:/i', $izpis, $izpis);
        $this->assertSame([], glob($this->mapa . '/.hrup-*'));

        return $izpis;
    }

    private function prikaz(string $stran, array $dodatno = [], string $mapa = 'Projekti'): string
    {
        $vars = [
            'projectId' => 'Test',
            'splosniPodatki' => $this->preberi('podatki/splosniPodatki'),
            'prostori' => $this->preberi('izracuni/zunanjiHrup'),
        ];
        foreach (['zracniHrup', 'udarniHrup', 'odmevniHrup', 'strojniHrup'] as $ime) {
            $vars[$ime] = $this->preberi('izracuni/' . $ime);
        }
        foreach (['konstrukcije', 'oknaVrata', 'maliElementi'] as $ime) {
            $vars[$ime] = $this->preberi('izracuni/elementi/' . $ime);
        }
        $view = new View($dodatno + $vars);
        $view->area = 'Hrup';
        $view->layout = false;

        return (string)$view->render($mapa, $stran);
    }

    public function testManjkajocaInIzrecnaZahteva(): void
    {
        $this->izracun();
        $s = $this->preberi('izracuni/zracniHrup')[0];
        $this->assertNull($s->minRw);
        $this->assertStringContainsString('Ni določljivo', $this->prikaz('izkaz'));
        $this->assertStringContainsString('nima podane minimalne zahteve', $this->prikaz('izjava'));
        $this->assertStringNotContainsString('izjavljam, da', $this->prikaz('izjava'));
        foreach ([[null, 'Ni določljivo'], [0, 'DA'], [52, 'DA'], [53, 'DA'], [54, 'NE']] as [$meja, $ocena]) {
            $s->minRw = $meja;
            $html = $this->prikaz('view', ['locilnaKonstrukcija' => $s], 'ZracniHrup');
            $this->assertMatchesRegularExpression('/USTREZNOST:\s*' . $ocena . '\s*$/u', strip_tags($html));
        }
    }

    public function testDeklariranoOknoInVmesniRezultati(): void
    {
        $this->izracun();
        $prostori = $this->preberi('izracuni/zunanjiHrup');
        $html = $this->prikaz('view', ['prostor' => $prostori[0]], 'ZunanjiHrup');
        $this->assertStringContainsString('2.0E-3', $html);
        $this->assertStringContainsString('0,40', $html);
        $tau = (14.6 * 10 ** (-51 / 10) + 9.6 * 10 ** (-23 / 10)) / 24.2;
        $this->assertEqualsWithDelta(-10 * log10($tau), $prostori[0]->fasade[0]->Rw, 1e-9);
        $okna = $this->preberi('podatki/elementi/oknaVrata');
        unset($okna[0]->R);
        $this->vhod('elementi/oknaVrata', $okna);
        $this->izracun();
        foreach ($this->preberi('izracuni/zunanjiHrup') as $i => $prostor) {
            $this->assertEqualsWithDelta($prostori[$i]->Rw, $prostor->Rw, 1e-9);
        }
    }

    public function testPrazniInOdstranjeniVhodi(): void
    {
        $this->izracun();
        $imena = ['elementi/konstrukcije', 'elementi/oknaVrata', 'zunanjiHrup', 'zracniHrup', 'udarniHrup', 'odmevniHrup'];
        foreach ($imena as $ime) {
            $this->assertNotEmpty($this->preberi('izracuni/' . $ime));
            $this->vhod($ime, []);
        }
        unlink($this->mapa . '/podatki/udarniHrup.json');
        file_put_contents($this->mapa . '/izracuni/rocno.txt', 'ohrani');
        $this->izracun();
        foreach ($imena as $ime) {
            $this->assertSame([], $this->preberi('izracuni/' . $ime));
        }
        $this->assertFileExists($this->mapa . '/izracuni/rocno.txt');
    }

    public function testNapakaNeObjaviDelnihRezultatov(): void
    {
        $this->izracun();
        $stari = $this->preberi('izracuni/elementi/konstrukcije');
        $udarni = $this->preberi('izracuni/udarniHrup');
        $k = $this->preberi('podatki/elementi/konstrukcije');
        $k[0]->naziv = 'Sprememba';
        $this->vhod('elementi/konstrukcije', $k);
        $u = $this->preberi('podatki/udarniHrup');
        foreach ([0, '1-1'] as $v) {
            $u[0]->prostorninaSprejemnegaProstora = $v;
            $this->vhod('udarniHrup', $u);
            $this->assertStringContainsString('prostorninaSprejemnegaProstora', $this->izracun(1));
            $this->assertEquals($stari, $this->preberi('izracuni/elementi/konstrukcije'));
            $this->assertEquals($udarni, $this->preberi('izracuni/udarniHrup'));
        }
        $u[0]->prostorninaSprejemnegaProstora = 50;
        $u[0]->idDodatnegaSloja = 'estrihXXX';
        $this->vhod('udarniHrup', $u);
        $this->assertStringContainsString('estrihXXX', $this->izracun(1));
        $this->assertEquals($udarni, $this->preberi('izracuni/udarniHrup'));
    }

    public function testObnovitevObNapakiMedObjavo(): void
    {
        $this->izracun();
        $prejsnji = $this->preberi('izracuni/zracniHrup');
        $objava = new ObjavaRezultatov($this->mapa . DS);
        mkdir($objava->mapa('izracuni'));
        mkdir($objava->mapa('pdf'));
        file_put_contents($objava->mapa('izracuni/zracniHrup.json'), '[]');
        file_put_contents($objava->mapa('pdf/izkaz.pdf'), 'test');
        mkdir($this->mapa . '/pdf/izkaz.pdf', 0777, true);
        try {
            $objava->objavi();
            $this->fail('Objava bi morala zaznati konflikt imena datoteke in mape.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('izkaz.pdf', $e->getMessage());
        } finally {
            $objava->pocisti();
        }
        $this->assertEquals($prejsnji, $this->preberi('izracuni/zracniHrup'));
        $this->assertSame([], glob($this->mapa . '/.hrup-*'));
    }

    public function testPodvojeniIdInPolozaji(): void
    {
        $k = $this->preberi('podatki/elementi/konstrukcije');
        $this->vhod('elementi/konstrukcije', [...$k, $k[3]]);
        $this->assertStringContainsString('ZH.1', $this->izracun(1));
        $this->vhod('elementi/konstrukcije', $k);
        $s = $this->preberi('podatki/zracniHrup');
        $s[0]->stranskiElementi[0]->pozicijeElementov->oddajni = 4;
        $this->vhod('zracniHrup', $s);
        $this->assertStringContainsString('pozicijeElementov', $this->izracun(1));
        unset($s[0]->stranskiElementi[0]->pozicijeElementov);
        $this->vhod('zracniHrup', $s);
        $this->assertStringContainsString('pozicijeElementov', $this->izracun(1));
        $this->assertDirectoryDoesNotExist($this->mapa . '/izracuni');
    }

    public function testDodatniSloj(): void
    {
        $s = $this->preberi('podatki/zracniHrup');
        $s[0]->stranskiElementi = [];
        $e = $s[0]->locilniElement;
        $e->idKonstrukcije = 'ZH.5';
        foreach (['idDodatnegaSloja', 'idDodatnegaSloja1'] as $polje) {
            $e->$polje = 'estrih';
            $this->vhod('zracniHrup', $s);
            $this->izracun();
            $this->assertEquals(63, $this->preberi('izracuni/zracniHrup')[0]->Rw);
            unset($e->$polje);
        }
        $e->idDodatnegaSloja2 = 'napaka';
        $this->vhod('zracniHrup', $s);
        $this->assertStringContainsString('ZH.5', $this->izracun(1));
    }

    public function testVgrajenaOknaInPreverjanjeGeometrije(): void
    {
        $p = $this->preberi('podatki/zunanjiHrup');
        $f = $p[0]->fasade[0];
        $z = $f->konstrukcije[0];
        $z->id = 'stena';
        $o = $f->oknaVrata[0];
        $o->idElementaVgradnje = 'stena';
        $o->povrsina = 4;
        $o->stevilo = 1;
        $rw = [];
        foreach ([1, 2] as $n) {
            $z->stevilo = $n;
            $z->povrsina = 20 / $n;
            $this->vhod('zunanjiHrup', $p);
            $this->izracun();
            $fasada = $this->preberi('izracuni/zunanjiHrup')[0]->fasade[0];
            $this->assertEquals(20, $fasada->povrsina);
            $this->assertEquals(16, $n * $fasada->konstrukcije[0]->povrsina);
            $rw[] = $fasada->Rw;
        }
        $this->assertEqualsWithDelta($rw[0], $rw[1], 1e-9);
        $o->povrsina = 21;
        $this->vhod('zunanjiHrup', $p);
        $this->assertStringContainsString('presegajo', $this->izracun(1));
        $o->idElementaVgradnje = 'X';
        $this->vhod('zunanjiHrup', $p);
        $this->assertStringContainsString('idElementaVgradnje', $this->izracun(1));
        $p[0]->odmevniCas = 0;
        $this->vhod('zunanjiHrup', $p);
        $this->assertStringContainsString('odmevniCas', $this->izracun(1));
        $p[0]->odmevniCas = 0.5;
        unset($p[0]->fasade);
        $this->vhod('zunanjiHrup', $p);
        $this->assertStringContainsString('fasade', $this->izracun(1));
    }

    public function testLastniKazalciInStrojniHrup(): void
    {
        $p = $this->preberi('podatki/splosniPodatki');
        $p->zunanjiHrup->kazalciHrupa = 'lastni';
        $this->vhod('splosniPodatki', $p);
        $this->izracun(1);
        $p->zunanjiHrup->vrednostiHrupa = (object)['Ldvn' => 72, 'Lnoc' => 62];
        $this->vhod('splosniPodatki', $p);
        $oprema = [(object)['id' => 'ST1', 'naziv' => 'Ventilator', 'enota' => 'dB', 'projektnaVrednost' => 35]];
        $this->vhod('strojniHrup', $oprema);
        $this->izracun();
        $this->assertEquals($oprema, $this->preberi('izracuni/strojniHrup'));
        $this->assertStringContainsString('Ventilator', $this->prikaz('izkaz'));
        $this->assertStringContainsString('72 dBA', $this->prikaz('izjava'));
        $this->assertStringContainsString('60 dBA', $this->prikaz('izkaz'));
        $this->assertEquals(25, $this->preberi('izracuni/zunanjiHrup')[0]->minRw);
        $oprema[0]->izracunanaVrednost = 42;
        $this->vhod('strojniHrup', $oprema);
        $this->izracun();
        $this->assertStringContainsString('>42</td>', $this->prikaz('izkaz'));
        unlink($this->mapa . '/podatki/strojniHrup.json');
        $this->izracun();
        $kopije = glob($this->mapa . '/izracuni/strojniHrup-*.bak');
        $this->assertCount(1, $kopije);
        $this->assertEquals($oprema, json_decode(file_get_contents($kopije[0])));
        $this->assertSame([], $this->preberi('izracuni/strojniHrup'));
        $this->vhod('strojniHrup', []);
        $this->izracun();
        $this->assertSame([], $this->preberi('izracuni/strojniHrup'));
    }
}

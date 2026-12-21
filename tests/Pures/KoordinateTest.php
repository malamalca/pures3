<?php
declare(strict_types=1);

namespace App\Test\Pures;

use App\Lib\Koordinate;
use PHPUnit\Framework\TestCase;

/**
 * App\Lib\Koordinate Test Case
 *
 * Preverja pretvorbo med D96/TM in D48/GK po uradnem modelu GURS 4.0.
 */
class KoordinateTest extends TestCase
{
    /**
     * Kontrolna točka iz uradne datoteke modela (prva virtualna vezna točka)
     *
     * @return void
     */
    public function testKontrolnaVeznaTocka()
    {
        $koordinate = new Koordinate();

        $rezultat = $koordinate->d96ToD48(596567, 187238);

        $this->assertEqualsWithDelta(596934.424, $rezultat['y'], 0.001);
        $this->assertEqualsWithDelta(186755.322, $rezultat['x'], 0.001);
    }

    /**
     * Vse virtualne vezne točke modela se pretvorijo v svoj uradni par
     *
     * @return void
     */
    public function testVseVezneTocke()
    {
        $koordinate = new Koordinate();

        $vrstice = (array)file(CONFIG . 'koordinate' . DS . 'TM2GK_VVT4.csv', FILE_IGNORE_NEW_LINES);
        $preverjenih = 0;

        foreach ($vrstice as $vrstica) {
            $vrstica = trim((string)$vrstica);
            if ($vrstica === '') {
                continue;
            }

            $stolpci = (array)preg_split('/\s+/', $vrstica);
            $rezultat = $koordinate->d96ToD48((float)$stolpci[3], (float)$stolpci[4]);

            $this->assertEqualsWithDelta((float)$stolpci[1], $rezultat['y'], 0.001, 'VVT ' . $stolpci[0]);
            $this->assertEqualsWithDelta((float)$stolpci[2], $rezultat['x'], 0.001, 'VVT ' . $stolpci[0]);
            $preverjenih++;
        }

        $this->assertEquals(899, $preverjenih);
    }

    /**
     * Točka znotraj trikotnika se pretvori po parametrih trikotnika, ne po bližnjici VVT
     *
     * @return void
     */
    public function testTockaZnotrajTrikotnika()
    {
        $koordinate = new Koordinate();

        $rezultat = $koordinate->d96ToD48(462000, 101000);

        $this->assertStringNotContainsString('VVT', (string)$rezultat['trikotnik']);
        $this->assertEqualsWithDelta(462370.973, $rezultat['y'], 0.001);
        $this->assertEqualsWithDelta(100513.544, $rezultat['x'], 0.001);
    }

    /**
     * Pretvorba in obratna pretvorba vrneta izhodiščno točko
     *
     * @return void
     */
    public function testObratnaPretvorba()
    {
        $koordinate = new Koordinate();

        $tocke = [[462000.0, 101000.0], [546000.0, 148000.0], [398000.0, 72000.0], [606000.0, 160000.0]];

        foreach ($tocke as [$e, $n]) {
            $d48 = $koordinate->d96ToD48($e, $n);
            $d96 = $koordinate->d48ToD96((float)$d48['y'], (float)$d48['x']);

            $this->assertEqualsWithDelta($e, $d96['e'], 0.001);
            $this->assertEqualsWithDelta($n, $d96['n'], 0.001);
        }
    }

    /**
     * Pretvorba v obratni smeri se ujema z uradnimi pari veznih točk
     *
     * @return void
     */
    public function testObratnaSmerVeznaTocka()
    {
        $koordinate = new Koordinate();

        $rezultat = $koordinate->d48ToD96(596934.424, 186755.322);

        $this->assertEqualsWithDelta(596567, $rezultat['e'], 0.001);
        $this->assertEqualsWithDelta(187238, $rezultat['n'], 0.001);
    }

    /**
     * Točka izven območja modela ne sme biti ekstrapolirana
     *
     * @return void
     */
    public function testTockaIzvenModela()
    {
        $koordinate = new Koordinate();

        $this->expectException(\OutOfBoundsException::class);

        $koordinate->d96ToD48(0, 0);
    }

    /**
     * Manjkajoča datoteka modela javi napako
     *
     * @return void
     */
    public function testManjkajocaDatotekaModela()
    {
        $koordinate = new Koordinate(TMP . 'koordinate-ne-obstaja');

        $this->expectException(\RuntimeException::class);

        $koordinate->d96ToD48(462000, 101000);
    }

    /**
     * Pretvorba D96/TM v geografske koordinate
     *
     * Referenčna vrednost je izračunana z neodvisno implementacijo direktne
     * projekcije (Krügerjeve vrste), odstopanje 0,000001° je pod 0,1 m.
     *
     * @return void
     */
    public function testGeografskeKoordinate()
    {
        $koordinate = new Koordinate();

        $geo = $koordinate->d96ToLatLon(462000, 101000);

        $this->assertEqualsWithDelta(46.047745402, $geo['lat'], 0.000001);
        $this->assertEqualsWithDelta(14.508973325, $geo['lon'], 0.000001);
    }

    /**
     * Na srednjem meridianu projekcije je zemljepisna dolžina natanko 15°
     *
     * @return void
     */
    public function testSrednjiMeridian()
    {
        $koordinate = new Koordinate();

        foreach ([60000, 100000, 150000, 190000] as $sever) {
            $geo = $koordinate->d96ToLatLon(500000, (float)$sever);

            $this->assertEqualsWithDelta(15.0, $geo['lon'], 0.000000001);
        }
    }

    /**
     * Geografske koordinate iz D48/GK gredo skozi model GURS in dajo enak rezultat
     *
     * @return void
     */
    public function testGeografskeKoordinateIzD48()
    {
        $koordinate = new Koordinate();

        $d48 = $koordinate->d96ToD48(462000, 101000);
        $izD96 = $koordinate->d96ToLatLon(462000, 101000);
        $izD48 = $koordinate->d48ToLatLon((float)$d48['y'], (float)$d48['x']);

        $this->assertEqualsWithDelta($izD96['lat'], $izD48['lat'], 0.0000001);
        $this->assertEqualsWithDelta($izD96['lon'], $izD48['lon'], 0.0000001);
        $this->assertEquals($d48['trikotnik'], $izD48['trikotnik']);
    }

    /**
     * Zapis v stopinjah, minutah in sekundah
     *
     * @return void
     */
    public function testStopinjeMinuteSekunde()
    {
        $this->assertEquals('46° 2\' 51.88" N', Koordinate::stopinjeMinuteSekunde(46.047745402, 'NS'));
        $this->assertEquals('14° 30\' 32.30" E', Koordinate::stopinjeMinuteSekunde(14.508973325, 'EW'));
        $this->assertEquals('46° 0\' 0.00" N', Koordinate::stopinjeMinuteSekunde(45.999999999, 'NS'));
        $this->assertEquals('14° 30\' 0.00" W', Koordinate::stopinjeMinuteSekunde(-14.5, 'EW'));
    }

    /**
     * Povezava na Google Maps
     *
     * @return void
     */
    public function testGoogleMaps()
    {
        $this->assertEquals(
            'https://www.google.com/maps/search/?api=1&query=46.047745,14.508973',
            Koordinate::googleMaps(46.047745402, 14.508973325)
        );
    }

    /**
     * Podatki o modelu za obe smeri pretvorbe
     *
     * @return void
     */
    public function testModelInfo()
    {
        $koordinate = new Koordinate();

        $naprej = $koordinate->modelInfo(Koordinate::D96_V_D48);
        $nazaj = $koordinate->modelInfo(Koordinate::D48_V_D96);

        $this->assertEquals(899, $naprej['vvt']);
        $this->assertEquals(1776, $naprej['trikotniki']);
        $this->assertEquals(899, $nazaj['vvt']);
        $this->assertEquals(1776, $nazaj['trikotniki']);
    }
}

<?php
declare(strict_types=1);

namespace App\Test\Pures\TSS\KoncniPrenosniki;

use App\Calc\GF\TSS\OHTSistemi\Podsistemi\KoncniPrenosnikFactory;
use App\Calc\GF\TSS\OHTSistemi\Podsistemi\KoncniPrenosniki\Hlajenje\PloskovnoHlajenje;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class PloskovnoHlajenjeTest extends TestCase
{
    /**
     * Vrednosti Δθ po Excelu (list C): str/emb AA209:AC211, hydr AA185:AC189, ctr AA196:AB201
     *
     * @return array
     */
    public static function vrsteProvider(): array
    {
        return [
            'talno' => [
                'talno', 'staticnoDviznihVodov', 'referencniProstor', 2,
                ['hydr' => -0.2, 'ctr' => -1.8, 'str' => -0.7, 'emb' => -0.7],
                [26.68, 27.51],
            ],
            'stensko' => [
                'stensko', 'neuravnotezeno', 'sobniTermostat', 12,
                ['hydr' => -0.6, 'ctr' => -1.6, 'str' => -0.4, 'emb' => -0.4],
                [23.79, 24.54],
            ],
            'stropno' => [
                'stropno', 'dinamicnoDelnaObremenitev', 'PI-krmilnik', 2,
                ['hydr' => 0.0, 'ctr' => -0.7, 'str' => 0.0, 'emb' => -0.2],
                [8.65, 8.92],
            ],
        ];
    }

    #[DataProvider('vrsteProvider')]
    public function testPloskovnoHlajenje(
        string $sistem,
        string $uravnotezenje,
        string $regulacija,
        int $stevilo,
        array $deltaT,
        array $izgubeJulAvg
    ): void {
        /** @var array $coneIn */
        $coneIn = json_decode(file_get_contents(PROJECTS . 'Pures' . DS . 'TestniProjekt' . DS . 'izracuni' . DS . 'cone.json'));
        $cona = $coneIn[0];

        $okolje = new \stdClass();
        $okolje->projektnaZunanjaT = -13;
        $okolje->zunanjaT = [-1, 1, 5, 9, 14, 17, 19, 19, 15, 10, 4, 0];
        $okolje->zunanjaVlaga = [82, 78, 74, 72, 73, 74, 75, 77, 81, 83, 85, 85];

        $config = new \stdClass();
        $config->id = 'PLOSKOVNO';
        $config->vrsta = 'ploskovnoHlajenje';
        $config->sistem = $sistem;
        $config->stevilo = $stevilo;
        $config->hidravlicnoUravnotezenje = $uravnotezenje;
        $config->regulacijaTemperature = $regulacija;
        $config->mocAux = 10;

        $generator = new \stdClass();
        $generator->id = 'KOMPRESOR';
        $generator->nazivnaMoc = 6;

        $sistemHlajenja = new \App\Calc\GF\TSS\OHTSistemi\HladilniSistemSHladnoVodo();
        $sistemHlajenja->generatorji = [$generator];

        $prenosnik = KoncniPrenosnikFactory::create('ploskovnoHlajenje', $config);
        $this->assertInstanceOf(PloskovnoHlajenje::class, $prenosnik);

        $this->assertEquals($deltaT['hydr'], $prenosnik->deltaT_hydr);
        $this->assertEquals($deltaT['ctr'], $prenosnik->deltaT_ctr);
        $this->assertEquals($deltaT['str'], $prenosnik->deltaT_str);
        $this->assertEquals($deltaT['emb'], $prenosnik->deltaT_emb);
        $this->assertEquals(12.0, $prenosnik->deltaT_sol);
        $this->assertEquals(-0.3, $prenosnik->deltaT_im);

        $letneZahteveC = [0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 36.05, 37.18, 0.00, 0.00, 0.00, 0.00];

        $izgube = $prenosnik->toplotneIzgube($letneZahteveC, $sistemHlajenja, $cona, $okolje, ['namen' => 'hlajenje']);
        $roundedResult = array_map(fn($el) => round($el, 2), $izgube['hlajenje']);

        $expected = [0.00, 0.00, 0.00, 0.00, 0.00, 0.00, $izgubeJulAvg[0], $izgubeJulAvg[1], 0.00, 0.00, 0.00, 0.00];
        $this->assertEquals($expected, $roundedResult);

        $elektricna = $prenosnik->potrebnaElektricnaEnergija(
            $letneZahteveC,
            $sistemHlajenja,
            $cona,
            $okolje,
            ['namen' => 'hlajenje']
        );
        $roundedResult = array_map(fn($el) => round($el, 2), $elektricna['hlajenje']);

        $expected = [0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.31, 0.31, 0.00, 0.00, 0.00, 0.00];
        $this->assertEquals($expected, $roundedResult);
    }

    public function testStropneIzgubePriEnakiObremenitviKotVExcelu(): void
    {
        // PURES 3 V200, B2. Vrstica 22 vsebuje obremenitev po vračljivih izgubah (AC1, vrstica 136).
        $vhod = [0, 0, 0, 0, 276.356838, 553.754464, 952.156195, 908.398584, 295.644702, 0, 0, 0];
        $cona = (object)['notranjaTHlajenje' => 25];
        $okolje = (object)['zunanjaT' => [2, 4, 7, 11, 16, 19, 21, 21, 17, 12, 7, 3]];
        $prenosnik = new PloskovnoHlajenje((object)[
            'id' => 'P',
            'sistem' => 'stropno',
            'hidravlicnoUravnotezenje' => 'staticnoDviznihVodov',
            'regulacijaTemperature' => 'referencniProstor',
        ]);
        $izgube = $prenosnik->toplotneIzgube($vhod, null, $cona, $okolje, ['namen' => 'hlajenje']);
        // List C 1, vrstica 24. Vrstica 25 pripada razvodu.
        $this->assertEquals(
            [0, 0, 0, 0, 230.30, 230.73, 297.55, 283.87, 184.78, 0, 0, 0],
            array_map(fn($q) => round($q, 2), $izgube['hlajenje'])
        );
    }

    public function testNepodprtaRegulacija(): void
    {
        $config = new \stdClass();
        $config->id = 'PLOSKOVNO';
        $config->sistem = 'stropno';
        $config->regulacijaTemperature = 'termostatNaPeci';

        $this->expectException(\Exception::class);
        new PloskovnoHlajenje($config);
    }
}

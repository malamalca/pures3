<?php
declare(strict_types=1);

namespace App\Test\Pures\TSS\Generatorji;

use App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\HladilniKompresor;
use App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\Izbire\VrstaHladilnegaKompresorja;
use App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\Izbire\VrstaHlajenjaHladilnegaSistema;
use App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\Izbire\VrstaOdvodaToplote;
use PHPUnit\Framework\TestCase;

final class HladilniKompresorTest extends TestCase
{
    public function testPotrebnaEnergijaV1(): void
    {
        /** @var array $coneIn */
        $coneIn = json_decode(file_get_contents(PROJECTS . 'Pures' . DS . 'TestniProjekt' . DS . 'izracuni' . DS . 'cone.json'));
        $cona = $coneIn[0];

        $okolje = new \stdClass();
        $okolje->projektnaZunanjaT = -13;
        $okolje->zunanjaT = [-1, 1, 5, 9, 14, 17, 19, 19, 15, 10, 4, 0];
        $okolje->zunanjaVlaga = [82, 78, 74, 72, 73, 74, 75, 77, 81, 83, 85, 85];

        $config = <<<EOT
        {
            "id": "HLADILNIKOMPRESOR",

            "vrstaHlajenja": "zracno",
            "vrstaKompresorja": "batni",
            "vrstaRegulacije": "onOff",
            "regulacijaHladilneMoci": true,

            "nazivnaMoc": 6,
            "EER": 4,

            "TizhodnegaZraka": 19,

            "mocRegulatorja": 5,
            "steviloRegulatorjev": 1
        }
        EOT;

        $letneZahteve = [0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 36.05 + 19.47 + 2.78, 37.18 + 20.08 + 2.86, 0.00, 0.00, 0.00, 0.00];

        $generator = new HladilniKompresor(json_decode($config));

        $generator->toplotneIzgube($letneZahteve, null, $cona, $okolje);
        $this->assertEquals([0, 0, 0, 0, 0, 0, 1, 1, 0, 0, 0, 0], $generator->stUrDelovanjaNaDan);

        $expected = [0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 2.87, 2.87, 0.0, 0.0, 0.0, 0.0];
        $this->assertEquals($expected, array_map(fn($el) => round($el, 2), $generator->korekcijskiFaktorEER));

        // E_C
        $expected = [0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 3.98, 4.10, 0.00, 0.00, 0.00, 0.00];
        $this->assertEquals($expected, array_map(fn($el) => round($el, 2), $generator->E_C_gen));

        // Wctr,el,in
        $generator->potrebnaElektricnaEnergija($letneZahteve, null, $cona, $okolje, ['namen' => 'hlajenje']);
        $expected = [0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.16, 0.16, 0.00, 0.00, 0.00, 0.00];
        $this->assertEquals($expected, array_map(fn($el) => round($el, 2), $generator->potrebnaElektricnaEnergija['hlajenje']));
    }

    public function testPotrebnaEnergijaV2(): void
    {
        /** @var array $coneIn */
        $coneIn = json_decode(file_get_contents(PROJECTS . 'Pures' . DS . 'TestniProjekt' . DS . 'izracuni' . DS . 'cone.json'));
        $cona = $coneIn[0];

        $okolje = new \stdClass();
        $okolje->projektnaZunanjaT = -13;
        $okolje->zunanjaT = [-1, 1, 5, 9, 14, 17, 19, 19, 15, 10, 4, 0];
        $okolje->zunanjaVlaga = [82, 78, 74, 72, 73, 74, 75, 77, 81, 83, 85, 85];

        $config = <<<EOT
        {
            "id": "HLADILNIKOMPRESOR",

            "vrstaHlajenja": "zracno",
            "vrstaKompresorja": "turbinski",
            "vrstaRegulacije": "prilagodljivo",
            "regulacijaHladilneMoci": true,
            "kondenzatorVKanalu": true,

            "nazivnaMoc": 6,
            "EER": 4,

            "TizhodnegaZraka": 19,

            "mocRegulatorja": 5,
            "steviloRegulatorjev": 1
        }
        EOT;

        $letneZahteve = [0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 36.05 + 19.47 + 2.78, 37.18 + 20.08 + 2.86, 0.00, 0.00, 0.00, 0.00];

        $generator = new HladilniKompresor(json_decode($config));

        $generator->toplotneIzgube($letneZahteve, null, $cona, $okolje);
        $this->assertEquals([0, 0, 0, 0, 0, 0, 1, 1, 0, 0, 0, 0], $generator->stUrDelovanjaNaDan);

        $expected = [0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 1.71, 1.71, 0.0, 0.0, 0.0, 0.0];
        $this->assertEquals($expected, array_map(fn($el) => round($el, 2), $generator->korekcijskiFaktorEER));

        // E_C
        $expected = [0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 4.87, 5.02, 0.00, 0.00, 0.00, 0.00];
        $this->assertEquals($expected, array_map(fn($el) => round($el, 2), $generator->E_C_gen));

        // Wctr,el,in
        $generator->potrebnaElektricnaEnergija($letneZahteve, null, $cona, $okolje, ['namen' => 'hlajenje']);
        $expected = [0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.16, 0.16, 0.00, 0.00, 0.00, 0.00];
        $this->assertEquals($expected, array_map(fn($el) => round($el, 2), $generator->potrebnaElektricnaEnergija['hlajenje']));
    }

    /**
     * Konfiguracija vodno hlajenega kompresorja; sicer enaki podatki kot testPotrebnaEnergijaV1.
     *
     * @param array $dodatno Polja, ki se dodajo ali prepišejo
     * @return \stdClass
     */
    private function vodnoHlajenConfig(array $dodatno = []): \stdClass
    {
        return json_decode((string)json_encode(array_merge([
            'id' => 'HLADILNIKOMPRESOR',
            'vrstaHlajenja' => 'vodno',
            'vrstaKompresorja' => 'batni',
            'vrstaRegulacije' => 'onOff',
            'nazivnaMoc' => 6,
            'EER' => 4,
            'TizhodnegaZraka' => 19,
            'nazivnaMocPrenosnikaOdvodaToplote' => 7.5,
            'mocRegulatorja' => 5,
            'steviloRegulatorjev' => 1,
        ], $dodatno)));
    }

    /**
     * Podatki okolja testnega projekta
     *
     * @return \stdClass
     */
    private function okolje(): \stdClass
    {
        $okolje = new \stdClass();
        $okolje->projektnaZunanjaT = -13;
        $okolje->zunanjaT = [-1, 1, 5, 9, 14, 17, 19, 19, 15, 10, 4, 0];
        $okolje->zunanjaVlaga = [82, 78, 74, 72, 73, 74, 75, 77, 81, 83, 85, 85];

        return $okolje;
    }

    /**
     * Cona testnega projekta
     *
     * @return \stdClass
     */
    private function cona(): \stdClass
    {
        /** @var array $coneIn */
        $coneIn = json_decode(file_get_contents(PROJECTS . 'Pures' . DS . 'TestniProjekt' . DS . 'izracuni' . DS . 'cone.json'));

        return $coneIn[0];
    }

    /**
     * Vnesene izgube testnega projekta (julij in avgust)
     *
     * @return array
     */
    private function letneZahteve(): array
    {
        return [0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 36.05 + 19.47 + 2.78, 37.18 + 20.08 + 2.86, 0.00, 0.00, 0.00, 0.00];
    }

    /**
     * Vodno hlajen sistem s suhim prenosnikom.
     *
     * V polinom f_hr,pl in v f_EER,corr vstopa temperatura hladilne vode na vstopu v kondenzator,
     * ne temperatura zraka. Suhi prenosnik se približuje zunanji temperaturi z izkoristkom 0,417.
     */
    public function testPotrebnaEnergijaVodnoHlajenSuhiPrenosnik(): void
    {
        $generator = new HladilniKompresor($this->vodnoHlajenConfig());

        $generator->toplotneIzgube($this->letneZahteve(), null, $this->cona(), $this->okolje());

        // ϑC,wat,hr,in; julij in avgust imata zunanjo temperaturo 19 °C
        $expected = [0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 22.27, 22.38, 0.0, 0.0, 0.0, 0.0];
        $this->assertEquals($expected, array_map(fn($el) => round($el, 2), $generator->TvstopneHladilneVode));

        $expected = [0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 2.99, 2.96, 0.0, 0.0, 0.0, 0.0];
        $this->assertEquals($expected, array_map(fn($el) => round($el, 2), $generator->korekcijskiFaktorEER));

        // E_C; vodno hlajen sistem je ucinkovitejsi od zracno hlajenega (3,98 in 4,10 kWh)
        $expected = [0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 3.32, 3.46, 0.00, 0.00, 0.00, 0.00];
        $this->assertEquals($expected, array_map(fn($el) => round($el, 2), $generator->E_C_gen));
    }

    /**
     * Vodno hlajen sistem z vodnim hladilnim stolpom.
     *
     * Stolp odvaja toploto po temperaturi mokrega termometra, zato doseže nižjo temperaturo
     * hladilne vode in boljši EER kot suhi prenosnik.
     */
    public function testPotrebnaEnergijaVodniHladilniStolp(): void
    {
        $generator = new HladilniKompresor(
            $this->vodnoHlajenConfig(['vrstaOdvodaToplote' => 'vodniHladilniStolp'])
        );

        $generator->toplotneIzgube($this->letneZahteve(), null, $this->cona(), $this->okolje());

        $expected = [0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 19.05, 19.39, 0.0, 0.0, 0.0, 0.0];
        $this->assertEquals($expected, array_map(fn($el) => round($el, 2), $generator->TvstopneHladilneVode));

        $expected = [0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 3.95, 3.82, 0.0, 0.0, 0.0, 0.0];
        $this->assertEquals($expected, array_map(fn($el) => round($el, 2), $generator->korekcijskiFaktorEER));

        $expected = [0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 2.74, 2.95, 0.00, 0.00, 0.00, 0.00];
        $this->assertEquals($expected, array_map(fn($el) => round($el, 2), $generator->E_C_gen));
    }

    /**
     * PURES 3 V200, list C 1, julij. Isti vhod v obeh modelih, v Excelu 10 iteracij,
     * v PHPures do konvergence. Primerjava vključuje vrstice 131, 35, 44 in 45.
     */
    public function testVodnoHlajenjePoExcelu(): void
    {
        $cona = $this->cona();
        $cona->energijaHlajenje = array_fill(0, 12, 0.0);
        $cona->energijaHlajenje[6] = 952.15619509526;
        $cona->energijaRazvlazevanje = array_fill(0, 12, 0.0);
        $vhod = $cona->energijaHlajenje;
        $vhod[6] += 297.54881096727 + 62.48525030313;
        $okolje = $this->okolje();
        $okolje->zunanjaT[6] = 21;
        $okolje->zunanjaVlaga[6] = 70;

        $primeri = [
            ['suhiPrenosnik', 'brezRegulacije', 30.79209, 157.52827, 38.12676, 18.30084],
            ['suhiPrenosnik', 'konstantna', 45.0, 359.20996, 4.17635, 20.04646],
            ['vodniHladilniStolp', 'spremenljiva', 26.27001, 137.68014, 29.57542, 17.74525],
        ];
        foreach ($primeri as [$odvod, $regulacija, $temperatura, $kompresor, $prenosnik, $crpalka]) {
            $generator = new HladilniKompresor($this->vodnoHlajenConfig([
                'nazivnaMoc' => 5.5,
                'EER' => 3.5,
                'TizhodnegaZraka' => 20,
                'mocRegulatorja' => 0,
                'vrstaOdvodaToplote' => $odvod,
                'vrstaRegulacijeTemperatureHladilneVode' => $regulacija,
                'specificnaMocPrenosnikaOdvodaToplote' => 0.025,
                'specificnaMocCrpalkeHladilneVode' => 0.012,
            ]));
            $generator->analiza($vhod, null, $cona, $okolje, ['namen' => 'hlajenje']);
            $this->assertEqualsWithDelta($temperatura, $generator->TvstopneHladilneVode[6], 0.05);
            $this->assertEqualsWithDelta($kompresor, $generator->E_C_gen[6], 0.45);
            $this->assertEqualsWithDelta($prenosnik, $generator->energijaPrenosnikaOdvodaToplote[6], 0.011);
            $this->assertEqualsWithDelta($crpalka, $generator->energijaCrpalkeHladilneVode[6], 0.006);
            $this->assertEqualsWithDelta(
                $prenosnik + $crpalka,
                array_sum($generator->potrebnaElektricnaEnergija['hlajenje']),
                0.017
            );
            $izvoz = $generator->export();
            $this->assertSame(0.025, $izvoz->specificnaMocPrenosnikaOdvodaToplote);
            $this->assertSame($generator->energijaCrpalkeHladilneVode, $izvoz->energijaCrpalkeHladilneVode);
        }
    }

    public function testPomoznaEnergijaInRegulacija(): void
    {
        $primeri = [
            ['brezRegulacije', 'suhiPrenosnik', 1.0],
            ['konstantna', 'suhiPrenosnik', 0.1],
            ['spremenljiva', 'suhiPrenosnik', 0.45],
            ['spremenljiva', 'vodniHladilniStolp', 0.8],
        ];
        foreach ($primeri as [$regulacija, $odvod, $faktor]) {
            $generator = new HladilniKompresor($this->vodnoHlajenConfig([
                'vrstaOdvodaToplote' => $odvod,
                'vrstaRegulacijeTemperatureHladilneVode' => $regulacija,
                'specificnaMocPrenosnikaOdvodaToplote' => 0.02,
                'specificnaMocCrpalkeHladilneVode' => 0.01,
            ]));
            $generator->analiza($this->letneZahteve(), null, $this->cona(), $this->okolje(), ['namen' => 'hlajenje']);
            // f_C,pl,k = 0,94 za batni kompresor pri obremenitvi 0,2. Regulator deluje 31 ur.
            $q = 58.3 * (1 + 1 / (4 * 0.94 * $generator->korekcijskiFaktorEER[6]));
            $this->assertEqualsWithDelta(
                0.155 + $q * (0.02 * $faktor + 0.01),
                $generator->potrebnaElektricnaEnergija['hlajenje'][6],
                1e-9
            );
            $this->assertEquals(0, $generator->potrebnaElektricnaEnergija['hlajenje'][0]);
        }
    }

    public function testOpozorilaZaEkstrapolacijo(): void
    {
        $generator = new HladilniKompresor($this->vodnoHlajenConfig(['vrstaOdvodaToplote' => 'vodniHladilniStolp']));
        $generator->analiza($this->letneZahteve(), null, $this->cona(), $this->okolje(), ['namen' => 'hlajenje']);
        $this->assertCount(2, $generator->export()->opozorila);
        $this->assertStringContainsString('20–40 °C', $generator->opozorila[0]);
        $this->assertEqualsWithDelta(0.155, $generator->potrebnaElektricnaEnergija['hlajenje'][6], 1e-9);

        $generator = new HladilniKompresor($this->vodnoHlajenConfig([
            'vrstaHlajenja' => 'zracno',
            'specificnaMocPrenosnikaOdvodaToplote' => 0.01,
            'specificnaMocCrpalkeHladilneVode' => 0.02,
        ]));
        $okolje = $this->okolje();
        $okolje->zunanjaT[6] = 11;
        $okolje->zunanjaT[7] = 36;
        $generator->analiza($this->letneZahteve(), null, $this->cona(), $okolje, ['namen' => 'hlajenje']);
        $this->assertCount(2, $generator->opozorila);
        $this->assertStringContainsString('12–35 °C', $generator->opozorila[0]);
        $this->assertEqualsWithDelta(0.155, $generator->potrebnaElektricnaEnergija['hlajenje'][6], 1e-9);
        $generator->regulacijaHladilneMoci = false;
        $generator->toplotneIzgube($this->letneZahteve(), null, $this->cona(), $okolje);
        $this->assertSame([], $generator->opozorila);
        $generator->regulacijaHladilneMoci = true;
        $okolje->zunanjaT[6] = 12;
        $okolje->zunanjaT[7] = 35;
        $generator->toplotneIzgube($this->letneZahteve(), null, $this->cona(), $okolje);
        $this->assertSame([], $generator->opozorila);
    }

    /**
     * Konstantna temperatura hladilne vode: brez iteracije, uporabi se računska vrednost
     * (45 °C za suhi prenosnik). Visoka temperatura kondenzatorja močno poslabša EER.
     */
    public function testKonstantnaTemperaturaHladilneVode(): void
    {
        $generator = new HladilniKompresor(
            $this->vodnoHlajenConfig(['vrstaRegulacijeTemperatureHladilneVode' => 'konstantna'])
        );

        $generator->toplotneIzgube($this->letneZahteve(), null, $this->cona(), $this->okolje());

        $expected = [0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 45.0, 45.0, 0.0, 0.0, 0.0, 0.0];
        $this->assertEquals($expected, array_map(fn($el) => round($el, 2), $generator->TvstopneHladilneVode));

        $expected = [0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 1.10, 1.10, 0.0, 0.0, 0.0, 0.0];
        $this->assertEquals($expected, array_map(fn($el) => round($el, 2), $generator->korekcijskiFaktorEER));

        $expected = [0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 14.11, 14.55, 0.00, 0.00, 0.00, 0.00];
        $this->assertEquals($expected, array_map(fn($el) => round($el, 2), $generator->E_C_gen));
    }

    /**
     * Brez regulacije hladilne moči generatorja je f_hr,pl = 1, zato je potrebna energija višja.
     *
     * Zračno hlajen sistem iz testPotrebnaEnergijaV1 ima pri 19 °C f_hr,pl = 1,4666, zato se
     * E_C poveča s 3,98 na 5,84 kWh, korekcijski faktor EER pa ostane enak.
     */
    public function testBrezRegulacijeHladilneMoci(): void
    {
        $config = json_decode((string)json_encode([
            'id' => 'HLADILNIKOMPRESOR',
            'vrstaHlajenja' => 'zracno',
            'vrstaKompresorja' => 'batni',
            'vrstaRegulacije' => 'onOff',
            'regulacijaHladilneMoci' => false,
            'nazivnaMoc' => 6,
            'EER' => 4,
            'TizhodnegaZraka' => 19,
        ]));

        $generator = new HladilniKompresor($config);

        $generator->toplotneIzgube($this->letneZahteve(), null, $this->cona(), $this->okolje());

        $expected = [0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 2.87, 2.87, 0.0, 0.0, 0.0, 0.0];
        $this->assertEquals($expected, array_map(fn($el) => round($el, 2), $generator->korekcijskiFaktorEER));

        $expected = [0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 5.84, 6.02, 0.00, 0.00, 0.00, 0.00];
        $this->assertEquals($expected, array_map(fn($el) => round($el, 2), $generator->E_C_gen));
    }

    /**
     * Vodno hlajen sistem brez nazivne moči prenosnika za odvod toplote javi napako.
     */
    public function testManjkajocaMocPrenosnikaOdvodaToplote(): void
    {
        $config = $this->vodnoHlajenConfig();
        unset($config->nazivnaMocPrenosnikaOdvodaToplote);

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('prenosnika za odvod toplote');

        new HladilniKompresor($config);
    }

    /**
     * Pri konstantni temperaturi hladilne vode nazivna moč prenosnika ni potrebna.
     */
    public function testKonstantnaTemperaturaBrezMociPrenosnika(): void
    {
        $config = $this->vodnoHlajenConfig(['vrstaRegulacijeTemperatureHladilneVode' => 'konstantna']);
        unset($config->nazivnaMocPrenosnikaOdvodaToplote);

        $generator = new HladilniKompresor($config);
        $generator->toplotneIzgube($this->letneZahteve(), null, $this->cona(), $this->okolje());

        $this->assertEquals(45.0, round($generator->TvstopneHladilneVode[6], 2));
    }

    /**
     * Premajhen prenosnik za odvod toplote: temperatura hladilne vode zraste nad območje
     * veljavnosti polinoma f_hr,pl (suhi prenosnik 50 °C), kjer bi ta postal negativen in
     * bi izračun dal negativno potrebno energijo. Namesto tega se javi razumljiva napaka.
     */
    public function testPremajhenPrenosnikOdvodaToplote(): void
    {
        $generator = new HladilniKompresor($this->vodnoHlajenConfig([
            'vrstaKompresorja' => 'spiralni',
            'nazivnaMocPrenosnikaOdvodaToplote' => 0.5,
        ]));

        $this->expectException(\Exception::class);
        $this->expectExceptionMessage('presega območje veljavnosti');

        $generator->toplotneIzgube($this->letneZahteve(), null, $this->cona(), $this->okolje());
    }

    /**
     * Tesno dimenzioniran prenosnik znotraj območja veljavnosti se še izračuna.
     */
    public function testTesnoDimenzioniranPrenosnikOdvodaToplote(): void
    {
        $generator = new HladilniKompresor($this->vodnoHlajenConfig([
            'vrstaKompresorja' => 'spiralni',
            'nazivnaMocPrenosnikaOdvodaToplote' => 2.0,
        ]));

        $generator->toplotneIzgube($this->letneZahteve(), null, $this->cona(), $this->okolje());

        $this->assertGreaterThan(0, $generator->E_C_gen[6]);
        $this->assertLessThan(50.0, $generator->TvstopneHladilneVode[6]);
    }

    /**
     * Zelo majhna obremenitev: f_C,pl pade pod 0,05, zato je f_C,pl,k = 1 (kot v orodju PURES 3).
     *
     * Pred popravkom je zaokrožitev dala indeks -1 in izračun je javil napako
     * "Kombinacija kompresor/regulacija ne obstaja.".
     */
    public function testMajhnaObremenitevFCpl(): void
    {
        $cona = new \stdClass();
        $cona->energijaHlajenje = [0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 5.0, 0.0, 0.0, 0.0, 0.0, 0.0];
        $cona->energijaRazvlazevanje = array_fill(0, 12, 0.0);
        $cona->notranjaTHlajenje = 26.0;

        $letneZahteve = [0.0, 0.0, 0.0, 0.0, 0.0, 0.0, 5.0, 0.0, 0.0, 0.0, 0.0, 0.0];

        // f_C,pl = 5 / 31 / 6 = 0,0269
        $config = json_decode((string)json_encode([
            'id' => 'HLADILNIKOMPRESOR',
            'vrstaHlajenja' => 'zracno',
            'vrstaKompresorja' => 'batni',
            'vrstaRegulacije' => 'onOff',
            'nazivnaMoc' => 6,
            'EER' => 4,
            'TizhodnegaZraka' => 19,
        ]));

        $generator = new HladilniKompresor($config);
        $generator->toplotneIzgube($letneZahteve, null, $cona, $this->okolje());

        $this->assertEquals(0.3, round($generator->E_C_gen[6], 2));
    }

    /**
     * Koeficienti polinoma f_hr,pl (orodje PURES 3, list C <n>, vrstice 164-170).
     */
    public function testFaktorA(): void
    {
        $zracno = VrstaHlajenjaHladilnegaSistema::ZracnoHlajen;
        $vodno = VrstaHlajenjaHladilnegaSistema::VodnoHlajen;
        $suhi = VrstaOdvodaToplote::SuhiPrenosnik;
        $stolp = VrstaOdvodaToplote::VodniHladilniStolp;

        // zracno hlajen: batni + spiralni, nato vijacni + turbinski
        $this->assertEquals([2.64, -0.07753, 0.00083], VrstaHladilnegaKompresorja::Batni->faktorA($zracno));
        $this->assertEquals([2.64, -0.07753, 0.00083], VrstaHladilnegaKompresorja::Spiralni->faktorA($zracno));
        $this->assertEquals([2.91, -0.08224, 0.00071], VrstaHladilnegaKompresorja::Vijacni->faktorA($zracno));
        $this->assertEquals([2.91, -0.08224, 0.00071], VrstaHladilnegaKompresorja::Turbinski->faktorA($zracno));

        // suhi prenosnik: batni + turbinski, nato spiralni + vijacni
        $this->assertEquals([2.1181, -0.0249, 0.0], VrstaHladilnegaKompresorja::Batni->faktorA($vodno, $suhi));
        $this->assertEquals([3.1851, -0.0486, 0.0], VrstaHladilnegaKompresorja::Spiralni->faktorA($vodno, $suhi));
        $this->assertEquals([3.1851, -0.0486, 0.0], VrstaHladilnegaKompresorja::Vijacni->faktorA($vodno, $suhi));
        $this->assertEquals([2.1181, -0.0249, 0.0], VrstaHladilnegaKompresorja::Turbinski->faktorA($vodno, $suhi));

        // vodni hladilni stolp: en nabor za vse vrste kompresorja
        foreach (VrstaHladilnegaKompresorja::cases() as $kompresor) {
            $this->assertEquals([2.0164, -0.0307, 0.0], $kompresor->faktorA($vodno, $stolp));
        }

        // privzeti nacin odvoda toplote je suhi prenosnik
        $this->assertEquals(
            VrstaHladilnegaKompresorja::Batni->faktorA($vodno, $suhi),
            VrstaHladilnegaKompresorja::Batni->faktorA($vodno)
        );
    }

    /**
     * faktorA() ima vnos za vse kombinacije vrste hlajenja, odvoda toplote in vrste kompresorja.
     */
    public function testFaktorAZaVseKombinacije(): void
    {
        foreach (VrstaHlajenjaHladilnegaSistema::cases() as $vrstaHlajenja) {
            foreach (VrstaOdvodaToplote::cases() as $vrstaOdvoda) {
                foreach (VrstaHladilnegaKompresorja::cases() as $vrstaKompresorja) {
                    $a = $vrstaKompresorja->faktorA($vrstaHlajenja, $vrstaOdvoda);

                    $this->assertCount(3, $a, sprintf(
                        'faktorA(%s, %s) za %s',
                        $vrstaHlajenja->value,
                        $vrstaOdvoda->value,
                        $vrstaKompresorja->value
                    ));
                }
            }
        }
    }
}

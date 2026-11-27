<?php
declare(strict_types=1);

namespace App\Test\Pures;

use App\Calc\GF\Stavbe\ManjzahtevnaStavba;
use PHPUnit\Framework\TestCase;

/**
 * PURES-3, 12. člen, 4. odstavek: povprečna letna učinkovitost sistema za proizvodnjo in oskrbo
 * s toploto v stavbi ηH,W,C,an. V kazalnik se šteje koristna toplota za ogrevanje in pripravo TSV
 * (TSG-1-004:2022, pojem 46), vsaka enkrat na cono, kompresorsko hlajenje pa ne.
 */
final class PovprecnaUcinkovitostOgrHlaTsvTest extends TestCase
{
    /**
     * @param array<int, \stdClass> $sistemi Izvoženi TSS sistemi
     * @param array<string, float> $koristnaToplota Koristna toplota cone po namenih
     * @return \App\Calc\GF\Stavbe\ManjzahtevnaStavba
     */
    private function stavba(array $sistemi, array $koristnaToplota = []): ManjzahtevnaStavba
    {
        $config = (object)[
            'naziv' => 'Test', 'lokacija' => '', 'KO' => '', 'parcele' => [],
            'koordinate' => (object)['X' => 100000, 'Y' => 460000], 'klasifikacija' => '12510',
            'tip' => 'nova', 'vrsta' => 'manjzahtevna', 'javna' => false,
        ];
        $stavba = new ManjzahtevnaStavba($config, 2026);

        $ogrevanje = $koristnaToplota['ogrevanje'] ?? 10000.0;
        $tsv = $koristnaToplota['tsv'] ?? 2000.0;
        $hlajenje = $koristnaToplota['hlajenje'] ?? 1000.0;

        $stavba->ogrevanaPovrsina = 100;
        $stavba->povrsinaOvoja = 300;
        $stavba->skupnaEnergijaOgrevanje = $ogrevanje;
        $stavba->skupnaEnergijaTSV = $tsv;
        $stavba->skupnaEnergijaHlajenje = $hlajenje;
        $stavba->cone = [(object)[
            'id' => 'Cona1',
            'skupnaEnergijaOgrevanje' => $ogrevanje,
            'skupnaEnergijaTSV' => $tsv,
            'skupnaEnergijaHlajenje' => $hlajenje,
        ]];
        $stavba->sistemi = $sistemi;
        $stavba->analizaTSS();

        return $stavba;
    }

    /**
     * @param array<string, mixed> $lastnosti Lastnosti, ki prepišejo privzete
     * @return \stdClass
     */
    private function sistem(array $lastnosti = []): \stdClass
    {
        return (object)array_merge([
            'id' => 'S1',
            'idCone' => 'Cona1',
            'tss' => 'oht',
            'jeOgrevalniSistem' => true,
            'energent' => 'elektrika',
            'ogrevanje' => (object)['energijaPoEnergentih' => (object)[]],
            'minLetnaUcinkovitostOgrHlaTsv' => 0.5,
            'koristnaToplotaOgrHlaTsv' => 10000.0,
            'utezenaDovedenaEnergijaOgrHlaTsv' => 10000.0,
            'energijaPoEnergentih' => (object)['elektrika' => 4000.0],
        ], $lastnosti);
    }

    public function testEnSistemZaOgrevanjeInTsv(): void
    {
        $stavba = $this->stavba([$this->sistem([
            'tsv' => (object)['energijaPoEnergentih' => (object)[]],
            'utezenaDovedenaEnergijaOgrHlaTsv' => 20000.0,
        ])]);

        // (10000 + 2000) / 20000
        $this->assertSame(0.6, round($stavba->letnaUcinkovitostOgrHlaTsv, 6));
        $this->assertSame(0.5, $stavba->minLetnaUcinkovitostOgrHlaTsv);
    }

    public function testKoristnaToplotaSeNeStejeDvakrat(): void
    {
        $stavba = $this->stavba([
            $this->sistem(['id' => 'Kotel', 'tsv' => (object)['energijaPoEnergentih' => (object)[]], 'energent' => 'zemeljskiPlin',
                'minLetnaUcinkovitostOgrHlaTsv' => 0.7, 'utezenaDovedenaEnergijaOgrHlaTsv' => 10000.0,
                'energijaPoEnergentih' => (object)['zemeljskiPlin' => 10000.0]]),
            $this->sistem(['id' => 'Solar', 'ogrevanje' => null, 'tsv' => (object)['energijaPoEnergentih' => (object)[]],
                'energent' => 'sonce', 'minLetnaUcinkovitostOgrHlaTsv' => 0.7,
                'utezenaDovedenaEnergijaOgrHlaTsv' => 5000.0,
                'energijaPoEnergentih' => (object)['sonce' => 5000.0]]),
        ]);

        // koristna toplota ostane 10000 + 2000, ne 10000 + 2 x 2000
        $this->assertSame(0.8, round($stavba->letnaUcinkovitostOgrHlaTsv, 6));
        // najstrožja meja med vključenimi sistemi
        $this->assertSame(0.7, $stavba->minLetnaUcinkovitostOgrHlaTsv);
    }

    public function testHlajenjeNeSodiVKazalnik(): void
    {
        // sistem z ogrevanjem, TSV in hlajenjem: utežena energija sistema ne vsebuje hlajenja,
        // energijaPoEnergentih pa ga - kazalnik mora uporabiti prvo
        $stavba = $this->stavba([$this->sistem([
            'tsv' => (object)['energijaPoEnergentih' => (object)[]],
            'hlajenje' => (object)['energijaPoEnergentih' => (object)[]],
            'utezenaDovedenaEnergijaOgrHlaTsv' => 20000.0,
            'energijaPoEnergentih' => (object)['elektrika' => 12000.0],
        ])]);

        $this->assertSame(0.6, round($stavba->letnaUcinkovitostOgrHlaTsv, 6));
    }

    public function testHladilniSistemSeNeUposteva(): void
    {
        $stavba = $this->stavba([$this->sistem([
            'id' => 'Hlajenje',
            'jeOgrevalniSistem' => false,
            'ogrevanje' => null,
            'hlajenje' => (object)['energijaPoEnergentih' => (object)[]],
            'koristnaToplotaOgrHlaTsv' => 0.0,
            'utezenaDovedenaEnergijaOgrHlaTsv' => 0.0,
        ])]);

        $this->assertSame(0.0, $stavba->letnaUcinkovitostOgrHlaTsv);
        $this->assertSame(0.0, $stavba->minLetnaUcinkovitostOgrHlaTsv);
    }
}

<?php
declare(strict_types=1);

namespace App\Test\Pures;

use App\Calc\GF\Cone\Cona;
use App\Calc\GF\Cone\KlasifikacijeCone\KlasifikacijaConeFactory;
use App\Lib\Calc;
use PHPUnit\Framework\TestCase;

/**
 * Projektna dnevna količina TSV (TSV->projektnaDnevnaKolicina) povozi normativ TSG-1-004.
 */
final class ProjektnaTSVTest extends TestCase
{
    private function cona(string $klasifikacija, \stdClass $tsv): Cona
    {
        $reflect = new \ReflectionClass(Cona::class);
        /** @var \App\Calc\GF\Cone\Cona $cona */
        $cona = $reflect->newInstanceWithoutConstructor();
        $reflect->getProperty('klasifikacijaCone')->setValue($cona, KlasifikacijaConeFactory::create($klasifikacija));
        $cona->ogrevanaPovrsina = 466.3;
        $cona->TSV = $tsv;

        return $cona;
    }

    public function testProjektnaKolicinaPovoziNormativIndustrijske(): void
    {
        // 10 l/dan pri 50/10 °C, 5 dni na teden
        $cona = $this->cona('In-1', (object)[
            'steviloOseb' => 5, 'projektnaDnevnaKolicina' => 10, 'toplaVodaT' => 50, 'dniUporabeNaTeden' => 5,
        ]);
        $cona->izracunTSV();

        $pricakovano = 0;
        foreach (array_keys(Calc::MESECI) as $mesec) {
            $pricakovano += 0.001 * 10 * 4.2 / 3.6 * 40 * Calc::steviloDni($mesec) * 5 / 7;
        }
        $this->assertEqualsWithDelta($pricakovano, $cona->skupnaEnergijaTSV, 1e-9);
        $this->assertEqualsWithDelta(121.67, $cona->skupnaEnergijaTSV, 0.01);
    }

    public function testBrezProjektneKolicineOstaneNormativ(): void
    {
        $cona = $this->cona('In-1', (object)['steviloOseb' => 5]);
        $cona->izracunTSV();

        // TSG tabela 8.11.1, In-1: 1,5 kWh/(os·dan)
        $this->assertEqualsWithDelta(1.5 * 5 * 365, $cona->skupnaEnergijaTSV, 1e-9);
    }

    public function testPrivzeteTemperatureInDniKlasifikacije(): void
    {
        $cona = $this->cona('In-1', (object)['projektnaDnevnaKolicina' => 100]);
        $cona->izracunTSV();

        // privzeto 42/10 °C (KlasifikacijaCone) in 7 dni na teden
        $this->assertEqualsWithDelta(0.001 * 100 * 4.2 / 3.6 * 32 * 365, $cona->skupnaEnergijaTSV, 1e-9);
    }
}

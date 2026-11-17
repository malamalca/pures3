<?php
declare(strict_types=1);

namespace App\Test\Pures;

use App\Calc\GF\Stavbe\ManjzahtevnaStavba;
use PHPUnit\Framework\TestCase;

/**
 * Šesti odstavek 11. člena PURES-3: pri energetsko manj zahtevni stavbi je dovoljena prekoračitev
 * Q'H,nd,dov,kor,an največ 20 %.
 */
final class PrekoracitevQHndTest extends TestCase
{
    private function stavba(float $qHnd, float $dovoljena = 25): ManjzahtevnaStavba
    {
        $config = (object)[
            'naziv' => 'Test', 'lokacija' => '', 'KO' => '', 'parcele' => [],
            'koordinate' => (object)['X' => 100000, 'Y' => 460000], 'klasifikacija' => '12510',
            'tip' => 'nova', 'vrsta' => 'manjzahtevna', 'javna' => false,
        ];
        $stavba = new ManjzahtevnaStavba($config, 2026);
        $stavba->specLetnaToplota = $qHnd;
        $stavba->dovoljenaSpecLetnaToplota = $dovoljena;
        $stavba->najvecjaSpecLetnaToplota = $dovoljena * (1 + ManjzahtevnaStavba::NAJVECJA_PREKORACITEV_QHND);

        return $stavba;
    }

    public function testBrezPrekoracitve(): void
    {
        $stavba = $this->stavba(24.0);
        $this->assertTrue($stavba->prekoracitevQHndDopustna());
        $this->assertSame(1.0, $stavba->Y_Hnd());
    }

    public function testPrekoracitevDo20Odstotkov(): void
    {
        $this->assertTrue($this->stavba(30.0)->prekoracitevQHndDopustna());
        $this->assertTrue($this->stavba(27.5)->prekoracitevQHndDopustna());
        $this->assertSame(1.2, $this->stavba(27.5)->Y_Hnd());
    }

    public function testPrekoracitevNad20Odstotkov(): void
    {
        $this->assertFalse($this->stavba(30.01)->prekoracitevQHndDopustna());
        $this->assertFalse($this->stavba(84.71)->prekoracitevQHndDopustna());
    }

    public function testMejaSeKorigiraZXHnd(): void
    {
        // X_H,nd = 1,4 (celovita obnova, nejavna): Q'H,nd,dov = 35, največ 42
        $this->assertTrue($this->stavba(42.0, 35.0)->prekoracitevQHndDopustna());
        $this->assertFalse($this->stavba(42.1, 35.0)->prekoracitevQHndDopustna());
    }

    public function testIzvozVsebujeZastavico(): void
    {
        $izvoz = $this->stavba(40.0)->export();
        $this->assertFalse($izvoz->prekoracitevQHndDopustna);
        $this->assertEqualsWithDelta(30.0, $izvoz->najvecjaSpecLetnaToplota, 1e-9);
    }
}

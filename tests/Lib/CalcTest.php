<?php
declare(strict_types=1);

namespace App\Test\Lib;

use App\Lib\Calc;
use PHPUnit\Framework\TestCase;

/**
 * App\Lib\CalcTest Test Case
 */
class CalcTest extends TestCase
{
    public function testIzracunajRw()
    {
        $R = [20.4, 16.3, 17.7, 22.6, 22.4, 22.7, 24.8, 26.6, 28.0, 30.5, 31.8, 32.5, 33.4, 33.0, 31.0, 25.5];

        $Rw = Calc::Rw($R);

        $this->assertEquals(30, $Rw);
    }

    public function testIzracunajC()
    {
        $R = [20.4, 16.3, 17.7, 22.6, 22.4, 22.7, 24.8, 26.6, 28.0, 30.5, 31.8, 32.5, 33.4, 33.0, 31.0, 25.5];

        $C = Calc::C($R);

        $this->assertEquals(-2, $C);
    }

    public function testIzracunajCtr()
    {
        $R = [20.4, 16.3, 17.7, 22.6, 22.4, 22.7, 24.8, 26.6, 28.0, 30.5, 31.8, 32.5, 33.4, 33.0, 31.0, 25.5];

        $Ctr = Calc::Ctr($R);

        $this->assertEquals(-3, $Ctr);
    }

    /**
     * Vrednotenje po ključih frekvenc: spekter 50 Hz do 5000 Hz da enak Rw, C in Ctr kot 16 terc
     * 100 Hz do 3150 Hz; vrstni red ključev ni pomemben; manjkajoča terca vrednotenja vrne -1.
     */
    public function testVrednotenjePoKljucih()
    {
        $R = [20.4, 16.3, 17.7, 22.6, 22.4, 22.7, 24.8, 26.6, 28.0, 30.5, 31.8, 32.5, 33.4, 33.0, 31.0, 25.5];
        $poKljucih = array_combine(Calc::FREKVENCE_TERCE, $R);
        $siroko = [50 => 5.0, 63 => 6.0, 80 => 7.0] + $poKljucih + [4000 => 90.0, 5000 => 95.0];
        $premesano = array_reverse($siroko, true);

        foreach ([$poKljucih, $siroko, $premesano] as $spekter) {
            $this->assertEquals(30, Calc::Rw($spekter));
            $this->assertEquals(-2, Calc::C($spekter));
            $this->assertEquals(-3, Calc::Ctr($spekter));
        }

        unset($siroko[500]);
        $this->assertEquals(-1, Calc::Rw($siroko));
        $this->assertNull(Calc::terceVrednotenja($siroko));
    }
}

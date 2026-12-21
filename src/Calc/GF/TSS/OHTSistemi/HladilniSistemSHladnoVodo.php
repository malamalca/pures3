<?php
declare(strict_types=1);

namespace App\Calc\GF\TSS\OHTSistemi;

use App\Lib\Calc;

class HladilniSistemSHladnoVodo extends OHTSistem
{
    public bool $jeOgrevalniSistem = false;

    /**
     * @inheritDoc
     */
    public function standardnaMoc($cona, $okolje): float
    {
        return $this->generatorji[0]->nazivnaMoc;
    }

    /**
     * @inheritDoc
     */
    public function steviloUrDelovanja($mesec, $cona, $okolje): float
    {
        $stDni = Calc::steviloDni($mesec);
        $stUr = 24 * $stDni;

        // Excel, list C, I107: ure se računajo le, kadar je QC,nd + QDHU,nd * I101 > 0, in sicer od te
        // energije, povečane za izgube končnih prenosnikov in razvoda
        $potrebnaEnergija = $this->energijaHlajenjaZaGenerator($cona, $mesec);
        if ($potrebnaEnergija <= 0) {
            return 0.0;
        }
        $potrebnaEnergija = $this->energijaZaUreDelovanjaHlajenja[$mesec] ?? $potrebnaEnergija;

        // I109: največ 24 ur na dan
        $ret = self::urDelovanjaHlajenjaNaDan(
            (float)$potrebnaEnergija,
            $mesec,
            $this->standardnaMoc($cona, $okolje)
        ) * $stDni;

        return $ret;
    }
}

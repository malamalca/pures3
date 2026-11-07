<?php
declare(strict_types=1);

namespace App\Calc\GF\TSS\OHTSistemi;

use App\Lib\Calc;

class ToplovodniOHTSistem extends OHTSistem
{
    /**
     * Standardna moč sistema ogrevanja: manjša od projektne moči in nazivne moči generatorjev ogrevanja
     * (Excel, list H, `BE210 = MIN(E9; projektna moč)`). Kadar nazivna moč kakšnega generatorja ni podana,
     * velja projektna moč.
     *
     * @param \stdClass $cona Podatki cone
     * @param \stdClass $okolje Podatki okolja
     * @return float
     */
    public function standardnaMoc($cona, $okolje): float
    {
        $standardnaMoc = ($cona->specTransmisijskeIzgube + $cona->specVentilacijskeIzgube) *
            ($cona->notranjaTOgrevanje - $okolje->projektnaZunanjaT) / 1000;

        if (!isset($this->ogrevanje)) {
            return $standardnaMoc;
        }

        $nazivnaMoc = 0.0;
        foreach ($this->ogrevanje->generatorji as $generatorId) {
            $generator = array_first_callback($this->generatorji, fn($g) => $g->id == $generatorId);
            if (!$generator || empty($generator->nazivnaMoc)) {
                return $standardnaMoc;
            }
            $nazivnaMoc += $generator->nazivnaMoc;
        }

        return $nazivnaMoc > 0 ? min($standardnaMoc, $nazivnaMoc) : $standardnaMoc;
    }

    /**
     * @inheritDoc
     */
    public function steviloUrDelovanja($mesec, $cona, $okolje): float
    {
        $stDni = Calc::steviloDni($mesec);
        $stUr = 24 * $stDni;

        // betaH - Izračun povprečnih obremenitev podsistemov
        $povprecnaObremenitev = $cona->energijaOgrevanje[$mesec] / ($this->standardnaMoc($cona, $okolje) * $stUr);

        $ret = $stUr * ($povprecnaObremenitev > 0.05 ? 1 : $povprecnaObremenitev / 0.05);

        return $ret;
    }
}

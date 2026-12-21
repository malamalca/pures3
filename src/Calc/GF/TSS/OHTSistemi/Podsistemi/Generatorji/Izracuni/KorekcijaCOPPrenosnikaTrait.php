<?php
declare(strict_types=1);

namespace App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\Izracuni;

use App\Calc\GF\TSS\OHTSistemi\Podsistemi\KoncniPrenosniki\KoncniPrenosnik;

/**
 * Korekcijski faktor COP toplotne črpalke glede na končni prenosnik ogrevanja (ft,TČ)
 */
trait KorekcijaCOPPrenosnikaTrait
{
    /**
     * Prvi končni prenosnik ogrevanja v sistemu (Excel pozna samo enega)
     *
     * @param \App\Calc\GF\TSS\OHTSistemi\OHTSistem $sistem Podatki sistema
     * @return \App\Calc\GF\TSS\OHTSistemi\Podsistemi\KoncniPrenosniki\KoncniPrenosnik|null
     */
    protected function prenosnikOgrevanja($sistem): ?KoncniPrenosnik
    {
        foreach ($sistem->ogrevanje->prenosniki ?? [] as $prenosnikId) {
            foreach ($sistem->koncniPrenosniki as $prenosnik) {
                if ($prenosnik->id == $prenosnikId) {
                    return $prenosnik;
                }
            }
        }

        return null;
    }

    /**
     * Korekcijski faktor COP za prenosnik ogrevanja; pri TSV 1, kadar prenosnika ni, 0,985
     *
     * @param \App\Calc\GF\TSS\OHTSistemi\OHTSistem $sistem Podatki sistema
     * @param string $namen Namen (ogrevanje, tsv)
     * @param float $faktorObremenitve Faktor obremenitve toplotne črpalke FC (del polne moči, 0 do 1)
     * @return float
     */
    protected function faktorCOPPrenosnika($sistem, string $namen, float $faktorObremenitve): float
    {
        if ($namen == 'tsv') {
            return 1;
        }

        $prenosnik = $this->prenosnikOgrevanja($sistem);

        return $prenosnik ? $prenosnik->faktorCOPToplotneCrpalke($faktorObremenitve) : 0.985;
    }
}

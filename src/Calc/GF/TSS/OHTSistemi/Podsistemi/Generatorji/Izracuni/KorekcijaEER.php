<?php
declare(strict_types=1);

namespace App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\Izracuni;

use App\Lib\Calc;

final class KorekcijaEER
{
    /**
     * Izračuna razmerje med dejanskim in nazivnim hladilnim številom. Temperature so v °C.
     *
     * @param int $mesec Indeks meseca
     * @param float $eer Nazivno hladilno število
     * @param float $uparjanje Temperatura uparjanja
     * @param float $kondenzacija Temperatura kondenzacije
     * @param float $nazivnoUparjanje Nazivna temperatura uparjanja
     * @param float $nazivnaKondenzacija Nazivna temperatura kondenzacije
     * @return float
     */
    public static function faktor(
        int $mesec,
        float $eer,
        float $uparjanje,
        float $kondenzacija,
        float $nazivnoUparjanje,
        float $nazivnaKondenzacija
    ): float {
        $razlika = $kondenzacija - $uparjanje;
        $nazivnaRazlika = $nazivnaKondenzacija - $nazivnoUparjanje;
        $faktor = $razlika > 0 && $nazivnoUparjanje > -273.15
            ? (273.15 + $uparjanje) / $razlika * $nazivnaRazlika / (273.15 + $nazivnoUparjanje)
            : 0;
        if ($faktor <= 0 || !is_finite($faktor) || $eer <= 0 || !is_finite($eer)) {
            throw new \DomainException(sprintf(
                'Nedopustna korekcija EER za mesec %s (temperaturna razlika %.2f K).',
                Calc::MESECI[$mesec],
                $razlika
            ));
        }

        return $faktor;
    }
}

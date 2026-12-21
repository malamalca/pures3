<?php
declare(strict_types=1);

namespace App\Calc\GF\Stavbe;

use stdClass;

/** Primerjave vedno uporabljajo nezaokrožene vrednosti. */
final class MerilaStavbe
{
    /**
     * Določi mejo korigirane specifične primarne energije glede na vrsto stavbe.
     *
     * @param \stdClass $stavba Podatki obravnavane stavbe
     * @param \stdClass|null $referenca Podatki referenčne stavbe pri zahtevni stavbi
     * @return float|null
     */
    public static function mejaEnergije(stdClass $stavba, ?stdClass $referenca): ?float
    {
        return match ($stavba->vrsta) {
            'zahtevna' => $referenca?->korigiranaSpecificnaPrimarnaEnergija,
            'manjzahtevna' => $stavba->dovoljenaKorigiranaSpecificnaPrimarnaEnergija,
            default => null,
        };
    }

    /**
     * Preveri izpolnjevanje meril za skoraj ničenergijsko stavbo.
     *
     * @param \stdClass $stavba Podatki obravnavane stavbe
     * @param \stdClass|null $referenca Podatki referenčne stavbe pri zahtevni stavbi
     * @return \stdClass
     */
    public static function snes(stdClass $stavba, ?stdClass $referenca): stdClass
    {
        $meja = self::mejaEnergije($stavba, $referenca);
        if ($meja === null) {
            throw new \DomainException('Za presojo sNES manjka mejna vrednost primarne energije.');
        }
        $zahtevna = $stavba->vrsta === 'zahtevna';

        return (object)[
            'specificna' => $stavba->specificnaPrimarnaEnergija,
            'korigirana' => $stavba->korigiranaSpecificnaPrimarnaEnergija,
            'meja' => $meja,
            'mejaOznaka' => $zahtevna ? 'Ptot,ref,kor,an' : '',
            // Pri manj zahtevni stavbi nad 20 % prekoračitve Q'H,nd kompenzacija ni dopustna.
            'energijaUstreza' => $stavba->korigiranaSpecificnaPrimarnaEnergija <= $meja &&
                ($zahtevna || ($stavba->prekoracitevQHndDopustna ?? true)),
            'rove' => $stavba->ROVE,
            'roveUstreza' => $stavba->ROVE >= $stavba->minROVE,
            'co2' => $stavba->izpustCO2,
            'co2Ustreza' => $zahtevna && $stavba->izpustCO2 < $referenca->izpustCO2,
        ];
    }

    /**
     * Primerja specifični koeficient transmisijskih izgub s prilagojeno mejo.
     *
     * @param \stdClass $element Podatki o transmisijskih izgubah
     * @param float $faktor Faktor prilagoditve dovoljenega koeficienta
     * @return \stdClass
     */
    public static function transmisija(stdClass $element, float $faktor): stdClass
    {
        $meja = $element->dovoljenSpecKoeficientTransmisijskihIzgub * $faktor;

        return (object)['meja' => $meja, 'ustreza' => $element->specKoeficientTransmisijskihIzgub <= $meja];
    }
}

<?php
declare(strict_types=1);

namespace App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\Izbire;

/**
 * Način odvoda toplote s kondenzatorja pri vodno hlajenem hladilnem sistemu
 * (orodje PURES 3, list C <n>, izbira E12).
 */
enum VrstaOdvodaToplote: string
{
    use \App\Lib\Traits\GetOrdinalTrait;

    case SuhiPrenosnik = 'suhiPrenosnik';
    case VodniHladilniStolp = 'vodniHladilniStolp';

    /**
     * Friendly name
     *
     * @return string
     */
    public function toString()
    {
        $lookup = [
            'Odvod toplote s suhim prenosnikom',
            'Odvod toplote z vodnim hladilnim stolpom',
        ];

        return $lookup[$this->getOrdinal()];
    }

    /**
     * Računska temperatura hladilne vode na vstopu v kondenzator ϑC,wat,hr,in,ref
     *
     * Privzeta vrednost, kadar dejanska temperatura ni vnesena. Orodje PURES 3 ima
     * 45 °C za suhi prenosnik in 33 °C za vodni hladilni stolp.
     *
     * @return float
     */
    // phpcs:ignore
    public function TvstopneHladilneVode()
    {
        $ret = [45.0, 33.0];

        return $ret[$this->getOrdinal()];
    }

    /**
     * Izkoristek prenosnika za odvod toplote
     *
     * Suhi prenosnik ima konstanten izkoristek, vodni hladilni stolp pa je odvisen od
     * temperature mokrega termometra (orodje PURES 3, list C <n>, vrstica 133).
     *
     * @param float $TmokregaTermometra Temperatura mokrega termometra (°C)
     * @return float
     */
    public function izkoristek($TmokregaTermometra)
    {
        return $this == self::SuhiPrenosnik ? 0.417 : 0.444 + 0.0048 * $TmokregaTermometra;
    }

    /**
     * Temperatura ponora toplote: suhi prenosnik odvaja v zrak po suhem termometru,
     * vodni hladilni stolp pa po mokrem (orodje PURES 3, list C <n>, vrstica 132).
     *
     * @param float $zunanjaT Zunanja temperatura (°C)
     * @param float $TmokregaTermometra Temperatura mokrega termometra (°C)
     * @return float
     */
    // phpcs:ignore
    public function TponoraToplote($zunanjaT, $TmokregaTermometra)
    {
        return $this == self::SuhiPrenosnik ? $zunanjaT : $TmokregaTermometra;
    }

    /**
     * Računska temperatura hladilne vode na izstopu iz prenosnika ϑC,wat,hr,out,ref
     *
     * @return float
     */
    // phpcs:ignore
    public function TizstopneHladilneVode()
    {
        $ret = [40.0, 27.0];

        return $ret[$this->getOrdinal()];
    }
}

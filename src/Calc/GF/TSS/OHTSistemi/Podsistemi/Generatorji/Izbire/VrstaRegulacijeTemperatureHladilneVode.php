<?php
declare(strict_types=1);

namespace App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\Izbire;

/**
 * Regulacija temperature hladilne vode pri vodno hlajenem hladilnem sistemu
 * (orodje PURES 3, list C <n>, izbira E13).
 */
enum VrstaRegulacijeTemperatureHladilneVode: string
{
    use \App\Lib\Traits\GetOrdinalTrait;

    case BrezRegulacije = 'brezRegulacije';
    case KonstantnaTemperatura = 'konstantna';
    case SpremenljivaTemperatura = 'spremenljiva';

    /**
     * Friendly name
     *
     * @return string
     */
    public function toString()
    {
        $lookup = [
            'Brez regulacije',
            'Konstantna temperatura hladilne vode',
            'Spremenljiva temperatura hladilne vode',
        ];

        return $lookup[$this->getOrdinal()];
    }

    /**
     * f_hr,PL,el - faktor delne obremenitve prenosnika za odvod toplote
     *
     * @param \App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\Izbire\VrstaOdvodaToplote $vrstaOdvodaToplote Način odvoda toplote
     * @return float
     */
    public function faktorDelneObremenitve(VrstaOdvodaToplote $vrstaOdvodaToplote)
    {
        $suhi = $vrstaOdvodaToplote == VrstaOdvodaToplote::SuhiPrenosnik;

        $ret = [
            [1.0, 1.0],
            [0.1, 0.1],
            [0.45, 0.8],
        ];

        return $ret[$this->getOrdinal()][$suhi ? 0 : 1];
    }
}

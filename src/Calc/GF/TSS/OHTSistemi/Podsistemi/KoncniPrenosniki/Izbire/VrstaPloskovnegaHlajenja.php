<?php
declare(strict_types=1);

namespace App\Calc\GF\TSS\OHTSistemi\Podsistemi\KoncniPrenosniki\Izbire;

enum VrstaPloskovnegaHlajenja: string
{
    use \App\Lib\Traits\GetOrdinalTrait;

    case Talno = 'talno';
    case Stensko = 'stensko';
    case Stropno = 'stropno';

    /**
     * Friendly name
     *
     * @return string
     */
    public function toString()
    {
        $lookup = [
            'Podno hlajenje',
            'Stensko hlajenje',
            'Stropno hlajenje',
        ];

        return $lookup[$this->getOrdinal()];
    }

    /**
     * Δθstr - temperaturna razlika zaradi stratifikacije (K); Excel, list C, AB209:AB211
     *
     * @return float
     */
    public function deltaTStr(): float
    {
        $lookup = [-0.7, -0.4, 0.0];

        return $lookup[$this->getOrdinal()];
    }

    /**
     * Δθemb - temperaturna razlika zaradi dodatnih izgub vgrajenih prenosnikov (K); Excel, list C, AC209:AC211
     *
     * @return float
     */
    public function deltaTEmb(): float
    {
        $lookup = [-0.7, -0.4, -0.2];

        return $lookup[$this->getOrdinal()];
    }
}

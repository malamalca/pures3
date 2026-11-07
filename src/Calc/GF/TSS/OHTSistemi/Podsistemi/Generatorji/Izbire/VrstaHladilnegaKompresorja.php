<?php
declare(strict_types=1);

namespace App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\Izbire;

enum VrstaHladilnegaKompresorja: string
{
    use \App\Lib\Traits\GetOrdinalTrait;

    case Batni = 'batni';
    case Spiralni = 'spiralni';
    case Vijacni = 'vijacni';
    case Turbinski = 'turbinski';

    /**
     * Friendly name
     *
     * @return string
     */
    public function toString()
    {
        $lookup = [
            'Batni kompresor',
            'Spiralni kompresor',
            'Vijačni kompresor',
            'Turbinski kompresor',
        ];

        return $lookup[$this->getOrdinal()];
    }

    /**
     * a0, a1, a2 za izračun f_hr,pl
     *
     * Koeficienti polinoma f_hr,pl = a0 + a1·ϑ + a2·ϑ². Pri zračno hlajenem sistemu je ϑ
     * temperatura zraka okoli kondenzatorja, pri vodno hlajenem pa temperatura hladilne vode
     * na vstopu v kondenzator (orodje PURES 3, list C <n>, vrstici 118 in 120).
     *
     * Pri zračnem hlajenju sta skupini batni+spiralni in vijačni+turbinski, pri suhem
     * prenosniku pa batni+turbinski in spiralni+vijačni; vodni hladilni stolp ima en nabor
     * za vse vrste kompresorja.
     *
     * @param \App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\Izbire\VrstaHlajenjaHladilnegaSistema $vrstaSistema Vrsta sistema
     * @param \App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\Izbire\VrstaOdvodaToplote|null $vrstaOdvodaToplote Način odvoda toplote (samo vodno hlajen sistem)
     * @return array
     */
    public function faktorA(
        VrstaHlajenjaHladilnegaSistema $vrstaSistema,
        ?VrstaOdvodaToplote $vrstaOdvodaToplote = null
    ) {
        if ($vrstaSistema == VrstaHlajenjaHladilnegaSistema::ZracnoHlajen) {
            $ret = [
                0 => [2.64, -0.07753, 0.00083],
                1 => [2.64, -0.07753, 0.00083],
                2 => [2.91, -0.08224, 0.00071],
                3 => [2.91, -0.08224, 0.00071],
            ];

            return $ret[$this->getOrdinal()];
        }

        $vrstaOdvodaToplote ??= VrstaOdvodaToplote::SuhiPrenosnik;

        if ($vrstaOdvodaToplote == VrstaOdvodaToplote::VodniHladilniStolp) {
            return [2.0164, -0.0307, 0.0];
        }

        // suhi prenosnik
        $ret = [
            0 => [2.1181, -0.0249, 0.0],
            1 => [3.1851, -0.0486, 0.0],
            2 => [3.1851, -0.0486, 0.0],
            3 => [2.1181, -0.0249, 0.0],
        ];

        return $ret[$this->getOrdinal()];
    }

    /**
     * Območje veljavnosti polinoma f_hr,pl: [min ϑ, max ϑ] v °C
     *
     * @param \App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\Izbire\VrstaHlajenjaHladilnegaSistema $vrstaSistema Vrsta sistema
     * @param \App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\Izbire\VrstaOdvodaToplote|null $vrstaOdvodaToplote Način odvoda toplote (samo vodno hlajen sistem)
     * @return array
     */
    public function obmocjeVeljavnostiFaktorA(
        VrstaHlajenjaHladilnegaSistema $vrstaSistema,
        ?VrstaOdvodaToplote $vrstaOdvodaToplote = null
    ) {
        if ($vrstaSistema == VrstaHlajenjaHladilnegaSistema::ZracnoHlajen) {
            return [12.0, 35.0];
        }

        $vrstaOdvodaToplote ??= VrstaOdvodaToplote::SuhiPrenosnik;

        return $vrstaOdvodaToplote == VrstaOdvodaToplote::VodniHladilniStolp ? [20.0, 40.0] : [20.0, 50.0];
    }
}

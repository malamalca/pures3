<?php
declare(strict_types=1);

namespace App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\Izbire;

enum TipPlinskiKotel: string
{
    use \App\Lib\Traits\GetOrdinalTrait;

    case StandardniVentilatorski = 'standardniVentilatorski';
    case StandardniAtmosferski = 'standardniAtmosferski';
    case StandardniAtmosferskiNad250kW = 'standardniAtmosferskiNad250kW';
    case NizkotemperaturniSpecialniAtmosferski = 'nizkotemperaturniSpecialniAtmosferski';
    case NizkotemperaturniVentilatorski = 'nizkotemperaturniVentilatorski';
    case Kondenzacijski = 'kondenzacijski';
    // sodobni kondenzacijski kotel (od 1999): EN 15316-4-1:2008, tabela B.1; pri TSV (94 + ...) namesto (91 + ...)
    case KondenzacijskiSodobni = 'kondenzacijskiSodobni';

    /**
     * Friendly name
     *
     * @return string
     */
    public function toString()
    {
        $lookup = [
            'Standardni kotel z ventilatorskim gorilnikom',
            'Standardni kotel z atmosferskim gorilnikom',
            'Standardni kotel z atmosferskim gorilnikom nad 250 kW',
            'Nizkotemperaturni specialni kotel z atmosferskim gorilnikom',
            'Nizkotemperaturni kotel z ventilatorskim gorilnikom',
            'Kondenzacijski kotel',
            'Kondenzacijski kotel, sodobni (po 1999)',
        ];

        return $lookup[$this->getOrdinal()];
    }

    /**
     * Temperaturna omejitev T_h,g,min [°C]
     * Tabela 13
     *
     * @return float
     */
    public function temperaturnaOmejitev()
    {
        $t = [45, 45, 45, 35, 35, 20, 20];

        return $t[$this->getOrdinal()];
    }

    /**
     * Obremenitev kotla pri testnih pogojih za vmesno obremenitev β_h, g, test, Pint
     * Za enačbo 98
     *
     * @return float
     */
    public function vmesnaObremenitev()
    {
        return 0.3;
    }

    /**
     * Izkoristek pri 100%
     * Tabela 13
     *
     * @param float $nazivnaMoc Nazivna moč kotla v kW
     * @return float
     */
    public function izkoristekPolneObremenitve($nazivnaMoc)
    {
        if ($nazivnaMoc > 400) {
            $nazivnaMoc = 400;
        }

        return match ($this) {
            self::StandardniVentilatorski,
            self::StandardniAtmosferski,
            self::StandardniAtmosferskiNad250kW => (84 + 2 * log10($nazivnaMoc)) / 100,

            self::NizkotemperaturniSpecialniAtmosferski,
            self::NizkotemperaturniVentilatorski => (87.5 + 1.5 * log10($nazivnaMoc)) / 100,

            // (94 + log Pn): EN 15316-4-1:2008, tabela B.1, kondenzacijski kotel "izboljšan, od 1999" (c1 = 94, c2 = 1);
            // TSG-1-004 za referenčno stavbo zahteva 105 % (spodnja kurilnost): (94 + log Pn) · 1,11 ≈ 105 %.
            // Pri TSV excel uporablja starejši razred (91 + ...), glej izkoristekPolneObremenitveTSV()
            self::Kondenzacijski,
            self::KondenzacijskiSodobni => (94 + 1 * log10($nazivnaMoc)) / 100,
        };
    }

    /**
     * Izkoristek pri 100 % za pripravo TSV (tabela 13)
     * Pri ogrevanju excel za kondenzacijski kotel uporablja (94 + ...), pri TSV pa (91 + ...). To je razred
     * kondenzacijskih kotlov 1987–1994 iz EN 15316-4-1:2008, tabela B.1; excel (list W) ima poleg njega še
     * "sodobni (po 1999)" z (94 + ...), PHP te izbire nima.
     *
     * @param float $nazivnaMoc Nazivna moč kotla v kW
     * @return float
     */
    public function izkoristekPolneObremenitveTSV($nazivnaMoc)
    {
        if ($this == self::Kondenzacijski) {
            return (91 + 1 * log10(min($nazivnaMoc, 400))) / 100;
        }

        return $this->izkoristekPolneObremenitve($nazivnaMoc);
    }

    /**
     * Izkoristek pri 30 % za pripravo TSV (tabela 13)
     * EN 15316-4-1:2008, tabela B.1 daje c1 in c3 po razredih skupaj. Za kondenzacijski kotel 1987–1994 (c1 = 91,
     * kot pri izkoristku 100 % za TSV) je c3 = 97,5, ne 103 (razred "sodobni, od 1999"). Excel ima 97.
     * Izračun TSV v Kotel::toplotneIzgubeTSV() izkoristka pri vmesni obremenitvi ne uporablja (Excel tudi ne).
     *
     * @param float $nazivnaMoc Nazivna moč kotla v kW
     * @return float
     */
    public function izkoristekVmesneObremenitveTSV($nazivnaMoc)
    {
        if ($this == self::Kondenzacijski) {
            return (97.5 + 1 * log10(min($nazivnaMoc, 400))) / 100;
        }

        return $this->izkoristekVmesneObremenitve($nazivnaMoc);
    }

    /**
     * povprečna temp. kotla pri testnih pogojih (100% obremenitvi) [°C] (Tabela 14)
     * iz tabele je 70 °C za vse tipe kotlov
     *
     * @return float
     */
    public function temperaturaKotlaPolneObremenitve()
    {
        return 70;
    }

    /**
     * Korekcijski faktor fcor,Pn pri 100% obremenitvi
     * Tabela 14
     *
     * @return float
     */
    public function korekcijskiFaktorIzkoristkaPolneObremenitve()
    {
        // 0.002 (0,20 %/K) velja za plinski kondenzacijski kotel (EN 15316-4-1:2008, tabela B.3);
        // kotli na tekoče gorivo so v TipElko
        $f = [0, 0, 0, 0.0004, 0.0004, 0.002, 0.002];

        return $f[$this->getOrdinal()];
    }

    /**
     * Izkoristek pri 30%
     * Tabela 13
     *
     * @param float $nazivnaMoc Nazivna moč kotla v kW
     * @return float
     */
    public function izkoristekVmesneObremenitve($nazivnaMoc)
    {
        if ($nazivnaMoc > 400) {
            $nazivnaMoc = 400;
        }

        return match ($this) {
            self::StandardniVentilatorski,
            self::StandardniAtmosferski,
            self::StandardniAtmosferskiNad250kW => (80 + 3 * log10($nazivnaMoc)) / 100,

            self::NizkotemperaturniSpecialniAtmosferski,
            self::NizkotemperaturniVentilatorski => (87.5 + 1.5 * log10($nazivnaMoc)) / 100,

            // (103 + log Pn): EN 15316-4-1:2008, tabela B.1, kondenzacijski kotel "izboljšan, od 1999" (c3 = 103, c4 = 1);
            // pri TSV excel uporablja starejši razred (97 + ...); tabela B.1 ima za 1987–1994 vrednost 97,5
            self::Kondenzacijski,
            self::KondenzacijskiSodobni => (103 + 1 * log10($nazivnaMoc)) / 100,
        };
    }

    /**
     * Povprečna temperatura kotla pri testnih pogojih / vmesni (30%) obremenitvi
     * Tabela 15
     *
     * @return float
     */
    public function temperaturaKotlaVmesneObremenitve()
    {
        $t = [50, 50, 50, 40, 40, 35, 35];

        return $t[$this->getOrdinal()];
    }

    /**
     * Korekcijski faktor fcor,Pint pri 30% obremenitvi
     * Tabela 15
     *
     * @return float
     */
    public function korekcijskiFaktorIzkoristkaVmesneObremenitve()
    {
        // Excel (list H, AL254) pri vmesni obremenitvi (30 %) uporablja 0,0004 (standardni in nizkotemperaturni kotli),
        // ne 0,0005, in PHP je z njim enak. Odstopanje je samo od EN 15316-4-1:2008, tabela B.4 (0,05 %/K).
        // 0.002 (0,20 %/K) velja za plinski kondenzacijski kotel (EN 15316-4-1:2008, tabela B.4);
        // kotli na tekoče gorivo so v TipElko
        $f = [0.0004, 0.0004, 0.0004, 0.0004, 0.0004, 0.002, 0.002];

        return $f[$this->getOrdinal()];
    }

    /**
     * Toplotne izgube kotla v času obratovalne pripravljenosti Qh,g,l,P0 [kW]
     * Tabela 16
     *
     * @param float $nazivnaMoc Nazivna moč kotla v kW
     * @return float
     */
    public function izgubeStandBy($nazivnaMoc)
    {
        return match ($this) {
            self::StandardniVentilatorski,
            self::StandardniAtmosferski,
            self::StandardniAtmosferskiNad250kW => $nazivnaMoc * (25 - 8 * log10($nazivnaMoc)) / 1000,

            self::NizkotemperaturniSpecialniAtmosferski,
            self::NizkotemperaturniVentilatorski,
            self::Kondenzacijski,
            self::KondenzacijskiSodobni => $nazivnaMoc * (17.5 - 5.5 * log10($nazivnaMoc)) / 1000,
        };
    }

    /**
     * Specifične toplotne izgube kotla qw,g,70 [-] v odvisnosti od vrsta kotla in nazivne moči w g Pn Q , ,& [kW]
     * Tabela 24
     *
     * @param float $nazivnaMoc Nazivna moč kotla v kW
     * @return float
     */
    public function izgube70($nazivnaMoc)
    {
        return match ($this) {
            self::StandardniVentilatorski,
            self::StandardniAtmosferski,
            self::StandardniAtmosferskiNad250kW => 8.5 * pow($nazivnaMoc, -0.4) / 100,

            self::NizkotemperaturniSpecialniAtmosferski => 4.5 * pow($nazivnaMoc, -0.4) / 100,
            self::NizkotemperaturniVentilatorski => 4.25 * pow($nazivnaMoc, -0.4) / 100,

            self::Kondenzacijski,
            self::KondenzacijskiSodobni => 0.022,
        };
    }

    /**
     * Del toplotnih izgub skozi ovoj kotla v času obratovalne pripravljenosti pgn,env
     * Tabela 18
     *
     * @return float
     */
    public function faktorIzgubSkoziOvoj()
    {
        return match ($this) {
            self::StandardniVentilatorski,
            self::StandardniAtmosferskiNad250kW,
            self::NizkotemperaturniVentilatorski,
            self::Kondenzacijski,
            self::KondenzacijskiSodobni => 0.75,

            self::StandardniAtmosferski,
            self::NizkotemperaturniSpecialniAtmosferski => 0.5,
        };
    }

    /**
     * delež vrnjenih toplotnih izgub skozi ovoj kotla [-]
     *
     * @param \App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\Izbire\VrstaLokacijeNamestitve $lokacija Lokacija namestitve
     * @return float
     */
    public function delezVrnjenihIzgubSkoziOvoj(VrstaLokacijeNamestitve $lokacija)
    {
        if ($lokacija == VrstaLokacijeNamestitve::NeogrevanProstor) {
            return 1;
        }

        return match ($this) {
            self::StandardniAtmosferski,
            self::StandardniAtmosferskiNad250kW,
            self::NizkotemperaturniSpecialniAtmosferski =>
                ($lokacija == VrstaLokacijeNamestitve::OgrevanProstor ? 0.2 : 0.7),

            self::StandardniVentilatorski,
            self::NizkotemperaturniVentilatorski,
            self::Kondenzacijski,
            self::KondenzacijskiSodobni => ($lokacija == VrstaLokacijeNamestitve::OgrevanProstor ? 0.1 : 0.7),
        };
    }

    /**
     * Tabela 17: Moč pomožnih električnih naprav Paux,g [kW]
     *
     * @param float $nazivnaMoc Nazivna moč kotla
     * @param string $obremenitev Obremenitev kotla
     * @return float
     */
    public function mocPomoznihElektricnihNaprav($nazivnaMoc, $obremenitev)
    {
        switch ($obremenitev) {
            case 'polna':
                return match ($this) {
                    self::NizkotemperaturniSpecialniAtmosferski => (0.148 * $nazivnaMoc + 40) / 1000,
                    self::NizkotemperaturniVentilatorski => 0.045 * pow($nazivnaMoc, 0.48),
                    self::Kondenzacijski,
                    self::KondenzacijskiSodobni => 0.045 * pow($nazivnaMoc, 0.48),

                    self::StandardniVentilatorski => 0.045 * pow($nazivnaMoc, 0.48),

                    self::StandardniAtmosferski => (0.35 * $nazivnaMoc + 40) / 1000,
                    self::StandardniAtmosferskiNad250kW => (0.7 * $nazivnaMoc + 80) / 1000,
                };
            case 'vmesna':
                return match ($this) {
                    self::NizkotemperaturniSpecialniAtmosferski => (0.148 * $nazivnaMoc + 40) / 1000,
                    self::NizkotemperaturniVentilatorski => 0.015 * pow($nazivnaMoc, 0.48),
                    self::Kondenzacijski,
                    self::KondenzacijskiSodobni => 0.015 * pow($nazivnaMoc, 0.48),

                    self::StandardniVentilatorski => 0.015 * pow($nazivnaMoc, 0.48),

                    self::StandardniAtmosferski => (0.1 * $nazivnaMoc + 20) / 1000,
                    self::StandardniAtmosferskiNad250kW => (0.2 * $nazivnaMoc + 40) / 1000,
                };
            case 'min':
                return match ($this) {
                    self::StandardniVentilatorski,
                    self::NizkotemperaturniVentilatorski,
                    self::Kondenzacijski,
                    self::KondenzacijskiSodobni => 0.0,

                    self::StandardniAtmosferski,
                    self::NizkotemperaturniSpecialniAtmosferski => 0.015,

                    self::StandardniAtmosferskiNad250kW => 0.015
                };
            default:
                return 0.0;
        }
    }

    /**
     * Vrnjena dodatna električna energija - faktor redukcije ki upošteva vpliv okolice.
     *
     * @param \App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\Izbire\VrstaLokacijeNamestitve $lokacija Lokacija namestitve
     * @return float
     */
    public function faktorRedukcijeVrnjeneEnergije(VrstaLokacijeNamestitve $lokacija)
    {
        if ($lokacija == VrstaLokacijeNamestitve::OgrevanProstor) {
            return 0;
        }

        if ($lokacija == VrstaLokacijeNamestitve::Kotlovnica) {
            return 0.3;
        }

        return 0.00;
    }
}

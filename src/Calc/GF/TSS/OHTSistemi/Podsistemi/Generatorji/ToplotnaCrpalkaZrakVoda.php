<?php
declare(strict_types=1);

namespace App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji;

use App\Calc\GF\TSS\OHTSistemi\Podsistemi\Generatorji\Izracuni\KorekcijaCOPPrenosnikaTrait;
use App\Calc\GF\TSS\TSSPorociloNiz;
use App\Calc\GF\TSS\TSSPorociloPodatek;
use App\Lib\Calc;

class ToplotnaCrpalkaZrakVoda extends Generator
{
    use KorekcijaCOPPrenosnikaTrait;

    public const REZIMI = ['w-7', 'w2', 'w7', 'w10', 'w20'];
    public const REZIMI_TEMPERATURE = [-7, 2, 7, 10, 20];

    public const TRAJANJE = [
        'celinsko' => [
            'w-7' => [175, 67, 34, 0, 0, 0, 0, 0, 0, 0, 39, 82],
            'w2' => [389, 455, 251, 77, 0, 0, 0, 0, 1, 81, 248, 425],
            'w7' => [144, 125, 184, 197, 15, 0, 0, 0, 47, 105, 154, 117],
            'w10' => [36, 25, 229, 311, 277, 47, 94, 72, 286, 390, 258, 120],
            'w20' => [0, 0, 46, 135, 452, 673, 650, 672, 386, 168, 21, 0],
        ],
        'alpsko' => [
            'w-7' => [288, 66, 104, 0, 0, 0, 0, 0, 0, 4, 106, 223],
            'w2' => [390, 358, 259, 127, 18, 0, 0, 0, 9, 123, 248, 452],
            'w7' => [42, 173, 229, 222, 89, 4, 0, 0, 54, 193, 202, 66],
            'w10' => [24, 75, 118, 270, 338, 203, 113, 162, 297, 323, 150, 3],
            'w20' => [0, 0, 34, 101, 299, 513, 631, 582, 360, 101, 14, 0],
        ],
        'primorsko' => [
            'w-7' => [68, 43, 13, 0, 0, 0, 0, 0, 0, 0, 0, 69],
            'w2' => [317, 267, 199, 63, 7, 3, 0, 0, 0, 41, 57, 259],
            'w7' => [249, 226, 279, 167, 25, 12, 0, 0, 12, 92, 149, 311],
            'w10' => [110, 136, 205, 269, 266, 86, 44, 18, 163, 330, 468, 104],
            'w20' => [0, 0, 48, 221, 446, 619, 700, 726, 545, 281, 46, 1],
        ],
    ];

    public const RELATIVNA_MOC = [
        20 => [0.76, 0.92, 1.08, 1.15, 1.25],
        35 => [0.72, 0.88, 1.04, 1.12, 1.25],
        40 => [0.71, 0.87, 1.03, 1.11, 1.25],
        55 => [0.67, 0.83, 0.99, 1.07, 1.27],
    ];

    public string $podnebje = 'alpsko';

    public float $nazivniCOP;

    /**
     * @var array $cop Grelno število po temperaturnih razredih (vnos namesto izračuna iz nazivnega COP)
     */
    public array $cop = [];

    public float $elektricnaMocNaPrimarnemKrogu;
    public float $elektricnaMocNaSekundarnemKrogu;

    public array $E_tc = [];

    /**
     * Loads configuration from json|stdClass
     *
     * @param string|\stdClass $config Configuration
     * @return void
     */
    public function parseConfig($config)
    {
        parent::parseConfig($config);

        if (!empty($config->nazivniCOP)) {
            $this->nazivniCOP = $config->nazivniCOP;
        }

        $this->podnebje = $config->podnebje ?? 'alpsko';

        $this->elektricnaMocNaPrimarnemKrogu = $config->elektricnaMocNaPrimarnemKrogu ?? 0;
        $this->elektricnaMocNaSekundarnemKrogu = $config->elektricnaMocNaSekundarnemKrogu ?? 0;
    }

    /**
     * θout – temperatura ponora toplote, ki določa tabelo relativnih moči in izračun COP
     *
     * @param \App\Calc\GF\TSS\OHTSistemi\OHTSistem $sistem Podatki sistema
     * @param string $namen Namen (ogrevanje, tsv)
     * @return int
     */
    protected function temperaturaPonora($sistem, string $namen): int
    {
        return (int)$sistem->{$namen}->rezim->temperaturaPonora();
    }

    /**
     * fΔθ,TČ – prilagoditveni faktor COP glede na temperaturni režim ogrevalnega sistema
     *
     * @param \App\Calc\GF\TSS\OHTSistemi\OHTSistem $sistem Podatki sistema
     * @param string $namen Namen (ogrevanje, tsv)
     * @return float
     */
    protected function faktorDeltaTempTC($sistem, string $namen): float
    {
        return $sistem->{$namen}->rezim->faktorDeltaTempTC();
    }

    /**
     * COPΔθ,i – grelno število v temperaturnem razredu, izračunano iz nazivnega COP
     *
     * @param int $temperaturaPonora θout – temperatura ponora toplote [°C]
     * @param int $ix Indeks temperaturnega razreda (self::REZIMI)
     * @return float
     */
    protected function izracunanCOP(int $temperaturaPonora, int $ix): float
    {
        // referenčne temperature preizkusa: θin,evap,ref = 2 °C, θin,cond,ref = 35 °C
        $temperaturaEvaporacije = 2;
        $temperaturaKondenzacije = 35;

        return $this->nazivniCOP *
            ($temperaturaPonora + 273.15) / ($temperaturaKondenzacije + 273.15) *
            ($temperaturaKondenzacije - $temperaturaEvaporacije) /
            ($temperaturaPonora - self::REZIMI_TEMPERATURE[$ix]);
    }

    /**
     * Izračun potrebne energije generatorja
     *
     * @param array $vneseneIzgube Vnešene izgube predhodnih TSS
     * @param \App\Calc\GF\TSS\OHTSistemi\OHTSistem $sistem Podatki sistema
     * @param \stdClass $cona Podatki cone
     * @param \stdClass $okolje Podatki okolja
     * @param array $params Dodatni parametri za izračun
     * @return void
     */
    public function toplotneIzgube($vneseneIzgube, $sistem, $cona, $okolje, $params = [])
    {
        $relativnaMoc = [];
        $dejanskaMoc = [];
        $cop = [];
        $this->E_tc = [];
        $namen = $params['namen'] ?? 'ogrevanje';

        $rezimi = self::REZIMI;

        // za ogrevanje ne upoštevamo režima 20°
        if ($namen != 'tsv') {
            unset($rezimi[4]);
        }

        $this->vneseneIzgube[$namen] = $vneseneIzgube;

        $temperaturaPonora = $this->temperaturaPonora($sistem, $namen);

        // prilagoditveni faktor glede na režim
        $faktorRezima = $namen != 'tsv' ? $this->faktorDeltaTempTC($sistem, $namen) : 1;

        foreach ($rezimi as $ix => $rezim) {
            $relativnaMoc[$rezim] = self::RELATIVNA_MOC[$temperaturaPonora][$ix];
            $dejanskaMoc[$rezim] = $relativnaMoc[$rezim] * $this->nazivnaMoc;

            $cop[$rezim] = ($this->cop[$rezim] ?? $this->izracunanCOP($temperaturaPonora, $ix)) * $faktorRezima;
        }

        $En = [];
        foreach (array_keys(Calc::MESECI) as $mesec) {
            $sumUr = 0;
            foreach ($rezimi as $k => $rezim) {
                $sumUr += self::TRAJANJE[$this->podnebje][$rezim][$mesec];
            }

            // razdelitev mesečnih vnešenih izgub na posamezne režime
            foreach ($rezimi as $rezim) {
                $trajanjeUr = self::TRAJANJE[$this->podnebje][$rezim][$mesec];

                $potrebnaEnergija[$mesec][$rezim] = $vneseneIzgube[$mesec] * $trajanjeUr / $sumUr;

                // število ur delovanja TČ
                $t_ON_TC = $potrebnaEnergija[$mesec][$rezim] / $dejanskaMoc[$rezim];

                // faktor obremenitve TČ v režimu FC,i = Q,i / (Q,TČ,dej,i · t,i)
                $FC_i = $trajanjeUr == 0 ? 0 : $t_ON_TC / $trajanjeUr;

                // korekcija COP glede na končni prenosnik (radiatorji po FC, ploskovna 0,985 / 0,975), pri TSV 1
                $faktroCOPzaOgrevala = $this->faktorCOPPrenosnika($sistem, $namen, $FC_i);

                $COP_t = $cop[$rezim] * $faktroCOPzaOgrevala;

                $E_tc[$mesec][$rezim] = $potrebnaEnergija[$mesec][$rezim] / $COP_t;

                if (empty($namen)) {
                    $this->toplotneIzgube[$mesec] = ($this->toplotneIzgube[$mesec] ?? 0) + 0;
                    $this->E_tc[$mesec] = ($this->E_tc[$mesec] ?? 0) + $E_tc[$mesec][$rezim];

                    // potrebnaElektricnaEnergija je v bistu Aux energija
                    $this->potrebnaElektricnaEnergija[$mesec] = 0;
                    //$this->potrebnaElektricnaEnergija[$mesec] =
                    //    ($this->potrebnaElektricnaEnergija[$mesec] ?? 0) + $E_tc[$mesec][$rezim];
                } else {
                    $this->toplotneIzgube[$namen][$mesec] =
                        ($this->toplotneIzgube[$namen][$mesec] ?? 0) + 0;
                    $this->E_tc[$namen][$mesec] = ($this->E_tc[$namen][$mesec] ?? 0) + $E_tc[$mesec][$rezim];

                    $this->potrebnaElektricnaEnergija[$namen][$mesec] = 0;
                    //$this->potrebnaElektricnaEnergija[$namen][$mesec] =
                    //    ($this->potrebnaElektricnaEnergija[$namen][$mesec] ?? 0) + $E_tc[$mesec][$rezim];
                }
            }
        }
    }

    /**
     * Uporabljena obnovljiva energija iz okolja
     *
     * @param array $vneseneIzgube Vnesene izgube
     * @param \App\Calc\GF\TSS\OHTSistemi\OHTSistem $sistem Podatki sistema
     * @param \stdClass $cona Podatki cone
     * @param \stdClass $okolje Podatki okolja
     * @param array $params Dodatni parametri za izračun
     * @return void
     */
    public function obnovljivaEnergija($vneseneIzgube, $sistem, $cona, $okolje, $params = [])
    {
        $namen = $params['namen'];

        if (empty($this->toplotneIzgube)) {
            $this->toplotneIzgube($vneseneIzgube, $sistem, $cona, $okolje, $params);
        }

        foreach (array_keys(Calc::MESECI) as $mesec) {
            $this->obnovljivaEnergija[$namen][$mesec] = $vneseneIzgube[$mesec] - $this->E_tc[$namen][$mesec];
        }
    }

    /**
     * Izračun potrebne električne energije
     *
     * @param array $vneseneIzgube Vnesene izgube
     * @param \App\Calc\GF\TSS\OHTSistemi\OHTSistem $sistem Podatki sistema
     * @param \stdClass $cona Podatki cone
     * @param \stdClass $okolje Podatki okolja
     * @param array $params Dodatni parametri za izračun
     * @return void
     */
    public function potrebnaElektricnaEnergija($vneseneIzgube, $sistem, $cona, $okolje, $params = [])
    {
        $dejanskaMoc = [];
        $namen = $params['namen'] ?? 'ogrevanje';

        $rezimi = self::REZIMI;

        // za ogrevanje ne upoštevamo režima 20°
        if ($namen != 'tsv') {
            unset($rezimi[4]);
        }

        $temperaturaPonora = $this->temperaturaPonora($sistem, $namen);

        foreach ($rezimi as $ix => $rezim) {
            $dejanskaMoc[$rezim] = self::RELATIVNA_MOC[$temperaturaPonora][$ix] * $this->nazivnaMoc;
        }

        foreach (array_keys(Calc::MESECI) as $mesec) {
            $sumUr = 0;
            foreach ($rezimi as $rezim) {
                $sumUr += self::TRAJANJE[$this->podnebje][$rezim][$mesec];
            }

            // razdelitev mesečnih vnešenih izgub na posamezne režime
            $delovanjeUr = 0;
            foreach ($rezimi as $rezim) {
                $trajanjeUr = self::TRAJANJE[$this->podnebje][$rezim][$mesec];
                $potrebnaEnergija[$mesec][$rezim] = $vneseneIzgube[$mesec] * $trajanjeUr / $sumUr;
                $delovanjeUr += $potrebnaEnergija[$mesec][$rezim] / $dejanskaMoc[$rezim];
            }

            $this->potrebnaElektricnaEnergija[$namen][$mesec] =
                ($this->potrebnaElektricnaEnergija[$namen][$mesec] ?? 0) +
                ($this->elektricnaMocNaPrimarnemKrogu + $this->elektricnaMocNaSekundarnemKrogu) *
                $delovanjeUr / 1000;
        }
    }

    /**
     * Export v json
     *
     * @return \stdClass
     */
    public function export()
    {
        $E_tc = [0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00, 0.00];
        if (isset($this->E_tc['ogrevanje']) || isset($this->E_tc['tsv']) || isset($this->E_tc['hlajenje'])) {
            if (isset($this->E_tc['ogrevanje'])) {
                $E_tc = array_sum_values($E_tc, $this->E_tc['ogrevanje']);
            }
            if (isset($this->E_tc['tsv'])) {
                $E_tc = array_sum_values($E_tc, $this->E_tc['tsv']);
            }
            if (isset($this->E_tc['hlajenje'])) {
                $E_tc = array_sum_values($E_tc, $this->E_tc['hlajenje']);
            }
        } else {
            $E_tc = $this->E_tc;
        }

        $this->porociloNizi[] = new TSSPorociloNiz(
            'ETC',
            'E<sub>TČ</sub>',
            'Energija za delovanje TČ',
            $E_tc,
            1
        );

        $this->porociloPodatki[] = new TSSPorociloPodatek('', 'Podnebje', $this->podnebje, '-');
        $this->porociloPodatki[] = new TSSPorociloPodatek(
            'P<sub>prim,aux</sub>',
            'El. moč na primarnem krogu',
            $this->elektricnaMocNaPrimarnemKrogu,
            'W'
        );
        $this->porociloPodatki[] = new TSSPorociloPodatek(
            'P<sub>sek,aux</sub>',
            'El. moč na sekundarnem krogu',
            $this->elektricnaMocNaSekundarnemKrogu,
            'W'
        );

        $sistem = parent::export();
        $sistem->podnebje = $this->podnebje;
        $sistem->nazivnaMoc = $this->nazivnaMoc;
        $sistem->elektricnaMocNaPrimarnemKrogu = $this->elektricnaMocNaPrimarnemKrogu;
        $sistem->elektricnaMocNaSekundarnemKrogu = $this->elektricnaMocNaSekundarnemKrogu;

        return $sistem;
    }
}

<?php
declare(strict_types=1);

namespace App\Lib;

class Calc
{
    public const MESECI = ['jan', 'feb', 'mar', 'apr', 'maj', 'jun', 'jul', 'avg', 'sep', 'okt', 'nov', 'dec'];
    /** Število dni v mesecu (referenčno leto brez prestopa; indeks 0=jan..11=dec) */
    public const DNI_V_MESECU = [31, 28, 31, 30, 31, 30, 31, 31, 30, 31, 30, 31];
    public const NIX = 0.000001;
    public const HITROST_ZVOKA = 343;
    public const GOSTOTA_ZRAKA = 1.18;

    public const FREKVENCE_TERCE = [
        //50, 63, 80,
        100, 125, 160,
        200, 250, 315,
        400, 500, 630,
        800, 1000, 1250,
        1600, 2000, 2500,
        3150,
        //4000, 5000,
    ];

    /**
     * Terce za spektralni račun (EN 12354-1, EN 12354-5): 50 Hz do 5000 Hz,
     * da so pokrite vse tri terce oktav 63 Hz do 4000 Hz.
     * Vrednotenje (Rw, C, Ctr) ostane na FREKVENCE_TERCE (100 Hz do 3150 Hz).
     */
    public const FREKVENCE_TERCE_RAZSIRJENE = [
        50, 63, 80,
        100, 125, 160,
        200, 250, 315,
        400, 500, 630,
        800, 1000, 1250,
        1600, 2000, 2500,
        3150, 4000, 5000,
    ];

    /**
     * Oktave 63 Hz do 4000 Hz in terce, ki jih sestavljajo
     */
    public const OKTAVE_TERCE = [
        63 => [50, 63, 80],
        125 => [100, 125, 160],
        250 => [200, 250, 315],
        500 => [400, 500, 630],
        1000 => [800, 1000, 1250],
        2000 => [1600, 2000, 2500],
        4000 => [3150, 4000, 5000],
    ];

    public const RF = [
        //null, null, null,
        33, 36, 39,
        42, 45, 48,
        51, 52, 53,
        54, 55, 56,
        56, 56, 56,
        56,
        //null, null,
    ];

    public const SPQ_C = [
        29, 26, 23,
        21, 19, 17,
        15, 13, 12,
        11, 10, 9,
        9, 9, 9,
        9,
    ];
    public const SPQ_CTR = [
        20, 20, 18,
        16, 15, 14,
        13, 12, 11,
        9, 8, 9,
        10, 11, 13,
        15,
    ];

    /**
     * Izračun nasičenega tlaka glede na podano temperaturo
     *
     * @param float $T Temperatura
     * @return float
     */
    public static function nasicenTlak($T)
    {
        if ($T < 0) {
            return 610.5 * pow(M_E, 21.875 * $T / (265.5 + $T));
        } else {
            return 610.5 * pow(M_E, 17.269 * $T / (237.3 + $T));
        }
    }

    /**
     * Temperatura mokrega termometra po Stullovi enačbi
     *
     * Enaka enačba kot v orodju PURES 3 (list C <n>, vrstica 106). Arkus tangens je v radianih.
     *
     * @param float $T Temperatura zraka (°C)
     * @param float $relativnaVlaga Relativna vlažnost (%)
     * @return float
     */
    // phpcs:ignore
    public static function TmokregaTermometra($T, $relativnaVlaga)
    {
        return $T * atan(0.152 * sqrt($relativnaVlaga + 8.3136)) +
            atan($T + $relativnaVlaga) -
            atan($relativnaVlaga - 1.6763) +
            0.00391838 * pow($relativnaVlaga, 1.5) * atan(0.0231 * $relativnaVlaga) -
            4.686;
    }

    /**
     * Določi, če je podani mesec ogrevan ali ne
     *
     * @param int $mesec Številka meseca 0..11
     * @return bool
     */
    public static function jeMesecBrezOgrevanja($mesec)
    {
        return $mesec > 2 && $mesec < 9;
    }

    /**
     * Vrne število dni v podanem mesecu (referenčno leto brez prestopa)
     *
     * @param int $mesec Številka meseca 0..11
     * @return int
     */
    public static function steviloDni(int $mesec): int
    {
        return self::DNI_V_MESECU[$mesec];
    }

    /**
     * Funkcija združi dve dR vrednosti
     *
     * @param \App\Calc\Hrup\Elementi\Konstrukcija $konstrukcija1 Prva konstrukcija
     * @param string $idSloja1 Id sloja 1
     * @param \App\Calc\Hrup\Elementi\Konstrukcija $konstrukcija2 Druga konstrukcija
     * @param string $idSloja2 Id sloja 2
     * @return float
     */
    public static function combineDeltaR($konstrukcija1, $idSloja1, $konstrukcija2, $idSloja2)
    {
        $sloj1 = array_first_callback(
            $konstrukcija1->dodatniSloji,
            fn($sloj) => isset($sloj->id) && $sloj->id == $idSloja1
        );
        $sloj2 = array_first_callback(
            $konstrukcija2->dodatniSloji,
            fn($sloj) => isset($sloj->id) && $sloj->id == $idSloja2
        );

        // Handle cases where layers don't exist or have no dR
        if (empty($sloj1->dR) && empty($sloj2->dR)) {
            return 0;
        }
        if (empty($sloj1->dR)) {
            return $sloj2->dR;
        }
        if (empty($sloj2->dR)) {
            return $sloj1->dR;
        }

        // Both have dR values - use the weighted combination
        return max($sloj1->dR, $sloj2->dR) + min($sloj1->dR, $sloj2->dR) / 2;
    }

    /**
     * Iz izolirnosti po tercah izračuna izolirnost po oktavah:
     * R_okt = -10 log(1/3 * vsota 10^(-R_terca/10)).
     * Oktava, pri kateri manjka katera od treh terc, se izpusti (vrednost se ne ugiba).
     *
     * @param array<int|string, mixed> $R Izolirnost po tercah (ključ je frekvenca)
     * @return array<int, float>
     */
    public static function oktavniSpekter(array $R): array
    {
        $oktave = [];
        foreach (self::OKTAVE_TERCE as $oktava => $terce) {
            $tau = 0;
            foreach ($terce as $terca) {
                if (!isset($R[$terca]) || !is_numeric($R[$terca])) {
                    continue 2;
                }
                $tau += pow(10, -(float)$R[$terca] / 10);
            }
            $oktave[$oktava] = round(-10 * log10($tau / count($terce)), 1);
        }

        return $oktave;
    }

    /**
     * Pretvori vneseni spekter (objekt ali polje s ključi frekvenc terc) v polje
     * frekvenca => vrednost, urejeno po frekvenci. Ključ, ki ni terca med 50 Hz
     * in 5000 Hz, ali nenumerična vrednost vrne null.
     *
     * @param mixed $spekter Spekter, npr. {"100": 2.1, "125": 3.0, ...}
     * @return array<int, float>|null
     */
    public static function spekterTerc(mixed $spekter): ?array
    {
        if (!is_array($spekter) && !is_object($spekter)) {
            return null;
        }
        $ret = [];
        foreach ((array)$spekter as $fq => $vrednost) {
            if (!in_array((int)$fq, self::FREKVENCE_TERCE_RAZSIRJENE) || !is_numeric($vrednost)) {
                return null;
            }
            $ret[(int)$fq] = (float)$vrednost;
        }
        if ($ret === []) {
            return null;
        }
        ksort($ret);

        return $ret;
    }

    /**
     * Vrednosti R na tercah vrednotenja po EN ISO 717-1 (100 Hz do 3150 Hz), v vrstnem redu FREKVENCE_TERCE.
     * R je spekter s ključi frekvenc (lahko širši, npr. 50 Hz do 5000 Hz) ali seznam 16 vrednosti po vrsti.
     * Če katera od terc vrednotenja manjka, vrne null.
     *
     * @param array<int|string, mixed> $R Izolirnost po frekvencah
     * @return array<int, float>|null
     */
    public static function terceVrednotenja(array $R): ?array
    {
        if (array_is_list($R)) {
            if (count($R) != count(self::FREKVENCE_TERCE)) {
                return null;
            }
            $R = array_combine(self::FREKVENCE_TERCE, $R);
        }

        $ret = [];
        foreach (self::FREKVENCE_TERCE as $fq) {
            if (!isset($R[$fq]) || !is_numeric($R[$fq])) {
                return null;
            }
            $ret[] = (float)$R[$fq];
        }

        return $ret;
    }

    /**
     * Iz izolativnosti po frekvencah izračuna enoštevilčno izolativnost
     *
     * @param array $R Izolativnost po frekvencah (ključi frekvenc; vrednotijo se terce 100 Hz do 3150 Hz)
     * @return int
     */
    // phpcs:ignore
    public static function Rw(array $R)
    {
        if (count($R) == 1) {
            return $R[500];
        }

        $R = self::terceVrednotenja($R);
        if ($R !== null) {
            // 717-1
            $shift = -40;
            $shiftSum = 0;

            while (($shift < 40) && ($shiftSum < 32)) {
                $shiftSum = 0;
                foreach (self::FREKVENCE_TERCE as $ix => $fq) {
                    //var_dump($R[$ix] . ' | ' . (self::RF[$ix] + $shift) . ' | ' . ((($R[$ix] - (self::RF[$ix] + $shift)) < 0) ? (-$R[$ix] + (self::RF[$ix] + $shift)) : ''));
                    if ($R[$ix] - (self::RF[$ix] + $shift) < 0) {
                        $shiftSum += (-$R[$ix] + self::RF[$ix] + $shift);
                    }
                }

                $shift++;
            }

            $result = 52 + $shift - 2;

            return $result;
        }

        return -1;
    }

    /**
     * Iz izolativnosti po frekvencah izračuna C
     *
     * @param array $R Izolativnost po frekvencah
     * @param float $povrsinskaMasa Površinska masa elementa
     * @return float
     */
    // phpcs:ignore
    public static function C(array $R, float $povrsinskaMasa = 0)
    {
        if (count($R) == 1) {
            $C = $povrsinskaMasa > 200 ? -2 : -1;

            return $C;
        }
        $R = self::terceVrednotenja($R);
        if ($R !== null) {
            $sumTau = 0;

            foreach (self::FREKVENCE_TERCE as $ix => $fq) {
                $sumTau += pow(10, (-self::SPQ_C[$ix] - $R[$ix]) / 10);
            }

            $C = -(self::Rw($R) - round((-10 * log10($sumTau)), 0));

            return $C;
        }

        return -1;
    }

    /**
     * Iz izolativnosti po frekvencah izračuna Ctr
     *
     * @param array $R Izolativnost po frekvencah
     * @param float $povrsinskaMasa Površinska masa elementa
     * @return float
     */
    // phpcs:ignore
    public static function Ctr(array $R, float $povrsinskaMasa = 0)
    {
        if (count($R) == 1) {
            $Ctr = round(16 - 9 * log10($povrsinskaMasa), 0);
            if ($Ctr > -1) {
                $Ctr = -1;
            }
            if ($Ctr < -7) {
                $Ctr = -7;
            }

            return $Ctr;
        }
        $R = self::terceVrednotenja($R);
        if ($R !== null) {
            $sumTau = 0;

            foreach (self::FREKVENCE_TERCE as $ix => $fq) {
                $sumTau += pow(10, (-self::SPQ_CTR[$ix] - $R[$ix]) / 10);
            }

            $Ctr = -(self::Rw($R) - round((-10 * log10($sumTau)), 0));

            return $Ctr;
        }

        return -1;
    }
}

<?php
declare(strict_types=1);

namespace App\Lib;

/**
 * Pretvorba ravninskih koordinat med D96/TM in D48/GK.
 *
 * Uporablja uradni model GURS "vsedržavna trikotniška transformacija",
 * različica 4.0 (29. 5. 2017). Model je sestavljen iz virtualnih veznih točk
 * (VVT) in Delaunayjeve triangulacije; za vsak trikotnik so podani parametri
 * afine transformacije:
 *
 *     c1' = A + B * c1 + C * c2
 *     c2' = D + E * c1 + F * c2
 *
 * Datoteke modela so v mapi `config/koordinate` in se naložijo šele ob prvi
 * pretvorbi v posamezni smeri.
 *
 * Razred zna obe ravninski koordinati pretvoriti tudi v geografske koordinate
 * (ETRS89 ~ WGS84) z inverzno projekcijo D96/TM in za njih sestaviti povezavo
 * na Google Maps.
 */
class Koordinate
{
    /**
     * Smer pretvorbe D96/TM (e, n) -> D48/GK (y, x)
     *
     * @var string
     */
    public const D96_V_D48 = 'TM2GK';

    /**
     * Smer pretvorbe D48/GK (y, x) -> D96/TM (e, n)
     *
     * @var string
     */
    public const D48_V_D96 = 'GK2TM';

    /**
     * Največje odstopanje, pri katerem točka še sovpada z virtualno vezno točko [m]
     *
     * @var float
     */
    private const TOLERANCA_VVT = 0.0000001;

    /**
     * Toleranca pri preverjanju, ali točka leži v trikotniku
     *
     * @var float
     */
    private const TOLERANCA_TRIKOTNIKA = 0.0000000001;

    /**
     * Velika polos elipsoida GRS80 [m]
     *
     * @var float
     */
    private const GRS80_A = 6378137.0;

    /**
     * Obratna sploščenost elipsoida GRS80
     *
     * @var float
     */
    private const GRS80_1F = 298.257222101;

    /**
     * Srednji meridian projekcije D96/TM [°]
     *
     * @var float
     */
    private const TM_MERIDIAN = 15.0;

    /**
     * Modul projekcije D96/TM
     *
     * @var float
     */
    private const TM_MODUL = 0.9999;

    /**
     * Pomik vzhodne koordinate projekcije D96/TM [m]
     *
     * @var float
     */
    private const TM_POMIK_E = 500000.0;

    /**
     * Pomik severne koordinate projekcije D96/TM [m]
     *
     * @var float
     */
    private const TM_POMIK_N = -5000000.0;

    /**
     * Mapa z datotekami modela GURS
     *
     * @var string
     */
    private string $mapaModela;

    /**
     * Virtualne vezne točke po smeri pretvorbe
     *
     * @var array<string, array<string, array<string, float>>>
     */
    private array $vvt = [];

    /**
     * Trikotniki s parametri afine transformacije po smeri pretvorbe
     *
     * @var array<string, array<int, array<string, mixed>>>
     */
    private array $trikotniki = [];

    /**
     * Konstruktor
     *
     * @param string|null $mapaModela Mapa z datotekami modela GURS; privzeto `config/koordinate`
     */
    public function __construct(?string $mapaModela = null)
    {
        $mapaModela = $mapaModela ?? CONFIG . 'koordinate';

        $this->mapaModela = rtrim($mapaModela, '\\/') . DS;
    }

    /**
     * Pretvori koordinate iz D96/TM v D48/GK
     *
     * @param float $e Vzhodna koordinata (easting) v D96/TM
     * @param float $n Severna koordinata (northing) v D96/TM
     * @return array<string, mixed> Polje s ključi `y`, `x` in `trikotnik`
     */
    public function d96ToD48(float $e, float $n): array
    {
        $rezultat = $this->pretvori(self::D96_V_D48, $e, $n);

        return ['y' => $rezultat[0], 'x' => $rezultat[1], 'trikotnik' => $rezultat[2]];
    }

    /**
     * Pretvori koordinate iz D48/GK v D96/TM
     *
     * @param float $y Vzhodna koordinata v D48/GK
     * @param float $x Severna koordinata v D48/GK
     * @return array<string, mixed> Polje s ključi `e`, `n` in `trikotnik`
     */
    public function d48ToD96(float $y, float $x): array
    {
        $rezultat = $this->pretvori(self::D48_V_D96, $y, $x);

        return ['e' => $rezultat[0], 'n' => $rezultat[1], 'trikotnik' => $rezultat[2]];
    }

    /**
     * Pretvori koordinate iz D96/TM v geografske koordinate ETRS89 (~ WGS84)
     *
     * D96/TM je transverzalna Mercatorjeva projekcija elipsoida GRS80 s srednjim
     * meridianom 15°, modulom 0,9999 in pomikoma 500.000 m / -5.000.000 m
     * (EPSG:3794). Ker je D96 vezan na ETRS89, je rezultat v ETRS89; razlika do
     * trenutne realizacije WGS84 je pod pol metra, kar za prikaz na zemljevidu
     * ni pomembno.
     *
     * @param float $e Vzhodna koordinata (easting) v D96/TM
     * @param float $n Severna koordinata (northing) v D96/TM
     * @return array<string, float> Polje s ključi `lat` in `lon` v decimalnih stopinjah
     */
    public function d96ToLatLon(float $e, float $n): array
    {
        return $this->inverznaTM($e, $n);
    }

    /**
     * Pretvori koordinate iz D48/GK v geografske koordinate ETRS89 (~ WGS84)
     *
     * D48/GK je vezan na stari datum (Bessel 1841), zato se koordinati najprej
     * po uradnem modelu GURS pretvorita v D96/TM, nato pa z inverzno projekcijo
     * v geografske koordinate. Neposredna inverzna projekcija D48/GK bi vrnila
     * geografske koordinate starega datuma, ki so od WGS84 oddaljene več sto
     * metrov.
     *
     * @param float $y Vzhodna koordinata v D48/GK
     * @param float $x Severna koordinata v D48/GK
     * @return array<string, mixed> Polje s ključi `lat`, `lon` in `trikotnik`
     */
    public function d48ToLatLon(float $y, float $x): array
    {
        $d96 = $this->d48ToD96($y, $x);
        $geo = $this->inverznaTM((float)$d96['e'], (float)$d96['n']);

        return ['lat' => $geo['lat'], 'lon' => $geo['lon'], 'trikotnik' => $d96['trikotnik']];
    }

    /**
     * Povezava na Google Maps za geografske koordinate
     *
     * @param float $lat Zemljepisna širina v decimalnih stopinjah
     * @param float $lon Zemljepisna dolžina v decimalnih stopinjah
     * @return string
     */
    public static function googleMaps(float $lat, float $lon): string
    {
        return sprintf('https://www.google.com/maps/search/?api=1&query=%.6f,%.6f', $lat, $lon);
    }

    /**
     * Zapis geografske koordinate v stopinjah, minutah in sekundah
     *
     * @param float $stopinje Kot v decimalnih stopinjah
     * @param string $smeri Oznaki smeri za pozitivno in negativno vrednost (npr. `NS` ali `EW`)
     * @return string
     */
    public static function stopinjeMinuteSekunde(float $stopinje, string $smeri = 'NS'): string
    {
        $smer = $stopinje >= 0 ? substr($smeri, 0, 1) : substr($smeri, 1, 1);
        $stopinje = abs($stopinje);

        $celeStopinje = (int)floor($stopinje);
        $minute = ($stopinje - $celeStopinje) * 60;
        $celeMinute = (int)floor($minute);
        $sekunde = ($minute - $celeMinute) * 60;

        // zaokroževanje sekund lahko preseže 60
        if (round($sekunde, 2) >= 60) {
            $sekunde = 0.0;
            $celeMinute++;
        }
        if ($celeMinute >= 60) {
            $celeMinute = 0;
            $celeStopinje++;
        }

        return sprintf('%d° %d\' %.2f" %s', $celeStopinje, $celeMinute, $sekunde, $smer);
    }

    /**
     * Inverzna transverzalna Mercatorjeva projekcija za D96/TM
     *
     * Uporabljene so razvrstitvene vrste po Snyderju (USGS Professional Paper
     * 1395), ki so na območju Slovenije (do 2° od srednjega meridiana) natančne
     * bolje od milimetra.
     *
     * @param float $e Vzhodna koordinata (easting) v D96/TM
     * @param float $n Severna koordinata (northing) v D96/TM
     * @return array<string, float> Polje s ključi `lat` in `lon` v decimalnih stopinjah
     */
    private function inverznaTM(float $e, float $n): array
    {
        $a = self::GRS80_A;
        $f = 1 / self::GRS80_1F;
        $e2 = $f * (2 - $f);
        $ep2 = $e2 / (1 - $e2);

        $vzhod = ($e - self::TM_POMIK_E) / self::TM_MODUL;
        $meridianskiLok = ($n - self::TM_POMIK_N) / self::TM_MODUL;

        $mu = $meridianskiLok /
            ($a * (1 - $e2 / 4 - 3 * $e2 ** 2 / 64 - 5 * $e2 ** 3 / 256));

        $e1 = (1 - sqrt(1 - $e2)) / (1 + sqrt(1 - $e2));

        // širina nožišča (footpoint latitude)
        $fi1 = $mu +
            (3 * $e1 / 2 - 27 * $e1 ** 3 / 32) * sin(2 * $mu) +
            (21 * $e1 ** 2 / 16 - 55 * $e1 ** 4 / 32) * sin(4 * $mu) +
            (151 * $e1 ** 3 / 96) * sin(6 * $mu) +
            (1097 * $e1 ** 4 / 512) * sin(8 * $mu);

        $c1 = $ep2 * cos($fi1) ** 2;
        $t1 = tan($fi1) ** 2;
        $n1 = $a / sqrt(1 - $e2 * sin($fi1) ** 2);
        $r1 = $a * (1 - $e2) / (1 - $e2 * sin($fi1) ** 2) ** 1.5;
        $d = $vzhod / $n1;

        $fi = $fi1 - ($n1 * tan($fi1) / $r1) * (
            $d ** 2 / 2 -
            (5 + 3 * $t1 + 10 * $c1 - 4 * $c1 ** 2 - 9 * $ep2) * $d ** 4 / 24 +
            (61 + 90 * $t1 + 298 * $c1 + 45 * $t1 ** 2 - 252 * $ep2 - 3 * $c1 ** 2) * $d ** 6 / 720
        );

        $lambda = deg2rad(self::TM_MERIDIAN) + (
            $d -
            (1 + 2 * $t1 + $c1) * $d ** 3 / 6 +
            (5 - 2 * $c1 + 28 * $t1 - 3 * $c1 ** 2 + 8 * $ep2 + 24 * $t1 ** 2) * $d ** 5 / 120
        ) / cos($fi1);

        return ['lat' => rad2deg($fi), 'lon' => rad2deg($lambda)];
    }

    /**
     * Podatki o naloženem modelu
     *
     * @param string $smer Smer pretvorbe (self::D96_V_D48 ali self::D48_V_D96)
     * @return array<string, mixed>
     */
    public function modelInfo(string $smer = self::D96_V_D48): array
    {
        $this->nalozi($smer);

        return [
            'model' => 'GURS, vsedržavna trikotniška transformacija 4.0',
            'smer' => $smer == self::D96_V_D48 ? 'D96/TM -> D48/GK' : 'D48/GK -> D96/TM',
            'vvt' => count($this->vvt[$smer]),
            'trikotniki' => count($this->trikotniki[$smer]),
        ];
    }

    /**
     * Pretvorba koordinat v izbrani smeri
     *
     * @param string $smer Smer pretvorbe (self::D96_V_D48 ali self::D48_V_D96)
     * @param float $c1 Vzhodna koordinata izvornega sistema
     * @param float $c2 Severna koordinata izvornega sistema
     * @return array<int, mixed> Ciljni koordinati in oznaka trikotnika
     * @throws \OutOfBoundsException Če točka ne leži v nobenem trikotniku modela
     */
    private function pretvori(string $smer, float $c1, float $c2): array
    {
        $this->nalozi($smer);

        foreach ($this->trikotniki[$smer] as $trikotnik) {
            if (
                $c1 < $trikotnik['min1'] || $c1 > $trikotnik['max1'] ||
                $c2 < $trikotnik['min2'] || $c2 > $trikotnik['max2']
            ) {
                continue;
            }

            $utezi = $this->baricentricneKoordinate($trikotnik['oglisca'], $c1, $c2);
            if ($utezi === null) {
                continue;
            }

            if (
                $utezi[0] < -self::TOLERANCA_TRIKOTNIKA ||
                $utezi[1] < -self::TOLERANCA_TRIKOTNIKA ||
                $utezi[2] < -self::TOLERANCA_TRIKOTNIKA
            ) {
                continue;
            }

            // točka, ki sovpada z virtualno vezno točko, dobi njene pripadajoče koordinate
            foreach ($trikotnik['oglisca'] as $zaporedna => $oglisce) {
                if (
                    abs($c1 - $oglisce['s1']) <= self::TOLERANCA_VVT &&
                    abs($c2 - $oglisce['s2']) <= self::TOLERANCA_VVT
                ) {
                    return [$oglisce['d1'], $oglisce['d2'], 'VVT:' . $trikotnik['id'][$zaporedna]];
                }
            }

            return [
                $trikotnik['A'] + $trikotnik['B'] * $c1 + $trikotnik['C'] * $c2,
                $trikotnik['D'] + $trikotnik['E'] * $c1 + $trikotnik['F'] * $c2,
                implode('-', $trikotnik['id']),
            ];
        }

        throw new \OutOfBoundsException(sprintf(
            'Točka (%s, %s) ne leži v območju modela GURS 4.0; ekstrapolacija ni dovoljena.',
            $c1,
            $c2
        ));
    }

    /**
     * Baricentrične koordinate točke glede na oglišča trikotnika v izvornem sistemu
     *
     * @param array<int, array<string, float>> $oglisca Oglišča trikotnika
     * @param float $c1 Vzhodna koordinata izvornega sistema
     * @param float $c2 Severna koordinata izvornega sistema
     * @return array<int, float>|null Tri uteži ali null, če je trikotnik izrojen
     */
    private function baricentricneKoordinate(array $oglisca, float $c1, float $c2): ?array
    {
        [$a, $b, $c] = $oglisca;

        $imenovalec = ($b['s2'] - $c['s2']) * ($a['s1'] - $c['s1']) +
            ($c['s1'] - $b['s1']) * ($a['s2'] - $c['s2']);

        if (abs($imenovalec) < 0.000000000001) {
            return null;
        }

        $u = (($b['s2'] - $c['s2']) * ($c1 - $c['s1']) + ($c['s1'] - $b['s1']) * ($c2 - $c['s2'])) / $imenovalec;
        $v = (($c['s2'] - $a['s2']) * ($c1 - $c['s1']) + ($a['s1'] - $c['s1']) * ($c2 - $c['s2'])) / $imenovalec;

        return [$u, $v, 1.0 - $u - $v];
    }

    /**
     * Naloži datoteki modela za izbrano smer pretvorbe
     *
     * @param string $smer Smer pretvorbe (self::D96_V_D48 ali self::D48_V_D96)
     * @return void
     * @throws \InvalidArgumentException Ob neznani smeri pretvorbe
     */
    private function nalozi(string $smer): void
    {
        if (isset($this->trikotniki[$smer])) {
            return;
        }

        if (!in_array($smer, [self::D96_V_D48, self::D48_V_D96])) {
            throw new \InvalidArgumentException(sprintf('Neznana smer pretvorbe koordinat: %s', $smer));
        }

        $this->vvt[$smer] = $this->naloziVvt($this->mapaModela . $smer . '_VVT4.csv');
        $this->trikotniki[$smer] = $this->naloziTrikotnike($this->mapaModela . $smer . '_PRM4.csv', $this->vvt[$smer]);
    }

    /**
     * Preberi virtualne vezne točke
     *
     * V datotekah modela GURS so stolpci: oznaka točke, ciljni koordinati,
     * izvorni koordinati.
     *
     * @param string $datoteka Pot do datoteke VVT
     * @return array<string, array<string, float>>
     * @throws \RuntimeException Ob neveljavni vrstici
     */
    private function naloziVvt(string $datoteka): array
    {
        $vvt = [];
        foreach ($this->vrstice($datoteka) as $vrstica) {
            if (count($vrstica) != 5) {
                throw new \RuntimeException(sprintf(
                    'Neveljavna vrstica v datoteki "%s": %s',
                    basename($datoteka),
                    implode(' ', $vrstica)
                ));
            }

            $vvt[(string)$vrstica[0]] = [
                's1' => (float)$vrstica[3],
                's2' => (float)$vrstica[4],
                'd1' => (float)$vrstica[1],
                'd2' => (float)$vrstica[2],
            ];
        }

        return $vvt;
    }

    /**
     * Preberi trikotnike s parametri afine transformacije
     *
     * @param string $datoteka Pot do datoteke PRM
     * @param array<string, array<string, float>> $vvt Virtualne vezne točke iste smeri
     * @return array<int, array<string, mixed>>
     * @throws \RuntimeException Ob neveljavni vrstici ali manjkajočem oglišču
     */
    private function naloziTrikotnike(string $datoteka, array $vvt): array
    {
        $trikotniki = [];
        foreach ($this->vrstice($datoteka) as $vrstica) {
            if (count($vrstica) != 9) {
                throw new \RuntimeException(sprintf(
                    'Neveljavna vrstica v datoteki "%s": %s',
                    basename($datoteka),
                    implode(' ', $vrstica)
                ));
            }

            $id = [(string)$vrstica[0], (string)$vrstica[1], (string)$vrstica[2]];
            $oglisca = [];
            $s1 = $s2 = [];
            foreach ($id as $oznaka) {
                if (!isset($vvt[$oznaka])) {
                    throw new \RuntimeException(sprintf('V modelu manjka virtualna vezna točka "%s".', $oznaka));
                }
                $oglisca[] = $vvt[$oznaka];
                $s1[] = $vvt[$oznaka]['s1'];
                $s2[] = $vvt[$oznaka]['s2'];
            }

            $parametri = array_map('floatval', array_slice($vrstica, 3, 6));

            $trikotniki[] = [
                'id' => $id,
                'oglisca' => $oglisca,
                'A' => $parametri[0],
                'B' => $parametri[1],
                'C' => $parametri[2],
                'D' => $parametri[3],
                'E' => $parametri[4],
                'F' => $parametri[5],
                'min1' => min($s1),
                'max1' => max($s1),
                'min2' => min($s2),
                'max2' => max($s2),
            ];
        }

        if (empty($trikotniki)) {
            throw new \RuntimeException(sprintf('Datoteka modela "%s" je prazna.', basename($datoteka)));
        }

        return $trikotniki;
    }

    /**
     * Beri datoteko modela vrstico za vrstico in jo razdeli na stolpce
     *
     * @param string $datoteka Pot do datoteke
     * @return iterable<array<int, string>>
     * @throws \RuntimeException Če datoteke ni mogoče prebrati
     */
    private function vrstice(string $datoteka): iterable
    {
        if (!is_file($datoteka) || !is_readable($datoteka)) {
            throw new \RuntimeException(sprintf('Manjka datoteka modela koordinat: %s', $datoteka));
        }

        $datotecniRocaj = fopen($datoteka, 'rb');
        if ($datotecniRocaj === false) {
            throw new \RuntimeException(sprintf('Datoteke modela ni mogoče odpreti: %s', $datoteka));
        }

        try {
            while (($vrstica = fgets($datotecniRocaj)) !== false) {
                $vrstica = trim($vrstica);
                if ($vrstica === '' || substr($vrstica, 0, 1) == '#') {
                    continue;
                }

                yield preg_split('/\s+/', $vrstica) ?: [];
            }
        } finally {
            fclose($datotecniRocaj);
        }
    }
}

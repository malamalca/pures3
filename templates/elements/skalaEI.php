<?php
/**
 * Skala kazalnika energetske izkaznice z oznakami vrednosti.
 *
 * Skala je razdeljena na odseke. Vsak odsek pokriva interval vrednosti [od, do] in zavzame
 * delež širine traku. Odsek ima lahko svojo barvo in oznako (npr. energijski razred), sicer
 * se trak izriše z barvnim prehodom od zelene do rdeče. Vrednost nad zadnjo mejo skale se
 * prikaže na koncu traku (npr. "300+").
 *
 * Prikaz je sestavljen iz navadnih html elementov, ker wkhtmltopdf ne zna izrisati SVG grafike.
 *
 * @var \App\Core\View $this
 * @var array<array{od: float, do: float, sirina?: float, barva?: string, oznaka?: string}> $odseki Odseki skale
 * @var array<float> $koraki Vrednosti, ki se izpišejo ob traku; zadnja dobi pripono "+"
 * @var array<array{vrednost: float, polna?: bool, napis?: string, vrstica?: int, poravnava?: string}> $oznakeGor Puščice nad trakom
 * @var array<array{vrednost: float, polna?: bool, napis?: string, vrstica?: int, poravnava?: string}> $oznakeDol Puščice pod trakom
 * @var bool $stevilkeZgoraj Vrednosti skale izpiši nad trakom
 */

$oznakeGor = $oznakeGor ?? [];
$oznakeDol = $oznakeDol ?? [];
$stevilkeZgoraj = $stevilkeZgoraj ?? false;

$sirina = 660;
$trakLevo = 110;
$trakSirina = 500;
$trakVisina = 24;
$vrsticaVisina = 15;
$konica = 8;
$stevilkeVisina = 15;

$barvniPrehod = '#1E8F3E 0%, #8DC63F 22%, #F4E61B 50%, #F9A61A 72%, #ED1C24 100%';

// Deleži širine odsekov
$skupnaSirina = array_sum(array_map(fn($o) => $o['sirina'] ?? ($o['do'] - $o['od']), $odseki));
$xOdseki = [];
$x = 0.0;
foreach ($odseki as $odsek) {
    $w = ($odsek['sirina'] ?? ($odsek['do'] - $odsek['od'])) / $skupnaSirina * $trakSirina;
    $xOdseki[] = ['od' => $odsek['od'], 'do' => $odsek['do'], 'x' => $x, 'w' => $w] + $odsek;
    $x += $w;
}

/**
 * Položaj vrednosti na traku v slikovnih pikah od levega roba traku.
 */
$polozaj = function (float $vrednost) use ($xOdseki, $trakSirina): float {
    foreach ($xOdseki as $o) {
        if ($vrednost <= $o['do']) {
            $delez = $o['do'] > $o['od'] ? ($vrednost - $o['od']) / ($o['do'] - $o['od']) : 0;

            return max(0.0, $o['x'] + max(0.0, $delez) * $o['w']);
        }
    }

    return (float)$trakSirina;
};

/**
 * Višina območja za puščice z napisi.
 */
$visinaOznak = function (array $oznake) use ($vrsticaVisina, $konica): int {
    if (empty($oznake)) {
        return 0;
    }
    $vrstic = max(array_map(fn($o) => (int)($o['vrstica'] ?? 0), $oznake)) + 1;

    return $vrstic * $vrsticaVisina + $konica + 4;
};

$gorVisina = $visinaOznak($oznakeGor);
$dolVisina = $visinaOznak($oznakeDol);

$trakVrh = $gorVisina + ($stevilkeZgoraj ? $stevilkeVisina : 0);
$stevilkeVrh = $stevilkeZgoraj ? $gorVisina : $trakVrh + $trakVisina;
$dolVrh = $trakVrh + $trakVisina + ($stevilkeZgoraj ? 0 : $stevilkeVisina);
$visina = $dolVrh + $dolVisina;

$span = fn($levo, $vrh, $slog, $vsebina = '') => sprintf(
    '<span style="position:absolute;left:%dpx;top:%dpx;%s">%s</span>',
    (int)round($levo),
    (int)round($vrh),
    $slog,
    $vsebina
);

/**
 * Puščica (trikotnik) s konico na traku in napisom stran od traku.
 */
$puscica = function (array $oznaka, bool $gor) use (
    $span,
    $polozaj,
    $trakLevo,
    $trakVrh,
    $trakVisina,
    $dolVrh,
    $gorVisina,
    $vrsticaVisina,
    $konica
): string {
    $x = $trakLevo + $polozaj((float)$oznaka['vrednost']);
    $polna = $oznaka['polna'] ?? true;
    $vrstica = (int)($oznaka['vrstica'] ?? 0);
    $smer = $gor ? 'top' : 'bottom';
    $html = '';

    if ($gor) {
        $trikotnikVrh = $trakVrh - $konica - 1;
        $napisVrh = $gorVisina - $konica - 4 - ($vrstica + 1) * $vrsticaVisina;
        $crtaVrh = $napisVrh + $vrsticaVisina;
        $crtaVisina = $trikotnikVrh - $crtaVrh;
    } else {
        $trikotnikVrh = $trakVrh + $trakVisina + 1;
        $napisVrh = $dolVrh + $konica + 4 + $vrstica * $vrsticaVisina;
        $crtaVrh = $trikotnikVrh + $konica;
        $crtaVisina = $napisVrh - $crtaVrh;
    }

    // Napis je nad oziroma pod puščico; s črto se poveže, kadar je v oddaljeni vrstici
    if ($crtaVisina > 4) {
        $html .= $span($x, $crtaVrh, sprintf('width:1px;height:%dpx;background-color:#232022', $crtaVisina));
    }
    $html .= $span(
        $x - 1 - $konica,
        $trikotnikVrh - ($gor ? 0 : 1),
        sprintf(
            'width:0;height:0;border-left:%1$dpx solid transparent;border-right:%1$dpx solid transparent;' .
            'border-%2$s:%3$dpx solid #232022',
            $konica + 1,
            $smer,
            $konica + 1
        )
    );
    if (!$polna) {
        $html .= $span(
            $x - $konica + 2,
            $trikotnikVrh + ($gor ? 1 : 3),
            sprintf(
                'width:0;height:0;border-left:%1$dpx solid transparent;border-right:%1$dpx solid transparent;' .
                'border-%2$s:%3$dpx solid #FFFFFF',
                $konica - 2,
                $smer,
                $konica - 3
            )
        );
    }
    if (!empty($oznaka['napis'])) {
        // Napis je lahko na sredini, levo (konča se pred puščico) ali desno (začne se za puščico)
        $poravnava = $oznaka['poravnava'] ?? 'sredina';
        $napisLevo = ['levo' => $x - 300 - $konica - 2, 'desno' => $x + $konica + 2][$poravnava] ?? $x - 150;
        $html .= $span(
            $napisLevo,
            $napisVrh,
            sprintf(
                'width:300px;height:%1$dpx;line-height:%1$dpx;font-size:12px;text-align:%2$s;white-space:nowrap',
                $vrsticaVisina,
                ['levo' => 'right', 'desno' => 'left'][$poravnava] ?? 'center'
            ),
            $oznaka['napis']
        );
    }

    return $html;
};
?>
<div class="skalaEI" style="position:relative;width:<?= $sirina ?>px;height:<?= $visina ?>px">
<?php
    // Vodoravni črti nad in pod trakom
    echo $span(0, $trakVrh - 3, sprintf('width:%dpx;height:1px;background-color:#BDBDBD', $sirina));
    echo $span(0, $trakVrh + $trakVisina + 2, sprintf('width:%dpx;height:1px;background-color:#BDBDBD', $sirina));

foreach ($xOdseki as $o) {
    if (!empty($o['barva'])) {
        echo $span(
            $trakLevo + $o['x'],
            $trakVrh,
            sprintf(
                'width:%1$dpx;height:%2$dpx;line-height:%2$dpx;background-color:%3$s;color:#232022;' .
                'font-size:12px;font-weight:bold;text-align:center;overflow:hidden',
                (int)ceil($o['w']),
                $trakVisina,
                $o['barva']
            ),
            $o['oznaka'] ?? ''
        );
    }
}
if (empty($xOdseki[0]['barva'])) {
    echo $span(
        $trakLevo,
        $trakVrh,
        sprintf(
            'width:%1$dpx;height:%2$dpx;background:-webkit-linear-gradient(left, %3$s);' .
            'background:linear-gradient(to right, %3$s)',
            $trakSirina,
            $trakVisina,
            $barvniPrehod
        )
    );
}

    // Vrednosti skale
    $zadnji = count($koraki) - 1;
foreach ($koraki as $i => $korak) {
    $x = $trakLevo + $polozaj((float)$korak);
    echo $span(
        $x - 30,
        $stevilkeVrh,
        sprintf(
            'width:60px;height:%1$dpx;line-height:%1$dpx;font-size:10px;text-align:center;color:#444444',
            $stevilkeVisina
        ),
        $this->numFormat($korak, 0) . ($i == $zadnji ? '+' : '')
    );
}

foreach ($oznakeGor as $oznaka) {
    echo $puscica($oznaka, true);
}
foreach ($oznakeDol as $oznaka) {
    echo $puscica($oznaka, false);
}
?>
</div>

<?php
/**
 * Opozorilo ob prekoračitvi dovoljene korigirane specifične potrebne toplote za ogrevanje.
 *
 * Šesti odstavek 11. člena pravilnika (Ur. l. RS, št. 70/22 in spremembe) dopušča pri energetsko
 * manj zahtevni stavbi prekoračitev Q'H,nd,dov,kor,an največ 20 %, in sicer le, kadar kazalnika ni
 * mogoče izpolniti z najboljšimi tržnimi tehnologijami ali ukrepi niso stroškovno učinkoviti.
 * Takrat se upošteva kompenzacijski faktor YH,nd, prekoračitev pa mora biti utemeljena
 * v tehničnem poročilu.
 *
 * @var \App\Core\View $this
 * @var \stdClass $stavba
 */

if (
    !isset($stavba->specLetnaToplota) || !isset($stavba->dovoljenaSpecLetnaToplota) ||
    $stavba->specLetnaToplota <= $stavba->dovoljenaSpecLetnaToplota
) {
    return;
}

$najvecja = $stavba->najvecjaSpecLetnaToplota ?? $stavba->dovoljenaSpecLetnaToplota * 1.2;
$prekoracitev = ($stavba->specLetnaToplota / $stavba->dovoljenaSpecLetnaToplota - 1) * 100;

if ($stavba->prekoracitevQHndDopustna ?? ($stavba->specLetnaToplota <= $najvecja)) {
    $opozorilo = sprintf(
        'Q\'<sub>H,nd,an</sub> (%s kWh/m²an) presega Q\'<sub>H,nd,dov,kor,an</sub> (%s kWh/m²an) za %s %%. ' .
        'Prekoračitev do 20 %% je po šestem odstavku 11. člena pravilnika dopustna le, kadar kazalnika ni ' .
        'mogoče izpolniti z najboljšimi tržnimi tehnologijami ali ukrepi niso stroškovno učinkoviti; ' .
        'upošteva se kompenzacijski faktor Y<sub>H,nd</sub>, prekoračitev pa je treba utemeljiti v tehničnem poročilu.',
        $this->numFormat($stavba->specLetnaToplota, 2),
        $this->numFormat($stavba->dovoljenaSpecLetnaToplota, 2),
        $this->numFormat($prekoracitev, 1)
    );
} else {
    $opozorilo = sprintf(
        'Q\'<sub>H,nd,an</sub> (%s kWh/m²an) presega Q\'<sub>H,nd,dov,kor,an</sub> (%s kWh/m²an) za %s %%, ' .
        'kar je več od največje dopustne prekoračitve 20 %% (%s kWh/m²an) po šestem odstavku 11. člena ' .
        'pravilnika. Kompenzacija s faktorjem Y<sub>H,nd</sub> ni dopustna, stavba zahtev ne izpolnjuje; ' .
        'korigirana primarna energija je zgolj informativna.',
        $this->numFormat($stavba->specLetnaToplota, 2),
        $this->numFormat($stavba->dovoljenaSpecLetnaToplota, 2),
        $this->numFormat($prekoracitev, 1),
        $this->numFormat($najvecja, 2)
    );
}
?>
<p class="opozorilo">
    <?= $opozorilo ?>
</p>

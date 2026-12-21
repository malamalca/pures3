<?php
    use App\Calc\GF\Stavbe\MerilaStavbe;
    use App\Core\App;

    /**
     * Grafični prikaz kazalnikov energetske izkaznice: potrebna toplota za ogrevanje z razredom,
     * dovedena energija za delovanje TSS ter primarna energija in izpusti CO2.
     *
     * @var \App\Core\View $this
     * @var string $projectId
     * @var \stdClass $splosniPodatki
     * @var \stdClass $stavba
     * @var \stdClass|null $refStavba
     */

    $povezave = '<p class="actions">' .
        '<a class="button" href="' . App::url('/pures/projekti/view/' . $projectId) . '">&larr; Nazaj</a> ' .
        '<a class="button" href="' . App::url('/pures/projekti/kazalniki/' . $projectId) . '">Kazalniki sNES</a> ' .
        '<a class="button active" href="' . App::url('/pures/projekti/izkaznica/' . $projectId) . '">Kazalniki EI</a>' .
        '</p>';

    // Nezahtevna stavba kazalnikov EI ne izračuna (NezahtevnaStavba::analiza), zato razreda ne pripišemo
if ($stavba->vrsta == 'nezahtevna') {
    echo $povezave;
    ?>
<h1>Kazalniki energetske izkaznice "<?= h($splosniPodatki->stavba->naziv) ?>"</h1>
<p>Za energetsko nezahtevne stavbe se kazalniki energetske izkaznice ne izračunajo.</p>
    <?php

    return;
}

    // Energijski razredi glede na Q'NH; širine odsekov so povzete po obrazcu izkaznice
    $razredi = [
        ['oznaka' => 'A1', 'od' => 0, 'do' => 10, 'sirina' => 22, 'barva' => '#1E8F3E'],
        ['oznaka' => 'A2', 'od' => 10, 'do' => 15, 'sirina' => 25, 'barva' => '#2E9B46'],
        ['oznaka' => 'B1', 'od' => 15, 'do' => 25, 'sirina' => 27, 'barva' => '#4FAE4A'],
        ['oznaka' => 'B2', 'od' => 25, 'do' => 35, 'sirina' => 28, 'barva' => '#6DBB46'],
        ['oznaka' => 'C', 'od' => 35, 'do' => 60, 'sirina' => 67, 'barva' => '#8DC63F'],
        ['oznaka' => 'D', 'od' => 60, 'do' => 105, 'sirina' => 91, 'barva' => '#F4E61B'],
        ['oznaka' => 'E', 'od' => 105, 'do' => 150, 'sirina' => 105, 'barva' => '#FDB913'],
        ['oznaka' => 'F', 'od' => 150, 'do' => 210, 'sirina' => 117, 'barva' => '#F47B20'],
        ['oznaka' => 'G', 'od' => 210, 'do' => 300, 'sirina' => 148, 'barva' => '#ED1C24'],
    ];

    $povrsina = $stavba->ogrevanaPovrsina > 0 ? $stavba->ogrevanaPovrsina : 1;

    $potrebnaToplota = (float)$stavba->specLetnaToplota;
    $razred = end($razredi)['oznaka'];
foreach ($razredi as $r) {
    if ($potrebnaToplota <= $r['do']) {
        $razred = $r['oznaka'];
        break;
    }
}

    $dovedenaEnergija = $stavba->neutezenaDovedenaEnergija / $povrsina;
    $primarnaEnergija = (float)$stavba->specificnaPrimarnaEnergija;
    $izpustCO2 = $stavba->izpustCO2 / $povrsina;

    // Mejna vrednost sNES - enako kot pri kazalnikih sNES
    $mejaSNES = MerilaStavbe::mejaEnergije($stavba, $refStavba ?? null);

    $enota = 'kWh/(m<sup>2</sup>a)';
    $napis = fn($vrednost, $enota) => '<b>' . $this->numFormat($vrednost, 0) . '</b> ' . $enota;

    $naslov = fn($besedilo) => '<div style="width:660px;margin:18px 0 8px 0;padding:3px 6px;box-sizing:border-box;' .
        'border-top:2px solid #6E6E6E;background-color:#EEF3D2;font-size:15px">' . $besedilo . '</div>';
?>
<?= $povezave ?>

<h1>Kazalniki energetske izkaznice "<?= h($splosniPodatki->stavba->naziv) ?>"</h1>

<div class="kazalnikiEI">
<?= $naslov('Potrebna toplota za ogrevanje') ?>
<?= $this->element('elements' . DS . 'skalaEI', [
    'odseki' => $razredi,
    'koraki' => [0, 10, 15, 25, 35, 60, 105, 150, 210, 300],
    'oznakeGor' => [
        ['vrednost' => $potrebnaToplota, 'napis' => 'Razred <b>' . $razred . '</b> &nbsp; ' .
            $napis($potrebnaToplota, $enota)],
    ],
]) ?>

<?= $naslov('Dovedena energija za delovanje stavbe TSS v stavbi') ?>
<?= $this->element('elements' . DS . 'skalaEI', [
    'odseki' => [['od' => 0, 'do' => 600]],
    'koraki' => [0, 100, 200, 300, 400, 500, 600],
    'oznakeGor' => [
        ['vrednost' => $dovedenaEnergija, 'napis' => $napis($dovedenaEnergija, $enota)],
    ],
]) ?>

<?= $naslov('Primarna energija in emisije CO<sub>2</sub>') ?>
<?php
    $oznakePrimarna = [];
if ($mejaSNES !== null) {
    // Napisa se ne smeta prekrivati, zato je napis meje sNES na nasprotni strani kot napis stavbe
    $oznakePrimarna[] = [
        'vrednost' => $mejaSNES,
        'polna' => true,
        'napis' => 'sNES ' . $napis($mejaSNES, $enota),
        'poravnava' => $mejaSNES <= $primarnaEnergija ? 'levo' : 'desno',
    ];
}
    $oznakePrimarna[] = [
        'vrednost' => $primarnaEnergija,
        'polna' => false,
        'napis' => $napis($primarnaEnergija, $enota),
        'poravnava' => $mejaSNES === null ? 'sredina' : ($mejaSNES <= $primarnaEnergija ? 'desno' : 'levo'),
    ];
    ?>
<?= $this->element('elements' . DS . 'skalaEI', [
    'odseki' => [['od' => 0, 'do' => 600]],
    'koraki' => [0, 100, 200, 300, 400, 500, 600],
    'oznakeGor' => $oznakePrimarna,
]) ?>
<?= $this->element('elements' . DS . 'skalaEI', [
    'odseki' => [['od' => 0, 'do' => 175]],
    'koraki' => [0, 25, 50, 75, 100, 125, 150, 175],
    'stevilkeZgoraj' => true,
    'oznakeDol' => [
        ['vrednost' => $izpustCO2, 'napis' => $napis($izpustCO2, 'kg/(m<sup>2</sup>a)')],
    ],
]) ?>
</div>

<table border="1" width="100%" style="margin-top:24px">
    <tr>
        <td colspan="3"><h2>Vrednosti na grafičnem prikazu</h2></td>
    </tr>
    <tr>
        <td>Letna potrebna toplota za ogrevanje na enoto neto uporabne površine</td>
        <td>Q'<sub>NH</sub></td>
        <td class="center"><?= $this->numFormat($potrebnaToplota, 1) ?> <?= $enota ?></td>
    </tr>
    <tr>
        <td>Energijski razred</td>
        <td></td>
        <td class="center"><b><?= $razred ?></b></td>
    </tr>
    <tr>
        <td>Dovedena energija za delovanje TSS na enoto neto uporabne površine</td>
        <td>E'<sub>del,an</sub></td>
        <td class="center"><?= $this->numFormat($dovedenaEnergija, 1) ?> <?= $enota ?></td>
    </tr>
    <tr>
        <td>Specifična potrebna skupna primarna energija</td>
        <td>E'<sub>Ptot,an</sub></td>
        <td class="center"><?= $this->numFormat($primarnaEnergija, 1) ?> <?= $enota ?></td>
    </tr>
<?php
if ($mejaSNES !== null) {
    ?>
    <tr>
        <td>Mejna vrednost sNES (<?= $stavba->vrsta == 'zahtevna' ?
            'referenčna stavba' : 'dovoljena korigirana vrednost' ?>)</td>
        <td></td>
        <td class="center"><?= $this->numFormat($mejaSNES, 1) ?> <?= $enota ?></td>
    </tr>
    <?php
}
?>
    <tr>
        <td>Izpusti ogljikovega dioksida na enoto neto uporabne površine</td>
        <td>M'<sub>CO2,an</sub></td>
        <td class="center"><?= $this->numFormat($izpustCO2, 1) ?> kg/(m<sup>2</sup>a)</td>
    </tr>
</table>

<?php
    use App\Core\App;
    use App\Lib\Calc;
?>
<p class="actions">
<a class="button" href="<?= App::url('/pures/projekti/view/' . $projectId) ?>">&larr; Nazaj</a>
<?php
    foreach ($sistemi as $s) {
?>
<a class="button<?= $s->id == $sistem->id ? ' active' : '' ?>" href="<?= App::url('/pures/TSS/fotovoltaika/' . $projectId . '/' . $s->id) ?>"><?= $s->id ?></a>
<?php
    }
?>
</p>
<h1>Analiza fotonapetostnega sistema "<?= h($sistem->id) ?>"</h1>
<?php
    $lokacija = $sistem->lokacija ?? 'stavba';
    if ($lokacija != 'stavba') {
?>
<p class="opozorilo">
<?php
        if ($lokacija == 'istaTP') {
?>
    <b>Status sistema:</b> sistem za proizvodnjo električne energije iz OVE v neposredni bližini stavbe,
    priključen v javno omrežje iste transformatorske postaje, kot je priključena stavba.
    Upošteva se skladno s 14. členom, 2. odstavek, 4. alineja ter 2. členom, 10. točka Pravilnika
    o učinkoviti rabi energije v stavbah (PURES-3) in točko 9.3 TSG-1-004:2022.
<?php
        } else {
?>
    <b>Status sistema:</b> oddaljeni sistem za pridobivanje energentov OVE, upoštevan z lastniškim ali
    solastniškim deležem skladno s 14. členom, 3. odstavek PURES-3. Sistem se upošteva le pri dokazovanju
    ROVE<sub>min</sub>, ne pa pri skupni potrebni primarni energiji E<sub>Ptot,an</sub> (TSG-1-004:2022, t. 9.2).
    Uporaba je dopustna, če ROVE<sub>min</sub> ni mogoče zagotoviti z OVE v, na, ob stavbi ali v njeni
    neposredni bližini; to je treba utemeljiti v tehničnem poročilu.
<?php
        }
        if (!empty($sistem->opisLokacije)) {
?>
    <br /><b>Opis in dokazila:</b> <?= h($sistem->opisLokacije) ?>
<?php
        }
?>
</p>
<?php
    }
?>
<table border="1">
    <tr>
        <td colspan="2">Lokacija sistema:</td>
        <td colspan="2"><?= h($sistem->lokacijaNaziv ?? 'v, na ali ob stavbi') ?></td>
    </tr>
<?php
    if (!empty($sistem->lokacijaPravnaPodlaga)) {
?>
    <tr>
        <td colspan="2">Pravna podlaga:</td>
        <td colspan="2"><?= h($sistem->lokacijaPravnaPodlaga) ?></td>
    </tr>
<?php
    }
    if (!empty($sistem->lastnistvoVrsta)) {
?>
    <tr>
        <td colspan="2">Lastništvo elektrarne:</td>
        <td colspan="2"><?= $sistem->lastnistvoVrsta == 'solastnik' ? 'solastnik' : 'lastnik' ?></td>
    </tr>
    <tr>
        <td>Lastniški delež (pripisan stavbi):</td>
        <td>d<sub>last</sub></td>
        <td><?= $this->numFormat(($sistem->delezLastnistva ?? 1) * 100, 1) ?></td>
        <td>%</td>
    </tr>
<?php
        if (!empty($sistem->lastnistvoOpis)) {
?>
    <tr>
        <td colspan="2">Dokazila o lastništvu:</td>
        <td colspan="2"><?= h($sistem->lastnistvoOpis) ?></td>
    </tr>
<?php
        }
    }
?>
    <tr>
        <td>Površina PV modulov:</td>
        <td>A<sub>PV</sub></td>
        <td><?= $sistem->povrsina ?></td>
        <td>m²</td>
    </tr>
    <tr>
        <td colspan="2">Orientacija:</td>
        <td colspan="2"><?= $sistem->orientacija ?></td>
    </tr>
    <tr>
        <td colspan="2">Naklon:</td>
        <td><?= $sistem->naklon ?></td>
        <td>°</td>
    </tr>
    <tr>
        <td colspan="2">Vgradnja PV modulov:</td>
        <td colspan="2"><?= $sistem->vgradnja ?></td>
    </tr>
    <tr>
        <td colspan="2">Vrsta sončnih celic:</td>
        <td colspan="2"><?= $sistem->vrsta ?></td>
    </tr>
    <tr>
        <td>Koeficient vršne moči:</td>
        <td>K<sub>pk</sub></td>
        <td><?= $this->numFormat($sistem->koeficientMoci, 1) ?></td>
        <td>kW/m²</td>
    </tr>
    <tr>
        <td>Nazivna moč fotonapetostnega sistema:</td>
        <td>P<sub>pk</sub></td>
        <td><?= $this->numFormat($sistem->nazivnaMoc, 1) ?></td>
        <td>kW</td>
    </tr>
</table>


<br />
<table border="1">
    <thead>
        <tr>
            <td></td>
            <?= implode(PHP_EOL, array_map(fn($mes) => '<td class="center">' . $mes . '</td>', Calc::MESECI)) ?>
            <td class="center">kWh/an</td>
        </tr>
    </thead>
    <tr>
        <td><span title="Skupna potrebna električna energija za delovanje TSS stavbe">E<sub>B,us,tot,m</sub>; E<sub>B,us,tot,m,an</sub></td>
        <?= implode(PHP_EOL, array_map(fn($mesecnaVrednost) => '<td class="center">' . $this->numFormat($mesecnaVrednost, 1) . '</td>', $sistem->potrebnaEnergija)) ?>
        <th class="right"><?= $this->numFormat(array_sum($sistem->potrebnaEnergija), 0) ?></th>
    </tr>
    <tr>
        <td><span title="Celotna energija sončnega obsevanja">E<sub>PV,pr,m</sub>; E<sub>PV,pr,m,an</sub></td>
        <?= implode(PHP_EOL, array_map(fn($mesecnaVrednost) => '<td class="center">' . $this->numFormat($mesecnaVrednost, 1) . '</td>', $sistem->proizvedenaElektricnaEnergija)) ?>
        <th class="right"><?= $this->numFormat(array_sum($sistem->proizvedenaElektricnaEnergija), 0) ?></th>
    </tr>
    <tr>
        <td><span title="Celotna energija sončnega obsevanja">f<sub>match,m</sub></td>
        <?= implode(PHP_EOL, array_map(fn($mesecnaVrednost) => '<td class="center">' . $this->numFormat($mesecnaVrednost, 2) . '</td>', $sistem->faktorUjemanja)) ?>
        <th class="right">-</th>
    </tr>
    <tr>
        <td><span title="Porabljena energija v objektu">E<sub>PV,used,m</sub>; E<sub>PV,used,m,an</sub></td>
        <?= implode(PHP_EOL, array_map(fn($mesecnaVrednost) => '<td class="center">' . $this->numFormat($mesecnaVrednost, 1) . '</td>', $sistem->porabljenaEnergija)) ?>
        <th class="right"><?= $this->numFormat(array_sum($sistem->porabljenaEnergija), 0) ?></th>
    </tr>
    <tr>
        <td><span title="Oddana energija v omrežje">E<sub>PV,exp,m</sub>; E<sub>PV,exp,m,an</sub></td>
        <?= implode(PHP_EOL, array_map(fn($mesecnaVrednost) => '<td class="center">' . $this->numFormat($mesecnaVrednost, 1) . '</td>', $sistem->oddanaElektricnaEnergija)) ?>
        <th class="right"><?= $this->numFormat(array_sum($sistem->oddanaElektricnaEnergija), 0) ?></th>
    </tr>
</table>
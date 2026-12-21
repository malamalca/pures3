<?php
    use App\Core\App;

    use App\Calc\Hrup\ZunanjiHrup\Izbire\ObmocjeZascitePredHrupom;
    use App\Calc\Hrup\ZunanjiHrup\Izbire\VrstaKazalcevHrupa;
    $okolje = $splosniPodatki->zunanjiHrup ?? null;
    if (!isset($okolje->kazalciHrupa)) {
        echo '<p>Za izjavo manjkajo kazalci zunanjega hrupa.</p>';
        return;
    }
    $lastni = $okolje->kazalciHrupa === 'lastni';
    $opozorila = [];
    if (empty($prostori) && empty($zracniHrup) && empty($udarniHrup) && empty($odmevniHrup)) {
        $opozorila[] = 'Za presojo ni izračunov.';
    }
    foreach ($prostori ?? [] as $prostor) {
        if ($prostor->Rw < $prostor->minRw) {
            $opozorila[] = $prostor->id . ' (zunanji hrup) ne ustreza';
        }
    }
    foreach ($zracniHrup ?? [] as $element) {
        if (!isset($element->minRw)) {
            $opozorila[] = $element->id . ' (zvok v zraku) nima podane minimalne zahteve';
        } elseif ($element->Rw < $element->minRw) {
            $opozorila[] = $element->id . ' (zvok v zraku) ne ustreza';
        }
    }
    foreach ($udarniHrup ?? [] as $element) {
        if ($element->Lnw > $element->minLnw) {
            $opozorila[] = $element->id . ' (udarni hrup) ne ustreza';
        }
    }
    foreach ($odmevniHrup ?? [] as $prostor) {
        if (($prostor->skladnost->ustreza ?? null) !== true) {
            $opozorila[] = $prostor->id . ' (odmevni hrup) ' .
                (isset($prostor->skladnost->ustreza) ? 'ne ustreza' : 'brez določljive ocene');
        }
    }
?>
<p class="actions">
<a class="button" href="<?= App::url('/hrup/projekti/view/' . $projectId) ?>">&larr; Nazaj</a>
</p>
<h2>Izjava izdelovalca elaborata zaščite pred hrupom</h2>
<p>Po Pravilniku o zaščiti pred hrupom v stavbah (Uradni list RS, št. 10/12) </p>
<table width="100%">
    <tr>
        <td class="w-30">Objekt:</td>
        <td class="w-70"><?= h($splosniPodatki->stavba->naziv) ?></td>
    </tr>
    <tr>
        <td class="w-30">Lokacija:</td>
        <td class="w-70"><?= h(implode(', ', $splosniPodatki->stavba->parcele)) ?>
            k.o. <?= h($splosniPodatki->stavba->KO) ?></td>
    </tr>
    <tr>
        <td class="w-30">CC-Si Klasifikacija:</td>
        <td class="w-70"><?= h($splosniPodatki->stavba->klasifikacija) ?></td>
    </tr>
    <tr>
        <td class="w-30">Ravni hrupa:</td>
        <td class="w-70"><?= VrstaKazalcevHrupa::from($splosniPodatki->zunanjiHrup->kazalciHrupa) == VrstaKazalcevHrupa::GledeNaObmocje ? 'glede na območje' : 'izmerjene ali izračunane' ?></td>
    </tr>
    <?php if ($lastni) { ?>
    <?php foreach ($okolje->vrednostiHrupa as $oznaka => $vrednost) { ?>
    <tr>
        <td class="w-30"><?= h($oznaka) ?></td>
        <td class="w-70"><?= h($vrednost) ?> dBA</td>
    </tr>
    <?php } ?>
    <?php } else { ?>
    <tr>
        <td class="w-30">Območje varstva pred hrupom:</td>
        <td class="w-70"><?= h($splosniPodatki->zunanjiHrup->obmocje) ?>. območje</td>
    </tr>
    <tr>
        <td class="w-30">Okoljska meja zunanjega hrupa:</td>
        <td class="w-70"><?= ObmocjeZascitePredHrupom::from($splosniPodatki->zunanjiHrup->obmocje)->kazalci('Ldvn') ?> dBA</td>
    </tr>
    <?php } ?>
    <tr><td colspan="2">&nbsp;</td></tr>
    <tr><td colspan="2">&nbsp;</td></tr>
    <tr><td colspan="2">&nbsp;</td></tr>
    <tr><td colspan="2">&nbsp;</td></tr>
    <?php if ($opozorila) { ?>
    <tr><td colspan="2"><strong>Pred podpisom je treba preveriti naslednje rezultate.</strong>
        <ul><?php foreach ($opozorila as $opomba) { ?><li><?= h($opomba) ?></li><?php } ?></ul>
    </td></tr>
    <?php } else { ?>
    <tr><td colspan="2">Spodaj podpisani izdelovalec elaborata Zaščite pred hrupom izjavljam, da je elaborat skladen z veljavnim  pravilnikom in tehnično smernico.</td></tr>
    <?php } ?>
    <tr><td colspan="2">&nbsp;</td></tr>
    <tr><td colspan="2">&nbsp;</td></tr>
    <tr><td colspan="2">&nbsp;</td></tr>
    <tr>
        <td class="w-100" colspan="2">
            <?= h($splosniPodatki->datum) ?>
            <div style="float:right;"><?= h($splosniPodatki->izdelovalec) ?></div>
        </td>
    </tr>
    <tr><td colspan="2">&nbsp;</td></tr>
</table>

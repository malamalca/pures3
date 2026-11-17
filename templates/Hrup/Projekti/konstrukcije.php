<?php
    use App\Calc\Hrup\Elementi\Izbire\TipKonstrukcije;
    use App\Calc\Hrup\Elementi\Izbire\VrstaDodatnegaSloja;
    use App\Core\App;
    use App\Lib\Calc;
    use App\Lib\CalcKonstrukcije;
    use App\Lib\Charts\Chart;
?>
<p class="actions">
    <a class="button" href="<?= App::url('/hrup/projekti/view/' . $projectId) ?>">&larr; Nazaj</a>
</p>

<h1>Konstrukcije projekta</h1>
<?php
    // Spekter po tercah: tabela z vrstico frekvenc in vrstico vrednosti; spekter, daljši od 16 terc
    // (50 Hz do 5000 Hz), se razdeli v dva dela, da se prilega širini strani.
    $tabelaSpektra = function (array $spekter, string $oznaka) {
        $deli = count($spekter) > 16 ? array_chunk($spekter, (int)ceil(count($spekter) / 2), true) : [$spekter];
        $html = '<table border="1">';
        foreach ($deli as $del) {
            $html .= '<tr><th class="nowrap">f [Hz]</th>' .
                implode('', array_map(fn($fq) => '<td class="center">' . $fq . '</td>', array_keys($del))) . '</tr>';
            $html .= '<tr><th class="nowrap">' . $oznaka . '</th>' .
                implode('', array_map(fn($v) => '<td class="center">' . $this->numFormat($v, 0) . '</td>', $del)) .
                '</tr>';
        }

        return $html . '</table>';
    };
?>
<?php
    foreach ($konstrukcije as $konstrukcija) {
?>
    
    <table>
    <tr>
        <td colspan="3" class="strong big" style="border-bottom: solid 1px black;"><?= h($konstrukcija->id) ?> - <?= h($konstrukcija->naziv) ?></td>
    </tr>
    <tr>
        <td>Površinska masa:</td>
        <td class="right">m'=</td>
        <td><?= $this->numFormat($konstrukcija->povrsinskaMasa, 1) ?> kg/m²</td>
    </tr>
    <?php
        if ($konstrukcija->tipKonstrukcije == 'zahtevna') {
    ?>
    <tr>
        <td>Izolativnost:</td>
        <td class="right">R =</td>
        <td>
            <?= $tabelaSpektra(json_decode(json_encode($konstrukcija->R), true), 'R [dB]') ?>
        </td>
    </tr>
    <tr>
        <?php
            // graf z referenčno krivuljo le na tercah vrednotenja (100 Hz do 3150 Hz)
            $fqs = Calc::FREKVENCE_TERCE;
            $Rs = json_decode(json_encode($konstrukcija->R), true);
            $elevatedRFs = array_map(fn($el) => $el + ($Rs[500] - Calc::RF[7]), Calc::RF);

            $data = ['series' => [$elevatedRFs, Calc::terceVrednotenja($Rs) ?? []], 'category' => $fqs];
            $png = (new Chart($data, ['equalSpacing' => true, 'seriesColor' => ['808080', 'ff00a0'], 'seriesThickness' => [4, 8]]))->draw();
        ?>
        <td>Graf:</td>
        <td class="right">&nbsp;</td>
        <td><img src="data:image/png;base64,<?= base64_encode($png) ?>" style="width: 300px"/></td>
    </tr>
    <?php
        }
    ?>
    <tr>
        <td>Ovrednotena izolativnost:</td>
        <td class="right nowrap">Rw (C; C<sub>tr</sub>)=</td>
        <td>
            <?= $this->numFormat($konstrukcija->Rw, 0) ?>
            (<?= $this->numFormat($konstrukcija->C, 0) ?>; <?= $this->numFormat($konstrukcija->Ctr, 0) ?>) dB
        </td>
    </tr>
    <?php
        $i = 1;
        foreach ($konstrukcija->dodatniSloji as $dodatniSloj) {
    ?>
        <tr>
            <td class="left strong" colspan="3">Dodatni sloj <?= $i ?></td>
        </tr>
        <tr>
            <td colspan="2">Opis:</td>
            <td class="strong"><?= h($dodatniSloj->naziv) ?></td>
        </tr>
        <tr>
            <td colspan="2">Vrsta:</td>
            <td class="strong"><?= h(VrstaDodatnegaSloja::from($dodatniSloj->vrsta)->naziv()) ?></td>
        </tr>
        <tr>
            <td>Površinska masa:</td>
            <td class="right">m'=</td>
            <td><?= $this->numFormat($dodatniSloj->povrsinskaMasa, 1) ?> kg/m²</td>
        </tr>
        <?php
            if (isset($dodatniSloj->dR)) {
        ?>
        <tr>
            <td>Vpliv na hrup v zraku:</td>
            <td class="right">&Delta;R<?= empty($dodatniSloj->dRspekter) ? '' : '<sub>w</sub>' ?>=</td>
            <td><?= $this->numFormat($dodatniSloj->dR, 0) ?> dB</td>
        </tr>
        <?php
            }
        ?>
        <?php
            if (!empty($dodatniSloj->dRspekter)) {
                $dRs = json_decode(json_encode($dodatniSloj->dRspekter), true);
        ?>
        <tr>
            <td>Izboljšanje po tercah:</td>
            <td class="right">&Delta;R =</td>
            <td>
                <?= $tabelaSpektra($dRs, '&Delta;R [dB]') ?>
            </td>
        </tr>
        <?php
            }
        ?>
        <?php
            if (isset($dodatniSloj->dLw)) {
        ?>
        <tr>
            <td>Vpliv na udarni hrup:</td>
            <td class="right">&Delta;L<sub>w</sub>=</td>
            <td><?= $this->numFormat($dodatniSloj->dLw, 0) ?> dB</td>
        </tr>
        <?php
            }
        ?>
        <?php
            if ($dodatniSloj->vrsta == 'elasticen' && isset($dodatniSloj->dinamicnaTogost)) {
        ?>
        <tr>
            <td>Dinamična togost:</td>
            <td class="right">S<sub>D</sub>=</td>
            <td><?= $this->numFormat($dodatniSloj->dinamicnaTogost, 1) ?> NM/m³</td>
        </tr>
        <?php
            }
        ?>
        <?php
            if ($dodatniSloj->vrsta == 'nepritrjen' && isset($dodatniSloj->sirinaMedprostora)) {
        ?>
        <tr>
            <td>Širina medprostora:</td>
            <td class="right">d=</td>
            <td><?= $this->numFormat($dodatniSloj->sirinaMedprostora, 3) ?> m</td>
        </tr>
        <?php
            }
        ?>
    <?php
            $i++;
        }
    ?>
    <?php
        if (!empty($konstrukcija->RSkupaj)) {
            $RsSkupaj = json_decode(json_encode($konstrukcija->RSkupaj), true);
    ?>
    <tr>
        <td>Izolativnost z dodatnimi sloji:</td>
        <td class="right">R =</td>
        <td>
            <?= $tabelaSpektra($RsSkupaj, 'R [dB]') ?>
        </td>
    </tr>
    <?php
        }
    ?>
    <?php
        foreach ($konstrukcija->opozorila ?? [] as $opozorilo) {
    ?>
    <tr>
        <td>Opozorilo:</td>
        <td class="right">&nbsp;</td>
        <td><?= h($opozorilo) ?></td>
    </tr>
    <?php
        }
    ?>
    </table>

    <br /><br />
<?php
    }
?>
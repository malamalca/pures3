<?php
    use App\Calc\Hrup\ZunanjiHrup\Fasada;
    use App\Core\App;
    use App\Lib\Calc;
    use App\Lib\Charts\Chart;

    $podroben = ($prostor->model ?? 'poenostavljen') == 'podroben';

    // Spekter po tercah: navpična tabela (frekvenca, vrednost), desno od nje graf enake višine
    // z referenčno krivuljo SIST EN ISO 717-1, premaknjeno na ovrednoteno vrednost Rw.
    // Višina vrstic je določena v elementih (ne v CSS), da je enaka na spletu in v PDF.
    $spekterZGrafom = function ($spekter, float $Rw, string $oznaka): string {
        $R = json_decode((string)json_encode($spekter), true);
        $visinaVrstice = 16;
        $celica = 'style="height: ' . $visinaVrstice . 'px; line-height: ' . $visinaVrstice . 'px; ' .
            'padding: 0 6px; font-size: 11px;"';

        $tabela = '<table border="1"><tr>' .
            '<th class="center nowrap" ' . $celica . '>f [Hz]</th>' .
            '<th class="center nowrap" ' . $celica . '>' . $oznaka . '</th></tr>';
        foreach ($R as $fq => $vrednost) {
            $tabela .= '<tr><td class="right" ' . $celica . '>' . $fq . '</td>' .
                '<td class="center" ' . $celica . '>' . $this->numFormat($vrednost, 0) . '</td></tr>';
        }
        $tabela .= '</table>';

        $graf = '';
        $terce = Calc::terceVrednotenja($R);
        if ($terce !== null) {
            $referencna = array_map(fn($ref) => $ref + $Rw - Calc::RF[7], Calc::RF);
            $png = (new Chart(
                ['series' => [$referencna, $terce], 'category' => Calc::FREKVENCE_TERCE],
                ['equalSpacing' => true, 'seriesColor' => ['808080', 'ff00a0'], 'seriesThickness' => [5, 9]]
            ))->draw();
            // vrstice z vmesnimi robovi (1 px): (n + 1) vrstic in n + 2 robov
            $visina = (count($R) + 1) * $visinaVrstice + count($R) + 2;
            $graf = '<img src="data:image/png;base64,' . base64_encode($png) . '" ' .
                'style="height: ' . $visina . 'px; width: auto; display: block;"/>';
        }

        return '<table><tr>' .
            '<td style="vertical-align: top; padding: 0;">' . $tabela . '</td>' .
            '<td style="vertical-align: top; padding: 0 0 0 12px;">' . $graf . '</td>' .
            '</tr></table>';
    };
?>
<p class="actions">
    <a class="button" href="<?= App::url('/hrup/projekti/view/' . $projectId) ?>">&larr; Nazaj</a>
</p>
<h1>Zunanji hrup</h1>
<table width="100%">
    <tr>
        <td colspan="2" class="w-30">Št.:</td>
        <td colspan="2" class="left strong"><?= h($prostor->id) ?></td>
    </tr>
    <tr>
        <td colspan="2" class="w-30">Naziv prostora:</td>
        <td colspan="2" class="left strong"><?= h($prostor->naziv) ?></td>
    </tr>
    <tr>
        <td class="w-20">Prostornina:</td>
        <td class="w-10 right strong">V=</td>
        <td colspan="2" class="left strong"><?= $this->numFormat($prostor->prostornina, 1) ?> m³</td>
    </tr>
    <tr>
        <td class="w-20">Površina ovoja:</td>
        <td class="w-10 right strong">S<sub>f</sub>=</td>
        <td colspan="2" class="left strong"><?= $this->numFormat($prostor->Sf, 1) ?> m²</td>
    </tr>
    <tr>
        <td class="w-20">Absorbcijska površina:</td>
        <td class="w-10 right strong">A<sub>f</sub>=</td>
        <td colspan="2" class="left strong"><?= $this->numFormat($prostor->Af, 1) ?> m²</td>
    </tr>
    <tr>
        <td class="w-20">Odmevni čas:</td>
        <td class="w-10 right strong">t<sub>0</sub>=</td>
        <td colspan="2" class="left strong"><?= $this->numFormat($prostor->odmevniCas, 1) ?> s</td>
    </tr>
    <tr>
        <td class="w-20">Nivo hrupa v prostoru:</td>
        <td class="w-10 right strong">L<sub>notri, max</sub>=</td>
        <td colspan="2" class="left strong"><?= h($prostor->Lmax) ?> dBA</td>
    </tr>
    <tr>
        <td class="w-20">Nivo zunanjega hrupa:</td>
        <td class="w-10 right strong">L<sub>zunaj, 2m</sub>=</td>
        <td colspan="2" class="left strong"><?= h($prostor->Lzunaj) ?> dBA (vnos za prostor)</td>
    </tr>
    <tr>
        <td class="w-20">Model izračuna:</td>
        <td class="w-10 right strong">&nbsp;</td>
        <td colspan="2" class="left strong">
            <?= $podroben ?
                'podroben, po tercah (SIST EN 12354-3, 4.2; vrednotenje SIST EN ISO 717-1)' :
                'poenostavljen' ?>
            <?php if ($podroben) { ?>
                <br />Enoštevilčne vrednosti elementov so informativne. Fasada se sešteva po tercah.
            <?php } ?>
        </td>
    </tr>
</table>
<?php
    foreach ($prostor->fasade as $k => $fasada) {
?>
    
    <table width="100%">
    <tr class="title"><th colspan="4"><h2>Fasada <?= ($k+1) ?></h2></th></tr>
    <tr>
        <td class="w-20">Površina:</td>
        <td class="w-10 right strong">A=</td>
        <td colspan="2" class="left strong"><?= $this->numFormat($fasada->povrsina) ?> m²</td>
    </tr>
    <tr>
        <td class="w-20">Faktor oblike:</td>
        <td class="w-10 right strong">&Delta;L<sub>fs</sub>=</td>
        <td colspan="2" class="left strong"><?= $this->numFormat($fasada->deltaL_fasada, 0) ?> dB</td>
    </tr>
    <tr>
        <td class="w-30" colspan="2">Vpliv prometa:</td>
        <td colspan="2" class="left strong"><?= $fasada->vplivPrometa ? 'DA' : 'NE' ?></td>
    </tr>
    <tr>
        <td colspan="4" class="left">
            <table border="1" width="100%">
                <tr>
                    <th class="center strong">Z. št.</th>
                    <th class="left strong">Šifra</th>
                    <th class="left strong">Naziv konstrukcije</th>
                    <th class="center strong">Povr. masa<br/>[kg/m²]</th>
                    <th class="center strong">R<sub>w</sub> (C; C<sub>tr</sub>)</th>
                    <th class="center strong">R<sub>p,w</sub> (C; C<sub>tr</sub>)</th>
                    <th class="center strong">Št.</th>
                    <th class="center strong">Površina kosa<br />[m²]</th>
                    <th class="center strong">Delež vseh kosov</th>
                    <th class="center strong">R<sub>p,w</sub>+C<?= $fasada->vplivPrometa ? '<sub>tr</sub>' : '' ?></th>
                </tr>
            <?php
                $k = 1;
                if (count($fasada->konstrukcije) > 0) {
                    foreach ($fasada->konstrukcije as $konstrukcija) {
                        $libKons = array_first_callback($konstrukcije, fn($k) => $k->id == $konstrukcija->idKonstrukcije);
            ?>
                <tr>
                    <td class="center"><?= $k ?>.</td>
                    <td class="left"><?= h($libKons->id) ?></td>
                    <td class="left">
                        <?= h($libKons->naziv) ?>
                        <?php
                            if (!empty($libKons->dodatniSloji)) {
                                foreach ($libKons->dodatniSloji as $dodatniSloj) {
                        ?>
                            <div class="small">
                                + <?= h($dodatniSloj->naziv) ?>
                                (
                                    m'=<?= $this->numFormat($dodatniSloj->povrsinskaMasa, 1) ?> kg/m²
                                    <?php if ($dodatniSloj->vrsta == 'elasticen' && isset($dodatniSloj->dinamicnaTogost)) echo ', s<sub>D</sub>=' . $this->numFormat($dodatniSloj->dinamicnaTogost, 1) . ' MN/m³'; ?>
                                    <?php if ($dodatniSloj->vrsta == 'nepritrjen' && isset($dodatniSloj->sirinaMedprostora)) echo ', d=' . $this->numFormat($dodatniSloj->sirinaMedprostora, 1) . ' m'; ?>
                                )
                            </div>
                        <?php
                                }
                            }
                        ?>
                    </td>
                    <td class="center"><?= $this->numFormat($libKons->povrsinskaMasa, 1) ?> 
                    <td class="center">
                        <span clas="nowrap">
                        <?= $this->numFormat($libKons->Rw, 0) ?> 
                        (<?= $this->numFormat($libKons->C, 0) ?>; <?= $this->numFormat($libKons->Ctr, 0) ?>)
                        </span>
                        <?php
                            foreach ($libKons->dodatniSloji as $slojIx => $dodatniSloj) {
                        ?>
                            <div class="small">
                                &Delta;R<sub>sloj <?= ($slojIx+1) ?></sub> =<?= $this->numFormat($dodatniSloj->dR, 0) ?> dB
                            </div>
                        <?php
                            }
                        ?>
                    </td>
                    <td class="center nowrap">
                        <?= $this->numFormat($konstrukcija->Rw, 0) ?> 
                        (<?= $this->numFormat($konstrukcija->C, 0) ?>; <?= $this->numFormat($konstrukcija->Ctr, 0) ?>)
                    </td>
                    <td class="center"><?= $this->numFormat($konstrukcija->stevilo, 0) ?></td>
                    <td class="center"><?= $this->numFormat($konstrukcija->povrsina, 2) ?></td>
                    <td class="center"><?= $this->numFormat(Fasada::delez($konstrukcija, $fasada->povrsina), 2) ?></td>
                    <td class="center"><?= $this->numFormat($konstrukcija->Rw + ($fasada->vplivPrometa ? $konstrukcija->Ctr : $konstrukcija->C), 0) ?> dB
                        <?php if (!$podroben) { ?>
                        <br /><?= sprintf('%.1E', Fasada::prispevek($konstrukcija, $fasada->povrsina, $fasada->vplivPrometa)) ?>
                        <?php } ?>
                    </td>
                </tr>
            <?php
                        $k++;
                    }
                }
            ?>
            <?php
                if (count($fasada->oknaVrata) > 0) {
                    foreach ($fasada->oknaVrata as $konstrukcija) {
                        $libOknaVrata = array_first_callback($oknaVrata, fn($k) => $k->id == $konstrukcija->idOknaVrata);
            ?>
                <tr>
                    <td class="center"><?= $k  ?>.</td>
                    <td class="left"><?= h($libOknaVrata->id) ?></td>
                    <td class="left"><?= h($libOknaVrata->naziv) ?></td>
                    <td class="left">&nbsp;</td>
                    <td class="center">
                        <span class="nowrap"><?= $this->numFormat($libOknaVrata->Rw, 0) ?> 
                        (<?= $this->numFormat($libOknaVrata->C, 0) ?>; <?= $this->numFormat($libOknaVrata->Ctr, 0) ?>)</span><br />
                        <div class="small">
                            &Delta;R<sub>TSG</sub> =<?= $this->numFormat($libOknaVrata->dR, 0) ?> dB
                        </div>
                    </td>
                    <td class="center nowrap">
                        <?= $this->numFormat($konstrukcija->Rw, 0) ?> 
                        (<?= $this->numFormat($konstrukcija->C, 0) ?>; <?= $this->numFormat($konstrukcija->Ctr, 0) ?>)
                    </td>
                    <td class="center"><?= $this->numFormat($konstrukcija->stevilo, 0) ?></td>
                    <td class="center"><?= $this->numFormat($konstrukcija->povrsina, 2) ?></td>
                    <td class="center"><?= $this->numFormat(Fasada::delez($konstrukcija, $fasada->povrsina), 2) ?></td>
                    <td class="center"><?= $this->numFormat($konstrukcija->Rw + ($fasada->vplivPrometa ? $konstrukcija->Ctr : $konstrukcija->C), 0) ?> dB
                        <?php if (!$podroben) { ?>
                        <br /><?= sprintf('%.1E', Fasada::prispevek($konstrukcija, $fasada->povrsina, $fasada->vplivPrometa)) ?>
                        <?php } ?>
                    </td>
                </tr>
            <?php
                        $k++;
                    }
                }
            ?>
            <?php
                if (count($fasada->maliElementi) > 0) {
                    foreach ($fasada->maliElementi as $konstrukcija) {
                        $libMaliElement = array_first_callback($maliElementi, fn($k) => $k->id == $konstrukcija->idMaliElement);
            ?>
                <tr>
                    <td class="center"><?= $k  ?>.</td>
                    <td class="left"><?= h($libMaliElement->id) ?></td>
                    <td class="left"><?= h($libMaliElement->naziv) ?></td>
                    <td class="left">&nbsp;</td>
                    <td class="center">
                        <span class="nowrap"><?= $this->numFormat($libMaliElement->Rw, 0) ?> 
                        (<?= $this->numFormat($libMaliElement->C, 0) ?>; <?= $this->numFormat($libMaliElement->Ctr, 0) ?>)</span><br />
                        <?php
                            if (isset($konstrukcija->dolzina)) {
                        ?>
                        <div class="small">
                            L =<?= $this->numFormat($konstrukcija->dolzina, 2) ?> m
                        </div>
                        <?php
                            }
                        ?>
                    </td>
                    <td class="center nowrap">
                        <?= $this->numFormat($konstrukcija->Rw, 0) ?> 
                        (<?= $this->numFormat($konstrukcija->C, 0) ?>; <?= $this->numFormat($konstrukcija->Ctr, 0) ?>)
                    </td>
                    <td class="center"><?= $this->numFormat($konstrukcija->stevilo, 0) ?></td>
                    <td class="center">&nbsp;</td>
                    <td class="center"><?= $this->numFormat(Fasada::delez($konstrukcija, $fasada->povrsina), 2) ?></td>
                    <td class="center"><?= $this->numFormat($konstrukcija->Rw + ($fasada->vplivPrometa ? $konstrukcija->Ctr : $konstrukcija->C), 0) ?> dB
                        <?php if (!$podroben) { ?>
                        <br /><?= sprintf('%.1E', Fasada::prispevek($konstrukcija, $fasada->povrsina, $fasada->vplivPrometa)) ?>
                        <?php } ?>
                    </td>
                </tr>
            <?php
                        $k++;
                    }
                }
            ?>
                <tr>
                    <th class="center">&nbsp;</th>
                    <th class="right strong" colspan="7">Skupaj:</th>
                    <th class="right strong">R<sub>w</sub><?= $podroben ? ' (C; C<sub>tr</sub>)' : '' ?> = </th>
                    <th class="center strong nowrap">
                        <?= $this->numFormat($fasada->Rw, $podroben ? 0 : 1) ?>
                        <?= $podroben ?
                            '(' . $this->numFormat($fasada->C, 0) . '; ' . $this->numFormat($fasada->Ctr, 0) . ')' :
                            '' ?> dB
                    </th>
                </tr>
            </table>
        </td>
    </tr>
</table>
<?php
        if ($podroben) {
?>
<table width="100%">
    <tr>
        <td class="left">
            Izolirnost fasade po tercah (z &Delta;L<sub>fs</sub>):
            <span class="small">stolpec R<sub>p,w</sub>+C je pri podrobnem modelu informativen</span>
        </td>
    </tr>
    <tr><td class="left"><?= $spekterZGrafom($fasada->R, $fasada->Rw, 'R [dB]') ?></td></tr>
</table>
<?php
        }
?>
<?php
    }
?>

<table width="100%" border="1">
    <tr class="title"><th colspan="4"><h3>Ovoj prostora</h3></th></tr>
    <tr>
        <th class="strong">Z. št.:</th>
        <th class="center strong">Površina fasade<br />[m²]</th>
        <th class="center strong">Razmerje površin<br />S<sub>i</sub>/S<sub>f</sub></th>
        <th class="center strong">Ocenjena izolirnost<br />R<sub>w</sub><?= $podroben ? ' (C; C<sub>tr</sub>)' : '' ?></th>
    </tr>
<?php
    $i = 1;
    foreach ($prostor->fasade as $fasada) {
?>
    <tr>
        <td>Fasada <?= $i ?></td>
        <td class="center"><?= $this->numFormat($fasada->povrsina) ?></td>
        <td class="center"><?= $this->numFormat($fasada->povrsina / $prostor->Sf, 2) ?>
        <td class="center">
            <?php if ($podroben) { ?>
            <?= $this->numFormat($fasada->Rw, 0) ?> (<?= $this->numFormat($fasada->C, 0) ?>; <?= $this->numFormat($fasada->Ctr, 0) ?>) dB
            <?php } else { ?>
            <?= $this->numFormat($fasada->Rw, 1) ?> dB
            <?php } ?>
        </td>
    </tr>
<?php
        $i++;
    }
?>
    <tr>
        <th class="center">&nbsp;</th>
        <th class="right strong">Skupaj ovoj:</th>
        <th class="right strong">
            R<sub>w</sub><?= $podroben ? ' + ' . ($prostor->prilagoditveniFaktor == 'Ctr' ? 'C<sub>tr</sub>' : 'C') : '' ?> =
        </th>
        <th class="center strong"><?= $this->numFormat($prostor->Rw + 10 * log10($prostor->Sf / $prostor->Af) - $prostor->korekcijaBocnegaPrenosa, 1) ?> dB</th>
    </tr>
</table>

<?php
    if ($podroben) {
?>
<table width="100%">
    <tr><td class="left">Izolirnost prostora po tercah (R'(f) = R<sub>ovoj</sub>(f) - 10 log(S<sub>f</sub>/A<sub>f</sub>) + korekcija):</td></tr>
    <tr><td class="left"><?= $spekterZGrafom($prostor->R, (float)$prostor->RwSpekter, 'R\' [dB]') ?></td></tr>
</table>
<?php
    }
?>

<table width="100%" border="1">
    <tr class="title"><th colspan="4"><h3>Skupaj za prostor</h3></th></tr>
    <tr>
        <td class="right strong" colspan="2">Izolirnost ovoja:</td>
        <td class="right strong">&nbsp;</td>
        <td class="center strong"><?= $this->numFormat($prostor->Rw + 10 * log10($prostor->Sf / $prostor->Af) - $prostor->korekcijaBocnegaPrenosa, 1) ?> dB</td>
    </tr>
    <tr>
        <td class="right strong" colspan="2">Vpliv prostora:</td>
        <td class="right strong">&nbsp;</td>
        <td class="center strong">- <?= $this->numFormat(10 * log10($prostor->Sf / $prostor->Af), 1) ?> dB</td>
    </tr>
    <tr>
        <td class="right strong" colspan="2">Korekcija bočnega prenosa:</td>
        <td class="right strong">&nbsp;</td>
        <td class="center strong"><?= $this->numFormat($prostor->korekcijaBocnegaPrenosa, 1) ?> dB</td>
    </tr>
    <?php
        if ($podroben) {
    ?>
    <tr>
        <td class="right strong" colspan="2">Ovrednotena izolirnost (SIST EN ISO 717-1):</td>
        <td class="right strong nowrap">R'<sub>w</sub> (C; C<sub>tr</sub>) = </td>
        <td class="center strong nowrap">
            <?= $this->numFormat($prostor->RwSpekter, 0) ?>
            (<?= $this->numFormat($prostor->C, 0) ?>; <?= $this->numFormat($prostor->Ctr, 0) ?>) dB
        </td>
    </tr>
    <tr>
        <td class="right strong" colspan="2">Prilagoditveni faktor (<?= $prostor->prilagoditveniFaktor == 'Ctr' ? 'vpliv prometa' : 'brez vpliva prometa' ?>):</td>
        <td class="right strong"><?= $prostor->prilagoditveniFaktor == 'Ctr' ? 'C<sub>tr</sub>' : 'C' ?> = </td>
        <td class="center strong"><?= $this->numFormat($prostor->prilagoditveniFaktor == 'Ctr' ? $prostor->Ctr : $prostor->C, 0) ?> dB</td>
    </tr>
    <?php
        }
    ?>
    <tr>
        <td class="right strong" colspan="2">Skupaj:</td>
        <td class="right strong">R'<sub>s,w</sub> = </td>
        <td class="center strong"><?= $this->numFormat($prostor->Rw, 1) ?> dB</td>
    </tr>
    <tr>
        <td class="right strong" colspan="2">Min. zahteva:</td>
        <td class="right strong">R'<sub>min,w</sub> = </td>
        <td class="center strong"><?= $this->numFormat($prostor->minRw, 1) ?> dB</td>
    </tr>
    <tr>
        <td class="right strong" colspan="3">USTREZNOST:</td>
        <td class="center strong <?= $prostor->Rw >= $prostor->minRw ? 'green' : 'red' ?>">
            <?= $prostor->Rw >= $prostor->minRw ? 'DA' : 'NE' ?>
        </td>
    </tr>
    <tr>
        <td class="right strong" colspan="2">Nivo hrupa v prostoru:</td>
        <td class="right strong">L<sub>notri</sub> = </td>
        <td class="center strong"><?= $this->numFormat($prostor->Lzunaj - $prostor->Rw, 1) ?> dBA</td>
    </tr>
</table>

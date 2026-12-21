<?php
declare(strict_types=1);

namespace App\Command\Pures;

use App\Core\App;
use App\Core\Command;
use App\Core\Configure;
use App\Core\PDF\PdfFactory;
use App\Core\PDF\PdfMerger;
use App\Core\PdfView;
use App\Core\TechnicalReport;

class PdfIzvoz extends Command
{
    /**
     * Command run routine
     *
     * @param string|null $projectId Project id.
     * @param array|null $args Additional arguments
     * @return void
     */
    public function run($projectId = null, ...$args)
    {
        parent::run();

        $pdfEngine = Configure::read('PDF.engine');
        $pdfLayout = Configure::read('PDF.' . $pdfEngine . '.layout');

        $view = new PdfView([], ['layout' => $pdfLayout]);
        $view->set('projectId', $projectId);
        $view->set('splosniPodatki', App::loadProjectData('Pures', $projectId, 'splosniPodatki'));
        $view->set('okolje', App::loadProjectCalculation('Pures', $projectId, 'okolje'));

        $stavba = App::loadProjectCalculation('Pures', $projectId, 'stavba');
        $view->set('stavba', $stavba);
        if ($stavba->vrsta == 'zahtevna') {
            $refStavba = App::loadProjectCalculation('Pures', $projectId, 'Ref' . DS . 'stavba');
            $view->set('refStavba', $refStavba);
        }

        $view->set('sistemi', App::loadProjectCalculation('Pures', $projectId, 'TSS' . DS));

        $tKons = App::loadProjectCalculation('Pures', $projectId, 'konstrukcije' . DS . 'transparentne') ?? [];
        $ntKons = App::loadProjectCalculation('Pures', $projectId, 'konstrukcije' . DS . 'netransparentne') ?? [];
        $view->set('tKons', $tKons);
        $view->set('ntKons', $ntKons);

        // cone.json ne vsebuje celotnih konstrukcij — predloge jih poiščejo v mapah po idKonstrukcije
        $ntKonsMap = [];
        foreach ($ntKons as $kons) {
            $ntKonsMap[$kons->id] = $kons;
        }
        $tKonsMap = [];
        foreach ($tKons as $kons) {
            $tKonsMap[$kons->id] = $kons;
        }
        $view->set('ntKonsMap', $ntKonsMap);
        $view->set('tKonsMap', $tKonsMap);

        $view->set('cone', (array)(App::loadProjectCalculation('Pures', $projectId, 'cone') ?? []));

        if ($stavba->vrsta == 'nezahtevna') {
            $energentiSistema = json_decode((string)json_encode($stavba->vgrajeniSistemi), true);
            $vgrajeniSistemi = array_keys(get_object_vars($stavba->vgrajeniSistemi));
            $view->set('sistemiOHT', []);
            $view->set('sistemiRazsvetljave', []);
            $view->set('sistemiPrezracevanja', []);
            $view->set('sistemiSTPE', []);
        } else {
            $view->set(
                'sistemiOHT',
                (array)App::loadProjectCalculation('Pures', $projectId, 'TSS' . DS . 'ogrevanje')
            );
            $view->set(
                'sistemiRazsvetljave',
                (array)App::loadProjectCalculation('Pures', $projectId, 'TSS' . DS . 'razsvetljava')
            );
            $view->set(
                'sistemiPrezracevanja',
                (array)App::loadProjectCalculation('Pures', $projectId, 'TSS' . DS . 'prezracevanje')
            );
            $view->set(
                'sistemiSTPE',
                (array)App::loadProjectCalculation('Pures', $projectId, 'TSS' . DS . 'fotovoltaika')
            );

            $vgrajeniSistemi = [];

            $tssOHT = App::loadProjectCalculation('Pures', $projectId, 'TSS' . DS . 'ogrevanje');
            $tssRazsvetljava = App::loadProjectCalculation('Pures', $projectId, 'TSS' . DS . 'razsvetljava');
            $tssPrezracevanje = App::loadProjectCalculation('Pures', $projectId, 'TSS' . DS . 'prezracevanje');
            $tssFotovoltaika = App::loadProjectCalculation('Pures', $projectId, 'TSS' . DS . 'fotovoltaika');

            $energentiSistema = [];
            if ($tssOHT) {
                foreach ($tssOHT as $sistem) {
                    /** @var \App\Calc\GF\TSS\OHTSistemi\OHTSistem $sistem */
                    if (isset($sistem->ogrevanje)) {
                        $vgrajeniSistemi[] = 'ogrevanje';
                        foreach ($sistem->energijaPoEnergentih as $energent => $energija) {
                            $energentiSistema['ogrevanje'][] = $energent;
                        }
                    }
                    if (isset($sistem->tsv)) {
                        $vgrajeniSistemi[] = 'tsv';
                        foreach ($sistem->energijaPoEnergentih as $energent => $energija) {
                            $energentiSistema['tsv'][] = $energent;
                        }
                    }
                    if (isset($sistem->hlajenje)) {
                        $vgrajeniSistemi[] = 'hlajenje';
                        foreach ($sistem->energijaPoEnergentih as $energent => $energija) {
                            $energentiSistema['hlajenje'][] = $energent;
                        }
                    }
                    if (!isset($sistem->ogrevanje) && !isset($sistem->tsv) && !isset($sistem->hlajenje)) {
                        $vgrajeniSistemi[] = 'ogrevanje';
                        foreach ($sistem->energijaPoEnergentih as $energent => $energija) {
                            $energentiSistema['ogrevanje'][] = $energent;
                        }
                    }
                }
                // Sistem brez energije za dani namen (npr. hlajenje 0 kWh) nima energentov: seznam mora kljub temu obstajati
                foreach (['ogrevanje', 'tsv', 'hlajenje'] as $namen) {
                    if (in_array($namen, $vgrajeniSistemi, true)) {
                        $energentiSistema[$namen] ??= [];
                    }
                }
                if (isset($energentiSistema['ogrevanje'])) {
                    $energentiSistema['ogrevanje'] = array_unique($energentiSistema['ogrevanje']);
                }
                if (isset($energentiSistema['tsv'])) {
                    $energentiSistema['tsv'] = array_unique($energentiSistema['tsv']);
                }
                if (isset($energentiSistema['hlajenje'])) {
                    $energentiSistema['hlajenje'] = array_unique($energentiSistema['hlajenje']);
                }
            }

            if ($tssRazsvetljava) {
                $vgrajeniSistemi[] = 'razsvetljava';
                $energentiSistema['razsvetljava'] = [];
                foreach ($tssRazsvetljava as $sistem) {
                    foreach ($sistem->energijaPoEnergentih as $energent => $energija) {
                        $energentiSistema['razsvetljava'][] = $energent;
                    }
                }
                $energentiSistema['razsvetljava'] = array_unique($energentiSistema['razsvetljava']);
            }

            if ($tssPrezracevanje) {
                $vgrajeniSistemi[] = 'prezracevanje';
                $energentiSistema['prezracevanje'] = [];
                foreach ($tssPrezracevanje as $sistem) {
                    foreach ($sistem->energijaPoEnergentih as $energent => $energija) {
                        $energentiSistema['prezracevanje'][] = $energent;
                    }
                }
                $energentiSistema['prezracevanje'] = array_unique($energentiSistema['prezracevanje']);
            }

            if ($tssFotovoltaika) {
                $vgrajeniSistemi[] = 'fotovoltaika';
                $energentiSistema['fotovoltaika'] = [];
                foreach ($tssFotovoltaika as $sistem) {
                    foreach ($sistem->energijaPoEnergentih as $energent => $energija) {
                        $energentiSistema['fotovoltaika'][] = $energent;
                    }
                }
                $energentiSistema['fotovoltaika'] = array_unique($energentiSistema['fotovoltaika']);
            }
        }

        $view->set('energentiSistema', $energentiSistema);
        $view->set('vgrajeniSistemi', $vgrajeniSistemi);

        $this->izkaz($projectId, $view);
        $this->elaborat($projectId, $view);
    }

    /**
     * Izvoz elaborata v pdf
     *
     * @param string $projectId Project id.
     * @param \App\Core\View $view View object
     * @return void
     */
    private function elaborat($projectId, $view)
    {
        // Priloge se preverijo pred izrisom, da se napačna pot ne odkrije šele po izdelavi.
        /** @var \stdClass|null $podatkiProjekta */
        $podatkiProjekta = $view->get('splosniPodatki');
        $priloge = PdfMerger::resolvePriloge(
            $podatkiProjekta->priloge ?? [],
            App::getProjectFolder('Pures', $projectId, 'podatki')
        );

        $pdfEngine = Configure::read('PDF.engine');
        $pdf = PdfFactory::create($pdfEngine, Configure::read('PDF.' . $pdfEngine, []));

        // Predloge posameznih TSS prepišejo "sistemi" s svojo skupino sistemov
        $vsiSistemi = $view->get('sistemi');

        $pdf->newPage((string)$view->render('Projekti', 'naslovnica'));

        $sourceFilename = App::getProjectFolder('Pures', $projectId, 'podatki') . 'tehnicnoPorocilo.md';
        if (file_exists($sourceFilename)) {
            $porocilo = TechnicalReport::read($sourceFilename);
            if (!empty($porocilo)) {
                $porociloPages = explode('<!-- NEW PAGE -->', $porocilo);
                foreach ($porociloPages as $porociloPage) {
                    $view->set('porocilo', $porociloPage);
                    $porocilo = (string)$view->render('Projekti', 'porocilo');

                    $pdf->newPage($porocilo);
                }
            }
        }

        $pdf->newPage((string)$view->render('Projekti', 'view'));
        $pdf->newPage((string)$view->render('Projekti', 'analiza'));

        foreach ($view->get('ntKons') as $kons) {
            $view->set('kons', $kons);
            $pdf->newPage((string)$view->render('Konstrukcije', 'view'));
        }

        if (!empty($view->get('tKons'))) {
            $pdf->newPage((string)$view->render('Konstrukcije', 'transparentne'));
        }

        foreach ((array)$view->get('cone') as $cona) {
            $view->set('cona', $cona);
            $pdf->newPage((string)$view->render('Cone', 'ovoj'));
            $pdf->newPage((string)$view->render('Cone', 'analiza'));
        }

        foreach ($view->get('sistemiOHT') as $sistem) {
            $view->set('sistem', $sistem);
            $view->set('sistemi', $view->get('sistemiOHT'));
            $pdf->newPage((string)$view->render('TSS', 'oht'));
        }

        foreach ($view->get('sistemiPrezracevanja') as $sistem) {
            $view->set('sistem', $sistem);
            $view->set('sistemi', $view->get('sistemiPrezracevanja'));
            $pdf->newPage((string)$view->render('TSS', 'prezracevanje'));
        }

        foreach ($view->get('sistemiRazsvetljave') as $sistem) {
            $view->set('sistem', $sistem);
            $view->set('sistemi', $view->get('sistemiRazsvetljave'));
            $pdf->newPage((string)$view->render('TSS', 'razsvetljava'));
        }

        foreach ($view->get('sistemiSTPE') as $sistem) {
            $view->set('sistem', $sistem);
            $view->set('sistemi', $view->get('sistemiSTPE'));
            $pdf->newPage((string)$view->render('TSS', 'fotovoltaika'));
        }

        /** @var \stdClass|null $splosniPodatki */
        $splosniPodatki = $view->get('splosniPodatki');
        $imeElaborata = App::nazivVImeDatoteke($splosniPodatki->stavba->naziv ?? null);

        $pdfFolder = App::getProjectFolder('Pures', $projectId, 'pdf');
        if (!is_dir($pdfFolder)) {
            mkdir($pdfFolder, 0777, true);
        }

        $pdf->newPage((string)$view->render('Projekti', 'kazalniki'));
        // nezahtevna stavba kazalnikov energetske izkaznice ne izračuna
        if (($view->get('stavba')->vrsta ?? null) != 'nezahtevna') {
            $pdf->newPage((string)$view->render('Projekti', 'izkaznica'));
        }

        $view->set('sistemi', $vsiSistemi);
        $pdf->newPage((string)$view->render('Projekti', 'snes'));

        $elaboratFile = $pdfFolder . 'PuresElaborat' . $imeElaborata . '.pdf';
        $pdf->saveAs($elaboratFile);

        // Priloge iz splošnih podatkov se pripnejo na konec elaborata.
        PdfMerger::append($elaboratFile, $priloge, Configure::read('PDF.merge', []));
    }

    /**
     * Izvoz izkaza v pdf
     *
     * @param string $projectId Project id.
     * @param \App\Core\View $view View object.
     * @return void
     */
    private function izkaz($projectId, $view)
    {
        $splosniPodatki = $view->render('Izkazi', 'splosniPodatki');
        $podrocjeGf = $view->render('Izkazi', 'podrocjeGf');
        $podrocjeSnes = $view->render('Izkazi', 'podrocjeSNES');

        $pdfEngine = Configure::read('PDF.engine');
        $pdf = PdfFactory::create($pdfEngine, Configure::read('PDF.' . $pdfEngine, []));

        $pdf->newPage((string)$splosniPodatki);
        $pdf->newPage((string)$podrocjeGf);
        $pdf->newPage((string)$podrocjeSnes);

        /** @var \stdClass|null $splosniPodatki */
        $splosniPodatki = $view->get('splosniPodatki');
        $imeElaborata = App::nazivVImeDatoteke($splosniPodatki->stavba->naziv ?? null);

        $pdfFolder = App::getProjectFolder('Pures', $projectId, 'pdf');
        if (!is_dir($pdfFolder)) {
            mkdir($pdfFolder, 0777, true);
        }

        $pdf->saveAs($pdfFolder . 'PuresIzkaz' . $imeElaborata . '.pdf');
    }
}

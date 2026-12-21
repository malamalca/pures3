<?php
declare(strict_types=1);

namespace App\Command\Pures;

use App\Core\App;
use App\Core\Command;
use App\Core\TechnicalReport;
use App\Core\View;
use App\Core\Xml;

class XmlIzvoz extends Command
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

        $this->export($projectId);
        $this->ei($projectId);
        $this->out('Ustvarjen je projektni izvoz xml/export.xml.', 'success');
    }

    /**
     * Export PURES EI to XML
     *
     * @param string $projectId Project id.
     * @param array|null $args Additional arguments
     * @return void
     */
    public function ei($projectId, ...$args)
    {
        $stavba = App::loadProjectCalculation('Pures', $projectId, 'stavba');
        $xmlFolder = App::getProjectFolder('Pures', $projectId, 'xml');
        if (($stavba->vrsta ?? null) === 'nezahtevna') {
            if (is_file($xmlFolder . 'ei.xml')) {
                $prejsnji = 'ei-prejsnji-' . bin2hex(random_bytes(6)) . '.xml';
                if (!rename($xmlFolder . 'ei.xml', $xmlFolder . $prejsnji)) {
                    throw new \RuntimeException('Prejšnjega izvoza ei.xml ni mogoče preimenovati.');
                }
                $this->out("Prejšnji izvoz je shranjen kot xml/$prejsnji.", 'warning');
            }
            $this->out('Za nezahtevno stavbo izvoz xml/ei.xml ni bil ustvarjen.', 'warning');

            return;
        }
        if (!in_array($stavba->vrsta ?? null, ['manjzahtevna', 'zahtevna'], true)) {
            throw new \RuntimeException('Za izvoz EI je potreben veljaven izračun stavbe.');
        }
        $view = new View();
        $view->set('projectId', $projectId);
        $view->set('splosniPodatki', App::loadProjectData('Pures', $projectId, 'splosniPodatki'));
        $view->set('okolje', App::loadProjectCalculation('Pures', $projectId, 'okolje'));

        $view->set('stavba', $stavba);
        $view->set('cone', App::loadProjectCalculation('Pures', $projectId, 'cone'));

        $contents = $view->render('Projekti', 'ei');

        if (!$contents || !(new \DOMDocument())->loadXML($contents, LIBXML_NONET)) {
            throw new \RuntimeException('Neveljaven XML energetske izkaznice.');
        }
        App::writeFile($xmlFolder . 'ei.xml', $contents);
        $this->out('Ustvarjen je izvoz xml/ei.xml.', 'success');
        $this->out('RefKlima je izpuščena, ker ni ločenega izračuna za referenčno klimo.', 'warning');
    }

    /**
     * Export PURES project data to XML
     *
     * @param string $projectId Project id.
     * @param array|null $args Additional arguments
     * @return void
     */
    public function export($projectId, ...$args)
    {
        $export = [];
        $export['splosniPodatki'] = App::loadProjectData('Pures', $projectId, 'splosniPodatki');
        $export['cone'] = App::loadProjectData('Pures', $projectId, 'cone');
        foreach (['netransparentne', 'transparentne'] as $vrsta) {
            $export['konstrukcije'][$vrsta] = App::loadProjectData('Pures', $projectId, 'konstrukcije' . DS . $vrsta);
        }

        $sourceFilename = App::getProjectFolder('Pures', $projectId, 'podatki') . 'tehnicnoPorocilo.md';
        if (file_exists($sourceFilename)) {
            $porocilo = TechnicalReport::read($sourceFilename);
            if (!empty($porocilo)) {
                $export['tehnicnoPorocilo'] = $porocilo;
            }
        }

        $export['tss']['ogrevanje'] = App::loadProjectData('Pures', $projectId, 'TSS' . DS . 'ogrevanje');
        $export['tss']['razsvetljava'] = App::loadProjectData('Pures', $projectId, 'TSS' . DS . 'razsvetljava');
        $export['tss']['prezracevanje'] = App::loadProjectData('Pures', $projectId, 'TSS' . DS . 'prezracevanje');
        $export['tss']['fotovoltaika'] = App::loadProjectData('Pures', $projectId, 'TSS' . DS . 'fotovoltaika');

        /** @var \DOMDocument $xml */
        $xml = Xml::fromArray(['PHPures' => $export], ['format' => 'tags', 'return' => 'domdocument']);
        $xml->preserveWhiteSpace = false;
        $xml->formatOutput = true;
        $xml = $xml->saveXML();

        $xmlFolder = App::getProjectFolder('Pures', $projectId, 'xml');
        if ($xml === false) {
            throw new \RuntimeException('Izvoz projekta v XML ni uspel.');
        }
        App::writeFile($xmlFolder . 'export.xml', $xml);
    }
}

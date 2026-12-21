<?php
declare(strict_types=1);

namespace App\Command\Hrup;

use App\Core\App;
use App\Core\Command;

/** Prenos projektnih in morebitnih zunaj izračunanih vrednosti opreme v izkaz. */
class IzracunStrojnegaHrupa extends Command
{
    /**
     * @param string|null $projectId Id projekta
     * @return void
     */
    public function run(?string $projectId = null): void
    {
        $vhod = App::loadProjectData('Hrup', $projectId, 'strojniHrup');
        if (!$this->validateSchema($vhod ?? [], 'strojniHrup', 'Hrup')) {
            return;
        }

        // Starejši projekti so lahko imeli ročno vnesene vrednosti samo v izračunih.
        $stara = App::getProjectFolder('Hrup', $projectId) . 'izracuni' . DS . 'strojniHrup.json';
        if ($vhod === null && is_file($stara)) {
            $staro = file_get_contents($stara);
            if ($staro === false) {
                throw new \RuntimeException('Starih podatkov o hrupu opreme ni mogoče prebrati.');
            }
            if (trim($staro) !== '[]') {
                $ime = 'strojniHrup-' . substr(hash('sha256', $staro), 0, 12) . '.bak';
                App::writeFile(App::getProjectFolder('Hrup', $projectId, 'izracuni') . $ime, $staro);
                $this->out("Manjka podatki/strojniHrup.json. Prejšnje vrednosti se ohranijo v $ime.", 'warning');
            }
        }
        App::saveProjectCalculation('Hrup', $projectId, 'strojniHrup', $vhod ?? []);
    }
}

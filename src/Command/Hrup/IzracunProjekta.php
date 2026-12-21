<?php
declare(strict_types=1);

namespace App\Command\Hrup;

use App\Core\App;
use App\Core\Command;

class IzracunProjekta extends Command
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

        $root = App::getProjectFolder('Hrup', $projectId);
        $objava = new ObjavaRezultatov($root);
        try {
            App::withCalculationFolder($root, $objava->mapa('izracuni'), function () use ($projectId, $args, $objava) {
                $koraki = [
                    new IzracunElementov(),
                    new IzracunZunanjegaHrupa(),
                    new IzracunZracnegaHrupa(),
                    new IzracunUdarnegaHrupa(),
                    new IzracunOdmevnegaHrupa(),
                    new IzracunStrojnegaHrupa(),
                ];
                if (!$this->hasSwitch($args, 'noPdf')) {
                    $koraki[] = new PdfIzvoz($objava->mapa('pdf') . DS);
                }

                foreach ($koraki as $korak) {
                    $korak->run($projectId);
                    if (self::exitCode() !== 0) {
                        throw new \RuntimeException('Neuspešen korak ' . $korak::class);
                    }
                }
            });
            $objava->objavi();
        } catch (\Throwable $e) {
            $this->out('Nov izračun ni uspel. Pred uporabo preverite datum obstoječih rezultatov.', 'error');
            throw $e;
        } finally {
            $objava->pocisti();
        }
    }
}

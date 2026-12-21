<?php
declare(strict_types=1);

namespace App\Command\Hrup;

use App\Calc\Hrup\Elementi\Konstrukcija;
use App\Calc\Hrup\Elementi\MaliElement;
use App\Calc\Hrup\Elementi\OknaVrata;
use App\Core\App;
use App\Core\Command;

class IzracunElementov extends Command
{
    /**
     * Command run routine
     *
     * @param string|null $projectId Project id.
     * @return void
     */
    public function run($projectId = null)
    {
        parent::run();

        $knjiznice = [
            'konstrukcije' => Konstrukcija::class,
            'oknaVrata' => OknaVrata::class,
            'maliElementi' => MaliElement::class,
        ];
        $rezultati = [];
        foreach ($knjiznice as $ime => $razred) {
            $pot = 'elementi' . DS . $ime;
            $vhod = App::loadProjectData('Hrup', $projectId, $pot) ?? [];
            if (!$this->validateSchema($vhod, $ime, 'Hrup')) {
                return;
            }

            $this->preveriOznake($vhod, $pot);
            $rezultati[$pot] = [];
            foreach ($vhod as $i => $config) {
                if ($ime === 'konstrukcije') {
                    $this->preveriOznake($config->dodatniSloji ?? [], $pot . "[$i].dodatniSloji");
                }
                $element = new $razred($config);
                $element->analiza();
                $rezultati[$pot][] = $element->export();
            }
        }
        foreach ($rezultati as $pot => $seznam) {
            App::saveProjectCalculation('Hrup', $projectId, $pot, $seznam);
        }
    }

    /**
     * @param array $elementi Zapisi iste knjižnice ali sloji ene konstrukcije
     * @param string $pot Pot do vhodnega seznama
     * @return void
     */
    private function preveriOznake(array $elementi, string $pot): void
    {
        $indeksi = [];
        foreach ($elementi as $i => $element) {
            if (!isset($element->id)) {
                continue;
            }
            $id = $element->id;
            if (isset($indeksi[$id])) {
                throw new \InvalidArgumentException(sprintf(
                    'Podvojen id "%s" v %s[%d] in %s[%d].',
                    $id,
                    $pot,
                    $indeksi[$id],
                    $pot,
                    $i
                ));
            }
            $indeksi[$id] = $i;
        }
    }
}

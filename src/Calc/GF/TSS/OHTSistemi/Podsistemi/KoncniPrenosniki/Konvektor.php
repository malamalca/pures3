<?php
declare(strict_types=1);

namespace App\Calc\GF\TSS\OHTSistemi\Podsistemi\KoncniPrenosniki;

use App\Calc\GF\TSS\OHTSistemi\Podsistemi\KoncniPrenosniki\Izbire\VrstaHidravlicnegaUravnotezenja;

class Konvektor extends KoncniPrenosnik
{
    public string $vrsta = 'Ogrevalni konvektor';

    public float $deltaT_emb = 0.0;
    public float $deltaT_sol = 0.0;
    public float $deltaT_im = 0.0;
    public float $deltaT_str = 0.0;

    public float $exponentOgrevala = 1.1;

    protected VrstaHidravlicnegaUravnotezenja $hidravlicnoUravnotezenje;

    /**
     * Class Constructor
     *
     * @param \stdClass|null $config Configuration
     * @return void
     */
    public function __construct(?\stdClass $config = null)
    {
        parent::__construct($config);

        $this->hidravlicnoUravnotezenje =
            VrstaHidravlicnegaUravnotezenja::from($config->hidravlicnoUravnotezenje ?? 'neuravnotezeno');

        // Δθhydr - deltaTemp za hidravlično uravnoteženje sistema; prvi stolpec za stOgreval <= 10, drugi za > 10
        $this->deltaT_hydr = $this->hidravlicnoUravnotezenje->deltaTHydr($this);
    }

    /**
     * Export v json
     *
     * @return \stdClass
     */
    public function export()
    {
        $sistem = parent::export();
        $sistem->hidravlicnoUravnotezenje = $this->hidravlicnoUravnotezenje->toString();

        return $sistem;
    }

    /**
     * Korekcijski faktor COP toplotne črpalke (ft,TČ) po tabeli za radiatorje in konvektorje
     *
     * @param float $faktorObremenitve Faktor obremenitve toplotne črpalke FC
     * @return float
     */
    public function faktorCOPToplotneCrpalke(float $faktorObremenitve): float
    {
        return $this->faktorCOPZaOgrevala($faktorObremenitve);
    }
}

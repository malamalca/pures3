<?php
declare(strict_types=1);

namespace App\Calc\GF\TSS\OHTSistemi\Podsistemi\KoncniPrenosniki\Hlajenje;

use App\Calc\GF\TSS\OHTSistemi\Podsistemi\KoncniPrenosniki\Izbire\VrstaHidravlicnegaUravnotezenja;
use App\Calc\GF\TSS\OHTSistemi\Podsistemi\KoncniPrenosniki\Izbire\VrstaPloskovnegaHlajenja;
use App\Calc\GF\TSS\OHTSistemi\Podsistemi\KoncniPrenosniki\KoncniPrenosnik;

/**
 * Ploskovno (podno, stensko ali stropno) hlajenje s hladno vodo
 *
 * Excel orodje PURES 3, list C: Δθstr in Δθemb glede na vrsto (AA209:AC211),
 * Δθim = -0,3 K (O19) in Δθe,sol = 12 K (I19).
 */
class PloskovnoHlajenje extends KoncniPrenosnik
{
    public string $vrsta = 'Ploskovno hlajenje';

    public float $deltaT_im = -0.3;
    public float $deltaT_sol = 12.0;

    protected VrstaPloskovnegaHlajenja $sistemHlajenja;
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

        $this->sistemHlajenja = VrstaPloskovnegaHlajenja::from($config->sistem);
        $this->vrsta = $this->sistemHlajenja->toString();

        $this->hidravlicnoUravnotezenje =
            VrstaHidravlicnegaUravnotezenja::from($config->hidravlicnoUravnotezenje ?? 'neuravnotezeno');

        $this->deltaT_hydr = $this->hidravlicnoUravnotezenje->deltaTHydr($this);
        $this->deltaT_str = $this->sistemHlajenja->deltaTStr();
        $this->deltaT_emb = $this->sistemHlajenja->deltaTEmb();
    }

    /**
     * @inheritDoc
     */
    public function upostevaRazvlazevanje(): bool
    {
        return false;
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
}

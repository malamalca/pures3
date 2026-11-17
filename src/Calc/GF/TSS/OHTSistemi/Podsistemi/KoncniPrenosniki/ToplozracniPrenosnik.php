<?php
declare(strict_types=1);

namespace App\Calc\GF\TSS\OHTSistemi\Podsistemi\KoncniPrenosniki;

/**
 * Končni prenosnik toplote toplozračnega ogrevalnega sistema (vpihovalne rešetke, difuzorji)
 *
 * Excel, list H1, vrstica `AC300` ("Končni prenosniki toplote"): eksponent ogrevala n = 1 in
 * ΔpFBH = 0 kPa. Pri toplozračnem sistemu se po `G244` (AA219 = 3) upošteva samo Δθctr –
 * razvrstitev po višini, hidravlično uravnoteženje, sevanje in izolacija vgrajenih ogreval
 * ne nastopajo.
 */
class ToplozracniPrenosnik extends KoncniPrenosnik
{
    public string $vrsta = 'Končni prenosniki toplote';

    public float $deltaT_hydr = 0.0;
    public float $deltaT_str = 0.0;
    public float $deltaT_emb = 0.0;
    public float $deltaT_im = 0.0;
    public float $deltaT_sol = 0.0;

    /**
     * n – eksponent ogrevala (Excel H1 AH300)
     */
    public float $exponentOgrevala = 1;

    /**
     * ΔpFBH – dodatek tlačnih izgub ploskovnega ogrevanja; pri toplozračnem sistemu ga ni
     * (Excel H1 AI300)
     */
    public float $deltaP_FBH = 0;
}

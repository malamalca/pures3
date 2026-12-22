<?php
declare(strict_types=1);

namespace App\Calc\GF\TSS\OHTSistemi;

class HladilniSistemSHladnoVodo extends OHTSistem
{
    public bool $jeOgrevalniSistem = false;

    /**
     * @inheritDoc
     */
    public function standardnaMoc($cona, $okolje): float
    {
        return $this->nazivnaMocHlajenja();
    }

    /**
     * @inheritDoc
     */
    public function steviloUrDelovanja($mesec, $cona, $okolje): float
    {
        return $this->steviloUrHlajenja($mesec, $cona);
    }
}

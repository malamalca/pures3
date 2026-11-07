<?php
declare(strict_types=1);

namespace App\Calc\GF\TSS\OHTSistemi\Podsistemi\KoncniPrenosniki\Izbire;

enum VrstaSistemaPloskovnihOgreval: string
{
    use \App\Lib\Traits\GetOrdinalTrait;

    case TalnoOgrevanjeMokriSistem = 'talno_mokri';
    case TalnoOgrevanjeSuhiSistem = 'talno_suhi';
    case TalnoOgrevanjeSuhiSistemSTankoOblogo = 'talno_suhiTankaObloga';
    case StenskoOgrevanje = 'stensko';
    case StropnoOgrevanje = 'stropno';

    /**
     * Vrsta sistema iz vhodnih podatkov; zaradi združljivosti za nazaj je dovoljena tudi stara (napačna) oblika "stopno"
     *
     * @param string $vrednost Vrednost iz vhodnih podatkov
     * @return self
     */
    public static function izVhoda(string $vrednost): self
    {
        return self::from($vrednost === 'stopno' ? self::StropnoOgrevanje->value : $vrednost);
    }
}

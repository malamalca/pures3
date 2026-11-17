<?php
declare(strict_types=1);

namespace App\Calc\GF\TSS\FotonapetostniSistemi\Izbire;

/**
 * Lokacija sistema za proizvodnjo električne energije iz OVE glede na stavbo.
 *
 * PURES-3 (Ur. l. RS, št. 70/22 in spremembe):
 * - 2. člen, 10. točka: za energetske sisteme v neposredni bližini stavbe se štejejo tudi sistemi za
 *   proizvodnjo električne energije, ki so priključeni na isto transformatorsko postajo kot stavba;
 * - 14. člen, 2. odstavek, 4. alineja: ROVE se lahko doseže s tehnologijami za proizvodnjo električne energije
 *   iz OVE, priključenimi v javno omrežje iste transformatorske postaje, kot je priključena stavba.
 * TSG-1-004:2022, t. 9.3: proizvodnja v, na, ob stavbi ali v njeni neposredni bližini se obravnava enako.
 */
enum LokacijaSistema: string
{
    case Stavba = 'stavba';
    case IstaTP = 'istaTP';
    // PURES-3, 14. člen, 3. odstavek: oddaljeni sistem, upošteva se le z lastniškim ali solastniškim deležem
    // in le za dokazovanje ROVEmin (ne za E_Ptot,an, ki zajema le v, na, ob stavbi ali v bližini; TSG t. 9.2)
    case Oddaljen = 'oddaljen';

    /**
     * Ali se sistem upošteva samo pri ROVE (ne pri bilanci primarne energije stavbe)
     *
     * @return bool
     */
    public function samoZaROVE(): bool
    {
        return $this === LokacijaSistema::Oddaljen;
    }

    /**
     * Opis lokacije za izpis
     *
     * @return string
     */
    public function naziv(): string
    {
        return match ($this) {
            LokacijaSistema::Stavba => 'v, na ali ob stavbi',
            LokacijaSistema::IstaTP => 'v neposredni bližini stavbe – priključen v javno omrežje ' .
                'iste transformatorske postaje, kot je priključena stavba',
            LokacijaSistema::Oddaljen => 'oddaljeni sistem za pridobivanje energentov OVE ' .
                '(lastniški ali solastniški delež)',
        };
    }

    /**
     * Pravna podlaga za upoštevanje sistema pri stavbi
     *
     * @return string
     */
    public function pravnaPodlaga(): string
    {
        return match ($this) {
            LokacijaSistema::Stavba => '',
            LokacijaSistema::IstaTP => 'PURES-3, 14. člen, 2. odstavek, 4. alineja (ROVE s tehnologijami OVE ' .
                'v bližini stavbe) in 2. člen, 10. točka; TSG-1-004:2022, točka 9.3',
            LokacijaSistema::Oddaljen => 'PURES-3, 14. člen, 3. odstavek (ROVEmin z lastniškim ali solastniškim ' .
                'deležem oddaljenih sistemov OVE); upošteva se le pri ROVE, ne pri E_Ptot,an',
        };
    }
}

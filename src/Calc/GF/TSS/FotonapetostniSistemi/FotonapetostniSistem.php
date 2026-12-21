<?php
declare(strict_types=1);

namespace App\Calc\GF\TSS\FotonapetostniSistemi;

use App\Calc\GF\TSS\FotonapetostniSistemi\Izbire\LokacijaSistema;
use App\Calc\GF\TSS\FotonapetostniSistemi\Izbire\VrstaSoncnihCelic;
use App\Calc\GF\TSS\FotonapetostniSistemi\Izbire\VrstaVgradnje;
use App\Calc\GF\TSS\TSSVrstaEnergenta;
use App\Lib\Calc;

class FotonapetostniSistem
{
    public string $id;
    public string $tss = 'fotovoltaika';

    public float $povrsina;
    public string $orientacija;
    public int $naklon;
    public VrstaSoncnihCelic $vrsta;
    public VrstaVgradnje $vgradnja;

    public float $kontrolniFaktor;
    public float $koeficientMoci;
    public float $koeficientVgradnje;

    public bool $oddajaVOmrezje;
    public bool $vgrajenHranilnik;
    public bool $ogrevanjeTSV;
    public bool $vplivUjemanja;
    public bool $referencnaStavba = false;

    public LokacijaSistema $lokacija = LokacijaSistema::Stavba;
    public string $lokacijaNaziv = '';
    public string $lokacijaPravnaPodlaga = '';
    public ?string $opisLokacije = null;

    // lastništvo elektrarne (PURES-3, 14. člen, 3. odstavek): vrsta (lastnik/solastnik), delež in opis dokazil
    public ?string $lastnistvoVrsta = null;
    public float $delezLastnistva = 1;
    public ?string $lastnistvoOpis = null;

    public float $nazivnaMoc;

    public array $porabljenaEnergija = [];
    public array $oddanaElektricnaEnergija = [];
    public array $potrebnaEnergija = [];
    public array $proizvedenaElektricnaEnergija = [];
    public array $faktorUjemanja = [];

    public array $energijaPoEnergentih = [];
    public array $proizvedenaEnergijaPoEnergentih = [];
    public array $oddanaEnergijaPoEnergentih = [];

    /**
     * Class Constructor
     *
     * @param string|\stdClass $config Configuration
     * @param bool $referencnaStavba Določa ali gre za referenčno stavbo ali ne
     * @return void
     */
    public function __construct($config = null, bool $referencnaStavba = false)
    {
        $this->referencnaStavba = $referencnaStavba;

        if ($config) {
            $this->parseConfig($config);
        }
    }

    /**
     * Loads configuration from json|stdClass
     *
     * @param string|\stdClass $config Configuration
     * @return void
     */
    public function parseConfig($config)
    {
        if (is_string($config)) {
            $config = json_decode($config);
        }

        $this->id = $config->id;
        $this->orientacija = $config->orientacija;
        $this->naklon = $config->naklon;

        $this->kontrolniFaktor = (float)($config->kontrolniFaktor ?? 1);

        $this->lokacija = LokacijaSistema::from($config->lokacija ?? 'stavba');
        $this->lokacijaNaziv = $this->lokacija->naziv();
        $this->lokacijaPravnaPodlaga = $this->lokacija->pravnaPodlaga();
        $this->opisLokacije = isset($config->opisLokacije) ? (string)$config->opisLokacije : null;

        if (isset($config->lastnistvo)) {
            $this->lastnistvoVrsta = $config->lastnistvo->vrsta ?? 'lastnik';
            if (!in_array($this->lastnistvoVrsta, ['lastnik', 'solastnik'], true)) {
                throw new \Exception(sprintf(
                    'Fotonapetostni sistem "%s": neznana vrsta lastništva "%s".',
                    $this->id,
                    $this->lastnistvoVrsta
                ));
            }
            $this->delezLastnistva = (float)($config->lastnistvo->delez ?? 1);
            if ($this->delezLastnistva <= 0 || $this->delezLastnistva > 1) {
                throw new \Exception(sprintf(
                    'Fotonapetostni sistem "%s": delež lastništva mora biti večji od 0 in največ 1.',
                    $this->id
                ));
            }
            $this->lastnistvoOpis = isset($config->lastnistvo->opis) ? (string)$config->lastnistvo->opis : null;
        }
        if ($this->lokacija == LokacijaSistema::Oddaljen && is_null($this->lastnistvoVrsta)) {
            throw new \Exception(sprintf(
                'Fotonapetostni sistem "%s": oddaljeni sistem se po 14. členu (3) PURES-3 upošteva le z ' .
                'lastniškim ali solastniškim deležem (podatek "lastnistvo").',
                $this->id
            ));
        }

        $this->vrsta = VrstaSoncnihCelic::from($config->vrsta ?? 'monokristalne');
        $this->koeficientMoci = $config->koeficientMoci ?? $this->vrsta->koeficientMoci();

        $this->vgradnja = VrstaVgradnje::from($config->vgradnja ?? 'neprezracavani');
        $this->koeficientVgradnje = $this->vgradnja->koeficientVgradnje();

        if (isset($config->nazivnaMoc) && !isset($config->povrsina)) {
            $this->povrsina = $config->nazivnaMoc / $this->koeficientMoci;
            $this->nazivnaMoc = $config->nazivnaMoc;
        } else {
            $this->povrsina = $config->povrsina;
            $this->nazivnaMoc = $this->povrsina * $this->koeficientMoci;
        }

        $this->oddajaVOmrezje = (bool)($config->oddajaVOmrezje ?? true);
        $this->vgrajenHranilnik = (bool)($config->vgrajenHranilnik ?? false);
        $this->ogrevanjeTSV = (bool)($config->ogrevanjeTSV ?? false);

        // TSG-1-004:2022, t. 9.3 (1) in tab. 9.4: fmatch,m = 1 le, kadar se proizvedena električna energija
        // shranjuje v baterijah (vsaj 0,1 kWh/m² Ause) oziroma se porablja za toploto s hranilnikom
        // (vsaj 75 % dnevne rabe). Sama priključitev na omrežje ne zadošča: presežek se odda,
        // v stavbi porabljena energija pa se zmanjša s faktorjem ujemanja.
        // Za referenčno stavbo je faktor ujemanja fmatch vedno 1 (TSG, tab. 11.4 in t. 9).
        $this->vplivUjemanja =
            $this->vgrajenHranilnik == false &&
            $this->ogrevanjeTSV == false &&
            $this->referencnaStavba == false;
    }

    /**
     * Analiza podsistema
     *
     * @param array $potrebnaEnergija Potrebna energija predhodnih TSS
     * @param \stdClass $okolje Podatki okolja
     * @param array $params Dodatni parametri za izračun
     * @return void
     */
    public function analiza($potrebnaEnergija, $okolje, $params = [])
    {
        $this->potrebnaEnergija = $potrebnaEnergija;

        $proizvedenaElektricnaEnergija = [];
        foreach (array_keys(Calc::MESECI) as $mesec) {
            $stDni = Calc::steviloDni($mesec);

            // faktor sončnega sevanja
            $solarnoObsevanje = null;
            foreach ($okolje->obsevanje as $line) {
                if ($line->orientacija == $this->orientacija && $line->naklon == $this->naklon) {
                    $solarnoObsevanje = $line->obsevanje;
                    break;
                }
            }
            if (!$solarnoObsevanje) {
                throw new \Exception('Podatki za solarno obsevanja za fotonapetosni sistem ne obstajajo.');
            }
            $solarnoObsevanje = $stDni * $solarnoObsevanje[$mesec] / 1000;

            // pri solastništvu se stavbi pripiše le lastniški delež proizvodnje
            $this->proizvedenaElektricnaEnergija[$mesec] = $this->povrsina * $solarnoObsevanje *
                $this->koeficientMoci * $this->vgradnja->koeficientVgradnje() * $this->delezLastnistva;

            if (
                $this->vplivUjemanja &&
                $this->proizvedenaElektricnaEnergija[$mesec] > 0 && $this->potrebnaEnergija[$mesec] > 0
            ) {
                $this->faktorUjemanja[$mesec] = (
                    $this->proizvedenaElektricnaEnergija[$mesec] / $this->potrebnaEnergija[$mesec] +
                    $this->potrebnaEnergija[$mesec] / $this->proizvedenaElektricnaEnergija[$mesec] - 1
                ) / (
                    $this->proizvedenaElektricnaEnergija[$mesec] / $this->potrebnaEnergija[$mesec] +
                    $this->potrebnaEnergija[$mesec] / $this->proizvedenaElektricnaEnergija[$mesec]
                );
            } else {
                $this->faktorUjemanja[$mesec] = 1;
            }

            $this->porabljenaEnergija[$mesec] = $this->faktorUjemanja[$mesec] *
                min($this->proizvedenaElektricnaEnergija[$mesec], $potrebnaEnergija[$mesec]);

            if ($this->oddajaVOmrezje == false) {
                $this->oddanaElektricnaEnergija[$mesec] = 0;
            } else {
                $this->oddanaElektricnaEnergija[$mesec] = $this->kontrolniFaktor *
                    ($this->proizvedenaElektricnaEnergija[$mesec] - $this->porabljenaEnergija[$mesec]);
            }
        }

        $this->energijaPoEnergentih[TSSVrstaEnergenta::Elektrika->value] = -array_sum($this->porabljenaEnergija);
        $this->proizvedenaEnergijaPoEnergentih[TSSVrstaEnergenta::Sonce->value] =
            array_sum($this->oddanaElektricnaEnergija) + array_sum($this->porabljenaEnergija);
        $this->oddanaEnergijaPoEnergentih[TSSVrstaEnergenta::Elektrika->value] =
            array_sum($this->oddanaElektricnaEnergija);
    }

    /**
     * Potrebna električna energija, ki ostane za naslednji fotonapetostni sistem (kWh)
     *
     * Od mesečne potrebne energije se odšteje v stavbi porabljena energija sistema; vrednost ne more
     * biti negativna.
     *
     * @param array $potrebnaEnergija Mesečna potrebna električna energija stavbe
     * @param array $porabljenaEnergija Mesečna v stavbi porabljena energija fotonapetostnega sistema
     * @return array
     */
    public static function preostalaPotrebnaEnergija(array $potrebnaEnergija, array $porabljenaEnergija): array
    {
        $preostala = [];
        foreach ($potrebnaEnergija as $mesec => $energija) {
            $preostala[$mesec] = max(0.0, (float)$energija - (float)($porabljenaEnergija[$mesec] ?? 0));
        }

        return $preostala;
    }
}

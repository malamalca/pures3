<?php
declare(strict_types=1);

namespace App\Calc\Hrup\ZunanjiHrup;

use App\Calc\Hrup\Elementi\Konstrukcija;
use App\Calc\Hrup\Elementi\MaliElement;
use App\Calc\Hrup\Elementi\OknaVrata;
use App\Calc\Hrup\ZunanjiHrup\Izbire\KoeficientStropa;
use App\Calc\Hrup\ZunanjiHrup\Izbire\OblikaFasade;
use App\Calc\Hrup\ZunanjiHrup\Izbire\VisinaLinijePogleda;
use App\Lib\Calc;
use App\Lib\EvalMath;

class Fasada
{
    public const MODEL_POENOSTAVLJEN = 'poenostavljen';
    public const MODEL_PODROBEN = 'podroben';

    /**
     * Model izračuna (iz prostora): poenostavljen ali podroben (po tercah, SIST EN 12354-3, 4.2)
     */
    public string $model = self::MODEL_POENOSTAVLJEN;

    public array $R;
    public float $Rw = 0;

    /**
     * Prilagoditvena faktorja izolirnosti fasade (le pri podrobnem modelu, iz spektra po SIST EN ISO 717-1)
     */
    public ?float $C = null;
    public ?float $Ctr = null;
    public ?float $deltaL_fasada;
    public float $povrsina = 0;
    public bool $vplivPrometa = false;

    public OblikaFasade $oblikaFasade;
    public ?KoeficientStropa $koeficientStropa;
    public ?VisinaLinijePogleda $visinaLinijePogleda;

    public array $konstrukcije = [];
    public array $oknaVrata = [];
    public array $maliElementi = [];
    private array $options;

    private \stdClass $konstrukcijeLib;

    /**
     * Class Constructor
     *
     * @param \stdClass|null $konstrukcijeLib Seznam konstrukcij znotraj projekta (knjižnica)
     * @param \stdClass|string $config Configuration
     * @param array $options Možnosti izračuna
     * @return void
     */
    public function __construct($konstrukcijeLib = null, $config = null, $options = [])
    {
        $this->options = $options;
        $this->konstrukcijeLib = $konstrukcijeLib;
        $this->model = $options['model'] ?? self::MODEL_POENOSTAVLJEN;

        if ($config) {
            $this->parseConfig($config);
        }

        $this->analiza();
    }

    /**
     * Loads configuration from json|stdClass
     *
     * @param string|\stdClass $config Configuration
     * @return void
     */
    protected function parseConfig($config)
    {
        if (is_string($config)) {
            $config = json_decode($config);
        }

        $EvalMath = new EvalMath();

        $nosilci = [];
        $reflect = new \ReflectionClass(self::class);
        $props = $reflect->getProperties(\ReflectionProperty::IS_PUBLIC);
        foreach ($props as $prop) {
            switch ($prop->getName()) {
                case 'konstrukcije':
                    if (isset($config->konstrukcije)) {
                        foreach ($config->konstrukcije as $konstrukcijaConfig) {
                            $libKonstrukcija = array_first_callback(
                                $this->konstrukcijeLib->konstrukcije,
                                fn($kons) => $konstrukcijaConfig->idKonstrukcije === $kons->id
                            );
                            if (!$libKonstrukcija) {
                                throw new \Exception(sprintf(
                                    'Konstrukcija "%s" v knjižnici ne obstaja.',
                                    $konstrukcijaConfig->idKonstrukcije
                                ));
                            }

                            $konstrukcija = new ZunanjaKonstrukcija(
                                new Konstrukcija($libKonstrukcija),
                                $konstrukcijaConfig
                            );
                            if ($konstrukcija->povrsina <= 0 || $konstrukcija->stevilo < 1) {
                                throw new \InvalidArgumentException(
                                    'Površina in število sten morata biti pozitivna.'
                                );
                            }
                            if (isset($konstrukcija->id)) {
                                if (isset($nosilci[$konstrukcija->id])) {
                                    throw new \InvalidArgumentException("Podvojen id nosilca $konstrukcija->id.");
                                }
                                $nosilci[$konstrukcija->id] = $konstrukcija;
                            }
                            $this->konstrukcije[] = $konstrukcija;
                            $this->povrsina += $konstrukcija->povrsina * $konstrukcija->stevilo;
                        }
                    }
                    break;
                case 'oknaVrata':
                    if (isset($config->oknaVrata)) {
                        foreach ($config->oknaVrata as $oknaVrataConfig) {
                            $libOknaVrata = array_first_callback(
                                $this->konstrukcijeLib->oknaVrata,
                                fn($ov) => $oknaVrataConfig->idOknaVrata === $ov->id
                            );
                            if (!$libOknaVrata) {
                                throw new \Exception(sprintf(
                                    'Okno ali vrata "%s" v knjižnici ne obstaja.',
                                    $oknaVrataConfig->idOknaVrata
                                ));
                            }
                            $oknaVrata = new ZunanjaOknaVrata(new OknaVrata($libOknaVrata), $oknaVrataConfig);
                            if ($oknaVrata->povrsina <= 0 || $oknaVrata->stevilo < 1) {
                                throw new \InvalidArgumentException('Odprtina zahteva pozitivno površino in število.');
                            }
                            $this->oknaVrata[] = $oknaVrata;
                            $this->povrsina += $oknaVrata->povrsina * $oknaVrata->stevilo;

                            // določi netransparentni element v katerega je okno/vrata vgrajeno
                            if (isset($oknaVrataConfig->idElementaVgradnje)) {
                                $id = $oknaVrataConfig->idElementaVgradnje;
                                $nosilec = $nosilci[$id] ?? throw new \InvalidArgumentException(
                                    "Neznan idElementaVgradnje $id."
                                );
                                $odprtine = $oknaVrata->povrsina * $oknaVrata->stevilo;
                                $neto = $nosilec->stevilo * $nosilec->povrsina - $odprtine;
                                if ($neto < -1e-9) {
                                    throw new \InvalidArgumentException("Odprtine presegajo površino nosilca $id.");
                                }
                                $nosilec->povrsina = max(0, $neto) / $nosilec->stevilo;
                                $this->povrsina -= $odprtine;
                            }
                        }
                    }
                    break;
                case 'maliElementi':
                    if (isset($config->maliElementi)) {
                        foreach ($config->maliElementi as $maliElementConfig) {
                            $libMaliElement = array_first_callback(
                                $this->konstrukcijeLib->maliElementi,
                                fn($ml) => $maliElementConfig->idMaliElement === $ml->id
                            );
                            if (!$libMaliElement) {
                                throw new \Exception(sprintf(
                                    'Mali element "%s" v knjižnici ne obstaja.',
                                    $maliElementConfig->idMaliElement
                                ));
                            }
                            $maliElement = new ZunanjiMaliElement(new MaliElement($libMaliElement), $maliElementConfig);
                            $this->maliElementi[] = $maliElement;
                        }
                    }
                    break;
                case 'oblikaFasade':
                    $this->oblikaFasade = OblikaFasade::from($config->oblikaFasade ?? 'ravna');
                    break;
                case 'koeficientStropa':
                    $this->koeficientStropa =
                        empty($config->koeficientStropa) ? null : KoeficientStropa::from($config->koeficientStropa);
                    break;
                case 'visinaLinijePogleda':
                    $this->visinaLinijePogleda =
                        empty($config->visinaLinijePogleda) ?
                            null :
                            VisinaLinijePogleda::from($config->visinaLinijePogleda);
                    break;
                case 'povrsina':
                case 'model':
                    // model določa prostor (možnost 'model'), ne fasada
                    break;
                default:
                    if (isset($config->{$prop->getName()})) {
                        $configValue = $config->{$prop->getName()};
                        if (
                            $prop->isInitialized($this) &&
                            in_array(gettype($this->{$prop->getName()}), ['double', 'int']) &&
                            gettype($configValue) == 'string'
                        ) {
                            $configValue = (float)$EvalMath->e($configValue);
                        }
                        $this->{$prop->getName()} = $configValue;
                    }
            }
        }
    }

    /**
     * Glavna funkcija za analizo cone
     *
     * @return void
     */
    public function analiza()
    {
        $povrsina = 0.0;
        foreach (array_merge($this->konstrukcije, $this->oknaVrata) as $element) {
            if ($element->stevilo < 1 || $element->povrsina < 0 || !is_finite($element->povrsina)) {
                throw new \InvalidArgumentException('Neveljavna površina ali število elementov fasade.');
            }
            $povrsina += $element->povrsina * $element->stevilo;
        }
        if ($povrsina <= 0 || !is_finite($povrsina) || abs($povrsina - $this->povrsina) > 1e-8 * $povrsina) {
            throw new \InvalidArgumentException('Vsota neto površin mora ustrezati pozitivni površini fasade.');
        }
        if ($this->model == self::MODEL_PODROBEN) {
            $this->analizaPodrobna();

            return;
        }

        // V poenostavljenem modelu vsi elementi prispevajo svojo enoštevilčno vrednost.
        $sumTau = 0.0;
        foreach (array_merge($this->konstrukcije, $this->oknaVrata, $this->maliElementi) as $element) {
            $element->analiza();
            $sumTau += self::prispevek($element, $this->povrsina, $this->vplivPrometa);
        }

        $this->deltaL_fasada ??= $this->oblikaFasade->faktorOblike(
            $this->koeficientStropa ?? null,
            $this->visinaLinijePogleda ?? null
        );
        $this->Rw = -10 * log10($sumTau) + $this->deltaL_fasada;
        $this->R = [500 => $this->Rw];
    }

    /**
     * Skupni delež vseh kosov. Za male elemente je referenčna površina 10 m².
     *
     * @param object $element Element ali njegov izvoz
     * @phpstan-param \App\Calc\Hrup\ZunanjiHrup\ZunanjaKonstrukcija|\App\Calc\Hrup\ZunanjiHrup\ZunanjaOknaVrata|\App\Calc\Hrup\ZunanjiHrup\ZunanjiMaliElement|\stdClass $element
     * @param float $povrsina Površina fasade
     * @return float
     */
    public static function delez(object $element, float $povrsina): float
    {
        $mera = $element->povrsina ?? 10;

        return $mera * $element->stevilo / $povrsina;
    }

    /**
     * Prispevek elementa k vsoti faktorjev prenosa pri poenostavljenem izračunu.
     *
     * @param object $element Element ali njegov izvoz
     * @phpstan-param \App\Calc\Hrup\ZunanjiHrup\ZunanjaKonstrukcija|\App\Calc\Hrup\ZunanjiHrup\ZunanjaOknaVrata|\App\Calc\Hrup\ZunanjiHrup\ZunanjiMaliElement|\stdClass $element
     * @param float $povrsina Površina fasade
     * @param bool $promet Uporabi Ctr za promet
     * @return float
     */
    public static function prispevek(object $element, float $povrsina, bool $promet): float
    {
        $R = $element->Rw + ($promet ? $element->Ctr : $element->C);

        return self::delez($element, $povrsina) * pow(10, -$R / 10);
    }

    /**
     * Podroben model (SIST EN 12354-3, 4.2): po tercah 100 Hz do 3150 Hz
     * tau(f) = vsota S_i n_i / S * 10^(-R_i(f)/10) (mali elementi: 10 n / S * 10^(-D_n,e(f)/10)),
     * R(f) = -10 log tau(f) + dL_fs; Rw, C in Ctr fasade iz spektra (SIST EN ISO 717-1).
     * Prilagoditvena faktorja se po pasovih ne prištevata. Vsi elementi morajo imeti spekter.
     *
     * @return void
     */
    private function analizaPodrobna(): void
    {
        $sumTau = array_fill_keys(Calc::FREKVENCE_TERCE, 0.0);

        $pristej = function (array $R, float $delez, string $opis) use (&$sumTau): void {
            $terce = Calc::terceVrednotenja($R);
            if ($terce === null) {
                throw new \Exception(sprintf(
                    'Podroben izračun zunanjega hrupa: element "%s" nima izolirnosti po tercah 100 Hz do 3150 Hz.',
                    $opis
                ));
            }
            foreach (Calc::FREKVENCE_TERCE as $ix => $fq) {
                $sumTau[$fq] += $delez * pow(10, -$terce[$ix] / 10);
            }
        };

        foreach ($this->konstrukcije as $zunanjaKonstrukcija) {
            $zunanjaKonstrukcija->analiza();
            $pristej(
                $zunanjaKonstrukcija->R,
                self::delez($zunanjaKonstrukcija, $this->povrsina),
                $zunanjaKonstrukcija->idKonstrukcije
            );
        }
        foreach ($this->oknaVrata as $oknaVrata) {
            $oknaVrata->analiza();
            $pristej(
                $oknaVrata->R,
                self::delez($oknaVrata, $this->povrsina),
                (string)($oknaVrata->idOknaVrata ?? '')
            );
        }
        foreach ($this->maliElementi as $maliElement) {
            $maliElement->analiza();
            $pristej(
                $maliElement->R,
                self::delez($maliElement, $this->povrsina),
                (string)($maliElement->idMaliElement ?? '')
            );
        }

        $this->deltaL_fasada = $this->deltaL_fasada ?? $this->oblikaFasade->faktorOblike(
            $this->koeficientStropa ?? null,
            $this->visinaLinijePogleda ?? null
        );

        $this->R = array_map(fn($tau) => -10 * log10($tau) + $this->deltaL_fasada, $sumTau);
        $this->Rw = (float)Calc::Rw($this->R);
        $this->C = (float)Calc::C($this->R);
        $this->Ctr = (float)Calc::Ctr($this->R);
    }

    /**
     * Export v json
     *
     * @return \stdClass
     */
    public function export()
    {
        $fasada = new \stdClass();

        $reflect = new \ReflectionClass(self::class);
        $props = $reflect->getProperties(\ReflectionProperty::IS_PUBLIC);
        foreach ($props as $prop) {
            if ($prop->isInitialized($this)) {
                if ($prop->getName() == 'konstrukcije') {
                    $fasada->konstrukcije = [];
                    foreach ($this->konstrukcije as $konstrukcija) {
                        $fasada->konstrukcije[] = $konstrukcija->export();
                    }
                } else {
                    $fasada->{$prop->getName()} = $prop->getValue($this);
                }
            }
        }

        return $fasada;
    }
}

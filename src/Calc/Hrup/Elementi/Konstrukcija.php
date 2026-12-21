<?php
declare(strict_types=1);

namespace App\Calc\Hrup\Elementi;

use App\Calc\Hrup\Elementi\Izbire\TipKonstrukcije;
use App\Calc\Hrup\Elementi\Izbire\VrstaDodatnegaSloja;
use App\Lib\Calc;
use App\Lib\EvalMath;
use stdClass;

class Konstrukcija
{
    public string $id;
    public string $naziv;
    public string $tip;
    public TipKonstrukcije $tipKonstrukcije;

    public float $povrsinskaMasa = 0;

    public ?stdClass $lastnosti = null;

    //public float $gostota = 0;
    //public float $debelina = 0;
    //public float $hitrostLongitudinalnihValov = 0;
    //public float $faktorNotranjegaDusenja = 0;

    /**
     * Izolirnost osnovne konstrukcije: [500 => Rw] pri enoštevilčnem računu, sicer spekter po tercah
     * (pri zahtevnem izračunu iz materiala 50 Hz do 5000 Hz). Rw, C in Ctr se vrednotijo na tercah
     * 100 Hz do 3150 Hz (EN ISO 717-1).
     */
    public array $R = [];
    public float $Rw = 0;
    public float $dR = 0;

    /**
     * Spektralni račun (samo kadar je R spekter po tercah):
     * Roktave - osnovna konstrukcija po oktavah (63 Hz do 4000 Hz, kolikor terc je na voljo),
     * dRspekter - skupno izboljšanje dodatnih slojev po tercah,
     * RSkupaj, RoktaveSkupaj - konstrukcija z dodatnimi sloji po tercah in oktavah.
     */
    public array $Roktave = [];
    public array $dRspekter = [];
    public array $RSkupaj = [];
    public array $RoktaveSkupaj = [];

    /**
     * Opozorila izračuna (npr. manjkajoč spekter dodatnega sloja)
     */
    public array $opozorila = [];

    public ?float $C = null;
    public ?float $Ctr = null;

    public float $Lnw = 0;
    public ?float $dLw;

    /**
     * @var \stdClass[]
     */
    public array $dodatniSloji = [];

    private array $options = [];
    private ?float $osnovnaMasa = null;
    private ?float $vhodniDR = null;
    /**
     * @var \stdClass[]|null
     */
    private ?array $vhodniSloji = null;

    /**
     * Class Constructor
     *
     * @param \stdClass|null $config Konstrukcija iz knjižnice
     * @param array $options Možnosti izračuna
     * @return void
     */
    public function __construct($config = null, $options = [])
    {
        $this->options = $options;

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
    protected function parseConfig($config)
    {
        if (is_string($config)) {
            $config = json_decode($config);
        }

        $EvalMath = new EvalMath();

        $reflect = new \ReflectionClass(self::class);
        $props = $reflect->getProperties(\ReflectionProperty::IS_PUBLIC);
        foreach ($props as $prop) {
            switch ($prop->getName()) {
                case 'tipKonstrukcije':
                    $this->tipKonstrukcije = TipKonstrukcije::from($config->zahtevnost ?? 'enostavna');
                    break;
                case 'R':
                    if (isset($config->R)) {
                        //$this->R = (array)json_decode((string)json_encode($config->R), true);
                        $Rarr = (array)json_decode((string)json_encode($config->R), true);
                        if (count($Rarr) == 1) {
                            $this->R[500] = $Rarr[500] ?? $Rarr[0];
                        }
                        foreach ([Calc::FREKVENCE_TERCE, Calc::FREKVENCE_TERCE_RAZSIRJENE] as $frekvence) {
                            if (count($Rarr) == count($frekvence)) {
                                foreach ($frekvence as $i => $fq) {
                                    $this->R[$fq] = $Rarr[$fq] ?? $Rarr[$i];
                                }
                            }
                        }
                    }
                    break;
                case 'dodatniSloji':
                    if (isset($config->dodatniSloji)) {
                        foreach ($config->dodatniSloji as $dodatniSloj) {
                            if (!$dodatniSloj instanceof stdClass) {
                                throw new \InvalidArgumentException('Dodatni sloj mora biti objekt.');
                            }
                            $dodatniSloj = clone $dodatniSloj;
                            if (isset($dodatniSloj->povrsinskaMasa) && is_string($dodatniSloj->povrsinskaMasa)) {
                                $dodatniSloj->povrsinskaMasa = (float)$EvalMath->e($dodatniSloj->povrsinskaMasa);
                            }
                            if (is_string($dodatniSloj->vrsta)) {
                                $dodatniSloj->vrsta = VrstaDodatnegaSloja::from($dodatniSloj->vrsta);
                            }
                            $this->dodatniSloji[] = $dodatniSloj;
                        }
                    }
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
                        // spektri s ključi frekvenc (npr. Roktave, RSkupaj) so po json_decode objekti
                        $tip = $prop->getType();
                        if (
                            is_object($configValue) &&
                            $tip instanceof \ReflectionNamedType && $tip->getName() == 'array'
                        ) {
                            $configValue = (array)json_decode((string)json_encode($configValue), true);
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
        $this->osnovnaMasa ??= $this->povrsinskaMasa;
        $this->povrsinskaMasa = $this->osnovnaMasa;
        $this->vhodniSloji ??= $this->dodatniSloji;
        $this->dodatniSloji = array_map(fn($sloj) => clone $sloj, $this->vhodniSloji);
        $this->vhodniDR ??= $this->dR;
        $this->dR = $this->vhodniDR;
        $this->dRspekter = [];
        $this->RSkupaj = [];
        $this->RoktaveSkupaj = [];
        $this->opozorila = [];
        foreach ($this->dodatniSloji as $dodatniSloj) {
            if ($dodatniSloj->vrsta == VrstaDodatnegaSloja::Pritrjen) {
                $this->povrsinskaMasa += $dodatniSloj->povrsinskaMasa;
            }
        }

        if (empty($this->Rw)) {
            if (empty($this->R)) {
                // spekter iz materiala 50 Hz do 5000 Hz; vrednotenje (Rw, C, Ctr) le na 100 Hz do 3150 Hz
                $this->R = $this->tipKonstrukcije->R(
                    $this->povrsinskaMasa,
                    $this->lastnosti,
                    Calc::FREKVENCE_TERCE_RAZSIRJENE
                );
            }
            $this->Rw = $this->tipKonstrukcije->Rw($this->povrsinskaMasa, $this->R);
        } else {
            if (empty($this->R)) {
                $this->R = [500 => $this->Rw];
            }
        }
        $this->Roktave = Calc::oktavniSpekter($this->R);
        if ($this->C === null) {
            $this->C = $this->tipKonstrukcije->C($this->povrsinskaMasa, $this->R);
        }
        if ($this->Ctr === null) {
            $this->Ctr = $this->tipKonstrukcije->Ctr($this->povrsinskaMasa, $this->R);
        }

        if (empty($this->Lnw)) {
            $this->Lnw = $this->tipKonstrukcije->Lnw($this->povrsinskaMasa, $this->R);
        }

        // dodatni sloji
        $spektralnoIzboljsanje = $this->imaTercniSpekter($this->R);
        foreach ($this->dodatniSloji as $dodatniSloj) {
            if (isset($dodatniSloj->dR) && !is_numeric($dodatniSloj->dR)) {
                // izmerjeno izboljšanje po tercah (EN 12354-1, D.1.1)
                $dodatniSloj->dRspekter = Calc::spekterTerc($dodatniSloj->dR);
                $dodatniSloj->dR = $this->ovrednotenoIzboljsanje($dodatniSloj);
            }
            if (!isset($dodatniSloj->dR)) {
                switch ($dodatniSloj->vrsta) {
                    case VrstaDodatnegaSloja::Elasticen:
                        $dodatniSloj->dR = VrstaDodatnegaSloja::Elasticen->dR(
                            povrsinskaMasaKonstrukcije: $this->povrsinskaMasa,
                            RwKonstrukcije: $this->Rw,
                            povrsinskaMasaSloja: $dodatniSloj->povrsinskaMasa,
                            dinamicnaTogost: $dodatniSloj->dinamicnaTogost
                        );
                        break;
                    case VrstaDodatnegaSloja::Nepritrjen:
                        $dodatniSloj->dR = VrstaDodatnegaSloja::Nepritrjen->dR(
                            povrsinskaMasaKonstrukcije: $this->povrsinskaMasa,
                            RwKonstrukcije: $this->Rw,
                            povrsinskaMasaSloja: $dodatniSloj->povrsinskaMasa,
                            sirinaMedprostora: $dodatniSloj->sirinaMedprostora
                        );
                        break;
                    default:
                        $dodatniSloj->dR = 0;
                }
            }
            $this->dR += $dodatniSloj->dR ?? 0;

            if ($spektralnoIzboljsanje && $dodatniSloj->vrsta != VrstaDodatnegaSloja::Pritrjen) {
                if (empty($dodatniSloj->dRspekter)) {
                    // sloj brez spektra: spektra s sloji ni mogoče sestaviti brez ugibanja
                    $spektralnoIzboljsanje = false;
                    $this->opozorila[] = sprintf(
                        'Dodatni sloj "%s" nima spektra dR; spekter konstrukcije z dodatnimi sloji ni izračunan.',
                        $dodatniSloj->naziv ?? ($dodatniSloj->id ?? '')
                    );
                } else {
                    foreach ($dodatniSloj->dRspekter as $fq => $dR) {
                        $this->dRspekter[$fq] = ($this->dRspekter[$fq] ?? 0) + $dR;
                    }
                }
            }

            if (!empty($dodatniSloj->dLw)) {
                $this->dLw = $dodatniSloj->dLw;
            }
        }

        if ($spektralnoIzboljsanje) {
            foreach ($this->R as $fq => $R) {
                if (isset($this->dRspekter[$fq]) || $this->dRspekter === []) {
                    $this->RSkupaj[$fq] = $R + ($this->dRspekter[$fq] ?? 0);
                }
            }
            $this->RoktaveSkupaj = Calc::oktavniSpekter($this->RSkupaj);
        }
    }

    /**
     * Izpuščen sklic pomeni golo konstrukcijo, neznan sklic pa napako v podatkih.
     *
     * @param self|\stdClass $konstrukcija Konstrukcija iz knjižnice
     * @param string|null $id Oznaka sloja
     * @return \stdClass|null
     */
    public static function poisciSloj(self|stdClass $konstrukcija, ?string $id): ?stdClass
    {
        if ($id === null) {
            return null;
        }
        foreach ($konstrukcija->dodatniSloji ?? [] as $sloj) {
            if (($sloj->id ?? null) === $id) {
                return $sloj;
            }
        }

        throw new \InvalidArgumentException("Konstrukcija $konstrukcija->id nima dodatnega sloja $id.");
    }

    /**
     * Ali je R podan po tercah 100 Hz do 3150 Hz
     *
     * @param array $R Izolirnost
     * @return bool
     */
    private function imaTercniSpekter(array $R): bool
    {
        foreach (Calc::FREKVENCE_TERCE as $fq) {
            if (!isset($R[$fq]) || !is_numeric($R[$fq])) {
                return false;
            }
        }

        return true;
    }

    /**
     * Ovrednoteno izboljšanje dRw sloja z izmerjenim spektrom dR po EN ISO 717-1:
     * dRw = Rw(R + dR) - Rw(R) na tercah 100 Hz do 3150 Hz osnovne konstrukcije.
     * Brez tercnega spektra osnovne konstrukcije ali sloja se izboljšanje ne upošteva (0 dB, na varni strani)
     * in zapiše se opozorilo.
     *
     * @param \stdClass $dodatniSloj Dodatni sloj z lastnostjo dRspekter
     * @return float
     */
    private function ovrednotenoIzboljsanje(stdClass $dodatniSloj): float
    {
        $naziv = $dodatniSloj->naziv ?? ($dodatniSloj->id ?? '');
        if (empty($dodatniSloj->dRspekter)) {
            $this->opozorila[] = sprintf(
                'Spekter dR dodatnega sloja "%s" ni veljaven; izboljšanje ni upoštevano.',
                $naziv
            );

            return 0;
        }
        if (!$this->imaTercniSpekter($this->R)) {
            $this->opozorila[] = sprintf(
                'Spekter dR dodatnega sloja "%s" zahteva spekter R osnovne konstrukcije (zahteven izračun ' .
                'ali podan R po tercah); izboljšanje ni upoštevano.',
                $naziv
            );
            $dodatniSloj->dRspekter = null;

            return 0;
        }

        $Rz = [];
        foreach (Calc::FREKVENCE_TERCE as $fq) {
            if (!isset($dodatniSloj->dRspekter[$fq])) {
                $this->opozorila[] = sprintf(
                    'Spekter dR dodatnega sloja "%s" nima terce %d Hz; izboljšanje ni upoštevano.',
                    $naziv,
                    $fq
                );
                // neupoštevan sloj ne sme prispevati niti k spektru konstrukcije z dodatnimi sloji
                $dodatniSloj->dRspekter = null;

                return 0;
            }
            $Rz[$fq] = $this->R[$fq] + $dodatniSloj->dRspekter[$fq];
        }

        return (float)(Calc::Rw($Rz) - Calc::Rw($this->R));
    }

    /**
     * Export v json
     *
     * @return \stdClass
     */
    public function export()
    {
        $konstrukcija = new \stdClass();

        $reflect = new \ReflectionClass(self::class);
        $props = $reflect->getProperties(\ReflectionProperty::IS_PUBLIC);
        foreach ($props as $prop) {
            if ($prop->isInitialized($this)) {
                if ($prop->getName() == 'dodatniSloji') {
                    $konstrukcija->dodatniSloji = [];
                    foreach ($this->dodatniSloji as $dodatniSloj) {
                        $dodatniSloj = clone $dodatniSloj;
                        $dodatniSloj->vrsta = (string)$dodatniSloj->vrsta->value;
                        $konstrukcija->dodatniSloji[] = $dodatniSloj;
                    }
                } else {
                    $konstrukcija->{$prop->getName()} = $prop->getValue($this);
                }
            }
        }

        return $konstrukcija;
    }
}

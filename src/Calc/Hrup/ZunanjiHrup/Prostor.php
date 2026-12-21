<?php
declare(strict_types=1);

namespace App\Calc\Hrup\ZunanjiHrup;

use App\Core\Log;
use App\Lib\Calc;
use App\Lib\EvalMath;

class Prostor
{
    public string $id;
    public string $naziv;

    public float $odmevniCas = 0;
    public float $prostornina = 0;
    public float $korekcijaBocnegaPrenosa = 0;

    public float $Af = 0;

    /**
     * @var float $Sf Površina vseh fasad
     */
    public float $Sf = 0;
    public float $minRw = 0;
    public float $Rw = 0;

    public float $Lzunaj = 60;
    public float $Lmax = 30;

    /**
     * Model izračuna: poenostavljen (enoštevilčno) ali podroben (po tercah, SIST EN 12354-3, 4.2).
     * Mora biti pred $fasade, ker se prenese fasadam ob branju konfiguracije.
     */
    public string $model = Fasada::MODEL_POENOSTAVLJEN;

    /**
     * Podroben model: izolirnost prostora po tercah, njeno vrednotenje (Rw, C, Ctr) in uporabljen
     * prilagoditveni faktor (Ctr, če je pri kateri fasadi vpliv prometa, sicer C). Rw prostora
     * (primerja se z minRw) je ovrednotena izolirnost s prilagoditvenim faktorjem.
     */
    public array $R = [];
    public ?float $RwSpekter = null;
    public ?float $C = null;
    public ?float $Ctr = null;
    public ?string $prilagoditveniFaktor = null;

    public array $fasade = [];
    private \stdClass $elementi;

    private array $options;

    /**
     * Class Constructor
     *
     * @param \stdClass|null $elementi Seznam elementov
     * @param \stdClass|string $config Configuration
     * @param array $options Možnosti izračuna
     * @return void
     */
    public function __construct($elementi = null, $config = null, $options = [])
    {
        $this->options = $options;

        if ($elementi) {
            $this->elementi = $elementi;
        } else {
            $this->elementi = new \stdClass();
            $this->elementi->konstrukcije = [];
            $this->elementi->odprtine = [];
            $this->elementi->maliElementi = [];
        }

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
                case 'fasade':
                    if (!empty($config->fasade)) {
                        foreach ($config->fasade as $i => $fasadaConfig) {
                            try {
                                $fasada = new Fasada($this->elementi, $fasadaConfig, ['model' => $this->model]);
                            } catch (\InvalidArgumentException $e) {
                                throw new \InvalidArgumentException(
                                    "zunanjiHrup[$this->id].fasade[$i] " . $e->getMessage(),
                                    0,
                                    $e
                                );
                            }
                            $this->Sf += $fasada->povrsina;
                            $this->fasade[] = $fasada;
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
                        $this->{$prop->getName()} = $configValue;
                    }
            }
        }
    }

    /**
     * Glavna funkcija za analizo cone
     *
     * @param \stdClass|null $splosniPodatki Splošni podatki
     * @return void
     */
    public function analiza($splosniPodatki = null)
    {
        Log::info(sprintf('"%s": Začetek analize zunanjega hrupa - prostor', $this->id));

        if (!$this->fasade || $this->prostornina <= 0 || $this->odmevniCas <= 0 || !is_finite($this->prostornina)) {
            throw new \InvalidArgumentException(
                "zunanjiHrup[$this->id] zahteva fasade, pozitivno prostornino in pozitiven odmevni čas."
            );
        }
        $this->Af = 0.163 * $this->prostornina / $this->odmevniCas;

        $this->Sf = 0;
        foreach ($this->fasade as $fasada) {
            $this->Sf += $fasada->povrsina;
        }

        if ($this->model == Fasada::MODEL_PODROBEN) {
            $this->analizaPodrobna();
        } else {
            // utež posamezne fasade je Si/Sf, zato mora biti Sf sešteta pred zanko
            $sumTau = 0;
            foreach ($this->fasade as $fasada) {
                $sumTau += $fasada->povrsina / $this->Sf * pow(10, -$fasada->Rw / 10);
            }

            $this->Rw = -10 * log10($sumTau) - 10 * log10($this->Sf / $this->Af) + $this->korekcijaBocnegaPrenosa;
        }

        // minimalna izolativnost konstrukcij, da se doseže nivo hrupa
        $this->minRw = $this->Lzunaj - $this->Lmax;

        Log::info(sprintf('"%s": Konec analize zunanjega hrupa - prostor', $this->id));
    }

    /**
     * Podroben model: R(f) = -10 log vsota (S_i/S_f) 10^(-R_i(f)/10) - 10 log(S_f/A_f) + korekcija
     * po tercah 100 Hz do 3150 Hz (R_i(f) fasade že vsebuje dL_fs); Rw, C in Ctr iz spektra.
     *
     * @return void
     */
    private function analizaPodrobna(): void
    {
        $sumTau = array_fill_keys(Calc::FREKVENCE_TERCE, 0.0);
        $vplivPrometa = false;
        foreach ($this->fasade as $fasada) {
            foreach (Calc::FREKVENCE_TERCE as $fq) {
                $sumTau[$fq] += $fasada->povrsina / $this->Sf * pow(10, -$fasada->R[$fq] / 10);
            }
            $vplivPrometa = $vplivPrometa || $fasada->vplivPrometa;
        }

        $this->R = array_map(
            fn($tau) => -10 * log10($tau) - 10 * log10($this->Sf / $this->Af) + $this->korekcijaBocnegaPrenosa,
            $sumTau
        );
        $this->RwSpekter = (float)Calc::Rw($this->R);
        $this->C = (float)Calc::C($this->R);
        $this->Ctr = (float)Calc::Ctr($this->R);
        $this->prilagoditveniFaktor = $vplivPrometa ? 'Ctr' : 'C';
        $this->Rw = $this->RwSpekter + ($vplivPrometa ? $this->Ctr : $this->C);
    }

    /**
     * Export v json
     *
     * @return \stdClass
     */
    public function export()
    {
        $prostor = new \stdClass();

        $reflect = new \ReflectionClass(self::class);
        $props = $reflect->getProperties(\ReflectionProperty::IS_PUBLIC);
        foreach ($props as $prop) {
            if ($prop->isInitialized($this)) {
                if ($prop->getName() == 'fasade') {
                    $prostor->fasade = [];
                    foreach ($this->fasade as $fasada) {
                        $prostor->fasade[] = $fasada->export();
                    }
                } else {
                    $prostor->{$prop->getName()} = $prop->getValue($this);
                }
            }
        }

        return $prostor;
    }
}

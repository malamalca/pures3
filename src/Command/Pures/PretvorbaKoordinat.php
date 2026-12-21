<?php
declare(strict_types=1);

namespace App\Command\Pures;

use App\Core\Command;
use App\Lib\Koordinate;

/**
 * Pretvorba ravninskih koordinat med D96/TM in D48/GK po uradnem modelu GURS.
 *
 * Uporaba:
 *   bin/pures PretvorbaKoordinat <vzhod> <sever> [--obratno] [--json]
 *
 * Privzeto pretvarja iz D96/TM (e, n) v D48/GK (y, x); s stikalom `--obratno`
 * (ali `--d48-v-d96`) pretvarja v nasprotni smeri. V obeh primerih izpiše tudi
 * geografske koordinate (ETRS89 ~ WGS84) in povezavo na Google Maps.
 * Projektnih datotek ne bere in ne spreminja.
 */
class PretvorbaKoordinat extends Command
{
    /**
     * Command run routine
     *
     * @param string|null $vzhod Vzhodna koordinata izvornega sistema
     * @param string|null $sever Severna koordinata izvornega sistema
     * @param array<int, string|null> $args Dodatni argumenti (stikala)
     * @return void
     */
    public function run($vzhod = null, $sever = null, ...$args)
    {
        parent::run();

        $stikala = array_merge([$vzhod, $sever], $args);

        if ($this->hasSwitch($stikala, 'pomoc') || $this->hasSwitch($stikala, 'help')) {
            $this->navodila();

            return;
        }

        if (!is_numeric($vzhod) || !is_numeric($sever)) {
            self::markFailed();
            $this->out('Podati je treba vzhodno in severno koordinato.', 'error');
            $this->navodila();

            return;
        }

        $obratno = $this->hasSwitch($stikala, 'obratno') || $this->hasSwitch($stikala, 'd48-v-d96');
        $koordinate = new Koordinate();

        try {
            if ($obratno) {
                $rezultat = $koordinate->d48ToD96((float)$vzhod, (float)$sever);
                $geo = $koordinate->d96ToLatLon((float)$rezultat['e'], (float)$rezultat['n']);
                $izhod = [
                    'vhod' => ['sistem' => 'D48/GK', 'y' => (float)$vzhod, 'x' => (float)$sever],
                    'izhod' => ['sistem' => 'D96/TM', 'e' => $rezultat['e'], 'n' => $rezultat['n']],
                    'trikotnik' => $rezultat['trikotnik'],
                ];
            } else {
                $rezultat = $koordinate->d96ToD48((float)$vzhod, (float)$sever);
                $geo = $koordinate->d96ToLatLon((float)$vzhod, (float)$sever);
                $izhod = [
                    'vhod' => ['sistem' => 'D96/TM', 'e' => (float)$vzhod, 'n' => (float)$sever],
                    'izhod' => ['sistem' => 'D48/GK', 'y' => $rezultat['y'], 'x' => $rezultat['x']],
                    'trikotnik' => $rezultat['trikotnik'],
                ];
            }

            $izhod['wgs84'] = [
                'sistem' => 'ETRS89',
                'lat' => round($geo['lat'], 8),
                'lon' => round($geo['lon'], 8),
                'latDms' => Koordinate::stopinjeMinuteSekunde($geo['lat'], 'NS'),
                'lonDms' => Koordinate::stopinjeMinuteSekunde($geo['lon'], 'EW'),
            ];
            $izhod['googleMaps'] = Koordinate::googleMaps($geo['lat'], $geo['lon']);
        } catch (\OutOfBoundsException $e) {
            self::markFailed();
            $this->out($e->getMessage(), 'error');

            return;
        }

        if ($this->hasSwitch($stikala, 'json')) {
            $moznosti = JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES;
            echo (string)json_encode($izhod, $moznosti) . "\n";

            return;
        }

        $this->izpisi($izhod);
    }

    /**
     * Izpiši rezultat pretvorbe na konzolo
     *
     * @param array<string, mixed> $izhod Vhodni in izhodni podatki pretvorbe
     * @return void
     */
    private function izpisi(array $izhod): void
    {
        $this->out('Model: GURS, vsedržavna trikotniška transformacija 4.0', 'info');

        foreach (['vhod' => 'info', 'izhod' => 'success'] as $kljuc => $vrstaIzpisa) {
            $podatki = $izhod[$kljuc];
            $sistem = (string)$podatki['sistem'];
            unset($podatki['sistem']);

            $deli = [];
            foreach ($podatki as $oznaka => $vrednost) {
                $deli[] = sprintf('%s = %.3f', $oznaka, $vrednost);
            }

            $this->out(sprintf('%-7s %s', $sistem, implode(', ', $deli)), $vrstaIzpisa);
        }

        $wgs84 = $izhod['wgs84'];
        $this->out(sprintf(
            '%-7s lat = %.8f, lon = %.8f',
            $wgs84['sistem'],
            $wgs84['lat'],
            $wgs84['lon']
        ), 'success');
        $this->out(sprintf('%-7s %s, %s', '', $wgs84['latDms'], $wgs84['lonDms']), 'info');

        $this->out(sprintf('Trikotnik modela: %s', $izhod['trikotnik']), 'info');
        $this->out(sprintf('Google Maps: %s', $izhod['googleMaps']), 'info');
    }

    /**
     * Izpiši navodila za uporabo
     *
     * @return void
     */
    private function navodila(): void
    {
        $this->out('Uporaba: bin/pures PretvorbaKoordinat <vzhod> <sever> [--obratno] [--json]', 'info');
        $this->out('  privzeto:    D96/TM (e, n) -> D48/GK (y, x)', 'info');
        $this->out('  --obratno:   D48/GK (y, x) -> D96/TM (e, n)', 'info');
        $this->out('  --json:      izpis rezultata v obliki JSON', 'info');
        $this->out('V obeh primerih izpiše tudi geografske koordinate (ETRS89 ~ WGS84)', 'info');
        $this->out('in povezavo na Google Maps.', 'info');
        $this->out('Primer: bin/pures PretvorbaKoordinat 462000 101000', 'info');
    }
}

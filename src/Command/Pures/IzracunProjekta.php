<?php
declare(strict_types=1);

namespace App\Command\Pures;

use App\Core\App;
use App\Core\Command;

class IzracunProjekta extends Command
{
    /**
     * Command run routine
     *
     * @param string|null $projectId Project id.
     * @param array|null $args Additional arguments
     * @return void
     */
    public function run($projectId = null, ...$args)
    {
        parent::run();

        $root = App::getProjectFolder('Pures', $projectId);
        $target = $root . 'izracuni';
        $tmp = $root . '.izracuni-' . bin2hex(random_bytes(8));
        $backup = $tmp . '-prejsnji';
        if (!mkdir($tmp)) {
            throw new \RuntimeException("Mape $tmp ni mogoče ustvariti.");
        }

        try {
            App::withCalculationFolder($root, $tmp, function () use ($projectId, $args) {
                $koraki = [
                    new IzracunOkolja(),
                    new IzracunKonstrukcij(),
                    new IzracunCone(),
                    new IzracunTSS(),
                    new IzracunStavbe(),
                ];
                if (!$this->hasSwitch($args, 'noPdf')) {
                    $koraki[] = new PdfIzvoz();
                }
                foreach ($koraki as $korak) {
                    $korak->run($projectId, ...$args);
                    if (self::exitCode() !== 0) {
                        throw new \RuntimeException('Neuspešen korak ' . $korak::class);
                    }
                }
            });

            if (is_dir($target) && !rename($target, $backup)) {
                throw new \RuntimeException('Prejšnjih izračunov ni mogoče premakniti.');
            }
            if (!rename($tmp, $target)) {
                if (is_dir($backup) && !rename($backup, $target)) {
                    throw new \RuntimeException("Prejšnji izračuni so v mapi $backup.");
                }
                throw new \RuntimeException('Objava izračunov ni uspela.');
            }
        } catch (\Throwable $e) {
            if (is_dir($tmp)) {
                $this->odstraniIzracune($tmp);
            }
            $this->out('Novi izračuni niso bili objavljeni. Morebitni obstoječi so iz prejšnjega zagona.', 'error');
            throw $e;
        }

        if (is_dir($backup)) {
            $this->odstraniIzracune($backup);
        }
    }

    /**
     * Odstrani le znane izhode programa. Druge datoteke ohrani v varnostni kopiji.
     *
     * @param string $dir Mapa z izračuni
     * @return void
     */
    private function odstraniIzracune(string $dir): void
    {
        $datoteke = [
            'TSS' => ['ogrevanje', 'prezracevanje', 'razsvetljava', 'fotovoltaika'],
            'konstrukcije' => ['netransparentne', 'transparentne'],
            '' => ['stavba', 'cone', 'okolje'],
        ];
        foreach ([$dir . DS . 'Ref', $dir] as $base) {
            if (!is_dir($base) || is_link($base) || is_link($dir)) {
                continue;
            }
            foreach ($datoteke as $podmapa => $imena) {
                $path = $podmapa === '' ? $base : $base . DS . $podmapa;
                if (!is_dir($path) || is_link($path)) {
                    continue;
                }
                foreach ($imena as $ime) {
                    $file = $path . DS . $ime . '.json';
                    if (is_file($file)) {
                        unlink($file);
                    }
                }
                if (scandir($path) === ['.', '..']) {
                    rmdir($path);
                }
            }
        }
        if (is_dir($dir)) {
            $this->out("Dodatne datoteke so ostale v mapi $dir.", 'warning');
        }
    }
}

<?php
declare(strict_types=1);

namespace App\Core\PDF;

/**
 * Pripenjanje obstoječih pdf datotek (prilog) na konec izdelanega elaborata.
 *
 * Združevanje opravi zunanji program. Preverjeni so qpdf, pdftk in ghostscript;
 * uporabi se prvi najdeni oziroma tisti, ki je nastavljen v `PDF.merge.binary`.
 */
class PdfMerger
{
    /**
     * Programi za združevanje po vrstnem redu uporabe. Ključ je vrsta programa,
     * vrednost pa možna imena izvršljive datoteke.
     *
     * @var array<string, array<string>>
     */
    private const BINARIES = [
        // qpdf in pdftk strani prepišeta brez ponovnega kodiranja vsebine.
        'qpdf' => ['qpdf', 'qpdf.exe'],
        'pdftk' => ['pdftk', 'pdftk.exe'],
        'ghostscript' => ['gswin64c', 'gswin64c.exe', 'gswin32c', 'gswin32c.exe', 'gs'],
    ];

    /**
     * Pretvori imena prilog iz splošnih podatkov v absolutne poti.
     *
     * Dovoljene so samo poti pod podano mapo (npr. mapa "podatki" projekta),
     * z neobveznimi podmapami.
     *
     * @param mixed $priloge Seznam imen datotek iz splošnih podatkov.
     * @param string $baseFolder Mapa, v kateri so priloge.
     * @return array<string> Absolutne poti prilog.
     * @throws \Exception Če je vnos napačen ali datoteka ne obstaja.
     */
    public static function resolvePriloge($priloge, string $baseFolder): array
    {
        if (empty($priloge)) {
            return [];
        }

        $priloge = (array)$priloge;
        $baseReal = realpath($baseFolder);
        if ($baseReal === false) {
            throw new \Exception(sprintf('Mapa s prilogami "%s" ne obstaja.', $baseFolder));
        }
        $baseReal = rtrim($baseReal, '\\/') . DS;

        $resolved = [];
        foreach ($priloge as $priloga) {
            if (!is_string($priloga) || trim($priloga) === '') {
                throw new \Exception('Priloge morajo biti navedene kot imena pdf datotek.');
            }

            $relativna = str_replace(['\\', '/'], DS, trim($priloga));

            if (strtolower((string)pathinfo($relativna, PATHINFO_EXTENSION)) != 'pdf') {
                throw new \Exception(sprintf('Priloga "%s" ni pdf datoteka.', $priloga));
            }

            if (
                str_starts_with($relativna, DS) ||
                preg_match('/^[a-zA-Z]:/', $relativna) === 1 ||
                in_array('..', explode(DS, $relativna), true)
            ) {
                throw new \Exception(sprintf(
                    'Priloga "%s" mora biti podana z relativno potjo v mapi s podatki.',
                    $priloga
                ));
            }

            $polnaPot = realpath($baseReal . $relativna);
            if ($polnaPot === false || !is_file($polnaPot)) {
                throw new \Exception(sprintf('Priloga "%s" ne obstaja v mapi "%s".', $priloga, $baseReal));
            }
            if (!str_starts_with($polnaPot, $baseReal)) {
                throw new \Exception(sprintf('Priloga "%s" je zunaj mape s podatki.', $priloga));
            }
            if (file_get_contents($polnaPot, false, null, 0, 5) != '%PDF-') {
                throw new \Exception(sprintf('Priloga "%s" ni veljavna pdf datoteka.', $priloga));
            }

            $resolved[] = $polnaPot;
        }

        return $resolved;
    }

    /**
     * Pripne priloge na konec pdf datoteke.
     *
     * @param string $pdfFile Pdf datoteka, ki se dopolni.
     * @param array<string> $priloge Absolutne poti prilog.
     * @param array<mixed> $options Nastavitve združevanja (binary, engine).
     * @return void
     * @throws \Exception Če združevanje ne uspe.
     */
    public static function append(string $pdfFile, array $priloge, array $options = []): void
    {
        if (empty($priloge)) {
            return;
        }
        if (!is_file($pdfFile)) {
            throw new \Exception(sprintf('Datoteka "%s" ne obstaja.', $pdfFile));
        }

        [$binary, $engine] = self::resolveBinary($options);

        $mergedFile = TMP . uniqid('merge-', true) . '.pdf';
        $command = self::buildCommand($engine, $binary, [$pdfFile, ...array_values($priloge)], $mergedFile);

        try {
            $output = '';
            $returnCode = self::execute($command, $output);

            // qpdf z opozorili vrne 3, izhodna datoteka je kljub temu zapisana.
            $uspesno = in_array($returnCode, $engine == 'qpdf' ? [0, 3] : [0], true) &&
                is_file($mergedFile) && filesize($mergedFile) > 0;

            if (!$uspesno) {
                throw new \Exception(sprintf(
                    'Pripenjanje prilog z programom "%s" ni uspelo (koda %d): %s',
                    $binary,
                    $returnCode,
                    $output
                ));
            }

            // Program lahko vrne 0 in zapiše okrnjeno datoteko. Elaborat se prepiše
            // šele, ko je združena datoteka videti cela.
            if (!self::isCompletePdf($mergedFile)) {
                throw new \Exception(sprintf(
                    'Program "%s" je zapisal nepopolno pdf datoteko, elaborat je ohranjen nespremenjen.',
                    $binary
                ));
            }

            if (!rename($mergedFile, $pdfFile)) {
                // Rename prek obstoječe datoteke na Windows lahko odpove.
                if (!copy($mergedFile, $pdfFile)) {
                    throw new \Exception(sprintf('Datoteke "%s" ni mogoče zapisati.', $pdfFile));
                }
            }
        } finally {
            if (is_file($mergedFile)) {
                unlink($mergedFile);
            }
        }
    }

    /**
     * Preveri, ali je pdf datoteka videti cela - ima glavo in zaključek.
     *
     * @param string $filename Pdf datoteka.
     * @return bool
     */
    private static function isCompletePdf(string $filename): bool
    {
        if (file_get_contents($filename, false, null, 0, 5) != '%PDF-') {
            return false;
        }

        $size = (int)filesize($filename);
        $rep = (string)file_get_contents($filename, false, null, max(0, $size - 1024), 1024);

        return str_contains($rep, '%%EOF');
    }

    /**
     * Vrne program za združevanje in njegovo vrsto.
     *
     * @param array<mixed> $options Nastavitve združevanja (binary, engine).
     * @return array{0: string, 1: string}
     * @throws \Exception Če ni na voljo nobenega programa za združevanje.
     */
    private static function resolveBinary(array $options): array
    {
        $binary = !empty($options['binary']) ? (string)$options['binary'] : null;
        $engine = !empty($options['engine']) ? strtolower((string)$options['engine']) : null;

        if ($binary !== null) {
            if (
                (str_contains($binary, '/') || str_contains($binary, '\\')) &&
                !is_file($binary)
            ) {
                throw new \Exception(sprintf('Programa za pripenjanje prilog "%s" ni mogoče najti.', $binary));
            }

            $engine ??= self::detectEngine($binary);
            if ($engine === null) {
                throw new \Exception(sprintf(
                    'Programa "%s" ni mogoče prepoznati. Nastavite PDF.merge.engine (qpdf, pdftk ali ghostscript).',
                    $binary
                ));
            }

            return [$binary, $engine];
        }

        foreach (self::BINARIES as $vrsta => $imena) {
            if ($engine !== null && $engine != $vrsta) {
                continue;
            }
            foreach ($imena as $ime) {
                $najden = self::findInPath($ime);
                if ($najden !== null) {
                    return [$najden, $vrsta];
                }
            }
        }

        throw new \Exception(
            'Za pripenjanje prilog ni na voljo nobenega programa. Namestite qpdf, pdftk ali ghostscript ' .
            'oziroma nastavite pot v PDF.merge.binary.'
        );
    }

    /**
     * Ugotovi vrsto programa iz imena izvršljive datoteke.
     *
     * @param string $binary Pot do programa.
     * @return string|null
     */
    private static function detectEngine(string $binary): ?string
    {
        $ime = strtolower(pathinfo($binary, PATHINFO_FILENAME));
        foreach (self::BINARIES as $vrsta => $imena) {
            foreach ($imena as $kandidat) {
                if ($ime == strtolower(pathinfo($kandidat, PATHINFO_FILENAME))) {
                    return $vrsta;
                }
            }
        }

        return null;
    }

    /**
     * Poišče program med mapami v PATH.
     *
     * @param string $ime Ime izvršljive datoteke.
     * @return string|null Polna pot ali null.
     */
    private static function findInPath(string $ime): ?string
    {
        $path = (string)getenv('PATH');
        if ($path === '') {
            return null;
        }

        foreach (explode(PATH_SEPARATOR, $path) as $mapa) {
            $mapa = trim($mapa);
            if ($mapa === '') {
                continue;
            }
            $polnaPot = rtrim($mapa, '\\/') . DS . $ime;
            if (is_file($polnaPot)) {
                return $polnaPot;
            }
        }

        return null;
    }

    /**
     * Sestavi ukaz za združevanje pdf datotek.
     *
     * @param string $engine Vrsta programa.
     * @param string $binary Pot do programa.
     * @param list<string> $sources Vhodne datoteke v želenem vrstnem redu.
     * @param string $target Izhodna datoteka.
     * @return list<string>
     */
    private static function buildCommand(string $engine, string $binary, array $sources, string $target): array
    {
        switch ($engine) {
            case 'qpdf':
                return array_merge([$binary, '--empty', '--pages'], $sources, ['--', $target]);
            case 'pdftk':
                return array_merge([$binary], $sources, ['cat', 'output', $target]);
            default:
                return array_merge([
                    $binary,
                    '-q',
                    '-dNOPAUSE',
                    '-dBATCH',
                    '-dSAFER',
                    '-sDEVICE=pdfwrite',
                    '-dPrinted=false',
                    '-sOutputFile=' . $target,
                ], $sources);
        }
    }

    /**
     * Zažene program. Ukaz je podan kot tabela, zato lupina ni vključena in
     * argumentov ni treba ubežiti.
     *
     * @param list<string> $command Ukaz z argumenti.
     * @param string $output Zbrana izpisa stdout in stderr.
     * @return int Izhodna koda.
     */
    private static function execute(array $command, string &$output): int
    {
        $descriptors = [
            0 => ['pipe', 'r'],
            1 => ['pipe', 'w'],
            2 => ['pipe', 'w'],
        ];

        $pipes = [];
        $process = proc_open($command, $descriptors, $pipes);
        if (!is_resource($process)) {
            $output = 'Programa ' . $command[0] . ' ni mogoče zagnati.';

            return -1;
        }

        fclose($pipes[0]);
        $output = (string)stream_get_contents($pipes[1]) . (string)stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);

        return proc_close($process);
    }
}

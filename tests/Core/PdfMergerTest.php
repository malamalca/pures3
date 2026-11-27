<?php
declare(strict_types=1);

namespace App\Test\Core;

use App\Core\PDF\PdfMerger;
use PHPUnit\Framework\TestCase;

class PdfMergerTest extends TestCase
{
    /**
     * Začasna mapa s "podatki"
     *
     * @var string
     */
    private string $folder = '';

    /**
     * @inheritDoc
     */
    protected function setUp(): void
    {
        parent::setUp();

        $this->folder = TMP . 'pdfmerger-' . uniqid() . DS;
        mkdir($this->folder . 'priloge', 0777, true);
    }

    /**
     * @inheritDoc
     */
    protected function tearDown(): void
    {
        $this->removeFolder($this->folder);

        parent::tearDown();
    }

    public function testPrazenSeznam(): void
    {
        $this->assertSame([], PdfMerger::resolvePriloge([], $this->folder));
        $this->assertSame([], PdfMerger::resolvePriloge(null, $this->folder));
    }

    public function testPotiVMapiPodatkiInPodmapi(): void
    {
        $this->writePdf('prvadatoteka.pdf');
        $this->writePdf('priloge' . DS . 'drugapriponka.pdf');

        $resolved = PdfMerger::resolvePriloge(
            ['prvadatoteka.pdf', 'priloge/drugapriponka.pdf'],
            $this->folder
        );

        $this->assertCount(2, $resolved);
        $this->assertSame(realpath($this->folder . 'prvadatoteka.pdf'), $resolved[0]);
        $this->assertSame(realpath($this->folder . 'priloge' . DS . 'drugapriponka.pdf'), $resolved[1]);
    }

    public function testManjkajocaDatoteka(): void
    {
        $this->expectExceptionMessageMatches('/ne obstaja/');

        PdfMerger::resolvePriloge(['manjka.pdf'], $this->folder);
    }

    public function testNiPdf(): void
    {
        $this->writePdf('priloga.txt');

        $this->expectExceptionMessageMatches('/ni pdf datoteka/');

        PdfMerger::resolvePriloge(['priloga.txt'], $this->folder);
    }

    public function testNeveljavnaVsebina(): void
    {
        file_put_contents($this->folder . 'lazna.pdf', 'to ni pdf');

        $this->expectExceptionMessageMatches('/ni veljavna pdf datoteka/');

        PdfMerger::resolvePriloge(['lazna.pdf'], $this->folder);
    }

    public function testPotNavzgorNiDovoljena(): void
    {
        $this->expectExceptionMessageMatches('/relativno potjo/');

        PdfMerger::resolvePriloge(['../skrivnost.pdf'], $this->folder);
    }

    public function testAbsolutnaPotNiDovoljena(): void
    {
        $this->expectExceptionMessageMatches('/relativno potjo/');

        PdfMerger::resolvePriloge([DS . 'etc' . DS . 'skrivnost.pdf'], $this->folder);
    }

    public function testPripenjanjeStraniNaElaborat(): void
    {
        $elaborat = $this->folder . 'elaborat.pdf';
        copy($this->ustvariTestniPdf('A'), $elaborat);
        $priloga = $this->folder . 'priloga.pdf';
        copy($this->ustvariTestniPdf('B'), $priloga);

        try {
            PdfMerger::append($elaborat, [$priloga]);
        } catch (\Exception $e) {
            if (str_contains($e->getMessage(), 'ni na voljo nobenega programa')) {
                $this->markTestSkipped('Za združevanje pdf ni na voljo qpdf, pdftk ali ghostscript.');
            }
            throw $e;
        }

        $vsebina = (string)file_get_contents($elaborat);
        $this->assertSame('%PDF-', substr($vsebina, 0, 5));
        $this->assertSame(2, $this->steviloStrani($vsebina));
    }

    public function testNeuspeloZdruzevanjeOhraniElaborat(): void
    {
        $elaborat = $this->folder . 'elaborat.pdf';
        copy($this->ustvariTestniPdf('A'), $elaborat);
        $original = (string)file_get_contents($elaborat);

        try {
            // Php kot "program za združevanje" se konca z napako in ne zapise nicesar.
            PdfMerger::append(
                $elaborat,
                [$elaborat],
                ['binary' => PHP_BINARY, 'engine' => 'qpdf']
            );
            $this->fail('Pričakovana je bila izjema.');
        } catch (\Exception $e) {
            $this->assertStringContainsString('ni uspelo', $e->getMessage());
        }

        $this->assertSame($original, (string)file_get_contents($elaborat));
    }

    /**
     * Zapiše najmanjši veljaven pdf z eno stranjo.
     *
     * @param string $relativePath Pot glede na začasno mapo.
     * @return string Polna pot datoteke.
     */
    private function writePdf(string $relativePath): string
    {
        $filename = $this->folder . str_replace(['\\', '/'], DS, $relativePath);
        copy($this->ustvariTestniPdf('X'), $filename);

        return $filename;
    }

    /**
     * Ustvari enostransko pdf datoteko z besedilom.
     *
     * @param string $text Besedilo na strani.
     * @return string Polna pot datoteke.
     */
    private function ustvariTestniPdf(string $text): string
    {
        $objects = [
            "1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n",
            "2 0 obj\n<< /Type /Pages /Kids [3 0 R] /Count 1 >>\nendobj\n",
            "3 0 obj\n<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] " .
                "/Resources << /Font << /F1 5 0 R >> >> /Contents 4 0 R >>\nendobj\n",
            null,
            "5 0 obj\n<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>\nendobj\n",
        ];
        $stream = 'BT /F1 24 Tf 72 720 Td (' . $text . ') Tj ET';
        $objects[3] = "4 0 obj\n<< /Length " . strlen($stream) . " >>\nstream\n" . $stream . "\nendstream\nendobj\n";

        $pdf = "%PDF-1.4\n";
        $offsets = [];
        foreach ($objects as $object) {
            $offsets[] = strlen($pdf);
            $pdf .= $object;
        }

        $xrefOffset = strlen($pdf);
        $pdf .= "xref\n0 " . (count($objects) + 1) . "\n0000000000 65535 f \n";
        foreach ($offsets as $offset) {
            $pdf .= sprintf("%010d 00000 n \n", $offset);
        }
        $pdf .= "trailer\n<< /Size " . (count($objects) + 1) . " /Root 1 0 R >>\nstartxref\n" .
            $xrefOffset . "\n%%EOF\n";

        $filename = $this->folder . 'vir-' . uniqid() . '.pdf';
        file_put_contents($filename, $pdf);

        return $filename;
    }

    /**
     * Prešteje strani v pdf vsebini.
     *
     * @param string $vsebina Vsebina pdf datoteke.
     * @return int
     */
    private function steviloStrani(string $vsebina): int
    {
        return preg_match_all('/\/Type\s*\/Page[^s]/', $vsebina);
    }

    /**
     * Pobriše začasno mapo.
     *
     * @param string $path Mapa.
     * @return void
     */
    private function removeFolder(string $path): void
    {
        if (!is_dir($path)) {
            return;
        }
        $entries = (array)scandir($path);
        foreach ($entries as $entry) {
            if ($entry == '.' || $entry == '..') {
                continue;
            }
            $fullPath = $path . DS . $entry;
            if (is_dir($fullPath)) {
                $this->removeFolder($fullPath);
            } else {
                unlink($fullPath);
            }
        }
        rmdir($path);
    }
}

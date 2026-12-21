<?php
declare(strict_types=1);

namespace App\Test\Core;

use App\Core\PDF\PdfFactory;
use PHPUnit\Framework\TestCase;

final class TCPDFEngineTest extends TestCase
{
    public function testIzvozElaborata(): void
    {
        $pdf = PdfFactory::create('TCPDF', []);
        $pdf->setHeaderHtml('Zaščita pred hrupom');
        $pdf->setFooterHtml('Priloga');
        $pdf->newPage('<h1>Izračun</h1><p>Širina okvirja je 10 cm.</p>');
        $pdf->newPage('<p>Druga stran</p>');
        $this->assertSame(2, $pdf->getNumPages());

        $path = TMP . 'tcpdf-' . bin2hex(random_bytes(8)) . '.pdf';
        try {
            $this->assertTrue($pdf->saveAs($path));
            $data = file_get_contents($path);
            $this->assertStringStartsWith('%PDF-', $data);
            $this->assertStringEndsWith('%%EOF', rtrim($data));
        } finally {
            if (is_file($path)) {
                unlink($path);
            }
        }
    }
}

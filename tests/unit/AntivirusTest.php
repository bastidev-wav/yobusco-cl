<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Libraries\LocalUpload;
use App\Services\Antivirus\ClamAvScanner;
use App\Services\Antivirus\MalwareScannerInterface;
use App\Services\Antivirus\NullScanner;
use App\Services\Antivirus\ScanResult;
use CodeIgniter\Config\Services;
use Tests\Support\AppTestCase;

/**
 * Antivirus: protocolo INSTREAM de clamd (con un clamd de mentira) e integración con las subidas de archivos.
 */
final class AntivirusTest extends AppTestCase
{
    /** @var list<string> */
    private array $tempFiles = [];

    /** @var list<resource> extremos "servidor" de los clamd de mentira (si se liberan, el sistema descarta la respuesta pendiente) */
    private array $sockets = [];

    protected function tearDown(): void
    {
        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }
        foreach (db_connect()->table('media_assets')->where('kind', 'file')->get()->getResultArray() as $row) {
            $asset = model(\App\Models\MediaAssetModel::class)->find((int) $row['id']);
            if ($asset !== null) {
                service('images')->deleteAsset($asset);
            }
        }
        Services::reset();

        parent::tearDown();
    }

    private function tempFile(string $content, string $name = 'adjunto.pdf'): string
    {
        $path = tempnam(sys_get_temp_dir(), 'av');
        file_put_contents($path, $content);
        $this->tempFiles[] = $path;

        return $path;
    }

    private function pdf(string $padding = ''): string
    {
        return "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n" . $padding;
    }

    /**
     * Un clamd de mentira: un par de sockets conectados. Lo que el escáner escribe se lee en `$server`, y la
     * respuesta de clamd se deja escrita de antemano.
     *
     * @return array{0: ClamAvScanner, 1: resource} escáner y el extremo "servidor" para inspeccionar lo enviado
     */
    private function fakeClamd(string $answer): array
    {
        // Windows solo admite pares de sockets TCP; Linux solo los de dominio Unix.
        $pair = stream_socket_pair(DIRECTORY_SEPARATOR === '\\' ? STREAM_PF_INET : STREAM_PF_UNIX, STREAM_SOCK_STREAM, STREAM_IPPROTO_IP);
        $this->assertNotFalse($pair);
        [$client, $server] = $pair;
        fwrite($server, $answer);
        $this->sockets[] = $server;

        return [new ClamAvScanner(timeout: 2, connector: static fn () => $client), $server];
    }

    /** Todo lo que el escáner envió. */
    private function received($server): string
    {
        stream_set_blocking($server, false);

        return (string) stream_get_contents($server);
    }

    // ---------------------------------------------------------------- Protocolo clamd

    public function testCleanFileUsesInstreamAndIsReportedClean(): void
    {
        [$scanner, $server] = $this->fakeClamd("stream: OK\0");

        $result = $scanner->scan($this->tempFile('hola mundo'));

        $this->assertTrue($result->isClean());
        $sent = $this->received($server);
        $this->assertStringStartsWith("zINSTREAM\0", $sent);
        $this->assertSame(pack('N', 10) . 'hola mundo' . pack('N', 0), substr($sent, strlen("zINSTREAM\0")), 'Bloque con su longitud y terminador de longitud cero.');
    }

    public function testLargeFilesAreSentInSeveralChunks(): void
    {
        [$scanner, $server] = $this->fakeClamd("stream: OK\0");
        $content = str_repeat('A', 20000);

        $scanner->scan($this->tempFile($content));

        $sent = substr($this->received($server), strlen("zINSTREAM\0"));
        $data = '';
        $chunks = 0;
        while (strlen($sent) > 4) {
            $length = (int) unpack('N', substr($sent, 0, 4))[1];
            $sent   = substr($sent, 4);
            if ($length === 0) {
                break;
            }
            $this->assertLessThanOrEqual(8192, $length);
            $data .= substr($sent, 0, $length);
            $sent  = substr($sent, $length);
            $chunks++;
        }

        $this->assertSame($content, $data);
        $this->assertSame(3, $chunks, '20000 bytes = 8192 + 8192 + 3616');
    }

    public function testInfectedFileReportsTheSignature(): void
    {
        [$scanner] = $this->fakeClamd("stream: Win.Test.EICAR_HDB-1 FOUND\0");

        $result = $scanner->scan($this->tempFile('x'));

        $this->assertTrue($result->isInfected());
        $this->assertSame('Win.Test.EICAR_HDB-1', $result->signature);
    }

    public function testClamdErrorsAreReportedAsErrorsNeverAsClean(): void
    {
        foreach (["INSTREAM size limit exceeded. ERROR\0", "unknown command\0", "\0"] as $answer) {
            [$scanner] = $this->fakeClamd($answer);

            $result = $scanner->scan($this->tempFile('x'));

            $this->assertTrue($result->isError(), $answer);
            $this->assertFalse($result->isClean());
        }
    }

    public function testUnreachableClamdIsAnErrorNotAnException(): void
    {
        $scanner = new ClamAvScanner(host: '127.0.0.1', port: 1, timeout: 1);   // nadie escucha en el puerto 1

        $result = $scanner->scan($this->tempFile('x'));

        $this->assertTrue($result->isError());
        $this->assertFalse($scanner->ping());
        $this->assertNull($scanner->version());
    }

    public function testMissingFileIsAnError(): void
    {
        [$scanner] = $this->fakeClamd("stream: OK\0");

        $this->assertTrue($scanner->scan(sys_get_temp_dir() . '/no-existe-' . bin2hex(random_bytes(4)))->isError());
    }

    public function testPingAndVersion(): void
    {
        [$scanner] = $this->fakeClamd("PONG\0");
        $this->assertTrue($scanner->ping());

        [$scanner] = $this->fakeClamd("ClamAV 1.4.1/27500/Sun Oct  5 08:00:00 2026\0");
        $this->assertSame('ClamAV 1.4.1/27500/Sun Oct  5 08:00:00 2026', $scanner->version());
    }

    public function testNullScannerSaysItDidNotScan(): void
    {
        $scanner = new NullScanner();

        $this->assertFalse($scanner->isActive());
        $this->assertSame(ScanResult::SKIPPED, $scanner->scan('cualquiera')->status);
    }

    public function testDriverSettingChoosesTheScanner(): void
    {
        $this->assertInstanceOf(NullScanner::class, \Config\Services::malwareScanner(false), 'Por defecto no hay antivirus.');

        $config = config(\Config\Platform::class);
        $config->antivirusDriver = 'clamav';
        $this->assertInstanceOf(ClamAvScanner::class, \Config\Services::malwareScanner(false));

        $config->antivirusDriver = 'otro';
        $this->expectException(\RuntimeException::class);
        \Config\Services::malwareScanner(false);
    }

    // ---------------------------------------------------------------- Integración con las subidas

    private function useScanner(MalwareScannerInterface $scanner): void
    {
        Services::injectMock('malwareScanner', $scanner);
    }

    private function scannerReturning(ScanResult $result): MalwareScannerInterface
    {
        return new class ($result) implements MalwareScannerInterface {
            public int $scans = 0;

            public function __construct(private readonly ScanResult $result)
            {
            }

            public function name(): string
            {
                return 'fake';
            }

            public function isActive(): bool
            {
                return true;
            }

            public function scan(string $path): ScanResult
            {
                $this->scans++;

                return $this->result;
            }
        };
    }

    private function upload(string $content): array
    {
        $owner = $this->makeUser();

        return service('images')->uploadFile(LocalUpload::fromPath($this->tempFile($content), 'adjunto.pdf'), $owner->id, 'chat');
    }

    public function testInfectedUploadsAreRejectedAndAudited(): void
    {
        $scanner = $this->scannerReturning(ScanResult::infected('Eicar-Test-Signature'));
        $this->useScanner($scanner);

        $result = $this->upload($this->pdf());

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('malicioso', $result['error']);
        $this->assertSame(0, db_connect()->table('media_assets')->where('kind', 'file')->countAllResults(), 'No queda ningún registro.');
        $this->assertSame(1, db_connect()->table('audit_logs')->where('action', 'upload_blocked_malware')->like('metadata', 'Eicar-Test-Signature')->countAllResults());
    }

    public function testCleanUploadsAreAcceptedAndMarkedAsScanned(): void
    {
        $scanner = $this->scannerReturning(ScanResult::clean());
        $this->useScanner($scanner);

        $result = $this->upload($this->pdf());

        $this->assertTrue($result['ok']);
        $this->assertSame(1, $scanner->scans);
        $codes = array_column($result['asset']->moderation_flags ?? [], 'code');
        $this->assertContains('file_scanned', $codes);
        $this->assertNotContains('file_unscanned', $codes);
    }

    public function testWhenTheScannerFailsUploadsAreRejectedByDefault(): void
    {
        $this->useScanner($this->scannerReturning(ScanResult::error('clamd caído')));

        $result = $this->upload($this->pdf());

        $this->assertFalse($result['ok'], 'fail-closed');
        $this->assertStringContainsString('analizar', $result['error']);
        $this->assertSame(0, db_connect()->table('media_assets')->where('kind', 'file')->countAllResults());
    }

    public function testFailOpenAcceptsTheFileButKeepsItMarkedAsUnscanned(): void
    {
        config(\Config\Platform::class)->antivirusFailOpen = true;
        $this->useScanner($this->scannerReturning(ScanResult::error('clamd caído')));

        $result = $this->upload($this->pdf());

        $this->assertTrue($result['ok']);
        $this->assertContains('file_unscanned', array_column($result['asset']->moderation_flags ?? [], 'code'));
    }

    public function testWithoutAnAntivirusFilesAreStillMarkedAsUnscanned(): void
    {
        $result = $this->upload($this->pdf());

        $this->assertTrue($result['ok']);
        $this->assertContains('file_unscanned', array_column($result['asset']->moderation_flags ?? [], 'code'), 'No se aparenta haber revisado lo que no se revisó.');
    }

    public function testImagesAreScannedToo(): void
    {
        $scanner = $this->scannerReturning(ScanResult::infected('Img.Polyglot'));
        $this->useScanner($scanner);
        $owner = $this->makeUser();

        $path   = \App\Database\Seeds\Support\DemoArt::make('Foto', 1234, 'test', 800, 600);
        $result = service('images')->upload(LocalUpload::fromPath($path, 'foto.jpg', 'image/jpeg'), $owner->id, 'listing');
        @unlink($path);

        $this->assertFalse($result['ok']);
        $this->assertSame(1, $scanner->scans);
    }

    public function testTheCheckCommandReportsADisabledAntivirusWithoutFailing(): void
    {
        $this->resetStreamFilterBuffer();
        command('app:antivirus-check');

        $this->assertStringContainsString('desactivado', $this->getStreamFilterBuffer());
    }

    use \CodeIgniter\Test\StreamFilterTrait;
}

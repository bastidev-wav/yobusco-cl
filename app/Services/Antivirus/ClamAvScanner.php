<?php

declare(strict_types=1);

namespace App\Services\Antivirus;

use Throwable;

/**
 * Cliente del demonio ClamAV (clamd) con el protocolo INSTREAM: el archivo viaja por el socket en bloques, de modo
 * que clamd no necesita acceso al disco del servidor web (sirve también si clamd está en otro equipo).
 *
 *   zINSTREAM\0 · [4 bytes longitud (big endian)][datos]… · [0x00000000]  →  "stream: OK" | "stream: <Firma> FOUND" | "… ERROR"
 *
 * Referencia: manpage de clamd, comando INSTREAM.
 */
final class ClamAvScanner implements MalwareScannerInterface
{
    private const CHUNK_SIZE = 8192;

    /** @var (callable(): mixed)|null fábrica de conexiones (los tests inyectan un socket de prueba) */
    private $connector;

    /**
     * @param (callable(): mixed)|null $connector devuelve un recurso de flujo ya conectado a clamd
     */
    public function __construct(
        private readonly string $host = '127.0.0.1',
        private readonly int $port = 3310,
        private readonly string $socket = '',
        private readonly int $timeout = 15,
        ?callable $connector = null,
    ) {
        $this->connector = $connector;
    }

    public function name(): string
    {
        return 'clamav';
    }

    public function isActive(): bool
    {
        return true;
    }

    public function scan(string $path): ScanResult
    {
        $file = @fopen($path, 'rb');
        if ($file === false) {
            return ScanResult::error('No se pudo leer el archivo a analizar.');
        }

        try {
            $stream = $this->connect();
            fwrite($stream, "zINSTREAM\0");

            while (! feof($file)) {
                $chunk = fread($file, self::CHUNK_SIZE);
                if ($chunk === false || $chunk === '') {
                    break;
                }
                $this->write($stream, pack('N', strlen($chunk)) . $chunk);
            }
            $this->write($stream, pack('N', 0));

            $answer = $this->readAnswer($stream);
            fclose($stream);
        } catch (Throwable $e) {
            return ScanResult::error($e->getMessage());
        } finally {
            fclose($file);
        }

        return $this->interpret($answer);
    }

    /** Comprueba que clamd responde (PING/PONG). */
    public function ping(): bool
    {
        try {
            $stream = $this->connect();
            fwrite($stream, "zPING\0");
            $answer = $this->readAnswer($stream);
            fclose($stream);

            return $answer === 'PONG';
        } catch (Throwable) {
            return false;
        }
    }

    /** Versión de clamd y de la base de firmas (útil para diagnóstico). */
    public function version(): ?string
    {
        try {
            $stream = $this->connect();
            fwrite($stream, "zVERSION\0");
            $answer = $this->readAnswer($stream);
            fclose($stream);

            return $answer !== '' ? $answer : null;
        } catch (Throwable) {
            return null;
        }
    }

    // ------------------------------------------------------------------

    private function interpret(string $answer): ScanResult
    {
        // "stream: OK" · "stream: Eicar-Signature FOUND" · "INSTREAM size limit exceeded. ERROR"
        if (preg_match('/^stream:\s*OK$/', $answer) === 1) {
            return ScanResult::clean();
        }

        if (preg_match('/^stream:\s*(.+?)\s+FOUND$/', $answer, $m) === 1) {
            return ScanResult::infected($m[1]);
        }

        return ScanResult::error($answer !== '' ? $answer : 'Respuesta vacía de clamd.');
    }

    /** @return resource */
    private function connect()
    {
        if ($this->connector !== null) {
            $stream = ($this->connector)();
        } else {
            $address = $this->socket !== '' ? 'unix://' . $this->socket : 'tcp://' . $this->host . ':' . $this->port;
            $stream  = @stream_socket_client($address, $errno, $errstr, $this->timeout);
            if ($stream === false) {
                throw new \RuntimeException("No se pudo conectar con clamd ({$address}): {$errstr}");
            }
        }

        if (! is_resource($stream)) {
            throw new \RuntimeException('No se pudo conectar con clamd.');
        }

        stream_set_timeout($stream, $this->timeout);

        return $stream;
    }

    /** @param resource $stream */
    private function write($stream, string $data): void
    {
        $length = strlen($data);
        $sent   = 0;

        while ($sent < $length) {
            $written = @fwrite($stream, substr($data, $sent));
            if ($written === false || $written === 0) {
                // clamd puede cerrar antes (p. ej. por superar StreamMaxLength): la respuesta explica el motivo.
                return;
            }
            $sent += $written;
        }
    }

    /** @param resource $stream */
    private function readAnswer($stream): string
    {
        $answer = stream_get_line($stream, 4096, "\0");
        $meta   = stream_get_meta_data($stream);

        if ($answer === false) {
            throw new \RuntimeException($meta['timed_out'] ? 'clamd no respondió a tiempo.' : 'clamd cerró la conexión sin responder.');
        }

        return trim($answer);
    }
}

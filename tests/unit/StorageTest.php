<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Libraries\AwsSigV4;
use App\Libraries\LocalUpload;
use App\Libraries\Storage\LocalDisk;
use App\Libraries\Storage\S3Disk;
use App\Libraries\Storage\StorageException;
use App\Libraries\Storage\StorageManager;
use App\Database\Seeds\Support\DemoArt;
use App\Models\MediaAssetModel;
use CodeIgniter\CLI\CLI;
use CodeIgniter\Config\Services;
use CodeIgniter\Test\StreamFilterTrait;
use Config\Platform;
use Config\Storage;
use Tests\Support\AppTestCase;
use Tests\Support\FakeS3Client;

/**
 * Almacenamiento de archivos: disco local, disco S3 (firma, estilos de URL, errores), subidas y borrados a través del
 * disco configurado y migración entre discos.
 */
final class StorageTest extends AppTestCase
{
    use StreamFilterTrait;

    /** @var array<string, mixed> */
    private array $storageOriginal = [];
    /** @var array<string, mixed> */
    private array $platformOriginal = [];
    private string $root;
    /** @var list<string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->storageOriginal  = get_object_vars(config(Storage::class));
        $this->platformOriginal = get_object_vars(config(Platform::class));
        $this->root             = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'yb-storage-' . bin2hex(random_bytes(4));
        $this->resetStreamFilterBuffer();

        $config              = config(Storage::class);
        $config->s3Endpoint  = '';
        $config->s3Region    = 'us-east-1';
        $config->s3Bucket    = 'yobusco-test';
        $config->s3AccessKey = 'AKIATESTKEY';
        $config->s3SecretKey = 'secreto-de-prueba';
        $config->s3Prefix    = '';
    }

    protected function tearDown(): void
    {
        parent::tearDown();   // borra los medios creados (todavía con el S3 de mentira)

        foreach ($this->storageOriginal as $name => $value) {
            config(Storage::class)->{$name} = $value;
        }
        foreach ($this->platformOriginal as $name => $value) {
            config(Platform::class)->{$name} = $value;
        }
        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }
        $this->removeDir($this->root);
        Services::reset();
    }

    private function removeDir(string $dir): void
    {
        if (! is_dir($dir)) {
            return;
        }
        foreach (new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST) as $item) {
            $item->isDir() ? @rmdir($item->getPathname()) : @unlink($item->getPathname());
        }
        @rmdir($dir);
    }

    private function tempFile(string $content): string
    {
        $path = tempnam(sys_get_temp_dir(), 'yb-st');
        file_put_contents($path, $content);
        $this->tempFiles[] = $path;

        return $path;
    }

    /** Activa el S3 de mentira y lo deja como disco de las subidas nuevas. */
    private function useS3(string $region = 'us-east-1'): FakeS3Client
    {
        $fake = new FakeS3Client(region: $region);
        Services::injectMock('curlrequest', $fake);
        config(Platform::class)->storageDisk = 's3';

        return $fake;
    }

    private function s3(): S3Disk
    {
        return new S3Disk(config(Storage::class));
    }

    private function pdf(): string
    {
        return "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n";
    }

    /** Ejecuta un comando spark como lo haría la consola y devuelve lo que imprimió. */
    private function spark(string $line): string
    {
        $original = $_SERVER['argv'] ?? [];

        $_SERVER['argv'] = ['spark', ...preg_split('/\s+/', trim($line))];
        $_SERVER['argc'] = count($_SERVER['argv']);
        CLI::init();
        $this->resetStreamFilterBuffer();

        try {
            command($line);

            return $this->getStreamFilterBuffer();
        } finally {
            $_SERVER['argv'] = $original;
            $_SERVER['argc'] = count($original);
            CLI::init();
        }
    }

    // ---------------------------------------------------------------- Firma de S3

    /**
     * Ejemplos oficiales de la documentación de S3 («Signature Calculations for the Authorization Header»):
     * misma clave, fecha y peticiones; la firma esperada es la que publica AWS.
     */
    public function testS3SignaturesMatchTheOfficialAwsExamples(): void
    {
        $signer = new AwsSigV4('AKIAIOSFODNN7EXAMPLE', 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY', 'us-east-1', 's3');
        $time   = 1369353600;   // 20130524T000000Z
        $host   = 'examplebucket.s3.amazonaws.com';
        $empty  = hash('sha256', '');

        $get = $signer->sign('GET', $host, '/test.txt', [], ['range' => 'bytes=0-9', 'x-amz-content-sha256' => $empty], '', $time);
        $this->assertStringEndsWith('Signature=f0e8bdb87c964420e857bd35b5d6ed310bd44f0170aba48dd91039c6036bdb41', $get['authorization'], 'GET Object');

        $body = 'Welcome to Amazon S3.';
        $put  = $signer->sign('PUT', $host, '/test$file.text', [], [
            'date' => 'Fri, 24 May 2013 00:00:00 GMT', 'x-amz-storage-class' => 'REDUCED_REDUNDANCY', 'x-amz-content-sha256' => hash('sha256', $body),
        ], $body, $time);
        $this->assertStringEndsWith('Signature=98ad721746da40c64f1a55b78f14c238d841ea1380cd77a1b5971af0ece108bd', $put['authorization'], 'PUT Object (con «$» en la clave)');

        $lifecycle = $signer->sign('GET', $host, '/', ['lifecycle' => ''], ['x-amz-content-sha256' => $empty], '', $time);
        $this->assertStringEndsWith('Signature=fea454ca298b7da1c68078a5d1bdbfbbe0d65c699e0f91ac7a200a0136783543', $lifecycle['authorization'], 'GET Bucket Lifecycle');

        $list = $signer->sign('GET', $host, '/', ['max-keys' => '2', 'prefix' => 'J'], ['x-amz-content-sha256' => $empty], '', $time);
        $this->assertStringEndsWith('Signature=34b48302e7b5fa45bde8084f4b7868a86f0a534bc59db6670ed5711ef69dc6f7', $list['authorization'], 'GET Bucket (List Objects)');
    }

    // ---------------------------------------------------------------- Disco local

    public function testLocalDiskStoresReadsAndDeletes(): void
    {
        $disk = new LocalDisk($this->root);

        $disk->put('originals/2026/10/a.jpg', $this->tempFile('contenido'), 'image/jpeg');

        $this->assertTrue($disk->exists('originals/2026/10/a.jpg'));
        $this->assertSame('contenido', $disk->get('originals/2026/10/a.jpg'));
        $this->assertSame('contenido', $disk->withLocalFile('originals/2026/10/a.jpg', static fn (string $path) => file_get_contents($path)));
        $this->assertSame([], glob($this->root . '/originals/2026/10/*.part') ?: [], 'No quedan archivos a medio escribir.');

        $disk->delete('originals/2026/10/a.jpg');
        $disk->delete('originals/2026/10/a.jpg');   // ya no existe: no es un error

        $this->assertFalse($disk->exists('originals/2026/10/a.jpg'));
        $this->assertNull($disk->get('originals/2026/10/a.jpg'));
        $this->assertNull($disk->withLocalFile('originals/2026/10/a.jpg', static fn () => 'no debe ejecutarse'));
    }

    public function testDisksRejectKeysThatEscapeTheirFolder(): void
    {
        $disk = new LocalDisk($this->root);

        foreach (['../secreto.txt', 'a/../../b', '/etc/passwd', 'a//b', '', 'a\\..\\b', "a\0b", './x'] as $key) {
            try {
                $disk->get($key);
                $this->fail('Clave aceptada: ' . json_encode($key));
            } catch (StorageException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->useS3();
        $this->expectException(StorageException::class);
        $this->s3()->get('../otro-bucket/x');
    }

    // ---------------------------------------------------------------- Disco S3

    public function testS3DiskStoresReadsChecksAndDeletes(): void
    {
        $fake = $this->useS3();
        $disk = $this->s3();

        $disk->put('originals/2026/10/a.jpg', $this->tempFile('bytes de una foto'), 'image/jpeg');

        $this->assertSame(['/originals/2026/10/a.jpg'], $fake->keys());
        $this->assertSame('https://yobusco-test.s3.us-east-1.amazonaws.com/originals/2026/10/a.jpg', $fake->calls[0]['url'], 'Amazon S3: host virtual del bucket.');
        $this->assertSame('image/jpeg', $fake->objects['/originals/2026/10/a.jpg']['type']);
        $this->assertTrue($disk->exists('originals/2026/10/a.jpg'));
        $this->assertSame('bytes de una foto', $disk->get('originals/2026/10/a.jpg'));
        $this->assertSame('bytes de una foto', $disk->withLocalFile('originals/2026/10/a.jpg', static fn (string $path) => file_get_contents($path)));

        $disk->delete('originals/2026/10/a.jpg');
        $disk->delete('originals/2026/10/a.jpg');   // idempotente

        $this->assertSame([], $fake->keys());
        $this->assertFalse($disk->exists('originals/2026/10/a.jpg'));
        $this->assertNull($disk->get('originals/2026/10/a.jpg'), 'Un archivo que no existe es null, no un error.');
        $this->assertNull($disk->withLocalFile('originals/2026/10/a.jpg', static fn () => 'no debe ejecutarse'));
    }

    public function testS3WithLocalFileCleansUpItsTemporaryCopy(): void
    {
        $this->useS3();
        $disk = $this->s3();
        $disk->put('x/a.txt', $this->tempFile('hola'));

        $seen = null;
        $disk->withLocalFile('x/a.txt', static function (string $path) use (&$seen): void {
            $seen = $path;
            self::assertFileExists($path);
        });

        $this->assertNotNull($seen);
        $this->assertFileDoesNotExist($seen);
    }

    public function testS3UrlStylesPrefixAndCustomEndpoints(): void
    {
        $config = config(Storage::class);

        $fake = $this->useS3();
        $config->s3PathStyle = true;
        $this->s3()->put('a.txt', $this->tempFile('1'));
        $this->assertSame('https://s3.us-east-1.amazonaws.com/yobusco-test/a.txt', $fake->calls[0]['url'], 'Estilo de ruta.');

        $fake                = $this->useS3();
        $config->s3PathStyle = false;
        $config->s3Endpoint  = 'http://127.0.0.1:9000';   // MinIO local: con puerto (el host firmado lo incluye)
        $config->s3Prefix    = '/produccion/';
        $this->s3()->put('a b+c$.txt', $this->tempFile('2'));
        $this->assertSame('http://127.0.0.1:9000/yobusco-test/produccion/a%20b%2Bc%24.txt', $fake->calls[0]['url']);
        $this->assertSame('2', $this->s3()->get('a b+c$.txt'), 'La firma cubre la ruta codificada: el servidor la acepta.');

        $fake               = $this->useS3('auto');
        $config->s3Prefix   = '';
        $config->s3Endpoint = 'https://cuenta.r2.cloudflarestorage.com';
        $config->s3Region   = 'auto';   // Cloudflare R2
        $this->s3()->put('a.txt', $this->tempFile('3'));
        $this->assertSame('https://cuenta.r2.cloudflarestorage.com/yobusco-test/a.txt', $fake->calls[0]['url']);
        $this->assertSame(['/yobusco-test/a.txt'], $fake->keys());
    }

    public function testServerSideEncryptionIsRequestedOnlyWhenConfigured(): void
    {
        $fake = $this->useS3();
        $this->s3()->put('a.txt', $this->tempFile('1'));
        $this->assertArrayNotHasKey('x-amz-server-side-encryption', $fake->objects['/a.txt']['headers']);

        config(Storage::class)->s3ServerSideEncryption = 'AES256';
        $this->s3()->put('b.txt', $this->tempFile('2'));
        $this->assertSame('AES256', $fake->objects['/b.txt']['headers']['x-amz-server-side-encryption']);
    }

    public function testS3FailuresAreExceptionsNotMissingFiles(): void
    {
        $fake = $this->useS3();
        $disk = $this->s3();
        $disk->put('a.txt', $this->tempFile('1'));

        $fake->failWith = 403;
        try {
            $disk->get('a.txt');
            $this->fail('Debía fallar.');
        } catch (StorageException $e) {
            $this->assertStringContainsString('AccessDenied', $e->getMessage());
            $this->assertStringContainsString('HTTP 403', $e->getMessage());
        }

        foreach (['put' => fn () => $disk->put('b.txt', $this->tempFile('2')), 'exists' => fn () => $disk->exists('a.txt'), 'delete' => fn () => $disk->delete('a.txt')] as $operation => $call) {
            $fake->failWith = 503;
            try {
                $call();
                $this->fail("{$operation} debía fallar con el almacenamiento caído.");
            } catch (StorageException) {
                $this->addToAssertionCount(1);
            }
        }

        $fake->failWith    = null;
        $fake->unreachable = true;
        $this->expectException(StorageException::class);
        $this->expectExceptionMessage('No se pudo conectar');
        $disk->get('a.txt');
    }

    public function testASignatureTheServerRejectsIsReportedClearly(): void
    {
        $fake = $this->useS3();
        config(Storage::class)->s3SecretKey = 'otra-clave';   // el «servidor» conoce la clave real

        try {
            $this->s3()->put('a.txt', $this->tempFile('1'));
            $this->fail('Debía fallar.');
        } catch (StorageException $e) {
            $this->assertStringContainsString('SignatureDoesNotMatch', $e->getMessage());
            $this->assertSame([], $fake->keys());
        }
    }

    public function testMisconfiguredDisksExplainWhatIsMissing(): void
    {
        $manager = new StorageManager();

        config(Storage::class)->s3Bucket = '';
        try {
            $manager->disk('s3');
            $this->fail('Debía fallar.');
        } catch (StorageException $e) {
            $this->assertStringContainsString('storage.s3Bucket', $e->getMessage());
        }

        config(Storage::class)->s3Bucket   = 'b';
        config(Storage::class)->s3Endpoint = 'ftp://servidor';
        try {
            $manager->disk('s3');
            $this->fail('Debía fallar.');
        } catch (StorageException $e) {
            $this->assertStringContainsString('storage.s3Endpoint', $e->getMessage());
        }

        $this->expectException(StorageException::class);
        $manager->disk('dropbox');
    }

    public function testTheDefaultDiskFollowsPlatformStorageDisk(): void
    {
        $this->useS3();
        $this->assertSame('s3', (new StorageManager())->default()->name());

        config(Platform::class)->storageDisk = 'local';
        $this->assertSame('local', (new StorageManager())->default()->name());
    }

    // ---------------------------------------------------------------- Subidas y borrados por el disco configurado

    public function testImagesAreStoredAndProcessedOnTheConfiguredDisk(): void
    {
        $fake  = $this->useS3();
        $asset = $this->makeImageAsset($this->makeUser());

        $this->assertSame('s3', $asset->raw('disk'));
        $this->assertCount(4, $fake->keys(), 'El original y las tres variantes (large, medium, thumb) están en S3.');
        $this->assertNotNull($asset->raw('original_path'));
        $this->assertNotNull($asset->raw('thumb_path'));
        $this->assertNotSame('pending', $asset->raw('moderation_status'), 'La moderación pudo leer la imagen (copia temporal desde S3).');
        $this->assertFalse((new LocalDisk())->exists((string) $asset->raw('original_path')), 'No quedó nada en el disco local.');

        $images = service('images');
        $this->assertSame('image/webp', (new \finfo(FILEINFO_MIME_TYPE))->buffer((string) $images->read($asset, 'medium')) ?: '', 'read() entrega la variante guardada en S3.');
        $this->assertNull($images->read($asset, 'huge'), 'Una variante desconocida no existe.');
    }

    public function testDeletingAnAssetRemovesEveryObjectAndSurvivesAnOutage(): void
    {
        $fake  = $this->useS3();
        $owner = $this->makeUser();
        $asset = $this->makeImageAsset($owner);

        service('images')->deleteAsset($asset);

        $this->assertSame([], $fake->keys());
        $row = db_connect()->table('media_assets')->where('id', $asset->id)->get()->getRowArray();
        $this->assertNotNull($row['deleted_at']);
        $this->assertNull($row['original_path']);

        // Con S3 caído, borrar una foto no debe romper la petición del usuario: el medio queda borrado y se deja constancia.
        $second         = $this->makeImageAsset($owner);
        $fake->failWith = 503;
        service('images')->deleteAsset($second);

        $this->assertNotNull(db_connect()->table('media_assets')->where('id', $second->id)->get()->getRowArray()['deleted_at']);
        $this->assertNotSame([], $fake->keys(), 'Los objetos quedaron huérfanos en S3 (se avisó en el registro).');
    }

    public function testAnUploadWhileTheStorageIsDownFailsCleanlyWithoutAPhantomRecord(): void
    {
        $fake           = $this->useS3();
        $fake->failWith = 503;
        $owner          = $this->makeUser();
        $path           = DemoArt::make('Foto', 77, 'test', 800, 600);
        $this->tempFiles[] = $path;
        $before = db_connect()->table('media_assets')->countAllResults();

        $result = service('images')->upload(LocalUpload::fromPath($path, 'foto.jpg', 'image/jpeg'), $owner->id, 'listing');

        $this->assertFalse($result['ok']);
        $this->assertStringContainsString('No pudimos guardar la imagen', $result['error']);
        $this->assertSame($before, db_connect()->table('media_assets')->countAllResults());
    }

    public function testAttachmentsAreStoredOnTheConfiguredDisk(): void
    {
        $fake   = $this->useS3();
        $owner  = $this->makeUser();
        $result = service('images')->uploadFile(LocalUpload::fromPath($this->tempFile($this->pdf()), 'cotizacion.pdf'), $owner->id, 'chat');

        $this->assertTrue($result['ok'], (string) ($result['error'] ?? ''));
        $asset                 = $result['asset'];
        $this->createdAssets[] = $asset;
        $this->assertSame('s3', $asset->raw('disk'));
        $this->assertSame($this->pdf(), $fake->objects['/' . $asset->raw('original_path')]['body']);
        $this->assertSame('application/pdf', $fake->objects['/' . $asset->raw('original_path')]['type']);

        $failing         = $this->useS3();
        $failing->failWith = 503;
        $second = service('images')->uploadFile(LocalUpload::fromPath($this->tempFile($this->pdf()), 'otra.pdf'), $owner->id, 'chat');
        $this->assertFalse($second['ok']);
        $this->assertStringContainsString('No pudimos guardar el archivo', $second['error']);
    }

    // ---------------------------------------------------------------- Migración y diagnóstico

    public function testMigrationMovesLocalFilesToS3AndCanBeRepeated(): void
    {
        $owner = $this->makeUser();
        $image = $this->makeImageAsset($owner);   // disco local
        $pdf   = service('images')->uploadFile(LocalUpload::fromPath($this->tempFile($this->pdf()), 'doc.pdf'), $owner->id, 'chat')['asset'];
        $this->createdAssets[] = $pdf;
        $this->assertSame('local', $image->raw('disk'));

        $images = service('images');
        $medium = $images->read($image, 'medium');
        $this->assertNotNull($medium);
        $local = new LocalDisk();

        $fake = $this->useS3();

        // Simulación: no copia ni cambia nada.
        $dry = $this->spark('app:storage-migrate --to s3 --dry-run');
        $this->assertStringContainsString('Se moverían: 2 medios · 5 archivos', $dry);
        $this->assertSame([], $fake->keys());
        $this->assertSame('local', db_connect()->table('media_assets')->where('id', $image->id)->get()->getRowArray()['disk']);

        // Copia sin borrar el origen.
        $out = $this->spark('app:storage-migrate --to s3');
        $this->assertStringContainsString('Movidos: 2 medios · 5 archivos', $out);
        $this->assertCount(5, $fake->keys());
        $this->assertSame('s3', db_connect()->table('media_assets')->where('id', $image->id)->get()->getRowArray()['disk']);
        $this->assertTrue($local->exists((string) $image->raw('original_path')), 'Sin --delete-source el origen se conserva.');

        $moved = model(MediaAssetModel::class)->find($image->id);
        $this->assertSame($medium, $images->read($moved, 'medium'), 'Ahora se lee de S3 y es idéntico.');

        // Repetir no mueve nada.
        $this->assertStringContainsString('Movidos: 0 medios', $this->spark('app:storage-migrate --to s3'));
    }

    public function testMigrationCanDeleteTheSourceAndKeepsWhatFails(): void
    {
        $owner = $this->makeUser();
        $image = $this->makeImageAsset($owner);
        $local = new LocalDisk();
        $keys  = array_filter([$image->raw('original_path'), $image->raw('large_path'), $image->raw('medium_path'), $image->raw('thumb_path')]);

        // S3 caído: nada cambia y el origen sigue intacto.
        $fake           = $this->useS3();
        $fake->failWith = 503;
        $out            = $this->spark('app:storage-migrate --to s3 --delete-source');
        $this->assertStringContainsString('1 con error', $out);
        $this->assertSame('local', db_connect()->table('media_assets')->where('id', $image->id)->get()->getRowArray()['disk']);
        foreach ($keys as $key) {
            $this->assertTrue($local->exists((string) $key));
        }

        // S3 disponible: se mueve y se borra del origen.
        $fake->failWith = null;
        $this->assertStringContainsString('Movidos: 1 medios', $this->spark('app:storage-migrate --to s3 --delete-source'));
        foreach ($keys as $key) {
            $this->assertFalse($local->exists((string) $key), 'Borrado del origen: ' . $key);
        }
        $this->assertCount(count($keys), $fake->keys());
        $this->assertNotNull(service('images')->read(model(MediaAssetModel::class)->find($image->id), 'thumb'));
    }

    public function testMigrationNeedsAValidDestination(): void
    {
        $this->assertStringContainsString('Indica el disco de destino', $this->spark('app:storage-migrate'));

        config(Storage::class)->s3Bucket = '';
        $this->assertStringContainsString('storage.s3Bucket', $this->spark('app:storage-migrate --to s3'));
    }

    public function testStorageCheckProvesWriteReadAndDelete(): void
    {
        $this->assertStringContainsString('Borrado correcto', $this->spark('app:storage-check --disk local'));

        $fake = $this->useS3();
        $out  = $this->spark('app:storage-check');
        $this->assertStringContainsString('Disco: s3', $out);
        $this->assertStringContainsString('Escritura correcta', $out);
        $this->assertStringContainsString('Lectura correcta', $out);
        $this->assertStringContainsString('Borrado correcto', $out);
        $this->assertSame([], $fake->keys(), 'No deja el archivo de prueba.');

        $fake->failWith = 403;
        $this->assertStringContainsString('AccessDenied', $this->spark('app:storage-check'));
    }
}

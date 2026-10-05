<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Entities\User;
use App\Libraries\LocalUpload;
use CodeIgniter\Config\Services;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\Test\FeatureTestTrait;
use Config\Platform;
use Config\Storage;
use Tests\Support\AppTestCase;
use Tests\Support\FakeS3Client;

/**
 * Entrega de archivos guardados en un disco remoto (S3): mismas reglas de acceso y cabeceras que en el disco local,
 * y un 503 reintentable (no un 404) cuando el almacenamiento no responde.
 */
final class StorageHttpTest extends AppTestCase
{
    use FeatureTestTrait;

    /** @var array<string, mixed> */
    private array $storageOriginal = [];
    /** @var array<string, mixed> */
    private array $platformOriginal = [];
    /** @var list<string> */
    private array $tempFiles = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->storageOriginal  = get_object_vars(config(Storage::class));
        $this->platformOriginal = get_object_vars(config(Platform::class));

        $config              = config(Storage::class);
        $config->s3Endpoint  = '';
        $config->s3Region    = 'us-east-1';
        $config->s3Bucket    = 'yobusco-test';
        $config->s3AccessKey = 'AKIATESTKEY';
        $config->s3SecretKey = 'secreto-de-prueba';
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        foreach ($this->storageOriginal as $name => $value) {
            config(Storage::class)->{$name} = $value;
        }
        foreach ($this->platformOriginal as $name => $value) {
            config(Platform::class)->{$name} = $value;
        }
        foreach ($this->tempFiles as $file) {
            @unlink($file);
        }
        Services::reset();
    }

    private function useS3(): FakeS3Client
    {
        $fake = new FakeS3Client();
        Services::injectMock('curlrequest', $fake);
        config(Platform::class)->storageDisk = 's3';

        return $fake;
    }

    private function loginAs(?User $user): void
    {
        $this->withSession($user === null ? [] : ['user_id' => $user->id, 'auth_at' => time() + 1]);
        Services::resetSingle('auth');
    }

    /** @return \CodeIgniter\Test\TestResponse|null null si la ruta respondió 404 por excepción */
    private function fetch(string $path): ?\CodeIgniter\Test\TestResponse
    {
        try {
            return $this->get($path);
        } catch (PageNotFoundException) {
            return null;
        }
    }

    public function testPublicImageVariantsAreServedFromS3WithLongCaching(): void
    {
        $fake  = $this->useS3();
        $asset = $this->makeImageAsset($this->makeUser());
        $this->loginAs(null);

        $response = $this->fetch('/media/' . $asset->uuid . '/medium');

        $this->assertNotNull($response);
        $this->assertSame(200, $response->response()->getStatusCode());
        $this->assertSame($fake->objects['/' . $asset->raw('medium_path')]['body'], (string) $response->response()->getBody(), 'El cuerpo viene del objeto de S3.');
        $this->assertSame('image/webp', $response->response()->getHeaderLine('Content-Type'));
        $this->assertStringContainsString('immutable', $response->response()->getHeaderLine('Cache-Control'));
        $this->assertSame('nosniff', $response->response()->getHeaderLine('X-Content-Type-Options'));
    }

    public function testAccessRulesDoNotDependOnTheDisk(): void
    {
        $this->useS3();
        $owner = $this->makeUser();
        $asset = $this->makeImageAsset($owner);
        model(\App\Models\MediaAssetModel::class)->update($asset->id, ['moderation_status' => 'manual_review']);
        $url = '/media/' . $asset->uuid . '/medium';

        $this->loginAs(null);
        $this->assertNull($this->fetch($url), 'Anónimo: una imagen en revisión no se sirve.');
        $this->loginAs($this->makeUser());
        $this->assertNull($this->fetch($url), 'Otro usuario.');
        $this->loginAs($owner);
        $this->assertSame(200, $this->fetch($url)?->response()->getStatusCode(), 'Su dueño sí.');
    }

    public function testAttachmentsDownloadFromS3OnlyForTheirParticipants(): void
    {
        $this->useS3();
        $owner = $this->makeUser();
        $path  = tempnam(sys_get_temp_dir(), 'yb-st');
        file_put_contents($path, "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<</Root 1 0 R>>\n%%EOF\n");
        $this->tempFiles[] = $path;

        $upload = service('images')->uploadFile(LocalUpload::fromPath($path, 'cotizacion.pdf'), $owner->id, 'chat');
        $this->assertTrue($upload['ok']);
        $asset                 = $upload['asset'];
        $this->createdAssets[] = $asset;
        $url                   = '/media/' . $asset->uuid . '/download';

        $this->loginAs($owner);
        $response = $this->fetch($url);
        $this->assertNotNull($response);
        $this->assertSame(200, $response->response()->getStatusCode());
        $this->assertStringContainsString('attachment; filename="cotizacion.pdf"', $response->response()->getHeaderLine('Content-Disposition'));
        $this->assertStringStartsWith('%PDF-1.4', (string) $response->response()->getBody());
        $this->assertStringContainsString('no-store', $response->response()->getHeaderLine('Cache-Control'));

        $this->loginAs($this->makeUser());
        $this->assertNull($this->fetch($url), 'Un tercero no descarga el adjunto.');
    }

    public function testAnUnavailableStorageIsA503ThatCanBeRetriedNotA404(): void
    {
        $fake  = $this->useS3();
        $asset = $this->makeImageAsset($this->makeUser());
        $this->loginAs(null);

        $fake->failWith = 503;
        $response       = $this->fetch('/media/' . $asset->uuid . '/medium');

        $this->assertNotNull($response);
        $this->assertSame(503, $response->response()->getStatusCode());
        $this->assertSame('5', $response->response()->getHeaderLine('Retry-After'));
        $this->assertStringContainsString('no-store', $response->response()->getHeaderLine('Cache-Control'), 'Un error no se guarda en cachés.');

        $fake->failWith = null;
        $this->assertSame(200, $this->fetch('/media/' . $asset->uuid . '/medium')?->response()->getStatusCode(), 'Al volver el almacenamiento todo funciona.');
    }

    public function testAMissingObjectIsTreatedAsNotYetProcessed(): void
    {
        $fake  = $this->useS3();
        $asset = $this->makeImageAsset($this->makeUser());
        $this->loginAs(null);
        unset($fake->objects['/' . $asset->raw('thumb_path')]);

        $response = $this->fetch('/media/' . $asset->uuid . '/thumb');

        $this->assertSame(404, $response?->response()->getStatusCode());
        $this->assertSame('2', $response?->response()->getHeaderLine('Retry-After'));
    }
}

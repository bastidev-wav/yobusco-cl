<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Enums\ModerationVerdict;
use App\Libraries\AwsSigV4;
use App\Services\Moderation\Image\GoogleVisionModerationProvider;
use App\Services\Moderation\Image\RekognitionModerationProvider;
use CodeIgniter\Config\Factories;
use CodeIgniter\Config\Services;
use Config\Moderation;
use Tests\Support\AppTestCase;
use Tests\Support\FakeHttpClient;

/**
 * Moderación de imágenes con proveedores externos (Google Vision y AWS Rekognition): firma SigV4 verificada con los
 * ejemplos oficiales de AWS, traducción de resultados a veredictos, privacidad (qué imágenes pueden salir del
 * servidor) y comportamiento ante fallos.
 */
final class ImageProvidersTest extends AppTestCase
{
    private string $image;

    protected function setUp(): void
    {
        parent::setUp();

        $this->image = tempnam(sys_get_temp_dir(), 'img');
        file_put_contents($this->image, 'contenido-de-imagen');
    }

    protected function tearDown(): void
    {
        @unlink($this->image);
        Services::reset();
        Factories::reset('config');

        parent::tearDown();
    }

    private function config(array $values = []): Moderation
    {
        $config = new Moderation();
        foreach ($values + ['googleVisionApiKey' => 'clave-vision', 'awsAccessKeyId' => 'AKIATEST', 'awsSecretAccessKey' => 'secreto', 'awsRegion' => 'us-east-1'] as $key => $value) {
            $config->{$key} = $value;
        }

        return $config;
    }

    private function http(): FakeHttpClient
    {
        $fake = new FakeHttpClient();
        Services::injectMock('curlrequest', $fake);

        return $fake;
    }

    private function publicMeta(): array
    {
        return ['context' => 'listing'];
    }

    // ---------------------------------------------------------------- Firma AWS SigV4

    public function testSigV4MatchesTheOfficialAwsDocumentationExample(): void
    {
        // Ejemplo de "Create a signed AWS API request" (IAM ListUsers), con las credenciales de ejemplo de AWS.
        $signer  = new AwsSigV4('AKIDEXAMPLE', 'wJalrXUtnFEMI/K7MDENG+bPxRfiCYEXAMPLEKEY', 'us-east-1', 'iam');
        $headers = $signer->sign('GET', 'iam.amazonaws.com', '/', ['Action' => 'ListUsers', 'Version' => '2010-05-08'], ['content-type' => 'application/x-www-form-urlencoded; charset=utf-8'], '', 1440938160);

        $this->assertSame(
            'AWS4-HMAC-SHA256 Credential=AKIDEXAMPLE/20150830/us-east-1/iam/aws4_request, SignedHeaders=content-type;host;x-amz-date, Signature=5d672d79c15b13162d9279b0855cfba6789a8edb4c82c400e06b5924a6f2b5d7',
            $headers['authorization'],
        );
        $this->assertSame('20150830T123600Z', $headers['x-amz-date']);
    }

    public function testSigV4MatchesTheAwsTestSuiteGetVanillaCase(): void
    {
        $signer  = new AwsSigV4('AKIDEXAMPLE', 'wJalrXUtnFEMI/K7MDENG+bPxRfiCYEXAMPLEKEY', 'us-east-1', 'service');
        $headers = $signer->sign('GET', 'example.amazonaws.com', '/', [], [], '', 1440938160);

        $this->assertStringEndsWith('Signature=5fa00fa31553b73ebf1942676e86291e8372ff2a2260956d9b8aae1d763fbf31', $headers['authorization']);
    }

    public function testSigV4SignsTheSessionTokenAndTheBody(): void
    {
        $signer = new AwsSigV4('AKIA', 'secreto', 'sa-east-1', 'rekognition', 'TOKEN-TEMPORAL');

        $a = $signer->sign('POST', 'rekognition.sa-east-1.amazonaws.com', '/', [], ['content-type' => 'application/x-amz-json-1.1'], '{"a":1}', 1700000000);
        $b = $signer->sign('POST', 'rekognition.sa-east-1.amazonaws.com', '/', [], ['content-type' => 'application/x-amz-json-1.1'], '{"a":2}', 1700000000);

        $this->assertSame('TOKEN-TEMPORAL', $a['x-amz-security-token']);
        $this->assertStringContainsString('x-amz-security-token', $a['authorization']);
        $this->assertNotSame($a['authorization'], $b['authorization'], 'El cuerpo forma parte de la firma.');
    }

    // ---------------------------------------------------------------- Google Vision

    /** @param array<string, string> $annotation */
    private function vision(array $annotation, int $status = 200): ModerationVerdict
    {
        $this->http()->queue($status, ['responses' => [['safeSearchAnnotation' => $annotation]]]);

        return (new GoogleVisionModerationProvider($this->config()))->analyze($this->image, $this->publicMeta())->verdict;
    }

    public function testGoogleVisionRequestSendsTheImageAndTheKeyInAHeader(): void
    {
        $http = $this->http()->queue(200, ['responses' => [['safeSearchAnnotation' => ['adult' => 'VERY_UNLIKELY']]]]);

        (new GoogleVisionModerationProvider($this->config()))->analyze($this->image, $this->publicMeta());

        $call = $http->calls[0];
        $this->assertSame('https://vision.googleapis.com/v1/images:annotate', $call['url']);
        $this->assertSame('clave-vision', $call['options']['headers']['X-Goog-Api-Key'], 'La clave no viaja en la URL (no queda en logs).');
        $body = json_decode($call['options']['body'], true);
        $this->assertSame(base64_encode('contenido-de-imagen'), $body['requests'][0]['image']['content']);
        $this->assertSame('SAFE_SEARCH_DETECTION', $body['requests'][0]['features'][0]['type']);
    }

    public function testGoogleVisionMapsLikelihoodsToVerdicts(): void
    {
        $this->assertSame(ModerationVerdict::SAFE, $this->vision(['adult' => 'VERY_UNLIKELY', 'violence' => 'UNLIKELY', 'racy' => 'POSSIBLE', 'spoof' => 'VERY_LIKELY']), 'Spoof se ignora y racy POSSIBLE no alcanza');
        $this->assertSame(ModerationVerdict::SUSPICIOUS, $this->vision(['adult' => 'POSSIBLE']));
        $this->assertSame(ModerationVerdict::SUSPICIOUS, $this->vision(['racy' => 'LIKELY']));
        $this->assertSame(ModerationVerdict::MANUAL_REVIEW, $this->vision(['adult' => 'LIKELY']));
        $this->assertSame(ModerationVerdict::MANUAL_REVIEW, $this->vision(['racy' => 'VERY_LIKELY']));
        $this->assertSame(ModerationVerdict::BLOCKED, $this->vision(['adult' => 'VERY_LIKELY']));
        $this->assertSame(ModerationVerdict::BLOCKED, $this->vision(['adult' => 'UNLIKELY', 'violence' => 'VERY_LIKELY']), 'Gana la categoría más grave');
    }

    public function testGoogleVisionFlagsExplainTheDecision(): void
    {
        $this->http()->queue(200, ['responses' => [['safeSearchAnnotation' => ['adult' => 'LIKELY', 'violence' => 'POSSIBLE']]]]);

        $result = (new GoogleVisionModerationProvider($this->config()))->analyze($this->image, $this->publicMeta());

        $this->assertSame(['vision_adult', 'vision_violence'], array_column($result->flags, 'code'));
        $this->assertSame('LIKELY', $result->flags[0]['detail']);
        $this->assertSame(75.0, $result->score);
        $this->assertSame('google_vision', $result->provider);
    }

    public function testGoogleVisionFailuresAreExceptionsSoTheServiceFallsBackToManualReview(): void
    {
        $provider = new GoogleVisionModerationProvider($this->config());

        $this->http()->queue(403, ['error' => ['message' => 'API key not valid']]);
        $this->expectExceptionMessageMatches('/403/');
        $provider->analyze($this->image, $this->publicMeta());
    }

    public function testGoogleVisionPerImageErrorsAndMissingAnnotationsAreFailures(): void
    {
        $provider = new GoogleVisionModerationProvider($this->config());

        $this->http()->queue(200, ['responses' => [['error' => ['code' => 3, 'message' => 'Bad image data']]]]);
        try {
            $provider->analyze($this->image, $this->publicMeta());
            $this->fail('Debió fallar');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Bad image data', $e->getMessage());
        }

        $this->http()->queue(200, ['responses' => [[]]]);
        $this->expectException(\RuntimeException::class);
        $provider->analyze($this->image, $this->publicMeta());
    }

    public function testGoogleVisionNeedsItsKey(): void
    {
        $this->expectExceptionMessageMatches('/googleVisionApiKey/');
        (new GoogleVisionModerationProvider($this->config(['googleVisionApiKey' => ''])))->analyze($this->image, $this->publicMeta());
    }

    // ---------------------------------------------------------------- AWS Rekognition

    /** @param list<array<string, mixed>> $labels */
    private function rekognition(array $labels): \App\Services\Moderation\Image\ImageModerationResult
    {
        $this->http()->queue(200, ['ModerationLabels' => $labels]);

        return (new RekognitionModerationProvider($this->config()))->analyze($this->image, $this->publicMeta());
    }

    public function testRekognitionRequestIsSignedAndTargetsDetectModerationLabels(): void
    {
        $http = $this->http()->queue(200, ['ModerationLabels' => []]);

        (new RekognitionModerationProvider($this->config(['awsRegion' => 'sa-east-1'])))->analyze($this->image, $this->publicMeta());

        $call    = $http->calls[0];
        $headers = $call['options']['headers'];
        $this->assertSame('https://rekognition.sa-east-1.amazonaws.com/', $call['url']);
        $this->assertSame('RekognitionService.DetectModerationLabels', $headers['x-amz-target']);
        $this->assertSame('application/x-amz-json-1.1', $headers['content-type']);
        $this->assertMatchesRegularExpression('#^AWS4-HMAC-SHA256 Credential=AKIATEST/\d{8}/sa-east-1/rekognition/aws4_request, SignedHeaders=content-type;host;x-amz-date;x-amz-target, Signature=[0-9a-f]{64}$#', $headers['authorization']);
        $this->assertStringNotContainsString('secreto', json_encode($headers), 'El secreto nunca viaja.');
        $this->assertSame(base64_encode('contenido-de-imagen'), json_decode($call['options']['body'], true)['Image']['Bytes']);
    }

    public function testRekognitionMapsLabelsToVerdicts(): void
    {
        $this->assertSame(ModerationVerdict::SAFE, $this->rekognition([])->verdict);
        $this->assertSame(ModerationVerdict::SAFE, $this->rekognition([['Name' => 'Swimwear or Underwear', 'ParentName' => '', 'Confidence' => 99.0]])->verdict, 'Ropa de baño es un producto legítimo');
        $this->assertSame(ModerationVerdict::SAFE, $this->rekognition([['Name' => 'Alcohol', 'ParentName' => '', 'Confidence' => 99.0]])->verdict);
        $this->assertSame(ModerationVerdict::MANUAL_REVIEW, $this->rekognition([['Name' => 'Explicit Nudity', 'ParentName' => '', 'Confidence' => 75.0]])->verdict);
        $this->assertSame(ModerationVerdict::BLOCKED, $this->rekognition([['Name' => 'Explicit Nudity', 'ParentName' => '', 'Confidence' => 97.5]])->verdict);
        $this->assertSame(ModerationVerdict::BLOCKED, $this->rekognition([['Name' => 'Violence', 'ParentName' => '', 'Confidence' => 92.0]])->verdict);
        $this->assertSame(ModerationVerdict::MANUAL_REVIEW, $this->rekognition([['Name' => 'Hate Symbols', 'ParentName' => '', 'Confidence' => 80.0]])->verdict);
        $this->assertSame(ModerationVerdict::SAFE, $this->rekognition([['Name' => 'Hate Symbols', 'ParentName' => '', 'Confidence' => 55.0]])->verdict, 'Bajo el umbral');
        $this->assertSame(ModerationVerdict::SUSPICIOUS, $this->rekognition([['Name' => 'Non-Explicit Nudity of Intimate parts and Kissing', 'ParentName' => '', 'Confidence' => 65.0]])->verdict);
    }

    public function testRekognitionIgnoresChildLabelsSoFlagsAreNotRepeated(): void
    {
        $result = $this->rekognition([
            ['Name' => 'Explicit Nudity', 'ParentName' => '', 'Confidence' => 98.0, 'TaxonomyLevel' => 1],
            ['Name' => 'Exposed Female Genitalia', 'ParentName' => 'Explicit Nudity', 'Confidence' => 98.0, 'TaxonomyLevel' => 2],
            ['Name' => 'Exposed Male Genitalia', 'ParentName' => 'Explicit Nudity', 'Confidence' => 91.0, 'TaxonomyLevel' => 2],
        ]);

        $this->assertCount(1, $result->flags);
        $this->assertSame('rekognition_explicit_nudity', $result->flags[0]['code']);
        $this->assertSame(95.0, $result->score);
    }

    public function testRekognitionFailuresAreExceptions(): void
    {
        $provider = new RekognitionModerationProvider($this->config());

        $this->http()->queue(400, ['__type' => 'InvalidImageFormatException', 'message' => 'Invalid image']);
        try {
            $provider->analyze($this->image, $this->publicMeta());
            $this->fail('Debió fallar');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('Invalid image', $e->getMessage());
        }

        $this->expectExceptionMessageMatches('/awsAccessKeyId/');
        (new RekognitionModerationProvider($this->config(['awsAccessKeyId' => ''])))->analyze($this->image, $this->publicMeta());
    }

    // ---------------------------------------------------------------- Privacidad

    public function testPrivateImagesNeverLeaveTheServer(): void
    {
        $http = $this->http();

        foreach (['chat', 'quote', 'verification', 'other', ''] as $context) {
            $vision = (new GoogleVisionModerationProvider($this->config()))->analyze($this->image, ['context' => $context]);
            $aws    = (new RekognitionModerationProvider($this->config()))->analyze($this->image, ['context' => $context]);

            foreach ([$vision, $aws] as $result) {
                $this->assertSame(ModerationVerdict::SAFE, $result->verdict);
                $this->assertSame('external_skipped', $result->flags[0]['code'], "Contexto «{$context}»: se informa que no se analizó externamente.");
            }
        }

        $this->assertSame([], $http->calls, 'Ni una sola llamada a terceros para imágenes privadas.');
    }

    public function testEveryPublicContextIsAnalyzedExternally(): void
    {
        $http = $this->http();
        foreach (['listing', 'avatar', 'logo', 'portfolio'] as $context) {
            $http->queue(200, ['responses' => [['safeSearchAnnotation' => ['adult' => 'VERY_UNLIKELY']]]]);
            (new GoogleVisionModerationProvider($this->config()))->analyze($this->image, ['context' => $context]);
        }

        $this->assertCount(4, $http->calls);
    }

    // ---------------------------------------------------------------- Integración con el servicio

    private function moderated(string $context, array $configOverrides = []): \App\Entities\MediaAsset
    {
        // Primero se sube la imagen (la subida ya la modera con los proveedores locales) y recién después se activan los externos.
        $owner = $this->makeUser();
        $asset = $this->makeImageAsset($owner, $context);

        $config = config(Moderation::class);
        foreach ($configOverrides + ['imageProviders' => 'hash,local,google_vision', 'googleVisionApiKey' => 'clave-vision'] as $key => $value) {
            $config->{$key} = $value;
        }

        service('imageModeration')->moderate($asset);

        return model(\App\Models\MediaAssetModel::class)->find($asset->id);
    }

    public function testAnExternalBlockHidesThePublicImageAndQueuesItForReview(): void
    {
        $this->http()->queue(200, ['responses' => [['safeSearchAnnotation' => ['adult' => 'VERY_LIKELY']]]]);

        $asset = $this->moderated('listing');

        $this->assertSame('blocked', $asset->moderation_status);
        $this->assertContains('vision_adult', array_column($asset->moderation_flags, 'code'));
        $this->assertSame(1, db_connect()->table('moderation_queue')->where(['item_type' => 'media', 'item_id' => $asset->id])->countAllResults());
    }

    public function testAProviderOutageSendsTheImageToManualReviewNeverToApproved(): void
    {
        $this->http()->queue(503, ['error' => ['message' => 'unavailable']]);

        $asset = $this->moderated('listing');

        $this->assertSame('manual_review', $asset->moderation_status, 'Fail-safe: ante un fallo se revisa a mano.');
        $this->assertContains('provider_error', array_column($asset->moderation_flags, 'code'));
    }

    public function testAMisconfiguredProviderAlsoFailsSafe(): void
    {
        $asset = $this->moderated('listing', ['googleVisionApiKey' => '']);

        $this->assertSame('manual_review', $asset->moderation_status);
    }

    public function testChatImagesAreModeratedLocallyAndNeverSentOut(): void
    {
        $http = $this->http();

        $asset = $this->moderated('chat');

        $this->assertSame([], $http->calls);
        $this->assertContains('external_skipped', array_column($asset->moderation_flags ?? [], 'code'));
    }
}

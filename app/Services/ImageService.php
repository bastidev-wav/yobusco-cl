<?php

declare(strict_types=1);

namespace App\Services;

use App\Entities\Listing;
use App\Entities\MediaAsset;
use App\Jobs\ResizeImageJob;
use App\Libraries\ExifOrientation;
use App\Libraries\ImageHash;
use App\Libraries\Text;
use App\Models\ListingImageModel;
use App\Models\MediaAssetModel;
use CodeIgniter\HTTP\Files\UploadedFile;
use Config\Platform;
use GdImage;
use Throwable;

/**
 * Subida, validación, procesamiento y gestión de imágenes y adjuntos.
 *
 * Seguridad:
 *  - Los originales se guardan en `writable/uploads/originals` (fuera de `public/`).
 *  - Se valida el MIME REAL (finfo), la extensión, el peso, las dimensiones y que el
 *    contenido sea decodificable; luego se RE-CODIFICA (descarta EXIF/GPS y cargas ocultas).
 *  - Se sirven solo variantes procesadas, a través de MediaController (control de acceso).
 *  - Cada imagen se modera (ImageModerationService) antes de ser visible públicamente.
 */
class ImageService
{
    private const EXT_BY_MIME = [
        'image/jpeg' => ['jpg', 'jpeg'],
        'image/png'  => ['png'],
        'image/webp' => ['webp'],
        'image/gif'  => ['gif'],
    ];

    /** @var array<string, array{minWidth: int, minHeight: int}> */
    private const CONTEXT_RULES = [
        'listing'   => ['minWidth' => 300, 'minHeight' => 200],
        'portfolio' => ['minWidth' => 300, 'minHeight' => 200],
        'avatar'    => ['minWidth' => 120, 'minHeight' => 120],
        'logo'      => ['minWidth' => 100, 'minHeight' => 100],
        'chat'      => ['minWidth' => 50, 'minHeight' => 50],
        'quote'     => ['minWidth' => 50, 'minHeight' => 50],
        'verification' => ['minWidth' => 300, 'minHeight' => 300],
        'other'     => ['minWidth' => 50, 'minHeight' => 50],
    ];

    public function __construct(private readonly ?Platform $config = null)
    {
    }

    // ------------------------------------------------------------------
    // Subida de imágenes
    // ------------------------------------------------------------------

    /**
     * @return array{ok: bool, asset?: MediaAsset, error?: string}
     */
    public function upload(UploadedFile $file, int $userId, string $context = 'listing'): array
    {
        $context = isset(self::CONTEXT_RULES[$context]) ? $context : 'other';

        $error = $this->validateUpload($file, $context, $info);
        if ($error !== null) {
            return ['ok' => false, 'error' => $error];
        }

        $scanError = $this->scanForMalware($file, $userId, $context);
        if ($scanError !== null) {
            return ['ok' => false, 'error' => $scanError];
        }

        $bytes = (string) file_get_contents($file->getTempName());

        // Descomprimir imagen grande requiere memoria: se eleva el límite solo durante el proceso.
        $previousLimit = ini_get('memory_limit');
        @ini_set('memory_limit', '768M');

        try {
            $image = @imagecreatefromstring($bytes);
            if (! $image instanceof GdImage) {
                return ['ok' => false, 'error' => 'No pudimos leer la imagen. Prueba con otro archivo JPG, PNG o WebP.'];
            }

            if ($info['mime'] === 'image/jpeg') {
                $image = ExifOrientation::apply($image, ExifOrientation::read($bytes));
            }

            $width  = imagesx($image);
            $height = imagesy($image);
            $uuid   = Text::uuid();
            $sha    = hash('sha256', $bytes);
            $phash  = ImageHash::dhash($image);

            // "Original" saneado: re-codificado a resolución completa (sin EXIF/GPS).
            $hasAlpha = $info['mime'] === 'image/png' || $info['mime'] === 'image/webp' || $info['mime'] === 'image/gif';
            $ext      = $hasAlpha ? 'png' : 'jpg';
            $relative = 'originals/' . date('Y/m') . '/' . $uuid . '.' . $ext;
            $absolute = $this->root() . $relative;
            $this->ensureDir(dirname($absolute));

            if ($hasAlpha) {
                imagesavealpha($image, true);
                imagepng($image, $absolute, 6);
            } else {
                imagejpeg($image, $absolute, 92);
            }
            imagedestroy($image);
        } catch (Throwable $e) {
            log_message('error', 'Error procesando imagen: ' . $e->getMessage());

            return ['ok' => false, 'error' => 'No pudimos procesar la imagen. Intenta con otra.'];
        } finally {
            if ($previousLimit !== false) {
                @ini_set('memory_limit', (string) $previousLimit);
            }
        }

        $id = model(MediaAssetModel::class)->insert([
            'uuid' => $uuid, 'owner_user_id' => $userId, 'kind' => 'image', 'context' => $context,
            'original_name' => mb_substr($this->safeName($file->getClientName()), 0, 255),
            'mime' => $hasAlpha ? 'image/png' : 'image/jpeg', 'extension' => $ext,
            'bytes' => (int) filesize($absolute), 'width' => $width, 'height' => $height,
            'sha256' => $sha, 'phash' => $phash, 'disk' => 'local', 'original_path' => $relative,
            'moderation_status' => 'pending',
        ], true);

        // Variantes + moderación (en cola; con driver "sync" ocurre en la misma petición).
        service('queue')->dispatch(ResizeImageJob::class, ['media_id' => (int) $id], 'images');

        /** @var MediaAsset $asset */
        $asset = model(MediaAssetModel::class)->find($id);

        return ['ok' => true, 'asset' => $asset];
    }

    /**
     * Genera las variantes (large/medium/thumb) en WebP o AVIF. Lo ejecuta ResizeImageJob.
     */
    public function processVariants(MediaAsset $asset): bool
    {
        $source = $this->absolutePath($asset, 'original');
        if ($source === null || ! is_file($source)) {
            return false;
        }

        $previousLimit = ini_get('memory_limit');
        @ini_set('memory_limit', '768M');

        try {
            $image = @imagecreatefromstring((string) file_get_contents($source));
            if (! $image instanceof GdImage) {
                return false;
            }

            $config  = $this->config();
            $format  = ($config->imageAvif && function_exists('imageavif')) ? 'avif' : 'webp';
            $columns = [];
            $base    = 'processed/' . date('Y/m', strtotime((string) $asset->created_at) ?: time());

            foreach ($config->imageVariants as $variant => $maxSide) {
                $relative = $base . '/' . $asset->uuid . '_' . $variant . '.' . $format;
                $target   = $this->root() . $relative;
                $this->ensureDir(dirname($target));
                $this->writeVariant($image, $maxSide, $target, $format, $config->imageQuality);
                $columns[$variant . '_path'] = $relative;
            }

            imagedestroy($image);
        } finally {
            if ($previousLimit !== false) {
                @ini_set('memory_limit', (string) $previousLimit);
            }
        }

        model(MediaAssetModel::class)->update($asset->id, $columns + ['variant_format' => $format]);

        return true;
    }

    // ------------------------------------------------------------------
    // Adjuntos (chat, cotizaciones, verificación)
    // ------------------------------------------------------------------

    /**
     * @return array{ok: bool, asset?: MediaAsset, error?: string}
     */
    public function uploadFile(UploadedFile $file, int $userId, string $context = 'chat'): array
    {
        $config = $this->config();

        if (! $file->isValid() || $file->hasMoved()) {
            return ['ok' => false, 'error' => 'El archivo no se subió correctamente.'];
        }

        if ($file->getSize() > $config->fileMaxBytes) {
            return ['ok' => false, 'error' => 'El archivo supera los ' . (int) ($config->fileMaxBytes / 1048576) . ' MB permitidos.'];
        }

        $mime = $this->realMime($file->getTempName());
        $ext  = $config->fileMimes[$mime] ?? null;
        if ($ext === null || strtolower($file->getClientExtension()) !== $ext) {
            return ['ok' => false, 'error' => 'Tipo de archivo no permitido. Usa PDF, Word, Excel o texto.'];
        }

        $scanError = $this->scanForMalware($file, $userId, $context);
        if ($scanError !== null) {
            return ['ok' => false, 'error' => $scanError];
        }

        $uuid     = Text::uuid();
        $relative = 'files/' . date('Y/m') . '/' . $uuid . '.' . $ext;
        $absolute = $this->root() . $relative;
        $this->ensureDir(dirname($absolute));

        if (! @copy($file->getTempName(), $absolute)) {
            return ['ok' => false, 'error' => 'No pudimos guardar el archivo.'];
        }

        $id = model(MediaAssetModel::class)->insert([
            'uuid' => $uuid, 'owner_user_id' => $userId, 'kind' => 'file', 'context' => $context,
            'original_name' => mb_substr($this->safeName($file->getClientName()), 0, 255),
            'mime' => $mime, 'extension' => $ext, 'bytes' => (int) filesize($absolute), 'sha256' => hash_file('sha256', $absolute),
            'disk' => 'local', 'original_path' => $relative,
            'moderation_status' => 'safe',
            'moderation_flags' => [$this->lastScanFlag],
            'moderated_at' => now_db(),
        ], true);

        if ($id === false || (int) $id === 0) {
            @unlink($absolute);
            log_message('error', 'No se pudo registrar el archivo subido (contexto ' . $context . ').');

            return ['ok' => false, 'error' => 'No pudimos registrar el archivo.'];
        }

        return ['ok' => true, 'asset' => model(MediaAssetModel::class)->find($id)];
    }

    /** Resultado del último análisis (se guarda como marca de moderación del archivo). */
    private array $lastScanFlag = ['code' => 'file_unscanned', 'label' => 'Adjunto sin análisis de antivirus: se sirve solo como descarga a participantes'];

    /**
     * Analiza el archivo con el antivirus configurado. Devuelve el mensaje de error para el usuario, o null si se
     * puede continuar. Un archivo infectado siempre se rechaza; si el antivirus falla, se rechaza salvo que
     * platform.antivirusFailOpen = true.
     */
    private function scanForMalware(UploadedFile $file, int $userId, string $context): ?string
    {
        $scanner = service('malwareScanner');
        $this->lastScanFlag = ['code' => 'file_unscanned', 'label' => 'Adjunto sin análisis de antivirus: se sirve solo como descarga a participantes'];

        if (! $scanner->isActive()) {
            return null;
        }

        $result = $scanner->scan($file->getTempName());

        if ($result->isInfected()) {
            log_message('warning', "Subida bloqueada por antivirus ({$scanner->name()}): {$result->signature} (usuario {$userId}, contexto {$context})");
            service('audit')->log('upload_blocked_malware', 'user', $userId, [], [], ['signature' => $result->signature, 'context' => $context, 'engine' => $scanner->name()], $userId);

            return 'Bloqueamos el archivo porque contiene software malicioso.';
        }

        if ($result->isError()) {
            log_message('error', "Antivirus {$scanner->name()} no pudo analizar una subida: {$result->message}");

            if (! $this->config()->antivirusFailOpen) {
                return 'No pudimos analizar el archivo por seguridad. Intenta nuevamente en unos minutos.';
            }

            return null;   // fail-open: queda marcado como "sin analizar"
        }

        $this->lastScanFlag = ['code' => 'file_scanned', 'label' => 'Analizado con ' . $scanner->name() . ': sin amenazas'];

        return null;
    }
    // ------------------------------------------------------------------
    // Imágenes de publicaciones
    // ------------------------------------------------------------------

    /**
     * @return array{ok: bool, error?: string, image_id?: int}
     */
    public function attachToListing(Listing $listing, MediaAsset $asset, string $role = 'photo'): array
    {
        $max   = service('featureGate')->maxImages($listing->user_id);
        $model = model(ListingImageModel::class);
        $count = $model->where('listing_id', $listing->id)->countAllResults();

        if ($count >= $max) {
            return ['ok' => false, 'error' => "Tu plan permite hasta {$max} fotos por publicación."];
        }

        $position = (int) ($model->selectMax('position')->where('listing_id', $listing->id)->first()['position'] ?? -1) + 1;
        $id       = $model->insert([
            'listing_id' => $listing->id, 'media_asset_id' => $asset->id, 'position' => $position,
            'is_primary' => $count === 0 ? 1 : 0, 'role' => $role,
        ], true);

        return ['ok' => true, 'image_id' => (int) $id];
    }

    public function removeFromListing(Listing $listing, int $mediaAssetId): bool
    {
        $model = model(ListingImageModel::class);
        $row   = $model->where(['listing_id' => $listing->id, 'media_asset_id' => $mediaAssetId])->first();
        if ($row === null) {
            return false;
        }

        $model->where(['listing_id' => $listing->id, 'media_asset_id' => $mediaAssetId])->delete();

        // Si era la principal, la siguiente pasa a serlo.
        if ((int) $row['is_primary'] === 1) {
            $next = $model->where('listing_id', $listing->id)->orderBy('position', 'ASC')->first();
            if ($next !== null) {
                $model->update($next['id'], ['is_primary' => 1]);
            }
        }

        $asset = model(MediaAssetModel::class)->find($mediaAssetId);
        if ($asset !== null && $asset->context !== 'chat') {
            $stillUsed = $model->where('media_asset_id', $mediaAssetId)->countAllResults();
            if ($stillUsed === 0 && $asset->moderation_status !== 'blocked') {
                $this->deleteAsset($asset);
            }
        }

        return true;
    }

    /**
     * @param list<int> $orderedMediaIds ids de media_assets en el nuevo orden
     */
    public function reorder(Listing $listing, array $orderedMediaIds): void
    {
        $model = model(ListingImageModel::class);
        foreach (array_values($orderedMediaIds) as $position => $mediaId) {
            $model->where(['listing_id' => $listing->id, 'media_asset_id' => (int) $mediaId])->set(['position' => $position])->update();
        }

        // La principal es siempre la primera si no hay una marcada explícitamente.
        $hasPrimary = $model->where(['listing_id' => $listing->id, 'is_primary' => 1])->countAllResults() > 0;
        if (! $hasPrimary && $orderedMediaIds !== []) {
            $this->setPrimary($listing, (int) $orderedMediaIds[0]);
        }
    }

    public function setPrimary(Listing $listing, int $mediaAssetId): bool
    {
        $model = model(ListingImageModel::class);
        if ($model->where(['listing_id' => $listing->id, 'media_asset_id' => $mediaAssetId])->countAllResults() === 0) {
            return false;
        }

        $model->where('listing_id', $listing->id)->set(['is_primary' => 0])->update();
        $model->where(['listing_id' => $listing->id, 'media_asset_id' => $mediaAssetId])->set(['is_primary' => 1])->update();

        return true;
    }

    /**
     * Imágenes de una publicación con su estado de moderación.
     *
     * @return list<array<string, mixed>>
     */
    public function listingImages(int $listingId, bool $onlyVisible = false): array
    {
        $builder = db_connect()->table('listing_images li')
            ->select('li.id AS link_id, li.position, li.is_primary, li.role, li.caption, m.id AS media_id, m.uuid, m.width, m.height, m.moderation_status, m.thumb_path, m.original_path')
            ->join('media_assets m', 'm.id = li.media_asset_id AND m.deleted_at IS NULL')
            ->where('li.listing_id', $listingId)
            ->orderBy('li.position', 'ASC');

        if ($onlyVisible) {
            $builder->whereIn('m.moderation_status', \App\Enums\ModerationVerdict::visibleValues());
        }

        return $builder->get()->getResultArray();
    }

    // ------------------------------------------------------------------
    // Rutas y borrado
    // ------------------------------------------------------------------

    public function absolutePath(MediaAsset $asset, string $variant = 'large'): ?string
    {
        $column = match ($variant) {
            'original' => 'original_path',
            'large'    => 'large_path',
            'medium'   => 'medium_path',
            'thumb'    => 'thumb_path',
            default    => null,
        };

        if ($column === null) {
            return null;
        }

        $relative = $asset->raw($column);
        if (empty($relative)) {
            return null;
        }

        $path = $this->root() . $relative;

        return is_file($path) ? $path : null;
    }

    /** Elimina archivos y marca el medio como borrado (el hash bloqueado se conserva). */
    public function deleteAsset(MediaAsset $asset): void
    {
        foreach (['original_path', 'large_path', 'medium_path', 'thumb_path'] as $column) {
            $relative = $asset->raw($column);
            if (! empty($relative) && is_file($this->root() . $relative)) {
                @unlink($this->root() . $relative);
            }
        }

        model(MediaAssetModel::class)->update($asset->id, [
            'original_path' => null, 'large_path' => null, 'medium_path' => null, 'thumb_path' => null, 'deleted_at' => now_db(),
        ]);
    }

    /** Elimina todos los medios de un usuario (derecho de supresión). */
    public function purgeUserMedia(int $userId): void
    {
        $assets = model(MediaAssetModel::class)->where('owner_user_id', $userId)->findAll();
        foreach ($assets as $asset) {
            $this->deleteAsset($asset);
        }
    }

    public function root(): string
    {
        return WRITEPATH . 'uploads' . DIRECTORY_SEPARATOR;
    }

    // ------------------------------------------------------------------
    // Internos
    // ------------------------------------------------------------------

    /**
     * @param array<string, mixed>|null $info
     */
    private function validateUpload(UploadedFile $file, string $context, ?array &$info = null): ?string
    {
        $config = $this->config();

        if (! $file->isValid() || $file->hasMoved()) {
            return match ($file->getError()) {
                UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE => 'La imagen es demasiado pesada.',
                UPLOAD_ERR_NO_FILE                        => 'No seleccionaste ningún archivo.',
                default                                   => 'La imagen no se subió correctamente. Intenta de nuevo.',
            };
        }

        if ($file->getSize() > $config->imageMaxBytes) {
            return 'La imagen supera los ' . (int) ($config->imageMaxBytes / 1048576) . ' MB permitidos.';
        }

        $mime = $this->realMime($file->getTempName());
        if (! in_array($mime, $config->imageMimes, true)) {
            return 'Formato no permitido. Sube imágenes JPG, PNG, WebP o GIF.';
        }

        $ext = strtolower($file->getClientExtension());
        if (! in_array($ext, self::EXT_BY_MIME[$mime] ?? [], true)) {
            return 'La extensión del archivo no coincide con su contenido.';
        }

        $size = @getimagesize($file->getTempName());
        if ($size === false) {
            return 'El archivo no es una imagen válida.';
        }

        [$width, $height] = $size;
        $rules            = self::CONTEXT_RULES[$context];

        if ($width < $rules['minWidth'] || $height < $rules['minHeight']) {
            return "La imagen es muy pequeña (mínimo {$rules['minWidth']}×{$rules['minHeight']} px).";
        }

        if ($width > $config->imageMaxDimension || $height > $config->imageMaxDimension || ($width * $height) > $config->imageMaxPixels) {
            return 'La imagen es demasiado grande en píxeles. Reduce su tamaño e inténtalo de nuevo.';
        }

        $info = ['mime' => $mime, 'width' => $width, 'height' => $height];

        return null;
    }

    private function realMime(string $path): string
    {
        $finfo = new \finfo(FILEINFO_MIME_TYPE);

        return (string) $finfo->file($path);
    }

    private function writeVariant(GdImage $source, int $maxSide, string $target, string $format, int $quality): void
    {
        $w     = imagesx($source);
        $h     = imagesy($source);
        $scale = min($maxSide / max($w, $h), 1.0);
        $nw    = max((int) round($w * $scale), 1);
        $nh    = max((int) round($h * $scale), 1);

        $canvas = imagecreatetruecolor($nw, $nh);
        imagealphablending($canvas, false);
        imagesavealpha($canvas, true);
        imagefill($canvas, 0, 0, imagecolorallocatealpha($canvas, 255, 255, 255, 127));
        imagecopyresampled($canvas, $source, 0, 0, 0, 0, $nw, $nh, $w, $h);

        $format === 'avif' ? imageavif($canvas, $target, $quality) : imagewebp($canvas, $target, $quality);
        imagedestroy($canvas);
    }

    private function safeName(string $name): string
    {
        $name = preg_replace('/[^\p{L}\p{N}\.\-_ ]/u', '', basename($name)) ?? '';

        return $name !== '' ? $name : 'archivo';
    }

    private function ensureDir(string $dir): void
    {
        if (! is_dir($dir) && ! mkdir($dir, 0775, true) && ! is_dir($dir)) {
            throw new \RuntimeException('No se pudo crear el directorio de almacenamiento.');
        }
    }

    private function config(): Platform
    {
        return $this->config ?? config(Platform::class);
    }
}

<?php

declare(strict_types=1);

namespace App\Controllers;

use App\Entities\MediaAsset;
use App\Libraries\Storage\StorageException;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Entrega controlada de imágenes y adjuntos. Nada se sirve desde una carpeta pública:
 *  - Variantes procesadas de imágenes aprobadas (safe/suspicious) => públicas, con caché larga.
 *  - Imágenes en revisión/bloqueadas => solo su dueño o el personal de moderación.
 *  - Chat, cotizaciones y verificaciones => solo participantes o personal autorizado.
 *  - Original => solo dueño o moderadores. Adjuntos => siempre como descarga.
 */
class Media extends BaseController
{
    private const PUBLIC_CONTEXTS = ['listing', 'portfolio', 'avatar', 'logo'];

    public function show(string $uuid, string $variant): ResponseInterface
    {
        if (! preg_match('/^[a-f0-9\-]{36}$/', $uuid) || ! in_array($variant, ['thumb', 'medium', 'large', 'original', 'download'], true)) {
            throw PageNotFoundException::forPageNotFound();
        }

        /** @var MediaAsset|null $asset */
        $asset = model(\App\Models\MediaAssetModel::class)->where('uuid', $uuid)->first();
        if ($asset === null || ! empty($asset->raw('deleted_at'))) {
            throw PageNotFoundException::forPageNotFound();
        }

        $access = $this->access($asset, $variant);
        if ($access === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        if (! $asset->isImage()) {
            return $this->download($asset);
        }

        try {
            $bytes = service('images')->read($asset, $variant === 'download' ? 'large' : $variant);
        } catch (StorageException $e) {
            return $this->storageUnavailable($e);
        }
        if ($bytes === null) {
            // Variante aún no generada (cola asíncrona): el cliente reintenta.
            return $this->response->setStatusCode(404)->setHeader('Retry-After', '2')->setBody('Procesando');
        }

        $mime = $variant === 'original' ? $asset->mime : match ((string) $asset->raw('variant_format')) {
            'avif'  => 'image/avif',
            default => 'image/webp',
        };

        $etag = '"' . substr($asset->sha256, 0, 16) . '-' . $variant . '"';
        $this->response->setHeader('ETag', $etag)->setHeader('X-Content-Type-Options', 'nosniff');

        if ($access === 'public') {
            $this->response->setHeader('Cache-Control', 'public, max-age=31536000, immutable');
        } else {
            $this->response->setHeader('Cache-Control', 'private, no-store');
        }

        if ($this->request->getHeaderLine('If-None-Match') === $etag) {
            return $this->response->setStatusCode(304);
        }

        return $this->response->setContentType($mime, '')->setBody($bytes);
    }

    /** @return 'public'|'private'|null */
    private function access(MediaAsset $asset, string $variant): ?string
    {
        $user    = $this->user;
        $isOwner = $user !== null && $asset->owner_user_id === $user->id;
        $staff   = $user !== null && service('auth')->can('images.moderate');

        if ($asset->isImage() && $variant !== 'original' && $variant !== 'download'
            && $asset->isPubliclyVisible() && in_array($asset->context, self::PUBLIC_CONTEXTS, true)) {
            return 'public';
        }

        // Documentos de identidad/empresa: solo su dueño o personal con acceso a datos sensibles
        // (el permiso de moderar imágenes NO basta). Cada visualización del personal se audita.
        if ($asset->context === 'verification') {
            if ($isOwner) {
                return 'private';
            }
            if ($user !== null && service('auth')->can('users.view_sensitive')) {
                service('audit')->log('verification_document_viewed', 'media', $asset->id);

                return 'private';
            }

            return null;
        }

        // Documentos tributarios: solo el cliente al que pertenecen o el equipo de facturación
        // (haber subido el archivo o poder moderar imágenes NO basta: llevan RUT y razón social).
        if ($asset->context === 'tax_document') {
            $who = service('taxDocuments')->downloadAccess($asset->id, $user?->id);
            if ($who === 'staff') {
                service('audit')->log('tax_document_downloaded', 'media', $asset->id);
            }

            return $who === null ? null : 'private';
        }

        if ($isOwner || $staff) {
            return 'private';
        }

        if ($user === null) {
            return null;
        }

        $db = db_connect();

        // Adjuntos y fotos del chat: participantes de la conversación.
        if ($asset->context === 'chat' && $variant !== 'original') {
            $row = $db->table('messages m')->select('c.initiator_id, c.recipient_id')->join('conversations c', 'c.id = m.conversation_id')
                ->where('m.media_asset_id', $asset->id)->get()->getRowArray();
            if ($row !== null && in_array($user->id, [(int) $row['initiator_id'], (int) $row['recipient_id']], true)) {
                return $asset->isImage() && ! $asset->isPubliclyVisible() ? null : 'private';
            }
        }

        // Adjuntos de cotizaciones: el profesional o el dueño de la solicitud.
        if ($asset->context === 'quote') {
            $row = $db->table('quote_attachments qa')->select('q.professional_id, l.user_id AS requester_id')->join('quotes q', 'q.id = qa.quote_id')
                ->join('listings l', 'l.id = q.request_id')->where('qa.media_asset_id', $asset->id)->get()->getRowArray();
            if ($row !== null && in_array($user->id, [(int) $row['professional_id'], (int) $row['requester_id']], true)) {
                return 'private';
            }
        }

        return null;
    }

    private function download(MediaAsset $asset): ResponseInterface
    {
        try {
            $bytes = service('images')->read($asset, 'original');
        } catch (StorageException $e) {
            return $this->storageUnavailable($e);
        }
        if ($bytes === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $name = preg_replace('/[^\p{L}\p{N}\.\-_ ]/u', '', (string) $asset->original_name) ?: 'archivo.' . $asset->extension;

        return $this->response->setHeader('X-Content-Type-Options', 'nosniff')->setHeader('Cache-Control', 'private, no-store')
            ->setContentType($asset->mime, '')->setHeader('Content-Disposition', 'attachment; filename="' . addslashes($name) . '"')
            ->setBody($bytes);
    }

    /** El disco (p. ej. S3) no responde: no es un 404, el cliente puede reintentar. */
    private function storageUnavailable(StorageException $e): ResponseInterface
    {
        log_message('error', 'Almacenamiento no disponible al servir un archivo: ' . $e->getMessage());

        return $this->response->setStatusCode(503)->setHeader('Retry-After', '5')->setHeader('Cache-Control', 'no-store')->setBody('Almacenamiento no disponible');
    }
}

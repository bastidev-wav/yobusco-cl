<?php

declare(strict_types=1);

namespace App\Controllers\Publish;

use App\Controllers\BaseController;
use App\Entities\Listing;
use App\Models\ListingImageModel;
use App\Models\MediaAssetModel;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * API JSON de imágenes del asistente: subir, reordenar, elegir principal y eliminar.
 * Valida propiedad de la publicación y del medio en cada llamada.
 */
class Images extends BaseController
{
    public function upload(int $listingId): ResponseInterface
    {
        $listing = $this->owned($listingId);
        if ($listing === null) {
            return $this->jsonError('Publicación no encontrada.', 404);
        }

        $file = $this->request->getFile('image');
        if ($file === null) {
            return $this->jsonError('No seleccionaste ninguna imagen.');
        }

        $role    = $this->request->getPost('role') === 'portfolio' ? 'portfolio' : 'photo';
        $context = $role === 'portfolio' ? 'portfolio' : 'listing';
        $images  = service('images');

        // Límite del plan antes de procesar (evita trabajo inútil).
        $max = service('featureGate')->maxImages($this->user->id);
        if (count($images->listingImages($listing->id)) >= $max) {
            return $this->jsonError("Tu plan permite hasta {$max} fotos por publicación.");
        }

        $result = $images->upload($file, $this->user->id, $context);
        if (! $result['ok']) {
            return $this->jsonError($result['error'] ?? 'No pudimos subir la imagen.');
        }

        $attached = $images->attachToListing($listing, $result['asset'], $role);
        if (! $attached['ok']) {
            $images->deleteAsset($result['asset']);

            return $this->jsonError($attached['error'] ?? 'No pudimos adjuntar la imagen.');
        }

        return $this->json(['ok' => true, 'image' => $this->present($listing->id, $result['asset']->id)]);
    }

    public function order(int $listingId): ResponseInterface
    {
        $listing = $this->owned($listingId);
        if ($listing === null) {
            return $this->jsonError('Publicación no encontrada.', 404);
        }

        $order = array_map('intval', (array) ($this->request->getJSON(true)['order'] ?? []));
        service('images')->reorder($listing, $order);

        return $this->json(['ok' => true]);
    }

    public function primary(int $listingId, int $mediaId): ResponseInterface
    {
        $listing = $this->owned($listingId);

        return ($listing !== null && service('images')->setPrimary($listing, $mediaId))
            ? $this->json(['ok' => true])
            : $this->jsonError('No pudimos cambiar la foto principal.');
    }

    public function delete(int $listingId, int $mediaId): ResponseInterface
    {
        $listing = $this->owned($listingId);
        if ($listing === null || ! service('images')->removeFromListing($listing, $mediaId)) {
            return $this->jsonError('No pudimos eliminar la foto.');
        }

        $primary = model(ListingImageModel::class)->where(['listing_id' => $listing->id, 'is_primary' => 1])->first();

        return $this->json(['ok' => true, 'primary_id' => $primary ? (int) $primary['media_asset_id'] : null]);
    }

    private function owned(int $listingId): ?Listing
    {
        $user = $this->requireUser();
        $l    = service('listings')->findOwned($listingId, $user->id);

        return $l;
    }

    /** @return array<string, mixed> */
    private function present(int $listingId, int $mediaId): array
    {
        foreach (service('images')->listingImages($listingId) as $i) {
            if ((int) $i['media_id'] === $mediaId) {
                return [
                    'id' => (int) $i['media_id'], 'uuid' => $i['uuid'], 'url' => media_url($i['uuid'], 'thumb'), 'primary' => (bool) $i['is_primary'],
                    'status' => $i['moderation_status'], 'ready' => ! empty($i['thumb_path']),
                ];
            }
        }

        $asset = model(MediaAssetModel::class)->find($mediaId);

        return ['id' => $mediaId, 'uuid' => $asset?->uuid, 'url' => '', 'primary' => false, 'status' => 'pending', 'ready' => false];
    }
}

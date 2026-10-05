<?php

declare(strict_types=1);

namespace App\Controllers\Api\V1;

use App\Entities\Listing;
use App\Models\ListingModel;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * Publicaciones del dueño del token: listar, crear, editar, publicar, pausar, cerrar, renovar, eliminar y gestionar
 * fotos. Todo pasa por los mismos servicios (y reglas de plan, moderación y antifraude) que el sitio web.
 */
class Listings extends ApiController
{
    private const STATUSES = ['draft', 'pending', 'published', 'paused', 'sold', 'rented', 'expired', 'rejected'];

    public function index(): ResponseInterface
    {
        $user   = $this->user();
        $status = array_values(array_intersect(array_filter(array_map('trim', explode(',', (string) $this->request->getGet('status')))), self::STATUSES));

        $query = static function () use ($user, $status) {
            $model = model(ListingModel::class, false)->where('user_id', $user->id);

            return $status === [] ? $model : $model->whereIn('status', $status);
        };

        $page  = $this->pageNumber();
        $per   = $this->perPage();
        $total = $query()->countAllResults();
        $items = $query()->orderBy('id', 'DESC')->findAll($per, ($page - 1) * $per);

        return $this->page(array_map(static fn (Listing $l): array => service('apiListings')->presentOwn($l, false), $items), $total, $page, $per);
    }

    public function show(int $id): ResponseInterface
    {
        $listing = $this->owned($id);

        return $listing === null ? $this->notFound('La publicación') : $this->ok(service('apiListings')->presentOwn($listing));
    }

    public function create(): ResponseInterface
    {
        $body = $this->body();
        if ($body === null) {
            return $this->error(400, 'invalid_body', 'Envía un objeto JSON con Content-Type: application/json.');
        }

        $result = service('apiListings')->create($this->user(), $body);
        if (isset($result['listing']) && ! $result['ok']) {
            // El borrador ya existe (con lo que sí se pudo guardar): se informa para que se corrija con PATCH.
            return $this->response->setStatusCode(422)->setJSON(['error' => ['code' => 'validation_error', 'message' => 'Creamos el borrador, pero hay datos que corregir.', 'fields' => $result['errors']], 'data' => service('apiListings')->presentOwn($result['listing'], false)]);
        }
        if (! $result['ok']) {
            return $this->invalid($result['errors']);
        }

        return $this->ok(service('apiListings')->presentOwn($result['listing']), 201)->setHeader('Location', site_url('api/v1/listings/' . $result['listing']->id));
    }

    public function update(int $id): ResponseInterface
    {
        $listing = $this->owned($id);
        if ($listing === null) {
            return $this->notFound('La publicación');
        }

        $body = $this->body();
        if ($body === null) {
            return $this->error(400, 'invalid_body', 'Envía un objeto JSON con Content-Type: application/json.');
        }

        $result = service('apiListings')->apply($listing, $body, $this->user());

        return $result['ok'] ? $this->ok(service('apiListings')->presentOwn($result['listing'])) : $this->invalid($result['errors']);
    }

    public function delete(int $id): ResponseInterface
    {
        $listing = $this->owned($id);
        if ($listing === null) {
            return $this->notFound('La publicación');
        }

        service('listings')->delete($listing, $this->user()->id);

        return $this->ok(['deleted' => true]);
    }

    /** POST /listings/{id}/(publish|pause|resume|close|renew) */
    public function action(int $id, string $action): ResponseInterface
    {
        $listing = $this->owned($id);
        if ($listing === null) {
            return $this->notFound('La publicación');
        }

        $user     = $this->user();
        $listings = service('listings');
        $body     = $this->body() ?? [];

        switch ($action) {
            case 'publish':
                // Publicar es aceptar las políticas de publicación: se exige de forma explícita.
                if (empty($body['accept_policies'])) {
                    return $this->invalid(['accept_policies' => 'Debes enviar accept_policies: true para confirmar que aceptas las políticas de publicación.']);
                }

                $result = $listings->submit($listing, $user);
                if (! $result['ok']) {
                    return $this->response->setStatusCode(422)->setJSON(['error' => ['code' => 'cannot_publish', 'message' => 'No pudimos publicar: ' . implode(' ', (array) $result['errors']), 'details' => array_values((array) $result['errors'])]]);
                }

                return $this->ok(service('apiListings')->presentOwn($listings->find($id)) + ['notes' => array_values((array) $result['notes'])]);

            case 'pause':
                $done = $listings->pause($listing, $user->id);
                break;

            case 'resume':
                $result = $listings->resume($listing, $user->id);
                $done   = $result['ok'];
                if (! $done) {
                    return $this->error(409, 'invalid_state', (string) ($result['error'] ?? 'No se puede reanudar.'));
                }
                break;

            case 'close':
                $done = $listings->close($listing, $user->id);
                break;

            case 'renew':
                $result = $listings->renew($listing, $user->id);
                $done   = $result['ok'];
                if (! $done) {
                    return $this->error(409, 'invalid_state', (string) ($result['error'] ?? 'No se puede renovar.'));
                }
                break;

            default:
                return $this->notFound('La acción');
        }

        return $done ? $this->ok(service('apiListings')->presentOwn($listings->find($id))) : $this->error(409, 'invalid_state', "No se puede ejecutar «{$action}» con la publicación en estado {$listing->status}.");
    }

    /** POST /listings/{id}/images (multipart/form-data, campo "file") */
    public function addImage(int $id): ResponseInterface
    {
        $listing = $this->owned($id);
        if ($listing === null) {
            return $this->notFound('La publicación');
        }

        $file = $this->request->getFile('file');
        if ($file === null || ! $file->isValid()) {
            return $this->invalid(['file' => 'Envía la imagen en el campo «file» (multipart/form-data).']);
        }

        $images = service('images');
        $upload = $images->upload($file, $listing->user_id, 'listing');
        if (! $upload['ok']) {
            return $this->invalid(['file' => (string) $upload['error']]);
        }

        $attached = $images->attachToListing($listing, $upload['asset']);
        if (! $attached['ok']) {
            $images->deleteAsset($upload['asset']);

            return $this->error(409, 'image_limit', (string) $attached['error']);
        }

        return $this->ok(service('apiListings')->presentOwn($listing)['images'], 201);
    }

    public function removeImage(int $id, int $mediaId): ResponseInterface
    {
        $listing = $this->owned($id);
        if ($listing === null) {
            return $this->notFound('La publicación');
        }

        return service('images')->removeFromListing($listing, $mediaId) ? $this->ok(['deleted' => true]) : $this->notFound('La imagen');
    }

    private function owned(int $id): ?Listing
    {
        return service('listings')->findOwned($id, $this->user()->id);
    }
}

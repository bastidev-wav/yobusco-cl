<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Models\AdModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Anuncios propios (banners) por ubicación, con vigencia y métricas. Las imágenes pasan por la moderación
 * de imágenes y se sirven como contenido público (contexto "logo").
 */
class Ads extends AdminController
{
    public function index(): string
    {
        $status = $this->oneOf($this->query('estado'), ['draft', 'active', 'paused', 'ended']);

        $build = static function () use ($status) {
            $b = db_connect()->table('ads a')->join('media_assets m', 'm.id = a.image_media_id AND m.deleted_at IS NULL', 'left');
            if ($status !== '') {
                $b->where('a.status', $status);
            }

            return $b;
        };

        $total = $build()->countAllResults();
        $rows  = $build()->select('a.*, m.uuid AS image_uuid, m.moderation_status AS image_status')->orderBy('a.id', 'DESC')->limit(static::PER_PAGE, $this->offset())->get()->getResultArray();

        return $this->render('ads', 'Anuncios', [
            'rows' => $rows, 'total' => $total, 'page' => $this->pageNumber(), 'pages' => $this->pages($total), 'params' => $this->filters(['estado']), 'status' => $status,
            'slots' => \App\Services\AdService::SLOTS, 'enabled' => service('settings')->bool('ads.enabled', false),
        ]);
    }

    public function save(): RedirectResponse
    {
        [$data, $errors] = $this->validateInput([
            'title' => 'required|min_length[3]|max_length[160]', 'advertiser' => 'permit_empty|max_length[160]', 'slot' => 'required|in_list[' . implode(',', array_keys(\App\Services\AdService::SLOTS)) . ']',
            'target_url' => 'required|max_length[255]|valid_url_strict[https]', 'alt_text' => 'permit_empty|max_length[160]', 'starts_at' => 'permit_empty|valid_date[Y-m-d]', 'ends_at' => 'permit_empty|valid_date[Y-m-d]',
        ], ['target_url' => ['valid_url_strict' => 'La URL de destino debe ser https:// válida.']]);

        if ($errors !== []) {
            return $this->backWith('error', implode(' ', $errors), site_url('admin/anuncios'));
        }

        $actor = $this->requireUser();
        $model = model(AdModel::class);
        $id    = (int) $this->request->getPost('id') ?: null;

        $row = [
            'title' => $data['title'], 'advertiser' => $data['advertiser'] ?: null, 'slot' => $data['slot'], 'target_url' => $data['target_url'], 'alt_text' => $data['alt_text'] ?: null,
            'starts_at' => $data['starts_at'] ? $data['starts_at'] . ' 00:00:00' : null, 'ends_at' => $data['ends_at'] ? $data['ends_at'] . ' 23:59:59' : null,
        ];

        $file = $this->request->getFile('image');
        if ($file !== null && $file->isValid() && $file->getSize() > 0) {
            $upload = service('images')->upload($file, $actor->id, 'logo');
            if (! $upload['ok']) {
                return $this->backWith('error', $upload['error'] ?? 'No pudimos subir la imagen.', site_url('admin/anuncios'));
            }
            $row['image_media_id'] = $upload['asset']->id;
        }

        if ($id !== null && $model->find($id) !== null) {
            $model->update($id, $row);
        } else {
            if (empty($row['image_media_id'])) {
                return $this->backWith('error', 'Sube la imagen del anuncio.', site_url('admin/anuncios'));
            }
            $id = (int) $model->insert($row + ['status' => 'draft', 'created_by' => $actor->id], true);
        }

        service('audit')->log('ad_saved', 'ad', $id, [], $row, [], $actor->id);

        return $this->backWith('success', 'Anuncio guardado. Actívalo para que empiece a mostrarse.', site_url('admin/anuncios'));
    }

    public function action(int $id, string $action): RedirectResponse
    {
        $model = model(AdModel::class);
        if ($model->find($id) === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        if ($action === 'eliminar') {
            $model->delete($id);
        } else {
            $model->update($id, ['status' => $action === 'activar' ? 'active' : 'paused']);
        }

        service('audit')->log('ad_' . $action, 'ad', $id, [], [], [], $this->requireUser()->id);

        return $this->backWith('success', 'Anuncio actualizado.', site_url('admin/anuncios'));
    }
}

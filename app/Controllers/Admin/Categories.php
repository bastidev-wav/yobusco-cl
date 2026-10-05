<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Enums\ListingType;
use App\Libraries\Text;
use App\Models\CategoryModel;
use App\Models\SubcategoryModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Categorías y subcategorías administrables: nombre, slug, ícono, tipos de publicación admitidos,
 * orden, activación y SEO. Cada cambio invalida la caché del árbol y se audita.
 */
class Categories extends AdminController
{
    public function index(): string
    {
        $db     = db_connect();
        $counts = array_column($db->table('listings')->select('category_id, COUNT(*) AS total')->where('deleted_at', null)->whereIn('status', ['published', 'pending', 'paused'])->groupBy('category_id')->get()->getResultArray(), 'total', 'category_id');
        $subCnt = array_column($db->table('listings')->select('subcategory_id, COUNT(*) AS total')->where('deleted_at', null)->whereIn('status', ['published', 'pending', 'paused'])->groupBy('subcategory_id')->get()->getResultArray(), 'total', 'subcategory_id');

        return $this->render('categories', 'Categorías', [
            'tree' => service('categories')->tree(false), 'counts' => array_map('intval', $counts), 'subCounts' => array_map('intval', $subCnt),
            'types' => array_combine(array_map(static fn (ListingType $t): string => $t->value, ListingType::cases()), array_map(static fn (ListingType $t): string => $t->label(), ListingType::cases())),
        ]);
    }

    public function save(): RedirectResponse
    {
        $id = (int) $this->request->getPost('id') ?: null;
        [$data, $errors] = $this->validateInput([
            'name' => 'required|min_length[2]|max_length[100]', 'slug' => 'permit_empty|max_length[80]|regex_match[/^[a-z0-9\-]+$/]',
            'description' => 'permit_empty|max_length[255]', 'icon' => 'permit_empty|max_length[60]', 'seo_title' => 'permit_empty|max_length[160]', 'seo_description' => 'permit_empty|max_length[300]',
        ]);

        if ($errors !== []) {
            return $this->backWith('error', implode(' ', $errors), site_url('admin/categorias'));
        }

        $model = model(CategoryModel::class);
        $slug  = $data['slug'] !== '' ? $data['slug'] : Text::slug($data['name']);

        $dup = $model->where('slug', $slug)->first();
        if ($dup !== null && (int) $dup['id'] !== $id) {
            return $this->backWith('error', 'Ya existe una categoría con ese slug (' . $slug . ').', site_url('admin/categorias'));
        }
        if (in_array($slug, $this->reservedSlugs(), true)) {
            return $this->backWith('error', 'Ese slug está reservado por el sistema. Elige otro.', site_url('admin/categorias'));
        }

        $row = [
            'name' => $data['name'], 'slug' => $slug, 'description' => $data['description'] ?: null, 'icon' => $this->icon($data['icon']),
            'listing_types' => $this->types(), 'show_in_home' => $this->request->getPost('show_in_home') ? 1 : 0,
            'is_active' => $this->request->getPost('is_active') ? 1 : 0, 'seo_title' => $data['seo_title'] ?: null, 'seo_description' => $data['seo_description'] ?: null,
        ];

        if ($id === null) {
            $row['position'] = (int) ($model->selectMax('position')->first()['position'] ?? 0) + 1;
            $id = (int) $model->insert($row, true);
            service('audit')->log('category_created', 'category', $id, [], $row, [], $this->requireUser()->id);
        } else {
            if ($model->find($id) === null) {
                throw PageNotFoundException::forPageNotFound();
            }
            $model->update($id, $row);
            service('audit')->log('category_updated', 'category', $id, [], $row, [], $this->requireUser()->id);
        }

        service('categories')->flush();

        return $this->backWith('success', 'Categoría guardada.', site_url('admin/categorias'));
    }

    public function move(int $id, string $action): RedirectResponse
    {
        return $this->reorder(model(CategoryModel::class), $id, $action, [], 'category');
    }

    public function saveSub(): RedirectResponse
    {
        $id         = (int) $this->request->getPost('id') ?: null;
        $categoryId = (int) $this->request->getPost('category_id');
        [$data, $errors] = $this->validateInput([
            'name' => 'required|min_length[2]|max_length[100]', 'slug' => 'permit_empty|max_length[80]|regex_match[/^[a-z0-9\-]+$/]',
            'description' => 'permit_empty|max_length[255]', 'icon' => 'permit_empty|max_length[60]', 'seo_title' => 'permit_empty|max_length[160]', 'seo_description' => 'permit_empty|max_length[300]',
        ]);

        if ($errors !== [] || model(CategoryModel::class)->find($categoryId) === null) {
            return $this->backWith('error', $errors !== [] ? implode(' ', $errors) : 'La categoría no existe.', site_url('admin/categorias'));
        }

        $model = model(SubcategoryModel::class);
        $slug  = $data['slug'] !== '' ? $data['slug'] : Text::slug($data['name']);
        $dup   = $model->where(['category_id' => $categoryId, 'slug' => $slug])->first();
        if ($dup !== null && (int) $dup['id'] !== $id) {
            return $this->backWith('error', 'Ya existe una subcategoría con ese slug en esta categoría.', site_url('admin/categorias'));
        }

        $row = [
            'category_id' => $categoryId, 'name' => $data['name'], 'slug' => $slug, 'description' => $data['description'] ?: null,
            'icon' => $data['icon'] !== '' ? $this->icon($data['icon']) : null, 'listing_types' => $this->types(),
            'is_active' => $this->request->getPost('is_active') ? 1 : 0, 'seo_title' => $data['seo_title'] ?: null, 'seo_description' => $data['seo_description'] ?: null,
        ];

        if ($id === null) {
            $row['position'] = (int) ($model->where('category_id', $categoryId)->selectMax('position')->first()['position'] ?? 0) + 1;
            $id = (int) $model->insert($row, true);
            service('audit')->log('subcategory_created', 'subcategory', $id, [], $row, [], $this->requireUser()->id);
        } else {
            if ($model->find($id) === null) {
                throw PageNotFoundException::forPageNotFound();
            }
            $model->update($id, $row);
            service('audit')->log('subcategory_updated', 'subcategory', $id, [], $row, [], $this->requireUser()->id);
        }

        service('categories')->flush();

        return $this->backWith('success', 'Subcategoría guardada.', site_url('admin/categorias'));
    }

    public function moveSub(int $id, string $action): RedirectResponse
    {
        $sub = model(SubcategoryModel::class)->find($id);
        if ($sub === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        return $this->reorder(model(SubcategoryModel::class), $id, $action, ['category_id' => $sub['category_id']], 'subcategory');
    }

    /**
     * @param array<string, mixed> $scope
     */
    private function reorder(\CodeIgniter\Model $model, int $id, string $action, array $scope, string $entity): RedirectResponse
    {
        $row = $model->find($id);
        if ($row === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        if ($action === 'activar' || $action === 'desactivar') {
            $model->update($id, ['is_active' => $action === 'activar' ? 1 : 0]);
        } else {
            $siblings = $model->where($scope)->orderBy('position', 'ASC')->orderBy('id', 'ASC')->findAll();
            $ids      = array_map(static fn (array $r): int => (int) $r['id'], $siblings);
            $index    = array_search($id, $ids, true);
            $swap     = $action === 'subir' ? $index - 1 : $index + 1;

            if ($index !== false && isset($ids[$swap])) {
                [$ids[$index], $ids[$swap]] = [$ids[$swap], $ids[$index]];
                foreach ($ids as $position => $siblingId) {
                    $model->update($siblingId, ['position' => $position + 1]);
                }
            }
        }

        service('audit')->log($entity . '_' . $action, $entity, $id, [], [], [], $this->requireUser()->id);
        service('categories')->flush();

        return $this->backWith('success', 'Cambio aplicado.', site_url('admin/categorias'));
    }

    /** @return list<string> */
    private function types(): array
    {
        $valid = array_map(static fn (ListingType $t): string => $t->value, ListingType::cases());

        return array_values(array_intersect((array) $this->request->getPost('listing_types'), $valid));
    }

    /** Acepta "tag" o "fa-solid fa-tag"; solo caracteres seguros. */
    private function icon(string $icon): string
    {
        $icon = preg_replace('/[^a-z0-9\- ]/', '', strtolower(trim($icon))) ?: 'tag';

        return str_contains($icon, 'fa-') ? $icon : 'fa-solid fa-' . $icon;
    }

    /** Rutas de primer nivel del sistema que una categoría no puede ocupar. */
    private function reservedSlugs(): array
    {
        return ['admin', 'api', 'buscar', 'cuenta', 'publicar', 'ingresar', 'registro', 'salir', 'planes', 'profesionales', 'empresas', 'solicitudes', 'propiedades', 'perfil', 'media', 'pagos',
            'sitemap', 'robots', 'ayuda', 'contacto', 'terminos', 'privacidad', 'cookies', 'moderacion', 'ads', 'publicacion', 'consentimiento'];
    }
}

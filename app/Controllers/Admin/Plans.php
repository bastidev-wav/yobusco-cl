<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Models\PlanFeatureModel;
use App\Models\PlanModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;
use Config\Features;

/**
 * Planes SaaS: precios, visibilidad y matriz de beneficios (plan_features). Los límites de cada plan
 * se editan aquí; ningún controlador del sitio los codifica (FeatureGateService los lee de la BD).
 */
class Plans extends AdminController
{
    public function index(): string
    {
        $plans = model(PlanModel::class)->orderBy('position', 'ASC')->findAll();
        $svc   = service('plans');

        $features = [];
        foreach ($plans as $plan) {
            $features[$plan->id] = $svc->features($plan->id);
        }

        $subs = array_column(db_connect()->table('subscriptions')->select('plan_id, COUNT(*) AS total')->whereIn('status', ['active', 'trialing', 'past_due'])->groupBy('plan_id')->get()->getResultArray(), 'total', 'plan_id');

        return $this->render('plans', 'Planes', ['plans' => $plans, 'features' => $features, 'definitions' => config(Features::class)->definitions, 'subs' => array_map('intval', $subs)]);
    }

    public function save(int $id): RedirectResponse
    {
        $model = model(PlanModel::class);
        $plan  = $model->find($id);
        if ($plan === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        [$data, $errors] = $this->validateInput([
            'name' => 'required|min_length[2]|max_length[80]', 'tagline' => 'permit_empty|max_length[160]', 'description' => 'permit_empty|max_length[2000]',
            'price_monthly' => 'required|is_natural|less_than[10000000]', 'price_yearly' => 'permit_empty|is_natural|less_than[100000000]',
            'audience' => 'required|in_list[all,professional,business]', 'position' => 'permit_empty|is_natural|less_than[1000]',
        ]);

        if ($errors !== []) {
            return $this->backWith('error', implode(' ', $errors), site_url('admin/planes') . '#plan-' . $id);
        }

        $isFree = $plan->code === 'free';
        $row    = [
            'name' => $data['name'], 'tagline' => $data['tagline'] ?: null, 'description' => $data['description'] ?: null,
            'price_monthly' => $isFree ? 0 : (int) $data['price_monthly'], 'price_yearly' => $isFree || $data['price_yearly'] === '' ? null : (int) $data['price_yearly'],
            'audience' => $data['audience'], 'position' => (int) ($data['position'] ?: $plan->position),
            'is_custom_price' => $this->request->getPost('is_custom_price') ? 1 : 0, 'is_popular' => $this->request->getPost('is_popular') ? 1 : 0,
            // El plan gratuito es el respaldo de todos los usuarios: no puede ocultarse ni desactivarse.
            'is_public' => $isFree ? 1 : ($this->request->getPost('is_public') ? 1 : 0), 'is_active' => $isFree ? 1 : ($this->request->getPost('is_active') ? 1 : 0),
        ];

        $model->update($id, $row);
        if ($row['is_popular']) {
            $model->where('id !=', $id)->set(['is_popular' => 0])->update();
        }

        $defs  = config(Features::class)->definitions;
        $input = (array) $this->request->getPost('features');
        $fm    = model(PlanFeatureModel::class);
        $saved = [];

        foreach ($defs as $key => $def) {
            if ($def['type'] === 'bool') {
                $value = ! empty($input[$key]) ? '1' : '0';
            } else {
                $raw   = $input[$key] ?? '0';
                $value = (string) max((int) (is_numeric($raw) ? $raw : 0), -1);
            }
            $fm->upsert(['plan_id' => $id, 'feature_key' => $key], ['feature_value' => $value]);
            $saved[$key] = $value;
        }

        service('plans')->flush();
        service('audit')->log('plan_updated', 'plan', $id, [], $row + ['features' => $saved], [], $this->requireUser()->id);

        return $this->backWith('success', 'Plan «' . $row['name'] . '» actualizado.', site_url('admin/planes') . '#plan-' . $id);
    }
}

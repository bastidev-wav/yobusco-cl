<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Libraries\Text;
use App\Models\CreditPackageModel;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Paquetes de créditos y códigos promocionales.
 */
class Credits extends AdminController
{
    public function index(): string
    {
        $db = db_connect();

        return $this->render('credits', 'Créditos y promociones', [
            'packages' => model(CreditPackageModel::class)->orderBy('position', 'ASC')->findAll(),
            'promos'   => $db->table('promo_codes')->orderBy('id', 'DESC')->limit(100)->get()->getResultArray(),
            'totals'   => $db->query("SELECT COALESCE(SUM(balance),0) AS circulating, COUNT(*) AS wallets FROM credits")->getRowArray(),
            'spent30'  => (int) ($db->table('credit_transactions')->selectSum('amount', 'total')->where('type', 'spend')->where('created_at >=', date('Y-m-d H:i:s', strtotime('-30 days')))->get()->getRow('total') ?? 0) * -1,
            'costs'    => service('promotions')->costsPerDay(),
        ]);
    }

    public function savePackage(): RedirectResponse
    {
        [$data, $errors] = $this->validateInput([
            'name' => 'required|min_length[2]|max_length[80]', 'credits' => 'required|is_natural_no_zero|less_than[1000000]', 'bonus_credits' => 'permit_empty|is_natural|less_than[1000000]',
            'price_clp' => 'required|is_natural_no_zero|less_than[100000000]', 'promo_label' => 'permit_empty|max_length[60]', 'position' => 'permit_empty|is_natural|less_than[1000]',
        ]);

        if ($errors !== []) {
            return $this->backWith('error', implode(' ', $errors), site_url('admin/creditos'));
        }

        $id  = (int) $this->request->getPost('id') ?: null;
        $row = [
            'name' => $data['name'], 'credits' => (int) $data['credits'], 'bonus_credits' => (int) ($data['bonus_credits'] ?: 0), 'price_clp' => (int) $data['price_clp'],
            'promo_label' => $data['promo_label'] ?: null, 'position' => (int) ($data['position'] ?: 0), 'is_active' => $this->request->getPost('is_active') ? 1 : 0,
        ];

        $model = model(CreditPackageModel::class);
        if ($id !== null && $model->find($id) !== null) {
            $model->update($id, $row);
        } else {
            $id = (int) $model->insert($row, true);
        }

        service('audit')->log('credit_package_saved', 'credit_package', $id, [], $row, [], $this->requireUser()->id);

        return $this->backWith('success', 'Paquete guardado.', site_url('admin/creditos'));
    }

    public function savePromo(): RedirectResponse
    {
        [$data, $errors] = $this->validateInput([
            'code' => 'required|min_length[4]|max_length[40]|regex_match[/^[A-Za-z0-9\-_]+$/]', 'description' => 'permit_empty|max_length[190]', 'credits' => 'required|is_natural_no_zero|less_than[100000]',
            'max_uses' => 'permit_empty|is_natural_no_zero', 'starts_at' => 'permit_empty|valid_date[Y-m-d]', 'ends_at' => 'permit_empty|valid_date[Y-m-d]',
        ], ['code' => ['regex_match' => 'El código solo admite letras, números, guion y guion bajo.']]);

        if ($errors !== []) {
            return $this->backWith('error', implode(' ', $errors), site_url('admin/creditos') . '#promos');
        }

        $code  = strtoupper($data['code']);
        $model = model(\App\Models\PromoCodeModel::class);
        $id    = (int) $this->request->getPost('id') ?: null;

        $dup = $model->where('code', $code)->first();
        if ($dup !== null && (int) $dup['id'] !== $id) {
            return $this->backWith('error', 'Ese código ya existe.', site_url('admin/creditos') . '#promos');
        }

        $row = [
            'code' => $code, 'description' => $data['description'] ?: null, 'credits' => (int) $data['credits'], 'max_uses' => $data['max_uses'] !== '' ? (int) $data['max_uses'] : null,
            'starts_at' => $data['starts_at'] ?: null, 'ends_at' => $data['ends_at'] ? $data['ends_at'] . ' 23:59:59' : null, 'is_active' => $this->request->getPost('is_active') ? 1 : 0,
        ];

        $id !== null && $model->find($id) !== null ? $model->update($id, $row) : ($id = (int) $model->insert($row, true));
        service('audit')->log('promo_code_saved', 'promo_code', $id, [], $row, [], $this->requireUser()->id);

        return $this->backWith('success', 'Código guardado.', site_url('admin/creditos') . '#promos');
    }
}

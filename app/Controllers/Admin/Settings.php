<?php

declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Libraries\SettingDefinitions;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Configuración general editable (tabla `settings`): se valida por tipo y cada cambio se audita.
 * Las credenciales de pasarelas, correo y SMS NO se guardan aquí: viven en `.env`.
 */
class Settings extends AdminController
{
    public function index(): string
    {
        $values = [];
        foreach (SettingDefinitions::all() as $key => $def) {
            $values[$key] = service('settings')->get($key, $def['default']);
        }

        return $this->render('settings', 'Configuración', [
            'definitions' => SettingDefinitions::all(), 'sections' => SettingDefinitions::sectionLabels(), 'values' => $values,
            'tab' => $this->oneOf($this->query('seccion', 'general'), SettingDefinitions::sections(), 'general'),
        ]);
    }

    public function save(): RedirectResponse
    {
        $input  = (array) $this->request->getPost('settings');
        $errors = [];
        $clean  = [];
        $old    = [];
        $tab    = $this->oneOf((string) $this->request->getPost('tab'), SettingDefinitions::sections(), 'general');

        foreach (SettingDefinitions::all() as $key => $def) {
            // Solo se procesan los campos de la sección enviada (cada pestaña es un formulario independiente).
            if ($def['section'] !== $tab) {
                continue;
            }

            $raw = $input[$key] ?? ($def['type'] === 'bool' ? '0' : '');
            $raw = is_string($raw) ? trim($raw) : $raw;

            switch ($def['type']) {
                case 'bool':
                    $clean[$key] = $raw === '1';
                    break;
                case 'int':
                    if ($raw === '' || ! preg_match('/^-?\d{1,9}$/', (string) $raw)) {
                        $errors[] = "«{$def['label']}» debe ser un número entero.";
                        break;
                    }
                    $clean[$key] = (int) $raw;
                    break;
                case 'email':
                    if ($raw !== '' && ! filter_var($raw, FILTER_VALIDATE_EMAIL)) {
                        $errors[] = "«{$def['label']}» no es un correo válido.";
                        break;
                    }
                    $clean[$key] = (string) $raw;
                    break;
                case 'url':
                    if ($raw !== '' && ! preg_match('#^https?://[^\s]+$#i', (string) $raw)) {
                        $errors[] = "«{$def['label']}» debe comenzar con http:// o https://.";
                        break;
                    }
                    $clean[$key] = (string) $raw;
                    break;
                case 'color':
                    if (! preg_match('/^#[0-9a-fA-F]{6}$/', (string) $raw)) {
                        $errors[] = "«{$def['label']}» debe ser un color hexadecimal (#RRGGBB).";
                        break;
                    }
                    $clean[$key] = strtolower((string) $raw);
                    break;
                case 'json':
                    $decoded = json_decode((string) $raw, true);
                    if (! is_array($decoded)) {
                        $errors[] = "«{$def['label']}» debe ser un JSON válido.";
                        break;
                    }
                    $clean[$key] = $decoded;
                    break;
                default:
                    $clean[$key] = mb_substr(strip_tags((string) $raw), 0, $def['type'] === 'text' ? 1000 : 255);
            }
        }

        if ($errors !== []) {
            return redirect()->to(site_url('admin/configuracion') . '?seccion=' . $tab)->with('errors', $errors)->withInput();
        }

        foreach ($clean as $key => $value) {
            $old[$key] = service('settings')->get($key);
        }

        $changed = array_filter($clean, static fn ($v, $k) => $v !== ($old[$k] ?? null), ARRAY_FILTER_USE_BOTH);
        service('settings')->setMany($clean, $this->requireUser()->id);
        service('audit')->log('settings_updated', 'settings', null, array_intersect_key($old, $changed), $changed, ['section' => $tab], $this->requireUser()->id);

        return redirect()->to(site_url('admin/configuracion') . '?seccion=' . $tab)->with('success', $changed === [] ? 'No había cambios que guardar.' : 'Configuración guardada (' . count($changed) . ' cambios).');
    }
}

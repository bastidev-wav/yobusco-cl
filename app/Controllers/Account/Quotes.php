<?php

declare(strict_types=1);

namespace App\Controllers\Account;

use App\Controllers\BaseController;
use App\Models\ListingModel;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Cotizaciones. El solicitante compara/guarda/acepta/rechaza; el profesional envía y gestiona las suyas.
 */
class Quotes extends BaseController
{
    /** Comparador de cotizaciones de una solicitud propia. */
    public function forRequest(int $requestId): string
    {
        $user    = $this->requireUser();
        $request = service('listings')->findOwned($requestId, $user->id);
        if ($request === null || ! $request->isRequest()) {
            throw PageNotFoundException::forPageNotFound();
        }

        service('seo')->set(['title' => 'Cotizaciones recibidas', 'noindex' => true]);
        $quotes = service('quotes')->forRequest($request);

        foreach ($quotes as $q) {
            if ($q['status'] === 'sent') {
                service('quotes')->markViewed(service('quotes')->find((int) $q['id']), $user->id);
            }
        }

        $attachments = [];
        foreach ($quotes as $q) {
            $attachments[(int) $q['id']] = service('quotes')->attachments((int) $q['id']);
        }

        $reqRow = db_connect()->table('requests')->where('listing_id', $request->id)->get()->getRowArray() ?? [];

        return view('account/quotes_compare', ['request' => $request, 'quotes' => $quotes, 'attachments' => $attachments, 'requestRow' => $reqRow]);
    }

    /** Cotizaciones enviadas por mí (profesional). */
    public function sent(): string
    {
        $user = $this->requireUser();
        service('seo')->set(['title' => 'Cotizaciones enviadas', 'noindex' => true]);

        return view('account/quotes_sent', ['quotes' => service('quotes')->forProfessional($user->id), 'gate' => service('featureGate')->canSendQuote($user->id), 'canQuote' => service('permissions')->roleHas($user->role_id, 'quotes.send')]);
    }

    public function action(int $id, string $action): RedirectResponse
    {
        $user  = $this->requireUser();
        $quote = service('quotes')->find($id);
        if ($quote === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        $service = service('quotes');
        $request = service('listings')->find($quote->request_id);
        $back    = site_url('cuenta/solicitudes/' . $quote->request_id . '/cotizaciones');

        switch ($action) {
            case 'aceptar':
                $r = $service->accept($quote, $user->id);
                if (! $r['ok']) {
                    return $this->backWith('error', $r['error'], $back);
                }
                $partner = $quote->professional_id;
                $conv    = service('chat')->start($user, $partner, null);

                return redirect()->to($conv['ok'] ? site_url('cuenta/mensajes/' . $conv['conversation']->id) : $back)->with('success', '¡Cotización aceptada! Coordina los detalles por el chat; luego podrán calificarse mutuamente.');
            case 'rechazar':
                return $service->reject($quote, $user->id, (string) $this->request->getPost('reason')) ? $this->backWith('success', 'Cotización rechazada.', $back) : $this->backWith('error', 'No se pudo rechazar.', $back);
            case 'guardar':
                return $service->toggleSaved($quote, $user->id) ? $this->backWith('success', $quote->is_saved ? 'Quitaste la cotización de guardadas.' : 'Cotización guardada.', $back) : $this->backWith('error', 'No se pudo actualizar.', $back);
            case 'retirar':
                return $service->withdraw($quote, $user->id) ? $this->backWith('success', 'Retiraste tu cotización.', site_url('cuenta/cotizaciones')) : $this->backWith('error', 'No se pudo retirar.', site_url('cuenta/cotizaciones'));
        }

        unset($request);
        throw PageNotFoundException::forPageNotFound();
    }

    // ------------------------------------------------------------------
    // Profesional: enviar cotización
    // ------------------------------------------------------------------

    public function form(int $requestId): string|RedirectResponse
    {
        $user    = $this->requireUser();
        $request = service('listings')->findCard($requestId);

        if ($request === null || ! $request->isRequest() || ! service('listings')->canView($request, $user)) {
            throw PageNotFoundException::forPageNotFound();
        }
        if ($request->isOwnedBy($user->id)) {
            return redirect()->to($request->url())->with('info', 'No puedes cotizar tu propia solicitud.');
        }
        if (! service('permissions')->roleHas($user->role_id, 'quotes.send')) {
            return redirect()->to(site_url('cuenta/profesional'))->with('info', 'Activa tu perfil profesional para enviar cotizaciones.');
        }

        service('seo')->set(['title' => 'Cotizar solicitud', 'noindex' => true]);
        $existing = model(\App\Models\QuoteModel::class)->where(['request_id' => $request->id, 'professional_id' => $user->id])->first();
        $services = model(ListingModel::class, false)->where(['user_id' => $user->id, 'type' => 'SERVICE'])->whereIn('status', ['published', 'paused'])->findAll();

        return view('account/quote_form', [
            'request' => $request, 'quote' => $existing, 'services' => $services, 'gate' => service('featureGate')->canSendQuote($user->id),
            'details' => service('listingDetails')->load($request), 'attachments' => $existing ? service('quotes')->attachments($existing->id) : [],
        ]);
    }

    public function send(int $requestId): RedirectResponse
    {
        $user    = $this->requireUser();
        $request = service('listings')->find($requestId);
        if ($request === null || ! $request->isRequest()) {
            throw PageNotFoundException::forPageNotFound();
        }

        $input = $this->request->getPost() ?: [];

        // Adjuntos (máx. 5): imágenes o documentos; se validan y moderan como cualquier archivo.
        $attachmentIds = [];
        $files         = $this->request->getFileMultiple('attachments') ?: [];
        foreach (array_slice($files, 0, 5) as $file) {
            if (! $file->isValid() || $file->getSize() === 0) {
                continue;
            }
            $isImage = str_starts_with((string) $file->getMimeType(), 'image/');
            $up      = $isImage ? service('images')->upload($file, $user->id, 'quote') : service('images')->uploadFile($file, $user->id, 'quote');
            if (! $up['ok']) {
                return redirect()->back()->withInput()->with('errors', ['attachments' => $up['error'] ?? 'No pudimos subir un adjunto.']);
            }
            $attachmentIds[] = $up['asset']->id;
        }
        $input['attachments'] = $attachmentIds;

        $result = service('quotes')->send($user, $request, $input);

        if (! $result['ok']) {
            return redirect()->back()->withInput()->with('errors', $result['errors']);
        }

        return redirect()->to(site_url('cuenta/cotizaciones'))->with('success', 'Tu cotización fue enviada. Te avisaremos cuando el solicitante la revise.');
    }
}

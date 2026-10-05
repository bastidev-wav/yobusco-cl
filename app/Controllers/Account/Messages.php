<?php

declare(strict_types=1);

namespace App\Controllers\Account;

use App\Controllers\BaseController;
use CodeIgniter\Exceptions\PageNotFoundException;
use CodeIgniter\HTTP\RedirectResponse;

/**
 * Mensajería: bandeja, conversación y apertura de chats (desde una publicación o un perfil).
 */
class Messages extends BaseController
{
    public function index(): string
    {
        $user = $this->requireUser();
        service('seo')->set(['title' => 'Mensajes', 'noindex' => true]);

        return view('account/messages', ['conversations' => service('chat')->listFor($user->id, (bool) $this->request->getGet('archivados')), 'active' => null, 'archived' => (bool) $this->request->getGet('archivados')]);
    }

    public function show(int $id): string
    {
        $user = $this->requireUser();
        $chat = service('chat');
        $conv = $chat->find($id, $user->id);
        if ($conv === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        service('seo')->set(['title' => 'Conversación', 'noindex' => true]);

        $messages     = $chat->messagesAfter($conv, $user->id, 0, 200);
        $counterpart  = $chat->counterpart($conv, $user->id);
        $listing      = $conv->listing_id ? service('listings')->findCard((int) $conv->listing_id) : null;
        $other        = $conv->otherParticipantId($user->id);

        // Si hay una operación abierta o una publicación cerrable, se ofrece "marcar operación".
        return view('account/messages', [
            'conversations' => $chat->listFor($user->id), 'archived' => false,
            'active' => ['conversation' => $conv, 'messages' => $messages, 'counterpart' => $counterpart, 'listing' => $listing, 'blocked' => $chat->hasBlocked($user->id, $other), 'blockedByOther' => $chat->hasBlocked($other, $user->id)],
        ]);
    }

    /** POST: escribir a un usuario (perfil profesional, empresa, perfil público). */
    public function start(): RedirectResponse
    {
        $user = $this->requireUser();
        $to   = (int) $this->request->getPost('user_id');
        $body = trim((string) $this->request->getPost('message'));

        $result = service('chat')->start($user, $to, null);
        if (! $result['ok']) {
            return $this->backWith('error', $result['error'], site_url('cuenta/mensajes'));
        }

        if ($body !== '') {
            $sent = service('chat')->send($result['conversation'], $user, 'text', ['body' => $body]);
            if (! $sent['ok']) {
                return redirect()->to(site_url('cuenta/mensajes/' . $result['conversation']->id))->with('error', $sent['error']);
            }
        }

        return redirect()->to(site_url('cuenta/mensajes/' . $result['conversation']->id));
    }

    /** POST /publicacion/{id}/contactar: abre (o reutiliza) la conversación sobre una publicación. */
    public function contact(int $listingId): RedirectResponse
    {
        $user    = $this->requireUser();
        $listing = service('listings')->find($listingId);

        if ($listing === null || ! $listing->isPublished()) {
            return $this->backWith('error', 'La publicación no está disponible.', site_url());
        }

        $result = service('chat')->start($user, $listing->user_id, $listing);
        if (! $result['ok']) {
            return $this->backWith('error', $result['error'], $listing->url());
        }

        $body = trim((string) $this->request->getPost('message'));
        if ($body !== '') {
            $sent = service('chat')->send($result['conversation'], $user, 'text', ['body' => $body]);
            if (! $sent['ok']) {
                return redirect()->to(site_url('cuenta/mensajes/' . $result['conversation']->id))->with('error', $sent['error']);
            }
        }

        return redirect()->to(site_url('cuenta/mensajes/' . $result['conversation']->id));
    }

    public function archive(int $id): RedirectResponse
    {
        $user = $this->requireUser();
        $conv = service('chat')->find($id, $user->id);
        if ($conv === null) {
            throw PageNotFoundException::forPageNotFound();
        }

        service('chat')->archive($conv, $user->id, true);

        return $this->backWith('success', 'Conversación archivada.', site_url('cuenta/mensajes'));
    }
}

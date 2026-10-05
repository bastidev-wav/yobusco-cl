<?php

declare(strict_types=1);

namespace App\Controllers\Api;

use App\Controllers\BaseController;
use App\Libraries\Realtime\SocketToken;
use CodeIgniter\HTTP\ResponseInterface;

/**
 * API del chat (consulta de mensajes, envío, adjuntos) y pase del WebSocket. Toda llamada sobre una conversación
 * verifica que el usuario participe en ella.
 */
class Chat extends BaseController
{
    /**
     * Pase de un solo uso (60 s) para abrir el WebSocket. Con el tiempo real apagado responde 404 y el chat sigue por
     * consultas periódicas.
     */
    public function token(): ResponseInterface
    {
        $user = $this->requireUser();

        if (platform()->chatWsUrl === '') {
            return $this->jsonError('El chat en tiempo real no está activo.', 404);
        }

        return $this->json(['ok' => true, 'token' => SocketToken::make()->issue($user->id, 60), 'ttl' => 60])
            ->setHeader('Cache-Control', 'no-store');
    }

    public function messages(int $conversationId): ResponseInterface
    {
        $user = $this->requireUser();
        $conv = service('chat')->find($conversationId, $user->id);
        if ($conv === null) {
            return $this->jsonError('Conversación no encontrada.', 404);
        }

        $after = max((int) $this->request->getGet('after'), 0);

        return $this->json(['ok' => true, 'messages' => service('chat')->messagesAfter($conv, $user->id, $after)]);
    }

    public function send(int $conversationId): ResponseInterface
    {
        $user = $this->requireUser();
        $conv = service('chat')->find($conversationId, $user->id);
        if ($conv === null) {
            return $this->jsonError('Conversación no encontrada.', 404);
        }

        $in   = $this->request->getJSON(true) ?? [];
        $type = (string) ($in['type'] ?? 'text');

        $result = service('chat')->send($conv, $user, $type, $in);

        return $result['ok'] ? $this->json(['ok' => true, 'message' => $result['message']]) : $this->jsonError($result['error'] ?? 'No pudimos enviar el mensaje.');
    }

    /** Adjunta una imagen o un archivo (PDF/Word/Excel/texto) al chat. */
    public function upload(int $conversationId): ResponseInterface
    {
        $user = $this->requireUser();
        $conv = service('chat')->find($conversationId, $user->id);
        if ($conv === null) {
            return $this->jsonError('Conversación no encontrada.', 404);
        }

        $file = $this->request->getFile('file');
        if ($file === null || ! $file->isValid()) {
            return $this->jsonError('No seleccionaste ningún archivo.');
        }

        $isImage = str_starts_with((string) $file->getMimeType(), 'image/');
        $upload  = $isImage ? service('images')->upload($file, $user->id, 'chat') : service('images')->uploadFile($file, $user->id, 'chat');
        if (! $upload['ok']) {
            return $this->jsonError($upload['error'] ?? 'No pudimos subir el archivo.');
        }

        $result = service('chat')->send($conv, $user, $isImage ? 'image' : 'file', ['media_asset_id' => $upload['asset']->id]);

        return $result['ok'] ? $this->json(['ok' => true, 'message' => $result['message']]) : $this->jsonError($result['error'] ?? 'No pudimos enviar el archivo.');
    }

    public function block(int $conversationId): ResponseInterface
    {
        $user = $this->requireUser();
        $conv = service('chat')->find($conversationId, $user->id);
        if ($conv === null) {
            return $this->jsonError('Conversación no encontrada.', 404);
        }

        $other = $conv->otherParticipantId($user->id);
        $block = (bool) (($this->request->getJSON(true)['block'] ?? true));

        if ($block) {
            service('chat')->block($user->id, $other);
        } else {
            service('chat')->unblock($user->id, $other);
        }

        return $this->json(['ok' => true, 'blocked' => $block]);
    }
}

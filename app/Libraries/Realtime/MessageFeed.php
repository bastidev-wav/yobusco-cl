<?php

declare(strict_types=1);

namespace App\Libraries\Realtime;

/**
 * Detecta mensajes nuevos leyendo la tabla `messages` (por `id`), sin acoplarse al código que los crea: sirve para los
 * que entran por la web, la API o cualquier proceso, y varios servidores de tiempo real pueden convivir.
 *
 * Los ids autoincrementales pueden confirmarse fuera de orden (la transacción con el id 10 termina después de la del
 * 11). Para no perder ese mensaje, cada lectura repasa una ventana de los últimos `$lookback` ids y descarta los ya
 * entregados.
 */
final class MessageFeed
{
    private int $watermark = 0;

    /** @var array<int, true> ids ya entregados dentro de la ventana */
    private array $seen = [];

    public function __construct(private readonly int $lookback = 200)
    {
    }

    /** Empieza desde el último mensaje existente: al arrancar no se reenvía la historia. */
    public function startAtLatest(): void
    {
        $row             = db_connect()->query('SELECT COALESCE(MAX(id), 0) AS latest FROM messages')->getRowArray();
        $this->watermark = (int) ($row['latest'] ?? 0);
        $this->seen      = [];

        // Los ids que caen en la ventana de repaso ya existían: se marcan como entregados para no reenviarlos.
        foreach (db_connect()->query('SELECT id FROM messages WHERE id > ?', [max($this->watermark - $this->lookback, 0)])->getResultArray() as $existing) {
            $this->seen[(int) $existing['id']] = true;
        }
    }

    /**
     * Mensajes nuevos desde la última lectura.
     *
     * @return list<array{message_id: int, conversation_id: int, sender_id: int, users: list<int>}>
     */
    public function fetchNew(int $limit = 500): array
    {
        $rows = db_connect()->query(
            'SELECT m.id, m.conversation_id, m.sender_id, c.initiator_id, c.recipient_id FROM messages m '
            . 'JOIN conversations c ON c.id = m.conversation_id WHERE m.id > ? ORDER BY m.id ASC LIMIT ' . max($limit, $this->lookback + 1),
            [max($this->watermark - $this->lookback, 0)],
        )->getResultArray();

        $events = [];
        foreach ($rows as $row) {
            $id = (int) $row['id'];
            if (isset($this->seen[$id])) {
                continue;
            }

            $this->seen[$id] = true;
            $this->watermark = max($this->watermark, $id);
            $events[]        = [
                'message_id' => $id, 'conversation_id' => (int) $row['conversation_id'], 'sender_id' => (int) $row['sender_id'],
                'users' => [(int) $row['initiator_id'], (int) $row['recipient_id']],
            ];
        }

        $floor = $this->watermark - $this->lookback;
        foreach (array_keys($this->seen) as $id) {
            if ($id <= $floor) {
                unset($this->seen[$id]);
            }
        }

        return $events;
    }

    public function watermark(): int
    {
        return $this->watermark;
    }
}

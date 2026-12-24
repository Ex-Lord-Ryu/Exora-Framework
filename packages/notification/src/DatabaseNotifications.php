<?php

declare(strict_types=1);

namespace Exora\Notification;

use Exora\Database\DB;
use Exora\Database\Query\Builder;

/**
 * The notifications kept in the database. Everything is asked for one
 * recipient, so nobody can read or change another's.
 */
class DatabaseNotifications
{
    public const TABLE = 'notifications';

    public function store(object $notifiable, Notification $notification): void
    {
        DB::table(self::TABLE)->insert([
            'notifiable_type' => $notifiable::class,
            'notifiable_id' => $this->key($notifiable),
            'type' => $notification::class,
            'data' => json_encode($notification->toDatabase($notifiable), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'read_at' => null,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    /**
     * Newest first.
     *
     * @return list<array{id: int, type: string, data: array<mixed>, read_at: ?string, created_at: string}>
     */
    public function for(object $notifiable, bool $unreadOnly = false, int $limit = 50): array
    {
        $query = $this->query($notifiable);

        if ($unreadOnly) {
            $query->whereNull('read_at');
        }

        $rows = [];

        foreach ($query->orderBy('id', 'desc')->limit($limit)->get() as $row) {
            $row = (array) $row;
            $data = json_decode((string) $row['data'], true);
            $rows[] = [
                'id' => (int) $row['id'],
                'type' => (string) $row['type'],
                'data' => is_array($data) ? $data : [],
                'read_at' => $row['read_at'] === null ? null : (string) $row['read_at'],
                'created_at' => (string) $row['created_at'],
            ];
        }

        return $rows;
    }

    public function unreadCount(object $notifiable): int
    {
        return (int) $this->query($notifiable)->whereNull('read_at')->count();
    }

    /**
     * One, or with no id all of this recipient's.
     */
    public function markAsRead(object $notifiable, ?int $id = null): void
    {
        $query = $this->query($notifiable)->whereNull('read_at');

        if ($id !== null) {
            $query->where('id', '=', $id);
        }

        $query->update(['read_at' => date('Y-m-d H:i:s')]);
    }

    private function query(object $notifiable): Builder
    {
        return DB::table(self::TABLE)
            ->where('notifiable_type', '=', $notifiable::class)
            ->where('notifiable_id', '=', $this->key($notifiable));
    }

    private function key(object $notifiable): string
    {
        $key = match (true) {
            method_exists($notifiable, 'getAuthIdentifier') => $notifiable->getAuthIdentifier(),
            method_exists($notifiable, 'getKey') => $notifiable->getKey(),
            default => $notifiable->id ?? null,
        };

        if (!is_int($key) && !is_string($key)) {
            throw new NotificationException($notifiable::class . ' has no id.');
        }

        return (string) $key;
    }
}

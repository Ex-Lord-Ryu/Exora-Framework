<?php

declare(strict_types=1);

namespace Exora\Notification;

use Exora\Database\Orm\Model;
use Exora\Queue\Job;

class SendNotification extends Job
{
    /**
     * A model is kept as class and key, not as a copy of its row: the jobs
     * table must not hold password hashes, and the row may change meanwhile.
     *
     * @param class-string<Model>|null $model
     */
    public function __construct(
        public ?string $model,
        public int|string|null $key,
        public ?object $recipient,
        public Notification $notification,
        public string $channel,
    ) {
        $this->backoff = 60;
    }

    public static function for(object $notifiable, Notification $notification, string $channel): self
    {
        return $notifiable instanceof Model && $notifiable->getKey() !== null
            ? new self($notifiable::class, $notifiable->getKey(), null, $notification, $channel)
            : new self(null, null, $notifiable, $notification, $channel);
    }

    public function handle(): void
    {
        $notifiable = $this->model === null ? $this->recipient : $this->model::find((string) $this->key);

        // Deleted since: there is no one to tell.
        if ($notifiable !== null) {
            Notify::deliver($notifiable, $this->notification, $this->channel);
        }
    }
}

<?php

namespace App\ValiantShade\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * A message in the bell menu of the Valiant Shade panel (database channel only).
 * The text is stored already translated, in the language the site was in when it was sent.
 */
class GuildNotification extends Notification
{
    use Queueable;

    public function __construct(
        public string $title,
        public string $message,
        public ?string $url = null,
        public string $icon = 'tabler-bell',
        public string $color = 'primary',
        public ?string $category = null,
    ) {}

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(object $notifiable): array
    {
        return [
            'title' => $this->title,
            'message' => $this->message,
            'url' => $this->url,
            'icon' => $this->icon,
            'color' => $this->color,
            'category' => $this->category,
        ];
    }
}

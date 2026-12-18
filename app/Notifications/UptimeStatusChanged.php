<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** Sent to a product owner when uptime monitoring sees their website go down or recover. */
class UptimeStatusChanged extends DirectoryNotification
{
    public function __construct(
        public readonly int $productId,
        public readonly string $productName,
        public readonly string $slug,
        public readonly string $status,
    ) {}

    public static function type(): string
    {
        return 'uptime_alert';
    }

    private function headline(): string
    {
        $name = self::plain($this->productName);

        return $this->status === 'down'
            ? "\"{$name}\" looks down: our uptime checks could not reach the website."
            : "\"{$name}\" is back up.";
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->status === 'down' ? 'Your website is down' : 'Your website is back up')
            ->line($this->headline())
            ->action('Open uptime monitoring', url('/owner/uptime'));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'uptime_alert',
            'message' => $this->headline(),
            'product_id' => $this->productId,
            'status' => $this->status,
            'url' => '/owner/uptime',
        ];
    }
}

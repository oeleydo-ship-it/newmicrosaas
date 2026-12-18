<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** A scheduled SEO audit found the listing's website score dropped noticeably. */
class SeoScoreDropped extends DirectoryNotification
{
    public function __construct(
        public readonly int $productId,
        public readonly string $productName,
        public readonly int $from,
        public readonly int $to,
    ) {}

    public static function type(): string
    {
        return 'seo_alert';
    }

    private function headline(): string
    {
        return 'The SEO score of "'.self::plain($this->productName)."\" dropped from {$this->from} to {$this->to}.";
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your SEO score dropped')
            ->line($this->headline())
            ->action('See what changed', url('/owner/seo'));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['kind' => 'seo_alert', 'message' => $this->headline(), 'product_id' => $this->productId, 'url' => '/owner/seo'];
    }
}

<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** To the owner of a product (products.owner_id) when someone reviews it. Dedupe subject: review:{id}. */
class ReviewReceived extends DirectoryNotification
{
    public function __construct(public readonly int $reviewId, public readonly int $productId, public readonly string $productName, public readonly string $slug, public readonly int $rating) {}

    public static function type(): string
    {
        return 'review_received';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('New review on '.self::plain($this->productName))
            ->line('Your product "'.self::plain($this->productName).'" received a new '.$this->rating.'-star review.')
            ->action('Read and respond', url('/products/'.$this->slug.'#reviews'));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'review_received',
            'message' => 'New '.$this->rating.'-star review on "'.self::plain($this->productName).'".',
            'product_id' => $this->productId,
            'review_id' => $this->reviewId,
            'url' => '/products/'.$this->slug.'#reviews',
        ];
    }
}

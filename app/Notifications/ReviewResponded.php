<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** To a review's author the first time the product owner responds to it. Dedupe subject: review:{id}. */
class ReviewResponded extends DirectoryNotification
{
    public function __construct(public readonly int $reviewId, public readonly int $productId, public readonly string $productName, public readonly string $slug) {}

    public static function type(): string
    {
        return 'review_response';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('The owner of '.self::plain($this->productName).' responded to your review')
            ->line('The owner of "'.self::plain($this->productName).'" responded to your review.')
            ->action('See the response', url('/products/'.$this->slug.'#reviews'));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'review_response',
            'message' => 'The owner of "'.self::plain($this->productName).'" responded to your review.',
            'product_id' => $this->productId,
            'review_id' => $this->reviewId,
            'url' => '/products/'.$this->slug.'#reviews',
        ];
    }
}

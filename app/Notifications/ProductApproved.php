<?php

namespace App\Notifications;

use App\Domain\Catalog\Models\Product;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent exactly once when a moderator approves the user's submission (database + mail, queued after commit). */
class ProductApproved extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(public readonly int $productId, public readonly string $productName, public readonly string $slug) {}

    public static function for(Product $product): self
    {
        return new self($product->id, $product->name, $product->slug);
    }

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your listing is live')
            ->greeting('Good news!')
            ->line('Your product "'.self::plain($this->productName).'" was approved and is now listed in the directory.')
            ->action('View your listing', url('/products/'.$this->slug));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'product_approved',
            'message' => 'Your product "'.self::plain($this->productName).'" was approved and is now listed.',
            'product_id' => $this->productId,
            'url' => '/products/'.$this->slug,
        ];
    }

    /** User-supplied names go into markdown mail text: drop markup characters. */
    public static function plain(string $text): string
    {
        return trim((string) preg_replace('/[<>\[\]()`*_#|\\\\]/', '', strip_tags($text)));
    }
}

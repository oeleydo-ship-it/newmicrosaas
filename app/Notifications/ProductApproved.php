<?php

namespace App\Notifications;

use App\Domain\Catalog\Models\Product;
use Illuminate\Notifications\Messages\MailMessage;

/** Sent once when a moderator approves the user's submission (in-app always, mail per preference, queued after commit). */
class ProductApproved extends DirectoryNotification
{
    public function __construct(public readonly int $productId, public readonly string $productName, public readonly string $slug) {}

    public static function type(): string
    {
        return 'product_approved';
    }

    public static function for(Product $product): self
    {
        return new self($product->id, $product->name, $product->slug);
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
}

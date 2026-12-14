<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** Sent once when a moderator rejects the user's submission (in-app always, mail per preference, queued after commit). */
class ProductRejected extends DirectoryNotification
{
    public function __construct(public readonly int $submissionId, public readonly string $productName, public readonly string $reason) {}

    public static function type(): string
    {
        return 'product_rejected';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your submission was not accepted')
            ->line('Your product "'.self::plain($this->productName).'" was not accepted.')
            ->line('Reason from the moderator: '.self::plain($this->reason))
            ->action('View your submissions', url('/dashboard/submissions'));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'product_rejected',
            'message' => 'Your product "'.self::plain($this->productName).'" was not accepted.',
            'reason' => $this->reason,
            'submission_id' => $this->submissionId,
            'url' => '/dashboard/submissions',
        ];
    }
}

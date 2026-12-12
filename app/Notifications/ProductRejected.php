<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Sent exactly once when a moderator rejects the user's submission (database + mail, queued after commit). */
class ProductRejected extends Notification implements ShouldQueueAfterCommit
{
    use Queueable;

    public function __construct(public readonly int $submissionId, public readonly string $productName, public readonly string $reason) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail', 'database'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('Your submission was not accepted')
            ->line('Your product "'.ProductApproved::plain($this->productName).'" was not accepted.')
            ->line('Reason from the moderator: '.ProductApproved::plain($this->reason))
            ->action('View your submissions', url('/dashboard/submissions'));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'kind' => 'product_rejected',
            'message' => 'Your product "'.ProductApproved::plain($this->productName).'" was not accepted.',
            'reason' => $this->reason,
            'submission_id' => $this->submissionId,
            'url' => '/dashboard/submissions',
        ];
    }
}

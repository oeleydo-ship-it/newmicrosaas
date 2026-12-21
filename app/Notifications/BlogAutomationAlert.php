<?php

namespace App\Notifications;

use Illuminate\Notifications\Messages\MailMessage;

/** Tells the Super Admins that the unattended blog needs them. Sent directly, because the queue may be the problem. */
class BlogAutomationAlert extends DirectoryNotification
{
    public function __construct(public readonly string $title, public readonly string $text) {}

    public static function type(): string
    {
        return 'blog_automation';
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->error()->subject('Blog automation: '.$this->title)->line(self::plain($this->text))->action('Open blog automation', url('/admin/blog/automation'));
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return ['kind' => 'blog_automation', 'message' => "Blog automation: {$this->title}. {$this->text}", 'url' => '/admin/blog/automation'];
    }
}

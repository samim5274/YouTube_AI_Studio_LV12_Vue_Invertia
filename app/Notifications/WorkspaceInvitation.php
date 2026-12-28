<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeEncrypted;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/** Encrypted on the queue, because the payload carries a usable invitation token. */
class WorkspaceInvitation extends Notification implements ShouldBeEncrypted, ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $workspace, public readonly string $inviter, public readonly string $token) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject("Join {$this->workspace}")
            ->line("{$this->inviter} invited you to the {$this->workspace} workspace.")
            ->action('Accept invitation', route('invitations.show', $this->token))
            ->line('The link works for 7 days, for this email address only.');
    }
}

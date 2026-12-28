<?php

declare(strict_types=1);

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class SecurityAlert extends Notification implements ShouldQueue
{
    use Queueable;

    public function __construct(public readonly string $headline, public readonly ?string $ip = null) {}

    /** @return list<string> */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        return (new MailMessage)->subject('Security notice: '.$this->headline)->line($this->headline.'.')
            ->line('IP address: '.($this->ip ?? 'unknown'))
            ->line('If this was not you, reset your password and sign out other sessions.');
    }
}

<?php

namespace App\Notifications;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

class OrganizationMemberActivationNotification extends Notification implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    /** @var list<int> */
    public array $backoff = [60, 300, 900];

    public function __construct(
        public readonly string $token,
        public readonly string $organizationName,
        public readonly string $roleLabel,
    ) {
        $this->afterCommit();
        $this->onQueue('emails');
    }

    /**
     * @return list<string>
     */
    public function via(object $notifiable): array
    {
        return ['mail'];
    }

    public function toMail(object $notifiable): MailMessage
    {
        $email = method_exists($notifiable, 'getEmailForPasswordReset')
            ? (string) $notifiable->getEmailForPasswordReset()
            : (string) ($notifiable->email ?? '');

        $activationUrl = rtrim((string) config('mangroscan.web_url'), '/')
            .'/activate-account?token='.rawurlencode($this->token)
            .'&email='.rawurlencode($email);

        $firstName = trim((string) ($notifiable->first_name ?? ''));
        $greeting = $firstName !== '' ? "Hello {$firstName}," : 'Hello,';

        return (new MailMessage)
            ->subject("Activate your MangroScan account — {$this->organizationName}")
            ->greeting($greeting)
            ->line("Your organization ({$this->organizationName}) has been approved on MangroScan, and your account has been provisioned as {$this->roleLabel}.")
            ->line('Confirm your email address and create your password using the button below to activate your workspace access.')
            ->action('Confirm Email & Set Password', $activationUrl)
            ->line('This activation link will expire in 72 hours.')
            ->line('If you did not expect this invitation, you can safely ignore this email.');
    }
}

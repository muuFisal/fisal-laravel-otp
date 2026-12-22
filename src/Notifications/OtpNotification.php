<?php

namespace Fisal\Otp\Notifications;

use Fisal\Otp\Support\Purpose;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;

/**
 * Extend it to change the content or add channels, then set otp.defaults.notification.
 * When queueing it, implement ShouldBeEncrypted next to ShouldQueue: the payload holds the plain code.
 */
class OtpNotification extends Notification
{
    use Queueable;

    public function __construct(
        public readonly string $token,
        public readonly string $purpose,
        public readonly int $validity,
    ) {
    }

    public function via(mixed $notifiable): array
    {
        return (array) Purpose::settings($this->purpose)['channels'];
    }

    public function toMail(mixed $notifiable): MailMessage
    {
        return (new MailMessage())
            ->subject((string) trans('otp::otp.mail.subject'))
            ->line((string) trans('otp::otp.mail.code', ['code' => $this->token]))
            ->line((string) trans('otp::otp.mail.expiry', ['minutes' => $this->validity]))
            ->line((string) trans('otp::otp.mail.ignore'));
    }
}

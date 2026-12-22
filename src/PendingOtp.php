<?php

namespace Fisal\Otp;

use Fisal\Otp\Events\OtpSent;
use Fisal\Otp\Exceptions\OtpThrottledException;
use Fisal\Otp\Support\Digits;
use Fisal\Otp\Support\Purpose;
use Fisal\Otp\Support\SendLimiter;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

/** One identifier and purpose, using the settings of that purpose from config/otp.php. */
class PendingOtp
{
    private bool $throttled = false;

    /** @internal Use Otp::for(). */
    public function __construct(
        protected readonly Otp $otp,
        protected readonly string $identifier,
        protected readonly string $purpose,
    ) {
    }

    /**
     * Count one send now. Call it before looking an account up, so a 429 never reveals whether it exists.
     * The next generate() or send() on this instance is then not counted again.
     *
     * @throws OtpThrottledException
     */
    public function throttle(): static
    {
        $this->countSend();
        $this->throttled = true;

        return $this;
    }

    /**
     * Create a code and return it, for when you deliver it yourself.
     *
     * @throws OtpThrottledException
     */
    public function generate(): OtpResult
    {
        if (! $this->throttled) {
            $this->countSend();
        }

        $this->throttled = false;
        $settings = Purpose::settings($this->purpose);

        return $this->otp->generate(
            $this->identifier,
            $settings['type'],
            (int) $settings['length'],
            (int) $settings['validity'],
            $this->purpose
        );
    }

    /**
     * Create a code and send it through Laravel notifications. The returned result does not contain the code.
     *
     * @param mixed $notifiable Anything Notification::send() accepts. Optional when the identifier is an email.
     *
     * @throws OtpThrottledException
     */
    public function send(mixed $notifiable = null): OtpResult
    {
        if ($notifiable === null) {
            if (! filter_var($this->identifier, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Pass a notifiable to send(): the OTP identifier is not an email address.');
            }

            $notifiable = Notification::route('mail', $this->identifier);
        }

        $this->deliver($notifiable, (string) $this->generate()->token);

        return new OtpResult(true, 'OTP sent');
    }

    /** Verify a code and consume it on success. */
    public function verify(string $code): OtpResult
    {
        return $this->otp->validate($this->identifier, $this->clean($code), $this->purpose);
    }

    /** Verify a code without consuming it. Wrong codes still count towards the attempts limit. */
    public function check(string $code): OtpResult
    {
        return $this->otp->check($this->identifier, $this->clean($code), $this->purpose);
    }

    protected function countSend(): void
    {
        SendLimiter::hit($this->identifier, $this->purpose, Purpose::settings($this->purpose)['throttle']);
    }

    protected function deliver(mixed $notifiable, string $token): void
    {
        $settings = Purpose::settings($this->purpose);

        Notification::send($notifiable, new $settings['notification']($token, $this->purpose, (int) $settings['validity']));
        Event::dispatch(new OtpSent($this->identifier, $this->purpose));
    }

    private function clean(string $code): string
    {
        return Digits::toAscii(trim($code));
    }
}

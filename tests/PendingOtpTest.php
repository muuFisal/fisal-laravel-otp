<?php

namespace Fisal\Otp\Tests;

use Carbon\Carbon;
use Fisal\Otp\Events\OtpSent;
use Fisal\Otp\Exceptions\OtpThrottledException;
use Fisal\Otp\Facades\Otp;
use Fisal\Otp\Models\Otp as OtpModel;
use Fisal\Otp\Notifications\OtpNotification;
use Fisal\Otp\OtpFailure;
use Fisal\Otp\Support\PhoneNormalizer;
use Fisal\Otp\Tests\Fixtures\Purpose;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use InvalidArgumentException;

class PendingOtpTest extends TestCase
{
    public function test_send_delivers_the_code_and_does_not_return_it(): void
    {
        Notification::fake();
        Event::fake([OtpSent::class]);

        $result = Otp::for('user@example.com', Purpose::Login)->send();

        $this->assertTrue($result->status);
        $this->assertNull($result->token);
        $token = $this->sentToken('user@example.com');
        $this->assertMatchesRegularExpression('/^[0-9]{6}$/', $token);
        Event::assertDispatched(OtpSent::class, fn ($e) => $e->identifier === 'user@example.com' && $e->purpose === 'login');
        $this->assertTrue(Otp::for('user@example.com', Purpose::Login)->verify($token)->status);
        $this->assertSame(OtpFailure::NotFound, Otp::for('user@example.com', Purpose::Login)->verify($token)->reason);
    }

    public function test_send_accepts_a_notifiable(): void
    {
        Notification::fake();
        $notifiable = Notification::route('mail', 'other@example.com');

        Otp::for('user-15')->send($notifiable);

        Notification::assertSentTo($notifiable, OtpNotification::class);
    }

    public function test_send_without_a_notifiable_needs_an_email_identifier(): void
    {
        try {
            Otp::for('201001234567')->send();
            $this->fail('Expected an InvalidArgumentException.');
        } catch (InvalidArgumentException $e) {
            $this->assertSame(0, OtpModel::query()->count());
        }
    }

    public function test_purpose_settings_override_the_defaults(): void
    {
        config()->set('otp.purposes', ['invitation' => [
            'type' => 'alpha_numeric',
            'length' => 10,
            'validity' => 2880,
            'max_attempts' => 1,
        ]]);

        $token = Otp::for('user', Purpose::Invitation)->generate()->token;

        $this->assertSame(10, strlen($token));
        $this->assertSame(2880, OtpModel::query()->first()->validity);
        $this->assertSame(OtpFailure::Locked, Otp::for('user', Purpose::Invitation)->verify('wrong-code')->reason);
        $this->assertSame(6, strlen(Otp::for('user')->generate()->token));
    }

    public function test_check_does_not_consume(): void
    {
        $token = Otp::for('user')->generate()->token;

        $this->assertTrue(Otp::for('user')->check($token)->status);
        $this->assertTrue(Otp::for('user')->verify($token)->status);
    }

    public function test_emails_are_normalized_but_other_identifiers_stay_distinct(): void
    {
        $token = Otp::for(' User@Example.com ')->generate()->token;
        $this->assertTrue(Otp::for('user@example.COM')->verify($token)->status);

        $token = Otp::for('00123456')->generate()->token;
        $this->assertFalse(Otp::for('123456')->check($token)->status);
        $this->assertTrue(Otp::for('00123456')->check($token)->status);
    }

    public function test_phone_normalizer_is_opt_in(): void
    {
        config()->set('otp.normalizer', PhoneNormalizer::class);

        $token = Otp::for('+20 (100) 123-4567')->generate()->token;

        $this->assertTrue(Otp::for('00201001234567')->check($token)->status);
        $this->assertTrue(Otp::for('٢٠١٠٠١٢٣٤٥٦٧')->check($token)->status);
        $this->assertSame('user@example.com', (new PhoneNormalizer())->normalize('User@example.com'));
        $this->assertSame('user-15', (new PhoneNormalizer())->normalize('user-15'));
    }

    public function test_codes_typed_with_arabic_digits_or_spaces_are_accepted(): void
    {
        $token = Otp::for('user')->generate()->token;
        $arabic = strtr($token, array_combine(range(0, 9), ['٠', '١', '٢', '٣', '٤', '٥', '٦', '٧', '٨', '٩']));

        $this->assertTrue(Otp::for('user')->check(' ' . $arabic . ' ')->status);
    }

    public function test_cooldown_blocks_a_second_send_and_keeps_the_first_code(): void
    {
        $token = Otp::for('user')->generate()->token;

        try {
            Otp::for('user')->generate();
            $this->fail('Expected to be throttled.');
        } catch (OtpThrottledException $e) {
            $this->assertSame(429, $e->getStatusCode());
            $this->assertGreaterThan(0, $e->retryAfter);
            $this->assertSame($e->retryAfter, $e->getHeaders()['Retry-After']);
        }

        $this->assertTrue(Otp::for('user')->check($token)->status);
        Otp::for('user', 'other-purpose')->generate();
        Otp::for('someone-else')->generate();

        Carbon::setTestNow(Carbon::now()->addSeconds(61));
        $this->assertTrue(Otp::for('user')->generate()->status);
    }

    public function test_hourly_limit_is_enforced(): void
    {
        config()->set('otp.defaults.throttle', ['cooldown' => 0, 'per_hour' => 2]);
        Otp::for('user')->generate();
        Otp::for('user')->generate();

        $this->expectException(OtpThrottledException::class);
        Otp::for('user')->generate();
    }

    public function test_one_client_cannot_lock_out_another_but_the_total_is_capped(): void
    {
        config()->set('otp.defaults.throttle', ['cooldown' => 0, 'per_hour' => 1, 'per_day_all_clients' => 2]);

        $this->fromIp('203.0.113.1');
        Otp::for('user')->generate();
        $this->assertThrottled();

        $this->fromIp('203.0.113.2');
        Otp::for('user')->generate();

        $this->fromIp('203.0.113.3');
        $this->assertThrottled();
    }

    public function test_an_ipv6_network_counts_as_one_client(): void
    {
        config()->set('otp.defaults.throttle', ['cooldown' => 0, 'per_hour' => 1]);

        $this->fromIp('2001:db8:1:1::1');
        Otp::for('user')->generate();
        $this->fromIp('2001:db8:1:1:ffff::2');
        $this->assertThrottled();
        $this->fromIp('2001:db8:1:2::1');
        $this->assertTrue(Otp::for('user')->generate()->status);
    }

    public function test_throttle_can_run_before_the_account_lookup_without_counting_twice(): void
    {
        $pending = Otp::for('user')->throttle();
        $this->assertTrue($pending->generate()->status);

        $this->expectException(OtpThrottledException::class);
        $pending->generate();
    }

    public function test_throttling_can_be_disabled(): void
    {
        config()->set('otp.purposes', ['login' => ['throttle' => false]]);

        for ($i = 0; $i < 20; $i++) {
            $this->assertTrue(Otp::for('user', 'login')->generate()->status);
        }
    }

    public function test_the_mail_is_localized(): void
    {
        app()->setLocale('ar');
        $mail = (new OtpNotification('123456', 'login', 10))->toMail(new AnonymousNotifiable());

        $this->assertSame(trans('otp::otp.mail.subject', [], 'ar'), $mail->subject);
        $this->assertStringContainsString('123456', implode(' ', $mail->introLines));
        $this->assertStringContainsString('10', implode(' ', $mail->introLines));
        $this->assertStringContainsString('<html', (string) $mail->render());
    }

    public function test_a_custom_notification_and_channels_can_be_configured(): void
    {
        config()->set('otp.defaults.channels', ['mail', 'custom']);
        config()->set('otp.defaults.notification', Fixtures\CustomNotification::class);
        Notification::fake();
        $notifiable = Notification::route('mail', 'user@example.com')->route('custom', 'x');

        Otp::for('user')->send($notifiable);

        Notification::assertSentTo($notifiable, Fixtures\CustomNotification::class, fn ($n, $channels) => $channels === ['mail', 'custom']);
    }

    private function fromIp(string $ip): void
    {
        request()->server->set('REMOTE_ADDR', $ip);
    }

    private function assertThrottled(): void
    {
        try {
            Otp::for('user')->generate();
        } catch (OtpThrottledException $e) {
            $this->addToAssertionCount(1);

            return;
        }

        $this->fail('Expected to be throttled.');
    }

    private function sentToken(string $email): string
    {
        $token = '';
        Notification::assertSentTo(
            new AnonymousNotifiable(),
            OtpNotification::class,
            function (OtpNotification $notification, array $channels, object $notifiable) use (&$token, $email) {
                $token = $notification->token;

                return $notifiable->routes['mail'] === $email;
            }
        );

        return $token;
    }
}

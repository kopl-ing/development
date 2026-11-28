<?php

declare(strict_types=1);

namespace Kopling\AuthEmailPassword;

use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Facades\URL;
use Kopling\Core\People\Person;

class VerifyEmailNotification extends Notification
{
    public const EXPIRE_MINUTES = 60;

    /**
     * @param  string|null  $intended  A path on this site to return to after confirming and logging in, often opened in another browser than the one that signed up.
     */
    public function __construct(
        public readonly ?string $intended = null,
    ) {
    }

    /**
     * The page the visitor was on their way to (`url.intended`), as a path on this site, or null.
     */
    public static function intendedPath(): ?string
    {
        $url = session('url.intended');
        if (! is_string($url)) {
            return null;
        }

        $parts = parse_url($url);
        if ($parts === false || (isset($parts['host']) && $parts['host'] !== parse_url(url('/'), PHP_URL_HOST))) {
            return null;
        }
        $path = ($parts['path'] ?? '/').(isset($parts['query']) ? '?'.$parts['query'] : '');

        return self::isLocalPath($path) ? $path : null;
    }

    public static function isLocalPath(mixed $path): bool
    {
        return is_string($path)
            && str_starts_with($path, '/')
            && ! str_starts_with($path, '//')
            && ! str_contains($path, '\\')
            && strlen($path) <= 2000;
    }

    /**
     * @return array<int, string>
     */
    public function via(Person $person): array
    {
        return ['mail'];
    }

    public function toMail(Person $person): MailMessage
    {
        return (new MailMessage())
            ->subject(__('kopling-auth-email-password::messages.verify_mail_subject'))
            ->line(__('kopling-auth-email-password::messages.verify_mail_intro'))
            ->action(__('kopling-auth-email-password::messages.verify_mail_action'), $this->url($person))
            ->line(__('kopling-auth-email-password::messages.mail_link_expiry', ['minutes' => self::EXPIRE_MINUTES]))
            ->line(__('kopling-auth-email-password::messages.verify_mail_ignore'));
    }

    public function url(Person $person): string
    {
        return URL::temporarySignedRoute(
            'kopling-core::community/verification.verify',
            now()->addMinutes(self::EXPIRE_MINUTES),
            array_filter(['id' => $person->id, 'hash' => sha1((string) $person->email), 'intended' => $this->intended]),
        );
    }
}

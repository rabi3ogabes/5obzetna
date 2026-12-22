<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Outgoing email (SMTP) settings saved from the admin, so the site can send mail without
 * editing .env on the server. While "mail_enabled" is off the .env MAIL_* values are used.
 *
 * The SMTP password is stored encrypted with APP_KEY under a "secret_*" key: it is never
 * cached, never shared with views and never sent back to the browser.
 */
class MailSettings
{
    public const ENCRYPTIONS = [
        'ssl' => 'SSL/TLS (usually port 465)',
        'starttls' => 'STARTTLS (usually port 587)',
    ];

    public const DEFAULTS = [
        'mail_enabled' => '0',
        'mail_host' => '',
        'mail_port' => '465',
        'mail_encryption' => 'ssl',
        'mail_username' => '',
        'mail_from_address' => '',
        'mail_from_name' => '',
    ];

    private const PASSWORD_KEY = Setting::SECRET_PREFIX.'mail_password';

    public static function get(string $key): string
    {
        return (string) Setting::get($key, self::DEFAULTS[$key] ?? '');
    }

    /** @return array<string, string> every non-secret mail option */
    public static function all(): array
    {
        $values = [];
        foreach (self::DEFAULTS as $key => $default) {
            $values[$key] = self::get($key);
        }

        return $values;
    }

    /** True when the admin turned the saved SMTP settings on and they are complete enough to use. */
    public static function active(): bool
    {
        return self::get('mail_enabled') === '1' && self::get('mail_host') !== '';
    }

    /** The decrypted SMTP password, or null if none is saved (or APP_KEY changed since). */
    public static function password(): ?string
    {
        $stored = Setting::query()->whereKey(self::PASSWORD_KEY)->value('value');
        if (! $stored) {
            return null;
        }

        try {
            return Crypt::decryptString($stored);
        } catch (DecryptException) {
            return null;
        }
    }

    public static function hasPassword(): bool
    {
        return self::password() !== null;
    }

    public static function putPassword(?string $value): void
    {
        if ($value === null || $value === '') {
            Setting::query()->whereKey(self::PASSWORD_KEY)->delete();

            return;
        }
        Setting::query()->updateOrCreate(['key' => self::PASSWORD_KEY], ['value' => Crypt::encryptString($value)]);
    }

    /**
     * Point Laravel's SMTP mailer at the saved settings. Called when the mail manager is first
     * resolved, so pages that send no mail never read the password.
     */
    public static function apply(): void
    {
        if (! self::active()) {
            return;
        }

        $s = self::all();
        config([
            'mail.default' => 'smtp',
            'mail.mailers.smtp.scheme' => $s['mail_encryption'] === 'ssl' ? 'smtps' : 'smtp',
            'mail.mailers.smtp.url' => null,
            'mail.mailers.smtp.host' => $s['mail_host'],
            'mail.mailers.smtp.port' => (int) $s['mail_port'],
            'mail.mailers.smtp.username' => $s['mail_username'] ?: null,
            'mail.mailers.smtp.password' => self::password(),
        ]);

        if ($s['mail_from_address'] !== '') {
            config(['mail.from.address' => $s['mail_from_address']]);
        }
        if ($s['mail_from_name'] !== '') {
            config(['mail.from.name' => $s['mail_from_name']]);
        }
    }
}

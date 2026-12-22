<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

/**
 * Settings for AI content generation (Claude for text, Nano Banana / Higgsfield for images).
 *
 * Plain options live in the settings table like every other setting. API keys are stored
 * encrypted with APP_KEY under "secret_*" keys, are never cached, never shared with views
 * and never sent back to the browser: the admin only ever sees the last 4 characters.
 */
class AiSettings
{
    /** Models offered in the admin. The first one is the default. */
    public const CLAUDE_MODELS = [
        'claude-opus-5-6' => 'Claude Opus 5.6 — best quality (default)',
        'claude-sonnet-5-6' => 'Claude Sonnet 5.6 — faster, about half the price',
        'claude-haiku-5-5' => 'Claude Haiku 5.5 — fastest and cheapest',
    ];

    public const EFFORTS = ['low' => 'Low (fast, cheapest)', 'medium' => 'Medium (recommended)', 'high' => 'High (most thorough)'];

    public const IMAGE_PROVIDERS = ['nano_banana' => 'Nano Banana (Google Gemini API)', 'higgsfield' => 'Higgsfield API'];

    /** Suggestions shown in the Nano Banana model field; any Gemini image model ID can be typed in. */
    public const NANO_BANANA_MODELS = [
        'gemini-3-pro-image-preview' => 'Nano Banana Pro',
        'gemini-2.5-flash-image' => 'Nano Banana',
    ];

    public const DEFAULTS = [
        'ai_text_enabled' => '1',
        'ai_claude_model' => 'claude-opus-5-6',
        'ai_claude_effort' => 'medium',
        'ai_writing_instructions' => 'اكتب بالعربية الفصحى المبسطة، بأسلوب جذاب وواضح لجمهور تونسي وعربي، دون حرق أحداث العمل.',
        'ai_image_enabled' => '1',
        'ai_image_provider' => 'nano_banana',
        'ai_nano_banana_model' => 'gemini-3-pro-image-preview',
        'ai_higgsfield_model' => 'bytedance/seedream/v4/text-to-image',
        'ai_higgsfield_arguments' => '{"resolution": "2K"}',
        'ai_image_style' => 'Cinematic key art, dramatic lighting, rich colours, high detail. No text, no letters, no logos, no watermark.',
    ];

    /** Secret name => [settings key, env fallback config key]. */
    private const SECRETS = [
        'claude_key' => ['secret_claude_key', 'services.anthropic.key'],
        'gemini_key' => ['secret_gemini_key', 'services.gemini.key'],
        'higgsfield_key' => ['secret_higgsfield_key', 'services.higgsfield.key'],
        'higgsfield_secret' => ['secret_higgsfield_secret', 'services.higgsfield.secret'],
    ];

    public static function get(string $key): string
    {
        return (string) Setting::get($key, self::DEFAULTS[$key] ?? '');
    }

    public static function enabled(string $key): bool
    {
        return self::get($key) === '1';
    }

    /** @return array<string, string> every non-secret AI option */
    public static function all(): array
    {
        $values = [];
        foreach (self::DEFAULTS as $key => $default) {
            $values[$key] = self::get($key);
        }

        return $values;
    }

    /** The decrypted secret, falling back to .env. Null if none is configured. */
    public static function secret(string $name): ?string
    {
        [$key, $env] = self::SECRETS[$name];
        $stored = Setting::query()->whereKey($key)->value('value');

        if ($stored) {
            try {
                return Crypt::decryptString($stored);
            } catch (DecryptException) {
                // APP_KEY changed since the key was saved: treat it as missing so the admin re-enters it.
            }
        }

        return config($env) ?: null;
    }

    /** Where the secret comes from, for the settings screen: "saved", "env" or null. */
    public static function secretSource(string $name): ?string
    {
        [$key, $env] = self::SECRETS[$name];
        $stored = Setting::query()->whereKey($key)->value('value');
        if ($stored) {
            try {
                Crypt::decryptString($stored);

                return 'saved';
            } catch (DecryptException) {
            }
        }

        return config($env) ? 'env' : null;
    }

    /** "••••abcd" for display, never the whole key. */
    public static function hint(string $name): ?string
    {
        $value = self::secret($name);

        return $value ? '••••'.substr($value, -4) : null;
    }

    public static function putSecret(string $name, ?string $value): void
    {
        [$key] = self::SECRETS[$name];
        if ($value === null || $value === '') {
            Setting::query()->whereKey($key)->delete();

            return;
        }
        Setting::query()->updateOrCreate(['key' => $key], ['value' => Crypt::encryptString($value)]);
    }

    /** @return list<string> */
    public static function secretNames(): array
    {
        return array_keys(self::SECRETS);
    }
}

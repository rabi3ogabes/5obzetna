<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Throwable;

class Setting extends Model
{
    protected $primaryKey = 'key';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = ['key', 'value'];

    public const CACHE_KEY = 'site_settings';

    /** Defaults used until the admin saves the settings page. */
    public const DEFAULTS = [
        'site_name' => 'Cinema',
        'site_tagline' => 'شاهد أحدث الأفلام والمسلسلات',
        'site_description' => 'موقع لمشاهدة الأفلام والمسلسلات والبرامج التلفزيونية مجانا وبجودة عالية.',
        'site_keywords' => 'أفلام, مسلسلات, برامج, مشاهدة اونلاين',
        'contact_email' => '',
        'logo' => '',
        'og_image' => '',
        'google_analytics_id' => '',
        'google_site_verification' => '',
        'bing_site_verification' => '',
        'facebook_url' => '',
        'instagram_url' => '',
        'youtube_url' => '',
        'tiktok_url' => '',
        'x_url' => '',
        'allowed_embed_hosts' => "www.youtube.com\nyoutube.com\nwww.youtube-nocookie.com\nplayer.vimeo.com\nwww.dailymotion.com\nok.ru",
        'subscribe_popup' => '1',
        'footer_text' => '',
    ];

    public static function allCached(): array
    {
        try {
            $stored = Cache::rememberForever(self::CACHE_KEY, fn () => static::query()->pluck('value', 'key')->all());
        } catch (Throwable) {
            $stored = []; // DB not migrated yet
        }

        return array_merge(self::DEFAULTS, array_filter($stored, fn ($v) => $v !== null));
    }

    public static function get(string $key, mixed $default = null): mixed
    {
        $value = static::allCached()[$key] ?? null;

        return ($value === null || $value === '') ? $default : $value;
    }

    public static function put(array $values): void
    {
        foreach ($values as $key => $value) {
            static::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        }
        Cache::forget(self::CACHE_KEY);
    }

    /** @return list<string> */
    public static function embedHosts(): array
    {
        return array_values(array_filter(array_map(
            fn ($h) => strtolower(trim($h)),
            preg_split('/[\s,]+/', (string) static::get('allowed_embed_hosts', ''))
        )));
    }
}

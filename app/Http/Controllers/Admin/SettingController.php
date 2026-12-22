<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Admin\Concerns\HandlesImages;
use App\Http\Controllers\Controller;
use App\Models\Setting;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class SettingController extends Controller
{
    use HandlesImages;

    public function edit()
    {
        return view('admin.settings', ['s' => Setting::allCached()]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'site_name' => ['required', 'string', 'max:60'],
            'site_tagline' => ['nullable', 'string', 'max:100'],
            'site_description' => ['nullable', 'string', 'max:170'],
            'site_keywords' => ['nullable', 'string', 'max:300'],
            'contact_email' => ['nullable', 'email', 'max:150'],
            'google_analytics_id' => ['nullable', 'regex:/^G-[A-Z0-9]{4,15}$/'],
            'google_site_verification' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'bing_site_verification' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9_\-]+$/'],
            'facebook_url' => ['nullable', 'url:https', 'max:255'],
            'instagram_url' => ['nullable', 'url:https', 'max:255'],
            'youtube_url' => ['nullable', 'url:https', 'max:255'],
            'tiktok_url' => ['nullable', 'url:https', 'max:255'],
            'x_url' => ['nullable', 'url:https', 'max:255'],
            'allowed_embed_hosts' => ['nullable', 'string', 'max:3000'],
            'footer_text' => ['nullable', 'string', 'max:500'],
            'logo' => $this->imageRule(),
            'og_image' => $this->imageRule(),
        ], [
            'google_analytics_id.regex' => 'Use a GA4 measurement ID like G-XXXXXXX.',
            'google_site_verification.regex' => 'Paste only the content="…" value of the verification meta tag.',
        ]);

        $hosts = collect(preg_split('/[\s,]+/', (string) ($data['allowed_embed_hosts'] ?? '')))
            ->map(fn ($h) => strtolower(trim(preg_replace('#^https?://|/.*$#', '', $h))))
            ->filter(fn ($h) => preg_match('/^[a-z0-9.-]+\.[a-z]{2,}$/', $h))->unique()->implode("\n");

        $current = Setting::allCached();
        Setting::put([
            ...collect($data)->except(['logo', 'og_image', 'allowed_embed_hosts'])->map(fn ($v) => $v === null ? '' : strip_tags($v))->all(),
            'allowed_embed_hosts' => $hosts,
            'subscribe_popup' => $request->boolean('subscribe_popup') ? '1' : '0',
            'logo' => $this->storeImage($request, 'logo', 'branding', $current['logo'] ?: null) ?? '',
            'og_image' => $this->storeImage($request, 'og_image', 'branding', $current['og_image'] ?: null) ?? '',
        ]);
        Cache::forget('home:data');

        return back()->with('success', 'Settings saved.');
    }
}

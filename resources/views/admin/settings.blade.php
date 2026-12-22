@extends('layouts.admin')
@section('title', 'Settings')

@section('content')
<form method="post" enctype="multipart/form-data" action="{{ route('admin.settings.update') }}" class="form-layout">
    @csrf @method('PUT')
    <div class="form-main">
        <fieldset class="panel">
            <legend>Website</legend>
            <label>Site name * <input name="site_name" value="{{ old('site_name', $s['site_name']) }}" required maxlength="60"></label>
            <label>Tagline <small>appended to the home page title</small><input name="site_tagline" value="{{ old('site_tagline', $s['site_tagline']) }}" maxlength="100"></label>
            <label>Site description <small data-count-for="site_description">0/160</small> <small>home page meta description</small>
                <textarea name="site_description" rows="3" maxlength="170" data-counter="160">{{ old('site_description', $s['site_description']) }}</textarea></label>
            <label>Keywords <small>comma separated, for your reference / footer text</small><input name="site_keywords" value="{{ old('site_keywords', $s['site_keywords']) }}" maxlength="300"></label>
            <label>Footer text <textarea name="footer_text" rows="2" maxlength="500">{{ old('footer_text', $s['footer_text']) }}</textarea></label>
            <label>Contact email <small>receives contact form notifications</small><input type="email" name="contact_email" value="{{ old('contact_email', $s['contact_email']) }}"></label>
        </fieldset>

        <fieldset class="panel">
            <legend>Google & search engines</legend>
            <label>Google Search Console verification <small>only the content value of the &lt;meta name="google-site-verification"&gt; tag</small>
                <input name="google_site_verification" value="{{ old('google_site_verification', $s['google_site_verification']) }}" dir="ltr"></label>
            <label>Bing Webmaster verification <input name="bing_site_verification" value="{{ old('bing_site_verification', $s['bing_site_verification']) }}" dir="ltr"></label>
            <label>Google Analytics 4 ID <small>optional, e.g. G-XXXXXXX (loaded only after cookie consent)</small>
                <input name="google_analytics_id" value="{{ old('google_analytics_id', $s['google_analytics_id']) }}" dir="ltr"></label>
            <p class="small muted">Sitemap: <code>{{ route('sitemap.index') }}</code> · robots.txt: <code>{{ url('robots.txt') }}</code></p>
        </fieldset>

        <fieldset class="panel">
            <legend>Social links</legend>
            @foreach(['facebook_url' => 'Facebook', 'instagram_url' => 'Instagram', 'youtube_url' => 'YouTube', 'tiktok_url' => 'TikTok', 'x_url' => 'X / Twitter'] as $k => $label)
                <label>{{ $label }} <input type="url" name="{{ $k }}" value="{{ old($k, $s[$k]) }}" dir="ltr" placeholder="https://"></label>
            @endforeach
        </fieldset>

        <fieldset class="panel">
            <legend>Video player security</legend>
            <label>Allowed embed hosts <small>one domain per line. Only iframes from these hosts can be embedded (YouTube, Vimeo and Dailymotion are always allowed).</small>
                <textarea name="allowed_embed_hosts" rows="6" dir="ltr" class="code">{{ old('allowed_embed_hosts', $s['allowed_embed_hosts']) }}</textarea></label>
        </fieldset>
    </div>

    <aside class="form-side">
        <div class="panel sticky">
            <label class="switch"><input type="checkbox" name="subscribe_popup" value="1" @checked($s['subscribe_popup'] === '1')> Show subscribe popup to new visitors</label>
            <button class="btn btn-primary btn-block" type="submit">Save settings</button>
        </div>
        <div class="panel">
            <h3>Logo</h3>
            @if($s['logo'])<img class="preview" src="{{ \App\Models\Movie::mediaUrl($s['logo']) }}" alt=""><label class="check"><input type="checkbox" name="remove_logo" value="1"> Remove</label>@endif
            <input type="file" name="logo" accept="image/png,image/webp,image/jpeg">
            <h3>Default share image <small>1200×630</small></h3>
            @if($s['og_image'])<img class="preview" src="{{ \App\Models\Movie::mediaUrl($s['og_image']) }}" alt=""><label class="check"><input type="checkbox" name="remove_og_image" value="1"> Remove</label>@endif
            <input type="file" name="og_image" accept="image/png,image/webp,image/jpeg">
        </div>
    </aside>
</form>
@endsection

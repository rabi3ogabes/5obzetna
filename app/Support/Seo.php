<?php

namespace App\Support;

use App\Models\Setting;
use Illuminate\Support\Str;

/**
 * Per-request SEO state, filled by controllers and rendered once in the layout:
 * <title>, meta description, canonical, robots, Open Graph, Twitter and JSON-LD.
 */
class Seo
{
    public ?string $title = null;

    public ?string $description = null;

    public ?string $canonical = null;

    public ?string $image = null;

    public string $type = 'website';

    public string $robots = 'index,follow,max-image-preview:large';

    public ?string $prev = null;

    public ?string $next = null;

    /** @var list<array> */
    public array $schemas = [];

    /** @var list<array{name:string,url:?string}> */
    public array $breadcrumbs = [];

    public function set(array $values): static
    {
        foreach ($values as $k => $v) {
            if (property_exists($this, $k)) {
                $this->{$k} = $v;
            }
        }

        return $this;
    }

    public function noindex(): static
    {
        $this->robots = 'noindex,follow';

        return $this;
    }

    public function schema(array $schema): static
    {
        $this->schemas[] = ['@context' => 'https://schema.org'] + $schema;

        return $this;
    }

    public function breadcrumb(string $name, ?string $url = null): static
    {
        $this->breadcrumbs[] = ['name' => $name, 'url' => $url];

        return $this;
    }

    public function fullTitle(): string
    {
        $site = Setting::get('site_name', config('app.name'));
        if (! $this->title) {
            $tagline = Setting::get('site_tagline');

            return $tagline ? $site.' | '.$tagline : $site;
        }

        return Str::contains($this->title, $site) ? $this->title : $this->title.' | '.$site;
    }

    public function metaDescription(): string
    {
        $text = $this->description ?: Setting::get('site_description', '');

        return Str::limit(trim(preg_replace('/\s+/u', ' ', strip_tags($text))), 160, '…');
    }

    public function canonicalUrl(): string
    {
        return $this->canonical ?: url()->current();
    }

    public function imageUrl(): ?string
    {
        $img = $this->image ?: Setting::get('og_image');

        return $img ? (Str::startsWith($img, 'http') ? $img : url($img)) : null;
    }

    /** All JSON-LD blocks including the breadcrumb list. */
    public function allSchemas(): array
    {
        $schemas = $this->schemas;
        if (count($this->breadcrumbs) > 0) {
            $items = [['@type' => 'ListItem', 'position' => 1, 'name' => Setting::get('site_name'), 'item' => url('/')]];
            foreach ($this->breadcrumbs as $i => $crumb) {
                $items[] = array_filter([
                    '@type' => 'ListItem',
                    'position' => $i + 2,
                    'name' => $crumb['name'],
                    'item' => $crumb['url'],
                ]);
            }
            $schemas[] = ['@context' => 'https://schema.org', '@type' => 'BreadcrumbList', 'itemListElement' => $items];
        }

        return $schemas;
    }
}

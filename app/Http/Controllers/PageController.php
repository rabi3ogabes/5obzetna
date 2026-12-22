<?php

namespace App\Http\Controllers;

use App\Models\Page;
use App\Support\Seo;
use Illuminate\Http\Request;

class PageController extends Controller
{
    public function show(Request $request, Seo $seo, string $slug)
    {
        $page = Page::query()->where('slug', $slug)->where('is_published', true)->firstOrFail();
        $request->attributes->set('visitable', $page);

        $seo->set([
            'title' => $page->meta_title ?: $page->title,
            'description' => $page->meta_description ?: strip_tags((string) $page->content),
            'canonical' => $page->url(),
        ])->breadcrumb($page->title, $page->url())
            ->schema(['@type' => 'WebPage', 'name' => $page->title, 'url' => $page->url(), 'dateModified' => $page->updated_at?->toIso8601String()]);

        return view('front.page', compact('page'));
    }
}

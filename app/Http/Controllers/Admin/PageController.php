<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Page;
use App\Services\SeoAuditService;
use App\Support\HtmlSanitizer;
use App\Support\Slug;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class PageController extends Controller
{
    public function index()
    {
        $pages = Page::query()->with('seoAudit:id,auditable_id,auditable_type,score')->orderBy('sort_order')->get();

        return view('admin.pages.index', compact('pages'));
    }

    public function create()
    {
        return view('admin.pages.form', ['page' => new Page(['is_published' => true, 'show_in_footer' => true])]);
    }

    public function store(Request $request, SeoAuditService $audits)
    {
        $page = new Page;
        $this->save($request, $page);
        $audits->auditModel($page);

        return redirect()->route('admin.pages.edit', $page)->with('success', 'Page created.');
    }

    public function edit(Page $page)
    {
        $page->load('seoAudit');

        return view('admin.pages.form', compact('page'));
    }

    public function update(Request $request, Page $page, SeoAuditService $audits)
    {
        $this->save($request, $page);
        $audits->auditModel($page);

        return redirect()->route('admin.pages.edit', $page)->with('success', 'Page saved.');
    }

    public function destroy(Page $page)
    {
        $page->seoAudit()->delete();
        $page->delete();
        Cache::forget('nav:pages');

        return redirect()->route('admin.pages.index')->with('success', 'Page deleted.');
    }

    private function save(Request $request, Page $page): void
    {
        $data = $request->validate([
            'title' => ['required', 'string', 'max:150'],
            'slug' => ['nullable', 'string', 'max:100'],
            'content' => ['nullable', 'string', 'max:100000'],
            'meta_title' => ['nullable', 'string', 'max:70'],
            'meta_description' => ['nullable', 'string', 'max:170'],
            'focus_keyword' => ['nullable', 'string', 'max:80'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:1000'],
        ]);

        $page->fill(collect($data)->except('slug')->all());
        $page->content = HtmlSanitizer::clean($data['content'] ?? '');
        $page->sort_order = (int) ($data['sort_order'] ?? 0);
        $page->is_published = $request->boolean('is_published');
        $page->show_in_footer = $request->boolean('show_in_footer');
        $page->slug = Slug::unique(($data['slug'] ?? null) ?: $data['title'], Page::query(), $page->id);
        $page->save();
        Cache::forget('nav:pages');
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Services\SeoAuditService;
use App\Support\Slug;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

class CategoryController extends Controller
{
    public function index()
    {
        $categories = Category::query()->withCount('movies')->with('seoAudit:id,auditable_id,auditable_type,score')
            ->orderBy('sort_order')->orderBy('name')->get();

        return view('admin.categories.index', compact('categories'));
    }

    public function create()
    {
        return view('admin.categories.form', ['category' => new Category(['is_active' => true, 'show_in_menu' => true, 'show_on_home' => true])]);
    }

    public function store(Request $request, SeoAuditService $audits)
    {
        $category = new Category;
        $this->save($request, $category);
        $audits->auditModel($category);

        return redirect()->route('admin.categories.edit', $category)->with('success', 'Category created.');
    }

    public function edit(Category $category)
    {
        $category->load('seoAudit');

        return view('admin.categories.form', compact('category'));
    }

    public function update(Request $request, Category $category, SeoAuditService $audits)
    {
        $this->save($request, $category);
        $audits->auditModel($category);

        return redirect()->route('admin.categories.edit', $category)->with('success', 'Category saved.');
    }

    public function destroy(Category $category)
    {
        $category->seoAudit()->delete();
        $category->delete();
        Cache::forget('home:data');

        return redirect()->route('admin.categories.index')->with('success', 'Category deleted.');
    }

    private function save(Request $request, Category $category): void
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:100'],
            'slug' => ['nullable', 'string', 'max:100'],
            'description' => ['nullable', 'string', 'max:3000'],
            'meta_title' => ['nullable', 'string', 'max:70'],
            'meta_description' => ['nullable', 'string', 'max:170'],
            'focus_keyword' => ['nullable', 'string', 'max:80'],
            'sort_order' => ['nullable', 'integer', 'min:0', 'max:10000'],
        ]);

        $category->fill(collect($data)->except('slug')->all());
        $category->description = isset($data['description']) ? strip_tags($data['description']) : null;
        $category->sort_order = (int) ($data['sort_order'] ?? 0);
        $category->is_active = $request->boolean('is_active');
        $category->show_in_menu = $request->boolean('show_in_menu');
        $category->show_on_home = $request->boolean('show_on_home');
        $category->slug = Slug::unique(($data['slug'] ?? null) ?: $data['name'], Category::query(), $category->id);
        $category->save();

        Cache::forget('home:data');
        Cache::forget('nav:categories');
    }
}

<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\ImportLog;
use App\Services\ContentImporter;
use App\Support\SafeHttp;
use Illuminate\Http\Request;
use Throwable;

class ImportController extends Controller
{
    public function index()
    {
        return view('admin.import.index', [
            'logs' => ImportLog::query()->with('movie:id,title,slug')->latest()->paginate(30),
            'categories' => Category::query()->active()->get(),
            'links' => session('discovered', []),
            'listingUrl' => session('listing_url'),
        ]);
    }

    /** Step 1 (optional): scan a listing page and show the links found on it. */
    public function discover(Request $request, ContentImporter $importer)
    {
        $url = $request->validate(['listing_url' => ['required', 'url', 'max:1000']])['listing_url'];

        try {
            $links = $importer->discover($url);
        } catch (Throwable $e) {
            return back()->withInput()->withErrors(['listing_url' => $e->getMessage()]);
        }

        return redirect()->route('admin.import.index')
            ->with('discovered', $links)->with('listing_url', $url)
            ->with('success', count($links).' links found. Select the ones to import.');
    }

    /** Step 2: import selected / pasted URLs as unpublished drafts. */
    public function store(Request $request, ContentImporter $importer)
    {
        $data = $request->validate([
            'urls' => ['nullable', 'string', 'max:50000'],
            'selected' => ['nullable', 'array', 'max:50'],
            'selected.*' => ['url', 'max:1000'],
            'categories' => ['nullable', 'array'],
            'categories.*' => ['integer', 'exists:categories,id'],
        ]);

        $urls = collect(preg_split('/\s+/', (string) ($data['urls'] ?? '')))
            ->merge($data['selected'] ?? [])
            ->map(fn ($u) => trim($u))
            ->filter(fn ($u) => filter_var($u, FILTER_VALIDATE_URL))
            ->unique()->take(50);

        if ($urls->isEmpty()) {
            return back()->withErrors(['urls' => 'Paste at least one valid URL or select links.']);
        }

        @set_time_limit(300);
        $results = ['imported' => 0, 'skipped' => 0, 'failed' => 0];
        foreach ($urls as $url) {
            try {
                SafeHttp::assertPublicUrl($url);
            } catch (Throwable $e) {
                ImportLog::create(['url' => $url, 'status' => 'failed', 'message' => $e->getMessage(), 'user_id' => $request->user()->id]);
                $results['failed']++;

                continue;
            }
            $log = $importer->import($url, $request->user()->id, $data['categories'] ?? []);
            $results[$log->status]++;
        }

        return redirect()->route('admin.import.index')->with('success',
            "Imported {$results['imported']} draft(s), skipped {$results['skipped']}, failed {$results['failed']}. Review the drafts, rewrite the descriptions and add a licensed video source before publishing.");
    }
}

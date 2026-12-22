<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Subscriber;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

class SubscriberController extends Controller
{
    public function index(Request $request)
    {
        $subscribers = $this->filtered($request)->latest()->paginate(50)->withQueryString();

        return view('admin.subscribers.index', [
            'subscribers' => $subscribers,
            'stats' => [
                'active' => Subscriber::active()->count(),
                'emails' => Subscriber::active()->whereNotNull('email')->count(),
                'phones' => Subscriber::active()->whereNotNull('phone')->count(),
                'week' => Subscriber::query()->where('created_at', '>=', now()->subDays(7))->count(),
            ],
        ]);
    }

    public function toggle(Subscriber $subscriber)
    {
        $subscriber->update(['is_active' => ! $subscriber->is_active]);

        return back()->with('success', 'Subscriber updated.');
    }

    public function destroy(Subscriber $subscriber)
    {
        $subscriber->delete();

        return back()->with('success', 'Subscriber deleted.');
    }

    /** CSV export (Excel compatible, UTF-8 BOM) for use in SMS / WhatsApp / email tools. */
    public function export(Request $request): StreamedResponse
    {
        $query = $this->filtered($request)->orderBy('id');

        return response()->streamDownload(function () use ($query) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, ['name', 'email', 'phone', 'source', 'active', 'consented_at', 'created_at']);
            $query->chunk(500, function ($rows) use ($out) {
                foreach ($rows as $s) {
                    // Prefix cells starting with = + - @ to prevent CSV formula injection in Excel
                    // (international phone numbers like +21622333444 are left untouched).
                    fputcsv($out, array_map(fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) && ! preg_match('/^\+\d+$/', (string) $v) ? "'".$v : $v, [
                        $s->name, $s->email, $s->phone, $s->source, $s->is_active ? 'yes' : 'no',
                        $s->consented_at?->toDateTimeString(), $s->created_at?->toDateTimeString(),
                    ]));
                }
            });
            fclose($out);
        }, 'subscribers-'.now()->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function filtered(Request $request)
    {
        return Subscriber::query()
            ->when($request->query('q'), fn ($q, $t) => $q->where(fn ($w) => $w->where('email', 'like', "%{$t}%")->orWhere('phone', 'like', "%{$t}%")->orWhere('name', 'like', "%{$t}%")))
            ->when($request->query('has') === 'email', fn ($q) => $q->whereNotNull('email'))
            ->when($request->query('has') === 'phone', fn ($q) => $q->whereNotNull('phone'))
            ->when($request->query('status') === 'active', fn ($q) => $q->where('is_active', true))
            ->when($request->query('status') === 'inactive', fn ($q) => $q->where('is_active', false));
    }
}

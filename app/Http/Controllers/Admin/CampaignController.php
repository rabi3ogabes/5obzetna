<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\SendCampaign;
use App\Mail\CampaignMail;
use App\Models\Campaign;
use App\Models\Movie;
use App\Models\Subscriber;
use App\Support\HtmlSanitizer;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;

class CampaignController extends Controller
{
    public function index()
    {
        return view('admin.campaigns.index', [
            'campaigns' => Campaign::query()->latest()->paginate(20),
            'audience' => Subscriber::active()->whereNotNull('email')->count(),
        ]);
    }

    public function create(Request $request)
    {
        $campaign = new Campaign;
        // "Announce new releases" pre-fills the body with the latest published titles.
        if ($request->boolean('latest')) {
            $movies = Movie::query()->published()->latest('published_at')->take(6)->get();
            $campaign->subject = __('New on :site', ['site' => \App\Models\Setting::get('site_name')]);
            $campaign->body = view('mail.partials.latest', compact('movies'))->render();
        }

        return view('admin.campaigns.form', compact('campaign'));
    }

    public function store(Request $request)
    {
        $campaign = Campaign::create($this->validated($request));

        return redirect()->route('admin.campaigns.edit', $campaign)->with('success', 'Draft saved. Send a test, then send it to everyone.');
    }

    public function edit(Campaign $campaign)
    {
        return view('admin.campaigns.form', compact('campaign'));
    }

    public function update(Request $request, Campaign $campaign)
    {
        abort_if($campaign->status !== 'draft', 403, 'This campaign was already sent.');
        $campaign->update($this->validated($request));

        return back()->with('success', 'Draft saved.');
    }

    public function test(Request $request, Campaign $campaign)
    {
        $email = $request->validate(['email' => ['required', 'email']])['email'];
        $fake = new Subscriber(['email' => $email, 'unsubscribe_token' => 'preview']);
        Mail::to($email)->send(new CampaignMail($campaign, $fake));

        return back()->with('success', "Test email sent to {$email}.");
    }

    public function send(Campaign $campaign)
    {
        abort_if($campaign->status !== 'draft', 403, 'This campaign was already sent.');
        $campaign->update(['status' => 'sending']);
        SendCampaign::dispatch($campaign);

        return redirect()->route('admin.campaigns.index')->with('success', 'Sending started in the background (requires a running queue worker).');
    }

    public function destroy(Campaign $campaign)
    {
        $campaign->delete();

        return redirect()->route('admin.campaigns.index')->with('success', 'Campaign deleted.');
    }

    private function validated(Request $request): array
    {
        $data = $request->validate([
            'subject' => ['required', 'string', 'max:150'],
            'body' => ['required', 'string', 'max:50000'],
        ]);
        $data['body'] = HtmlSanitizer::clean($data['body']);

        return $data;
    }
}

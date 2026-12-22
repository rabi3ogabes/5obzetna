<?php

namespace App\Http\Controllers;

use App\Models\ContactMessage;
use App\Models\Setting;
use App\Support\Seo;
use App\Support\SpamGuard;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Mail;
use Illuminate\Validation\Rule;

class ContactController extends Controller
{
    public function show(Request $request, Seo $seo)
    {
        $type = array_key_exists($request->query('type'), ContactMessage::TYPES) ? $request->query('type') : 'contact';

        $seo->set([
            'title' => __('Contact us & suggestions'),
            'description' => __('Contact the :site team, suggest a movie or series, or report a broken link. We read every message.', ['site' => Setting::get('site_name')]),
            'canonical' => route('contact'),
        ])->breadcrumb(__('Contact us'), route('contact'))
            ->schema(['@type' => 'ContactPage', 'name' => __('Contact us'), 'url' => route('contact')]);

        return view('front.contact', ['type' => $type, 'formStarted' => SpamGuard::stamp()]);
    }

    public function store(Request $request)
    {
        SpamGuard::check($request);

        $data = $request->validate([
            'type' => ['required', Rule::in(array_keys(ContactMessage::TYPES))],
            'name' => ['required', 'string', 'max:100'],
            'email' => ['required', 'email:rfc', 'max:150'],
            'phone' => ['nullable', 'string', 'max:30', 'regex:/^\+?[0-9\s\-().]{6,30}$/'],
            'subject' => ['nullable', 'string', 'max:150'],
            'message' => ['required', 'string', 'min:10', 'max:5000'],
            'subscribe' => ['nullable', 'boolean'],
        ]);

        $message = ContactMessage::create([
            ...collect($data)->except('subscribe')->map(fn ($v) => is_string($v) ? strip_tags($v) : $v)->all(),
            'ip_hash' => hash('sha256', config('app.key').$request->ip()),
        ]);

        if ($request->boolean('subscribe')) {
            app(SubscribeController::class)->upsert($data['email'], $data['phone'] ?? null, $data['name'], 'contact', $request);
        }

        if ($to = Setting::get('contact_email')) {
            rescue(fn () => Mail::raw(
                "New {$message->type} message from {$message->name} <{$message->email}>\n\n{$message->message}",
                fn ($m) => $m->to($to)->replyTo($message->email, $message->name)->subject('['.Setting::get('site_name').'] '.($message->subject ?: ucfirst($message->type)))
            ), report: true);
        }

        return redirect()->route('contact')->with('success', __('Thank you! Your message has been sent.'));
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Subscriber;
use App\Support\SpamGuard;
use Illuminate\Http\Request;

class SubscribeController extends Controller
{
    public function store(Request $request)
    {
        SpamGuard::check($request);

        $data = $request->validate([
            'name' => ['nullable', 'string', 'max:100'],
            'email' => ['nullable', 'required_without:phone', 'email:rfc', 'max:150'],
            'phone' => ['nullable', 'required_without:email', 'string', 'max:30', 'regex:/^\+?[0-9\s\-().]{6,30}$/'],
            'consent' => ['accepted'],
            'source' => ['nullable', 'in:footer,popup,contact,page'],
        ], [
            'consent.accepted' => __('Please accept to receive updates.'),
        ]);

        $this->upsert($data['email'] ?? null, $data['phone'] ?? null, $data['name'] ?? null, $data['source'] ?? 'footer', $request);

        $message = __('Thank you! You will be the first to know about new releases.');

        return $request->expectsJson()
            ? response()->json(['message' => $message])
            : back()->with('success', $message)->withCookie(cookie('subscribed', '1', 60 * 24 * 365));
    }

    public function upsert(?string $email, ?string $phone, ?string $name, string $source, Request $request): Subscriber
    {
        $email = $email ? mb_strtolower(trim($email)) : null;
        $phone = $phone ? preg_replace('/[^\d+]/', '', $phone) : null;

        $subscriber = Subscriber::query()
            ->when($email, fn ($q) => $q->where('email', $email))
            ->when(! $email && $phone, fn ($q) => $q->where('phone', $phone))
            ->first() ?? new Subscriber(['source' => $source]);

        if ($phone && ! $subscriber->phone && ! Subscriber::query()->where('phone', $phone)->whereKeyNot($subscriber->id)->exists()) {
            $subscriber->phone = $phone;
        }
        $subscriber->fill([
            'email' => $email ?? $subscriber->email,
            'name' => $name ? strip_tags($name) : $subscriber->name,
            'is_active' => true,
            'consented_at' => now(),
            'ip_hash' => hash('sha256', config('app.key').$request->ip()),
        ])->save();

        return $subscriber;
    }

    public function unsubscribeForm(string $token)
    {
        $subscriber = Subscriber::query()->where('unsubscribe_token', $token)->firstOrFail();
        app(\App\Support\Seo::class)->set(['title' => __('Unsubscribe')])->noindex();

        return view('front.unsubscribe', compact('subscriber'));
    }

    public function unsubscribe(string $token)
    {
        $subscriber = Subscriber::query()->where('unsubscribe_token', $token)->firstOrFail();
        $subscriber->update(['is_active' => false]);

        return redirect()->route('home')->with('success', __('You have been unsubscribed.'));
    }
}

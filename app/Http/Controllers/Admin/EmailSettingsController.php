<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Mail\TestMail;
use App\Models\Setting;
use App\Support\MailSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Throwable;

class EmailSettingsController extends Controller
{
    public function edit(Request $request): View
    {
        return view('admin.email.settings', [
            'mail' => MailSettings::all(),
            'hasPassword' => MailSettings::hasPassword(),
            'active' => MailSettings::active(),
            'contactEmail' => Setting::get('contact_email'),
            'siteName' => Setting::get('site_name'),
            // What .env would use if the saved settings are off: host and sender only, never the password.
            'env' => [
                'mailer' => config('mail.default'),
                'host' => config('mail.mailers.smtp.host'),
                'from' => config('mail.from.address'),
            ],
            'testTo' => old('test_to', $request->user()->email),
        ]);
    }

    public function update(Request $request): RedirectResponse
    {
        $enabled = $request->boolean('mail_enabled');
        $data = $request->validate([
            'mail_host' => [Rule::requiredIf($enabled), 'nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9]([A-Za-z0-9.-]*[A-Za-z0-9])?$/'],
            'mail_port' => ['required', 'integer', 'between:1,65535'],
            'mail_encryption' => ['required', Rule::in(array_keys(MailSettings::ENCRYPTIONS))],
            'mail_username' => ['nullable', 'string', 'max:255'],
            'mail_password' => ['nullable', 'string', 'max:400'],
            'mail_from_address' => [Rule::requiredIf($enabled), 'nullable', 'email', 'max:255'],
            'mail_from_name' => ['nullable', 'string', 'max:100'],
        ], [
            'mail_host.regex' => 'Type only the server name, e.g. mail.example.com (no https:// or port).',
        ]);

        Setting::put([
            'mail_enabled' => $enabled ? '1' : '0',
            'mail_host' => strtolower(trim((string) ($data['mail_host'] ?? ''))),
            'mail_port' => (string) $data['mail_port'],
            'mail_encryption' => $data['mail_encryption'],
            'mail_username' => trim((string) ($data['mail_username'] ?? '')),
            'mail_from_address' => trim((string) ($data['mail_from_address'] ?? '')),
            'mail_from_name' => strip_tags(trim((string) ($data['mail_from_name'] ?? ''))),
        ]);

        // A blank password field keeps the saved one; "remove" deletes it. Passwords may contain spaces: never trim.
        if ($request->boolean('remove_mail_password')) {
            MailSettings::putPassword(null);
        } elseif (($data['mail_password'] ?? '') !== '') {
            MailSettings::putPassword($data['mail_password']);
        }

        // The queue worker keeps its mailer in memory: ask it to restart so newsletters use the new settings.
        rescue(fn () => Artisan::call('queue:restart'), report: false);

        return redirect()->route('admin.email.edit')->with('success', 'Email settings saved. Send a test email to check them.');
    }

    public function test(Request $request): RedirectResponse
    {
        $data = $request->validate(['test_to' => ['required', 'email', 'max:255']]);

        // Use the settings as saved now, even if a mailer was already built in this request.
        MailSettings::apply();
        app('mail.manager')->forgetMailers();

        try {
            Mail::to($data['test_to'])->send(new TestMail);
        } catch (Throwable $e) {
            report($e);

            return back()->withInput()->with('error', 'The test email could not be sent: '.Str::limit($e->getMessage(), 400));
        }

        return back()->withInput()->with('success', 'Test email sent to '.$data['test_to'].'. Check the inbox (and the spam folder).');
    }
}

<?php

namespace App\Mail;

use App\Models\Setting;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** Sent from Admin → Email to check that the SMTP settings work. */
class TestMail extends Mailable
{
    public function envelope(): Envelope
    {
        return new Envelope(subject: '['.Setting::get('site_name', config('app.name')).'] Test email');
    }

    public function content(): Content
    {
        return new Content(htmlString: '<p>This is a test email from <strong>'.e(Setting::get('site_name', config('app.name'))).'</strong>.</p>'
            .'<p>If you can read this, the website can send email.</p>'
            .'<p style="color:#888;font-size:12px">Sent '.e(now()->toDayDateTimeString()).' from '.e(config('app.url')).'</p>');
    }
}

@extends('layouts.admin')
@section('title', 'Email')

@section('content')
<form method="post" action="{{ route('admin.email.update') }}" class="form-layout" autocomplete="off">
    @csrf @method('PUT')
    <div class="form-main">
        <fieldset class="panel">
            <legend>✉ Outgoing email (SMTP)</legend>
            <p class="small muted">The website sends contact-form notifications and newsletters through this mail server.
                For BillionMail on this server use <code>mail.atharqatar.net</code>, SSL/TLS, port 465, and the mailbox's full address and password.</p>
            <div class="row-2">
                <label>SMTP server <input name="mail_host" value="{{ old('mail_host', $mail['mail_host']) }}" maxlength="255" dir="ltr" placeholder="mail.example.com" spellcheck="false"></label>
                <label>Port <input type="number" name="mail_port" value="{{ old('mail_port', $mail['mail_port']) }}" min="1" max="65535" dir="ltr" required></label>
            </div>
            <label>Encryption
                <select name="mail_encryption">@foreach(\App\Support\MailSettings::ENCRYPTIONS as $id => $label)<option value="{{ $id }}" @selected(old('mail_encryption', $mail['mail_encryption']) === $id)>{{ $label }}</option>@endforeach</select>
            </label>
            <div class="row-2">
                <div><label>Username
                    <input name="mail_username" value="{{ old('mail_username', $mail['mail_username']) }}" maxlength="255" dir="ltr" autocomplete="off" spellcheck="false" placeholder="the full mailbox address"></label></div>
                <div>
                    <label>Password
                        <input type="password" name="mail_password" autocomplete="new-password" spellcheck="false" dir="ltr" maxlength="400"
                               placeholder="{{ $hasPassword ? '✔ Saved — leave empty to keep it' : 'The mailbox password' }}">
                    </label>
                    @if($hasPassword)
                        <label class="check small"><input type="checkbox" name="remove_mail_password" value="1"> Delete the saved password</label>
                    @endif
                </div>
            </div>
        </fieldset>

        <fieldset class="panel">
            <legend>Sender</legend>
            <div class="row-2">
                <label>From address <input type="email" name="mail_from_address" value="{{ old('mail_from_address', $mail['mail_from_address']) }}" maxlength="255" dir="ltr" placeholder="no-reply@example.com"></label>
                <label>From name <input name="mail_from_name" value="{{ old('mail_from_name', $mail['mail_from_name']) }}" maxlength="100" dir="auto" placeholder="{{ $siteName }}"></label>
            </div>
            <p class="small muted">Use an address on the same domain as the mail server, or other providers may mark the emails as spam.</p>
        </fieldset>

        <div class="panel">
            <div class="panel-head"><h2>Send a test email</h2></div>
            <p class="small muted">Save your settings first, then send a test to make sure everything works.</p>
            <div class="inline-form">
                <input type="email" name="test_to" form="test-mail" value="{{ $testTo }}" maxlength="255" dir="ltr" required aria-label="Send the test to">
                <button class="btn" type="submit" form="test-mail">Send test email</button>
            </div>
        </div>
    </div>

    <aside class="form-side">
        <div class="panel sticky">
            <label class="switch"><input type="checkbox" name="mail_enabled" value="1" @checked(old('mail_enabled', $mail['mail_enabled']) === '1')> Use these settings</label>
            <button class="btn btn-primary btn-block" type="submit">Save email settings</button>
            <p class="small muted">The password is stored encrypted with your APP_KEY and is never shown again after saving.</p>
        </div>
        <div class="panel small">
            <h3>Status</h3>
            <p>Password: @if($hasPassword)<span class="key-state ok">✔ saved</span>@else<span class="key-state">not set</span>@endif</p>
            @if($active)
                <p>Sending through <strong dir="ltr">{{ $mail['mail_host'] }}</strong>@unless($hasPassword) <span class="key-state">— no password saved</span>@endunless.</p>
            @else
                <p class="muted">Saved settings are off. The server's .env is used:
                    @if($env['mailer'] === 'smtp' && $env['host'])<span dir="ltr">{{ $env['host'] }}</span>@else<span dir="ltr">{{ $env['mailer'] }}</span> (emails are not sent)@endif.</p>
            @endif
            <h3>Contact form</h3>
            @if($contactEmail)
                <p class="muted">Messages are sent to <span dir="ltr">{{ $contactEmail }}</span>.</p>
            @else
                <p class="key-state">No contact email is set, so contact messages are only kept in the admin.
                    <a href="{{ route('admin.settings.edit') }}">Set it in Settings</a>.</p>
            @endif
        </div>
    </aside>
</form>

<form method="post" action="{{ route('admin.email.test') }}" id="test-mail">@csrf</form>
@endsection

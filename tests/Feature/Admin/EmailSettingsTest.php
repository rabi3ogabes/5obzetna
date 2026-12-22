<?php

namespace Tests\Feature\Admin;

use App\Mail\TestMail;
use App\Models\Setting;
use App\Models\User;
use App\Support\MailSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Mail;
use Illuminate\Testing\TestResponse;
use Tests\TestCase;

class EmailSettingsTest extends TestCase
{
    use RefreshDatabase;

    private const PASSWORD = 'S3cret pass#word$';

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        config(['mail.default' => 'log', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.password' => null]);
        $this->admin = User::factory()->create(['is_admin' => true]);
    }

    private function url(string $path = ''): string
    {
        return '/'.config('site.admin_path').'/email'.$path;
    }

    private function save(array $overrides = []): TestResponse
    {
        return $this->actingAs($this->admin)->put($this->url(), array_merge([
            'mail_enabled' => '1',
            'mail_host' => 'mail.example.com',
            'mail_port' => '465',
            'mail_encryption' => 'ssl',
            'mail_username' => 'no-reply@example.com',
            'mail_password' => self::PASSWORD,
            'mail_from_address' => 'no-reply@example.com',
            'mail_from_name' => 'Cinema',
        ], $overrides));
    }

    public function test_guests_cannot_open_or_change_email_settings(): void
    {
        $this->get($this->url())->assertRedirect();
        $this->put($this->url(), ['mail_port' => 465])->assertRedirect();
        $this->post($this->url('/test'), ['test_to' => 'a@example.com'])->assertRedirect();
        $this->assertNull(MailSettings::password());
    }

    public function test_password_is_stored_encrypted_and_never_shown(): void
    {
        $this->save()->assertRedirect($this->url())->assertSessionHasNoErrors();

        $stored = Setting::query()->whereKey('secret_mail_password')->value('value');
        $this->assertNotSame(self::PASSWORD, $stored);
        $this->assertSame(self::PASSWORD, Crypt::decryptString($stored));
        $this->assertArrayNotHasKey('secret_mail_password', Setting::allCached());

        $this->actingAs($this->admin)->get($this->url())->assertOk()
            ->assertSee('✔ saved')
            ->assertDontSee(self::PASSWORD)
            ->assertDontSee(e(self::PASSWORD), false);
    }

    public function test_blank_password_keeps_the_saved_one_and_remove_deletes_it(): void
    {
        $this->save();
        $this->save(['mail_password' => '', 'mail_host' => 'smtp.example.org']);
        $this->assertSame(self::PASSWORD, MailSettings::password());
        $this->assertSame('smtp.example.org', MailSettings::get('mail_host'));

        $this->save(['mail_password' => '', 'remove_mail_password' => '1']);
        $this->assertNull(MailSettings::password());
    }

    public function test_saved_settings_override_env_when_mail_is_used(): void
    {
        $this->save();
        $this->app->forgetInstance('mail.manager');
        $this->app->make('mail.manager');

        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtps', config('mail.mailers.smtp.scheme'));
        $this->assertSame('mail.example.com', config('mail.mailers.smtp.host'));
        $this->assertSame(465, config('mail.mailers.smtp.port'));
        $this->assertSame('no-reply@example.com', config('mail.mailers.smtp.username'));
        $this->assertSame(self::PASSWORD, config('mail.mailers.smtp.password'));
        $this->assertSame('no-reply@example.com', config('mail.from.address'));
        $this->assertSame('Cinema', config('mail.from.name'));
    }

    public function test_starttls_uses_plain_smtp_scheme(): void
    {
        $this->save(['mail_encryption' => 'starttls', 'mail_port' => '587']);
        MailSettings::apply();

        $this->assertSame('smtp', config('mail.mailers.smtp.scheme'));
        $this->assertSame(587, config('mail.mailers.smtp.port'));
    }

    public function test_env_settings_stay_when_saved_settings_are_off(): void
    {
        $this->save(['mail_enabled' => '0']);
        $this->app->forgetInstance('mail.manager');
        $this->app->make('mail.manager');

        $this->assertSame('log', config('mail.default'));
        $this->assertSame('127.0.0.1', config('mail.mailers.smtp.host'));
        $this->assertNull(config('mail.mailers.smtp.password'));
    }

    public function test_validation_requires_a_server_and_sender_when_enabled(): void
    {
        $this->save(['mail_host' => '', 'mail_from_address' => ''])
            ->assertSessionHasErrors(['mail_host', 'mail_from_address']);
        $this->save(['mail_host' => 'https://mail.example.com:465'])->assertSessionHasErrors('mail_host');
        $this->save(['mail_encryption' => 'none'])->assertSessionHasErrors('mail_encryption');
        $this->assertNull(MailSettings::password());
    }

    public function test_send_test_email(): void
    {
        Mail::fake();
        $this->save();

        $this->actingAs($this->admin)->post($this->url('/test'), ['test_to' => 'owner@example.com'])
            ->assertRedirect()->assertSessionHas('success');

        Mail::assertSent(TestMail::class, fn (TestMail $m) => $m->hasTo('owner@example.com'));
    }

    public function test_test_email_failure_is_reported_to_the_admin(): void
    {
        Mail::shouldReceive('forgetMailers')->andReturnSelf();
        Mail::shouldReceive('to')->andThrow(new \RuntimeException('535 5.7.8 Error: authentication failed'));

        $this->actingAs($this->admin)->post($this->url('/test'), ['test_to' => 'owner@example.com'])
            ->assertRedirect()->assertSessionHas('error', fn ($m) => str_contains($m, 'authentication failed'));
    }
}

<?php

namespace Tests\Feature;

use App\Models\ContactMessage;
use App\Models\Subscriber;
use App\Support\SpamGuard;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FormsTest extends TestCase
{
    use RefreshDatabase;

    /** A form token that looks like it was rendered 10 seconds ago. */
    private function started(): string
    {
        return encrypt(time() - 10);
    }

    private function contact(array $overrides = []): array
    {
        return $overrides + [
            'type' => 'suggestion',
            'name' => 'Sami',
            'email' => 'sami@example.com',
            'message' => 'Please add the new season of the show.',
            '_started' => $this->started(),
        ];
    }

    public function test_contact_page_renders(): void
    {
        $this->get('/contact?type=suggestion')->assertOk()->assertSee('name="_started"', false)->assertSee('name="website"', false);
    }

    public function test_contact_message_is_stored_and_tags_are_stripped(): void
    {
        $this->post('/contact', $this->contact(['name' => '<b>Sami</b>']))->assertRedirect('/contact')->assertSessionHas('success');

        $msg = ContactMessage::sole();
        $this->assertSame('Sami', $msg->name);
        $this->assertSame('suggestion', $msg->type);
        $this->assertNotNull($msg->ip_hash);
        $this->assertNotSame('127.0.0.1', $msg->ip_hash);
    }

    public function test_contact_can_opt_in_to_updates(): void
    {
        $this->post('/contact', $this->contact(['phone' => '+216 22 333 444', 'subscribe' => '1']))->assertSessionHasNoErrors();

        $sub = Subscriber::sole();
        $this->assertSame('sami@example.com', $sub->email);
        $this->assertSame('+21622333444', $sub->phone);
        $this->assertNotNull($sub->consented_at);
    }

    public function test_honeypot_and_too_fast_submissions_are_rejected(): void
    {
        $this->post('/contact', $this->contact(['website' => 'http://spam.example']))->assertSessionHasErrors('message');
        $this->post('/contact', $this->contact(['_started' => SpamGuard::stamp()]))->assertSessionHasErrors('message');
        $this->post('/contact', $this->contact(['_started' => 'forged']))->assertSessionHasErrors('message');

        $this->assertDatabaseCount('contact_messages', 0);
    }

    public function test_contact_form_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->post('/contact', $this->contact());
        }
        $this->post('/contact', $this->contact())->assertStatus(429);
    }

    public function test_subscribe_requires_consent_and_a_contact(): void
    {
        $this->postJson('/subscribe', ['email' => 'a@example.com', '_started' => $this->started()])->assertJsonValidationErrors('consent');
        $this->postJson('/subscribe', ['consent' => '1', '_started' => $this->started()])->assertJsonValidationErrors(['email', 'phone']);
        $this->postJson('/subscribe', ['phone' => 'abc', 'consent' => '1', '_started' => $this->started()])->assertJsonValidationErrors('phone');
    }

    public function test_subscribe_by_email_or_phone_is_deduplicated(): void
    {
        $payload = ['email' => 'Fan@Example.com', 'consent' => '1', 'source' => 'popup', '_started' => $this->started()];

        $this->postJson('/subscribe', $payload)->assertOk()->assertJsonStructure(['message']);
        $this->postJson('/subscribe', $payload)->assertOk();
        $this->postJson('/subscribe', ['phone' => '22 333 444', 'consent' => '1', '_started' => $this->started()])->assertOk();

        $this->assertSame(2, Subscriber::count());
        $this->assertDatabaseHas('subscribers', ['email' => 'fan@example.com', 'source' => 'popup']);
        $this->assertDatabaseHas('subscribers', ['phone' => '22333444']);
    }

    public function test_unsubscribe_link_deactivates_subscriber(): void
    {
        $sub = Subscriber::create(['email' => 'x@example.com', 'is_active' => true, 'consented_at' => now()]);

        $this->get($sub->unsubscribeUrl())->assertOk()->assertSee('noindex', false);
        $this->post($sub->unsubscribeUrl())->assertRedirect(route('home'));
        $this->assertFalse($sub->fresh()->is_active);

        $this->get('/unsubscribe/not-a-real-token')->assertNotFound();
    }
}

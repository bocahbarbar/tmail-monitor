<?php

namespace Tests\Feature;

use App\Models\MailAccount;
use App\Models\Message;
use App\Services\TempMailClient;
use App\Services\TempMailSync;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class TempMailTest extends TestCase
{
    use RefreshDatabase;

    private function account(): MailAccount
    {
        return MailAccount::create(['name' => 'Test', 'email' => 'rmi@olipii.com', 'domain' => '@olipii.com']);
    }

    public function test_expired_mailbox_is_recreated_with_same_name_and_domain(): void
    {
        Http::preventStrayRequests();
        Http::fakeSequence()->push([], 404)->push(['email' => 'rmi@olipii.com'])->push([]);
        $this->assertSame([], app(TempMailClient::class)->messages('rmi@olipii.com'));
        Http::assertSent(fn ($r) => $r->method() === 'POST' && $r->url() === 'https://api.internal.temp-mail.io/api/v3/email/new'
            && $r['name'] === 'rmi' && $r['domain'] === 'olipii.com'
            && $r->hasHeader('Application-Name', 'web') && $r->hasHeader('X-CORS-Header', 'iaWg3pchvFx48fY'));
        Http::assertSentCount(3);
    }

    public function test_empty_live_inbox_is_not_recreated(): void
    {
        Http::fake(['*' => Http::response([])]);
        $this->assertSame([], app(TempMailClient::class)->messages('rmi@olipii.com'));
        Http::assertSentCount(1);
    }

    public function test_rate_limit_does_not_recreate_mailbox(): void
    {
        Http::fake(['*' => Http::response([], 429)]);
        try {
            app(TempMailClient::class)->messages('rmi@olipii.com');
            $this->fail('Expected HTTP exception');
        } catch (\Illuminate\Http\Client\RequestException $e) {
            $this->assertSame(429, $e->response->status());
        }
        Http::assertSentCount(1);
    }

    public function test_messages_are_mapped_and_synced_once(): void
    {
        $account = $this->account();
        $data = ['id' => 'message-1', 'from' => '"Sender" <test@example.com>', 'to' => $account->email,
            'subject' => 'Login', 'body_text' => 'OTP: 654321', 'body_html' => '<b>654321</b>',
            'created_at' => '2026-11-17T00:38:45.879017Z', 'attachments' => []];
        Http::fake([
            '*/email/*/messages' => Http::response([$data]),
            '*/message/message-1' => Http::response($data),
        ]);
        $sync = app(TempMailSync::class);
        $this->assertSame(1, $sync->sync($account));
        $this->assertSame(0, $sync->sync($account));
        $this->assertDatabaseCount('messages', 1);
        $this->assertDatabaseCount('otp_codes', 1);
        $this->assertDatabaseHas('otp_codes', ['to_address' => $account->email, 'otp' => '654321']);
        $this->assertSame($data, Message::first()->raw_json);
        $this->assertSame(1, $account->fresh()->message_count);
        $this->assertNotNull($account->fresh()->last_fetch_at);
        Http::assertSentCount(3);
    }

    public function test_failed_detail_is_retried_on_next_sync(): void
    {
        $account = $this->account();
        Http::fake(['*/email/*/messages' => Http::response([['id' => 'm1']]), '*/message/m1' => Http::response([], 500)]);
        $this->assertSame(0, app(TempMailSync::class)->sync($account));
        $this->assertDatabaseCount('messages', 0);
    }

    public function test_html_only_message_extracts_otp(): void
    {
        $account = $this->account();
        Http::fake(['*/email/*/messages' => Http::response([['id' => 'm1']]),
            '*/message/m1' => Http::response(['id' => 'm1', 'to' => $account->email, 'body_html' => '<p>OTP: 123456</p>'])]);
        $this->assertSame(1, app(TempMailSync::class)->sync($account));
        $this->assertDatabaseHas('otp_codes', ['otp' => '123456']);
    }

    public function test_account_form_stores_email_without_token(): void
    {
        Http::fake(['*' => Http::response([])]);
        $this->post('/admin/mail-accounts', ['name' => 'Main', 'email' => 'rmi@olipii.com', 'is_active' => '1'])
            ->assertRedirect(route('admin.mail-accounts.index'));
        $this->assertDatabaseHas('mail_accounts', ['email' => 'rmi@olipii.com', 'bearer_token' => '', 'is_active' => 1]);
        $this->get('/admin/mail-accounts/create')->assertOk()->assertSee('name="email"', false)->assertDontSee('name="bearer_token"', false);
        $this->get('/admin/mail-accounts/'.MailAccount::first()->id.'/edit')->assertOk()->assertSee('rmi@olipii.com');
    }

    public function test_api_dashboard_uses_new_provider(): void
    {
        $this->account();
        Http::fake(['*' => Http::response([])]);
        $this->getJson('/api/otp/data')->assertOk()->assertJson(['success' => true, 'message_count' => 0]);
        Http::assertSent(fn ($r) => str_contains($r->url(), 'api.internal.temp-mail.io'));
    }

    public function test_expired_410_and_failed_recreation_are_reported(): void
    {
        Http::fakeSequence()->push([], 410)->push([], 422);
        $this->expectException(\Illuminate\Http\Client\RequestException::class);
        app(TempMailClient::class)->messages('rmi@olipii.com');
    }

    public function test_malformed_list_is_rejected(): void
    {
        Http::fake(['*' => Http::response(['unexpected' => []])]);
        $this->expectException(\UnexpectedValueException::class);
        app(TempMailClient::class)->messages('rmi@olipii.com');
    }

    public function test_account_update_changes_email_without_token(): void
    {
        $account = $this->account();
        Http::fake(['*' => Http::response([])]);
        $this->put('/admin/mail-accounts/'.$account->id, ['name' => 'Updated', 'email' => 'other@olipii.com', 'is_active' => '1'])
            ->assertRedirect(route('admin.mail-accounts.index'));
        $this->assertSame('other@olipii.com', $account->fresh()->email);
    }

    public function test_real_missing_mailbox_code_creates_then_reads_inbox(): void
    {
        Http::fakeSequence()->push(['code' => 101, 'message' => 'Email not found'], 400)
            ->push(['email' => 'rmi@olipii.com', 'token' => 'unused'])->push([]);
        $this->assertSame([], app(TempMailClient::class)->messages('rmi@olipii.com'));
        Http::assertSent(fn ($r) => $r->method() === 'GET' && $r->url() === 'https://api.internal.temp-mail.io/api/v3/email/rmi@olipii.com/messages');
        Http::assertSentCount(3);
    }

    public function test_other_bad_request_does_not_recreate_mailbox(): void
    {
        Http::fake(['*' => Http::response(['code' => 999], 400)]);
        try {
            app(TempMailClient::class)->messages('rmi@olipii.com');
            $this->fail('Expected exception');
        } catch (\Illuminate\Http\Client\RequestException $e) {
            $this->assertSame(400, $e->response->status());
        }
        Http::assertSentCount(1);
    }

    public function test_normalized_address_is_not_silently_accepted(): void
    {
        Http::fake(['*' => Http::response(['email' => 'different@olipii.com'])]);
        $this->expectException(\UnexpectedValueException::class);
        app(TempMailClient::class)->createEmail('rmi@olipii.com');
    }
}

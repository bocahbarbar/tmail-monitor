<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

/**
 * HTTP client untuk Cloud Mail Flare Public API v1.
 * Base URL  : config('services.cloudmailflare.base_url')  → https://mail.elnusatour.id
 * API Key   : config('services.cloudmailflare.api_key')   → cmf_v1_xxxx
 */
class CloudFlareMailClient
{
    private function request(): PendingRequest
    {
        return Http::baseUrl(rtrim(config('services.cloudmailflare.base_url'), '/'))
            ->timeout(15)
            ->connectTimeout(5)
            ->asJson()
            ->withHeaders([
                'x-api-key' => config('services.cloudmailflare.api_key'),
                'Accept'    => 'application/json',
            ]);
    }

    /**
     * Ambil daftar email terbaru di mailbox user tertentu.
     *
     * GET /api/public/v1/user_mailbox?username=xxx&limit=50
     *
     * @return array<int, array{id:string, sender:string, subject:string, snippet:string, receivedAt:string, isRead:bool}>
     */
    public function listEmails(string $username, int $limit = 50): array
    {
        $response = $this->request()->get('/api/public/v1/user_mailbox', [
            'username' => $username,
            'limit'    => min($limit, 100),
            'offset'   => 0,
        ]);

        $data = $response->throw()->json();

        if (! ($data['ok'] ?? false)) {
            throw new UnexpectedValueException(
                'CMF user_mailbox error: ' . ($data['error']['message'] ?? 'unknown')
            );
        }

        $emails = $data['data']['emails'] ?? [];

        if (! is_array($emails)) {
            throw new UnexpectedValueException('CMF user_mailbox: format emails tidak valid.');
        }

        return $emails;
    }

    /**
     * Ambil konten lengkap satu email (sekaligus menandai terbaca di CMF).
     *
     * GET /api/public/v1/read_email?email_id=xxx
     *
     * @return array{id:string, sender:string, recipient:string, subject:string, renderedContent:string, receivedAt:string}
     */
    public function readEmail(string $emailId): array
    {
        $response = $this->request()->get('/api/public/v1/read_email', [
            'email_id' => $emailId,
        ]);

        $data = $response->throw()->json();

        if (! ($data['ok'] ?? false)) {
            throw new UnexpectedValueException(
                'CMF read_email error: ' . ($data['error']['message'] ?? 'unknown')
            );
        }

        $email = $data['data'] ?? [];

        if (! is_array($email) || empty($email['id'])) {
            throw new UnexpectedValueException('CMF read_email: format respons tidak valid.');
        }

        return $email;
    }
}

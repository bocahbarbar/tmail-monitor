<?php

namespace App\Services;

use App\Models\MailAccount;
use App\Models\Message;
use App\Models\OtpCode;
use App\Support\OtpExtractor;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Sinkronisasi email dari Cloud Mail Flare ke database lokal.
 *
 * Berbeda dengan TempMailSync (yang pakai temp-mail.io), service ini
 * membaca inbox via Cloud Mail Flare Public API v1 yang kita kontrol sendiri
 * di domain @elnusatour.id.
 *
 * Flow:
 *  1. listEmails(username) → dapat daftar email terbaru
 *  2. Skip email yang message_id-nya sudah ada di DB lokal
 *  3. readEmail(emailId) → dapat renderedContent
 *  4. OtpExtractor::extract(renderedContent) → dapat OTP
 *  5. Simpan Message + OtpCode dalam satu transaksi
 */
class CloudFlareMailSync
{
    public function __construct(private CloudFlareMailClient $client) {}

    /**
     * Sinkronisasi satu MailAccount (provider = cloudflare).
     * Mengembalikan jumlah pesan baru yang berhasil diproses.
     */
    public function sync(MailAccount $account): int
    {
        // Satu kali sync per akun, kunci 60 detik agar tidak bentrok dengan polling paralel
        return Cache::lock('cmf-sync-' . $account->id, 60)->get(function () use ($account) {
            $username = $this->extractUsername($account->email);
            $processed = 0;

            try {
                $emails = $this->client->listEmails($username, limit: 50);
            } catch (\Exception $e) {
                Log::error('[CMF] Gagal ambil daftar email', [
                    'account' => $account->email,
                    'error'   => $e->getMessage(),
                ]);
                return 0;
            }

            foreach ($emails as $item) {
                $emailId = $item['id'] ?? null;
                if (! $emailId) {
                    continue;
                }

                // Skip kalau sudah diproses sebelumnya
                if (Message::where('message_id', $emailId)->exists()) {
                    continue;
                }

                try {
                    $detail = $this->client->readEmail($emailId);

                    // Verifikasi penerima cocok (abaikan alias +suffix)
                    $recipient  = strtolower($detail['recipient'] ?? '');
                    $baseEmail  = strtolower($this->stripAlias($account->email));
                    $baseRecip  = strtolower($this->stripAlias($recipient));

                    if ($baseEmail !== $baseRecip && $baseEmail !== strtolower($recipient)) {
                        Log::warning('[CMF] Penerima tidak cocok, skip', [
                            'account'   => $account->email,
                            'recipient' => $recipient,
                            'email_id'  => $emailId,
                        ]);
                        continue;
                    }

                    // Ambil alamat penerima spesifik jika ada alias (misal: akunmi0911+6178343341@elnusatour.id)
                    // Cloudflare email worker menyimpan alias asli di field snippet: "Inbound email from ... to ALIAS at ..."
                    $originalTo = $this->extractOriginalRecipient($detail['snippet'] ?? '', $recipient);

                    // Gunakan renderedContent untuk extraksi OTP
                    $text = $detail['renderedContent'] ?? ($detail['snippet'] ?? '');
                    $otp  = OtpExtractor::extract($text);

                    $newMessages = DB::transaction(function () use ($detail, $text, $otp, $originalTo, $emailId) {
                        $message = Message::firstOrCreate(
                            ['message_id' => $emailId],
                            [
                                'to_address'      => $originalTo ?: ($detail['user']['email'] ?? ''),
                                'subject'         => $detail['subject'] ?? null,
                                'intro'           => mb_substr($text, 0, 255),
                                'created_at_api'  => $detail['receivedAt'] ?? null,
                                // Simpan seluruh payload untuk audit
                                'raw_json'        => $detail,
                            ]
                        );

                        if (! $message->wasRecentlyCreated) {
                            return 0;
                        }

                        if ($otp) {
                            OtpCode::firstOrCreate(
                                ['message_id' => $emailId],
                                [
                                    'to_address' => $message->to_address,
                                    'otp'        => $otp,
                                    'source'     => $detail['subject'] ?? 'Unknown',
                                    'status'     => 'active',
                                ]
                            );
                        }

                        return 1;
                    });

                    $processed += $newMessages;

                } catch (\Exception $e) {
                    Log::error('[CMF] Gagal proses email', [
                        'email_id' => $emailId,
                        'account'  => $account->email,
                        'error'    => $e->getMessage(),
                    ]);
                }
            }

            if ($processed > 0) {
                $account->increment('message_count', $processed);
            }

            $account->update(['last_fetch_at' => now()]);

            return $processed;
        }) ?? 0;
    }

    /**
     * Ekstrak alamat penerima asli dari snippet jika menggunakan email sub-addressing / alias (+suffix).
     * Contoh format snippet: "Inbound email from noreply@... to AKUNMI0911+6178343341@elnusatour.id at 2026-..."
     */
    private function extractOriginalRecipient(string $snippet, string $fallback): string
    {
        if (preg_match('/to\s+([^\s]+@[^\s]+)\s+at/i', $snippet, $matches)) {
            $extracted = trim($matches[1]);
            if (filter_var($extracted, FILTER_VALIDATE_EMAIL)) {
                return strtolower($extracted);
            }
        }

        return strtolower($fallback);
    }

    /**
     * Ambil username dari email (bagian sebelum @).
     */
    private function extractUsername(string $email): string
    {
        return strtolower(explode('@', $email, 2)[0]);
    }

    /**
     * Hapus alias +suffix dari email.
     * Contoh: akunmi0911+discord@elnusatour.id → akunmi0911@elnusatour.id
     */
    private function stripAlias(string $email): string
    {
        if (! str_contains($email, '@')) {
            return $email;
        }
        [$local, $domain] = explode('@', $email, 2);
        $local = explode('+', $local, 2)[0];

        return $local . '@' . $domain;
    }
}

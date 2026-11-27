<?php

namespace App\Jobs;

use App\Models\MailAccount;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class FetchMailTmMessages implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public $tries = 3;

    public $timeout = 60;

    public function handle(): void
    {
        $accounts = MailAccount::active()->get();

        if ($accounts->isEmpty()) {
            logger()->warning('[MailFetcher] Tidak ada akun aktif. Job berhenti.');
            // Tetap reschedule agar jalan lagi saat akun ditambah
            self::dispatch()->delay(now()->addSeconds(30));

            return;
        }

        foreach ($accounts as $account) {
            try {
                $count = $this->fetchMessages($account);
                logger()->info("[MailFetcher] {$account->email} → {$count} pesan baru");
            } catch (\Exception $e) {
                logger()->error("[MailFetcher] Gagal fetch {$account->email}", [
                    'error' => $e->getMessage(),
                ]);
            }
        }

        // Self-dispatch dengan delay 5 detik → berjalan terus di background
        self::dispatch()->delay(now()->addSeconds(5));
    }

    private function fetchMessages(MailAccount $account): int
    {
        return app(\App\Services\CloudFlareMailSync::class)->sync($account);
    }
}

<?php

namespace App\Services;

use App\Models\MailAccount;
use App\Models\Message;
use App\Models\OtpCode;
use App\Support\OtpExtractor;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class TempMailSync
{
    public function __construct(private TempMailClient $client) {}

    public function sync(MailAccount $account): int
    {
        return Cache::lock('tempmail-sync-'.$account->id, 120)->get(function () use ($account) {
            $processed = 0;
            foreach ($this->client->messages($account->email) as $item) {
                if (Message::where('message_id', $item['id'])->exists()) {
                    continue;
                }
                try {
                    $data = $this->client->message($item['id']);
                    if (strcasecmp($data['to'], $account->email) !== 0) {
                        throw new \UnexpectedValueException('Penerima pesan berbeda dari akun.');
                    }
                    $text = $data['body_text'] ?? '';
                    $html = $data['body_html'] ?? '';
                    $otp = OtpExtractor::extract($text.' '.strip_tags($html));
                    $processed += DB::transaction(function () use ($data, $text, $otp) {
                        $message = Message::firstOrCreate(['message_id' => $data['id']], [
                            'to_address' => $data['to'],
                            'subject' => $data['subject'] ?? null,
                            'intro' => mb_substr($text, 0, 255),
                            'created_at_api' => $data['created_at'] ?? null,
                            'raw_json' => $data,
                        ]);
                        if (! $message->wasRecentlyCreated) {
                            return 0;
                        }
                        if ($otp) {
                            OtpCode::firstOrCreate(['message_id' => $data['id']], [
                                'to_address' => $data['to'], 'otp' => $otp,
                                'source' => $data['subject'] ?? 'Unknown', 'status' => 'active',
                            ]);
                        }

                        return 1;
                    });
                } catch (\Exception $e) {
                    logger()->error('Gagal sinkronisasi pesan temp-mail.io', [
                        'message_id' => $item['id'], 'error' => $e->getMessage(),
                    ]);
                }
            }
            if ($processed) {
                $account->increment('message_count', $processed);
            }
            $account->update(['last_fetch_at' => now()]);

            return $processed;
        }) ?? 0;
    }
}

<?php

namespace App\Jobs;

use App\Models\Message;
use App\Models\OtpCode;
use App\Support\OtpExtractor;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class ResolveMailTmOtp implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public function handle(): void
    {
        $messages = Message::whereNotIn('message_id', OtpCode::select('message_id'))->limit(20)->get();
        foreach ($messages as $message) {
            $data = $message->raw_json ?? [];
            // Use stored bodies: historical mail.tm messages remain readable locally.
            $html = $data['body_html'] ?? $data['html'] ?? '';
            $html = is_array($html) ? implode(' ', $html) : $html;
            $otp = OtpExtractor::extract(($data['body_text'] ?? $data['text'] ?? $message->intro).' '.strip_tags($html));
            if ($otp) {
                OtpCode::firstOrCreate(['message_id' => $message->message_id], [
                    'to_address' => $message->to_address, 'otp' => $otp,
                    'source' => $message->subject ?? 'Unknown', 'status' => 'active',
                ]);
            }
        }
    }
}

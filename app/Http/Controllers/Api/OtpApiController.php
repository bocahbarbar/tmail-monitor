<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\MailAccount;
use App\Models\OtpCode;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

class OtpApiController extends Controller
{
    /**
     * POST /api/otp
     * Ambil OTP terbaru yang:
     *  1. Dibuat dalam 1 menit terakhir
     *  2. Belum pernah dibaca (read_at IS NULL)
     * Setelah diambil, langsung ditandai read_at = now()
     */
    public function getLatestOtp(Request $request)
    {
        $email = $request->input('email');
        $cutoff = Carbon::now()->subMinutes(3); // 3 menit — beri ruang untuk proses login paralel

        $otp = OtpCode::where('to_address', $email)
            ->whereNull('read_at')                    // belum pernah dibaca
            ->where('created_at', '>=', $cutoff)      // maks 1 menit lalu
            ->orderBy('created_at', 'desc')
            ->first();

        if (! $otp) {
            return response()->json([
                'success' => false,
                'email' => $email,
                'message' => 'No fresh OTP found (either expired >3min or already read)',
            ], 200);
        }

        // Tandai sudah dibaca
        $otp->update(['read_at' => Carbon::now()]);

        return response()->json([
            'success' => true,
            'email' => $email,
            'otp' => $otp->otp,
            'source' => $otp->source,
            'status' => $otp->status,
            'created_at' => $otp->created_at->format('Y-m-d H:i:s'),
            'read_at' => $otp->read_at->format('Y-m-d H:i:s'),
            'age_seconds' => $otp->created_at->diffInSeconds(Carbon::now()),
        ]);
    }

    /**
     * POST /api/otp/all
     * Ambil 10 OTP terbaru (termasuk yang sudah dibaca), untuk keperluan debug/log.
     */
    public function getAllOtp(Request $request)
    {
        $email = $request->input('email');

        $otps = OtpCode::where('to_address', $email)
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get(['otp', 'source', 'status', 'created_at', 'read_at']);

        return response()->json([
            'success' => true,
            'email' => $email,
            'count' => $otps->count(),
            'data' => $otps,
        ]);
    }

    /**
     * POST /api/otp/test-inject
     * [TEST ONLY] Simulasikan email masuk, ekstrak OTP, simpan ke DB.
     * Body JSON: { "email": "test@example.com", "subject": "...", "body": "Kode OTP kamu adalah 123456" }
     */
    public function testInject(Request $request)
    {
        $email = $request->input('email', 'test@example.com');
        $subject = $request->input('subject', 'Test OTP Email');
        $body = $request->input('body', '');

        if (! $body) {
            return response()->json([
                'success' => false,
                'message' => 'Field "body" wajib diisi dengan isi email yang mengandung OTP.',
            ], 422);
        }

        $otp = $this->extractOtp($body);

        if (! $otp) {
            return response()->json([
                'success' => false,
                'email' => $email,
                'subject' => $subject,
                'body' => $body,
                'message' => 'Tidak ada OTP yang berhasil diekstrak dari body email. Pastikan ada angka 4–8 digit.',
            ], 200);
        }

        $record = OtpCode::create([
            'message_id' => 'TEST-'.uniqid(),
            'to_address' => $email,
            'otp' => $otp,
            'source' => $subject,
            'status' => 'active',
        ]);

        return response()->json([
            'success' => true,
            'email' => $email,
            'subject' => $subject,
            'body' => $body,
            'otp_found' => $otp,
            'otp_length' => strlen($otp),
            'message_id' => $record->message_id,
            'created_at' => $record->created_at->format('Y-m-d H:i:s'),
            'note' => 'OTP berhasil disimpan ke DB. Sekarang bisa dicek via POST /api/otp',
        ], 201);
    }

    /**
     * GET /api/otp/data
     * Fetch messages dari semua mail accounts aktif, return OTP 2 menit terakhir.
     * Digunakan oleh dashboard OTP monitor (menggantikan /admin/otp/data).
     */
    public function fetchData()
    {
        try {
            $messageCount = $this->fetchAllAccountMessages();

            $fiveMinutesAgo = now()->subMinutes(2);
            $otps = OtpCode::where('created_at', '>=', $fiveMinutesAgo)
                ->orderBy('created_at', 'desc')
                ->get();

            return response()->json([
                'success' => true,
                'data' => $otps,
                'message_count' => $messageCount,
                'otp_count' => count($otps),
                'timestamp' => now()->format('Y-m-d H:i:s'),
            ]);

        } catch (\Illuminate\Database\QueryException $e) {
            if (strpos($e->getMessage(), "doesn't exist") !== false) {
                return response()->json([
                    'success' => false,
                    'error' => 'Database tables not found. Please run setup first.',
                    'setup_url' => url('/admin/otp/setup-db'),
                    'data' => [],
                    'timestamp' => now()->format('Y-m-d H:i:s'),
                ], 500);
            }

            return response()->json([
                'success' => false,
                'error' => 'Database error: '.$e->getMessage(),
                'data' => [],
                'timestamp' => now()->format('Y-m-d H:i:s'),
            ], 500);

        } catch (\Exception $e) {
            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
                'data' => [],
                'timestamp' => now()->format('Y-m-d H:i:s'),
            ], 500);
        }
    }

    private function fetchAllAccountMessages()
    {
        $accounts = MailAccount::active()->get();
        if ($accounts->isEmpty()) {
            return 0;
        }

        $totalProcessed = 0;
        foreach ($accounts as $account) {
            try {
                $count = $this->fetchTempMailMessages($account);
                $totalProcessed += $count;
            } catch (\Exception $e) {
                logger()->error("Failed to fetch messages for {$account->email}", ['error' => $e->getMessage()]);

                continue;
            }
        }

        return $totalProcessed;
    }

    private function fetchTempMailMessages($account)
    {
        return app(\App\Services\TempMailSync::class)->sync($account);
    }

    private function extractOtp($text)
    {
        return \App\Support\OtpExtractor::extract($text);
    }
}

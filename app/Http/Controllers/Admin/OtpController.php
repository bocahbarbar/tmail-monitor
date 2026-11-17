<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\OtpCode;

class OtpController extends Controller
{
    public function index()
    {
        return view('admin.otp.index');
    }

    public function data()
    {
        try {
            // Fetch messages dari semua mail accounts yang aktif
            $messageCount = $this->fetchAllAccountMessages();

            // Get OTP codes - hanya 5 menit terakhir untuk performa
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
            // Database error (table not found, etc)
            if (strpos($e->getMessage(), "doesn't exist") !== false) {
                return response()->json([
                    'success' => false,
                    'error' => 'Database tables not found. Please run setup first.',
                    'setup_url' => url('/admin/otp/setup-db'),
                    'data' => [],
                    'timestamp' => now()->format('Y-m-d H:i:s'),
                ], 500);
            }

            logger()->error('Database error in OTP data', [
                'error' => $e->getMessage(),
            ]);

            return response()->json([
                'success' => false,
                'error' => 'Database error: '.$e->getMessage(),
                'data' => [],
                'timestamp' => now()->format('Y-m-d H:i:s'),
            ], 500);

        } catch (\Exception $e) {
            logger()->error('Error fetching temp-mail.io data', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            return response()->json([
                'success' => false,
                'error' => $e->getMessage(),
                'data' => [],
                'timestamp' => now()->format('Y-m-d H:i:s'),
            ], 500);
        }
    }

    public function testApi()
    {
        $account = \App\Models\MailAccount::active()->first();
        if (! $account) {
            return response()->json(['success' => false, 'error' => 'Tidak ada akun aktif.'], 422);
        }

        return app(MailAccountController::class)->testConnection($account);
    }

    private function fetchAllAccountMessages()
    {
        $accounts = \App\Models\MailAccount::active()->get();

        if ($accounts->isEmpty()) {
            logger()->warning('No active mail accounts found');

            return 0;
        }

        $totalProcessed = 0;

        foreach ($accounts as $account) {
            try {
                $count = $this->fetchTempMailMessages($account);
                $totalProcessed += $count;

                logger()->info("Account {$account->email} fetched {$count} messages");
            } catch (\Exception $e) {
                logger()->error("Failed to fetch messages for {$account->email}", [
                    'error' => $e->getMessage(),
                ]);

                continue;
            }
        }

        return $totalProcessed;
    }

    private function fetchTempMailMessages($account)
    {
        return app(\App\Services\TempMailSync::class)->sync($account);
    }
}

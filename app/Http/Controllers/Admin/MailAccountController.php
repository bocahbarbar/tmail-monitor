<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\MailAccount;
use App\Services\CloudFlareMailClient;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class MailAccountController extends Controller
{
    public function index()
    {
        $accounts = MailAccount::orderBy('created_at', 'desc')->get();

        return view('admin.mail-accounts.index', compact('accounts'));
    }

    public function create()
    {
        return view('admin.mail-accounts.create');
    }

    private function validated(Request $request, ?MailAccount $account = null): array
    {
        $request->merge(['email' => strtolower(trim((string) $request->input('email')))]);
        $data = $request->validate([
            'name' => 'required|string|max:255',
            'email' => ['required', 'email', 'max:255', Rule::unique('mail_accounts')->ignore($account?->id)],
            'is_active' => 'nullable|boolean',
            'notes' => 'nullable|string',
        ]);
        $data['is_active'] = $request->boolean('is_active');
        $data['domain'] = '@'.explode('@', $data['email'], 2)[1];
        $data['provider'] = 'cloudflare';
        $data['bearer_token'] = '';
        $data['account_id'] = null;
        $data['quota'] = null;
        $data['used'] = null;
        $data['is_disabled'] = false;
        $data['is_deleted'] = false;

        return $data;
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $username = explode('@', $data['email'], 2)[0];
        try {
            app(CloudFlareMailClient::class)->listEmails($username, 5);
        } catch (\Exception $e) {
            // Jika akun baru belum ada email, tetap boleh lanjut jika respon bukan auth error
            logger()->warning('Cek awal CMF mailbox: ' . $e->getMessage());
        }
        MailAccount::create($data);

        return redirect()->route('admin.mail-accounts.index')->with('success', 'Mail account Cloud Mail Flare berhasil ditambahkan!');
    }

    public function edit(MailAccount $mailAccount)
    {
        return view('admin.mail-accounts.edit', compact('mailAccount'));
    }

    public function update(Request $request, MailAccount $mailAccount)
    {
        $data = $this->validated($request, $mailAccount);
        $mailAccount->update($data);

        return redirect()->route('admin.mail-accounts.index')->with('success', 'Mail account berhasil diupdate!');
    }

    public function destroy(MailAccount $mailAccount)
    {
        $mailAccount->delete();

        return redirect()->route('admin.mail-accounts.index')->with('success', 'Mail account berhasil dihapus!');
    }

    public function toggleStatus(MailAccount $mailAccount)
    {
        $mailAccount->update(['is_active' => ! $mailAccount->is_active]);

        return response()->json(['success' => true, 'is_active' => $mailAccount->is_active, 'message' => 'Status berhasil diubah']);
    }

    public function testConnection(MailAccount $mailAccount)
    {
        try {
            $username = explode('@', $mailAccount->email, 2)[0];
            $emails = app(CloudFlareMailClient::class)->listEmails($username, 10);

            return response()->json([
                'success' => true,
                'status_code' => 200,
                'message_count' => count($emails),
                'response' => $emails,
            ]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 502);
        }
    }

    public function refreshAccountInfo(MailAccount $mailAccount)
    {
        try {
            $username = explode('@', $mailAccount->email, 2)[0];
            app(CloudFlareMailClient::class)->listEmails($username, 1);
            $data = ['domain' => '@'.explode('@', $mailAccount->email, 2)[1], 'is_disabled' => false, 'is_deleted' => false];
            $mailAccount->update($data);

            return response()->json(['success' => true, 'message' => 'Email siap digunakan.', 'data' => $data]);
        } catch (\Exception $e) {
            return response()->json(['success' => false, 'error' => $e->getMessage()], 502);
        }
    }
}

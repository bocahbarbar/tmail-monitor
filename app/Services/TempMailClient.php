<?php

namespace App\Services;

use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use UnexpectedValueException;

class TempMailClient
{
    private function request(): PendingRequest
    {
        return Http::baseUrl(rtrim(config('services.tempmail.base_url'), '/'))
            ->timeout(15)->connectTimeout(5)->asJson()->withHeaders([
                'Accept' => '*/*',
                'Application-Name' => 'web',
                'Application-Version' => config('services.tempmail.application_version'),
                'Origin' => 'https://temp-mail.io',
                'Referer' => 'https://temp-mail.io/',
                'X-CORS-Header' => config('services.tempmail.cors_header'),
            ]);
    }

    public function createEmail(string $email): array
    {
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Alamat email tidak valid.');
        }
        [$name, $domain] = explode('@', $email, 2);
        $data = $this->request()->post('/email/new', compact('name', 'domain'))->throw()->json();
        if (! is_array($data) || ($data['email'] ?? null) !== $email) {
            throw new UnexpectedValueException('API tidak mengembalikan alamat email yang diminta.');
        }

        return $data;
    }

    public function messages(string $email): array
    {
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            throw new \InvalidArgumentException('Alamat email tidak valid.');
        }
        $path = '/email/'.str_replace('%40', '@', rawurlencode($email)).'/messages';
        $response = $this->request()->get($path);
        // Only a missing/expired mailbox should trigger recreation, never auth or rate-limit errors.
        if (in_array($response->status(), [404, 410], true)
            || ($response->status() === 400 && $response->json('code') === 101)) {
            $this->createEmail($email);
            $response = $this->request()->get($path);
        }
        $data = $response->throw()->json();
        if (! is_array($data) || ! array_is_list($data)) {
            throw new UnexpectedValueException('Format daftar pesan temp-mail.io tidak valid.');
        }
        foreach ($data as $message) {
            if (! is_array($message) || empty($message['id'])) {
                throw new UnexpectedValueException('Pesan temp-mail.io tidak memiliki ID.');
            }
        }

        return $data;
    }

    public function message(string $id): array
    {
        $data = $this->request()->get('/message/'.rawurlencode($id))->throw()->json();
        if (! is_array($data) || ($data['id'] ?? null) !== $id || ! is_string($data['to'] ?? null)) {
            throw new UnexpectedValueException('Format detail pesan temp-mail.io tidak valid.');
        }

        return $data;
    }
}

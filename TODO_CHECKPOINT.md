# TODO & Checkpoint Migrasi OTP: kode.elnusatour

**Project:** `kode.elnusatour` (`bocahbarbar/tmail-monitor`)  
**Target Mail Server:** `https://mail.elnusatour.id` (Cloud-Mail-Flare)  
**Host Target:** VPS `72.62.120.180` (`/root/bot/tmail-monitor`, PM2 process `tmail-worker`)  
**Base Mailbox:** `akunmi0911` (menampung semua `akunmi0911+<passport>@elnusatour.id`)  
**Tanggal Dibuat:** 23 November 2026  

---

## 📋 Daftar Checkpoint & Status

### [ ] Checkpoint 1: Konfigurasi Services & Environment
- [ ] 1.1 Tambahkan konfigurasi `cmf` di `config/services.php`:
  - `base_url`: default `https://mail.elnusatour.id`
  - `api_key`: diambil dari env `CMF_API_KEY`
  - `mailbox_user`: default `akunmi0911`
- [ ] 1.2 Update `.env.example` dengan variabel baru (`CMF_BASE_URL`, `CMF_API_KEY`, `CMF_MAILBOX_USER`).
- [ ] 1.3 Setup `CMF_API_KEY` pada file `.env` di VPS `/root/bot/tmail-monitor/.env`.
- **Kriteria Lolos:** Config dapat diakses via `config('services.cmf.*')` tanpa error.

---

### [ ] Checkpoint 2: Core Client `CloudMailFlareClient`
- [ ] 2.1 Buat class `app/Services/CloudMailFlareClient.php`:
  - Request dengan headers:
    - `x-api-key`: `CMF_API_KEY`
    - `User-Agent`: `Mozilla/5.0 (Windows NT 10.0; Win64; x64) kode.elnusatour/2.0`
    - `Accept`: `application/json`
  - Method `userMailbox(string $username, int $limit = 20)`: memanggil `GET /api/public/v1/user_mailbox`.
  - Method `readEmail(string $emailId)`: memanggil `GET /api/public/v1/read_email`.
- [ ] 2.2 Tangani error handling (401, 403, 404, 429) dengan logging yang informatif.
- **Kriteria Lolos:** Response dari mail server ter-parse dengan benar (id, sender, recipient, subject, renderedContent).

---

### [ ] Checkpoint 3: Sinkronisasi Pesan & Ekstraksi OTP
- [ ] 3.1 Refactor / buat `app/Services/TempMailSync.php` (atau `MailSyncService`):
  - Ambil list email dari mailbox induk (`akunmi0911`).
  - Cek apakah `message_id` sudah pernah tersimpan di tabel `messages`.
  - Jika pesan baru:
    - Panggil `readEmail($item['id'])`.
    - Ambil email jemaah spesifik dari `recipient` (format `akunmi0911+<passport>@elnusatour.id`).
    - Ekstrak OTP dari `renderedContent` via `OtpExtractor::extract()`.
    - Simpan entri baru ke tabel `messages` (simpan `to_address = recipient`).
    - Simpan entri baru ke tabel `otp_codes` (simpan `to_address = recipient`, `otp`, `source = subject`, `status = active`).
    - Update `message_count` dan `last_fetch_at` pada akun terkait.
- [ ] 3.2 Update `app/Jobs/FetchMailTmMessages.php`:
  - Polling mailbox terpusat secara efisien (1 query ke Cloud-Mail-Flare alih-alih 180+ query berulang).
  - Pastikan self-dispatch delay tetap berjalan (5 detik).
- **Kriteria Lolos:** Pesan baru dari `mail.elnusatour.id` otomatis masuk ke `messages` dan `otp_codes` dengan `to_address` yang valid.

---

### [ ] Checkpoint 4: Pembersihan Kode Warisan (Legacy Cleanup)
- [ ] 4.1 Hapus ketergantungan pada `api.internal.temp-mail.io` dan file draft lama (`EmailflareClient.php` yang mengarah ke `inbox.elnusatour.id`).
- [ ] 4.2 Rapikan `app/Http/Controllers/Admin/MailAccountController.php` dan `app/Http/Controllers/Admin/OtpController.php`.
- [ ] 4.3 Pastikan controller `OtpApiController.php` tetap melayani `POST /api/otp` dengan format response kompatibel untuk bot Nusuk.
- **Kriteria Lolos:** Tidak ada lagi panggilan ke domain selain `https://mail.elnusatour.id`.

---

### [ ] Checkpoint 5: Unit & Feature Testing
- [ ] 5.1 Buat test suite baru `tests/Feature/CloudMailFlareTest.php` untuk memvalidasi:
  - Integrasi HTTP client dengan mock response Cloud-Mail-Flare.
  - Alur sinkronisasi: pembuatan baris `messages` dan ekstraksi OTP ke `otp_codes`.
  - Endpoint `POST /api/otp` mengembalikan OTP sesuai email jemaah dan menandai `read_at`.
- [ ] 5.2 Jalankan unit/feature test.
- **Kriteria Lolos:** Seluruh test suite pass (hijau).

---

### [ ] Checkpoint 6: Deployment ke VPS Production
- [ ] 6.1 Sinkronkan perubahan kode ke git repository (`bocahbarbar/tmail-monitor`).
- [ ] 6.2 Pull kode terbaru di VPS `/root/bot/tmail-monitor`.
- [ ] 6.3 Jalankan config clear / cache clear:
  - `php artisan config:clear`
  - `php artisan cache:clear`
- [ ] 6.4 Restart worker background:
  - `pm2 restart tmail-worker`
- **Kriteria Lolos:** Status `tmail-worker` di PM2 `online` dan log tidak menunjukkan uncaught exceptions.

---

### [ ] Checkpoint 7: Verifikasi End-to-End Live
- [ ] 7.1 Pantau log worker `pm2 logs tmail-worker --lines 50`.
- [ ] 7.2 Uji live query endpoint `POST https://kode.elnusatour.id/api/otp` dengan payload dummy / akun uji.
- [ ] 7.3 Periksa tampilan dashboard web `https://kode.elnusatour.id/admin/otp`.
- **Kriteria Lolos:** Worker berjalan stabil tanpa error rate-limit/auth, dan OTP baru dapat terbaca dengan sempurna.

---

## 🔄 Prosedur Rollback Cepat
Jika terjadi masalah kritis di production:
1. Simpan commit hash stabil saat ini: `git rev-parse HEAD`.
2. Rollback kode di VPS:
   ```bash
   cd /root/bot/tmail-monitor
   git reset --hard <commit_sebelumnya>
   php artisan config:clear
   pm2 restart tmail-worker
   ```
3. Data OTP dan riwayat pesan di database MySQL tidak terpengaruh karena hanya operasi `INSERT`/`UPDATE` baris baru.

# Deploy TriadGO ke Railway (gratis)

Paket yang dipakai: **Railway Free**, $0, tanpa kartu kredit. Kalau jatah $5 per bulan habis, web berhenti sampai bulan berikutnya dan data tetap ada. **Jangan klik Upgrade dan jangan isi kartu**, maka tidak akan ada tagihan.

## 1. Siapkan kunci

- **APP_KEY** baru. Jalankan di folder proyek, lalu salin hasilnya:

  ```
  php artisan key:generate --show
  ```
- **Midtrans** (sandbox): di https://dashboard.sandbox.midtrans.com buka Settings > Access Keys, buat Server Key baru. Yang lama sudah pernah ada di GitHub.
- **Brevo** (email, gratis 300 per hari): daftar di https://www.brevo.com, lalu buat API key di menu SMTP & API > API Keys. Tambahkan Gmail kamu di Senders. Kolom ini boleh dikosongkan dulu, web tetap jalan tanpa email.

## 2. Buat proyek di Railway

1. Buka https://railway.com lalu masuk dengan GitHub.
2. **New Project > Deploy from GitHub repo**, pilih repo TriadGo. Kalau tidak muncul, pemilik repo yang harus memberi izin.
   Pilihan lain: Fork repo ini ke akun GitHub kamu (hilangkan centang "Copy the main branch only"), lalu pilih hasil fork itu.
   **Penting:** di layanan web > **Settings > Source**, ganti branch ke `deploy-railway`. Branch `main` masih versi lama. Deploy pertama boleh gagal karena variabelnya belum diisi.
3. Di kanvas proyek, klik **Create > Database > MySQL**. Biarkan namanya `MySQL`.
4. Klik **Create > Bucket**, beri nama `uploads`.
5. Klik layanan web > **Settings > Networking > Generate Domain**. Ini alamat web kamu.

6. Masih di **Settings**, bagian **Deploy** (Railway tidak lagi membaca `railway.json` untuk layanan baru, jadi isi sendiri):
   - **Add pre-deploy step**: `sh deploy/release.sh`. Ini membuat tabel, data contoh, dan akun admin.
   - **Healthcheck**: `/up`
   - **Serverless**: aktifkan, supaya jatah gratis lebih awet.

## 3. Isi variabel

Layanan web > **Variables > Raw Editor**, tempel ini dan isi bagian yang kosong:

```
APP_NAME=TriadGO
APP_ENV=production
APP_DEBUG=false
APP_KEY=
APP_URL=https://${{RAILWAY_PUBLIC_DOMAIN}}
TRUSTED_PROXIES=*
LOG_CHANNEL=stderr

DB_CONNECTION=mysql
DB_HOST=${{MySQL.MYSQLHOST}}
DB_PORT=${{MySQL.MYSQLPORT}}
DB_DATABASE=${{MySQL.MYSQLDATABASE}}
DB_USERNAME=${{MySQL.MYSQLUSER}}
DB_PASSWORD=${{MySQL.MYSQLPASSWORD}}

SESSION_DRIVER=database
SESSION_SECURE_COOKIE=true
CACHE_STORE=database
QUEUE_CONNECTION=database

AWS_BUCKET=${{uploads.BUCKET}}
AWS_ACCESS_KEY_ID=${{uploads.ACCESS_KEY_ID}}
AWS_SECRET_ACCESS_KEY=${{uploads.SECRET_ACCESS_KEY}}
AWS_DEFAULT_REGION=${{uploads.REGION}}
AWS_ENDPOINT=${{uploads.ENDPOINT}}

MIDTRANS_MERCHANT_ID=
MIDTRANS_SERVER_KEY=
MIDTRANS_CLIENT_KEY=
MIDTRANS_IS_PRODUCTION=false

MAIL_MAILER=log
BREVO_KEY=
MAIL_FROM_ADDRESS=
MAIL_FROM_NAME=TriadGO
MAIL_ORDER_COPY=

ADMIN_EMAIL=
ADMIN_PASSWORD=
DEMO_DATA=true
```

- `ADMIN_PASSWORD` minimal 12 karakter. Akun admin dibuat otomatis saat deploy pertama.
- `DEMO_DATA=true` mengisi database kosong dengan contoh produk. Pakai `false` kalau mau mulai kosong. Akun contoh tidak bisa dipakai login, jadi buat akun importir dan eksportir lewat Sign Up.
- Setelah `BREVO_KEY` dan `MAIL_FROM_ADDRESS` terisi, ubah `MAIL_MAILER` menjadi `brevo`.

Klik **Deploy**. Build pertama biasanya butuh beberapa menit.

## 4. Setelah web hidup

1. Buka alamatnya dan coba login admin di `/login`.
2. Hapus `ADMIN_PASSWORD` dari Variables, karena akunnya sudah dibuat.
3. Alamat notifikasi Midtrans dikirim otomatis dari `APP_URL`. Hapus alamat ngrok lama di dashboard Midtrans.
4. Build ulang aplikasi Android dengan alamat baru:

   ```
   flutter build apk --release --dart-define=API_URL=https://ALAMAT-KAMU.up.railway.app/api
   ```

## Perlu diketahui

- Web tertidur setelah 5 sampai 10 menit tidak dipakai. Pembukaan pertama lebih lama dan kadang muncul error 502 atau 500. Tunggu sebentar lalu muat ulang.
- Akun baru mendapat trial 30 hari. Setelah itu pilih paket **Free** di https://railway.com/workspace/plans lalu Redeploy.
- Setiap push ke branch yang dipilih akan men-deploy versi baru.

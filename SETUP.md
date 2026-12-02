# Menjalankan website Vercel dengan database Laragon

Website statis disajikan oleh Vercel. Endpoint PHP di komputer Anda mengakses MySQL Laragon, sementara Vercel Function meneruskan permintaan website ke endpoint tersebut melalui Cloudflare Tunnel. MySQL tidak dibuka langsung ke internet.

> **Penting:** komputer yang menjalankan Laragon harus tetap menyala dan terhubung ke internet. Apache, MySQL, dan Cloudflare Tunnel harus terus aktif. Jika salah satunya berhenti, fungsi login dan penyimpanan data tidak dapat digunakan. Gunakan setup ini untuk uji coba; layanan database/server online lebih andal untuk penggunaan produksi.

## 1. Siapkan file di Laragon

1. Salin seluruh repository ke `C:\laragon\www\absensi-kai`.
2. Pastikan folder tersebut memuat `api.php`, `config.php`, `database.sql`, dan folder `public`.
3. Jalankan Apache dan MySQL dari Laragon menggunakan **Start All**.
4. Jalankan seluruh isi `database.sql` di HeidiSQL atau phpMyAdmin. Pastikan database `kai_absensi` dan tabel `users` serta `attendance` sudah ada.
5. Salin `config.local.php.example` menjadi `config.local.php`. File lokal ini diabaikan Git dan tidak diunggah ke GitHub.
6. Ganti nilai `KAI_PROXY_TOKEN` di `config.local.php` dengan rahasia acak yang panjang. Gunakan nilai yang sama untuk environment variable Vercel nanti. Jangan commit atau membagikan token tersebut.
7. Jika kredensial MySQL Laragon berbeda, sesuaikan `DB_HOST`, `DB_NAME`, `DB_USER`, dan `DB_PASSWORD` di `config.local.php`.

Pastikan endpoint PHP lokal dapat dijalankan oleh Apache melalui:

```text
http://localhost/absensi-kai/api.php?action=me
```

Balasan `Akses ditolak` tanpa header token menandakan PHP berjalan dan perlindungan endpoint aktif.

## 2. Hubungkan Laragon menggunakan Cloudflare Tunnel

1. Pasang `cloudflared` dari dokumentasi resmi Cloudflare pada komputer yang menjalankan Laragon.
2. Di PowerShell, jalankan tunnel ke Apache:

   ```powershell
   cloudflared tunnel --url http://localhost:80
   ```

3. Tunggu sampai terminal menampilkan URL HTTPS, misalnya `https://contoh-random.trycloudflare.com`. Jangan tutup terminal tersebut.
4. Uji endpoint melalui URL tunnel dengan path aplikasi:

   ```text
   https://contoh-random.trycloudflare.com/absensi-kai/api.php?action=me
   ```

   Tanpa token hasilnya seharusnya `Akses ditolak`; ini memastikan tunnel mencapai endpoint PHP. Jika mendapat 404, periksa nama folder aplikasi, Apache, dan port.

Quick Tunnel biasanya memberikan URL sementara yang dapat berubah setelah tunnel dimulai ulang. Jika URL berubah, perbarui `LARAGON_API_URL` di Vercel dan deploy ulang. Untuk URL tetap, siapkan named Cloudflare Tunnel dan hostname milik Anda.

## 3. Deploy frontend ke Vercel

1. Push repository ke GitHub. Jangan menambahkan `config.local.php` atau token ke repository.
2. Di Vercel, impor repository tersebut sebagai project. Biarkan Root Directory di folder repository dan gunakan konfigurasi dari `vercel.json`.
3. Buka **Project Settings → Environment Variables** dan tambahkan untuk environment Production:

   | Nama | Nilai |
   | --- | --- |
   | `LARAGON_API_URL` | URL lengkap endpoint PHP, contoh `https://contoh-random.trycloudflare.com/absensi-kai/api.php` |
   | `LARAGON_PROXY_TOKEN` | Nilai rahasia yang sama persis dengan `KAI_PROXY_TOKEN` di `config.local.php` |

4. Simpan environment variables lalu lakukan **Redeploy** deployment Production terbaru.
5. Buka domain Vercel. Halaman HTML, CSS, dan JavaScript dilayani dari folder `public`; Vercel Function `/api/bridge` meneruskan API ke Laragon.

## 4. Pastikan layanan tetap berjalan

Untuk memakai website setelah deployment:

- Laragon dan MySQL harus aktif.
- Apache harus aktif.
- Terminal `cloudflared` harus tetap berjalan.
- Komputer harus tetap menyala dan terhubung ke internet.
- URL tunnel harus sama dengan nilai `LARAGON_API_URL` di Vercel.

Jangan membuka atau meneruskan port MySQL `3306` ke internet. Tunnel hanya diarahkan ke Apache; endpoint API juga memerlukan token rahasia.

## Batasan keamanan QR

QR saat ini hanya diperiksa apakah teksnya diawali `KAI-D2-MASUK` atau `KAI-D2-PULANG`. QR belum memiliki tanda tangan, masa berlaku, atau verifikasi keaslian; jangan gunakan mekanisme ini untuk absensi produksi.

## Jika terjadi masalah

- **Halaman Vercel kosong/404:** periksa status deployment, pastikan `public/index.html` ada, lalu periksa deployment logs.
- **“API belum dikonfigurasi di Vercel”:** tambahkan kedua environment variables di atas dan redeploy.
- **“Server Laragon tidak dapat dihubungi”:** pastikan Laragon dan tunnel aktif, lalu cek `LARAGON_API_URL` dan path `/absensi-kai/api.php`.
- **“Akses ditolak” dari aplikasi:** pastikan `KAI_PROXY_TOKEN` dan `LARAGON_PROXY_TOKEN` sama persis.
- **Koneksi database gagal:** pastikan MySQL aktif, SQL sudah dijalankan, dan konfigurasi DB di `config.local.php` benar.
- **Kamera QR tidak aktif:** izinkan akses kamera di browser. Website Vercel memakai HTTPS; pustaka `jsQR` dimuat dari CDN.

Data pengguna dan absensi tetap berada di MySQL Laragon. File yang sebelumnya disimpan di `localStorage` tidak otomatis dipindahkan.

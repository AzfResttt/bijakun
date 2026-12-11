# Bijakun

**E-course akuntansi berbayar**: materi video per bab, latihan soal yang dinilai server lengkap dengan pembahasan, simulasi UTS/UAS, statistik progres, komunitas dan chat, live teaching, serta sertifikat kelulusan.

Live: **https://bijakun.moonsonata.online**

![Landing page Bijakun](docs/screenshots/landing.png)

> **Catatan isi repo.** Repo ini publik dengan izin pemilik ide. Materi, video, dan bank soal asli Bijakun (berbayar)
> **tidak** disertakan. Tujuh bab dan 14 soal di `database/` hanyalah **data contoh** yang ditulis khusus untuk demo.
> Konfigurasi server, data pengguna, dan file unggahan juga tidak ikut.

## Masalah yang diselesaikan & untuk siapa

**Untuk siapa:** pejuang akuntansi, terutama mahasiswa dan siapa pun yang sedang belajar dasar akuntansi
secara mandiri, paling sering dari HP, dan sedang bersiap menghadapi UTS atau UAS.

**Masalahnya:**
- Materi dasar akuntansi tersebar di banyak tempat dan tidak berurutan, padahal tiap bab saling bergantung
  (persamaan dasar → debit-kredit → jurnal → buku besar → neraca saldo → penyesuaian → laporan keuangan).
- Latihan soal biasanya tanpa umpan balik: pelajar tahu jawabannya salah, tetapi tidak tahu kenapa.
- Pelajar sulit melihat bab mana yang sudah dikuasai dan mana yang perlu diulang sebelum ujian.
- Belajar sendirian membuat cepat kehilangan ritme.

**Yang ditawarkan Bijakun:**
- Alur belajar bab demi bab: video, PDF materi, lalu latihan.
- Latihan yang dinilai langsung, lengkap dengan pembahasan, plus simulasi UTS dan UAS dari campuran bab.
- Statistik progres: grafik performa, penguasaan per bab, XP, streak, dan peringkat.
- Komunitas, chat grup, chat pribadi, dan live teaching supaya tidak belajar sendirian.
- Model freemium: bab awal gratis, Premium sebagai langkah lanjut dengan harga yang jelas.

## Tampilan

| Beranda | Belajar | Latihan soal |
|---|---|---|
| ![Beranda](docs/screenshots/beranda.png) | ![Belajar](docs/screenshots/belajar.png) | ![Latihan](docs/screenshots/latihan.png) |

| Komunitas (Explore) | Chat grup | HP |
|---|---|---|
| ![Komunitas](docs/screenshots/komunitas.png) | ![Chat](docs/screenshots/chat.png) | ![Komunitas di HP](docs/screenshots/mobile-komunitas.png) |

## Fitur

- **Belajar per bab**: video (upload atau YouTube) dengan progres tonton yang dihitung server, plus PDF materi.
- **Latihan soal**: kunci jawaban tidak pernah dikirim ke browser. Server memeriksa tiap jawaban satu kali, menghitung skor, lalu memberi XP hanya untuk rekor baru.
- **Paket Siap UTS & UAS**: simulasi ujian dari campuran soal beberapa bab.
- **Paket langganan** Free / Premium Lite / PRO / Expert. Hak akses dicek di server (lihat tabel di bawah). Pembayaran masih simulasi.
- **Statistik**: grafik performa harian/mingguan, peringkat XP, streak, penguasaan per bab, riwayat kuis.
- **Komunitas**:
  - tab Explore berisi timeline postingan (teks + 1 gambar), balasan, dan suka;
  - tab Messages berisi grup umum, grup buatan pengguna, dan chat pribadi lewat @username, lengkap dengan jumlah pesan belum dibaca.
- **Moderasi**: lapor konten. Setelah 3 laporan, konten otomatis disembunyikan. Panel admin bisa menghapus konten atau memblokir pengguna.
- **Live Teaching**: jadwal diatur admin, ruang live dengan video, PDF, komentar, dan progres.
- **Sertifikat** kelulusan dengan halaman cek keaslian publik.
- **Akun**: daftar dengan verifikasi OTP email, lupa password, kunci sementara setelah 5 kali salah login.
- **Panel Admin Konten**: kelola materi, video (upload per potongan 4 MB), PDF, dan bank soal tanpa menyentuh kode.
- **Landing page** untuk pengunjung yang belum login, termasuk contoh soal interaktif.
- **Responsif**: Komunitas dan chat di HP tampil layar penuh dengan menu ⋮.

| Fitur | Free | Lite | PRO | Expert |
|---|---|---|---|---|
| Video materi bab 1–3 | ✓ (dengan iklan) | ✓ | ✓ | ✓ |
| Video materi bab 4–7 | – | ✓ | ✓ | ✓ |
| Latihan soal bab 1–3 | ✓ | ✓ | ✓ | ✓ |
| Latihan soal bab 4–7 | – | – | ✓ | ✓ |
| Pembahasan soal | – (hanya kunci) | – | ✓ | ✓ |
| Simulasi UTS & UAS, Live Teaching | – | – | – | ✓ |

## Alur aplikasi

Dari aksi pertama pengguna (daftar atau masuk) sampai menyelesaikan latihan dan melihat statistik progres.
Sumber diagram juga tersedia sebagai file terpisah: [`docs/alur-aplikasi.mmd`](docs/alur-aplikasi.mmd).

```mermaid
flowchart TD
    A(["Pengunjung membuka Bijakun (landing page)"]) --> B{"Sudah punya akun?"}

    B -- Belum --> C["Daftar: nama, email, password"]
    C --> D["Server mengirim kode OTP 6 digit ke email"]
    D --> E{"Kode benar dan belum kedaluwarsa?"}
    E -- Tidak --> D
    E -- Ya --> H

    B -- Sudah --> F["Masuk: email dan password"]
    F --> G{"Password benar?"}
    G -- "Salah 5 kali" --> G2["Akun dikunci 10 menit"]
    G -- "Benar, email belum diverifikasi" --> D
    G -- Benar --> H["Beranda: progres, grafik performa, peringkat"]

    H --> I["Belajar: pilih bab materi"]
    I --> J{"Bab terbuka untuk paket pengguna?"}
    J -- Tidak --> K["Halaman langganan: pilih paket Premium"]
    K --> J
    J -- Ya --> L["Tonton video dan baca PDF materi"]
    L --> M["Server mencatat progres menonton"]

    M --> N["Mulai latihan soal"]
    N --> O["Jawab satu soal"]
    O --> P["Server memeriksa jawaban (kunci tidak pernah dikirim ke browser); pembahasan untuk paket PRO ke atas"]
    P --> Q{"Masih ada soal?"}
    Q -- Ya --> O
    Q -- Tidak --> R["Server menghitung skor, menyimpan nilai terbaik, menambah XP untuk rekor baru dan streak"]

    R --> S["Statistik: grafik performa, penguasaan per bab, peringkat XP, riwayat kuis"]
```

## Tech stack

| Bagian | Teknologi |
|---|---|
| Back-end | PHP 8 tanpa framework, PDO dengan prepared statement, session PHP |
| Database | MariaDB / MySQL (utf8mb4) |
| Front-end | HTML, CSS, dan JavaScript murni (satu `app.js`, tanpa build step), font Poppins |
| Email | Pengirim SMTP buatan sendiri (Gmail App Password); mode `log` untuk lokal |
| Produksi | nginx + php-fpm di server Linux, di balik Cloudflare Tunnel; video/PDF/gambar dikirim nginx lewat `X-Accel-Redirect` setelah PHP mengecek hak akses; backup harian via systemd timer |

Tidak ada dependensi Composer atau npm.

### Kenapa stack ini
- **PHP 8 tanpa framework.** Bisa jalan di XAMPP maupun hosting PHP murah mana pun tanpa build step,
  sehingga mudah dicoba siapa saja. Ukuran aplikasinya masih cocok dikelola tanpa framework, dan
  keamanan inti (session, CSRF, prepared statement, rate limit) ditulis dan dipahami sendiri.
- **MariaDB/MySQL.** Datanya sangat relasional (pengguna, langganan, progres per bab, percobaan kuis,
  ruang chat dan anggotanya), jadi cocok dengan database relasional dan foreign key. MariaDB juga
  bawaan XAMPP.
- **JavaScript murni, satu file.** Halaman dirender di server, dan JavaScript hanya menangani interaksi
  (kuis, chat, grafik, unggah). Tanpa framework dan bundler, halaman ringan dibuka dari HP dan kodenya
  mudah dibaca.
- **Email SMTP buatan sendiri.** Pengiriman OTP cukup butuh SMTP dasar, jadi tidak perlu menambah library.
- **nginx + php-fpm di balik Cloudflare Tunnel.** Aplikasi di-host di server Linux sendiri tanpa membuka
  port atau IP publik, dan HTTPS ditangani Cloudflare. Video berukuran besar dikirim langsung oleh
  nginx (`X-Accel-Redirect`) setelah PHP memeriksa hak akses, sehingga PHP tidak terbebani dan
  video tetap bisa digeser (range request).

```
Browser ──HTTPS──> Cloudflare Tunnel ──> nginx ──> php-fpm (Bijakun) ──PDO──> MariaDB
                                           └── X-Accel-Redirect ──> file video/PDF/gambar (di luar folder web)
```

## Menjalankan di komputer sendiri

### Opsi A: XAMPP
1. Salin folder proyek ke `C:\xampp\htdocs\bijakun` (Mac: `/Applications/XAMPP/htdocs/bijakun`).
2. Di XAMPP Control Panel, nyalakan **Apache** dan **MySQL**.
3. Buka http://localhost/phpmyadmin, lalu **Import** file `database/bijakun.sql`.
   Langkah ini membuat database `bijakun` beserta tabel, data contoh, dan akun demo.
4. Buka http://localhost/bijakun/

### Opsi B: server bawaan PHP
```bash
mysql -u root < database/bijakun.sql
php -S localhost:8000
```
Lalu buka http://localhost:8000. Server bawaan PHP tidak membaca `.htaccess`, jadi pakai opsi ini hanya untuk mencoba di lokal.

### Akun demo
- Email: `demo@bijakun.id`
- Password: `bijakun123`

Untuk mencoba panel admin (Konten, Moderasi, jadwal Live), jadikan akun demo sebagai admin:
```sql
UPDATE bijakun.users SET role = 'admin' WHERE email = 'demo@bijakun.id';
```
Untuk mencoba chat, daftar akun kedua di jendela incognito. Di lokal, kode OTP tidak dikirim lewat email, tetapi ditulis ke `database/mail.log`.

### Konfigurasi
Nilai bawaan di `includes/config.php` sudah cocok untuk XAMPP (user `root` tanpa password). Untuk mengubahnya, jangan sunting file itu. Pakai salah satu cara berikut (keduanya diabaikan git):

- salin `.env.example` menjadi `.env`, atau
- salin `includes/config.local.example.php` menjadi `includes/config.local.php`.

Urutan prioritas: `config.local.php` > `.env` > nilai bawaan. Isinya meliputi koneksi database, mode email (SMTP), lokasi penyimpanan video, dan kunci Cloudflare Turnstile (opsional).

### Sudah punya database versi lama?
Jangan import ulang `bijakun.sql`. Jalankan file di `database/migrations/` yang belum pernah dijalankan, berurutan dari `002` sampai `011`.

## Struktur folder

```
*.php                 halaman: landing, login/daftar/verifikasi, beranda, belajar, video, latihan,
                      komunitas, chat, statistik, daftar tugas, live, paket, sertifikat, pengaturan,
                      admin konten, moderasi
api/                  endpoint JSON untuk app.js (wajib login + token CSRF)
includes/             konfigurasi, koneksi DB, auth & CSRF, logika belajar & paket, komunitas,
                      email/OTP, moderasi, layout (header/footer)
assets/               css, js, logo
database/bijakun.sql  skema lengkap + data contoh + akun demo
database/migrations/  pembaruan bertahap 002–011
database/backup/      skrip & systemd timer backup harian (server)
storage/videos/       tempat file unggahan di lokal (isi tidak di-commit)
docs/screenshots/     gambar untuk README
```

## Keamanan
- Password di-hash dengan bcrypt (`password_hash`). Akun dikunci 10 menit setelah 5 kali gagal login, dan ID session diganti saat login.
- Semua form dan API memakai token CSRF. Semua query memakai prepared statement.
- File video, PDF, dan gambar hanya dikirim setelah login dan pengecekan paket. Di server, file disimpan di luar folder web.
- Unggahan gambar diperiksa isinya di server, dan foto dikecilkan di browser sehingga data EXIF/GPS ikut terbuang.
- Batas spam: posting 1 kali per 10 detik, balasan 1 kali per 3 detik, chat maksimal 5 pesan per 10 detik.
- Folder `includes/`, `database/`, `storage/`, dan file tersembunyi (`.env`) diblokir dari browser lewat `.htaccess`.

## Peran

Bijakun adalah prototype usaha e-course akuntansi yang dikerjakan berdua.

| Bagian | Oleh |
|---|---|
| Ide, konsep usaha, dan materi pembelajaran | Teman Azfa, pemilik ide (nama dirahasiakan atas permintaan) |
| Desain UI/UX, pengembangan front-end & back-end, server, dan hosting | Azfa |

## Belum dikerjakan
- Payment gateway sungguhan (Midtrans/Xendit); saat ini paket langsung aktif (simulasi).
- Terjemahan bahasa Inggris baru mencakup judul-judul utama.
- Mention `@semua` di chat grup.

## Lisensi
Tidak ada lisensi open source; semua hak dilindungi. Kode ini dipublikasikan sebagai portofolio,
jadi boleh dibaca dan dijalankan untuk keperluan menilai, tetapi tidak untuk disalin, diubah, atau
dipakai ulang tanpa izin. Nama dan merek Bijakun milik pemilik ide.

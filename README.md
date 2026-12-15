# Google Dapur AdeMS

Modul [Dapur AdeMS](https://github.com/AdeMS/dapur) untuk menghubungkan **akun Google milik user** dengan modul lain,
misalnya [Uang AdeMS](https://github.com/AdeMS/adems-uang) yang mengirim jadwal ke Google Calendar. Modul ini:

- menjalankan alur **OAuth 2.0** Google untuk aplikasi web (authorization code + PKCE, akses offline);
- menyimpan token Google **terenkripsi** (libsodium) di tabel `google_sambungan`, satu baris per user per keperluan;
- memperbarui token akses otomatis dan menandai sambungan yang terputus (izin dicabut user);
- menyediakan klien kecil **Google Calendar API v3** dengan izin paling sempit, `calendar.app.created` (aplikasi hanya
  bisa mengelola kalender yang dibuatnya sendiri, tidak bisa melihat kalender lain milik user).

Tanpa pustaka `google/apiclient` (puluhan MB): cukup `ext-curl` dan `ext-sodium`.

## Kebutuhan

- PHP 8.2 atau lebih baru dengan ekstensi `curl` dan `sodium`
- [adems/dapur-user](https://github.com/AdeMS/dapur-user) 2.10, [adems/dapur-database](https://github.com/AdeMS/dapur-database) 1.1
- [adems/dapur-dashboard](https://github.com/AdeMS/dapur-dashboard) untuk dua halamannya (wajib login)
- Proyek Google Cloud dengan OAuth client jenis **Web application**

## Menyiapkan Google Cloud

1. Di [Google Cloud Console](https://console.cloud.google.com/), pilih atau buat proyek, lalu aktifkan **Google Calendar
   API** (APIs & Services › Library).
2. **Google Auth Platform › Branding**: nama aplikasi, email dukungan, halaman beranda, halaman kebijakan privasi,
   dan *Authorized domains* (domain website Anda).
3. **Audience**: *External*. Selama status *Testing*, hanya *Test users* yang terdaftar yang bisa menghubungkan Google,
   dan sambungan kedaluwarsa sekitar 7 hari. Untuk umum, *Publish app* lalu ajukan verifikasi (izin kalender termasuk
   izin sensitif).
4. **Data Access**: tambahkan izin yang dipakai modul pemakai, mis. `https://www.googleapis.com/auth/calendar.app.created`,
   ditambah `openid` dan `.../auth/userinfo.email` (untuk menampilkan akun Google yang terhubung).
5. **Clients › Create client › Web application**. *Authorized redirect URIs*: alamat dashboard website yang memakainya +
   `/google/kembali`, mis. `https://uang.contoh.com/google/kembali` (dashboard di akar website) atau
   `https://contoh.com/dashboard/google/kembali`.

## Pengaturan

Salin [`config/google.local.php.dist`](config/google.local.php.dist) ke `config/autoload/google.local.php` di folder
inti, lalu isi sendiri (jangan kirim isinya lewat chat atau email) dan batasi izinnya seperti `database.local.php`:

```php
return [
    'google' => [
        'client_id'     => '....apps.googleusercontent.com',
        'client_secret' => '...',
        // 32 byte acak, base64: php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
        'kunci'         => '...',
    ],
];
```

`kunci` mengenkripsi token di database: salinan database saja tidak cukup untuk memakai akun Google user. Bila kunci
diganti, semua user perlu menghubungkan Google lagi.

Lalu jalankan `php dapur pasang` (atau `php dapur pasang --website=<domain>` bila modul dipasang di website) untuk
membuat tabel `google_sambungan`.

## Pemeriksaan server

Dengan [adems/dapur-database](https://github.com/AdeMS/dapur-database) 1.3 dan Dapur AdeMS 2.15, perintah
`php dapur periksa` ikut memeriksa Google di website yang memuat modul ini: `client_id`, `client_secret`, dan `kunci`
(base64 dari 32 byte acak) sudah diisi dan sah, dan ada modul yang memakainya. Pengaturan kosong bukan kesalahan.
Rahasia client dan kunci tidak pernah ditampilkan. Keadaan sambungan tiap akun diperiksa modul pemakainya (mis.
Uang AdeMS).

## Memakai di modul lain

Modul pemakai menyertakan `AdeMS\Dapur\Google\ConfigProvider` (mis. digabung di ConfigProvider-nya) dan mendaftarkan
**keperluan**: izin apa yang diminta dan ke mana pesan disimpan sesudah kembali dari Google.

```php
'google' => [
    'keperluan' => [
        'uang.kalender' => [
            'judul'      => 'Google Calendar untuk Uang AdeMS',
            'cakupan'    => [\AdeMS\Dapur\Google\KalenderGoogle::CAKUPAN],
            'sesi_pesan' => 'uang.pesan',  // kunci session pesan berhasil
            'sesi_galat' => 'uang.galat',  // kunci session pesan galat
        ],
    ],
],
```

Tombol "Hubungkan Google" adalah form POST ke `<alamat dashboard>/google/hubungkan` dengan isian `keperluan`, `kembali`
(jalur halaman asal) dan token CSRF. Google kembali ke `/google/kembali`; state dicocokkan dengan session, kode ditukar
dengan token, izin yang diterima diperiksa, token disimpan terenkripsi, lalu user dikembalikan ke halaman asal.

Sesudah terhubung:

```php
$akses->sambungan($userId, 'uang.kalender');          // email, galat, data milik modul
$kalender->buatKalender($userId, 'uang.kalender', 'Uang AdeMS', 'Asia/Jakarta');
$kalender->simpanAcara($userId, 'uang.kalender', $idKalender, KalenderGoogle::idAcara('kunci-tetap'), [...]);
$akses->putuskan($userId, 'uang.kalender');           // cabut izin di Google, hapus baris
```

Kegagalan dilempar sebagai `GagalGoogle`; `$e->putus === true` berarti user harus menghubungkan Google lagi.

## Gabungkan akun

Bila dua akun digabungkan (adems/dapur-user ^2.15), sambungan Google akun yang ditutup pindah ke akun yang
dipertahankan. Bila keduanya punya sambungan untuk keperluan yang sama, milik akun yang dipertahankan yang dipakai.

## Keamanan

- Alur OAuth memakai `state` acak sekali pakai (berlaku 15 menit) dan PKCE (S256).
- Refresh token dan access token disimpan terenkripsi (XSalsa20-Poly1305), kunci hanya di file pengaturan.
- Alamat kembali hanya jalur lokal (tidak bisa diarahkan ke situs lain).
- Bila user tidak mencentang semua izin yang diperlukan, token langsung dicabut dan tidak disimpan.

## Uji

```bash
composer install
composer test
```

Uji memakai SQLite di memori dan klien HTTP tiruan (tanpa jaringan).

## Lisensi

BSD-3-Clause. Lihat [LICENSE.md](LICENSE.md).

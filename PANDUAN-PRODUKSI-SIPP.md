# Panduan produksi: sinkronisasi jadwal SIPP

Panduan ini untuk menyiapkan integrasi **SIPP → API → portal**. Baca sampai selesai dan uji di lingkungan staging sebelum diterapkan ke produksi. Produksi belum diverifikasi; alamat, lokasi file, nama layanan, dan cara deploy di bawah perlu disesuaikan dengan server sebenarnya.

## Gambaran singkat

- SIPP menyediakan API jadwal yang hanya dapat dibaca menggunakan Bearer token.
- Portal mengambil jadwal hari ini sampai 30 hari berikutnya, berdasarkan waktu Jakarta, lalu menyimpannya di tabel `sipp_court_schedules`.
- Jadwal yang diinput manual disimpan terpisah. Jika pengambilan gagal, salinan SIPP terakhir tetap tersedia dan halaman menampilkan peringatan.
- Laravel menjadwalkan sinkronisasi setiap jam. Cron server menjalankan scheduler Laravel **setiap menit**, bukan perintah sinkronisasi secara langsung.

## 1. Persiapan sebelum deploy

1. Pastikan punya akses yang sah ke server SIPP, server portal, database portal, dan pengaturan cron. Jika keduanya berada di server berbeda, lakukan langkah di masing-masing server.
2. Tentukan direktori SIPP dan portal, URL API produksi yang menggunakan HTTPS, pengguna yang menjalankan portal dan cron, versi PHP CLI portal, nama layanan PHP-FPM SIPP, dan mekanisme deploy yang digunakan.
3. Pastikan portal dapat mengakses API SIPP melalui jaringan, sertifikat HTTPS valid dan dipercaya server portal, serta firewall atau proxy mengizinkan akses. Batasi akses ke API untuk portal jika memungkinkan. HTTP, termasuk `127.0.0.1`, ditolak oleh perintah sinkronisasi ketika environment portal adalah produksi.
4. Backup database portal, kode dan konfigurasi portal, serta kode dan konfigurasi SIPP yang akan diubah. Pastikan backup aman dan cara pemulihannya sudah diuji. File konfigurasi dan backup dapat mengandung rahasia.
5. Siapkan waktu perubahan dan rencana kembali ke versi sebelumnya. Jangan menjalankan `migrate:fresh`, `migrate:refresh`, atau rollback migrasi secara sembarangan di produksi.
6. Pastikan seluruh perubahan portal dan SIPP yang sudah diuji tersedia dalam paket deployment. Perubahan API SIPP berada di proyek SIPP, **bukan** di repositori portal. Jangan menganggap perubahan lokal sudah ada di produksi.

Portal membutuhkan PHP CLI dan ekstensi yang sesuai dengan dependensi yang terpasang dan database produksi. Periksa versi PHP yang benar dengan `<PHP_PORTAL> -v` dan sesuaikan perintah pada panduan ini. PHP SIPP bisa berbeda; implementasi API lokal disiapkan untuk PHP 5.6. Jangan mengganti versi PHP aplikasi SIPP secara menyeluruh hanya untuk integrasi ini.

> Semua teks dalam tanda `<...>` adalah contoh yang harus diganti, bukan perintah yang dapat langsung ditempel. Jalankan perintah `php artisan` dari direktori portal dengan PHP CLI yang kompatibel. Jika portal memakai Docker atau platform hosting, jalankan perintah melalui lingkungan dan scheduler platform tersebut.

## 2. Siapkan API di server SIPP

1. Bandingkan versi SIPP produksi dengan versi lokal, lalu terapkan dan uji perubahan API yang sesuai. Di versi lokal, bagian yang terkait adalah:
   - `application/controllers/api/slide_sidang_api.php`;
   - metode `getPublicJadwalSidang` di `application/models/slide_sidang_m.php`;
   - route `api/v1/jadwal-sidang` di `application/config/routes.php`.
2. **Jangan menimpa seluruh file konfigurasi atau model produksi secara membabi buta.** Gabungkan perubahan yang diperlukan dengan konfigurasi dan fitur produksi yang sudah ada. Periksa perbedaan versi dan dependensi SIPP terlebih dahulu.
3. Pastikan API hanya membaca jadwal, menerima `tanggal`, `limit`, dan `page`, mengembalikan `jadwal_id`, `perkara_id`, serta metadata `tanggal`, `jumlah`, `limit`, `page`, dan `has_more`, dan memeriksa Bearer token. Portal meminta hingga 100 baris per halaman dan berhenti dengan kesalahan jika satu tanggal melebihi 2.000 jadwal.
4. Siapkan PHP-FPM pool sesuai konfigurasi server produksi dan berikan `SIPP_SCHEDULE_API_TOKEN` ke environment pool itu. Konfigurasi lokal menggunakan pool khusus dan alias Apache; itu **contoh lokal**, bukan jaminan lokasi file, socket, atau nama layanan produksi sama. Pastikan web server meneruskan header `Authorization` ke aplikasi dan request API benar-benar masuk ke pool yang diberi token.
5. Uji sintaks konfigurasi PHP-FPM dan web server menggunakan perintah yang sesuai versi server, lalu reload layanan terkait sesuai prosedur operasional. Jangan memindahkan trafik sampai konfigurasi dinyatakan valid.

Token dibuat dan dipasang pada langkah berikutnya. Jangan menaruh token dalam source code, URL, log, atau chat.

### Tambahan API untuk uji coba antrean sidang

Fitur antrean adalah perubahan terpisah dari sinkronisasi jadwal dan **belum diterapkan di produksi**. API tambahan membaca umur yang tersimpan di `pihakweb` dan hanya mengembalikan hasil cocok/tidak cocok; tidak mengirim daftar pihak atau umur. Kode lokalnya berada di `application/controllers/api/verifikasi_antrian_api.php` pada proyek SIPP, dengan route `api/v1/verifikasi-antrian` di `application/config/routes.php`. Terapkan hanya setelah perubahan SIPP ditinjau dan diuji di staging; jangan menimpa file route produksi secara keseluruhan.

API ini menggunakan `SIPP_SCHEDULE_API_TOKEN` yang sama dengan API jadwal. **Rotasi token yang pernah dibagikan sebelum mengaktifkan integrasi**, pada kedua sisi. API verifikasi juga membatasi `REMOTE_ADDR`: bawaan hanya `127.0.0.1` dan `::1`. Jika portal dan SIPP berada di server berbeda, atur `SIPP_QUEUE_ALLOWED_IPS` pada pool PHP-FPM SIPP sebagai daftar alamat IP sumber yang dipercaya, dipisahkan koma. Contoh format saja:

```ini
env[SIPP_QUEUE_ALLOWED_IPS] = 127.0.0.1,::1
```

Jangan memakai contoh loopback untuk portal di server lain. Pastikan alamat yang terlihat oleh PHP memang alamat sumber yang dipercaya; jika ada proxy, atur dan amankan jalur jaringan sesuai arsitektur server. Jangan mempercayai header IP dari pengguna sebagai pengganti pengaturan tersebut. Batasi juga akses di firewall, gunakan HTTPS untuk lintas server, uji konfigurasi PHP-FPM, dan reload layanan yang benar. Token Bearer saja tidak membatasi jumlah percobaan langsung ke API SIPP, jadi akses ke endpoint ini tidak boleh dibuka untuk publik.

Pada portal, `SIPP_QUEUE_API_URL` dapat diisi URL HTTPS endpoint verifikasi. Jika tidak diatur, portal mencoba membentuknya dari URL jadwal dengan mengganti `/jadwal-sidang` menjadi `/verifikasi-antrian`. Untuk mengaktifkan fitur setelah persetujuan dan uji operasional, atur `SIPP_QUEUE_ENABLED=true`; bawaan contoh produksi adalah `false`. Perbarui cache konfigurasi jika digunakan. Tinjau migrasi `create_hearing_queue_tables` bersama migrasi pending lain sebelum menjalankan migrasi. Perubahan ini membuat tabel antrean tersendiri, bukan tabel SIPP.

**Batasan penting:** umur bukan autentikasi identitas, beberapa pihak dapat memiliki umur sama, dan check-in lewat HP dapat dilakukan dari luar pengadilan. Antrean menampilkan klaim kehadiran, bukan identitas atau kehadiran fisik yang terverifikasi. Siapkan bantuan petugas, penanganan penyalahgunaan, retensi data, dan persetujuan penanggung jawab layanan sebelum produksi. Pada perubahan ruang/tanggal, petugas harus meninjau dan menerapkan jadwal terbaru secara manual; tindakan ini menghapus nomor antrean lama dan mengharuskan check-in ulang.

Setelah uji pendaftaran, cetak/QR, check-in dan status kedua pihak, uji pemanggilan di komputer petugas dengan perangkat suara dan suara browser bahasa Indonesia yang tersedia. Komputer petugas harus dapat menjangkau portal; tombol panggil menyediakan teks untuk dibacakan manual bila suara tidak tersedia. Peran `panitera_pengganti` mengakses antrean seluruh ruang, bukan menu administrasi lainnya. Kode bukti/QR bersifat rahasia; jangan memasukkannya ke tiket, chat, atau log.

QR mengikuti alamat portal yang digunakan saat membuka bukti. Alamat `localhost` pada komputer tidak menunjuk server portal ketika dipindai dengan HP lain. Untuk uji lintas perangkat, buka kembali bukti melalui alamat portal yang bisa dijangkau HP dan gunakan koneksi yang aman; di produksi gunakan domain HTTPS yang benar.

Pemindai QR di halaman antrean memakai kamera hanya setelah pengguna memberi izin dan membaca gambar di browser menggunakan jsQR 1.4.0 yang disimpan di `public/js/vendor` beserta lisensinya; gambar tidak dikirim ke layanan lain. Pastikan domain portal menggunakan HTTPS dengan sertifikat tepercaya, serta proxy atau web server tidak menambahkan `Permissions-Policy` yang memblokir kamera. Izin kamera portal hanya diberikan pada halaman pendaftaran antrean; perangkat tetap harus meminta persetujuan pengguna. Uji pemindaian dan penolakan izin di HP Android dan iPhone sebelum peluncuran; pengguna tetap dapat memasukkan kode secara manual.

## 3. Buat dan pasang token produksi

1. Pada terminal yang aman, buat token acak baru:

   ```bash
   openssl rand -hex 32
   ```

   Salin hasilnya melalui media yang aman. Gunakan token **berbeda** dari token lokal; jangan kirim hasilnya ke chat, tiket, atau repositori.

2. Di konfigurasi PHP-FPM pool yang melayani API SIPP, isi nilai environment `SIPP_SCHEDULE_API_TOKEN` dengan token baru. Batasi izin baca file konfigurasi kepada pihak dan layanan yang memerlukan. Uji konfigurasi lalu reload PHP-FPM yang tepat agar nilai baru berlaku.
3. Di environment portal produksi, misalnya file `.env` milik deployment, atur:

   ```dotenv
   SIPP_SCHEDULE_API_URL=https://<host-sipp>/<path-sipp>/api/v1/jadwal-sidang
   SIPP_SCHEDULE_API_TOKEN=<token-produksi-yang-sama>
   ```

   Ganti URL dengan alamat HTTPS produksi yang sebenarnya, tanpa query string, fragment, username, atau password. Isi token tanpa tanda `<` dan `>`. Pastikan kepemilikan dan izin file membolehkan pengguna portal dan cron membacanya, tetapi tidak membukanya untuk publik atau pengguna yang tidak berwenang.

4. Jika Laravel menggunakan cache konfigurasi, bangun ulang cache **setelah** environment portal diperbarui, dengan pengguna dan PHP yang digunakan deployment:

   ```bash
   <PHP_PORTAL> artisan config:cache --no-interaction
   ```

   Cache konfigurasi juga mengandung nilai rahasia: lindungi file cache dan jangan membagikan output konfigurasi lengkap. Jika deployment tidak menggunakan cache konfigurasi, gunakan `config:clear` untuk membuang cache lama. Variabel environment eksternal atau secret manager dapat menimpa `.env`; pastikan yang diperbarui adalah sumber konfigurasi aktif.

## 4. Deploy portal dan buat tabel

1. Deploy kode portal yang sudah diuji mengikuti prosedur server, termasuk perubahan command, konfigurasi, route scheduler, controller, view, dan migrasi. Pastikan dependensi dan aset yang dibutuhkan versi tersebut tersedia.
2. Dari direktori portal, periksa migrasi yang belum dijalankan:

   ```bash
   <PHP_PORTAL> artisan migrate:status --no-interaction
   ```

3. Tinjau **semua** migrasi pending dan pastikan backup siap. Perintah berikut menjalankan seluruh migrasi pending, bukan hanya migrasi SIPP:

   ```bash
   <PHP_PORTAL> artisan migrate --force --no-interaction
   ```

4. Periksa kembali status migrasi dan pastikan migrasi `create_sipp_court_schedules_table` berhasil. Tabel ini terpisah dari tabel jadwal manual.

## 5. Uji API dan sinkronisasi pertama

1. Dari server portal, uji akses HTTPS API tanpa token, misalnya menggunakan `curl -i` ke URL API yang benar. API yang sudah dipasang seharusnya menolak akses tanpa token; implementasi lokal mengembalikan HTTP 401. HTTP 403 bisa berasal dari web server, firewall, atau aplikasi dan **tidak membuktikan** API produksi sudah tersedia atau token bekerja.
2. Jalankan sinkronisasi secara manual dari direktori portal:

   ```bash
   <PHP_PORTAL> artisan sipp:sync-schedules --no-interaction
   ```

   Ini menguji akses memakai konfigurasi token portal tanpa menuliskan token pada perintah. Pastikan muncul pesan `Sinkronisasi SIPP berhasil: ... jadwal.` dan perintah berakhir sukses. Jumlah jadwal produksi tidak harus sama dengan jumlah di lokal.

3. Buka halaman jadwal portal. Bandingkan beberapa jadwal dan tanggal dengan SIPP, pastikan jadwal manual tetap ada, dan periksa waktu pembaruan terakhir. Jumlah nol bisa valid, tetapi harus dibandingkan dengan sumber SIPP sebelum dinyatakan berhasil.
4. Jika gagal, jangan lanjut mengaktifkan cron sebelum penyebabnya dipahami. Lihat bagian pemecahan masalah. Kegagalan sinkronisasi mempertahankan salinan terakhir yang ada; pada instalasi pertama salinan tersebut mungkin belum ada.

## 6. Atur cron di server portal

Gunakan **pengguna OS yang memang ditetapkan untuk scheduler portal**: pengguna itu harus bisa membaca environment dan kode portal serta menulis lokasi cache dan log yang dibutuhkan. Gunakan satu scheduler aktif untuk deployment ini; jangan menggandakan entri cron yang sudah ada. Jika memakai beberapa server portal, koordinasikan scheduler dan penyimpanan cache/lock bersama sesuai arsitektur deployment.

1. Sebagai pengguna scheduler tersebut, periksa cron yang sudah ada:

   ```bash
   crontab -l
   ```

   Pesan bahwa belum ada crontab berarti belum ada entri untuk pengguna tersebut. Jangan hapus entri lain.

2. Jika belum ada scheduler Laravel untuk portal ini, buka editor cron:

   ```bash
   crontab -e
   ```

3. Tambahkan **satu baris**, ganti kedua path dengan path absolut sebenarnya:

   ```cron
   * * * * * cd /path/absolut/pa-portal && /path/absolut/php artisan schedule:run >> /path/absolut/pa-portal/storage/logs/scheduler.log 2>&1
   ```

   Path sebaiknya tidak mengandung spasi; jika ada, sesuaikan quoting dengan shell server. Pastikan direktori log dapat ditulis dan atur rotasi log sesuai kebijakan server. Jika sudah ada entri `schedule:run` untuk portal yang sama, gunakan entri tersebut, jangan menambah duplikat.

4. Simpan, lalu pastikan entri terpasang dengan `crontab -l`. Periksa layanan cron sesuai distribusi server, misalnya `systemctl status cron` atau `systemctl status crond`.
5. Dari direktori portal, periksa daftar tugas:

   ```bash
   <PHP_PORTAL> artisan schedule:list --no-interaction
   ```

   Pastikan `sipp:sync-schedules` terdaftar setiap jam. Daftar ini membuktikan jadwal terdaftar, **bukan** cron benar-benar berjalan. Tunggu melewati satu waktu eksekusi, lalu periksa waktu pembaruan di halaman, log scheduler, dan log aplikasi. Cron memeriksa tiap menit; sinkronisasi SIPP hanya berjalan saat jadwal per jam jatuh tempo dan URL serta token terisi.

## 7. Mengganti token setelah berjalan

Lakukan perubahan dalam jendela singkat karena API lokal hanya menerima satu token pada satu waktu. Jika scheduler berjalan di tengah pergantian, sinkronisasi sementara bisa gagal; data terakhir tetap tersedia.

1. Buat token baru dengan `openssl rand -hex 32` di terminal aman. Jangan gunakan lagi token yang terlanjur terekspos, termasuk token lokal yang pernah dibagikan.
2. Ganti nilai token pada environment PHP-FPM SIPP, uji konfigurasinya, lalu reload layanan PHP-FPM yang benar.
3. Segera ganti token pada sumber konfigurasi portal yang aktif. Bangun ulang cache dengan `config:cache` jika cache konfigurasi dipakai, atau bersihkan cache lama dengan `config:clear` jika tidak.
4. Jalankan `sipp:sync-schedules` manual dan periksa hasilnya serta halaman jadwal. Pastikan token lama tidak lagi diterima melalui pengujian aman sesuai prosedur operasional, tanpa memasukkan token ke URL, riwayat shell, atau log.
5. Jika token diduga bocor, rotasi segera dan periksa akses/log sesuai prosedur insiden. Jangan kembali memakai token yang sudah bocor meskipun rollback dilakukan.

## 8. Pemecahan masalah

| Gejala | Pemeriksaan |
| --- | --- |
| HTTP 401 atau 403 | Pastikan route tersedia, token SIPP dan portal sama, PHP-FPM sudah reload, cache konfigurasi portal sudah diperbarui, header `Authorization` diteruskan, serta proxy/firewall mengizinkan portal. |
| HTTP 503 dari API | Periksa token sudah tersedia di environment pool yang benar dan lihat log SIPP tanpa membagikan rahasia. |
| URL tidak valid atau koneksi gagal | Pastikan URL HTTPS produksi benar, sertifikat dipercaya, DNS/jaringan/firewall tersedia, dan endpoint tidak mengalihkan request. Portal menolak redirect. |
| Metadata atau data API tidak sesuai | Cocokkan kontrak API pada langkah 2, termasuk tipe `has_more` boolean, tanggal, ID, jumlah baris, dan nomor halaman. |
| `could not find driver` atau error database/cache | Pastikan PHP CLI yang dipakai cron memiliki driver database yang sesuai, koneksi database benar, dan cache serta lock dapat diakses oleh pengguna scheduler. Jangan mengubah konfigurasi hanya berdasarkan pesan ini tanpa pemeriksaan. |
| Tidak ada pembaruan otomatis | Periksa `crontab -l` untuk pengguna scheduler, layanan cron, path PHP dan direktori, izin baca/tulis, log scheduler/aplikasi, dan apakah URL serta token terisi. Pastikan sudah melewati waktu eksekusi per jam. |
| Sinkronisasi masih berjalan | Tunggu proses sebelumnya selesai dan periksa log. Command menggunakan lock cache; jangan menghapus lock secara sembarangan karena bisa membuat proses tumpang tindih. |

Log aplikasi biasanya ada di `storage/logs`, tetapi lokasi dan channel sebenarnya mengikuti konfigurasi deployment. Log bisa mengandung informasi sensitif; periksa dan bagikan hanya bagian yang sudah disamarkan.

## 9. Jika perlu membatalkan deployment

1. Hentikan pemicu sinkronisasi yang baru dipasang tanpa menghapus cron lain, dan pastikan tidak ada sinkronisasi yang masih berjalan.
2. Kembalikan kode dan konfigurasi portal/SIPP sesuai prosedur rollback dan backup yang telah diuji; perbarui cache konfigurasi dan reload layanan bila diperlukan.
3. Jangan langsung menghapus tabel SIPP atau menjalankan rollback migrasi: periksa dampak, batch migrasi, dan backup bersama penanggung jawab database. Jadwal manual harus tetap terjaga.
4. Verifikasi halaman portal dan fungsi SIPP setelah rollback. Jika kegagalan terkait token bocor, tetap gunakan token baru yang aman.

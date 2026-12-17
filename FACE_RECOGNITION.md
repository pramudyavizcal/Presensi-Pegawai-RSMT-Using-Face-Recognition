# Presensi wajah RS Muhammadiyah Tuban

## Pemakaian

1. Buka `/webapps/presensi/index.php?page=Pegawai` dan masuk dengan akun pada tabel `admin_absensi`. Password diproses utuh memakai prepared statement; kata `password` tidak dihapus seperti pada login lama.
2. Pilih pegawai AKTIF dari master `pegawai`. Nama berasal dari master; nomor kartu dapat diisi atau diperbarui dan harus unik. Data baru pegawai beserta seluruh kolom wajibnya tetap dibuat melalui master SIMRS, bukan dibuat dengan nilai fiktif dari formulir wajah.
3. Aktifkan kamera. Ambil tiga sampel orang yang sama: depan, sedikit kiri, sedikit kanan. Konfirmasi persetujuan pegawai lalu simpan. Pendaftaran ulang ditolak selama data wajah lama masih tersedia. Hapus data wajah sebelumnya terlebih dahulu untuk mendaftarkan wajah baru. Hapus data wajah tidak menghapus pegawai atau riwayat kehadiran.
4. Pada menu Presensi Wajah, pilih Absen Masuk atau Absen Pulang. Aktifkan kamera, tunggu nama dan nomor kartu otomatis terisi serta foto diambil otomatis. Pilih jam masuk departemen, kemudian konfirmasi dalam 2 menit. Gunakan Pindai ulang untuk mengganti foto. Pulang menggunakan shift dari presensi masuk aktif.

Kamera memerlukan `localhost` atau HTTPS. Untuk akses komputer lain dengan alamat IP melalui HTTP, browser biasanya memblokir kamera. Izin kamera perlu diberikan di browser. Hindari wajah tertutup, terlalu kecil, lebih dari satu orang, atau cahaya dari belakang.

## Instalasi dan penyimpanan

- PHP 7.4+ dengan mysqli/mysqlnd, OpenSSL dan session, MySQL/MariaDB; implementasi diuji dengan PHP XAMPP lokal. Database memakai `../conf/conf.php`.
- Jalankan `migrations/001_face_profiles.sql` satu kali. Migrasi sudah diterapkan di database lokal `sik`. Tabel tambahan: `presensi_face_profiles` (3 descriptor 128 angka per pegawai) dan `presensi_face_audit`.
- Tidak ada foto atau template pegawai yang dikirim ke layanan eksternal. Pustaka `face-api.js` 0.22.2 dan bobot model berada di `vendor/face-api` dan `models`; referensi bobot dipin di `models/SOURCE.txt`. Lisensi pustaka disertakan.
- Template disimpan di database dan tidak dikirim ke browser. Browser mengirim descriptor hasil penghitungan lokal untuk dicocokkan server. Foto yang diambil otomatis saat wajah dikenali disimpan setelah konfirmasi di `private/photos`, ditolak untuk akses langsung oleh `.htaccess`, dan dapat dilihat melalui endpoint foto setelah login admin.
- Presensi masuk disimpan pada `temporary_presensi`. Saat pulang, transaksi memindahkannya ke `rekap_presensi`. Setelah pulang, pegawai boleh masuk kembali pada hari yang sama, termasuk jadwal yang sama, sebagai sesi terpisah. Hanya satu sesi aktif per pegawai; kiriman ulang token tetap ditolak. Pilih jam masuk sesuai shift pengganti karena keterlambatan tetap dihitung dari jadwal tersebut. Jadwal berasal dari `jam_masuk` (pasangan jam masuk dan jam pulang per shift, tanpa filter departemen), keterlambatan dari `set_keterlambatan`, zona waktu Asia/Jakarta. Foto masuk tetap berada di penyimpanan setelah pulang; rencanakan retensi bersama pengelola SIMRS.
- Admin berlaku 30 menit. Request perubahan memakai token CSRF. Pencocokan berlaku 120 detik, token hanya sekali pakai, descriptor dari foto hasil pengenalan dicocokkan ulang saat konfirmasi. Penguncian baris pegawai dan transaksi mencegah pencatatan bersamaan.
- Variabel lingkungan server opsional `PRESENSI_DATABASE` dan `PRESENSI_PHOTO_DIR` dapat memisahkan database atau memindahkan foto keluar document root. Tidak bisa diatur melalui parameter HTTP.

## Batas dan validasi lapangan

Pencocokan menggunakan rata-rata jarak Euclidean terhadap tiga sampel, batas 0.48 dan selisih minimal 0.06 dari kandidat kedua. Ini bukan persentase akurasi. Ambang perlu diuji dengan pegawai dan kamera rumah sakit sebelum dipakai operasional.

Pemeriksaan gerakan aktif sudah tersedia, tetapi belum merupakan liveness/anti-spoof (PAD) yang tervalidasi. Foto atau video yang ditampilkan ke kamera dapat menyerupai wajah asli. Descriptor dihitung di browser, sehingga perangkat kiosk harus dipercaya; klien yang dimodifikasi dapat mengirim descriptor atau foto buatan. Token, foto konfirmasi dan validasi server bukan bukti bahwa orang sungguhan hadir. Untuk penggunaan tanpa pengawasan, tambahkan verifikasi liveness yang tervalidasi, pemrosesan/verifikasi gambar di server atau perangkat biometrik tepercaya sebelum mengandalkan hasil sebagai bukti kehadiran.

## Pengujian

`C:\xampp\php\php.exe presensi/tests/core.php` menguji pencocokan ambigu/tidak dikenal, validasi descriptor, shift lintas tengah malam dan batas keterlambatan.

`node presensi/tests/integration.cjs` membuat database sementara bernama `presensi_face_test_<timestamp>` dan server PHP pada port 18765. Tes memakai descriptor sintetis untuk memeriksa kontrak API, bukan membuktikan akurasi pengenalan wajah. Database dan foto uji dihapus setelah tes. Tidak ada data pegawai/presensi uji yang dimasukkan ke `sik`.

Uji penerimaan dengan webcam: daftarkan orang A, kenali A, pastikan B yang belum terdaftar ditolak, uji beberapa orang di kamera, uji kamera ditolak/terputus, absen masuk, absen masuk ganda, pulang, pulang tanpa masuk, serta shift malam. Validasi akurasi dan ketahanan foto/video masih membutuhkan pengujian di lokasi.

## Pemeriksaan gerakan aktif

Saat identitas dikenali, pilihan jam masuk otomatis mengikuti kolom h1–h31 pada `jadwal_pegawai` dan `jadwal_tambahan`, berdasarkan ID pegawai, tahun, bulan, dan tanggal server Asia/Jakarta. Nilai shift dipetakan ke pasangan jam pada `jam_masuk`. Jika ada beberapa jadwal, dipilih jam masuk terdekat dari jadwal yang belum tercatat di rekap hari itu; jadwal utama didahulukan jika jaraknya sama. Jika kosong/tidak cocok/semuanya selesai, tidak ada pilihan otomatis. Pegawai tetap dapat memilih jadwal manual untuk penggantian shift. Absen pulang selalu mengikuti shift sesi masuk aktif, termasuk ketika berganti tanggal. Teks pilihan tetap hanya jam, tanpa nama shift.

Sebelum pengenalan identitas, server membuat tiga langkah: hadap depan, menoleh kiri atau kanan secara acak, lalu kembali menghadap depan. Tidak ada pemeriksaan kedip atau syarat bukaan mata. Pendaftaran wajah oleh admin tetap harus diawasi langsung.

Endpoint `live-start` dan `live-step` menyimpan progres dalam sesi server. Server memeriksa posisi hidung relatif terhadap sumbu kedua mata dari 68 landmark. Setiap posisi harus muncul pada beberapa frame dengan durasi minimum, dan keseluruhan proses minimal 2 detik. Wajah yang berbeda, jeda lebih dari 8 detik, atau total waktu lebih dari 75 detik menyebabkan pemeriksaan ditolak. Jeda lebih dari 1,5 detik mengulang penahanan posisi saat ini, tetapi mempertahankan langkah yang telah selesai. Gerakan kepala saja tidak menjamin foto pada layar yang dimiringkan atau diputar akan tertolak.

Hanya tantangan lengkap yang menghasilkan tiket sekali pakai, berlaku 10 detik dan terikat descriptor wajah. Endpoint `recognize` menolak permintaan tanpa tiket tersebut. Token presensi lama yang belum melewati pemeriksaan gerakan tidak dapat digunakan. Auto-capture dan pengisian identitas berlangsung setelah gerakan selesai. Endpoint presensi tetap menyimpan foto setelah pengguna mengonfirmasi jam masuk.

Batas keamanan: landmark dan descriptor masih dihitung oleh browser. Server memeriksa urutan dan geometri, bukan keaslian piksel dari sensor tepercaya. Klien yang dimodifikasi, video ulang, wajah animasi atau deepfake dapat memalsukan bukti gerakan. Pemeriksaan ini tidak membuktikan wajah 3D atau mendeteksi perangkat HP secara khusus, dan tidak boleh dipromosikan sebagai jaminan hanya manusia asli yang lolos. Untuk persyaratan operasional yang ketat, diperlukan PAD tervalidasi, integrasi sensor tepercaya/depth/IR atau pemeriksaan dengan pengawasan. Panduan NIST: https://pages.nist.gov/800-63-4/sp800-63b/authenticators/

`C:\xampp\php\php.exe presensi/tests/liveness.php` menguji landmark foto diam, translasi foto, urutan gerakan sah, pergantian identitas dan kedaluwarsa. Pengujian ini sintetis. Uji lapangan wajib mencakup foto pegawai pada layar HP (diam, digeser, dimiringkan), foto cetak, video, beberapa kondisi cahaya dan pengguna berkacamata. Jangan mengklaim ketahanan terhadap serangan tersebut sebelum hasil uji perangkat nyata tersedia.

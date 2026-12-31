# Fitur operasional Apotek Intan Farma

## Aktivasi aman pada instalasi yang sudah berjalan

Kode dapat dipasang tanpa menjalankan migrasi. Dashboard, audit navigasi serta scanner berdasarkan kode internal tetap dapat dibuka. Barcode produk, stok opname dan audit aktivitas baru aktif setelah migrasi terkait berhasil. Halaman administrasi memberi petunjuk bila tabel baru belum tersedia.

**Jangan menjalankan `migrate:fresh`, `migrate:reset`, atau mengganti database asli.** Perubahan ini hanya menyertakan migrasi tambahan; tidak ada database atau data uji dalam perubahan Git. Jalankan pengujian dengan SQLite in-memory terpisah:

```bash
DB_CONNECTION=sqlite DB_DATABASE=:memory: SESSION_DRIVER=array APP_ENV=testing php vendor/bin/phpunit
```

Jika kemudian pemilik aplikasi menyetujui penambahan skema ke database operasional, periksa konfigurasi koneksi, buat dan uji backup, lalu jalankan migrasi tambahan:

```bash
php artisan apotek:backup
php artisan migrate:status
php artisan migrate --pretend
# Jalankan hanya setelah backup diverifikasi dan perubahan skema disetujui:
php artisan migrate --force
php artisan view:clear
```

Migrasi menambahkan kolom `medicines.barcode` (opsional, unik), tabel `stock_opnames`, dan tabel `activity_logs`. Tidak menghapus data yang ada. Apabila ada migrasi lama yang juga belum dijalankan, periksa secara terpisah sebelum menjalankan perintah migrate.

## Dashboard

Filter 7, 14 atau 30 hari. Grafik menampilkan penjualan selesai (termasuk status lama completed), mengecualikan penjualan soft-deleted. Kasir hanya melihat angka penjualannya sendiri. Laba kotor memakai biaya pada detail transaksi dan tidak berarti laba bersih. Admin dapat melihat stok layak jual menipis, masa kedaluwarsa dan waktu backup terakhir.

## Barcode

Pada Data Obat, kode internal tetap otomatis dan tidak dapat diedit. Isi barcode produk jika tersedia. Barcode disimpan sebagai string (nol di depan tidak dihilangkan); nilai harus unik dan tidak boleh memakai pola kode internal OBAT. Pada halaman transaksi, masukkan barcode atau kode internal di kolom Scan barcode, lalu tekan Enter atau tombol Tambah. Scanner USB/Bluetooth mode keyboard bisa digunakan dengan cara yang sama. Stok dan FEFO tetap diperiksa server ketika transaksi disimpan.

Tombol Gunakan kamera memakai BarcodeDetector dan kamera belakang bila tersedia. Fitur itu memerlukan konteks aman HTTPS (atau localhost), izin kamera, serta browser yang mendukung BarcodeDetector. Kamera berhenti otomatis setelah satu pembacaan atau saat halaman ditutup. Browser tanpa dukungan tetap memakai input manual/scanner USB/Bluetooth. Tidak ada gambar kamera yang dikirim ke server.

## Stok opname

Khusus admin aktif. Cari dan buka setiap entri stok; hitung fisik per entri (termasuk stok nol/kedaluwarsa), masukkan jumlah dan alasan. Sistem menolak perubahan jika stok telah berubah sejak halaman dibuka, dan menolak token form yang sudah digunakan. Selisih positif atau negatif menghasilkan pergerakan stok masuk/keluar yang memiliki petugas dan referensi opname; hasil yang sama dicatat tanpa pergerakan stok. Penjualan FEFO tetap menolak stok kedaluwarsa.

## Audit aktivitas

Khusus admin aktif. Menyimpan waktu, nama/peran petugas, jenis aktivitas, serta referensi ID saat tersedia. Audit merekam login/logout yang berhasil dan perubahan kategori, obat, stok, penjualan, pengguna, serta stok opname setelah fitur diaktifkan. Tidak menyimpan kata sandi, token, atau isi permintaan. Audit tidak merekonstruksi riwayat lama, tidak mencatat setiap kunjungan halaman, dan bukan log versi penuh setiap nilai sebelum/sesudah. Audit dan mutasi data bisnis disimpan dalam transaksi yang sama.

## Backup database otomatis

`php artisan apotek:backup` membuat snapshot SQLite yang konsisten melalui VACUUM INTO dari koneksi read-only dan menjalankan integrity_check pada hasil snapshot. Snapshot ditulis ke direktori privat, selesai dengan rename, dan izin file 0600. Jangan menyimpan backup di folder publik atau mengunggah backup ke GitHub.

Default: `storage/app/private/apotek-backups`, menyimpan 30 snapshot terakhir. Opsional konfigurasi di .env:

```dotenv
APOTEK_BACKUP_DIRECTORY=/home/USER/apotek-backups
APOTEK_BACKUP_KEEP=30
```

Gunakan direktori khusus dengan izin 0700, bukan folder umum. Retensi hanya menghapus file dengan pola nama snapshot aplikasi setelah snapshot baru lolos integrity_check; backup manual yang berbeda nama tidak disentuh. Simpan juga salinan terenkripsi di lokasi terpisah sesuai kebijakan privasi apotek dan uji pemulihan pada database salinan.

Scheduler menjadwalkan backup harian pukul 02.00 menurut zona waktu aplikasi. **Kode jadwal tidak otomatis menjalankan scheduler di server.** Pada hosting yang persisten, jalankan Laravel scheduler melalui cron setiap menit, menggunakan path PHP yang benar:

```cron
* * * * * cd /path/to/apotek-intan-farma && /path/to/php artisan schedule:run >> /dev/null 2>&1
```

Untuk sesi Cloud Shell sementara, gunakan `php artisan schedule:work` hanya selama shell berjalan; Cloud Shell dapat berhenti ketika tidak aktif, jadi backup harian tidak terjamin saat sesi ditutup. Gunakan hosting persisten atau scheduler terkelola untuk jaminan jadwal. Cek `php artisan schedule:list` dan waktu backup terakhir pada dashboard admin.

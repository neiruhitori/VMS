# VMS Desktop

## Menjalankan aplikasi di Windows

Pastikan MySQL dari Laragon aktif dan database `db_village` sudah tersedia. Konfigurasi backend di `backend/.env` harus menunjuk ke database tersebut dan memiliki pengaturan SMTP yang valid.

Dari PowerShell:

```powershell
Set-Location D:\laragon\www\VMS\desktop
npm install
npm run dev
```

Perintah `npm run dev` menjalankan Vite, Electron, dan server Laravel lokal (`127.0.0.1:8000`). PHP 8.3 atau lebih baru harus tersedia di Laragon (atau atur `VMS_PHP_PATH`). Untuk setup backend baru, jalankan `composer install` dari folder `backend`, sesuaikan `.env`, lalu jalankan `php artisan migrate` dari folder tersebut. Jangan gunakan `migrate:fresh` pada database yang berisi data.

## Installer lokal Windows

Installer menyertakan kode backend dan dependensi Composer, tetapi tidak menyertakan MySQL, file konfigurasi `.env`, atau data runtime. Komputer pemakai tetap perlu Laragon dengan MySQL serta PHP 8.3 atau lebih baru. Secara default aplikasi membaca `.env` dari `D:\laragon\www\VMS\backend\.env`; letakkan file konfigurasi tersebut di sana. Jika Laragon atau konfigurasi berada di lokasi berbeda, atur `VMS_LARAGON_PATH` ke folder Laragon dan/atau `VMS_ENV_PATH` ke folder yang berisi `.env`. `VMS_PHP_PATH` dapat menunjuk langsung ke `php.exe`. `VMS_BACKEND_PATH` dapat dipakai untuk memakai backend beserta `.env` dari folder lain.

Buat installer dari folder `desktop`:

```powershell
Set-Location D:\laragon\www\VMS\desktop
npm run package:win
```

File installer dibuat di folder `desktop\release`. Setelah dipasang, aktifkan MySQL di Laragon dan buka aplikasi VMS. Electron akan menyajikan antarmuka lokal, menjalankan backend Laravel secara otomatis, dan menghentikan proses backend yang dimulainya saat aplikasi ditutup. File konfigurasi serta data runtime tetap berada di luar folder instalasi; storage dan cache Laravel yang perlu ditulis disimpan di folder data aplikasi Windows. Tidak perlu menjalankan `php artisan serve`, `npm run dev`, atau memasang Node.js pada komputer pemakai. Installer tidak menjalankan migrasi database secara otomatis; jalankan migrasi saat versi backend memang membutuhkannya. Jika MySQL tidak aktif atau `.env` tidak ditemukan, aplikasi menampilkan pesan kesalahan.

## Aktivasi dan login

1. Pada First Run, buat akun Super Administrator. Email harus belum pernah dipakai. Setelah akun berhasil dibuat, aplikasi langsung menampilkan halaman konfirmasi menggunakan email tersebut; buka tautan aktivasi di email, lalu kembali ke aplikasi dan lanjut login. Jika halaman ditutup, login dengan akun belum aktif akan membuka halaman konfirmasi lagi. Email aktivasi dapat dikirim ulang tanpa batas, dengan cooldown 3 menit.
2. Login dengan username dan password, lalu masukkan kode OTP yang dikirim ke email. OTP berlaku 3 menit dan maksimal lima percobaan. Kode dapat dikirim ulang tanpa batas, tetapi perlu menunggu cooldown 3 menit setiap kali.
3. Sesi tetap tersimpan saat jendela aplikasi ditutup. Login ulang diperlukan setelah 120 menit tanpa aktivitas atau setelah memilih **Keluar**.
4. Akun yang dibuat administrator juga harus mengaktifkan emailnya sebelum dapat login.
5. **Lupa password** mengirim tautan reset ke email akun terdaftar; tautan membuka formulir untuk membuat password baru.

## Dashboard admin

Setelah OTP berhasil, sidebar menampilkan menu statis Dashboard, Manajemen User, dan Manajemen Menu sesuai akses pengguna, serta menu dinamis yang dibuat administrator. Menu dinamis membuka halaman kosong sampai kontennya ditambahkan melalui kode. Ringkasan dashboard menampilkan jumlah akun aktif dan yang masih menunggu aktivasi bila pengguna berhak melihat data user.
Folder aset AdminLTE hanya menyimpan stylesheet yang digunakan, stylesheet Font Awesome, webfont yang dirujuk, dan lisensinya.

Manajemen User menyediakan pencarian, pembuatan akun dengan email aktivasi, perubahan data, status, dan jabatan. Email akun yang dibuat administrator berisi nama, username, dan password awal; saat aktivasi, pengguna dapat mempertahankan password tersebut atau menggantinya. Profil dapat dibuka dari menu akun di navbar untuk mengubah nama/email, mengganti password, atau menghapus akun. Perubahan email mewajibkan aktivasi ulang dan mengakhiri sesi saat ini.

Akun pemegang role **Super Administrator** harus memilih pengguna aktif dan terverifikasi untuk menerima role tersebut sebelum akun dapat dihapus. Transfer role dan penghapusan akun diproses dalam satu transaksi; role tertinggi juga tidak dapat dihapus dari akun terakhir yang memegangnya melalui Manajemen User.

Tabel pengguna memakai pemrosesan server-side Yajra DataTables. Create, edit, dan delete dilakukan melalui modal. Manajemen Menu menambahkan nama menu ke katalog; sistem membuat permission Lihat, Buat, Edit, dan Hapus secara otomatis. Form Manajemen User menampilkan menu sebagai baris dan aksi sebagai ceklis, berdasarkan katalog menu. Super Administrator otomatis mendapat akses penuh dan menjadi satu-satunya role yang dapat mengatur permission langsung per pengguna. Permission dari role tetap berlaku di samping permission langsung.

Dashboard tersedia untuk semua pengguna. Manajemen User dan Manajemen Menu hanya tersedia untuk Super Administrator; menu dinamis dapat diaktifkan atau dinonaktifkan, dan hanya menu aktif yang tampil di sidebar. Atur permission menu dinamis melalui ceklis di **Manajemen User**.

Tabel `permissions` dan pivot `permission_role` adalah data internal untuk menghubungkan aksi menu dengan role, bukan tempat mengatur menu secara manual. Tambahkan menu melalui **Manajemen Menu**.

Setelah pembaruan aplikasi, terapkan migrasi permission dan alur aktivasi dari folder backend:

```powershell
Set-Location D:\laragon\www\VMS\backend
php artisan migrate
```

## Pemeriksaan

```powershell
Set-Location D:\laragon\www\VMS\backend
php artisan test

Set-Location D:\laragon\www\VMS\desktop
npm run build
npm run lint
```

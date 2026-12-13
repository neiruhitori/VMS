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

`npm run dev` memakai `backend/.env` untuk backend lokal. Simpan salinan konfigurasi hosting dengan nama lain yang diabaikan Git, seperti `backend/.env.lama`; jangan commit file env.

## Installer Windows

`npm run dev` memakai backend lokal Laragon. Saat ini installer juga disetel ke mode lokal karena API hosting belum tersedia.

Alamat API dan pilihan mode ada di `desktop/api.config.js`. `npm run dev` selalu menggunakan API lokal. Sementara hosting tidak tersedia, biarkan `USE_LOCAL_API_IN_PACKAGED_APP = true` agar installer juga memakai backend lokal. Setiap komputer pemakai memerlukan Laragon, MySQL, PHP 8.3 atau lebih baru, file `D:\laragon\www\VMS\backend\.env`, dan database `db_village`. Backend beserta dependensinya disertakan dalam installer; file `.env` lokal tetap harus disiapkan pada komputer tersebut. Ubah nilai menjadi `false` lagi saat API hosting tersedia.

Buat installer dari folder `desktop`:

```powershell
Set-Location D:\laragon\www\VMS\desktop
npm run package:win
```

File installer dibuat di folder `desktop\release`. Electron menyajikan antarmuka dari komputer pemakai. Dalam mode hosting, Electron memeriksa API `apivms.velunastore.my.id` lalu mengirim permintaan aplikasi ke sana. Dalam mode lokal, Electron menjalankan backend Laravel otomatis dan menghentikannya saat aplikasi ditutup. Kedua mode tidak memerlukan `php artisan serve`, `npm run dev`, atau Node.js pada komputer pemakai.

Untuk backend hosting, gunakan `.env` produksi terpisah. Atur `APP_URL=https://apivms.velunastore.my.id`, `APP_DEBUG=false`, `FRONTEND_URL=http://127.0.0.1:5173`, dan `SANCTUM_STATEFUL_DOMAINS=127.0.0.1:5173,localhost:5173`. Atur `SESSION_SECURE_COOKIE=true` dan `SESSION_SAME_SITE=none` agar sesi lintas origin dari aplikasi desktop dapat memakai HTTPS. Gunakan database hosting khusus VMS, `APP_KEY` produksi sendiri, serta konfigurasi SMTP hosting. Jangan unggah `.env` lokal. Pastikan HTTPS aktif sebelum aplikasi desktop memakai API.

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

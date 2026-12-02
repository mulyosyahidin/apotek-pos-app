# Laporan Scan Potensi Bug — Apotek POS App

Tanggal scan: 30 November 2026

Cakupan: semua controller, model, migration, job backup, dan halaman kasir (frontend). Temuan dicocokkan dengan data produksi (backup `db_apotek_20261130_000006`).

Ringkasan: ada **4 bug kritis**. Dua bisa menghapus atau merusak riwayat penjualan, dua lagi membuka akses kasir ke siapa saja dan membuat transaksi tercatat dobel.

## Status perbaikan

Keterangan status: ⏳ Belum diperbaiki · 🔧 Sedang dikerjakan / sebagian diperbaiki · ✅ Sudah diperbaiki · ➖ Tidak diperbaiki (disengaja / diterima)

| # | Bug | Tingkat | Status |
|---|-----|---------|--------|
| [1](#bug-1) | Menghapus supplier, grup produk, atau user ikut menghapus permanen riwayat penjualan | 🔴 Kritis | ✅ Sudah diperbaiki |
| [2](#bug-2) | Siapa pun bisa mendaftar lalu langsung menjadi kasir | 🔴 Kritis | ✅ Sudah diperbaiki |
| [3](#bug-3) | Proses penjualan tidak memakai DB transaction maupun lock | 🔴 Kritis | ✅ Sudah diperbaiki |
| [4](#bug-4) | Transaksi yang gagal karena stok kurang tetap terlihat "Berhasil" di layar | 🔴 Kritis | ✅ Sudah diperbaiki |
| [5](#bug-5) | Halaman detail laporan crash kalau ada produk yang sudah dihapus | 🟠 Tinggi | ✅ Sudah diperbaiki |
| [6](#bug-6) | Menjual produk yang sudah dihapus menyebabkan error 500 | 🟠 Tinggi | ✅ Sudah diperbaiki |
| [7](#bug-7) | Total yang ditampilkan bisa berbeda dengan yang ditagih | 🟠 Tinggi | ✅ Sudah diperbaiki |
| [8](#bug-8) | Produk kedaluwarsa dan nonaktif tetap bisa dijual | 🟠 Tinggi | ✅ Sudah diperbaiki |
| [9](#bug-9) | Produk kedaluwarsa tidak bisa diedit | 🟠 Tinggi | ✅ Sudah diperbaiki |
| [10](#bug-10) | Cache harga produk tidak selalu dihapus | 🟡 Sedang | ✅ Sudah diperbaiki |
| [11](#bug-11) | Tanda `stock_change` tidak konsisten | 🟡 Sedang | ✅ Sudah diperbaiki |
| [12](#bug-12) | Riwayat stok kosong menumpuk | 🟡 Sedang | ✅ Sudah diperbaiki |
| [13](#bug-13) | Kasir bisa menghapus produk serta mengubah harga dan stok | 🟡 Sedang | 🔧 Sebagian diperbaiki |
| [14](#bug-14) | Item yang sama ditambahkan berkali-kali bisa melebihi stok | 🟡 Sedang | ✅ Sudah diperbaiki |
| [15](#bug-15) | Backup bisa macet atau kehilangan cadangan lama | 🟡 Sedang | ✅ Sudah diperbaiki |
| [16](#bug-16) | Backup Telegram menumpuk di disk | 🟡 Sedang | ✅ Sudah diperbaiki |
| [17](#bug-17) | Filter laporan custom tanpa tanggal salah label / error 500 | 🟢 Rendah | ✅ Sudah diperbaiki |
| [18](#bug-18) | `per_page` tidak dibatasi | 🟢 Rendah | ✅ Sudah diperbaiki |
| [19](#bug-19) | API pencarian produk tanpa `limit` | 🟢 Rendah | ✅ Sudah diperbaiki |
| [20](#bug-20) | Password database terlihat di argumen `mysqldump` | 🟢 Rendah | ✅ Sudah diperbaiki |
| [21](#bug-21) | `limitText(null)` menyebabkan crash | 🟢 Rendah | ✅ Sudah diperbaiki |
| [22](#bug-22) | Status produk tidak bisa diubah dari form; memilih status merusak satuan | 🟠 Tinggi | ✅ Sudah diperbaiki |

Detail perbaikan untuk setiap bug ada di bagian **Perbaikan yang dilakukan** pada masing-masing bug.

---

## 🔴 Kritis

<a id="bug-1"></a>

### 1. Menghapus supplier, grup produk, atau user ikut menghapus permanen riwayat penjualan

- Di `database/migrations/2025_02_16_231226_create_products_table.php:33-34`, foreign key ke supplier dan grup produk memakai `cascadeOnDelete`.
- Supplier dan grup produk tidak memakai soft delete, jadi `SupplierController.php:163` dan `ProductGroupController.php:122` benar-benar menghapus barisnya.
- Akibatnya database ikut menghapus semua produk milik supplier atau grup itu. Penghapusan ini melewati soft delete produk. Lalu `transaction_items` dan `product_stock_histories` produk itu ikut terhapus.
- Total di tabel `transactions` tetap ada, tetapi item-itemnya hilang. Laporan dan audit jadi rusak.
- Pola yang sama berlaku untuk user. `transactions.user_id` memakai `cascadeOnDelete`, dan `ProfileController.php:56` membolehkan user menghapus akunnya sendiri. Kalau itu terjadi, **semua transaksi kasir tersebut ikut terhapus**.

**Status:** ✅ Sudah diperbaiki (30 November 2026)

**Perbaikan yang dilakukan:**

- **Foreign key diubah ke `restrictOnDelete`** lewat migration baru `database/migrations/2026_11_30_000000_protect_sales_history_from_cascading_deletes.php`. Kolom yang diubah: `products.supplier_id`, `products.product_group_id`, `transactions.user_id`, `transaction_items.product_id`, `product_stock_histories.product_id`, dan `product_stock_histories.user_id`. Hard delete baris yang masih dipakai (dari aplikasi, tinker, atau phpMyAdmin) sekarang ditolak database. `transaction_items.transaction_id` tetap cascade karena item memang bagian dari transaksi.
- **Soft delete untuk supplier dan grup produk.** Migration yang sama menambah kolom `deleted_at`, dan model `app/Models/Supplier.php` serta `app/Models/Product_group.php` memakai `SoftDeletes`. Tombol "Hapus" tetap jalan; produk dan riwayatnya tidak ikut terhapus dan tampil tanpa supplier/grup.
- **Validasi tambah produk** (`ProductController@store`) sekarang menolak supplier/grup yang sudah dihapus (`exists:...,deleted_at,NULL`). Validasi edit produk tetap menerima supplier/grup lama supaya produk lama masih bisa disimpan.
- **Teks dialog hapus grup produk** (`resources/js/Pages/ProductGroups/Index.jsx`) diperbarui; sebelumnya menyebut produk dalam grup ikut dihapus.
- **Fitur hapus akun sendiri dihapus:** route `DELETE /profile`, method `ProfileController@destroy`, komponen `resources/js/Pages/Profile/Partials/DeleteUserForm.jsx` (sudah tidak dipakai di halaman profil), dan dua test lama untuk fitur itu di `tests/Feature/ProfileTest.php`.
- **Pengganti hapus kasir: fitur nonaktifkan kasir oleh admin.** Kolom baru `users.is_active` (migration `2026_11_30_000100_add_is_active_to_users_table.php`); tombol Nonaktifkan/Aktifkan dengan dialog konfirmasi di halaman detail kasir dan kolom Status di daftar kasir; route `cashiers.deactivate` / `cashiers.activate`. Kasir nonaktif ditolak saat login (pesan khusus hanya muncul jika password benar), sesi yang sedang berjalan langsung dikeluarkan oleh middleware `EnsureUserIsActive`, dan akses API ditolak oleh `EnsureUserHasRole`.
- **Perbaikan lanjutan (ditemukan saat menulis test #3):** model `User` sekarang punya nilai default `is_active = true` (`$attributes`). Sebelumnya user yang baru dibuat dan langsung dipakai tanpa dimuat ulang dari database dianggap nonaktif oleh middleware lalu di-logout.

<a id="bug-2"></a>

### 2. Siapa pun bisa mendaftar lalu langsung menjadi kasir

- `/register` terbuka untuk umum (`routes/auth.php:15-18`).
- `RegisteredUserController.php:39` tidak mengisi `role`, jadi user baru mendapat nilai default kolom: `cashier`.
- `User` tidak mengimplementasikan `MustVerifyEmail`, sehingga middleware `verified` selalu lolos.
- Akibatnya orang luar bisa masuk ke kasir, mengedit stok dan harga, bahkan menghapus produk.

**Status:** ✅ Sudah diperbaiki (30 November 2026)

**Perbaikan yang dilakukan:**

- **Registrasi publik dihapus seluruhnya.** Aplikasi ini tidak membutuhkannya karena akun kasir dibuat admin lewat menu Kasir (`CashierUserController`).
  - Route `GET /register` dan `POST /register` dihapus dari `routes/auth.php`. `/register` sekarang mengembalikan 404.
  - Dihapus: `app/Http/Controllers/Auth/RegisteredUserController.php`, `resources/js/Pages/Auth/Register.jsx`, dan test lama `tests/Feature/Auth/RegistrationTest.php`.
  - Dihapus juga `resources/js/Pages/Welcome.jsx`, sisa bawaan Breeze yang tidak pernah dirender tetapi masih menautkan ke route `register`.

<a id="bug-3"></a>

### 3. Proses penjualan tidak memakai DB transaction maupun lock

Lokasi: `CashierController.php:50-112`

- **Data bisa tersimpan setengah.** Header transaksi dibuat lebih dulu, lalu item disimpan satu per satu. Kalau ada error di tengah jalan, sebagian item tidak tercatat.
  - Di data produksi ada **6 transaksi (ID 141, 142, 143, 145, 151, 166 — 28 April 2025)** yang total di header-nya tidak sama dengan jumlah itemnya, sesuai dengan pola ini.
- **Race condition.** Dua kasir yang menjual produk yang sama pada saat bersamaan bisa sama-sama lolos cek stok, sehingga stok terjual melebihi persediaan.
- **Update stok yang hilang.** `ProductController@update` (baris 275-279) menimpa stok dengan nilai dari form. Penjualan yang terjadi di antara saat form dibuka dan saat disimpan jadi hilang dari hitungan stok.

**Status:** ✅ Sudah diperbaiki (30 November 2026)

**Perbaikan yang dilakukan:**

- **Penjualan dalam satu DB transaction dengan lock** (`app/Http/Controllers/CashierController.php`). Seluruh proses (cek stok, buat transaksi, simpan item, kurangi stok, catat riwayat) dibungkus `DB::transaction`. Baris produk dikunci dengan `lockForUpdate` (urut berdasarkan ID supaya tidak deadlock), jadi dua kasir tidak bisa menjual stok yang sama bersamaan. Kalau ada yang gagal, tidak ada data yang tersimpan sama sekali.
- **Baris produk yang sama digabung dulu** sebelum cek stok. Sebelumnya dua baris produk yang sama (misalnya 3 + 3 dengan stok 5) lolos cek satu per satu dan membuat stok minus.
- **Harga diambil dari baris produk yang dikunci**, bukan dari cache 1 hari (`findProductById` dihapus).
- **Update stok yang hilang di edit produk** (`ProductController@update`, `resources/js/Pages/Products/Edit.jsx`). Form sekarang juga mengirim `original_stock` (stok saat form dibuka). Update berjalan dalam transaction dengan lock:
  - Kalau kolom stok tidak diubah, stok terkini dipertahankan, jadi penjualan selama form terbuka tidak tertimpa.
  - Kalau kolom stok diubah tetapi stok di database sudah berubah sejak form dibuka, penyimpanan ditolak dengan pesan untuk memuat ulang halaman.
  - Riwayat stok mencatat stok sebelum dari baris yang dikunci, bukan dari data saat form dibuka.
- Diuji lewat tinker dalam transaction yang di-rollback: stok kurang (baris digabung), produk terhapus di tengah keranjang (tidak ada yang tersimpan), penjualan valid, serta tiga skenario edit stok.
- Diverifikasi di browser (Google Chrome): penjualan melebihi stok ditolak tanpa data tersimpan; edit stok saat ada penjualan di tab lain ditolak dengan pesan; edit tanpa mengubah stok mempertahankan stok terkini.
- **Test otomatis** (Pest):
  - `tests/Feature/CashierSaleTest.php` (8 test): penjualan valid, harga medis, penggabungan baris produk yang sama, stok kurang membatalkan seluruh penjualan, rollback saat error di tengah penyimpanan, produk terhapus (bug #6), dan harga dari database bukan cache (bug #10).
  - `tests/Feature/ProductStockUpdateTest.php` (4 test): stok tidak diubah tidak menimpa penjualan, stok diubah ditolak saat konflik, stok diubah tersimpan tanpa konflik, request tanpa `original_stock`.
  - 7 dari 12 test gagal bila dijalankan terhadap kode sebelum perbaikan, jadi test ini benar-benar menangkap bug-nya.
  - Test berjalan di SQLite `:memory:` (`phpunit.xml`). `tests/TestCase.php` menolak menjalankan test di database selain SQLite in-memory atau database berakhiran `_testing`, karena sebelumnya test akan memakai database dari `.env` dan `RefreshDatabase` akan mengosongkannya.

<a id="bug-4"></a>

### 4. Transaksi yang gagal karena stok kurang tetap terlihat "Berhasil" di layar

- Saat stok kurang, server mengembalikan `redirect()->back()->with('info', ...)` (`CashierController.php:55`).
- Bagi Inertia, respons ini termasuk sukses, jadi `onSuccess` di `resources/js/Pages/Dashboard/Index.jsx:177` tetap jalan: keranjang dikosongkan dan muncul popup **"Berhasil menambah transaksi"**.
- Kasir bisa menyangka transaksi sudah tersimpan, padahal tidak.

**Status:** ✅ Sudah diperbaiki (30 November 2026)

**Perbaikan yang dilakukan:**

- **Server mengirim validation error, bukan pesan `info`.** `CashierController@store` sekarang melempar `ValidationException` dengan key `items` ketika stok kurang atau produk sudah dihapus. Inertia lalu menjalankan `onError`, bukan `onSuccess`.
- **Halaman kasir** (`resources/js/Pages/Dashboard/Index.jsx`): saat gagal muncul popup **"Transaksi gagal"** berisi alasannya, dan keranjang, nama, serta isian lain **tidak dikosongkan** sehingga kasir tinggal menyesuaikan jumlah. Error validasi lain (misalnya nama kosong) juga tampil di popup yang sama.
- **Popup bisa muncul berulang kali.** `react-sweetalert2` hanya membuka popup ketika nilai `show` berubah, jadi popup kedua di halaman yang sama (misalnya "Berhasil!" setelah "Transaksi gagal") sebelumnya tidak akan muncul. Sekarang semua popup lewat helper `showAlert` yang mereset `show` saat popup ditutup.
- Banner kuning `info` dan prop `info` di `DashboardController` dihapus karena tidak dipakai lagi.
- Test yang ada di `tests/Feature/CashierSaleTest.php` disesuaikan: kegagalan sekarang diperiksa dengan `assertSessionHasErrors(['items' => ...])`.
- Diverifikasi di browser (Google Chrome): sebelum perbaikan, menyimpan 6 botol saat stok 5 menampilkan popup "Berhasil!" dan mengosongkan keranjang walau transaksi tidak tersimpan. Setelah perbaikan muncul popup "Transaksi gagal" dengan keranjang tetap utuh, lalu setelah jumlah dikurangi transaksi tersimpan dan popup "Berhasil!" muncul.

---

## 🟠 Tinggi

<a id="bug-5"></a>

### 5. Halaman detail laporan crash kalau ada produk yang sudah dihapus

- `resources/js/Pages/Reports/Show.jsx:123` memanggil `item.product.name`. Relasi ke produk yang sudah di-soft delete mengembalikan `null`, sehingga halaman menjadi putih (TypeError).
- Data produksi: ada **198 produk terhapus**, dan **348 transaksi** tidak bisa dibuka detailnya.

**Status:** ✅ Sudah diperbaiki (30 November 2026)

**Perbaikan yang dilakukan:**

- **Backend** (`ReportController@show`): relasi `items.product` dimuat dengan `withTrashed()`, sehingga produk yang sudah di-soft delete tetap ikut dan nama aslinya tampil di detail laporan.
- **Frontend** (`resources/js/Pages/Reports/Show.jsx`): produk yang sudah dihapus diberi label kecil **"produk dihapus"** di samping namanya, dan nama produk memakai pengaman (`item.product?.name ?? '-'`) supaya halaman tidak crash kalau data produk benar-benar tidak ada.
- Pola serupa di halaman lain sudah dicek: `cashier.name` dan `history.user.name` aman karena user tidak bisa dihapus lagi sejak perbaikan #1; supplier dan grup produk di detail produk sudah dijaga dengan pengecekan `null`.
- Diverifikasi di browser (Google Chrome): sebelum perbaikan, transaksi #22269 (3 item, 1 produk terhapus) tampil sebagai halaman putih dengan error `TypeError: Cannot read properties of null (reading 'name')` di console. Setelah perbaikan halaman tampil lengkap, item ke-3 "HOTIN TUBE PTH 60 GR" diberi label "produk dihapus", tanpa error di console. Transaksi normal (#35007) tetap tampil seperti biasa.

<a id="bug-6"></a>

### 6. Menjual produk yang sudah dihapus menyebabkan error 500

- Rule `exists:products,id` (`CashierController.php:21`) tidak memeriksa soft delete, jadi produk terhapus tetap lolos validasi.
- Setelah itu `Product::find()` mengembalikan `null`, dan `$getProduct->stock` (baris 53) memicu error.

**Status:** ✅ Sudah diperbaiki (30 November 2026), ikut terselesaikan oleh perbaikan #3

**Perbaikan yang dilakukan:**

- `CashierController@store` sekarang memuat produk lewat query yang otomatis mengabaikan produk yang di-soft delete. Kalau ada produk terhapus di keranjang, transaksi dibatalkan seluruhnya dan kasir mendapat pesan "Produk dengan ID ... tidak ditemukan atau sudah dihapus", bukan error 500.
- Sejak perbaikan #4, pesan ini dikirim sebagai validation error dan tampil di popup "Transaksi gagal".

<a id="bug-7"></a>

### 7. Total yang ditampilkan bisa berbeda dengan yang ditagih

- Setelah transaksi bertipe Medis, `reset()` mengembalikan `data.customer_type` ke `general`. Tetapi state `customerType` (`resources/js/Pages/Dashboard/Index.jsx:29`) tetap `medical`.
- Untuk transaksi berikutnya, dropdown menampilkan "Umum" tetapi total dihitung dengan harga Medis. Server sendiri menagih dengan harga Umum.

**Status:** ✅ Sudah diperbaiki (30 November 2026)

**Perbaikan yang dilakukan:**

- **Satu sumber untuk tipe pembeli** (`resources/js/Pages/Dashboard/Index.jsx`). State `customerType` yang terpisah dihapus; tipe pembeli sekarang selalu dibaca dari `data.customer_type`, yaitu nilai yang tampil di dropdown dan yang dikirim ke server. Setelah `reset()` keduanya tidak bisa lagi berbeda.
- **Total dihitung dari isi keranjang** setiap render, bukan disimpan sebagai state yang ditambah/dikurangi manual (`setTotal` dihapus dari tambah item, hapus item, ganti tipe pembeli, dan reset).
- **Kembalian ikut dihitung ulang.** Sebelumnya kembalian hanya dihitung saat kolom "Bayar" diketik, sehingga jadi basi kalau setelah itu item ditambah/dihapus atau tipe pembeli diganti. Sekarang kembalian dihitung dari "Bayar" dan total terkini.
- **Kembalian negatif saat uang kurang.** Kalau "Bayar" lebih kecil dari total, kolom "Kembali" sekarang menampilkan kekurangannya sebagai angka negatif berwarna merah (misalnya -Rp 38.000), bukan Rp 0.
- **Kolom "Bayar" berformat Rupiah.** Kolom ini sekarang menampilkan "Rp 50.000" seperti kolom "Kembali"; kasir cukup mengetik angka, dan hanya digitnya yang dipakai sebagai nilai.
- Diverifikasi di browser (Google Chrome): setelah transaksi Medis (#35008, Rp 34.400) disimpan, dropdown kembali ke Umum dan produk yang sama langsung dihitung Rp 38.000. Kembalian ikut berubah saat tipe pembeli diganti (Rp 12.000 → Rp 15.600) dan saat item ditambah (→ Rp 0 saat diuji; sejak perubahan berikutnya kekurangan ditampilkan negatif berwarna merah, dan perubahan itu serta format Rupiah di kolom "Bayar" belum dicek ulang di browser). Transaksi Umum berikutnya (#35009) tersimpan Rp 76.000 dengan harga Rp 38.000 per item, sama dengan yang tampil di layar.

<a id="bug-8"></a>

### 8. Produk kedaluwarsa dan nonaktif tetap bisa dijual

- Backend tidak mengecek `expire_date` maupun `status`.
- Data produksi: ada **80 item terjual setelah tanggal kedaluwarsanya**.
- Ini juga berlaku untuk produk yang dinonaktifkan selama dia sudah ada di keranjang atau dikirim langsung ke API.

**Status:** ✅ Sudah diperbaiki (30 November 2026)

**Keputusan:** produk **nonaktif tidak boleh dijual**. Produk **kadaluarsa tetap boleh dijual** karena tanggal di sistem bisa saja belum diperbarui admin, tetapi kasir harus diberi peringatan.

**Perbaikan yang dilakukan:**

- **Produk nonaktif ditolak server** (`CashierController@store`): di dalam transaction, produk dengan status selain `active` membatalkan penjualan dengan pesan "Produk ... sedang nonaktif dan tidak bisa dijual." Pesan tampil di popup "Transaksi gagal" (perbaikan #4). Ini menutup kasus produk dinonaktifkan saat sudah ada di keranjang, atau request yang dikirim langsung ke server; pencarian produk di kasir sejak awal hanya menampilkan produk aktif.
- **Peringatan produk kadaluarsa di halaman kasir:**
  - Hasil pencarian produk (`Dashboard/Components/ProductSelect.jsx`): tanggal expire yang sudah lewat ditampilkan merah dengan keterangan "(kadaluarsa)". Produk tanpa tanggal expire menampilkan "-" (sebelumnya tampil "1/1/1970").
  - Keranjang (`Dashboard/Index.jsx`): badge merah **"Kadaluarsa dd/mm/yyyy"** di samping nama produk.
  - Banner kuning di atas keranjang bila ada item kadaluarsa, berisi jumlah item dan anjuran memeriksa tanggal pada kemasan serta meminta admin memperbarui tanggal di sistem.
- Helper baru `isExpired()` di `resources/js/utils.js`: produk dianggap kadaluarsa bila tanggal expire **sebelum hari ini** (waktu lokal); produk yang kadaluarsa hari ini belum dianggap kadaluarsa.
- Data lokal saat perbaikan: 276 produk nonaktif dan 202 produk aktif yang tanggal expire-nya sudah lewat.
- Diverifikasi di browser (Google Chrome): CARMED CR 10% (expire 23/11/2026) tampil merah "(kadaluarsa)" di pencarian, mendapat badge dan banner peringatan di keranjang, dan tetap terjual (transaksi #35010). ANDALAN 3 BLN 3 CC yang dinonaktifkan saat sudah di keranjang ditolak dengan popup "Transaksi gagal: Produk ANDALAN 3 BLN 3 CC sedang nonaktif dan tidak bisa dijual." dan tidak ada transaksi tersimpan. Karena bug #22, produk dinonaktifkan langsung di database untuk pengujian ini, lalu diaktifkan kembali.
- Tidak ada test baru (tidak diminta); test yang ada tetap lolos dan `pnpm build` berhasil.

<a id="bug-9"></a>

### 9. Produk kedaluwarsa tidak bisa diedit

- Validasi update memakai `expire_date => after:today` (`ProductController.php:210`).
- Produk yang sudah kedaluwarsa atau kedaluwarsa hari ini tidak bisa disimpan, misalnya untuk menonaktifkannya, kecuali tanggalnya diubah.

**Status:** ✅ Sudah diperbaiki (30 November 2026)

**Perbaikan yang dilakukan:**

- **Validasi `expire_date` di `ProductController@update`**: aturan `after:today` sekarang hanya berlaku bila tanggal kadaluarsa **diubah** (`Rule::when`). Tanggal yang tidak diubah tetap diterima walaupun sudah lewat, sehingga produk kadaluarsa bisa diedit dan dinonaktifkan. Tanggal baru tetap harus setelah hari ini.
- Validasi di form **Tambah Produk** (`ProductController@store`) tidak diubah: produk baru tetap harus punya tanggal kadaluarsa setelah hari ini.
- Diperlihatkan di browser (Google Chrome) sebelum perbaikan: mengubah Status Jual CARMED CR 10% (expire 23/11/2026) menjadi INACTIVE ditolak dengan "Tanggal kadaluarsa harus setelah hari ini".
- Setelah perbaikan dicek lewat tinker (transaction di-rollback): tanggal lewat yang tidak diubah + status INACTIVE tersimpan; tanggal diganti ke tanggal lampau lain atau ke hari ini ditolak; tanggal diganti ke masa depan tersimpan. Belum dicek ulang di browser; test yang ada tetap lolos.
- Data lokal saat perbaikan: 465 produk dengan tanggal kadaluarsa yang sudah lewat atau jatuh hari ini (202 di antaranya masih aktif) sebelumnya tidak bisa disimpan lewat form Edit.

---

## 🟡 Sedang

<a id="bug-10"></a>

### 10. Cache harga produk tidak selalu dihapus

- `findProductById` menyimpan model produk di cache selama 1 hari.
- `destroy` tidak menghapus cache tersebut, dan perubahan stok tidak berdampak ke cache.
- Harga memang dihapus dari cache saat produk di-update, jadi saat ini relatif aman. Tetapi kode ini rapuh kalau ada jalur update lain, misalnya import atau tinker.

**Status:** ✅ Sudah diperbaiki (30 November 2026), ikut terselesaikan oleh perbaikan #3

**Perbaikan yang dilakukan:**

- Cache produk tidak lagi dibaca saat penjualan; harga diambil dari baris produk yang dikunci di database. Method `findProductById` dihapus dari `CashierController`.
- `Cache::forget('product-...')` di `ProductController@update` tidak lagi diperlukan, tetapi dibiarkan karena tidak berbahaya.

<a id="bug-11"></a>

### 11. Tanda `stock_change` tidak konsisten

- Untuk penjualan, nilainya positif (`before - after`, `CashierController.php:96`). Untuk update stok, pengurangan dicatat negatif (`after - before`, `ProductController.php:277`).
- Data produksi: semua 65.246 riwayat penjualan bertanda positif.

**Status:** ✅ Sudah diperbaiki (30 November 2026)

**Perbaikan yang dilakukan:**

- **Satu aturan untuk semua riwayat:** `stock_change = stok sesudah − stok sebelum`. Pengurangan selalu negatif, penambahan selalu positif. `CashierController@store` sekarang mencatat penjualan sebagai negatif (misalnya 7 → 5 tercatat −2); `ProductController@update` sudah memakai aturan ini.
- **Data lama diperbaiki** lewat migration `database/migrations/2026_11_30_000200_make_sale_stock_change_negative.php`: semua riwayat penjualan dihitung ulang menjadi `stock_after − stock_before`. Kolom stok sebelum dan sesudah tidak berubah. Migration bisa di-rollback (`down()` mengembalikan rumus lama untuk penjualan).
  - Sebelum migration dicek: 65.252 baris penjualan memakai rumus lama dan 6.482 baris update stok sudah memakai rumus baru; tidak ada baris yang tidak cocok dengan salah satunya.
  - Setelah migration di database lokal: 100% baris (penjualan dan update stok) sesuai aturan baru; semua 65.252 penjualan negatif.
- **Tampilan riwayat stok** (`resources/js/Pages/Products/Show.jsx`): kolom "Perubahan" menampilkan tanda dan warna, positif hijau dengan "+" (misalnya +10) dan negatif merah (misalnya −3).
- **Tambahan: filter jenis riwayat stok.** Di halaman Detail Produk ada dropdown **Jenis** (Semua / Penjualan / Update stok / Produk baru) di samping judul "Riwayat Stok". `ProductController@show` menerima parameter `stock_type` (nilai tak dikenal diabaikan), dan pagination mempertahankan filter. Dicek lewat tinker untuk AMOXAN SIRUP: semua 14, penjualan 9, update stok 5.
- Diperlihatkan di browser (Google Chrome) sebelum perbaikan: riwayat AMOXAN SIRUP menampilkan penjualan 2 → 0 sebagai "2" sementara update 10 → 7 tampil "-3". Setelah perbaikan dicek lewat tinker (rollback): penjualan baru 7 → 5 tercatat −2. Belum dicek ulang di browser; test yang ada tetap lolos.
- **Perlu dijalankan di produksi:** `php artisan migrate --force` untuk membalik tanda riwayat penjualan lama.

<a id="bug-12"></a>

### 12. Riwayat stok kosong menumpuk

- Setiap edit produk mencatat riwayat stok walaupun stoknya tidak berubah.
- Data produksi: ada **2.161 baris** dengan `stock_change = 0` yang tidak berguna.

**Status:** ✅ Sudah diperbaiki (30 November 2026)

**Perbaikan yang dilakukan:**

- `ProductController@update` hanya mencatat riwayat stok bila stok benar-benar berubah. Edit produk yang tidak mengubah stok (misalnya hanya mengganti harga, nama, atau status) tidak lagi menambah baris riwayat.
- Test yang ada di `tests/Feature/ProductStockUpdateTest.php` disesuaikan: edit tanpa perubahan stok sekarang diharapkan tidak menghasilkan riwayat sama sekali.
- **Data lama tidak dihapus:** 2.164 baris riwayat dengan perubahan 0 yang sudah ada tetap tersimpan.

<a id="bug-13"></a>

### 13. Kasir bisa menghapus produk serta mengubah harga dan stok

- `Route::resource('products')` berada di grup `role:admin,cashier` (`routes/web.php:15`).
- Perlu dikonfirmasi apakah ini memang disengaja.

**Status:** 🔧 Sebagian diperbaiki (30 November 2026, diperbarui 2 Desember 2026). Kasir sudah tidak bisa menghapus, dan stok tidak bisa lagi diubah lewat form Edit Produk (siapa pun, termasuk kasir). Mengubah harga masih boleh, menunggu keputusan.

**Perbaikan yang dilakukan:**

- **Hapus produk dan grup produk khusus admin.** Di `routes/web.php`, `products.destroy` dan `product-groups.destroy` dikeluarkan dari resource di grup `role:admin,cashier` dan didaftarkan ulang di grup `role:admin`. Kasir yang mencoba menghapus lewat request langsung mendapat 403.
- **Tombol hapus disembunyikan untuk kasir** di `resources/js/Pages/Products/Index.jsx`, `resources/js/Pages/Products/Show.jsx`, dan `resources/js/Pages/ProductGroups/Index.jsx`.
- Kasir masih bisa menambah dan mengedit produk (termasuk harga). Bagian ini belum diubah karena belum ada keputusan.
- **Stok dikunci di form Edit (2 Desember 2026, branch `feat/stock-update-events`).** `ProductController@update` mengabaikan `stock` dan `original_stock`; stok hanya berubah lewat penjualan dan (nanti) event stok. Field Stok di `ProductForm.jsx` tampil read-only saat edit. Stok sekarang disimpan per batch di tabel `product_batches` (`products.stock` = jumlah stok batch), dan penjualan memotong batch dengan urutan FEFO lewat `App\Services\ProductStockService`.

<a id="bug-14"></a>

### 14. Item yang sama ditambahkan berkali-kali bisa melebihi stok

- `handleAddItem` hanya mengecek `tempQuantity` terhadap stok, bukan jumlahnya ditambah kuantitas yang sudah ada di keranjang. Server tetap menolak, tetapi lalu terkena bug #4.
- Tidak ada pengecekan bahwa jumlah bayar ≥ total.

**Status:** ✅ Sudah diperbaiki (30 November 2026)

**Perbaikan yang dilakukan:**

- **A. Cek stok ke server saat menekan "Tambah".** Endpoint baru `GET /api/products/{product}/availability?quantity=N` (`App\Http\Controllers\API\ProductController@availability`, route `api.products.availability`, middleware sama dengan API pencarian: `auth:sanctum` dan `role:admin,cashier`). Endpoint memeriksa **stok terkini di database** dan status produk:
  - stok kurang → `available: false`, `reason: insufficient_stock`, pesan "Stok ... saat ini hanya N."
  - produk nonaktif → `reason: inactive`
  - produk sudah dihapus → 404 (route model binding mengabaikan produk yang di-soft delete)
  - Halaman kasir (`Dashboard/Index.jsx`) mengirim **jumlah total** produk itu (yang sudah di keranjang + jumlah baru). Bila ditolak, muncul popup, misalnya "Stok AMOXAN SIRUP saat ini hanya 7. Di keranjang sudah 6." Tombol Tambah nonaktif selama pengecekan berjalan, dan bila server tidak bisa dihubungi muncul popup "Gagal memeriksa stok".
  - Pengecekan lama yang memakai stok dari hasil pencarian (bisa basi) dihapus. Pengecekan di server saat Simpan (perbaikan #3) tetap ada sebagai pengaman terakhir.
- **B. Simpan hanya jika uang bayar cukup.** Tombol **Simpan** nonaktif selama Bayar kurang dari Total, dengan keterangan merah "Uang bayar kurang Rp ...". Transaksi selalu tercatat Lunas, jadi pembayaran harus menutup total.
- **Tombol "Uang pas"** di samping kanan kolom Bayar mengisi Bayar sama dengan Total, supaya kasir tidak perlu mengetik nominal untuk pembayaran pas. Tombol ini bertipe `button`, jadi tidak ikut menyimpan transaksi.
- **Tata letak kolom Bayar dan Kembali diperbaiki.** Kedua kolom sebelumnya memakai `h-[150%]` sehingga tingginya meluber keluar wadah dan menimpa elemen di bawahnya (tombol Uang pas dan keterangan "Uang bayar kurang" menumpuk di tombol Simpan). Sekarang tingginya normal seperti kolom lain.
- Dicek lewat tinker: AMOXAN SIRUP (stok 7) jumlah 7 → tersedia, jumlah 11 → stok tidak cukup; produk nonaktif → ditolak; jumlah 0 → ditolak validasi; produk terhapus → 404.
- Dicek di browser (Google Chrome): menambah produk memanggil endpoint availability; dengan Bayar Rp 0 tombol Simpan nonaktif dan muncul "Uang bayar kurang Rp 38.000…"; tombol Uang pas mengisi Bayar Rp 38.000, Kembali Rp 0, dan Simpan aktif. Popup penolakan stok dari endpoint belum dicek di browser. Tidak ada test baru (tidak diminta); test yang ada tetap lolos dan `pnpm build` berhasil.

<a id="bug-15"></a>

### 15. Backup bisa macet atau kehilangan cadangan lama

- `DatabaseBackupController@store` (baris 65-70) menghapus semua backup lama sebelum backup baru selesai. Kalau backup baru gagal, tidak ada cadangan sama sekali.
- Kalau worker mati keras, status tertahan di `Processing` selamanya. Akibatnya backup baru diblokir permanen (baris 52-63).

**Status:** ✅ Sudah diperbaiki (30 November 2026)

**Perbaikan yang dilakukan:**

- **Backup lama baru dihapus setelah backup baru berhasil.** `DatabaseBackupController@store` tidak lagi menghapus semua backup di awal. `CreateDatabaseBackupJob` menghapus backup yang lebih lama (beserta file-nya) hanya setelah backup baru berstatus Selesai, jadi aturan "simpan satu backup terbaru" tetap berlaku tetapi backup gagal tidak lagi meninggalkan aplikasi tanpa backup.
- **Backup macet tidak memblokir selamanya.** `DatabaseBackup::failStaleBackups()` menandai backup yang masih Menunggu/Diproses tanpa perubahan lebih dari 20 menit (`STALE_AFTER_MINUTES`; job sendiri timeout 15 menit) sebagai Gagal dengan pesan "Backup tidak selesai dalam 20 menit (proses latar belakang berhenti)." Dipanggil saat halaman Backup dibuka dan sebelum membuat backup baru.
- **File SQL sementara dibersihkan saat job gagal** (`CreateDatabaseBackupJob::failed()`), supaya dump setengah jadi tidak tertinggal di disk.
- Dicek lewat tinker (transaction di-rollback, file uji dihapus):
  - Backup Diproses 30 menit → ditandai Gagal; backup Diproses 1 menit → tetap Diproses.
  - Backup baru gagal (mysqldump tidak ditemukan) → Gagal; backup lama tetap ada; file `.sql` sisa terhapus.
  - Backup baru berhasil (dump database lokal, zip ±2,3 MB) → Selesai; backup lama baru dihapus setelahnya.
- Belum dicek di browser; tidak ada test baru (tidak diminta); test yang ada tetap lolos.
- **`retry_after` antrean database disesuaikan.** Sebelumnya `config/queue.php` memakai 90 detik, sedangkan worker di `docker-compose.yml` berjalan dengan `--timeout=960`. Laravel mensyaratkan `retry_after` lebih besar dari timeout worker; kalau tidak, job panjang seperti backup bisa dilepas dan dijalankan ulang saat masih berjalan. Nilai bawaan di `config/queue.php` sekarang 1020 detik, dan `DB_QUEUE_RETRY_AFTER=1020` ditambahkan ke `.env.example` (serta `.env` lokal).
- **File sisa dihapus (lokal):** 6 file `.sql` lama (Mei dan Oktober 2026, ±72 MB) di `storage/app/backups/database/` dihapus atas permintaan. Folder itu milik perintah backup Telegram (bug #16); folder halaman Backup (`storage/app/private/backups/database/`) memang kosong.

<a id="bug-16"></a>

### 16. Backup Telegram menumpuk di disk

- `BackupDatabaseToTelegram` tidak pernah menghapus file `.tar.gz` setelah dikirim. Satu file bertambah setiap hari di `storage/app/backups/database`.
- Kalau proses gagal, file `.sql` sementara juga tertinggal.

**Status:** ✅ Sudah diperbaiki (30 November 2026)

**Perbaikan yang dilakukan:**

- **File sementara selalu dihapus** (`app/Console/Commands/BackupDatabaseToTelegram.php`). Proses dump → kompres → kirim dipindah ke method `dumpAndSend()` dan dibungkus `try/finally`: file `.sql` dan `.tar.gz` dihapus apa pun hasilnya (berhasil, dump gagal, kompres gagal, atau kirim ke Telegram gagal), jadi tidak ada lagi file yang menumpuk setiap hari.
- **Tambahan fitur: menu "Backup Telegram"** (sidebar, di bawah "Backup Data"; khusus admin; `App\Http\Controllers\TelegramBackupController`). Terdiri dari dua halaman dengan tab: **Riwayat** (`/telegram-backups`, `TelegramBackups/Index.jsx`) dan **Pengaturan** (`/telegram-backups/settings`, `TelegramBackups/Settings.jsx`, berisi informasi bot dan form pengaturan).
  - **Informasi bot:** nama bot dan @username (Bot API `getMe`) serta nama channel/grup tujuan (`getChat`). Dimuat setelah halaman tampil (`Inertia::defer`), dengan pesan error bila bot atau chat tidak dapat diakses.
  - **Pengaturan token bot dan chat ID dari aplikasi.** Disimpan di tabel baru `settings` (migration `2026_11_30_000400_create_settings_table.php`, model `App\Models\Setting`, layanan `App\Services\TelegramSettings`). Token disimpan **terenkripsi** dengan `APP_KEY` dan tidak pernah dikirim ke browser; halaman hanya menampilkan 4 karakter terakhir dan sumbernya (aplikasi atau `.env`). Saat disimpan, token dan chat ID diuji ke Telegram dulu (format, `getMe`, `getChat`) sehingga token salah atau bot yang belum masuk channel langsung ditolak dengan pesan jelas. Bila belum diatur di aplikasi, `TELEGRAM_BOT_TOKEN`/`TELEGRAM_CHAT_ID` dari `.env` tetap dipakai. Perintah backup harian memakai pengaturan yang sama.
  - **Riwayat backup:** aplikasi mencatat sendiri setiap pengiriman karena bot Telegram tidak bisa membaca riwayat channel. Tabel baru `telegram_backups` (migration `2026_11_30_000300_create_telegram_backups_table.php`, model `App\Models\TelegramBackup`) menyimpan nama file, ukuran, status `sent`/`failed`, ID pesan dan ID file Telegram, serta pesan error; kegagalan mencatat tidak menggagalkan backup. Halaman menampilkan 60 catatan terakhir.
  - **Download ulang dari Telegram** lewat Bot API `getFile` (route `telegram-backups.download`; batas Bot API 20 MB, backup saat ini ±2,4 MB). Bila gagal muncul pesan error tanpa membocorkan token (`App\Services\TelegramBotApi`).
  - Backup yang terkirim sebelum fitur ini ada tidak tercatat dan tidak muncul di riwayat.
  - Dicek lewat tinker dengan Telegram tiruan (`Http::fake`): token salah format, token ditolak Telegram, dan chat yang tidak bisa diakses ditolak dengan pesan masing-masing; token dan chat yang benar tersimpan (token terenkripsi); menyimpan ulang tanpa token memakai token lama; info bot dan channel terbaca.
- Test yang ada (`tests/Unit/BackupDatabaseToTelegramTest.php`) disesuaikan: sekarang memeriksa bahwa file `.sql` dan `.tar.gz` sudah terhapus setelah terkirim. Pemeriksaan isi arsip dan perbandingan lampiran dihapus karena arsipnya sudah tidak ada saat diperiksa; nama arsip tetap dicek lewat output perintah.
- Dicek lewat tinker dengan Telegram palsu (`Telegraph::fake()`, tidak ada pesan terkirim) dan dump database lokal sungguhan: pengiriman berhasil tercatat `sent` (±2,4 MB), dump gagal tercatat `failed` dengan pesannya, dan pada kedua kasus folder `storage/app/backups/database/` kosong.
- Belum dicek: halaman Backup Telegram di browser dan unduhan dari Telegram sungguhan (butuh catatan dengan ID file asli dari pengiriman nyata).

---

## 🟢 Rendah

<a id="bug-17"></a>

### 17. Filter laporan custom tanpa tanggal salah label / error 500

- Laporan dengan filter custom (`time=6`) tanpa tanggal menampilkan label tanggal hari ini, padahal datanya tidak difilter. Tanggal yang tidak valid menyebabkan error 500 di `Carbon::parse` (`ReportController.php:104,133`).

**Status:** ✅ Sudah diperbaiki (30 November 2026)

**Perbaikan yang dilakukan:**

- `ReportController`: tanggal custom dibaca dengan aman (`customRange`/`parseDate`, format `Y-m-d`, tanggal meluap seperti 2026-02-31 ditolak). Rentang kosong/tidak valid tidak memfilter dan labelnya "Semua Waktu (rentang tanggal kosong atau tidak valid)"; tidak ada lagi error 500. Rentang terbalik ditukar. Dicek lewat tinker.

<a id="bug-18"></a>

### 18. `per_page` tidak dibatasi

- `per_page` tidak dibatasi (`ProductController.php:24`, `ReportController.php:18`). Request seperti `?per_page=1000000` bisa membuat server kehabisan memori.

**Status:** ✅ Sudah diperbaiki (30 November 2026)

**Perbaikan yang dilakukan:**

- Helper `perPage()` di `app/Http/Controllers/Controller.php` membatasi `per_page` ke 1–100 (nilai bukan angka → 10). Dipakai di Produk, Grup Produk, dan Laporan. Dicek: `per_page=1000000` → 100.

<a id="bug-19"></a>

### 19. API pencarian produk tanpa `limit`

- API pencarian produk (`API/ProductController.php:24`) tidak memakai `limit`.

**Status:** ✅ Sudah diperbaiki (30 November 2026)

**Perbaikan yang dilakukan:**

- API pencarian produk diurutkan berdasarkan nama dan dibatasi 25 hasil. Dicek: pencarian "a" (78 cocok) → 25 hasil.

<a id="bug-20"></a>

### 20. Password database terlihat di argumen `mysqldump`

- Password database dikirim sebagai argumen `mysqldump`, sehingga terlihat di `ps` di dalam container. Lebih aman memakai `MYSQL_PWD` atau `--defaults-extra-file`.

**Status:** ✅ Sudah diperbaiki (30 November 2026)

**Perbaikan yang dilakukan:**

- Logika `mysqldump` disatukan di `app/Support/MysqlDump.php` (dipakai job backup dan perintah backup Telegram). Password ditulis ke file opsi sementara (izin 0600) lewat `--defaults-extra-file` lalu dihapus, bukan `--password=...`. Dicek dengan dump database lokal: berhasil, tidak ada opsi `--password` di baris perintah, file kredensial terhapus.

<a id="bug-21"></a>

### 21. `limitText(null)` menyebabkan crash

- `limitText(null)` (`resources/js/utils.js:9`) menyebabkan crash. Nama produk boleh kosong (`nullable`), jadi ini berisiko di halaman yang memanggil `limitText` dengan nama produk.

**Status:** ✅ Sudah diperbaiki (30 November 2026)

**Perbaikan yang dilakukan:**

- `limitText()` di `resources/js/utils.js` mengembalikan string kosong untuk `null`/`undefined`. Dicek: `limitText(null, 20)` → `""`.

---

## Temuan tambahan (setelah scan awal)

<a id="bug-22"></a>

### 22. Status produk tidak bisa diubah dari form; memilih status merusak satuan

- Ditemukan saat verifikasi #8 (30 November 2026).
- Di `resources/js/Pages/Products/Edit.jsx:303` dan `resources/js/Pages/Products/Create.jsx:275`, dropdown **Status Jual** memakai `name="unit"`, padahal seharusnya `name="status"`.
- Akibatnya memilih status menulis nilai `active`/`inactive` ke field `unit`, bukan ke `status`:
  - Simpan gagal dengan pesan "Satuan produk tidak valid", dan dropdown Satuan berubah menjadi "Pilih Satuan".
  - Status produk tidak pernah berubah, jadi admin tidak bisa menonaktifkan (atau mengaktifkan kembali) produk lewat aplikasi. Di form tambah produk, status selalu tetap nilai awalnya.
- Ini juga membuat perbaikan #8 (produk nonaktif tidak bisa dijual) sulit dimanfaatkan dari aplikasi.

**Status:** ✅ Sudah diperbaiki (30 November 2026)

**Perbaikan yang dilakukan:**

- Dropdown **Status Jual** di `resources/js/Pages/Products/Edit.jsx` dan `resources/js/Pages/Products/Create.jsx` sekarang memakai `name="status"`, sehingga pilihan status tersimpan ke field `status` dan tidak lagi menimpa satuan.
- Semua halaman di `resources/js/Pages` dicek: tidak ada lagi form dengan atribut `name` yang dipakai ganda.
- Belum diverifikasi di browser (tidak diminta); `pnpm build` berhasil.

**Catatan:** 231 item penjualan tidak punya riwayat stok. Semuanya terjadi tanggal 27–28 April 2025, sebelum fitur riwayat stok aktif, jadi ini sisa data lama dan bukan bug yang masih berjalan.

---

## Prioritas perbaikan yang disarankan

1. **#2:** matikan registrasi publik atau set role eksplisit.
2. **#1:** ubah FK menjadi `restrictOnDelete`, atau tambahkan soft delete ke supplier, grup produk, dan user.
3. **#3 dan #4:** bungkus `CashierController@store` dengan `DB::transaction` dan `lockForUpdate`, lalu kembalikan error stok sebagai validation error.
4. **#5–#8:** perbaiki crash, perbedaan total, dan penjualan produk kedaluwarsa.

# PRD Cahaya Ayah Bunda — Mobile & Enhancement Web Admin

## 1. Ringkasan Produk

Cahaya Ayah Bunda menjalankan program sosial secara berkala, kurang setiap tiga bulan, dengan melibatkan admin, relawan, donatur, dan penerima manfaat.

Sistem akan menjadi:
- **Web admin:** pusat perencanaan, publikasi, monitoring, dan evaluasi program.
- **Mobile app relawan:** pusat informasi program, penugasan, toolkit, dan pelaporan aktivitas/donasi.
- **AI Copilot:** asisten admin untuk mempercepat penyusunan ide, proposal, materi promosi, dan toolkit program.

## 2. Tujuan

### Tujuan bisnis

- Mengurangi waktu penyusunan program dan dokumen pendukung.
- Menstandarkan proses pelaksanaan program.
- Meningkatkan koordinasi antara admin dan relawan.
- Meningkatkan akurasi serta transparansi laporan.
- Menyediakan fondasi untuk portal donatur di tahap berikutnya.

### Tujuan pengguna

Admin dapat:
- Membuat rancangan program secara terstruktur.
- Menghasilkan proposal dan materi komunikasi dengan bantuan AI.
- Mengelola relawan dan aktivitas program.
- Memverifikasi laporan yang masuk.
- Memantau pencapaian program.

Relawan dapat:
- Melihat program yang tersedia.
- Mendapatkan informasi dan toolkit yang diperlukan.
- Mengetahui penugasan atau targetnya.
- Mengirim laporan donasi dan aktivitas.
- Melihat status serta riwayat kontribusinya.

## 3. Pengguna dan Role

### Admin

- Membuat dan mengedit program.
- Mengatur periode, target, lokasi, dan kebutuhan program.
- Mengelola relawan.
- Membuat materi dengan AI.
- Menerbitkan program.
- Memverifikasi laporan.
- Melihat dashboard capaian.

### Koordinator program

- Mengelola relawan pada program tertentu.
- Membagikan pengumuman.
- Memeriksa laporan awal.
- Memberikan catatan atau revisi.

### Relawan

- Melihat program.
- Mendaftar atau menerima penugasan.
- Mengakses toolkit.
- Melaporkan donasi dan aktivitas.
- Melihat status verifikasi laporan.

### Donatur

Belum termasuk MVP mobile, tetapi struktur data dan permission sebaiknya disiapkan untuk tahap berikutnya.

## 4. Enhancement Web Admin

### 4.1 Manajemen program

Admin dapat membuat program dengan field:

- Nama program
- Ringkasan
- Latar belakang
- Masalah yang ingin diselesaikan
- Tujuan
- Penerima manfaat
- Lokasi
- Periode pelaksanaan
- Target dana
- Target penerima manfaat
- Kebutuhan relawan
- Anggaran
- Penanggung jawab
- Dokumentasi
- Status program

Status program:

```text
Draft
In Review
Approved
Published
Active
Completed
Archived
```

### 4.2 Program workspace

Setiap program memiliki halaman kerja terpusat berisi:

- Informasi dasar program
- Proposal
- Anggaran
- Timeline
- Daftar relawan
- Toolkit
- Laporan donasi
- Laporan aktivitas
- Pengumuman
- Statistik capaian
- Riwayat perubahan dan approval

### 4.3 AI Copilot admin

AI tersedia dalam bentuk chat di halaman admin, tetapi juga memiliki action terstruktur.

Contoh permintaan:

> Buatkan ide program bantuan pendidikan untuk 100 anak di wilayah Bandung dengan anggaran Rp50 juta.

AI dapat menghasilkan:

- Konsep program
- Nama dan tagline
- Latar belakang
- Tujuan
- Sasaran penerima manfaat
- Rencana aktivitas
- Timeline
- Estimasi kebutuhan anggaran
- Indikator keberhasilan
- Risiko dan mitigasi

Action AI yang direncanakan:

- Buat ide program
- Buat proposal
- Revisi proposal
- Buat anggaran awal
- Buat timeline
- Buat brosur
- Buat caption media sosial
- Buat paket penawaran sponsorship
- Buat FAQ
- Buat panduan relawan
- Buat template laporan
- Ringkas laporan program
- Buat laporan pertanggungjawaban awal

Prinsip penting:

- Output AI selalu dapat diedit.
- AI tidak boleh memublikasikan dokumen tanpa approval admin.
- Angka penting harus diberi sumber atau ditandai sebagai estimasi.
- Semua hasil AI disimpan dalam riwayat versi.
- AI perlu memahami data organisasi, brand guideline, dan program terkait.

### 4.4 Knowledge base organisasi

Agar AI tidak menjadi chatbot generik, admin dapat memasukkan atau mengelola:

- Profil organisasi
- Visi dan misi
- Brand guideline
- Template proposal
- Template brosur
- Program terdahulu
- Data wilayah kerja
- Bahasa komunikasi yang disetujui
- FAQ organisasi
- Kebijakan donasi dan pelaporan

### 4.5 Approval dan publikasi

Alur minimum:

```text
Admin membuat draft
→ AI membantu menyusun dokumen
→ Admin melakukan review
→ Program disetujui
→ Program dipublikasikan
→ Relawan dapat melihat program
```

Dokumen dan program harus memiliki informasi:

- Dibuat oleh
- Diubah oleh
- Disetujui oleh
- Waktu perubahan
- Status approval
- Catatan revisi

## 5. Mobile App Relawan

### 5.1 MVP fitur utama

#### Authentication

- Login
- Logout
- Reset password
- Profil relawan
- Informasi kontak
- Status akun

#### Home

- Program aktif
- Program mendatang
- Pengumuman terbaru
- Ringkasan kontribusi relawan
- Reminder laporan

#### Daftar program

Relawan dapat melihat:

- Nama program
- Ringkasan
- Periode
- Lokasi
- Target
- Status
- Kebutuhan relawan

#### Detail program

Berisi:

- Deskripsi lengkap
- Tujuan program
- Penerima manfaat
- Jadwal
- Lokasi
- Target donasi
- Target penerima manfaat
- Kontak koordinator
- Toolkit
- Update program
- Form pendaftaran atau penugasan

#### Toolkit

Relawan dapat mengakses dan mengunduh:

- Proposal singkat
- Brosur
- Poster
- Caption
- FAQ
- Panduan komunikasi
- Informasi rekening atau kanal donasi resmi
- Script penawaran program

#### Laporan donasi

Field awal:

- Nama atau identitas donatur, sesuai kebijakan privasi
- Nominal donasi
- Tanggal donasi
- Metode pembayaran
- Program terkait
- Catatan
- Bukti transfer atau dokumen pendukung
- Status laporan

Status laporan:

```text
Draft
Submitted
Under Review
Verified
Rejected
Needs Revision
```

#### Laporan aktivitas

- Jenis aktivitas
- Tanggal
- Lokasi
- Jumlah peserta atau penerima manfaat
- Deskripsi aktivitas
- Foto dokumentasi
- Catatan kendala
- Rekomendasi

#### Riwayat kontribusi

- Program yang diikuti
- Total donasi yang dilaporkan
- Aktivitas yang dikirim
- Status laporan
- Pencapaian atau apresiasi relawan

## 6. Alur Utama

### Alur admin membuat program

```text
Admin membuka Program
→ Membuat draft
→ Mengisi brief program
→ Meminta bantuan AI
→ Memeriksa dan mengedit hasil
→ Menambahkan anggaran dan timeline
→ Generate toolkit
→ Submit untuk approval
→ Publish
```

### Alur relawan mengikuti program

```text
Relawan login
→ Melihat program
→ Membuka detail
→ Mendaftar atau menerima penugasan
→ Mengakses toolkit
→ Menjalankan aktivitas
→ Mengirim laporan
→ Menunggu verifikasi
→ Mendapatkan status dan catatan admin
```

### Alur verifikasi donasi

```text
Relawan mengirim laporan
→ Admin menerima laporan
→ Admin memeriksa nominal dan bukti
→ Admin menyetujui atau meminta revisi
→ Sistem memperbarui rekap program
```

## 7. Scope MVP

### Termasuk MVP

#### Web admin

- Manajemen program
- Status dan periode program
- Program workspace dasar
- Manajemen relawan
- Toolkit program
- Laporan donasi
- Laporan aktivitas
- Verifikasi laporan
- AI untuk ide program dan proposal
- AI untuk toolkit dasar
- Approval dan publikasi

#### Mobile relawan

- Login
- Profil
- Daftar program
- Detail program
- Pendaftaran atau penugasan
- Toolkit
- Laporan donasi
- Laporan aktivitas
- Upload foto/bukti
- Status laporan
- Notifikasi dasar

### Belum termasuk MVP

- Pembayaran donasi langsung
- Donasi rutin
- Portal donatur penuh
- Live chat antarrelawan
- Gamifikasi kompleks
- AI yang melakukan publikasi otomatis
- Integrasi penuh dengan seluruh media sosial
- Offline mode penuh
- Dashboard analitik tingkat lanjut

Offline draft dapat dipertimbangkan jika relawan memang sering bekerja di area dengan koneksi internet terbatas.

## 8. Persyaratan Non-Fungsional

- Mobile app menggunakan API dan authentication dari Siyas.
- Hak akses harus berbasis role.
- Data laporan memiliki audit trail.
- File upload memiliki batas ukuran dan validasi tipe file.
- Data sensitif penerima manfaat harus dibatasi aksesnya.
- Dokumen AI tersimpan dengan versioning.
- Semua aktivitas tercatat.
- API tetap backward-compatible dengan fitur Siyas yang sudah ada.
- Sistem harus mendukung multi-program dan multi-periode.
- Program lama tetap dapat diakses sebagai arsip.

## 9. Integrasi yang Perlu Dicek di Project Siyas

Sebelum implementasi, kita perlu memetaka:

1. Struktur user dan role yang sudah ada.
2. Struktur authentication dan authorization.
3. Modul atau tabel yang sudah menangani donasi.
4. Modul file upload dan storage.
5. Sistem notifikasi.
6. Struktur campaign/program jika sudah tersedia.
7. API convention yang dipakai.
8. Web admin framework dan komponen UI.
9. Deployment environment.
10. Apakah API dev dan production sudah terpisah.
11. Apakah mobile membutuhkan endpoint baru atau cukup memakai endpoint eksisting.

## 10. Rekomendasi Arsitektur Awal

```text
Existing Siyas Backend/API
        ├── Enhanced Admin Program Module
        ├── AI Service / AI Orchestration
        └── Mobile App Relawan (repo terpisah)
```

AI sebaiknya dipisahkan sebagai service atau module tersendiri agar:

- Provider AI dapat diganti.
- Prompt dan template dapat dikelola.
- Penggunaan token dapat dimonitor.
- Data yang dikirim ke model dapat dikontrol.
- Riwayat percakapan dan hasil dokumen dapat disimpan.

## 11. Indikator Keberhasilan MVP

- Admin dapat membuat satu program dari awal sampai publish.
- AI dapat menghasilkan draft proposal yang dapat diedit.
- Admin dapat menghasilkan minimal toolkit dasar.
- Relawan dapat menemukan dan mengikuti program.
- Relawan dapat mengirim laporan donasi dan aktivitas.
- Admin dapat memverifikasi laporan.
- Rekap capaian program dapat dilihat admin.
- Satu siklus program tiga bulanan dapat dijalankan melalui sistem.

## 12. Upgrade Laravel Backend

Upgrade Laravel backend menjadi bagian dari roadmap, tetapi dilakukan sebagai fase teknis terpisah sebelum fitur mobile dan AI yang bergantung pada API baru.

### Kondisi saat ini

- Backend menggunakan Laravel `^11.7.0`.
- Backend menggunakan PHP `^8.2`.
- Authentication menggunakan Laravel Sanctum.
- API existing harus tetap backward-compatible selama masa transisi.

### Tujuan upgrade

- Mendapatkan security fixes dan dependency yang lebih baru.
- Menyiapkan fondasi yang lebih stabil untuk mobile API, offline sync, upload, notification, dan AI orchestration.
- Mengurangi risiko upgrade besar bersamaan dengan perubahan fitur bisnis.

### Prinsip upgrade

1. Audit dependency dan compatibility sebelum mengubah versi.
2. Upgrade dilakukan pada branch/phase terpisah dari fitur produk.
3. Backup database dan verifikasi rollback sebelum deployment.
4. Jalankan test suite, route check, migration check, dan production build setelah upgrade.
5. Uji authentication Sanctum, upload file, queue/scheduler, webhook pembayaran, dan endpoint campaign/donation.
6. Deploy ke environment development terlebih dahulu.
7. Tidak melakukan upgrade major langsung di production tanpa hasil regression test dan persetujuan release.

### Rencana fase

```text
Audit Laravel/PHP/dependency
→ Upgrade minor dan patch dependency yang aman
→ Upgrade major Laravel sesuai upgrade guide resmi
→ Perbaiki breaking changes
→ Regression test API dan web admin
→ Deploy development
→ UAT
→ Deploy production
```

Target versi final ditentukan setelah audit compatibility terhadap versi PHP server, extension, database, package pihak ketiga, dan deployment image. Jangan mengunci target major baru hanya berdasarkan versi terbaru; gunakan versi yang resmi didukung dan stabil untuk environment Siyas.

### Area verifikasi minimum

- `composer.json` dan `composer.lock`
- PHP runtime dan extension
- Laravel Sanctum
- Yajra DataTables
- Intervention Image
- Midtrans SDK dan webhook
- Flysystem S3
- Queue, scheduler, dan mail
- Storage serta public file URL
- Database migrations dan schema existing
- CORS, rate limiting, dan API authentication
- Production Dockerfile/Dokploy configuration

### Kriteria selesai

- `composer install` berhasil pada environment target.
- Migration dari database existing berhasil tanpa kehilangan data.
- Test suite lulus atau seluruh failure terdokumentasi dan disetujui.
- Endpoint auth, campaign, volunteer, donation, upload, dan webhook berhasil diuji.
- Web admin existing tetap dapat digunakan.
- Tidak ada perubahan breaking pada kontrak API yang dipakai web publik.
- Deployment development berhasil dan memiliki prosedur rollback.

## 13. Pertanyaan untuk Diskusi Berikutnya

Agar PRD berikutnya lebih presisi, beberapa hal yang perlu dikonfirmasi:

1. Di Siyas, apakah sudah ada modul `program/campaign`, atau kita perlu menambah modul baru?
2. Apakah relawan sudah memiliki akun di sistem saat ini?
3. Apakah laporan donasi hanya dicatat oleh relawan, atau pembayaran juga perlu dilakukan di aplikasi?
4. Apakah ada koordinator lapangan selain admin?
5. Apakah mobile app ditargetkan Android saja terlebih dahulu, atau Android dan iOS?
6. Apakah organisasi sudah memiliki template proposal, brosur, dan brand guideline?
7. Apakah AI boleh membuat gambar/brosur secara langsung, atau tahap pertama cukup menghasilkan konten dan brief desain?
8. Apakah laporan perlu mendukung penggunaan offline?

Menurutku, dokumen ini sudah cukup sebagai **PRD awal untuk diskusi**, tetapi belum menjadi spesifikasi final. Tahap berikutnya sebaiknya kita lakukan **audit singkat terhadap struktur project Siyas**, lalu menyesuaikan modul, endpoint, role, dan tabel yang sudah tersedia agar enhancement tidak menduplikasi fitur existing.
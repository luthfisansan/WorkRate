---
name: workrate-ui
description: Panduan UI/UX untuk WorkRate (Laravel Blade + Bootstrap 5 + Alpine.js + Chart.js). Pakai setiap kali membuat atau mengubah halaman, komponen, form, tabel, dashboard, atau grafik, supaya tampilan konsisten, padat informasi, dan tidak terlihat seperti template generik buatan AI.
---

# WorkRate UI

WorkRate adalah alat kerja untuk HRD, atasan, dan karyawan: dipakai berulang, setiap hari,
untuk membaca angka dan mengisi data. Antarmuka harus tenang, padat informasi, dan cepat
dipindai. Ini bukan landing page; jangan didesain seperti landing page.

## Sebelum membuat halaman

Tulis rencana singkat (3-5 baris) sebelum menulis kode, lalu cocokkan dengan hasilnya:

1. Siapa pemakainya dan satu tugas utama di halaman ini (mis. "HRD mengisi absensi 40 karyawan").
2. Aksi utama (satu saja) dan aksi sekunder.
3. Data apa yang harus terlihat tanpa klik, dan apa yang boleh disembunyikan.
4. Semua keadaan: kosong, memuat, error, tidak punya izin, data sangat banyak.

## Token desain (satu sumber kebenaran)

Definisikan sekali di `resources/scss/_variables.scss` dan override variabel Bootstrap 5.
Jangan menaruh warna, ukuran, atau radius langsung di Blade.

- Jangan memakai tampilan bawaan Bootstrap apa adanya: ganti `$primary`, `$body-bg`,
  `$border-color`, `$font-family-sans-serif`, `$border-radius`, dan ukuran font dasar.
- Warna: 1 warna aksen, abu-abu netral bertingkat (6-8 langkah) untuk teks, garis, dan latar,
  dan 4 warna semantik (sukses, peringatan, bahaya, info). Pilih aksen yang bukan biru
  Bootstrap (#0d6efd) dan bukan ungu-gradient; contoh titik awal: teal tua atau biru dongker.
  Kontras teks minimal WCAG AA (4,5:1).
- Huruf: satu keluarga sans-serif yang dimuat lewat paket npm (mis. `@fontsource/ibm-plex-sans`
  atau `@fontsource/source-sans-3`), bukan dari CDN. Ukuran dasar 14-15px. Angka di tabel dan
  KPI memakai `font-variant-numeric: tabular-nums`.
- Radius: dua nilai saja (kecil untuk input dan badge, sedang untuk kartu dan modal).
- Bayangan: hampir tidak ada. Pakai garis tipis (border) untuk memisahkan, bukan bayangan.
- Ikon: satu set saja (Bootstrap Icons), ukuran seragam. Tanpa emoji sebagai ikon.

## Struktur halaman

- Kerangka tetap: sidebar kiri (dikelompokkan per domain, hanya menu yang punya izin),
  topbar (pemilih perusahaan aktif, pencarian, profil), judul halaman + aksi utama di kanan.
- Pemilih perusahaan aktif selalu terlihat dan jelas perusahaan mana yang sedang dipakai.
- Rata kiri. Jangan memusatkan semua hal. Tabel dan form memakai lebar penuh area konten,
  teks bacaan dibatasi sekitar 70 karakter.
- Jangan membungkus setiap hal dalam kartu yang sama bentuknya. Pakai kartu hanya untuk
  mengelompokkan hal yang memang satu kesatuan; bagian lain cukup dipisahkan jarak dan garis.

## Tabel dan daftar

- Toolbar di atas tabel: pencarian, filter, dan aksi massal; filter aktif ditampilkan sebagai chip.
- Header tabel menempel (sticky), kolom angka rata kanan, kolom teks rata kiri, baris padat
  (tinggi sekitar 40px). Urutan kolom: identitas, status, angka, aksi.
- Aksi per baris: satu aksi utama terlihat, sisanya di menu titik tiga.
- Status ditampilkan sebagai badge dengan TEKS (jangan hanya warna): "Disetujui", "Menunggu",
  "Ditolak". Satu peta status ke warna yang sama di seluruh aplikasi.
- Pagination, jumlah total hasil, dan keadaan kosong yang menjelaskan langkah berikutnya
  ("Belum ada karyawan. Tambah karyawan pertama").

## Form

- Label di atas input, teks bantuan di bawah input, wajib diisi ditandai jelas.
- Validasi di sisi server dengan pesan bahasa Indonesia yang spesifik ("Total poin melebihi
  poin task (10)"), tampil di dekat field dan ringkasan di atas untuk form panjang.
- Form panjang dibagi bagian bernama; tombol simpan menempel di bawah. Data tidak hilang saat
  validasi gagal. Peringatan sebelum meninggalkan form yang belum disimpan.
- Aksi berbahaya (hapus, kunci penilaian, tolak) memakai dialog konfirmasi yang menyebut
  objeknya, bukan "Apakah Anda yakin?".

## Dashboard dan grafik

- Mulai dari angka yang menentukan keputusan, bukan dari dekorasi. Satu baris KPI (maksimal 4)
  dengan nilai, satuan, dan pembanding (mis. "vs triwulan lalu"). Jangan membuat angka palsu.
- Chart.js: grafik batang dimulai dari nol, garis untuk tren waktu, tanpa 3D, tanpa donat
  untuk lebih dari 5 bagian. Beri label langsung bila bisa, hindari legenda yang jauh.
  Satu palet warna konsisten (sama dengan token), judul grafik berupa kesimpulan singkat.
- Setiap grafik punya tabel atau angka pendamping yang bisa dibaca pembaca layar, dan
  keadaan kosong ("Belum ada penilaian pada periode ini").
- Papan task (kanban): kolom per status, kartu padat (kode, judul, assignee, tenggat, prioritas).

## Hal yang dilarang (ciri khas tampilan generik)

- Gradient sebagai dekorasi, kartu glassmorphism, bayangan lembut di semua kartu.
- Sapaan "Selamat datang kembali!" dengan emoji; ilustrasi atau hero besar di halaman kerja.
- Semua elemen berbentuk kartu bulat identik; ikon dalam lingkaran berwarna di atas setiap judul.
- Label huruf kapital berjarak lebar di atas setiap judul; semua tombol memakai gaya yang sama.
- Teks isian "Lorem ipsum", nama "John Doe", dan statistik buatan. Pakai data seeder yang
  masuk akal (nama dan jabatan Indonesia, angka yang konsisten).
- Pewarnaan lembut seragam untuk semua status sehingga tidak bisa dibedakan.

## Interaksi dan aksesibilitas

- Alpine.js hanya untuk interaksi lokal (dropdown, tab, filter di sisi klien, konfirmasi).
  Logika bisnis tetap di server.
- Semua kontrol bisa dipakai dengan keyboard; fokus terlihat jelas; urutan tab logis.
- Target klik minimal 32px; jangan mengandalkan hover.
- Animasi seperlunya (transisi 120-200ms untuk membuka menu atau panel). Hormati
  `prefers-reduced-motion`. Tidak ada animasi masuk di setiap elemen.
- Responsif: sidebar menjadi drawer di layar sempit; tabel lebar boleh digulir horizontal di
  dalam kontainernya, bukan menggulir seluruh halaman.

## Komponen Blade

Buat komponen bersama di `resources/views/components` dan pakai ulang, bukan menyalin markup:
`page-header`, `data-table`, `filter-bar`, `status-badge`, `empty-state`, `stat-card`,
`form-field`, `confirm-modal`, `chart-card`. Halaman baru dirakit dari komponen ini.

## Cek sebelum selesai

1. Jalankan aplikasi, buka halaman di browser, ambil screenshot pada lebar desktop dan ponsel.
2. Periksa: apakah aksi utama langsung terlihat, apakah tiap keadaan (kosong, error, tanpa izin)
   ditangani, apakah ada elemen dekoratif yang bisa dibuang, apakah nilai warna dan ukuran
   berasal dari token.
3. Perbaiki yang ditemukan, lalu catat keputusan desain penting di `docs/progress.md`.

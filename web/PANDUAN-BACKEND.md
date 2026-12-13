# Panduan Backend — Alur Pendaftaran Event DICO

Dokumen ini untuk yang mengerjakan backend. Frontend (HTML/CSS/JS) sudah jadi dan
berjalan dalam **mode simulasi** (data disimpan di browser). Tugas backend:
**mengganti isi fungsi di `js/api.js` dengan panggilan ke server.** Halaman lain
(`login.html`, `daftar-event.html`, `pembayaran.html`, `konfirmasi.html`, `js/flow.js`)
tidak perlu diubah.

## 1. Alur halaman

```
event-detail.html  --[Daftar Event]-->  daftar-event.html?id=<eventId>
   (belum login) -> login.html?next=daftar-event.html?id=<eventId>  (masuk / daftar akun)
daftar-event.html  --[kirim]-->  event berbayar : pembayaran.html?reg=<regId>
                                 event gratis   : konfirmasi.html?reg=<regId>
pembayaran.html    --[unggah bukti]-->  konfirmasi.html?reg=<regId>
konfirmasi.html    menampilkan status pendaftaran
```

## 2. Fungsi di `js/api.js` yang harus diganti (urutan = endpoint yang disarankan)

Semua fungsi `async`, mengembalikan objek seperti di bawah, dan melempar
`new DicoAPI.ApiError(pesan, kode)` bila gagal. `flow.js` menampilkan `err.message` ke pengguna.

| Fungsi | Endpoint | Input | Output |
|---|---|---|---|
| `daftarAkun` | `POST /api/auth/register` | `{ nama, email, wa, password }` | `{ user }` (sekaligus login) |
| `login` | `POST /api/auth/login` | `{ email, password }` | `{ user }` |
| `logout` | `POST /api/auth/logout` | – | `{ ok: true }` |
| `ambilUserSaatIni` | `GET /api/me` | – | `user` atau `null` |
| `cariPendaftaran` | `GET /api/registrations?eventId=` | `eventId` | `registration` milik user, atau `null` |
| `kirimPendaftaran` | `POST /api/registrations` | `{ eventId, nama, email, wa, instansi, jenis }` | `{ registration }` |
| `ambilPendaftaran` | `GET /api/registrations/:id` | `regId` | `{ registration }` |
| `ambilStatusPendaftaran` | `GET /api/registrations/:id/status` | `regId` | `{ status }` |
| `unggahBuktiBayar` | `POST /api/registrations/:id/payment-proof` | `regId`, `File` (multipart, field `file`) | `{ registration }` |

Kode error yang dipakai frontend: `UNAUTHENTICATED` (arahkan ke login), `EMAIL_EXISTS`,
`INVALID_CREDENTIALS`, `ALREADY_REGISTERED`, `NOT_FOUND`, `ALREADY_PAID`, `NO_PAYMENT_NEEDED`.

Kalau pakai cookie sesi, gunakan `fetch(url, { credentials: "include" })`.

## 3. Bentuk data

```js
user         = { id, nama, email, wa }
registration = {
  id,            // kode pendaftaran, mis. "REG-AB12CD"
  userId, eventId,
  nama, email, wa, instansi,
  jenis,         // "Mahasiswa" | "Pelajar (SMA/SMK)" | "Dosen / Guru" | "Umum / Profesional"
  amount,        // total bayar (angka, rupiah). 0 = gratis
  status,        // lihat bagian 4
  payment,       // null atau { fileName, size, type, uploadedAt }
  createdAt      // ISO string
}
```

## 4. Status pendaftaran

| Status | Arti | Diubah oleh |
|---|---|---|
| `terdaftar` | Event gratis, langsung terdaftar | otomatis saat kirim pendaftaran |
| `menunggu_pembayaran` | Event berbayar, belum unggah bukti | otomatis saat kirim pendaftaran |
| `menunggu_verifikasi` | Bukti sudah diunggah, menunggu panitia | otomatis saat unggah bukti |
| `terverifikasi` | Pembayaran valid | **panitia/admin** (butuh halaman/endpoint admin) |
| `ditolak` | Bukti ditolak, peserta boleh unggah ulang | **panitia/admin** |

Halaman admin untuk memverifikasi/menolak **belum ada** di frontend.

## 5. Aturan bisnis yang harus dicek di SERVER

- Satu akun hanya boleh mendaftar **satu kali per event** (`ALREADY_REGISTERED`).
- Tolak pendaftaran jika event sudah lewat atau batas pendaftaran (`regDeadline`) sudah lewat.
- Tolak jika kapasitas (`capacity`) penuh (jika event punya kapasitas).
- `amount` **jangan dipercaya dari klien**. Hitung dari harga event di server.
- Pengguna hanya boleh membaca/mengubah pendaftaran **miliknya sendiri**.
- Bukti bayar: batasi tipe (JPG/PNG/WEBP/PDF) dan ukuran (2 MB), simpan di storage server, bukan di browser.
- Password: simpan dengan **bcrypt/argon2**. Jangan pernah mengirim/menyimpan password mentah. Gunakan HTTPS.
- Beri batas percobaan login (rate limit) dan validasi ulang semua input.

## 6. Data event

Seluruh data event ada di **satu file: `js/events-data.js`** (array `EVENTS`). Kartu di Beranda,
halaman Event, hero, halaman detail, formulir, dan pembayaran semuanya dibuat otomatis dari file ini
(lewat `js/event-render.js`). Untuk backend, cukup ganti sumber `EVENTS` dengan hasil
`GET /api/events` (dan `GET /api/events/:id`). Field yang dipakai:
`id, type, title, date, time, mode, venue, price, category, speaker, poster, capacity, regDeadline, featured`.

Data expert/pembicara ada di **`js/experts-data.js`** (foto di `assets/images/experts/`). Untuk backend,
ganti sumber `EXPERTS` dengan `GET /api/experts`. Field: `id, name, role, skills[], moreSkills, photo`.

## 7. Info pembayaran

Rekening/QRIS panitia diatur di bagian atas `js/flow.js` (objek `PAYMENT_INFO`).
Selama masih `null`, halaman pembayaran menampilkan "Belum diisi panitia".

## 8. Mematikan catatan "mode demo"

Di `js/api.js` ubah `const DEMO_MODE = true` menjadi `false` setelah backend terpasang.

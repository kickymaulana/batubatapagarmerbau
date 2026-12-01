# API Warga

Dokumentasi ini untuk aplikasi Android dan desktop Compose Multiplatform. API hanya menyediakan fitur warga; pengelolaan admin tetap melalui web Laravel.

## Base URL

API memakai prefix `/api/v1`.

| Klien / lingkungan | Base URL |
|---|---|
| Browser atau desktop pada komputer server | `http://localhost/batubatapagarmerbau/public/api/v1` |
| Android Emulator standar | `http://10.0.2.2/batubatapagarmerbau/public/api/v1` |
| Perangkat Android fisik | `http://<IP-LAN-komputer>/batubatapagarmerbau/public/api/v1` |

Pada perangkat fisik, ganti `<IP-LAN-komputer>` dengan alamat IP komputer yang menjalankan Apache dan pastikan perangkat berada di jaringan yang sama. `localhost` pada Android menunjuk perangkat/emulator itu sendiri, bukan komputer server. HTTP lokal hanya untuk pengembangan; gunakan HTTPS saat deployment.

## Format umum

- Kecuali upload, request dan response memakai JSON UTF-8.
- Untuk endpoint terautentikasi, kirim header `Authorization: Bearer <token>`.
- Simpan token secara aman pada aplikasi; jangan masukkan token ke log.
- Token dibuat per perangkat. Logout mencabut token untuk perangkat yang sedang digunakan.
- Token saat ini tidak memiliki masa kedaluwarsa otomatis; logout mencabut token.
- Validasi gagal mengembalikan HTTP `422` dengan object `errors`.
- Endpoint privat tanpa token mengembalikan HTTP `401`.
- Warga hanya dapat melihat atau mengunduh dokumen milik permohonannya sendiri. Permohonan milik pengguna lain merespons HTTP `404`.

## Endpoint publik

### Daftar layanan dan syarat

`GET /layanan`

Contoh response `200`:

```json
[
  {
    "id": 1,
    "nama_layanan": "Pembuatan Kartu Keluarga (KK) Baru",
    "deskripsi": "Informasi layanan",
    "syarats": [
      {
        "id": 1,
        "layanan_id": 1,
        "nama_syarat": "Foto KTP"
      }
    ]
  }
]
```

### Registrasi

`POST /register` — dibatasi 5 request per menit.

Request:

```json
{
  "name": "Nama Warga",
  "email": "warga@example.com",
  "password": "password-aman",
  "password_confirmation": "password-aman",
  "device_name": "Android"
}
```

`device_name` wajib, maksimal 100 karakter. Password minimal 8 karakter.

Response `201`:

```json
{
  "user": {
    "id": 12,
    "name": "Nama Warga",
    "email": "warga@example.com",
    "created_at": "2026-12-01T00:00:00.000000Z",
    "updated_at": "2026-12-01T00:00:00.000000Z"
  },
  "token": "12|TOKEN_RAHASIA"
}
```

Token hanya diberikan saat dibuat; aplikasi harus menyimpannya dengan aman.

### Login

`POST /login` — dibatasi 10 request per menit.

Request:

```json
{
  "email": "warga@example.com",
  "password": "password-aman",
  "device_name": "Android"
}
```

Response `200`: bentuk sama seperti registrasi, yaitu `{ "user": {...}, "token": "..." }`.
Kredensial salah menghasilkan HTTP `422`.

## Endpoint terautentikasi

Tambahkan header berikut ke semua request di bagian ini:

```http
Authorization: Bearer <token>
Accept: application/json
```

### Profil pengguna aktif

`GET /user`

Response `200`: object pengguna aktif, dengan `id`, `name`, `email`, dan timestamp.

### Logout perangkat aktif

`POST /logout`

Response `200`:

```json
{
  "message": "Berhasil logout."
}
```

Token yang dicabut tidak dapat dipakai lagi. Aplikasi harus menghapus token lokal setelah logout berhasil.

### Riwayat permohonan

`GET /permohonan`

Mengembalikan permohonan milik pengguna aktif saja, terbaru dahulu, 15 item per halaman. Mendukung query pagination Laravel, misalnya `GET /permohonan?page=2`.

Response mengikuti bentuk pagination Laravel (`data`, `current_page`, `last_page`, `per_page`, dan metadata lain). Setiap item memuat `layanan`, `details`, dan data `syarat` terkait.

### Ajukan permohonan

`POST /permohonan` dengan `multipart/form-data`.

Field:

| Nama | Jenis | Ketentuan |
|---|---|---|
| `layanan_id` | integer | ID layanan yang tersedia |
| `syarat_files[<syarat_id>]` | file gambar | Satu gambar untuk setiap syarat layanan; maksimal 2 MB per file |

`<syarat_id>` harus ID syarat milik `layanan_id`. Semua syarat layanan wajib dikirim tepat satu kali. Format gambar diterima sesuai validasi Laravel `image`.

Contoh memakai `curl`:

```bash
curl -X POST "http://localhost/batubatapagarmerbau/public/api/v1/permohonan" \
  -H "Authorization: Bearer <token>" \
  -H "Accept: application/json" \
  -F "layanan_id=1" \
  -F "syarat_files[1]=@buku-nikah.jpg" \
  -F "syarat_files[2]=@ktp.jpg" \
  -F "syarat_files[3]=@kk.jpg"
```

Jangan set `Content-Type: multipart/form-data` secara manual pada klien HTTP; biarkan klien membuat boundary multipart.

Response `201`: object permohonan baru, status awal `pending`, beserta layanan dan detail syarat. `user_id` ditetapkan dari token, bukan dari request.

### Detail permohonan

`GET /permohonan/{permohonan}`

Response `200`: object permohonan milik pengguna aktif dengan layanan, detail upload, dan syarat terkait. Detail tidak memuat URL publik; gunakan endpoint dokumen untuk mengunduh file.

### Unduh foto syarat

`GET /permohonan/{permohonan}/dokumen/{detail}`

Response `200`: isi file gambar sebagai binary download. `{detail}` adalah ID baris detail permohonan, bukan ID syarat. Hanya pemilik permohonan dapat mengaksesnya.

### Unduh PDF hasil

`GET /permohonan/{permohonan}/hasil`

Tersedia jika status permohonan `selesai` dan file hasil ada. Response `200`: PDF binary download. Hanya pemilik permohonan dapat mengaksesnya.

## Status permohonan

Nilai status yang digunakan web:

- `pending` — menunggu diproses.
- `diproses_siak` — sedang diproses di SIAK.
- `selesai` — hasil tersedia; unduh melalui endpoint hasil.
- `ditolak` — permohonan ditolak.

API warga hanya membaca status. Perubahan status dan unggah PDF hasil tetap dilakukan melalui web admin.

## Contoh header Android / Ktor

```kotlin
val response = client.get("$baseUrl/permohonan") {
    header(HttpHeaders.Authorization, "Bearer $token")
    header(HttpHeaders.Accept, "application/json")
}
```

Untuk upload gunakan `multipart/form-data` dengan field `layanan_id` dan file field bernama `syarat_files[ID_SYARAT]`. Sesuaikan API pemanggilan multipart dengan versi Ktor yang dipakai aplikasi.

## Persiapan server

Setelah deploy perubahan, jalankan migrasi database dari direktori proyek:

```bash
php artisan migrate
```

Migrasi membuat tabel `personal_access_tokens` yang diperlukan Sanctum. Jangan menjalankan `migrate:fresh` pada database berisi data karena perintah itu menghapus tabel/data.

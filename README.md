# ComPOS Application-Tier PHP (`realtime-application-tier-php`)

**Application-Tier REST API** berbasis PHP Native dengan pola **3-Tier & Layered Architecture (Service Layer + DAO Pattern)** untuk sistem desktop POS **ComPOS (Composed Point of Sale) — Studi Kasus: Kopi Kenangan**, dirancang terintegrasi penuh dengan client Java Swing (`realtime-client-tier`).

---

## Arsitektur 3-Tier & Layered Pattern

- **HTTP / Endpoint Layer:** `public/index.php`, `app/core/App.php`, `app/core/Controller.php`, `app/controllers/`
- **Business Logic Layer (Service Layer):** `app/services/`, `app/core/RealtimeNotifier.php`
- **Data Access Layer (DAO Pattern):** `app/config/Config.php`, `app/config/Database.php`, `app/core/Model.php`, `app/models/`
- **Data Source Layer (MySQL PDO):** Database `compos_db` menggunakan *prepared statements*, `PDO::ERRMODE_EXCEPTION`, `PDO::ATTR_EMULATE_PREPARES => false`.

---

## Struktur Proyek

```text
realtime-application-tier-php/
├── database/
│   ├── compos_db.sql
│   └── generate_500k_transaksi.php
├── public/
│   ├── .htaccess
│   ├── index.php
│   └── router.php
├── app/
│   ├── config/
│   │   ├── Config.php
│   │   └── Database.php
│   ├── core/
│   │   ├── App.php
│   │   ├── Controller.php
│   │   ├── Model.php
│   │   └── RealtimeNotifier.php
│   ├── models/
│   │   ├── auth/UserDao.php
│   │   ├── kasir/{KategoriDao,MetodePembayaranDao,MenuDao,TransaksiDao,DetailTransaksiDao}.php
│   │   ├── barista/.gitkeep
│   │   └── manager/.gitkeep
│   ├── services/
│   │   ├── auth/AuthService.php
│   │   ├── kasir/{MenuService,TransaksiService}.php
│   │   ├── barista/.gitkeep
│   │   └── manager/.gitkeep
│   └── controllers/
│       ├── auth/AuthController.php
│       ├── kasir/{MenuController,KategoriController,MetodePembayaranController,TransaksiController}.php
│       ├── barista/.gitkeep
│       └── manager/.gitkeep
├── test-connection.php
└── test-kasir-api.php
```

---

## Persiapan & Menjalankan Server

1. **Import Skema & Data Master (`compos_db`)**
   ```bash
   mysql -u root < database/compos_db.sql
   ```
   Data awal mencakup: 3 role (`kasir`, `barista`, `manager`), 3 user, 4 kategori (`Coffee`, `Non-Coffee`, `Freezy`, `Food`), 2 metode pembayaran (`Tunai`, `QRIS`), 12 menu Kopi Kenangan, dan 3 transaksi awal.

2. **Generate 500.000 Transaksi (Opsional untuk Uji Beban & Pagination)**
   ```bash
   php database/generate_500k_transaksi.php --count=500000
   ```

3. **Cek Koneksi Database**
   ```bash
   php test-connection.php
   ```

4. **Jalankan API Server**
   - **Via PHP Built-in Server:**
     ```bash
     php -S localhost:8000 -t public public/router.php
     ```
   - **Via Laragon / Apache:** Akses `http://localhost/realtime-application-tier-php/public/api/...`

5. **Jalankan Pengujian API Otomatis**
   ```bash
   php test-kasir-api.php
   ```

---

## Akun Default (Login)

| Username | Password | Role |
|---|---|---|
| `kasir` | `kasir123` | `kasir` |
| `barista` | `barista123` | `barista` |
| `manager` | `manager123` | `manager` |

---

## Daftar Endpoint REST API

### 1. Autentikasi
- `POST /api/auth/login`
  ```json
  {
    "username": "kasir",
    "password": "kasir123"
  }
  ```

### 2. Master & Katalog Kasir
- `GET /api/menu` (filter opsional: `?kategori=Coffee&q=Mantan`)
- `GET /api/menu/{id}`
- `GET /api/kategori`
- `GET /api/metode-pembayaran`

### 3. Transaksi & Riwayat Kasir (Server-Side Pagination)
- `GET /api/transaksi?page=1&limit=15&no_nota=&metode=&dari=&sampai=`
  Mengembalikan `ApiResponse<TransaksiPageResponse>` (`data.items`, `data.totalItems`, `data.currentPage`, `data.totalPages`, `data.pageSize`) serta objek `pagination` di root JSON.
- `GET /api/transaksi/{id}` (mendukung ID numerik maupun `kode_transaksi`)
- `POST /api/transaksi` (transaksi atomik PDO dengan lock stok `SELECT ... FOR UPDATE`)
  ```json
  {
    "userId": 1,
    "metodePembayaran": "Tunai",
    "namaPelanggan": "Dina Aulia",
    "jumlahBayar": 100000,
    "catatan": "Less sugar",
    "detailItems": [
      { "menuId": 1, "qty": 2, "catatanItem": "Less ice" },
      { "menuId": 10, "qty": 1 }
    ]
  }
  ```
- `PUT /api/transaksi/{id}`
- `DELETE /api/transaksi/{id}`

---

## Kolaborasi Tim & Kesiapan WebSocket

- **Kolaborasi Tim (`barista` & `manager`):** Autoloader di `public/index.php` memindai seluruh subfolder di `app/` secara otomatis. Rekan tim cukup menambahkan DAO, Service, dan Controller ke folder `barista/` atau `manager/` masing-masing tanpa mengubah file inti sehingga bebas konflik merge.
- **Kesiapan WebSocket:** `app/core/RealtimeNotifier.php` siap mengirim notifikasi HTTP POST ke `http://localhost:3000/notify` saat transaksi baru tersimpan. Fitur ini dikontrol oleh `Config::$WS_NOTIFY_ENABLED = false` dan langsung melakukan `return` selama masih nonaktif.

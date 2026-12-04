# Monorepo Scalable — Platform Puisi & Text-to-Speech (TTS)

Aplikasi web berbagi puisi berbasis **microservices** yang dilengkapi fitur pembuatan kartu puisi, pencarian, interaksi (like & komentar), serta konversi teks ke suara (**Text-to-Speech / TTS**).

---

## Tech Stack & Daftar Service

- **Backend & Frontend:** Laravel (PHP 8.4), Vite
- **Database:** MySQL 8.0 (Amazon RDS)
- **Message Broker:** RabbitMQ (`poem.events`)
- **Reverse Proxy & Load Balancer:** Nginx, HAProxy
- **Containerization:** Docker & Docker Compose
- **Cloud & CDN:** AWS (EC2, RDS, S3, CloudFront, IAM)

| Service | Peran | Port |
|---------|-------|------|
| `frontend` | Aplikasi web utama (SSR Blade + Vite) yang berkomunikasi ke backend secara server-side | `8000` (via Nginx `80`) |
| `auth-service` | Autentikasi, registrasi, dan validasi token pengguna | `8001` |
| `puisi-service` | Manajemen data puisi, outbox relay, & cache worker | `8002` |
| `tts-template-service` | Generate audio TTS (ElevenLabs / local fallback + S3 upload) & generate gambar kartu puisi | `8003` |
| `search-service` (x2) | Pencarian & sinkronisasi indeks puisi/interaksi via RabbitMQ | `8004` (via HAProxy) |
| `interaction-service` (x2) | Fitur like & komentar puisi | `8005` (via HAProxy) |
| `rabbitmq-broker` | Message broker asinkron antar-service | `5672` / `15672` |

---

## Arsitektur Deploy AWS & Alasannya

Project ini di-deploy di AWS menggunakan **CloudFront + 3 EC2 (`t3.small`) + RDS MySQL + S3**.

```mermaid
flowchart LR
    User["User (HTTPS)"] --> CF["Amazon CloudFront"]
    CF -->|"/audio/* & /backgrounds/*"| S3["Amazon S3 (OAC)"]
    CF -->|"/api/card* & /*"| EC2_1["EC2-1: nginx-main (80)"]

    subgraph VPC["AWS VPC (Private IP)"]
        EC2_1 --> Frontend["frontend & auth-service"]
        EC2_1 -->|"/api/card"| EC2_2
        Frontend -->|"Server-side HTTP"| EC2_2["EC2-2: puisi & tts-template + workers"]
        Frontend -->|"Server-side HTTP"| EC2_3["EC2-3: rabbitmq, search x2, interaction x2, LB"]
        EC2_2 -->|"AMQP 5672"| EC2_3
        EC2_2 -->|"IAM Role"| S3
        EC2_1 & EC2_2 & EC2_3 --> RDS["Amazon RDS MySQL (5 DB)"]
    end
```

### Mengapa Memilih Arsitektur Ini?

1. **Memecah Compute Menjadi 3 EC2 `t3.small` (alih-alih 1 instance besar):**
   - Environment AWS Academy (`voclabs`) membatasi tipe instance maksimal `t3.small` (2 vCPU, 2 GB RAM). Menjalankan ~17 container dalam 1 instance `t3.small` akan menyebabkan kehabisan memori (OOM).
   - Dengan membagi beban menjadi **EC2-1** (Gateway & Auth), **EC2-2** (Core Puisi & TTS), dan **EC2-3** (RabbitMQ, Search, Interaction, & Load Balancer), penggunaan RAM per node menjadi ringan dan arsitektur *load balancing* (`nginx-gateway` + `gateway-lb`) tetap dapat berjalan utuh.
   - Setiap EC2 tetap ditambah **Swap 4 GB** sebagai pengaman saat proses build Docker.

2. **Amazon RDS MySQL (Single-AZ) untuk Semua Database:**
   - Memisahkan 5 database (`auth_db`, `puisi_db`, `tts_db`, `search_db`, `interaction_db`) keluar dari EC2 ke 1 instance RDS MySQL agar CPU/RAM EC2 fokus menjalankan container aplikasi.
   - Memilih **Single-AZ** (template Sandbox) karena lebih hemat biaya untuk tahap awal dan sesuai dengan arsitektur non-produksi/tugas, namun tetap mudah di-upgrade ke Multi-AZ jika dibutuhkan.

3. **1 Bucket Amazon S3 dengan Pemisahan Prefix (`/audio` & `/backgrounds`):**
   - Menyimpan hasil generate audio TTS dan gambar background statis template card dalam 1 bucket S3 yang sama (dibedakan folder/prefix) sehingga pengelolaan policy dan konfigurasi lebih sederhana dan hemat.
   - Bucket ditutup dari akses publik langsung (*Block all public access = ON*) dan hanya dapat diakses melalui **CloudFront Origin Access Control (OAC)**.
   - **EC2-2** menggunakan **IAM Role (`AmazonS3FullAccess`)** sehingga `tts-template-service` dapat mengunggah audio ke S3 tanpa perlu menyimpan *Access Key* statis di `.env`.

4. **Amazon CloudFront sebagai Pintu Masuk Tunggal & Caching:**
   - Memberikan **HTTPS otomatis** menggunakan domain bawaan `*.cloudfront.net` tanpa perlu membeli domain (Route 53) atau membuat sertifikat ACM secara manual.
   - Memisahkan strategi caching per path:
     - `Default (*)`: **`CachingDisabled`** + **`AllViewer`** agar halaman dinamis, session login, dan CSRF token Laravel tetap berjalan normal.
     - `/audio/*` & `/backgrounds/*`: **`CachingOptimized`** mengarah ke S3 untuk mempercepat loading media statis sekaligus menghemat request `GET` ke S3.
     - `/api/card*`: **Custom Cache Policy (`CacheWithQueryString`)** dengan caching query string (`judul`, `penulis`, `bait`, `bg`) dan `Minimum TTL` agar gambar preview kartu puisi yang sama tidak perlu digenerate ulang oleh EC2-2.

---

## Struktur File Deployment

- [compose.ec2-1.yaml](file:///D:/Tugas/Sarjana/Semester%205/RPL%20Scalable/monorepo-scalable/compose.ec2-1.yaml) — Container untuk EC2-1 (`nginx-main`, `frontend`, `auth-service`)
- [compose.ec2-2.yaml](file:///D:/Tugas/Sarjana/Semester%205/RPL%20Scalable/monorepo-scalable/compose.ec2-2.yaml) — Container untuk EC2-2 (`puisi-service`, `tts-template-service`, & workers)
- [compose.ec2-3.yaml](file:///D:/Tugas/Sarjana/Semester%205/RPL%20Scalable/monorepo-scalable/compose.ec2-3.yaml) — Container untuk EC2-3 (`rabbitmq-broker`, `search-service`, `interaction-service`, & load balancer)
- [nginx-main.conf](file:///D:/Tugas/Sarjana/Semester%205/RPL%20Scalable/monorepo-scalable/nginx-main.conf) — Konfigurasi reverse proxy utama di EC2-1
- `*/.env.aws` — Template environment production untuk masing-masing service (tinggal salin ke `.env` dan isi endpoint RDS, Private IP EC2, nama bucket S3, dan domain CloudFront)
- [AWS-DEPLOY.md](file:///D:/Tugas/Sarjana/Semester%205/RPL%20Scalable/monorepo-scalable/AWS-DEPLOY.md) — Panduan langkah demi langkah setup AWS dari awal

---

## Ringkasan Menjalankan di AWS

1. **Setup Infrastruktur:** Siapkan RDS MySQL (buat 5 database), S3 Bucket, IAM Role untuk EC2-2, serta 3 EC2 `t3.small` dengan Swap 4 GB.
2. **Konfigurasi `.env`:** Salin `.env.aws` menjadi `.env` di tiap service dan isi placeholder sesuai environment AWS Anda.
3. **Jalankan Container (urut: EC2-3 $\rightarrow$ EC2-1 $\rightarrow$ EC2-2):**
   - Di **EC2-1**, build aset Vite `frontend` terlebih dahulu (`npm install && npm run build` via container `node:20-alpine`).
   - Di **EC2-2**, pastikan `composer.lock` `tts-template-service` ter-update untuk `league/flysystem-aws-s3-v3`.
   - Build image satu per satu di dalam `tmux`, nyalakan container, generate `APP_KEY` (`php artisan key:generate`), dan jalankan `php artisan migrate --force` di setiap service.
4. **Setup CloudFront:** Hubungkan Origin EC2-1 dan Origin S3 (OAC) beserta behavior caching-nya, lalu akses aplikasi melalui domain CloudFront.

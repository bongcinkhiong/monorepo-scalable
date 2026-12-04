# Panduan Deploy AWS — Production Branch

Arsitektur: **3 EC2 `t3.small`** + **1 RDS MySQL** + **1 S3** + **CloudFront**

---

## Peta Layanan per EC2

| EC2 | Nama | Layanan |
|-----|------|---------|
| EC2-1 | `ec2-gateway-auth` | `nginx-main` (port 80), `frontend`, `auth-service` (port 8001) |
| EC2-2 | `ec2-core-tts` | `redis`, `puisi-service` (port 8002), `tts-template-service` (port 8003), semua worker-nya |
| EC2-3 | `ec2-broker-search` | `rabbitmq-broker`, `search-service` (port 8004), `interaction-service` (port 8005), nginx-gateway, haproxy |

---

## Langkah 0 — Persiapan AWS Console (Sebelum SSH)

### A. IAM Role untuk EC2-2 (Akses S3)
1. IAM → Roles → Create role → Trusted entity: **EC2**
2. Tambahkan policy: **AmazonS3FullAccess**
3. Nama role: `EC2-S3-TTS-Role`

### B. Security Group
1. **`sg-ec2`** — untuk ketiga EC2:
   - Inbound `SSH (22)` → `0.0.0.0/0`
   - Inbound `HTTP (80)` → `0.0.0.0/0`
   - Inbound `All Traffic` → Source: **`sg-ec2`** (agar antar-EC2 bebas berkomunikasi)
2. **`sg-rds`** — untuk RDS:
   - Inbound `MySQL/Aurora (3306)` → Source: **`sg-ec2`**

### C. RDS MySQL
- Engine: MySQL 8.0
- Template: **Sandbox**
- Instance: `db.t3.micro`
- Public access: **No**
- Security group: `sg-rds`
- Catat **Endpoint** RDS setelah selesai dibuat

### D. S3 Bucket
- Buat bucket (contoh: `monorepo-tts-audio-prod`)
- Block all public access: **ON** (akses lewat CloudFront OAC)

### E. EC2 — Launch 3 Instance
- AMI: Ubuntu 24.04 LTS
- Instance type: `t3.small`
- Storage: 20 GB gp3
- Security group: `sg-ec2`
- **EC2-2 saja**: IAM instance profile → pilih `EC2-S3-TTS-Role`
- Catat **Private IP** masing-masing EC2

---

## Langkah 1 — Setup Dasar (Jalankan di KETIGA EC2)

```bash
# Tambah swap 4 GB agar Docker tidak OOM
sudo fallocate -l 4G /swapfile
sudo chmod 600 /swapfile
sudo mkswap /swapfile
sudo swapon /swapfile
echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab

# Install Docker, Docker Compose, Git, MySQL client
sudo apt update
sudo apt install -y docker.io docker-compose-v2 git mysql-client
sudo usermod -aG docker $USER
newgrp docker

# Clone repository (branch production-aws)
git clone -b production-aws <URL_REPO_ANDA> monorepo-scalable
cd monorepo-scalable
```

---

## Langkah 2 — Buat 5 Database di RDS (Dari EC2-1 Saja)

```bash
mysql -h <RDS_ENDPOINT> -u <RDS_USERNAME> -p
```

Di dalam prompt MySQL:
```sql
CREATE DATABASE auth_db;
CREATE DATABASE puisi_db;
CREATE DATABASE tts_db;
CREATE DATABASE search_db;
CREATE DATABASE interaction_db;
EXIT;
```

---

## Langkah 3 — Konfigurasi `.env` per EC2

Semua template `.env` siap pakai tersedia di folder masing-masing service dengan nama **`.env.aws`**.
Salin dan isi nilai yang bertanda `HURUF_KAPITAL`:

> 💡 **Catatan `CLOUDFRONT_DOMAIN`:** Jika CloudFront belum dibuat saat tahap ini, isi sementara `APP_URL=http://localhost` di `frontend/.env`, lalu setelah CloudFront selesai dibuat di Langkah 6, update `CLOUDFRONT_DOMAIN` di `frontend/.env`, `puisi-service/.env`, dan `tts-template-service/.env` kemudian jalankan `docker compose -f <file> up -d --force-recreate`.

| Placeholder | Nilai |
|-------------|-------|
| `RDS_ENDPOINT` | Endpoint RDS dari AWS Console |
| `RDS_USERNAME` | Username RDS (default: `admin`) |
| `RDS_PASSWORD` | Password RDS yang Anda buat |
| `EC2_1_PRIVATE_IP` | Private IP EC2-1 |
| `EC2_2_PRIVATE_IP` | Private IP EC2-2 |
| `EC2_3_PRIVATE_IP` | Private IP EC2-3 |
| `CLOUDFRONT_DOMAIN` | Domain CloudFront (contoh: `d2il4uftelp0i2`) |
| `YOUR_S3_BUCKET_NAME` | Nama bucket S3 Anda |

**Contoh untuk setiap EC2:**

### EC2-3 (Jalankan Pertama)
```bash
cp search-service/.env.aws search-service/.env
cp interaction-service/.env.aws interaction-service/.env
# Edit kedua file, isi semua placeholder
nano search-service/.env
nano interaction-service/.env
# Generate APP_KEY untuk setiap service setelah container pertama kali jalan
```

### EC2-1 (Jalankan Kedua)
```bash
cp auth-service/.env.aws auth-service/.env
cp frontend/.env.aws frontend/.env
# Edit kedua file, isi semua placeholder
nano auth-service/.env
nano frontend/.env

# Update nginx-main.conf: ganti EC2_2_PRIVATE_IP dengan Private IP EC2-2
sed -i 's/EC2_2_PRIVATE_IP/<PRIVATE_IP_EC2_2>/g' nginx-main.conf
```

### EC2-2 (Jalankan Ketiga)
```bash
cp puisi-service/.env.aws puisi-service/.env
cp tts-template-service/.env.aws tts-template-service/.env
# Edit kedua file, isi semua placeholder
nano puisi-service/.env
nano tts-template-service/.env
```

---

## Langkah 4 — Build Aset Frontend (Di EC2-1)

```bash
cd ~/monorepo-scalable
docker run --rm -v $(pwd)/frontend:/app -w /app node:20-alpine sh -c "npm install && npm run build"
```

---

## Langkah 5 — Jalankan Docker Compose (Pakai tmux!)

> ⚠️ Selalu gunakan `tmux` agar build tidak terhenti jika SSH terputus.
> Jika SSH terputus, SSH kembali lalu ketik `tmux attach`.

### EC2-3 (Jalankan Pertama)
```bash
cd ~/monorepo-scalable
tmux

# Pastikan APP_KEY di .env host sudah terisi sebelum container dijalankan
# (agar semua replica & worker ikut membaca APP_KEY lewat env_file)
sed -i "s|^APP_KEY=$|APP_KEY=base64:$(openssl rand -base64 32)|" search-service/.env
sed -i "s|^APP_KEY=$|APP_KEY=base64:$(openssl rand -base64 32)|" interaction-service/.env

docker compose -f compose.ec2-3.yaml build search-service
docker compose -f compose.ec2-3.yaml build interaction-service
docker compose -f compose.ec2-3.yaml up -d

# Jalankan migrasi
docker compose -f compose.ec2-3.yaml exec search-service php artisan migrate --force
docker compose -f compose.ec2-3.yaml exec interaction-service php artisan migrate --force
```

### EC2-1 (Jalankan Kedua)
```bash
cd ~/monorepo-scalable
tmux

# Isi APP_KEY di .env host sebelum container dijalankan
sed -i "s|^APP_KEY=$|APP_KEY=base64:$(openssl rand -base64 32)|" auth-service/.env
sed -i "s|^APP_KEY=$|APP_KEY=base64:$(openssl rand -base64 32)|" frontend/.env

docker compose -f compose.ec2-1.yaml build auth-service
docker compose -f compose.ec2-1.yaml build frontend
docker compose -f compose.ec2-1.yaml up -d

# Jalankan migrasi
docker compose -f compose.ec2-1.yaml exec auth-service php artisan migrate --force
```

### EC2-2 (Jalankan Ketiga)
```bash
cd ~/monorepo-scalable
tmux

# Isi APP_KEY di .env host sebelum container dijalankan
sed -i "s|^APP_KEY=$|APP_KEY=base64:$(openssl rand -base64 32)|" puisi-service/.env
sed -i "s|^APP_KEY=$|APP_KEY=base64:$(openssl rand -base64 32)|" tts-template-service/.env

# Update composer.lock untuk driver S3 (jika belum ter-update)
docker run --rm -v $(pwd)/tts-template-service:/app -w /app composer:2 update league/flysystem-aws-s3-v3 --ignore-platform-reqs

docker compose -f compose.ec2-2.yaml build puisi-service
docker compose -f compose.ec2-2.yaml build tts-template-service
docker compose -f compose.ec2-2.yaml up -d

# Jalankan migrasi (tts-template-service sudah auto-migrate via command di compose.ec2-2.yaml)
docker compose -f compose.ec2-2.yaml exec puisi-service php artisan migrate --force
```

---

## Langkah 6 — Setup CloudFront

1. **Buat CloudFront Distribution**:
   - **Origin 1 (EC2-1)**: Public DNS EC2-1, Protocol HTTP only (port 80)
   - **Default Behavior (`*`)**: Allowed methods `GET HEAD OPTIONS PUT POST PATCH DELETE`, Cache policy `CachingDisabled`, Origin request policy `AllViewer`
2. **Tambah Origin 2 (S3)**:
   - Pilih bucket S3, gunakan **OAC** (Origin Access Control)
   - Salin policy OAC ke Bucket Policy S3
3. **Tambah Behavior `/audio/*` dan `/backgrounds/*` (S3):**
   - Origin: S3, Viewer protocol policy: `Redirect HTTP to HTTPS`, Allowed methods: `GET HEAD`, Cache policy: `CachingOptimized`
4. **Tambah Behavior `/api/card*` (Cache Kartu Puisi):**
   - Buat Custom Cache Policy baru (`Policies → Cache → Create cache policy`): nama `CacheWithQueryString`, **Minimum TTL**: `86400`, **Query strings**: `All`
   - Buat Behavior `/api/card*` → Origin: **EC2-1**, Allowed methods: `GET HEAD`, Cache policy: `CacheWithQueryString`, Origin request policy: `AllViewer`
5. Setelah CloudFront **Deployed**, akses `https://<CLOUDFRONT_DOMAIN>.cloudfront.net`

---

## Troubleshooting Umum

| Error | Penyebab | Solusi |
|-------|----------|--------|
| `MissingAppKeyException` | `APP_KEY=` kosong di `.env` host | Isi `APP_KEY=base64:$(openssl rand -base64 32)` di `.env` host lalu `docker compose -f <file> up -d --force-recreate` |
| `Table 'xxx.sessions' doesn't exist` | `SESSION_DRIVER=database` tanpa tabel sessions | Sudah diset ke `SESSION_DRIVER=file` di semua `.env.aws` |
| `Database file ... does not exist` | `CACHE_STORE=database` atau `DB_CONNECTION=sqlite` | Sudah diset ke `CACHE_STORE=file` dan `DB_CONNECTION=mysql` |
| CSS/JS tidak termuat (Mixed Content) | `APP_URL` http sementara CloudFront https | `AppServiceProvider` sudah otomatis `URL::forceScheme('https')` |
| `client_loop: send disconnect` saat build | RAM penuh (OOM) | Pastikan swap 4 GB aktif, build satu per satu, pakai `tmux` |
| `permission denied` Docker | User belum di grup docker | `sudo usermod -aG docker $USER && newgrp docker` |

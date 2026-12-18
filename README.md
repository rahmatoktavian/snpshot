# SNPShot

SNPShot adalah aplikasi web untuk menyusun dan menjalankan pipeline *variant calling* dari FASTQ hingga VCF. Pengguna dapat memilih tool dan parameter pada setiap tahap, membuat cabang dari konfigurasi yang sudah ada, serta memeriksa hasilnya melalui diagram alur dan tabel detail eksekusi. Katalog dapat diperluas dengan menambahkan entri tool dan adapter yang mengatur perintah, input, dan outputnya.

Aplikasi ini dikembangkan untuk proyek mata kuliah Teori dan Aplikasi Bioinformatika. Cakupan saat ini adalah *short reads* Illumina, satu isolat haploid per pipeline, dan studi kasus *Escherichia coli*. Referensi dapat berasal dari strain yang berbeda selama FASTA dan GFF3 berasal dari assembly yang sama.

## Anggota Kelompok
M0603251028	Rahmat Oktavian (Ilmu Komputer)

P0501251011	Muh. Farij (Biotech)

F0602251029	Hamidatul Mubayyinah (Ilmu Pangan)

## Instalasi dari GitHub

### 1. Siapkan dependensi

| Dependensi | Fungsi |
| --- | --- |
| [PHP](https://www.php.net/downloads.php) **8.4.1 atau lebih baru** dan [Composer 2](https://getcomposer.org/download/) | Menjalankan backend Laravel dan memasang dependensi dari `composer.lock`. Batas PHP mengikuti versi paket yang terkunci di repositori. |
| [Node.js](https://nodejs.org/en/download) **22.12 atau lebih baru** dan npm | Membangun antarmuka dari dependensi yang tercatat di `package-lock.json`. |
| [MySQL Community Server](https://dev.mysql.com/downloads/mysql/) | Menyimpan akun, konfigurasi pipeline, antrean, dan metadata hasil. |
| [OpenJDK 21](https://adoptium.net/temurin/releases/?version=21) | Menjalankan FastQC, Trimmomatic, dan snpEff. |
| [Tool bioinformatika](#tool-bioinformatika) | Menjalankan tahap yang diaktifkan pada branch. |

Aktifkan ekstensi PHP `pdo_mysql`, `fileinfo`, dan `zlib`. Gunakan `pcntl` dan `posix` pada worker macOS atau Linux agar timeout dan penghentian proses dapat ditangani. Pengujian menggunakan `pdo_sqlite`. Composer akan memeriksa ekstensi lain yang dibutuhkan paket Laravel dan PHPUnit.

Backend memakai [Laravel 13](https://laravel.com/php/docs/releases). Antarmuka memakai [Vue](https://vuejs.org/), [Inertia](https://inertiajs.com/), [Tailwind CSS](https://tailwindcss.com/), [Vite](https://vite.dev/guide/), dan [Vue Flow](https://vueflow.dev/) untuk diagram pipeline.

### 2. Clone dan pasang dependensi aplikasi

Ganti `URL_REPOSITORI` dengan URL repo GitHub.

```bash
git clone "URL_REPOSITORI" snpshot
cd snpshot

cp .env.example .env
composer install
npm ci
npm run build
```

Jalankan `cp .env.example .env` pada instalasi baru. Untuk instalasi yang sudah memiliki `.env`, gunakan file konfigurasi yang ada.

### 3. Siapkan database dan akun lokal

Jalankan SQL berikut melalui akun MySQL yang memiliki izin membuat database.

```sql
CREATE DATABASE IF NOT EXISTS snpshot CHARACTER SET utf8mb4;
```

Edit `.env`. Gunakan akun MySQL yang memiliki akses ke database `snpshot`, isi password sesuai konfigurasi MySQL, dan tentukan password untuk akun aplikasi.

```dotenv
APP_URL=http://127.0.0.1:8000

DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=snpshot
DB_USERNAME=nama_akun_mysql
DB_PASSWORD="password_mysql_anda"

QUEUE_CONNECTION=database
CACHE_STORE=database

SEED_ADMIN_EMAIL=researcher@snpshot.local
SEED_ADMIN_PASSWORD="ganti_dengan_password_akun_aplikasi"
JAVA_BINARY=java
```

Isi `JAVA_BINARY` dengan path absolut ke executable Java 21 bila Java tersedia di luar `PATH`. Pada macOS dengan Homebrew, jalankan `brew install openjdk@21` jika diperlukan, lalu gunakan keluaran `brew --prefix openjdk@21` dan tambahkan `/bin/java`. Pastikan Java tersebut bisa dijalankan dengan argumen `-version`. [OpenJDK 21 di Homebrew](https://formulae.brew.sh/formula/openjdk@21)

```bash
php artisan key:generate
php artisan migrate --seed
```

Seeder membuat akun awal, katalog tool, dan template dua cabang. Buat pipeline baru dan unggah data untuk melakukan analisis. Kredensial lokal disimpan di `.env`, yang dikecualikan dari Git.

## Cara menjalankan

Jalankan kedua perintah dari root proyek pada terminal terpisah.

| Terminal | Perintah | Fungsi |
| --- | --- | --- |
| Server web | `./serve-local.sh` | Menyajikan GUI di [127.0.0.1:8000](http://127.0.0.1:8000/). |
| Worker antrean | `./worker-local.sh` | Mengambil job dan menjalankan tool pipeline. |

Masuk dengan alamat `SEED_ADMIN_EMAIL` dan password yang ditetapkan saat seed pertama. Buka **Setting Step & Tools** dan atur lokasi tool sebelum menjalankan analisis. Port web dapat diubah, misalnya dengan `SNPSHOT_PORT=8001 ./serve-local.sh`. Setelah perubahan kode runner, `php artisan queue:restart` meminta worker menyelesaikan job aktif dan keluar. Jalankan kembali `./worker-local.sh` untuk memakai kode terbaru.

## Tool bioinformatika

Versi pada tabel adalah acuan instalasi lokal proyek. Pasang paket yang sesuai dengan sistem operasi dan arsitektur komputer.

| Tool | Versi acuan | Tahap dan fungsi | Sumber resmi |
| --- | --- | --- | --- |
| FastQC | 0.12.1 | **QC** memeriksa kualitas reads dan menghasilkan laporan HTML serta ZIP. | [FastQC](https://www.bioinformatics.babraham.ac.uk/projects/fastqc/) |
| Trimmomatic | 0.39 | **Trimming** membuang adapter pada paired-end bila file adapter tersedia, memotong basa di ujung reads, dan menerapkan batas panjang minimum. | [Trimmomatic](https://github.com/usadellab/Trimmomatic) |
| Cutadapt | 4.9 | Alternatif **Trimming** untuk pemotongan adapter dan penyaringan reads berdasarkan kualitas serta panjang. | [Cutadapt](https://cutadapt.readthedocs.io/en/stable/) |
| Bowtie2 | 2.5.4 | **Alignment** memetakan reads ke FASTA referensi dan menulis SAM. | [Bowtie2](https://bowtie-bio.sourceforge.net/bowtie2/index.shtml) |
| BWA-MEM | 0.7.18 | Alternatif **Alignment** yang menggunakan perintah `bwa mem`. | [BWA](https://github.com/lh3/bwa) |
| samtools | 1.22 | Membuat indeks FASTA, mengurutkan dan mengindeks BAM, serta merangkum alignment dan cakupan. | [SAMtools](https://www.htslib.org/doc/samtools.html) · [Unduhan HTSlib](https://www.htslib.org/download/) |
| bcftools | 1.23 | **Calling** dengan `mpileup` dan `call`. **Filtering** dengan `norm` dan `view`. Juga menyiapkan VCF hasil FreeBayes. | [BCFtools](https://samtools.github.io/bcftools/bcftools.html) · [Unduhan HTSlib](https://www.htslib.org/download/) |
| FreeBayes | 1.3.6 | Alternatif **Calling** untuk mendeteksi varian dari alignment terhadap referensi. | [FreeBayes](https://github.com/freebayes/freebayes) |
| snpEff | 5.4c | **Annotation** menambahkan prediksi dampak varian dan menghasilkan laporan ringkasan. | [snpEff](https://pcingola.github.io/SnpEff/) |

### Menghubungkan tool ke SNPShot

1. Pasang **samtools**, **bcftools**, dan setidaknya satu aligner. Runner memakai samtools dan bcftools sebagai tool pendukung, termasuk ketika FreeBayes dipilih sebagai caller.
2. Di **Setting Step & Tools**, klik **Edit**, isi path executable atau JAR dan versinya, lalu simpan. Untuk bcftools, atur entri **Calling** dan **Filtering** sesuai tahapan yang dipakai. Gunakan path absolut, terutama bila aplikasi dijalankan oleh worker dengan `PATH` tersendiri.
3. Untuk FastQC, pilih skrip `fastqc` dari distribusi lengkap. Untuk Bowtie2, simpan `bowtie2-build` dalam direktori yang sama dengan `bowtie2`. Untuk snpEff, simpan `snpEff.config` dalam direktori yang sama dengan `snpEff.jar`. Jika memakai Trimmomatic dengan adapter bawaan pada data paired-end, pertahankan struktur `adapters/TruSeq3-PE.fa` di samping JAR.
4. Klik **Check** untuk memeriksa versi tool. Perintah `php artisan snpshot:tools` memberi ringkasan lokasi executable di katalog. Katalog lengkap juga menampilkan alternatif yang belum dipasang.

Tool dan library dapat disimpan di luar repo. Apabila sudah memiliki paket lokal dengan struktur yang didukung, perintah `php artisan snpshot:tools --import-local="/path/ke/snp_pipelines"` dapat mengimpor tool tertentu. Opsi `--bundled` memakai manifest lokal di `storage/app/tool-libraries/manifest.json` jika tersedia. Untuk menambahkan tool baru, definisikan skema parameter di [katalog tool](database/seeders/tools.json), tambahkan adapter di [runner](app/Services/PipelineRunner.php), dan pastikan artefaknya cocok dengan input tahap berikutnya.

## Workflow input → proses → output

```mermaid
flowchart LR
    reads["FASTQ R1, R2 opsional"] --> trim["Trimming opsional"]
    reads -.-> qc["QC opsional · laporan kualitas"]
    trim --> align["Alignment"]
    fasta["FASTA referensi"] --> align
    align --> bam["BAM terurut"]
    bam --> call["Calling · VCF mentah"]
    call --> filter["Filtering opsional"]
    filter --> annotation["Annotation opsional"]
    gff["GFF3 untuk anotasi"] --> annotation
    annotation --> vcf["VCF akhir"]
```

QC membaca FASTQ awal dan membuat laporan kualitas. Tahap opsional yang dilewati meneruskan input atau hasil dari tahap aktif sebelumnya pada alur utama.

### Input

| File | Ketentuan |
| --- | --- |
| FASTQ R1 | Wajib. Isi dengan reads single-end atau mate pertama paired-end. Ekstensi `.fastq` atau `.fq`, dengan opsi kompresi `.gz`. |
| FASTQ R2 | Isi untuk data paired-end. Gunakan file pasangan R1 dengan urutan ID reads yang sesuai. |
| FASTA referensi | Wajib. Ekstensi `.fasta`, `.fa`, atau `.fna`, dengan opsi kompresi `.gz`. |
| Annotation GFF3 | Wajib jika **Annotation** aktif. Ekstensi `.gff3` atau `.gff`, dengan opsi kompresi `.gz`. Kolom pertama GFF3 harus cocok dengan ID contig FASTA. Untuk anotasi di SNPShot, ID contig dapat memakai huruf, angka, garis bawah, titik, dan tanda hubung. [Format GFF3 NCBI](https://www.ncbi.nlm.nih.gov/datasets/docs/v2/reference-docs/file-formats/annotation-files/about-ncbi-gff3/) |

### Tahap proses dan artefak

| Tahap | Proses | Contoh output |
| --- | --- | --- |
| 1. QC | FastQC memeriksa FASTQ awal. | `*_fastqc.html`, `*_fastqc.zip` |
| 2. Trimming | Trimmomatic atau Cutadapt memproses reads. Default Trimmomatic `quality=0` melewati `SLIDINGWINDOW`. | `trimmed_R1.fastq.gz` dan `trimmed_R2.fastq.gz` jika paired-end |
| 3. Alignment | Bowtie2 atau BWA-MEM membangun indeks dan memetakan reads ke referensi. | `alignment.sam`, salinan FASTA dan indeks |
| 4. Binary Alignment | samtools mengurutkan dan mengindeks BAM serta menghitung statistik. | `alignment.sorted.bam`, `alignment.sorted.bam.bai`, `flagstat.txt`, `coverage.tsv` |
| 5. Calling | bcftools atau FreeBayes memanggil varian dengan ploidy 1. | `raw.vcf.gz` dan indeks `.csi` |
| 6. Filtering | bcftools menormalisasi VCF dan menyaring berdasarkan `INFO/DP` dan `QUAL`. | `normalized.vcf.gz`, `filtered.vcf.gz`, indeks hasil filter |
| 7. Annotation | snpEff membangun database lokal per run dari FASTA dan GFF3, lalu menambahkan anotasi `ANN`. | `annotated.vcf`, `summary.html`, `summary.genes.txt` |

Alignment, Binary Alignment, dan Calling wajib aktif. QC, Trimming, Filtering, dan Annotation dapat dinonaktifkan. Ambil VCF dari tahap terakhir yang aktif. File hasilnya adalah `annotated.vcf` dari Annotation, `filtered.vcf.gz` dari Filtering, atau `raw.vcf.gz` dari Calling.

Database snpEff memakai tabel translasi bakteri 11. Proses build menggunakan `-noCheckCds` dan `-noCheckProtein` karena aplikasi menerima FASTA genom dan GFF3. Periksa bagian `ANN` dan log snpEff saat meninjau artefak anotasi.

### Menjalankan analisis dan membandingkan cabang

1. Buka **Create Pipeline**, unggah file input, pilih tool dan parameter, lalu klik **Simpan pipeline**.
2. Pada halaman detail, pilih cabang dan klik **Run branch**. Perhatikan status tahap yang ditampilkan oleh worker.
3. Buka **Output / artefak** untuk mengunduh hasil. Gunakan **Perintah aktual**, **Input & checksum**, dan `commands.log` untuk menelusuri eksekusi tiap tahap.
4. Klik **Buat cabang** untuk menyalin konfigurasi dan mengubah pilihan tool atau parameter dengan input yang sama. Setiap run mulai dari input awal dan menyimpan hasil pada direktori tersendiri. Diagram memperlihatkan urutan tahap dan konfigurasi tiap cabang.

Snapshot run merekam input, pilihan tool, versi, executable, dan parameter saat job masuk antrean. Metadata tahap mencatat perintah, status, waktu, input, dan checksum. MySQL menyimpan konfigurasi serta metadata file. Isi FASTQ, SAM, BAM, VCF, dan laporan disimpan di disk privat agar dapat diunduh melalui aplikasi.

## Struktur folder

| Path | Fungsi |
| --- | --- |
| `app/Http/Controllers/` | Menangani login, upload, detail pipeline, pengelolaan cabang, dan unduhan artefak. |
| `app/Services/` | Validasi dan snapshot pipeline, resolusi tool, eksekusi perintah, serta pengelolaan file. |
| `app/Jobs/` | Job antrean untuk menjalankan pipeline secara asinkron. |
| `app/Models/` | Model database untuk akun, pipeline, cabang, run, tahap, dan artefak. |
| `app/Console/Commands/` | Perintah pemeriksaan tool dan uji integrasi sintetis. |
| `resources/js/`, `resources/css/`, `resources/views/` | Halaman Vue, komponen, diagram alur, gaya, dan template Blade. |
| `routes/` dan `config/` | Rute web dan CLI serta pengaturan aplikasi, storage, database, dan antrean. |
| `bootstrap/` | Inisialisasi Laravel dan lokasi cache framework. |
| `database/migrations/` dan `database/seeders/` | Skema database, katalog tool, akun awal, dan template pipeline. |
| `public/` | Root yang disajikan server web. Hasil Vite dibuat di `public/build/`. |
| `storage/app/pipelines/` | Lokasi default file analisis, dapat diatur melalui `PIPELINE_STORAGE_ROOT`. |
| `storage/app/tool-libraries/` dan `storage/app/bioenv/` | Lokasi opsional untuk tool dan lingkungan bioinformatika lokal. |
| `storage/framework/` dan `storage/logs/` | Cache, sesi berbasis file bila dikonfigurasi, dan log Laravel. |
| `tests/` | Pengujian aplikasi, keamanan akses file, antrean, dan perilaku runner. |

Struktur penyimpanan satu pipeline:

```text
storage/app/pipelines/<pipeline-uuid>/
├── input/                             # FASTQ R1 dan R2
├── reference/                         # FASTA dan GFF3
└── output/
    └── branch-<id>/<run-uuid>/
        ├── 01-qc/
        ├── 02-trimming/
        ├── 03-alignment/
        ├── 04-binary_alignment/
        ├── 05-calling/
        ├── 06-filtering/
        └── 07-annotation/
```

Repositori menyimpan kode sumber, lockfile, migration, seeder, dan konfigurasi contoh. `.gitignore` mengecualikan `.env`, `.env.preview`, file SQLite lokal, `vendor/`, `node_modules/`, `public/build/`, tool lokal, serta input dan output pipeline.

## Pengujian dan pemecahan masalah

```bash
php artisan test --compact
```

Tes aplikasi memakai SQLite *in-memory*. Untuk memeriksa integrasi tool dengan data sintetis, konfigurasi tool pada database pengujian, lalu jalankan `php artisan snpshot:smoke`. Opsi `--alternative` memakai Cutadapt, BWA-MEM, dan FreeBayes. Uji integrasi menyimpan pipeline dan artefak uji, serta mengukur keberhasilan eksekusi perangkat lunak.

| Gejala | Langkah pemeriksaan |
| --- | --- |
| Run tetap `queued` | Pastikan `./worker-local.sh` berjalan dan menggunakan database yang sama dengan server web. |
| Executable atau JAR gagal ditemukan | Periksa path di **Setting Step & Tools**. Buka `commands.log` untuk melihat perintah aktual. |
| `Unable to locate a Java Runtime` | Periksa `JAVA_BINARY` dengan menjalankan executable tersebut memakai `-version`. FastQC mengambil Java dari konfigurasi ini. |
| Trimming tidak menyisakan reads | Buka log Trimming, lalu periksa ambang kualitas dan panjang minimum pada konfigurasi cabang. |
| Ringkasan snpEff menampilkan nol varian | Periksa jumlah varian pada VCF Calling dan Filtering. snpEff menerima VCF hasil tahap aktif sebelumnya. |
| Vite manifest belum tersedia | Jalankan `npm ci` dan `npm run build` dari root proyek sebelum membuka GUI. |

`serve-local.sh` mengikat server ke loopback untuk penggunaan lokal. Katalog path tool digunakan bersama oleh akun yang masuk. Tinjau kontrol akses katalog, kapasitas storage, dan batas sumber daya worker sebelum penggunaan bersama.

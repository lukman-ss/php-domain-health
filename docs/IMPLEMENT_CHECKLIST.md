# PHP Domain Health — Implement Checklist

Roadmap phase-by-phase untuk package:

```text
Package : lukman-ss/php-domain-health
Type    : PHP CLI package
Target  : Packagist
Mode    : Framework agnostic
Core    : Tanpa API eksternal
PHP     : ^8.1
License : MIT
```

## Phase 1 — Project Initialization

Target: struktur package siap Composer dan Packagist.

Checklist:

```text
[x] Buat repository: php-domain-health
[x] Buat composer.json
[x] Setup PSR-4 autoload
[x] Buat folder src/
[x] Buat folder bin/
[x] Buat executable CLI: bin/domain-health
[x] Buat README.md
[x] Buat LICENSE MIT
[x] Buat .gitignore
[x] Buat phpunit.xml
[x] Setup minimal PHPUnit
```

Struktur awal:

```text
php-domain-health/
├── bin/
│   └── domain-health
├── src/
│   ├── DomainHealth.php
│   ├── Contracts/
│   ├── Results/
│   └── Support/
├── tests/
├── composer.json
├── README.md
├── LICENSE
└── phpunit.xml
```

Command awal:

```bash
bin/domain-health --version
```

Catatan Packagist:

```bash
vendor/bin/domain-health check https://example.com
```

---

## Phase 2 — Core CLI Command

Target: CLI bisa menerima domain dan menampilkan output sederhana.

Checklist:

```text
[x] Parse argument URL/domain
[x] Normalize domain: example.com -> https://example.com
[x] Validasi URL
[x] Tambah option --json basic
[x] Tambah option --timeout basic parser
[x] Tambah option --no-color
[x] Print report ke terminal
[x] Return exit code:
    0 = sehat
    1 = warning
    2 = fail / invalid input
```

Catatan:

```text
--timeout di Phase 2 baru diparse.
Timeout dipakai penuh saat HTTP client/check runner masuk di Phase 5.
```

Contoh output:

```text
Domain Health Report: https://example.com

[OK] URL is valid
[OK] Host resolved
```

File utama:

```text
bin/domain-health
src/Console/Application.php
src/Console/CheckCommand.php
src/Support/UrlNormalizer.php
```

---

## Phase 3 — Result System

Target: semua check punya format hasil yang konsisten.

Checklist:

```text
[x] Buat CheckInterface
[x] Buat CheckResult
[x] Buat enum/value status: ok, info, warn, fail
[x] Buat result message
[x] Buat result metadata
[x] Buat ResultCollection
[x] Buat summary total OK/INFO/WARN/FAIL
[x] Mapping summary ke exit code
```

Interface:

```php
interface CheckInterface
{
    public function name(): string;

    public function run(string $url, CheckContext $context): CheckResult|ResultCollection;
}
```

Result contoh:

```php
CheckResult::ok('HTTP status is 200', [
    'status_code' => 200,
    'response_time_ms' => 184,
]);
```

Rule exit code default:

```text
Ada FAIL = 2
Ada WARN = 1
Hanya OK/INFO = 0
```

---

## Phase 4 — Check Runner & Registry

Target: check tidak lagi hardcoded di command.

Checklist:

```text
[x] Buat CheckContext untuk membawa URL, timeout, flags, config
[x] Buat CheckRunner
[x] Buat CheckRegistry
[x] Register check bawaan secara eksplisit
[x] Jalankan checks sesuai urutan
[x] Aggregate hasil ke ResultCollection
[x] Support enabled/disabled checks
[x] Support continue meskipun salah satu check fail
[x] Command hanya parse input dan render output
```

File utama:

```text
src/Checks/
src/CheckRunner.php
src/CheckRegistry.php
src/CheckContext.php
```

---

## Phase 5 — Internal HTTP Client

Target: satu wrapper HTTP internal untuk semua check berbasis request.

Checklist:

```text
[x] Buat HttpClient berbasis cURL
[x] Buat HttpResponse object
[x] Buat HttpException/error object
[x] Support timeout dari CLI/config
[x] Support custom User-Agent default
[x] Support max redirects
[x] Parse response headers
[x] Ambil response time
[x] Handle DNS error
[x] Handle SSL error
[x] Handle timeout
[x] Handle connection refused
[x] Mudah dimock di test
```

File utama:

```text
src/Http/HttpClient.php
src/Http/HttpResponse.php
src/Http/HttpError.php
src/Http/CurlHttpClient.php
```

---

## Phase 6 — HTTP Status Check

Target: cek website bisa diakses.

Checklist:

```text
[x] Request URL via Internal HTTP Client
[x] Ambil HTTP status code
[x] Ambil response time
[x] Ambil content type
[x] Gunakan timeout dari CheckContext
[x] Handle timeout
[x] Handle DNS error
[x] Handle SSL error
[x] Handle connection refused
```

Status rule:

```text
200-299 = OK
300-399 = WARN
400-499 = FAIL
500-599 = FAIL
Timeout = FAIL
```

Output:

```text
[OK] HTTP Status: 200
[OK] Response time: 184ms
[OK] Content-Type: text/html; charset=UTF-8
```

---

## Phase 7 — Redirect Check

Target: cek redirect HTTP/HTTPS dan redirect chain.

Checklist:

```text
[x] Ambil redirect chain
[x] Deteksi HTTP ke HTTPS
[x] Deteksi terlalu banyak redirect
[x] Deteksi redirect loop
[x] Deteksi final URL
[x] Simpan chain di metadata
```

Rule:

```text
No redirect needed    = OK
HTTP -> HTTPS         = OK
More than 5 redirects = WARN
Redirect loop         = FAIL
Final URL not HTTPS   = WARN
```

Output:

```text
[OK] Redirect: http://example.com -> https://example.com
[OK] Final URL: https://example.com
```

---

## Phase 8 — DNS Check

Target: cek domain resolve dengan benar.

Checklist:

```text
[x] Cek A record
[x] Cek AAAA record
[x] Cek CNAME
[x] Cek NS
[x] Cek MX optional
[x] Handle domain tidak resolve
[x] Simpan records di metadata
```

Rule:

```text
A/AAAA exists = OK
Only CNAME    = OK
No DNS record = FAIL
No MX         = INFO atau WARN, tergantung config
```

Output:

```text
[OK] A Record: 104.21.10.20
[OK] NS Record: ns1.cloudflare.com
[INFO] MX Record not found
```

---

## Phase 9 — SSL Expiry Check

Target: cek sertifikat SSL tanpa API eksternal.

Checklist:

```text
[x] Ambil certificate via stream_socket_client
[x] Parse certificate dengan openssl_x509_parse
[x] Ambil issuer
[x] Ambil subject/common name
[x] Ambil valid_from
[x] Ambil valid_to
[x] Hitung sisa hari
[x] Deteksi expired
[x] Deteksi hampir expired
[x] Skip atau fail untuk URL non-HTTPS sesuai config
```

Rule:

```text
SSL valid > 30 hari  = OK
SSL valid <= 30 hari = WARN
SSL expired          = FAIL
SSL tidak tersedia   = FAIL
```

Scope:

```text
Check ini fokus metadata dan expiry sertifikat.
Validasi trust chain CA dan hostname mismatch sebaiknya jadi check TLS terpisah.
```

Output:

```text
[OK] SSL issuer: Let's Encrypt
[WARN] SSL expires in 24 days
```

---

## Phase 10 — Security Headers Check

Target: cek header keamanan dasar.

Checklist:

```text
[x] Strict-Transport-Security
[x] Content-Security-Policy
[x] X-Frame-Options
[x] X-Content-Type-Options
[x] Referrer-Policy
[x] Permissions-Policy
[x] Simpan header yang ditemukan di metadata
```

Rule:

```text
Missing HSTS            = WARN
Missing CSP             = WARN
Missing X-Frame-Options = WARN
Missing X-Content-Type  = WARN
```

Output:

```text
[OK] Strict-Transport-Security found
[WARN] Missing Content-Security-Policy
[WARN] Missing X-Frame-Options
```

---

## Phase 11 — SEO Basic Check

Target: cek file dan tag SEO teknis dasar.

Checklist:

```text
[x] Cek /robots.txt
[x] Cek /sitemap.xml
[x] Cek canonical dari HTML
[x] Cek title
[x] Cek meta description
[x] Cek h1
[x] Cek og:title
[x] Cek og:image
[x] Batasi ukuran HTML yang diparse
[x] Handle HTML invalid secara graceful
```

Rule:

```text
robots.txt found    = OK
sitemap.xml found   = OK
missing title       = WARN
missing description = WARN
missing h1          = WARN
```

Output:

```text
[OK] robots.txt found
[OK] sitemap.xml found
[WARN] Meta description not found
[OK] Title found: Example Website
```

---

## Phase 12 — Output Formatters

Target: semua output dipisahkan dari logic check.

Checklist:

```text
[x] Buat FormatterInterface
[x] Buat ConsoleFormatter
[x] Buat JsonFormatter
[x] Buat MarkdownFormatter
[x] Format summary
[x] Format detail per check
[x] Handle warna console
[x] Handle table output
[x] Pastikan output JSON stabil untuk CI
```

File utama:

```text
src/Output/FormatterInterface.php
src/Output/ConsoleFormatter.php
src/Output/JsonFormatter.php
src/Output/MarkdownFormatter.php
```

---

## Phase 13 — JSON & Markdown Report

Target: hasil bisa dipakai CI/CD dan dokumentasi.

Checklist:

```text
[x] Matangkan --json schema
[x] Tambah --markdown
[x] Tambah --output=report.md
[x] Output ke STDOUT jika --output kosong
[x] Validasi path output bisa ditulis
[x] Format summary
[x] Format detail per check
```

Command:

```bash
vendor/bin/domain-health check https://example.com --json
vendor/bin/domain-health check https://example.com --markdown --output=report.md
```

JSON output:

```json
{
  "url": "https://example.com",
  "summary": {
    "ok": 8,
    "info": 1,
    "warn": 3,
    "fail": 0
  },
  "results": []
}
```

---

## Phase 14 — Config File Support

Target: user bisa scan banyak domain dan mengatur checks.

Checklist:

```text
[x] Support domain-health.php
[x] Support domain-health.json
[x] Support multiple URLs
[x] Support timeout per URL
[x] Support enabled/disabled checks
[x] Support thresholds, contoh ssl_expiry_warn_days
[x] Validasi config dengan error yang jelas
```

Config PHP:

```php
return [
    'urls' => [
        'https://example.com',
        'https://api.example.com',
    ],

    'timeout' => 10,

    'checks' => [
        'http' => true,
        'redirect' => true,
        'dns' => true,
        'ssl' => true,
        'headers' => true,
        'seo' => true,
    ],
];
```

Command:

```bash
vendor/bin/domain-health scan --config=domain-health.php
```

---

## Phase 15 — Batch Scan

Target: cek banyak website sekaligus.

Checklist:

```text
[x] Tambah command scan
[x] Scan multiple domain dari config
[x] Scan multiple domain dari argumen CLI
[x] Print table summary
[x] Continue meskipun satu domain fail
[x] Tambah progress output
[x] Tambah final summary
[x] Exit code mengambil status terburuk
```

Output:

```text
+----------------------+--------+------+-------+------+
| URL                  | Status | OK   | WARN  | FAIL |
+----------------------+--------+------+-------+------+
| https://site-a.com   | OK     | 10   | 1     | 0    |
| https://site-b.com   | WARN   | 8    | 3     | 0    |
| https://site-c.com   | FAIL   | 4    | 2     | 3    |
+----------------------+--------+------+-------+------+
```

---

## Phase 16 — CI/CD Mode

Target: bisa dipakai di GitHub Actions, GitLab CI, dan server deploy script.

Checklist:

```text
[x] Tambah --ci
[x] Tambah --fail-on-warn
[x] Tambah --fail-on-missing-header
[x] Tambah --fail-on-ssl-days=30
[x] Disable color otomatis di non-TTY/CI
[x] Exit code konsisten
[x] Contoh GitHub Actions
```

Command:

```bash
vendor/bin/domain-health check https://example.com --ci --fail-on-warn
```

GitHub Actions contoh:

```yaml
- name: Domain Health Check
  run: vendor/bin/domain-health check https://example.com --ci
```

---

## Phase 17 — Robustness & URL Safety

Target: input URL aman, jelas, dan tidak gampang bikin perilaku aneh.

Checklist:

```text
[x] Block scheme selain http/https
[x] Handle IDN/punycode domain
[x] Handle IPv4 host
[x] Handle IPv6 host
[x] Handle trailing slash/path/query
[x] Limit redirect count
[x] Optional block private/local IP target
[x] Error message jelas untuk URL invalid
```

Catatan:

```text
Private/local IP block sebaiknya default OFF untuk CLI lokal,
tapi bisa berguna untuk mode CI/public runner.
```

---

## Phase 18 — Optional API Integrations

Target: API eksternal hanya fitur tambahan, bukan core.

Checklist:

```text
[x] PageSpeed Insights optional
[x] SSL Labs optional
[x] crt.sh optional
[x] Cloudflare optional
[x] Semua integration default OFF
[x] Graceful fallback kalau API limit/error
[x] API gagal tidak merusak core scan
```

Config:

```php
'integrations' => [
    'pagespeed' => [
        'enabled' => false,
        'api_key' => null,
    ],

    'ssllabs' => [
        'enabled' => false,
    ],

    'crtsh' => [
        'enabled' => false,
    ],

    'cloudflare' => [
        'enabled' => false,
        'api_token' => null,
        'zone_id' => null,
    ],
];
```

Rule penting:

```text
Core package tetap jalan tanpa API key.
API gagal tidak boleh merusak core scan.
```

---

## Phase 19 — Testing & Quality Baseline

Target: package stabil sebelum publish.

Checklist:

```text
[x] Unit test UrlNormalizer
[x] Unit test CheckResult
[x] Unit test ResultCollection
[x] Unit test DNS check
[x] Unit test SSL parser
[x] Unit test header parser
[x] Mock HTTP response
[x] Test CLI command
[x] Test JSON output
[x] Test invalid URL
[x] Test timeout behavior
[x] Tambah composer script lint
[x] Tambah PHP syntax lint
[x] Tambah PSR-12/coding style optional
[x] Tambah PHPStan/Psalm optional
[x] Tambah GitHub Actions test workflow
```

Target minimal:

```text
tests/
├── Unit/
│   ├── UrlNormalizerTest.php
│   ├── CheckResultTest.php
│   └── HeaderParserTest.php
└── Feature/
    ├── CheckCommandTest.php
    └── JsonOutputTest.php
```

---

## Phase 20 — Documentation

Target: README kuat untuk Packagist dan GitHub.

Checklist:

```text
[x] Installation
[x] Basic usage
[x] Check single domain
[x] Scan multiple domains
[x] JSON output
[x] Markdown output
[x] CI/CD usage
[x] Config file
[x] Exit code
[x] Example report
[x] Troubleshooting
[x] Roadmap
```

README struktur:

```text
# PHP Domain Health

## Installation
## Basic Usage
## Available Checks
## Configuration
## JSON Report
## CI/CD Usage
## Exit Codes
## Examples
## Troubleshooting
## License
```

---

## Phase 21 — Packaging Hygiene

Target: package siap dirilis tanpa file yang tidak perlu.

Checklist:

```text
[x] Lengkapi composer.json keywords
[x] Lengkapi composer.json authors
[x] Lengkapi composer.json support
[x] Pastikan bin/domain-health executable
[x] Pastikan composer validate --strict hijau
[x] Pastikan composer archive berhasil
[x] Test install via local path repository
[x] Pastikan vendor/cache tidak ikut rilis
[x] Review .gitattributes optional
```

Local install test:

```bash
composer config repositories.php-domain-health path ../php-domain-health
composer require lukman-ss/php-domain-health:@dev
vendor/bin/domain-health check https://example.com
```

---

## Phase 22 — Release to Packagist

Target: package bisa diinstall publik.

Checklist:

```text
[ ] Push ke GitHub
[ ] Tag v0.1.0
[ ] Submit ke Packagist
[ ] Connect GitHub auto-update
[ ] Cek composer require berhasil
[ ] Tambah badge Packagist
[ ] Tambah badge tests
[ ] Tulis release notes
```

Command release:

```bash
git tag v0.1.0
git push origin v0.1.0
```

Install test:

```bash
composer require lukman-ss/php-domain-health
vendor/bin/domain-health check https://example.com
```

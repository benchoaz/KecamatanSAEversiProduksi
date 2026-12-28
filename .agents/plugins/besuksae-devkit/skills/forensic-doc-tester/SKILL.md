---
name: forensic-doc-tester
description: >-
  Runbook untuk menguji, men-debug, dan memelihara microservice Document Forensics
  (services/forensic/forensic_service.py — FastAPI + OpenCV headless + pyzbar) serta
  klien Laravel-nya (ForensicClientService, DocumentPreprocessorService,
  DocumentAuditPipelineService). Gunakan skill ini saat menyentuh fitur deteksi keaslian
  dokumen warga, ELA heatmap, verifikasi QR TTE/Dukcapil/BSrE, atau container kecamatan-forensic.
---

# Document Forensics Microservice & Pipeline Tester

Skill ini mencakup pemeliharaan microservice Python `kecamatan-forensic` (`services/forensic/`) dan integrasi audit dokumen di Laravel (`app/app/Services/DocumentForensics/`).

## Arsitektur & Guardrail Memori

- **Microservice (`services/forensic/forensic_service.py`)**:
  - Berjalan di container `kecamatan-forensic` (`127.0.0.1:8001`, `mem_limit: 256m`, CPU-only tanpa PyTorch/TensorFlow).
  - Membatasi ukuran body JSON maks. **18 MB**, biner gambar maks. **12 MB**, resolusi maks. **25 MP** (anti decompression-bomb), dan konkurensi analisis `BoundedSemaphore(2)`.
  - Memvalidasi header `X-Forensic-Token` secara timing-safe (`hmac.compare_digest`) jika `FORENSIC_API_TOKEN` disetel.
  - Mengecek domain QR resmi pemerintah (`dukcapil.kemendagri.go.id`, `tte.kominfo.go.id`, `bsre.bssn.go.id`, `disdukcapil.probolinggokab.go.id`, `kemdikbud.go.id`, `kemdiktisaintek.go.id`, `kemenag.go.id`, dll.).
- **Prinsip Graceful Fallback di Laravel (`ForensicClientService.php`)**:
  - Jika microservice `forensic` sedang mati/timeout, Laravel **TIDAK BOLEH crash atau menolak berkas warga secara otomatis**; `ForensicClientService::analyzeImage()` wajib mengembalikan `available => false` agar pipeline beralih mulus ke pemeriksaan Lapisan 0 PHP + Advisory Rules untuk ditinjau verifikator manusia.

## Langkah 1: Verifikasi Syntax & Smoke Test Python

```powershell
python -m py_compile services/forensic/forensic_service.py
```

Jika container atau uvicorn lokal aktif di port `8001`, cek kesehatannya:

```powershell
python -c "import urllib.request; print(urllib.request.urlopen('http://127.0.0.1:8001/health', timeout=3).read().decode())"
```

## Langkah 2: Verifikasi Unit Test Pipeline Forensik di Laravel

```powershell
wsl -e bash -lc "cd /mnt/c/BesukSAE/app && php vendor/bin/phpunit tests/Unit/ForensicClientServiceTest.php tests/Unit/DocumentAuditAdvisoryRulesTest.php"
```

## Catatan Deployment VPS

Karena `services/forensic` tidak menggunakan bind-mount source code ke dalam container produksi, setiap perubahan pada `services/forensic/forensic_service.py` atau `requirements.txt` **wajib** di-deploy menggunakan mode `--build --services forensic` pada skill `vps-deploy`:

```powershell
python .agents/skills/vps-deploy/scripts/deploy_vps.py --build --services forensic
```

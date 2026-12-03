# Domain: Dss (Decision Support System)

Menangani perhitungan sistem pendukung keputusan menggunakan metode Simple Additive Weighting (SAW).

## Batas Tanggung Jawab
- Normalisasi indikator `benefit` dan `cost` dengan presisi `decimal`/`bcmath`.
- Perhitungan skor akhir, pemeringkatan kompetisi, serta penanganan kasus tepi sesuai `docs/decisions.md`.
- Pencatatan eksekusi perhitungan (`assessment_calculation_runs`).

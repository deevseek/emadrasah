# Matriks inventaris API Mobile e-Madrasah

Dokumen ini mencakup cakupan API mobile v1 pada branch `feat/mobile-api-v1`.
Sumber kebenaran adalah source code, `routes/api.php`, migration, model, service,
dan permission yang sudah ada di aplikasi. Dokumen ini bukan pengganti OpenAPI;
OpenAPI ditulis di `docs/openapi/mobile-api.yaml`.

## 1. Cara audit dan catatan REA

- REA 7.2.0 terpasang, tetapi `rea inspect` pada direktori source Laravel gagal:
  target berupa direktori, bukan APK/bundle/binari yang bisa dianalisis.
  Karena itu audit dilakukan manual dari source, sesuai keputusan Aditya.
- REA hanya akan dipakai lagi bila ada APK/build web yang dapat di-inspect.
- Clone dari `https://github.com/deevseek/emadrasah` ke root proyek
  `/home/antdev/Dokumen/emadrasah`. Branch kerja: `feat/mobile-api-v1`.

## 2. Baseline lingkungan

- PHP 8.4, Laravel 12, MySQL lokal `127.0.0.1:3308`, database test `emadrasah_test`.
- Test memakai `phpunit.mysql.xml` (lokal, tidak di-commit). Contoh aman:
  `phpunit.mysql.xml.example`. Salin, sesuaikan nama database, lalu jalankan
  `vendor/bin/phpunit -c phpunit.mysql.xml`.
- `php artisan migrate:fresh` pada database test berhasil dan `migrate` ulang
  menyatakan "Nothing to migrate", sehingga rute migrasi PMBM yang sudah
  diperbaiki bersifat idempoten untuk database yang sudah ter-migrate.

## 3. Route existing yang harus tetap kompatibel

| Route | Fungsi | Status |
| --- | --- | --- |
| `POST api/webhooks/email/incoming` | Webhook email masuk | Dipertahankan; import controller dikoreksi dari path yang salah (`Api\EmailService` → `EmailService`) |
| `POST api/bri/briva/inquiry`, `api/bri/briva/payment` | Callback/inquiry BRIVA SNAP Bi | Tidak diubah |
| `POST api/bri/qris/payment` | Callback QRIS BRI | Tidak diubah |
| `POST api/rfid/attendance` | Absensi RFID device | Tidak diubah |
| `POST api/rfid/device/heartbeat`, `command`, `complete`, `fail` | Perintah perangkat RFID | Tidak diubah |

## 4. Modul dan status

Simbol: ✅ selesai dan teruji, ⏳ jalan tapi belum lengkap, ⛔ ditunda/blokir.

| Modul / fitur web | Route web/API existing | Controller/Livewire/Service/Model | Permission | Endpoint mobile | Status |
| --- | --- | --- | --- | --- | --- |
| Autentikasi, profil, sesi, role/permission | Login/register web; `api/webhooks/email/incoming` | `AuthController`, `ProfileController`, `User`, `Role`, `Permission` | `auth` (tanpa permission), `users.view` untuk profil lain | `POST /auth/login`, `/auth/refresh`, `/auth/logout`, `/auth/logout-all`, `/auth/password`, `/auth/forgot-password`, `/auth/reset-password`, `GET /me`, `GET /profile`, `PUT /profile` | ✅ |
| Menu dan navigasi per role | Menu web Livewire | `MenuService`, `config/permissions.php` | Permission user | `GET /menu` | ✅ |
| Dashboard ringkas per role | Dashboard web | `DashboardController`, model `Student`, `StudentAttendance`, `StudentInvoice`, `PersonnelLeaveRequest` | `students.view`, `academic-attendance.view`, `finance.invoices.view`, `personnel.leave.request.view` | `GET /dashboard` | ✅ (ringkas; tidak menggantikan laporan penuh) |
| Profil madrasah, tahun ajaran, semester | Setting sekolah web | `SchoolController`, `SchoolProfile`, `AcademicYear`, `Semester` | `school.view` atau permission setting | `GET /school-profile`, `GET /academic-years`, `GET /academic-years/{id}/semesters`, `GET /periods/active` | ✅ |
| Siswa | Data siswa web | `StudentController`, `Student`, `ClassroomMembership` | `students.view`, `.create`, `.update`, `.change-status`, `.view-sensitive` | `GET/POST /students`, `GET/PUT /students/{id}`, `PATCH /students/{id}/status` | ✅ |
| Kelas/rombel dan anggota | Kelas web | `ClassroomController`, `Classroom`, `ClassroomMembership` | `classrooms.view`, `.create`, `.update`, `.manage-students` | `GET/POST /classes`, `GET/PUT /classes/{id}`, `POST/DELETE /classes/{id}/members` | ✅ |
| Absensi siswa | Absensi web | `AttendanceController`, `StudentAttendance`, `StudentRfidCard` | `academic-attendance.view`, `.manage` | `GET/POST /attendance`, `POST /attendance/scan` | ✅ (manual dan RFID upsert; perangkat fisik belum teruji) |
| Nilai | Nilai web | `GradeController`, `StudentGrade`, `AcademicSubject`, `Semester` | `academic-grades.view`, `.manage` | `GET/POST /grades` | ✅ (input banyak nilai per mata pelajaran; konversi/rapor belum) |
| Portal orang tua: anak, jadwal, absensi/izin, SPP, konsultasi, profil | Portal orang tua web (`routes/parent.php`, `ParentPortal\DashboardController`, `ConsultationController`, `StudentLeaveService`, `ConsultationService`, `PaymentReceiptService`) | `ParentPortalController`, resource `Parent*`, `StoreStudentLeaveRequest`, `GuardianAccessService` | `parent.children.view`, `parent.schedule.view`, `parent.attendance.view`, `parent.leave.create/view`, `parent.finance.view`, `parent.consultation.use` | 12 endpoint di bawah | ✅ |
| HRD/kepegawaian: personalia, absensi pegawai, perangkat, izin/cuti, payroll, kasbon, laporan | HRD web (`routes/hrd.php`, `PersonnelController`, `PersonnelLeaveController`, `PersonnelPayrollController`, `PersonnelCashAdvanceController`, `AttendanceDeviceController`, `AttendanceService`, `AttendanceDeviceService`, `LeaveService`, `CashAdvanceService`, `PayrollPaymentBatchService`, `HrdReportService`) | `Hrd\{Personnel,Attendance,Device,Leave,Payroll,CashAdvance,Report}Controller`, resource `Personnel*`/`AttendanceDeviceResource`/`CashAdvanceResource`/`PayrollBatchResource`, Form Request HRD, `AttendanceSecurityService` fallback session stateless | `personnel.view/view-sensitive`, `personnel-attendance.view/view-all/check/manage-devices`, `personnel-leave.view/view-all/request/approve`, `personnel-payroll.view/view-own/create/approve/disburse`, `personnel-cash-advance.view/view-own/request/approve/disburse/payment` | 36 endpoint di bawah | ✅ |
| Keuangan: jenis tagihan, tagihan, generate SPP, pembayaran, BRIVA/QRIS/BRI, rekonsiliasi, laporan | Keuangan web (`routes/finance.php`, `FeeTypeController`, `StudentInvoiceController`, `SppGenerationController`, `StudentPaymentController`, `BriReconciliationController`, `FinanceReportController`) dan service `SppGenerationService`, `InvoiceService`, `PaymentService`, `BriReconciliationService`, `BriPaymentNotificationService`, `FinanceReportService` | `Api\Mobile\V1\Finance\{FeeType,Spp,Invoice,Payment,Reconciliation,Report}Controller`, resource `FeeType`/`Invoice`/`Payment`/`Reconciliation`, `FinanceReportService`, `Money::compare` | `finance.fee-type.manage`, `finance.invoice.view/create`, `finance.payment.view/create-manual`, `finance.bri.reconcile`, `finance.report.view` | 20 endpoint di bawah | ✅ |
| SPMB/PMBM: periode, pendaftar, dokumen, wawancara/observasi, fitting, pembayaran, status, laporan, pengaturan | SPMB web/PMBM | `PmbmApplicant`, `PmbmPayment`, `PmbmDecision`, workflow service | `pmbm.*` | Belum dibuat; workflow wajib memakai service existing | ⏳ |
| Akademik lanjutan: mapel, jadwal, jurnal mengajar, laporan, konsultasi, kenaikan kelas | Akademik web | `AcademicSubject`, `SchoolSchedule`, `TeachingJournal`, `PromotionService` | `academic.*`, `schedules.*`, `promotion.*` | Belum dibuat | ⏳ |
| Website publik/admin, berita, program, fasilitas, prestasi, testimoni, statistik | Website web | `News`, `Program`, `Facility`, `Achievement`, `Testimonial`, `Statistic` | `website.*`, `news.*` | Belum dibuat (publik mungkin tanpa auth) | ⏳ |
| Email dan notifikasi | Mail/notification web | Mailer, `notifications` table | `notifications.*` | Belum dibuat | ⏳ |
| Laporan/export CSV/XLSX/PDF, upload/download, print | Laporan web | `ExportService`, `PdfService`, `Attachment` | `reports.export`, `students.export` | Belum dibuat | ⏳ |
| RFID dan face recognition mobile | RFID/face web | `RfidAttendanceController`, `FaceRecognitionService`, device controllers | `academic-attendance.manage`, `face.*` | Belum dibuat; endpoint device existing tidak diubah | ⏳ |
| Audit log dan pengaturan aplikasi/perangkat | Setting web | `activity_log`, `ApplicationSettingService`, device settings | `audit.view`, `settings.manage` | Belum dibuat | ⏳ |

## 5. Endpoint baru fondasi, akademik, portal orang tua, HRD, dan keuangan (100 route)

| Method | Path | Permission | Catatan |
| --- | --- | --- | --- |
| POST | `/api/v1/mobile/auth/login` | Publik (rate limit 6/menit) | Balasan token, user, permissions, menu, `must_change_password` |
| POST | `/api/v1/mobile/auth/refresh` | Sanctum | Token baru, token lama dicabut |
| POST | `/api/v1/mobile/auth/logout` | Sanctum | Mencabut token saat ini |
| POST | `/api/v1/mobile/auth/logout-all` | Sanctum | Mencabut semua token user |
| PUT | `/api/v1/mobile/auth/password` | Sanctum | Ganti password, cabut token lain |
| POST | `/api/v1/mobile/auth/forgot-password` | Publik (rate limit) | Kirim email reset |
| POST | `/api/v1/mobile/auth/reset-password` | Publik (rate limit) | Reset dengan token |
| GET | `/api/v1/mobile/me` | Sanctum + akun aktif | Profil, role, permission |
| GET | `/api/v1/mobile/profile` | Sanctum | Profil dan permission |
| PUT | `/api/v1/mobile/profile` | Sanctum | Nama/telepon/email personalia milik sendiri |
| GET | `/api/v1/mobile/menu` | Sanctum | Menu dari permission user, bukan hardcode role |
| GET | `/api/v1/mobile/dashboard` | Sanctum + permission data | Ringkasan per role |
| GET | `/api/v1/mobile/school-profile` | Sanctum | Nama, NPSN, alamat, tahun ajaran/semester aktif |
| GET | `/api/v1/mobile/academic-years` | Sanctum | Daftar tahun ajaran |
| GET | `/api/v1/mobile/academic-years/{academicYear}/semesters` | Sanctum | Semester per tahun |
| GET | `/api/v1/mobile/periods/active` | Sanctum | Tahun ajaran/semester aktif |
| GET | `/api/v1/mobile/students` | `students.view` | Pencarian `q`, filter `classroom_id`/`status`/`academic_year_id`, sort, pagination |
| GET | `/api/v1/mobile/students/{id}` | `students.view` | Detail; NIK/alamat/telepon hanya dengan `students.view-sensitive` |
| POST | `/api/v1/mobile/students` | `students.create` | Validasi dan unique NISN |
| PUT | `/api/v1/mobile/students/{id}` | `students.update` | Perbarui data |
| PATCH | `/api/v1/mobile/students/{id}/status` | `students.change-status` | Aktif/nonaktif/lulus/keluar |
| GET | `/api/v1/mobile/classes` | `classrooms.view` | Filter tahun ajaran/grade level, pagination, `student_count` |
| GET | `/api/v1/mobile/classes/{id}` | `classrooms.view` | Detail dan anggota |
| POST | `/api/v1/mobile/classes` | `classrooms.create` | Tambah rombel |
| PUT | `/api/v1/mobile/classes/{id}` | `classrooms.update` | Perbarui rombel |
| POST | `/api/v1/mobile/classes/{id}/members` | `classrooms.manage-students` | Tambah/update anggota (upsert, `joined_at` terisi) |
| DELETE | `/api/v1/mobile/classes/{id}/members/{studentId}` | `classrooms.manage-students` | Keluarkan anggota |
| GET | `/api/v1/mobile/attendance` | `academic-attendance.view` | Filter siswa/kelas/tanggal/status, pagination |
| POST | `/api/v1/mobile/attendance` | `academic-attendance.manage` | Catat/perbarui absensi per siswa+tanggal (idempoten) |
| POST | `/api/v1/mobile/attendance/scan` | `academic-attendance.manage` | Scan RFID, upsert, normalisasi UID |
| GET | `/api/v1/mobile/grades` | `academic-grades.view` | Filter siswa/kelas/mata pelajaran/semester, pagination |
| POST | `/api/v1/mobile/grades` | `academic-grades.manage` | Simpan banyak nilai per siswa/mata pelajaran (upsert) |

### Portal orang tua (12 route)

| Method | Path | Permission | Catatan |
| --- | --- | --- | --- |
| GET | `/api/v1/mobile/parent/children` | `parent.children.view` | Anak terhubung, filter `q`/`academic_year_id`, pagination |
| GET | `/api/v1/mobile/parent/children/{id}` | `parent.children.view` | Detail anak, rombel, wali kelas, absensi hari ini, ringkasan keuangan |
| GET | `/api/v1/mobile/parent/children/{id}/schedule` | `parent.schedule.view` | Jadwal aktif, current/next hari ini, filter `day`/`subject_id`, pagination |
| GET | `/api/v1/mobile/parent/children/{id}/attendances` | `parent.attendance.view` | Filter tanggal/status, ringkasan status, pagination |
| POST | `/api/v1/mobile/parent/children/{id}/leave-requests` | `parent.leave.create` | Ajukan izin siswa via `StudentLeaveService`; overlap dengan pending/approved ditolak 422; rate limit 10/menit |
| GET | `/api/v1/mobile/parent/children/{id}/leave-requests` | `parent.leave.view` | Riwayat izin milik orang tua + anak, filter status/tanggal |
| GET | `/api/v1/mobile/parent/children/{id}/invoices` | `parent.finance.view` | Tagihan SPP, filter status/tanggal jatuh tempo, pagination |
| GET | `/api/v1/mobile/parent/children/{id}/invoices/{invoiceId}` | `parent.finance.view` | Detail tagihan + item |
| GET | `/api/v1/mobile/parent/children/{id}/payments` | `parent.finance.view` | Riwayat pembayaran, filter metode/status/tanggal; tidak memuat `bank_reference`/metadata |
| GET | `/api/v1/mobile/parent/children/{id}/payments/{paymentId}/receipt` | `parent.finance.view` | PDF tanda terima via `PaymentReceiptService`; kepemilikan dan permission diperiksa |
| GET | `/api/v1/mobile/parent/children/{id}/consultation` | `parent.consultation.use` | Riwayat pesan dengan wali kelas, tandai baca, filter `after` |
| POST | `/api/v1/mobile/parent/children/{id}/consultation` | `parent.consultation.use` | Kirim pesan via `ConsultationService`; duplikat dalam 2 menit mengembalikan 200 `duplicated: true`; rate limit 30/menit |

Catatan: pembayaran manual tidak diekspos ke orang tua. Inisiasi pembayaran memakai kanal BRI/QRIS/VA yang sudah ada; API menyediakan status tagihan/pembayaran dan unduhan tanda terima. Generate SPP dan proses keputusan izin tetap di sisi staf/admin, bukan endpoint orang tua.

### HRD/kepegawaian (36 route)

| Area | Endpoint | Permission | Catatan |
| --- | --- | --- | --- |
| Personalia | `GET /hrd/personnel`, `GET /hrd/personnel/{personnel}`, `GET /hrd/personnel/me` | `personnel.view` (list/detail); `me` untuk akun terhubung | Pencarian/filter `gender`, `employment_status`, `position`, `active`, `account`, sort; NIK/telepon/email/alamat/tanggal lahir hanya bila `personnel.view-sensitive`; data pribadi lain selalu disamarkan |
| Absensi pegawai | `GET /hrd/attendance`, `GET /hrd/attendance/today`, `GET /hrd/attendance/{attendance}`, `POST /hrd/attendance/challenge`, `POST /hrd/attendance/check-in`, `POST /hrd/attendance/check-out`, `POST /hrd/attendance/face-verify` | `personnel-attendance.view/view-all` untuk baca; `.../check` untuk check-in/out/face | Filter status/method/shift/tanggal/search, sort, pagination; check-in/out memakai challenge/nonce/device dan lokasi sesuai setting; duplikat challenge 409, check-in ganda 409, check-out tanpa check-in 409 |
| Perangkat | `GET /hrd/attendance-devices`, `GET /hrd/attendance-devices/mine`, `POST /hrd/attendance-devices`, `PATCH /hrd/attendance-devices/{device}/approve`, `PATCH /hrd/attendance-devices/{device}/revoke` | `register-device` untuk daftar milik sendiri/daftar; `manage-devices` untuk approve/revoke | Registrasi UUID sama idempotent; perangkat baru menunggu validasi sesuai setting; hash UUID/user agent tidak diekspos |
| Izin/cuti | `GET /hrd/leave`, `POST /hrd/leave`, `GET /hrd/leave/{leave}`, `POST /hrd/leave/{leave}/approve`, `.../reject`, `.../cancel` | `personnel-leave.view/view-all` baca, `request` ajukan, `approve` putuskan | Overlap pending/approved 422; approve mensinkronkan absensi via `LeaveService`; reject butuh alasan; cancel hanya pemilik pending |
| Payroll | `GET /hrd/payroll`, `POST /hrd/payroll`, `GET /hrd/payroll/{payroll}`, `GET /hrd/payroll/batches`, `POST /hrd/payroll/batches`, `GET /hrd/payroll/batches/{batch}`, `POST /hrd/payroll/batches/{batch}/approve`, `.../execute` | `personnel-payroll.view/view-own/create/approve/disburse` | Generate via `ProcessAttendancePayroll`; duplikat periode 422; batch memakai `PayrollPaymentBatchService`; pembuat batch tidak boleh menyetujui (403); eksekusi memakai `disburse`; snapshot bank tidak diekspos |
| Kasbon | `GET /hrd/cash-advance`, `POST /hrd/cash-advance`, `POST /hrd/cash-advance/{advance}/approve`, `.../reject`, `.../disburse`, `.../payment` | `personnel-cash-advance.view/view-own/request/approve/disburse/payment` | `Idempotency-Key` pada pengajuan; approve/reject/disable/cair sesuai service; pembayaran menyiapkan sisa; data bank tidak diekspos |
| Laporan HRD | `GET /hrd/reports` | `personnel-attendance.report` atau `personnel-payroll.report` | Ringkasan absensi/payroll/izin/kasbon, rekap per personalia, daftar absensi paginasi; filter tanggal |

Catatan implementasi: `EnsureUserHasPermission` mendefinisikan notasi `|` sebagai OR agar pola `permission:a|b` pada route web/mobile konsisten. `AttendanceSecurityService::sessionHash` memakai fallback per agent/IP saat request API tidak memakai session store, sehingga challenge/absensi mobile tetap bekerja tanpa session. Payroll dan kasbon tetap memakai service existing; audit/activity log tertulis oleh service/controller.

### Keuangan/SPP/BRI (20 route)

| Area | Endpoint | Permission | Catatan |
| --- | --- | --- | --- |
| Jenis tagihan | `GET /finance/fee-types`, `POST /finance/fee-types`, `GET /finance/fee-types/{feeType}`, `PUT /finance/fee-types/{feeType}`, `PATCH /finance/fee-types/{feeType}/toggle` | `finance.fee-type.manage` | Pencarian/sort/pagination; create/update/toggle dengan validasi kode unik; aktivasi/nonaktifan; tanpa data sensitif |
| SPP | `GET|POST /finance/spp/preview`, `POST /finance/spp/generate` | `finance.invoice.create` | Pratinjau dry-run tidak menulis; generate via `SppGenerationService`; duplikat per siswa/periode dilewati; `Idempotency-Key` mengembalikan hasil cache |
| Tagihan siswa | `GET /finance/invoices`, `GET /finance/invoices/{invoice}` | `finance.invoice.view` | Filter tahun/semester/status/siswa/kelas/jenis tagihan/bulan/tanggal/search, sort, pagination; detail memuat item/payments; tanpa NIS/NISN/alamat/telepon |
| Pembayaran | `GET /finance/payments`, `GET /finance/payments/{payment}`, `POST /finance/payments` | `finance.payment.view` baca; `finance.payment.create-manual` untuk create | Filter metode/status/sumber/siswa/invoice/kelas/tahun/semester/tanggal/search, sort, pagination; catat manual via `PaymentService`; nominal > sisa tagihan 422; `Idempotency-Key`/referensi bank idempotent; status invoice dihitung ulang |
| Rekonsiliasi BRI | `GET /finance/bri/reconciliation`, `GET|POST /finance/bri/reconciliation/{transaction}`, `POST /finance/bri/reconciliation` (dengan `transaction_id`) | `finance.bri.reconcile` | Filter status/jenis/provider/tanggal/search, sort, pagination; detail memotong nomor VA; reconcile via `BriReconciliationService`; transaksi sudah matched tidak membuat pembayaran ganda; nominal melebihi sisa 422 |
| Laporan keuangan | `GET /finance/reports`, `GET /finance/reports/export`, `GET /finance/reports/export/csv` | `finance.report.view` | Ringkasan tagihan/pembayaran per metode/sumber/bulan, top siswa, filter tanggal/bulan/student/kelas/tahun/semester/jenis/search; CSV relevan tanpa `raw_payload`/token/metadata bank |

Catatan keuangan: `POST /api/bri/snap-bi/briva/payment` dan `/api/briva/snap-bi/qris/payment` tetap di rute callback existing tanpa perubahan kontrak; test callback memakai fixture/mock lokal dan `withoutMiddleware` verifikasi tanda tangan, sehingga masih perlu uji di layanan BRI nyata. Generate SPP, pembayaran, rekonsiliasi, dan status tagihan memakai service/action existing; controller tidak menulis ulang rumus keuangan. `Money::compare` menggantikan pemanggilan `bccomp` agar aman tanpa ekstensi bcmath di lingkungan runtime. Export CSV hanya data laporan keuangan, bukan export lintas modul.

## 6. Format respons dan error

- Sukses: `{"message": "...", "data": ...}`; daftar: `data` berisi array dan `meta` berisi `pagination` (`current_page`, `per_page`, `total`, `last_page`, `from`, `to`).
- Validasi gagal: 422, `code: VALIDATION_ERROR`, `errors` berisi field pesan.
- Tanpa auth: 401 `UNAUTHENTICATED`. Tidak punya izin: 403 `FORBIDDEN`.
- Akun nonaktif: 403 (middleware `EnsureMobileActive`).
- Token Sanctum berlaku 7 hari. `refresh` mengeluarkan token baru dan mencabut token lama. Ganti password mencabut token lain. Logout hanya token saat ini; logout-all semua token.

## 7. Perubahan dependency dan migration

- Menambahkan `laravel/sanctum:^4.0` di `composer.json`; migration
  `2027_01_01_012144_create_personal_access_tokens_table` (Sanctum).
- `barryvdh/laravel-dompdf` tetap di `composer.json` dan kini ada di lock beserta dependensinya (`dompdf/dompdf`, `masterminds/html5`, `sabberworm/php-css-parser`, `dompdf/php-font-lib`).
- Perubahan lain di lock: patch/minor Symfony (`console`, `string`, polyfill) karena resolusi ulang; tidak ada perubahan framework Laravel/Livewire/Permission. `composer audit` melaporkan 122 temuan kerentanan pada 19 paket; ini dilaporkan, tidak diubah di checkpoint ini.
- Migration PMBM yang sudah ada diperbaiki hanya dengan guard `Schema::hasTable`/`hasColumn` dan penggantian `isEmpty()` pada `count()`, agar aman diulang pada database yang sudah ter-migrate. Migration yang sudah berjalan tidak diubah secara skema.
- `phpunit.mysql.xml` tidak di-commit; gunakan `phpunit.mysql.xml.example` yang tidak memuat password/secret.

## 8. Blocker dan batas uji

- Kredensial BRI production, perangkat RFID fisik, dan layanan face recognition production tidak teruji; test hanya memakai mock/database.
- Test mobile: 47 test / 420 assertion lulus (8 auth + 9 akademik + 10 portal orang tua + 11 HRD + 9 keuangan). Full suite: 445 test, 2254 assertion, 28 error, 29 failure, 3 skipped, 2 risky; himpunan kegagalan baru kosong dan identik dengan checkpoint HRD (57 kegagalan/error lama, 0 baru).
- SPMB, akademik lanjutan, website, email/notifikasi, export lintas modul, RFID/face mobile, audit, dan pengaturan aplikasi belum punya endpoint; matriks ini menandai statusnya agar tidak diklaim selesai. Callback BRI/QRIS/BRIVA diuji dengan fixture/mock lokal, bukan layanan BRI production.
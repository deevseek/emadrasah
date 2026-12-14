<?php

return [
    [
        'label' => 'Beranda',
        'items' => [
            [
                'label' => 'Dashboard',
                'route' => 'dashboard',
                'active' => 'dashboard',
                'permission' => 'dashboard.view',
                'icon' => 'dashboard',
            ],
        ],
    ],
    [
        'label' => 'Data Madrasah',
        'items' => [
            ['label' => 'Profil Madrasah', 'route' => 'school-profile.show', 'active' => 'school-profile.*', 'permission' => 'school-profile.view', 'icon' => 'school'],
            ['label' => 'Tahun Ajaran & Semester', 'route' => 'academic-periods.index', 'active' => 'academic-periods.*', 'permission' => 'academic-periods.view', 'icon' => 'calendar'],
        ],
    ],
    ['label'=>'HRD / Kepegawaian','items'=>[
        ['label'=>'Dashboard HRD','route'=>'hrd.dashboard','active'=>'hrd.dashboard','permission'=>'hrd.dashboard.view','icon'=>'dashboard'],
        ['label'=>'Data Personalia','route'=>'personnel.index','active'=>'personnel.*','permission'=>'personnel.view','icon'=>'personnel'],
        ['label'=>'Absensi Pegawai','route'=>'hrd.attendance.index','active'=>'hrd.attendance.index','permission'=>'personnel-attendance.view-all','icon'=>'calendar'],
        ['label'=>'Absensi Saya','route'=>'hrd.attendance.mine','active'=>'hrd.attendance.mine','permission'=>'personnel-attendance.check','icon'=>'calendar'],
        ['label'=>'Perangkat Saya','route'=>'hrd.attendance-devices.mine','active'=>'hrd.attendance-devices.mine','permission'=>'personnel-attendance.register-device','icon'=>'filter'],
        ['label'=>'Validasi Perangkat','route'=>'hrd.attendance-devices.index','active'=>'hrd.attendance-devices.index','permission'=>'personnel-attendance.manage-devices','icon'=>'filter'],
        ['label'=>'Izin & Cuti','route'=>'hrd.leave.index','active'=>'hrd.leave.*','permission'=>'personnel-leave.view','icon'=>'document'],
        ['label'=>'Payroll & Gaji','route'=>'hrd.payroll.index','active'=>'hrd.payroll.*','permission_any'=>['personnel-payroll.view','personnel-payroll.view-own'],'icon'=>'document'],
        ['label'=>'Kasbon Pegawai','route'=>'hrd.cash-advance.index','active'=>'hrd.cash-advance.*','permission_any'=>['personnel-cash-advance.view','personnel-cash-advance.view-own'],'icon'=>'document'],
        ['label'=>'Laporan HRD','route'=>'hrd.reports.index','active'=>'hrd.reports.*','permission'=>'personnel-attendance.report','icon'=>'document'],
    ]],
    [
        'label' => 'Kesiswaan',
        'items' => [
            ['label' => 'Data Siswa', 'route' => 'students.index', 'active' => 'students.*', 'permission' => 'students.view', 'icon' => 'students'],
            ['label' => 'Kelas & Rombel', 'route' => 'classrooms.index', 'active' => 'classrooms.*', 'permission_any' => ['classrooms.view', 'classrooms.view-own'], 'icon' => 'classrooms'],
        ],
    ],
    [
        'label' => 'Akun & Akses',
        'items' => [
            ['label' => 'Pengguna', 'route' => 'users.index', 'active' => 'users.*', 'permission' => 'users.view', 'icon' => 'users'],
            ['label' => 'Role & Hak Akses', 'route' => 'roles.index', 'active' => 'roles.*', 'permission' => 'roles.view', 'icon' => 'roles'],
        ],
    ],
    ['label'=>'Akademik','items'=>[
        ['label'=>'Absensi Siswa','route'=>'academic.attendance.index','active'=>'academic.attendance.*','permission'=>'academic-attendance.view','icon'=>'calendar'],
        ['label'=>'Mata Pelajaran','route'=>'academic.subjects.index','active'=>'academic.subjects.*','permission'=>'academic-subjects.view','icon'=>'document'],
        ['label'=>'Daftar Nilai','route'=>'academic.grades.index','active'=>'academic.grades.*','permission'=>'academic-grades.view','icon'=>'academic'],
        ['label'=>'Jurnal Mengajar','route'=>'academic.teaching-journals.index','active'=>'academic.teaching-journals.*','permission'=>'teaching-journals.view','icon'=>'academic'],
        ['label'=>'Laporan Akademik','route'=>'academic.reports.index','active'=>'academic.reports.*','permission'=>'academic-reports.view','icon'=>'document'],
        ['label'=>'Konsultasi Orang Tua','route'=>'consultations.index','active'=>'consultations.*','permission'=>'consultations.reply','icon'=>'users'],
    ]],
    ['label'=>'Portal Orang Tua','items'=>[
        ['label'=>'Dashboard','route'=>'parent.dashboard','active'=>'parent.dashboard','permission'=>'parent.dashboard.view','icon'=>'dashboard'],
        ['label'=>'Anak Saya','route'=>'parent.children','active'=>'parent.children','permission'=>'parent.children.view','icon'=>'students'],
        ['label'=>'Jadwal & Kegiatan','route'=>'parent.schedule','active'=>'parent.schedule','permission'=>'parent.schedule.view','icon'=>'calendar'],
        ['label'=>'Absensi & Izin','route'=>'parent.attendance','active'=>'parent.attendance','permission'=>'parent.attendance.view','icon'=>'document'],
        ['label'=>'SPP & Pembayaran','route'=>'parent.finance','active'=>'parent.finance','permission'=>'parent.finance.view','icon'=>'document'],
        ['label'=>'Konsultasi Wali Kelas','route'=>'parent.consultation.show','active'=>'parent.consultation.*','permission'=>'parent.consultation.use','icon'=>'users'],
        ['label'=>'Profil','route'=>'parent.profile','active'=>'parent.profile','permission'=>'parent.dashboard.view','icon'=>'users'],
    ]],
    ['label'=>'SPMB','items'=>[
        ['label'=>'Dashboard SPMB','route'=>'pmbm.admin.dashboard','active'=>'pmbm.admin.dashboard','permission'=>'pmbm.dashboard.view','icon'=>'dashboard'],
        ['label'=>'Pendaftar','route'=>'pmbm.admin.index','active'=>'pmbm.admin.index|pmbm.admin.show','permission'=>'pmbm.applicant.view','icon'=>'students'],
        ['label'=>'Pendaftaran Offline','route'=>'pmbm.admin.create','active'=>'pmbm.admin.create','permission'=>'pmbm.applicant.create','icon'=>'document'],
        ['label'=>'Laporan','route'=>'pmbm.admin.report.index','active'=>'pmbm.admin.report.*','permission'=>'pmbm.report.view','icon'=>'filter'],
        ['label'=>'Pengaturan Penerimaan','route'=>'pmbm.admin.settings.edit','active'=>'pmbm.admin.settings.*','permission'=>'pmbm.settings.view','icon'=>'settings'],
    ]],
    ['label'=>'Keuangan','items'=>[
        ['label'=>'Dashboard Keuangan','route'=>'finance.dashboard','active'=>'finance.dashboard','permission'=>'finance.dashboard.view','icon'=>'dashboard'],
        ['label'=>'Jenis Tagihan','route'=>'finance.fee-types.index','active'=>'finance.fee-types.*','permission'=>'finance.fee-type.manage','icon'=>'document'],
        ['label'=>'Tagihan Siswa','route'=>'finance.invoices.index','active'=>'finance.invoices.*','permission'=>'finance.invoice.view','icon'=>'document'],
        ['label'=>'Generate SPP Bulanan','route'=>'finance.spp.create','active'=>'finance.spp.*','permission'=>'finance.invoice.create','icon'=>'calendar'],
        ['label'=>'Pembayaran Siswa','route'=>'finance.payments.index','active'=>'finance.payments.*','permission'=>'finance.payment.view','icon'=>'document'],
        ['label'=>'Rekonsiliasi BRI','route'=>'finance.bri.reconciliation','active'=>'finance.bri.*','permission'=>'finance.bri.reconcile','icon'=>'filter'],
        ['label'=>'Laporan Keuangan Siswa','route'=>'finance.reports.index','active'=>'finance.reports.*','permission'=>'finance.report.view','icon'=>'document'],
    ]],
    ['label'=>'Pelayanan','items'=>[
        ['label'=>'Email','route'=>'email-service.index','active'=>'email-service.*','permission'=>'email-service.view','icon'=>'document'],
    ]],
    ['label'=>'Website','items'=>[
        ['label'=>'Kelola Website','route'=>'website.index','active'=>'website.*','permission'=>'website.dashboard.view','icon'=>'school'],
    ]],
    [
        'label' => 'Aplikasi Eksternal',
        'roles' => ['operator', 'kepala-madrasah', 'super-admin'],
        'items' => [
            ['label' => 'EMIS 4.0', 'url' => 'https://emis.kemenag.go.id/login', 'external' => true, 'icon' => 'school'],
            ['label' => 'EMISGTK', 'url' => 'https://emisgtk.kemenag.go.id/login', 'external' => true, 'icon' => 'school'],
            ['label' => 'SDM DATA', 'url' => 'https://sdm.data.kemendikdasmen.go.id/', 'external' => true, 'icon' => 'school'],
            ['label' => 'PD DATA', 'url' => 'https://pd.data.kemendikdasmen.go.id/', 'external' => true, 'icon' => 'school'],
            ['label' => 'VERVALPD', 'url' => 'https://vervalpd.data.kemendikdasmen.go.id/', 'external' => true, 'icon' => 'school'],
            ['label' => 'VERVALPTK', 'url' => 'https://vervalptk.data.kemendikdasmen.go.id/', 'external' => true, 'icon' => 'school'],
            ['label' => 'VERVALSP', 'url' => 'https://vervalsp.data.kemendikdasmen.go.id/', 'external' => true, 'icon' => 'school'],
            ['label' => 'PENCARIAN NISN', 'url' => 'https://nisn.data.kemendikdasmen.go.id/', 'external' => true, 'icon' => 'school'],
            ['label' => 'PDUM', 'url' => 'https://pdum.kemenag.go.id/', 'external' => true, 'icon' => 'school'],
            ['label' => 'PORTAL DATA INDUK IJAZAH', 'url' => 'https://ijazah.pendidikan.go.id/', 'external' => true, 'icon' => 'school'],
            ['label' => 'MANAJEMEN IJAZAH', 'url' => 'https://ijazah.data.kemendikdasmen.go.id/manajemen/#/sign-in?redirectURL=%2Fberanda', 'external' => true, 'icon' => 'school'],
            ['label' => 'EDM', 'url' => 'https://edm-fe.erkam-v2.kemenag.go.id/login', 'external' => true, 'icon' => 'school'],
            ['label' => 'ERKAM', 'url' => 'https://frontend.erkam-v2.kemenag.go.id/login', 'external' => true, 'icon' => 'school'],
            ['label' => 'BIO AN', 'url' => 'https://bioportal.kemendikdasmen.go.id/', 'external' => true, 'icon' => 'school'],
            ['label' => 'AN', 'url' => 'https://anbk.kemendikdasmen.go.id/', 'external' => true, 'icon' => 'school'],
            ['label' => 'TKA', 'url' => 'https://tka.kemendikdasmen.go.id/', 'external' => true, 'icon' => 'school'],
            ['label' => 'PIP MADRASAH', 'url' => 'https://pipmadrasah.kemenag.go.id/', 'external' => true, 'icon' => 'school'],
            ['label' => 'PIP KEMENDIKDASMEN', 'url' => 'https://pip.kemendikdasmen.go.id/home_v1', 'external' => true, 'icon' => 'school'],
            ['label' => 'SEKOLAH KITA', 'url' => 'https://sekolah.data.kemendikdasmen.go.id/', 'external' => true, 'icon' => 'school'],
            ['label' => 'SPMB ADMIN', 'url' => 'https://adminspmb.demakkab.go.id/login', 'external' => true, 'icon' => 'school'],
            ['label' => 'SPMB AKUN', 'url' => 'https://spmb.demakkab.go.id/', 'external' => true, 'icon' => 'school'],
        ],
    ],
    ['label'=>'Pengaturan','items'=>[
        ['label'=>'Perangkat RFID','route'=>'rfid-devices.index','active'=>'rfid-devices.*','permission'=>'rfid-device.manage','icon'=>'filter'],
        ['label'=>'Pengaturan Aplikasi','route'=>'application-settings.edit','active'=>'application-settings.*','permission_any'=>['application-settings.view','hrd-settings.view','finance.bri.configure'],'icon'=>'filter'],
    ]],
];

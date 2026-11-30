<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Role;
use App\Models\User;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class AccessControlSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $roles = [
            'super-admin' => ['Super Admin', 'Memiliki seluruh akses aplikasi dan terlindungi oleh sistem.', []],
            'hrd' => ['HRD', 'Mengelola operasional kepegawaian madrasah.', ['personnel-face.view','personnel-face.enroll','personnel-face.replace','personnel-face.delete','dashboard.view','personnel.view','personnel.create','personnel.update','personnel.activate','personnel.manage-account','personnel.view-sensitive','personnel.import','personnel.export','hrd.dashboard.view','personnel-attendance.view','personnel-attendance.view-all','personnel-attendance.check','personnel-attendance.manage','personnel-attendance.approve-late','personnel-attendance.report','personnel-leave.view','personnel-leave.view-all','personnel-leave.request','personnel-leave.approve','personnel-leave.manage','personnel-payroll.view','personnel-payroll.view-own','personnel-payroll.create','personnel-payroll.update','personnel-payroll.delete','personnel-payroll.process','personnel-payroll.print','personnel-payroll.report','personnel-cash-advance.view','personnel-cash-advance.view-own','personnel-cash-advance.request','personnel-cash-advance.create','personnel-cash-advance.approve','personnel-cash-advance.disburse','personnel-cash-advance.payment','personnel-cash-advance.report','hrd-settings.view','hrd-settings.update','application-settings.view','application-settings.update']],
            'kepala-madrasah' => ['Kepala Madrasah', 'Memantau data utama madrasah, periode akademik, personalia, pengguna, dan hak akses.', ['email-service.view','email-service.send','hrd.dashboard.view','personnel-attendance.report','personnel-leave.view','personnel-leave.view-all','personnel-leave.approve','personnel-cash-advance.report','academic-subjects.view', 'teaching-journals.view', 'teaching-journals.view-all', 'academic-attendance.view', 'academic-grades.view', 'academic-reports.view', 'academic-reports.export', 'dashboard.view', 'school-profile.view', 'academic-periods.view', 'personnel.view', 'personnel.view-sensitive', 'personnel.export', 'students.view', 'students.view-sensitive', 'students.export', 'classrooms.view', 'users.view', 'users.update', 'users.assign-role', 'roles.view','pmbm.dashboard.view','pmbm.applicant.view','pmbm.applicant.view-sensitive','pmbm.document.view','pmbm.fitting.view','pmbm.interview.view','pmbm.observation.view','pmbm.decision.view','pmbm.decision.approve','pmbm.payment.view','pmbm.document-output.view','pmbm.document-output.generate','pmbm.document-output.download','pmbm.enrollment.view','pmbm.report.view','pmbm.report.export','pmbm.settings.view']],
            'operator' => ['Operator', 'Mengelola data operasional, akun, periode akademik, dan personalia madrasah.', ['email-service.view','email-service.send','personnel-attendance.manage-devices', 'rfid-device.manage', 'rfid-card.view', 'rfid-card.issue', 'rfid-card.replace', 'rfid-card.disable', 'rfid-writer.use', 'academic-subjects.view', 'academic-subjects.manage', 'teaching-journals.view', 'teaching-journals.manage', 'teaching-journals.view-all', 'academic-attendance.view', 'academic-attendance.manage', 'academic-grades.view', 'academic-grades.manage', 'academic-reports.view', 'academic-reports.export', 'dashboard.view', 'school-profile.view', 'school-profile.update', 'school-profile.update-logo', 'school-profile.update-leader', 'academic-periods.view', 'academic-periods.create', 'academic-periods.update', 'academic-periods.activate', 'personnel.view', 'personnel.create', 'personnel.update', 'personnel.activate', 'personnel.manage-account', 'personnel.view-sensitive', 'personnel.import', 'personnel.export', 'students.view', 'students.create', 'students.update', 'students.change-status', 'students.view-sensitive', 'students.import', 'students.export', 'classrooms.view', 'classrooms.create', 'classrooms.update', 'classrooms.activate', 'classrooms.assign-homeroom', 'classrooms.manage-students', 'classrooms.map-legacy', 'classrooms.copy-structure', 'classrooms.promote', 'users.view', 'users.create', 'users.update', 'users.activate', 'users.reset-password', 'users.assign-role', 'roles.view','pmbm.dashboard.view','pmbm.applicant.view','pmbm.applicant.create','pmbm.applicant.update','pmbm.applicant.view-sensitive','pmbm.document.view','pmbm.document.verify','pmbm.document.request-revision','pmbm.fitting.view','pmbm.fitting.manage','pmbm.interview.view','pmbm.interview.manage','pmbm.observation.view','pmbm.observation.manage','pmbm.decision.view','pmbm.payment.view','pmbm.document-output.view','pmbm.document-output.generate','pmbm.document-output.download','pmbm.enrollment.view','pmbm.enrollment.convert','pmbm.report.view','pmbm.report.export','pmbm.settings.view','pmbm.settings.update']],
            'petugas-email' => ['Petugas Email', 'Membuat, mengirim, dan memantau email pelayanan madrasah.', ['dashboard.view', 'email-service.view', 'email-service.send']],
            'orang-tua' => ['Orang Tua / Wali Murid', 'Mengakses data anak yang terhubung secara terotorisasi.', ['parent.dashboard.view','parent.children.view','parent.schedule.view','parent.attendance.view','parent.leave.create','parent.leave.view','parent.finance.view','parent.consultation.use']],
            'bendahara' => ['Bendahara', 'Mengelola keuangan siswa dan rekonsiliasi.', ['finance.dashboard.view','finance.fee-type.manage','finance.invoice.view','finance.invoice.create','finance.invoice.update','finance.invoice.cancel','finance.payment.view','finance.payment.create-manual','finance.payment.reconcile','finance.report.view','finance.bri.configure','finance.bri.reconcile','pmbm.dashboard.view','pmbm.applicant.view','pmbm.payment.view','pmbm.payment.manage','pmbm.document-output.view','pmbm.report.view','personnel-payroll.view','personnel-payroll.approve','personnel-payroll.disburse','personnel-payroll.reconcile']],
            'guru' => ['Guru', 'Mengakses layanan dasar yang disediakan untuk guru.', ['consultations.reply', 'personnel-attendance.view','personnel-attendance.check','personnel-attendance.register-device','personnel-leave.view','personnel-leave.request','personnel-payroll.view-own','personnel-payroll.print','personnel-cash-advance.view-own','personnel-cash-advance.request','academic-subjects.view', 'teaching-journals.view', 'teaching-journals.manage', 'academic-attendance.view', 'academic-attendance.manage', 'academic-grades.view', 'academic-grades.manage', 'academic-reports.view', 'dashboard.view', 'school-profile.view', 'academic-periods.view', 'students.view', 'students.photo.manage', 'classrooms.view-own']],
            'panitia-pmbm' => ['Panitia SPMB', 'Mengelola proses Sistem Penerimaan Murid Baru mulai dari pendaftaran, verifikasi, fitting, wawancara, observasi, dan administrasi penerimaan sesuai kewenangan.', ['pmbm.dashboard.view','pmbm.applicant.view','pmbm.applicant.create','pmbm.applicant.update','pmbm.applicant.view-sensitive','pmbm.document.view','pmbm.document.verify','pmbm.document.request-revision','pmbm.fitting.view','pmbm.fitting.manage','pmbm.interview.view','pmbm.interview.manage','pmbm.observation.view','pmbm.observation.manage','pmbm.decision.view','pmbm.decision.manage','pmbm.payment.view','pmbm.document-output.view','pmbm.document-output.generate','pmbm.document-output.download','pmbm.enrollment.view','pmbm.report.view']],
            'tukang-sapu' => ['Petugas Kebersihan', 'Mengakses layanan mandiri kepegawaian untuk petugas kebersihan.', ['dashboard.view', 'school-profile.view', 'personnel-attendance.view', 'personnel-attendance.check', 'personnel-attendance.register-device', 'personnel-leave.view', 'personnel-leave.request', 'personnel-payroll.view-own', 'personnel-payroll.print', 'personnel-cash-advance.view-own', 'personnel-cash-advance.request']],
            'panitia-pmbm' => ['Panitia PMBM', 'Mengelola proses Penerimaan Murid Baru Madrasah mulai dari pendaftaran, verifikasi, fitting, wawancara, observasi, dan administrasi penerimaan sesuai kewenangan.', ['pmbm.dashboard.view', 'pmbm.applicant.view', 'pmbm.applicant.create', 'pmbm.applicant.update', 'pmbm.applicant.view-sensitive', 'pmbm.document.view', 'pmbm.document.verify', 'pmbm.document.request-revision', 'pmbm.fitting.view', 'pmbm.fitting.manage', 'pmbm.interview.view', 'pmbm.interview.manage', 'pmbm.observation.view', 'pmbm.observation.manage', 'pmbm.decision.view', 'pmbm.payment.view', 'pmbm.document-output.view', 'pmbm.document-output.generate', 'pmbm.document-output.download', 'pmbm.enrollment.view', 'pmbm.report.view']],
        ];

        $roles['kepala-madrasah'][2] = array_merge($roles['kepala-madrasah'][2], ['pmbm.dashboard.view', 'pmbm.applicant.view', 'pmbm.applicant.view-sensitive', 'pmbm.document.view', 'pmbm.fitting.view', 'pmbm.interview.view', 'pmbm.observation.view', 'pmbm.decision.view', 'pmbm.decision.manage', 'pmbm.decision.approve', 'pmbm.payment.view', 'pmbm.document-output.view', 'pmbm.document-output.generate', 'pmbm.document-output.download', 'pmbm.enrollment.view', 'pmbm.report.view', 'pmbm.report.export', 'pmbm.settings.view']);
        $roles['operator'][2] = array_merge($roles['operator'][2], ['pmbm.dashboard.view', 'pmbm.applicant.view', 'pmbm.applicant.create', 'pmbm.applicant.update', 'pmbm.applicant.view-sensitive', 'pmbm.document.view', 'pmbm.document.verify', 'pmbm.fitting.view', 'pmbm.fitting.manage', 'pmbm.interview.view', 'pmbm.interview.manage', 'pmbm.observation.view', 'pmbm.observation.manage', 'pmbm.decision.view', 'pmbm.payment.view', 'pmbm.document-output.view', 'pmbm.document-output.generate', 'pmbm.document-output.download', 'pmbm.enrollment.view', 'pmbm.enrollment.convert', 'pmbm.report.view', 'pmbm.report.export', 'pmbm.settings.view', 'pmbm.settings.update']);
        $roles['bendahara'][2] = array_merge($roles['bendahara'][2], ['pmbm.dashboard.view', 'pmbm.applicant.view', 'pmbm.payment.view', 'pmbm.report.view']);
        $roles['bendahara'][2] = array_merge($roles['bendahara'][2], ['pmbm.payment.record', 'pmbm.payment.verify']);
        $roles['panitia-pmbm'][2] = array_merge($roles['panitia-pmbm'][2], ['pmbm.payment.record', 'pmbm.payment.verify']);
        $roles['operator'][2] = array_merge($roles['operator'][2], ['pmbm.payment.record']);

        $configuredPermissions = collect(config('permissions'))
            ->flatMap(fn (array $group) => array_keys($group['permissions']));
        $defaultRolePermissions = collect($roles)
            ->flatMap(fn (array $role) => $role[2]);
        $permissions = $configuredPermissions
            ->merge($defaultRolePermissions)
            ->unique()
            ->mapWithKeys(fn (string $name) => [$name => Permission::findOrCreate($name, 'web')]);
        $roles['super-admin'][2] = $permissions->keys()->all();

        foreach ($roles as $slug => [$label, $description, $grants]) {
            $isNew = ! Role::query()->where('name', $slug)->where('guard_name', 'web')->exists();
            $role = Role::findOrCreate($slug, 'web');
            $role->update(['display_name' => $label, 'description' => $description, 'is_system' => true]);
            $slug === 'super-admin' ? $role->syncPermissions($grants) : $role->givePermissionTo($grants);
            if ($isNew && $slug === 'kepala-madrasah') activity('akses')->performedOn($role)->log('Membuat role sistem Kepala Madrasah.');
        }

        $password = (string) env('SEED_ADMIN_PASSWORD', '');
        $email = strtolower((string) env('SEED_ADMIN_EMAIL', 'admin@example.test'));
        $attributes = [
            'name' => (string) env('SEED_ADMIN_NAME', 'Administrator'),
            'username' => strtolower((string) env('SEED_ADMIN_USERNAME', 'administrator')),
            'is_active' => true,
            'must_change_password' => false,
        ];

        if ($password === '' && app()->environment('production')) {
            $user = User::query()->where('email', $email)->first();

            if ($user === null) {
                $this->command?->warn('Akun super admin tidak dibuat karena SEED_ADMIN_PASSWORD belum diisi.');
                app(PermissionRegistrar::class)->forgetCachedPermissions();

                return;
            }

            $user->update($attributes);
        } else {
            $user = User::query()->updateOrCreate(['email' => $email], [
                ...$attributes,
                'password' => Hash::make($password ?: 'password'),
            ]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $user->syncRoles([Role::query()->where('name', 'super-admin')->firstOrFail()]);
    }
}

<?php

declare(strict_types=1);

namespace App\Services\Mobile;

use App\Models\User;

class MenuService
{
    /**
     * Bangun menu dan navigasi dari permission pengguna, bukan dari role hardcoded.
     *
     * @return array<string, mixed>
     */
    public function menu(User $user): array
    {
        $modules = collect(config('permissions', []))
            ->map(fn (array $module, string $key): array => [
                'key' => $key,
                'label' => (string) ($module['label'] ?? $key),
                'category' => (string) ($module['category'] ?? 'Umum'),
                'permissions' => array_keys($module['permissions'] ?? []),
                'available' => collect(array_keys($module['permissions'] ?? []))->filter(fn (string $permission): bool => $user->can($permission))->isNotEmpty(),
            ])
            ->filter(fn (array $module): bool => $module['available'])
            ->values();

        return [
            'modules' => $modules,
            'navigation' => $this->navigation($user),
            'permissions' => $user->getAllPermissions()->pluck('name')->values()->all(),
        ];
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function navigation(User $user): array
    {
        $items = [];

        if ($user->can('parent.dashboard.view')) {
            $items[] = $this->item('home', 'Beranda', 'home', 'parent.dashboard.view', '/dashboard', 'orang-tua');
            $items[] = $this->item('children', 'Anak', 'users', 'parent.children.view', '/parent/children', 'orang-tua');
            $items[] = $this->item('finance', 'SPP', 'wallet', 'parent.finance.view', '/parent/finance', 'orang-tua');
            $items[] = $this->item('messages', 'Pesan', 'chat', 'parent.consultation.use', '/parent/consultation', 'orang-tua');
        }

        if ($user->can('dashboard.view') && ! $user->can('parent.dashboard.view')) {
            $items[] = $this->item('home', 'Beranda', 'home', 'dashboard.view', '/dashboard', 'umum');
            if ($user->can('classrooms.view-own') || $user->can('classrooms.view')) {
                $items[] = $this->item('classes', 'Kelas/Jadwal', 'calendar', 'classrooms.view-own', '/classes', 'guru');
            }
            if ($user->can('academic-attendance.view')) {
                $items[] = $this->item('attendance', 'Absensi', 'check-circle', 'academic-attendance.view', '/attendance', 'guru');
            }
            if ($user->can('consultations.reply') || $user->can('parent.consultation.use')) {
                $items[] = $this->item('messages', 'Pesan', 'chat', 'consultations.reply', '/consultations', 'umum');
            }
            if ($user->can('personnel.view') || $user->can('personnel-attendance.view-all')) {
                $items[] = $this->item('personnel', 'Personalia', 'users', 'personnel.view', '/personnel', 'admin');
            }
            if ($user->can('personnel-leave.view-all') || $user->can('personnel-leave.approve')) {
                $items[] = $this->item('leaves', 'Izin & Cuti', 'calendar-off', 'personnel-leave.view-all', '/personnel/leaves', 'admin');
            }
            if ($user->can('personnel-payroll.view')) {
                $items[] = $this->item('payroll', 'Payroll', 'bank-note', 'personnel-payroll.view', '/personnel/payroll', 'admin');
            }
            if ($user->can('finance.dashboard.view') || $user->can('finance.invoice.view')) {
                $items[] = $this->item('finance', 'Keuangan', 'wallet', 'finance.dashboard.view', '/finance', 'admin');
            }
            if ($user->can('pmbm.dashboard.view')) {
                $items[] = $this->item('pmbm', 'SPMB', 'file-document', 'pmbm.dashboard.view', '/pmbm', 'admin');
            }
            if ($user->can('users.view') || $user->can('roles.view')) {
                $items[] = $this->item('system', 'Sistem', 'settings', 'users.view', '/system', 'admin');
            }
        }

        $items[] = $this->item('profile', 'Profil', 'person', '*', '/profile', 'umum');

        return $items;
    }

    /**
     * @return array<string, mixed>
     */
    private function item(string $key, string $label, string $icon, string $permission, string $endpoint, string $group): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'icon' => $icon,
            'group' => $group,
            'permission' => $permission,
            'endpoint' => $endpoint,
        ];
    }
}
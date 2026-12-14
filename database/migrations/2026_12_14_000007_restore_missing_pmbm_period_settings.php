<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('pmbm_settings')
            || ! Schema::hasColumn('pmbm_settings', 'academic_year_id')
            || ! Schema::hasTable('pmbm_periods')
            || ! Schema::hasColumn('pmbm_periods', 'academic_year_id')) {
            return;
        }

        foreach (DB::table('pmbm_settings')->orderBy('id')->get() as $setting) {
            $period = DB::table('pmbm_periods')
                ->where('academic_year_id', $setting->academic_year_id)
                ->first();

            if (! $period) {
                continue;
            }

            $updates = [];
            $this->copyWhenMissing($updates, $period, $setting, 'quota', 'quota_total');
            $this->copyWhenMissing($updates, $period, $setting, 'opens_at', 'registration_open_at', fn ($value) => $this->dateOnly($value));
            $this->copyWhenMissing($updates, $period, $setting, 'closes_at', 'registration_close_at', fn ($value) => $this->dateOnly($value));
            $legacyRequirements = $this->value($setting, 'admission_requirements')
                ?: $this->value($setting, 'registration_instructions');
            if (Schema::hasColumn('pmbm_periods', 'requirements')
                && in_array($this->value($period, 'requirements'), [null, ''], true)
                && $legacyRequirements) {
                $updates['requirements'] = $legacyRequirements;
            }
            $this->copyWhenMissing($updates, $period, $setting, 'payment_instructions', 'payment_instructions');

            $prefix = $this->value($setting, 'registration_prefix');
            if (Schema::hasColumn('pmbm_periods', 'number_prefix')
                && $prefix
                && in_array($this->value($period, 'number_prefix'), [null, '', 'PMBM-MIMNU'], true)) {
                $updates['number_prefix'] = $prefix;
            }

            $percent = $this->value($setting, 'minimum_initial_payment_percent');
            if (Schema::hasColumn('pmbm_periods', 'minimum_initial_payment_percent')
                && $percent !== null
                && in_array((float) $this->value($period, 'minimum_initial_payment_percent'), [0.0, 50.0], true)) {
                $updates['minimum_initial_payment_percent'] = $percent;
            }

            $phone = $this->value($setting, 'panitia_phone');
            $email = $this->value($setting, 'panitia_email');
            $location = $this->value($setting, 'location');
            $contact = implode("\n", array_filter([
                $phone ? 'Telepon: '.$phone : null,
                $email ? 'Email: '.$email : null,
                $location ? 'Lokasi: '.$location : null,
            ]));
            if (Schema::hasColumn('pmbm_periods', 'contact')
                && trim((string) $this->value($period, 'contact', '')) === ''
                && $contact !== '') {
                $updates['contact'] = $contact;
            }

            $legacyEnabled = (bool) $this->value($setting, 'enabled', true)
                && ((bool) $this->value($setting, 'online_registration_enabled', true)
                    || (bool) $this->value($setting, 'offline_registration_enabled', true));
            if (Schema::hasColumn('pmbm_periods', 'is_open')
                && ! (bool) $this->value($period, 'is_open')
                && $legacyEnabled) {
                $updates['is_open'] = true;
            }

            if ($updates !== []) {
                if (Schema::hasColumn('pmbm_periods', 'updated_at')) {
                    $updates['updated_at'] = now();
                }

                DB::table('pmbm_periods')->where('id', $period->id)->update($updates);
            }
        }
    }

    private function copyWhenMissing(array &$updates, object $period, object $setting, string $target, string $source, ?callable $transform = null): void
    {
        if (! Schema::hasColumn('pmbm_periods', $target)) {
            return;
        }

        $current = $this->value($period, $target);
        if ($current !== null && $current !== '') {
            return;
        }

        $value = $this->value($setting, $source);
        if ($value === null || $value === '') {
            return;
        }

        $updates[$target] = $transform ? $transform($value) : $value;
    }

    private function dateOnly(mixed $value): ?string
    {
        return $value ? substr((string) $value, 0, 10) : null;
    }

    private function value(object $row, string $column, mixed $default = null): mixed
    {
        return property_exists($row, $column) ? $row->{$column} : $default;
    }

    public function down(): void
    {
        // Do not erase restored production settings during rollback.
    }
};

<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        if (! Schema::hasTable('pmbm_periods')) {
            return;
        }

        $legacySettings = collect();
        if (Schema::hasTable('pmbm_settings') && Schema::hasColumn('pmbm_settings', 'academic_year_id')) {
            $legacySettings = DB::table('pmbm_settings')->orderBy('id')->get();

            foreach ($legacySettings as $setting) {
                $period = DB::table('pmbm_periods')
                    ->where('academic_year_id', $setting->academic_year_id)
                    ->first();

                if (! $period) {
                    $now = now();
                    $phone = $this->value($setting, 'panitia_phone');
                    $email = $this->value($setting, 'panitia_email');
                    $location = $this->value($setting, 'location');
                    $contact = implode("\n", array_filter([
                        $phone ? 'Telepon: '.$phone : null,
                        $email ? 'Email: '.$email : null,
                        $location ? 'Lokasi: '.$location : null,
                    ]));
                    $requirements = $this->value($setting, 'admission_requirements')
                        ?: $this->value($setting, 'registration_instructions');

                    $attributes = [
                        'academic_year_id' => $setting->academic_year_id,
                        'number_prefix' => $this->value($setting, 'registration_prefix', 'PMBM-MIMNU'),
                        'quota' => $this->value($setting, 'quota_total'),
                        'opens_at' => $this->dateOnly($this->value($setting, 'registration_open_at')),
                        'closes_at' => $this->dateOnly($this->value($setting, 'registration_close_at')),
                        'is_open' => (bool) $this->value($setting, 'enabled', true)
                            && ((bool) $this->value($setting, 'online_registration_enabled', true)
                                || (bool) $this->value($setting, 'offline_registration_enabled', true)),
                        'minimum_initial_payment_percent' => $this->value($setting, 'minimum_initial_payment_percent', 50),
                        'require_head_approval' => (bool) $this->value($setting, 'require_headmaster_approval', false),
                        'requirements' => $requirements,
                        'contact' => $contact !== '' ? $contact : null,
                        'payment_instructions' => $this->value($setting, 'payment_instructions'),
                        'created_at' => $this->value($setting, 'created_at') ?: $now,
                        'updated_at' => $this->value($setting, 'updated_at') ?: $now,
                    ];
                    $attributes = array_filter(
                        $attributes,
                        fn ($value, $column) => Schema::hasColumn('pmbm_periods', $column),
                        ARRAY_FILTER_USE_BOTH,
                    );

                    $periodId = DB::table('pmbm_periods')->insertGetId($attributes);
                } else {
                    $periodId = $period->id;
                }

                $this->copyLegacyFees($setting, (int) $periodId);
            }
        }

        $this->ensureDocumentRequirementCompatibility();
        $this->ensureApplicantPeriodCompatibility();

        if (Schema::hasTable('pmbm_document_requirements')
            && Schema::hasColumn('pmbm_document_requirements', 'pmbm_period_id')
            && Schema::hasColumn('pmbm_document_requirements', 'setting_id')) {
            foreach ($legacySettings as $setting) {
                $periodId = DB::table('pmbm_periods')
                    ->where('academic_year_id', $setting->academic_year_id)
                    ->value('id');

                if ($periodId) {
                    DB::table('pmbm_document_requirements')
                        ->where('setting_id', $setting->id)
                        ->whereNull('pmbm_period_id')
                        ->update(['pmbm_period_id' => $periodId]);
                }
            }
        }
    }

    private function ensureDocumentRequirementCompatibility(): void
    {
        if (! Schema::hasTable('pmbm_document_requirements') || ! Schema::hasTable('pmbm_periods')) {
            return;
        }

        if (! Schema::hasColumn('pmbm_document_requirements', 'pmbm_period_id')) {
            Schema::table('pmbm_document_requirements', function (Blueprint $table): void {
                $table->foreignId('pmbm_period_id')
                    ->nullable()
                    ->constrained('pmbm_periods')
                    ->nullOnDelete();
            });
        }

        if (! Schema::hasColumn('pmbm_document_requirements', 'label')) {
            Schema::table('pmbm_document_requirements', function (Blueprint $table): void {
                $table->string('label', 150)->nullable();
            });
        }

        if (Schema::hasColumn('pmbm_document_requirements', 'name')) {
            DB::table('pmbm_document_requirements')
                ->whereNull('label')
                ->update(['label' => DB::raw('name')]);
        }
    }

    private function ensureApplicantPeriodCompatibility(): void
    {
        if (! Schema::hasTable('pmbm_applicants')
            || ! Schema::hasColumn('pmbm_applicants', 'academic_year_id')
            || ! Schema::hasTable('pmbm_periods')) {
            return;
        }

        if (! Schema::hasColumn('pmbm_applicants', 'pmbm_period_id')) {
            Schema::table('pmbm_applicants', function (Blueprint $table): void {
                $table->foreignId('pmbm_period_id')
                    ->nullable()
                    ->constrained('pmbm_periods')
                    ->restrictOnDelete();
            });
        }

        foreach (DB::table('pmbm_periods')->get(['id', 'academic_year_id']) as $period) {
            DB::table('pmbm_applicants')
                ->where('academic_year_id', $period->academic_year_id)
                ->whereNull('pmbm_period_id')
                ->update(['pmbm_period_id' => $period->id]);
        }
    }

    private function copyLegacyFees(object $setting, int $periodId): void
    {
        if (! Schema::hasTable('pmbm_fee_items')
            || ! Schema::hasColumn('pmbm_fee_items', 'pmbm_period_id')
            || DB::table('pmbm_fee_items')->where('pmbm_period_id', $periodId)->exists()) {
            return;
        }

        $rawItems = $this->value($setting, 'fee_items');
        $items = is_array($rawItems) ? $rawItems : json_decode((string) $rawItems, true);
        if (! is_array($items)) {
            return;
        }

        foreach (array_values($items) as $index => $item) {
            if (! is_array($item)) {
                continue;
            }

            $label = trim((string) ($item['name'] ?? $item['label'] ?? ''));
            if ($label === '') {
                continue;
            }

            $male = $item['male'] ?? null;
            $female = $item['female'] ?? null;
            $rows = [];

            if (is_numeric($male) && is_numeric($female) && (float) $male === (float) $female) {
                $rows[] = [$label, (int) round((float) $male), 'all'];
            } else {
                if (is_numeric($male)) {
                    $rows[] = [$label.' (Putra)', (int) round((float) $male), 'male'];
                }
                if (is_numeric($female)) {
                    $rows[] = [$label.' (Putri)', (int) round((float) $female), 'female'];
                }
                if ($rows === [] && is_numeric($item['amount'] ?? null)) {
                    $rows[] = [$label, (int) round((float) $item['amount']), 'all'];
                }
            }

            foreach ($rows as [$feeLabel, $amount, $appliesTo]) {
                $attributes = [
                    'pmbm_period_id' => $periodId,
                    'label' => $feeLabel,
                    'amount' => max(0, $amount),
                    'applies_to' => $appliesTo,
                    'is_active' => true,
                    'sort_order' => $index + 1,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                $attributes = array_filter(
                    $attributes,
                    fn ($value, $column) => Schema::hasColumn('pmbm_fee_items', $column),
                    ARRAY_FILTER_USE_BOTH,
                );
                DB::table('pmbm_fee_items')->insert($attributes);
            }
        }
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
        // Keep copied settings and links; rollback must not remove production configuration.
    }
};

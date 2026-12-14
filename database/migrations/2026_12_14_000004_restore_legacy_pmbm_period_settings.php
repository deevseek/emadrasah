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
                        'number_prefix' => substr((string) $this->value($setting, 'registration_prefix', 'PMBM-MIMNU'), 0, 30),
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

        $this->migrateLegacyDocuments();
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

    private function migrateLegacyDocuments(): void
    {
        if (! Schema::hasTable('pmbm_applicant_documents')
            || ! Schema::hasTable('pmbm_documents')
            || ! Schema::hasTable('pmbm_document_requirements')
            || ! Schema::hasTable('pmbm_applicants')) {
            return;
        }

        foreach (['applicant_id', 'document_type', 'path'] as $column) {
            if (! Schema::hasColumn('pmbm_applicant_documents', $column)) {
                return;
            }
        }

        $legacyQuery = DB::table('pmbm_applicant_documents')->orderBy('id');
        if (Schema::hasColumn('pmbm_applicant_documents', 'is_current')) {
            $legacyQuery->where('is_current', true);
        }

        $latestDocuments = $legacyQuery->get()
            ->groupBy(fn ($document) => $document->applicant_id.'|'.$document->document_type)
            ->map(fn ($versions) => $versions->last());

        foreach ($latestDocuments as $legacyDocument) {
            $applicant = DB::table('pmbm_applicants')
                ->where('id', $legacyDocument->applicant_id)
                ->first();

            $periodId = $this->value($applicant, 'pmbm_period_id');
            if (! $periodId) {
                $academicYearId = $this->value($applicant, 'academic_year_id');
                $periodId = $academicYearId
                    ? DB::table('pmbm_periods')->where('academic_year_id', $academicYearId)->value('id')
                    : null;
            }
            if (! $periodId) {
                continue;
            }

            $path = (string) $legacyDocument->path;
            if (DB::table('pmbm_documents')
                ->where('pmbm_applicant_id', $legacyDocument->applicant_id)
                ->where('path', $path)
                ->exists()) {
                continue;
            }

            $documentType = trim((string) $legacyDocument->document_type);
            $requirement = DB::table('pmbm_document_requirements')
                ->where('pmbm_period_id', $periodId)
                ->where(function ($query) use ($documentType): void {
                    $query->where('code', $documentType);
                    if (Schema::hasColumn('pmbm_document_requirements', 'label')) {
                        $query->orWhere('label', $documentType);
                    }
                    if (Schema::hasColumn('pmbm_document_requirements', 'name')) {
                        $query->orWhere('name', $documentType);
                    }
                })
                ->first();

            if (! $requirement) {
                $baseCode = trim(substr((string) preg_replace('/[^a-z0-9]+/i', '-', strtolower($documentType)), 0, 80), '-');
                if ($baseCode === '') {
                    $baseCode = 'dokumen-'.substr(sha1($documentType), 0, 12);
                }

                $code = $baseCode;
                $suffix = 1;
                while (DB::table('pmbm_document_requirements')->where('code', $code)->exists()) {
                    $code = substr($baseCode, 0, 80).'-'.$suffix++;
                }

                $label = trim(str_replace(['_', '-'], ' ', $documentType));
                $label = $label !== '' ? substr(ucfirst($label), 0, 150) : 'Dokumen pendaftar';
                $sortOrder = ((int) DB::table('pmbm_document_requirements')
                    ->where('pmbm_period_id', $periodId)
                    ->max('sort_order')) + 1;
                $requirementAttributes = [
                    'pmbm_period_id' => $periodId,
                    'setting_id' => $this->legacySettingId($applicant),
                    'code' => $code,
                    'label' => $label,
                    'name' => $label,
                    'is_required' => false,
                    'is_active' => true,
                    'sort_order' => $sortOrder,
                    'created_at' => now(),
                    'updated_at' => now(),
                ];
                $requirementAttributes = array_filter(
                    $requirementAttributes,
                    fn ($value, $column) => Schema::hasColumn('pmbm_document_requirements', $column),
                    ARRAY_FILTER_USE_BOTH,
                );
                $requirementId = DB::table('pmbm_document_requirements')->insertGetId($requirementAttributes);
            } else {
                $requirementId = $requirement->id;
            }

            $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
            $mimeType = match ($extension) {
                'pdf' => 'application/pdf',
                'jpg', 'jpeg' => 'image/jpeg',
                'png' => 'image/png',
                default => 'application/octet-stream',
            };
            $legacyStatus = (string) $this->value($legacyDocument, 'status', 'uploaded');
            $status = match ($legacyStatus) {
                'valid' => 'valid',
                'revision_required', 'needs_revision' => 'needs_revision',
                'invalid', 'rejected' => 'rejected',
                default => 'uploaded',
            };
            $attributes = [
                'pmbm_applicant_id' => $legacyDocument->applicant_id,
                'pmbm_document_requirement_id' => $requirementId,
                'path' => $path,
                'mime_type' => $this->value($legacyDocument, 'mime_type', $mimeType),
                'status' => $status,
                'verification_note' => $this->value($legacyDocument, 'verification_note'),
                'verified_by' => $this->value($legacyDocument, 'verified_by'),
                'verified_at' => $this->value($legacyDocument, 'verified_at'),
                'created_at' => $this->value($legacyDocument, 'created_at') ?: now(),
                'updated_at' => $this->value($legacyDocument, 'updated_at') ?: now(),
            ];
            $attributes = array_filter(
                $attributes,
                fn ($value, $column) => Schema::hasColumn('pmbm_documents', $column),
                ARRAY_FILTER_USE_BOTH,
            );
            DB::table('pmbm_documents')->insert($attributes);
        }
    }

    private function legacySettingId(?object $applicant): ?int
    {
        $academicYearId = $this->value($applicant, 'academic_year_id');
        if (! $academicYearId || ! Schema::hasTable('pmbm_settings')) {
            return null;
        }

        $settingId = DB::table('pmbm_settings')
            ->where('academic_year_id', $academicYearId)
            ->value('id');

        return $settingId ? (int) $settingId : null;
    }

    private function copyLegacyFees(object $setting, int $periodId): void
    {
        if (! Schema::hasTable('pmbm_fee_items')
            || ! Schema::hasColumn('pmbm_fee_items', 'pmbm_period_id')) {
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
                if (DB::table('pmbm_fee_items')
                    ->where('pmbm_period_id', $periodId)
                    ->where('label', $feeLabel)
                    ->where('applies_to', $appliesTo)
                    ->exists()) {
                    continue;
                }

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

    private function value(?object $row, string $column, mixed $default = null): mixed
    {
        return $row !== null && property_exists($row, $column) ? $row->{$column} : $default;
    }

    public function down(): void
    {
        // Keep copied settings and links; rollback must not remove production configuration.
    }
};

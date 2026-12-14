<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pmbm;

use App\Http\Controllers\Controller;
use App\Models\PmbmPeriod;
use App\Models\AcademicYear;
use Database\Seeders\PmbmSeeder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class PeriodSettingsController extends Controller
{
    public function edit()
    {
        $period = PmbmPeriod::query()->with('academicYear', 'feeItems', 'documentRequirements', 'interviewQuestions')->latest()->first();
        if (! $period) return redirect()->route('pmbm.admin.settings.create');

        // Pengaturan lama di pmbm_settings tetap menjadi sumber utama untuk formulir ini.
        $settings = clone $period;
        if (Schema::hasTable('pmbm_settings') && Schema::hasColumn('pmbm_settings', 'academic_year_id')) {
            $legacySettings = DB::table('pmbm_settings')
                ->where('academic_year_id', $period->academic_year_id)
                ->first();

            if ($legacySettings) {
                $settings->setAttribute('number_prefix', $legacySettings->registration_prefix ?? $period->number_prefix);
                $settings->setAttribute('quota', $legacySettings->quota_total ?? $period->quota);
                $settings->setAttribute('opens_at', $legacySettings->registration_open_at ?? $period->opens_at);
                $settings->setAttribute('closes_at', $legacySettings->registration_close_at ?? $period->closes_at);
                $settings->setAttribute(
                    'requirements',
                    $legacySettings->admission_requirements
                        ?? $legacySettings->registration_instructions
                        ?? $period->requirements,
                );
                $settings->setAttribute('payment_instructions', $legacySettings->payment_instructions ?? $period->payment_instructions);
                $settings->setAttribute(
                    'minimum_initial_payment_percent',
                    $legacySettings->minimum_initial_payment_percent ?? $period->minimum_initial_payment_percent,
                );

                $contact = implode("\n", array_filter([
                    ! empty($legacySettings->panitia_phone) ? 'Telepon: '.$legacySettings->panitia_phone : null,
                    ! empty($legacySettings->panitia_email) ? 'Email: '.$legacySettings->panitia_email : null,
                    ! empty($legacySettings->location) ? 'Lokasi: '.$legacySettings->location : null,
                ]));
                $settings->setAttribute('contact', $contact !== '' ? $contact : $period->contact);
                $settings->setAttribute(
                    'is_open',
                    (bool) ($legacySettings->enabled ?? true)
                        && ((bool) ($legacySettings->online_registration_enabled ?? true)
                            || (bool) ($legacySettings->offline_registration_enabled ?? true)),
                );
            }
        }

        $feeComponents = collect();
        if (Schema::hasTable('pmbm_settings')
            && Schema::hasColumn('pmbm_settings', 'fee_items')
            && Schema::hasColumn('pmbm_settings', 'academic_year_id')) {
            $legacySettings = DB::table('pmbm_settings')
                ->where('academic_year_id', $period->academic_year_id)
                ->first();
            $legacyItems = $legacySettings?->fee_items
                ? json_decode((string) $legacySettings->fee_items, true)
                : null;

            if (is_array($legacyItems)) {
                $feeComponents = collect($legacyItems)
                    ->filter(fn ($item) => is_array($item))
                    ->map(fn ($item) => [
                        'name' => (string) ($item['name'] ?? $item['label'] ?? ''),
                        'male' => $item['male'] ?? $item['amount'] ?? '',
                        'female' => $item['female'] ?? $item['amount'] ?? '',
                    ])
                    ->values();
            }
        }

        if ($feeComponents->isEmpty()) {
            $grouped = [];
            foreach ($period->feeItems as $feeItem) {
                $label = preg_replace('/\\s+\\((Putra|Putri)\\)$/u', '', $feeItem->label);
                $label = $label ?: $feeItem->label;
                $grouped[$label] ??= ['name' => $label, 'male' => 0, 'female' => 0];

                if ($feeItem->applies_to === 'all') {
                    $grouped[$label]['male'] = (int) $feeItem->amount;
                    $grouped[$label]['female'] = (int) $feeItem->amount;
                } elseif ($feeItem->applies_to === 'male') {
                    $grouped[$label]['male'] = (int) $feeItem->amount;
                } elseif ($feeItem->applies_to === 'female') {
                    $grouped[$label]['female'] = (int) $feeItem->amount;
                }
            }
            $feeComponents = collect(array_values($grouped));
        }

        if (old('fee_items') !== null) {
            $feeComponents = collect(old('fee_items'))
                ->filter(fn ($item) => is_array($item))
                ->values();
        }

        if ($feeComponents->isEmpty()) {
            $feeComponents = collect([['name' => '', 'male' => '', 'female' => '']]);
        }

        return view('pmbm.admin.settings', compact('period', 'settings', 'feeComponents'));
    }

    public function create()
    {
        $years = AcademicYear::query()->whereDoesntHave('pmbmPeriod')->latest()->get();
        return view('pmbm.admin.period-create', compact('years'));
    }

    public function store(Request $request)
    {
        $data = $request->validate(['academic_year_id' => ['required', 'exists:academic_years,id', 'unique:pmbm_periods,academic_year_id'], 'number_prefix' => ['required', 'regex:/^[A-Z0-9-]+$/', 'max:30']]);
        $period = PmbmPeriod::query()->create([...$data, 'is_open' => false]);
        app(PmbmSeeder::class)->seedDefaults($period);
        activity('pmbm')->causedBy($request->user())->performedOn($period)->log('Periode PMBM dibuat.');
        return redirect()->route('pmbm.admin.settings.edit');
    }

    public function update(Request $request)
    {
        $request->merge([
            'minimum_initial_payment_percent' => str_replace(',', '.', trim((string) $request->input('minimum_initial_payment_percent'))),
        ]);

        $data = $request->validate([
            'number_prefix' => ['required', 'regex:/^[A-Z0-9-]+$/', 'max:30'],
            'quota' => ['nullable', 'integer', 'min:1'],
            'opens_at' => ['nullable', 'date'],
            'closes_at' => ['nullable', 'date', 'after_or_equal:opens_at'],
            'minimum_initial_payment_percent' => ['required', 'numeric', 'between:1,100', 'regex:/^\\d+(?:\\.\\d{1,2})?$/'],
            'requirements' => ['nullable', 'string', 'max:5000'],
            'contact' => ['nullable', 'string', 'max:2000'],
            'payment_instructions' => ['nullable', 'string', 'max:3000'],
            'is_open' => ['sometimes', 'boolean'],
        ]);

        $period = PmbmPeriod::query()->latest()->firstOrFail();
        DB::transaction(function () use ($period, $data, $request): void {
            $period->update([...$data, 'is_open' => $request->boolean('is_open')]);

            if (Schema::hasTable('pmbm_settings')
                && Schema::hasColumn('pmbm_settings', 'academic_year_id')) {
                $legacyAttributes = [];
                foreach ([
                    'registration_prefix' => 'number_prefix',
                    'quota_total' => 'quota',
                    'registration_open_at' => 'opens_at',
                    'registration_close_at' => 'closes_at',
                    'minimum_initial_payment_percent' => 'minimum_initial_payment_percent',
                    'payment_instructions' => 'payment_instructions',
                ] as $legacyColumn => $periodColumn) {
                    if (Schema::hasColumn('pmbm_settings', $legacyColumn)) {
                        $legacyAttributes[$legacyColumn] = $data[$periodColumn];
                    }
                }

                if (Schema::hasColumn('pmbm_settings', 'enabled')) {
                    $legacyAttributes['enabled'] = $request->boolean('is_open');
                }
                if (Schema::hasColumn('pmbm_settings', 'admission_requirements')) {
                    $legacyAttributes['admission_requirements'] = $data['requirements'];
                } elseif (Schema::hasColumn('pmbm_settings', 'registration_instructions')) {
                    $legacyAttributes['registration_instructions'] = $data['requirements'];
                }

                if (Schema::hasColumn('pmbm_settings', 'contact')) {
                    $legacyAttributes['contact'] = $data['contact'];
                } else {
                    preg_match_all('/^(Telepon|Email|Lokasi):\\s*(.*)$/im', (string) ($data['contact'] ?? ''), $matches, PREG_SET_ORDER);
                    $contactColumns = ['Telepon' => 'panitia_phone', 'Email' => 'panitia_email', 'Lokasi' => 'location'];
                    foreach ($matches as $match) {
                        $legacyColumn = $contactColumns[$match[1]] ?? null;
                        if ($legacyColumn && Schema::hasColumn('pmbm_settings', $legacyColumn)) {
                            $legacyAttributes[$legacyColumn] = trim($match[2]);
                        }
                    }
                }

                if (Schema::hasColumn('pmbm_settings', 'updated_at')) {
                    $legacyAttributes['updated_at'] = now();
                }

                if ($legacyAttributes !== []) {
                    DB::table('pmbm_settings')
                        ->where('academic_year_id', $period->academic_year_id)
                        ->update($legacyAttributes);
                }
            }
        });

        activity('pmbm')->causedBy($request->user())->performedOn($period)->log('Pengaturan periode PMBM diperbarui.');
        return back()->with('success', 'Pengaturan PMBM disimpan.');
    }

    public function saveFees(Request $request)
    {
        $data = $request->validate([
            'fee_items' => ['required', 'array', 'min:1'],
            'fee_items.*.name' => ['required', 'string', 'max:100'],
            'fee_items.*.male' => ['required', 'integer', 'min:0'],
            'fee_items.*.female' => ['required', 'integer', 'min:0'],
        ]);

        $period = PmbmPeriod::query()->latest()->firstOrFail();
        $components = collect($data['fee_items'])
            ->map(fn ($item) => [
                'name' => trim($item['name']),
                'male' => (int) $item['male'],
                'female' => (int) $item['female'],
            ])
            ->values()
            ->all();

        DB::transaction(function () use ($period, $components): void {
            if (Schema::hasTable('pmbm_settings')
                && Schema::hasColumn('pmbm_settings', 'fee_items')
                && Schema::hasColumn('pmbm_settings', 'academic_year_id')) {
                DB::table('pmbm_settings')
                    ->where('academic_year_id', $period->academic_year_id)
                    ->update([
                        'fee_items' => json_encode($components, JSON_UNESCAPED_UNICODE),
                        'updated_at' => now(),
                    ]);
            }

            if (Schema::hasTable('pmbm_fee_items')) {
                $period->feeItems()->update(['is_active' => false]);

                foreach ($components as $component) {
                    $feeRows = $component['male'] === $component['female']
                        ? [['amount' => $component['male'], 'applies_to' => 'all']]
                        : [
                            ['amount' => $component['male'], 'applies_to' => 'male'],
                            ['amount' => $component['female'], 'applies_to' => 'female'],
                        ];

                    foreach ($feeRows as $feeRow) {
                        $period->feeItems()->updateOrCreate(
                            ['label' => $component['name'], 'applies_to' => $feeRow['applies_to']],
                            ['amount' => $feeRow['amount'], 'is_active' => true],
                        );
                    }
                }
            }
        });

        activity('pmbm')->causedBy(request()->user())->performedOn($period)->log('Komponen biaya PMBM diperbarui.');
        return back()->with('success', 'Komponen biaya disimpan.');
    }

    public function saveRequirements(Request $request)
    {
        $data = $request->validate(['items' => ['required', 'array'], 'items.*.is_required' => ['nullable', 'boolean'], 'items.*.is_active' => ['nullable', 'boolean']]);
        $period = PmbmPeriod::query()->latest()->firstOrFail();
        foreach ($data['items'] as $id => $item) {
            $requirement = $period->documentRequirements()->whereKey($id)->first();
            if (! $requirement) {
                continue;
            }

            $normalizedLabel = mb_strtolower(trim($requirement->label));
            $period->documentRequirements()
                ->whereRaw('LOWER(TRIM(label)) = ?', [$normalizedLabel])
                ->update([
                    'is_required' => (bool) ($item['is_required'] ?? false),
                    'is_active' => (bool) ($item['is_active'] ?? false),
                ]);
        }
        activity('pmbm')->causedBy($request->user())->performedOn($period)->log('Persyaratan dokumen PMBM diperbarui.');
        return back()->with('success', 'Persyaratan dokumen disimpan.');
    }

    public function addRequirement(Request $request)
    {
        $data = $request->validate(['code' => ['required', 'alpha_dash', 'max:60'], 'label' => ['required', 'string', 'max:150'], 'is_required' => ['nullable', 'boolean']]);
        $period = PmbmPeriod::query()->latest()->firstOrFail();
        $attributes = [
            'label' => $data['label'],
            'is_required' => (bool) ($data['is_required'] ?? false),
            'is_active' => true,
        ];
        if (Schema::hasColumn('pmbm_document_requirements', 'name')) {
            $attributes['name'] = $data['label'];
        }

        $period->documentRequirements()->firstOrCreate(['code' => $data['code']], $attributes);
        activity('pmbm')->causedBy($request->user())->performedOn($period)->log('Persyaratan dokumen PMBM ditambahkan.');
        return back()->with('success', 'Persyaratan ditambahkan.');
    }

    public function addQuestion(Request $request)
    {
        $data = $request->validate(['audience' => ['required', 'in:parent,child'], 'question' => ['required', 'string', 'max:1000']]);
        $period = PmbmPeriod::query()->latest()->firstOrFail();
        $period->interviewQuestions()->create([...$data, 'is_active' => true]);
        activity('pmbm')->causedBy($request->user())->performedOn($period)->log('Pertanyaan wawancara PMBM ditambahkan.');
        return back()->with('success', 'Pertanyaan ditambahkan.');
    }
}

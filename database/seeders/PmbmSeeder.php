<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\AcademicYear;
use App\Models\PmbmPeriod;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;

class PmbmSeeder extends Seeder
{
    public function run(): void
    {
        $year = AcademicYear::query()->where('name', '2026/2027')->first();
        if (! $year) return;

        $period = PmbmPeriod::query()->firstOrCreate(['academic_year_id' => $year->id], [
            'number_prefix' => 'PMBM-MIMNU',
            'is_open' => false,
            'minimum_initial_payment_percent' => 50,
        ]);

        // Jangan menambahkan data bawaan saat db:seed dijalankan kembali pada periode yang sudah ada.
        if ($period->wasRecentlyCreated) {
            $this->seedDefaults($period);
        }
    }

    public function seedDefaults(PmbmPeriod $period): void
    {
        foreach ([
            ['birth_certificate', 'Akta Kelahiran', true],
            ['family_card', 'Kartu Keluarga', true],
            ['parent_identity', 'KTP Orang Tua/Wali', true],
            ['previous_school_certificate', 'Ijazah TK/RA', false],
            ['photo', 'Pas Foto', false],
        ] as $index => [$code, $label, $required]) {
            $existingRequirement = $period->documentRequirements()
                ->where(function ($query) use ($code, $label): void {
                    $query->where('code', $code)
                        ->orWhereRaw('LOWER(TRIM(label)) = ?', [mb_strtolower(trim($label))]);
                })
                ->first();

            $attributes = [
                'code' => $code,
                'label' => $label,
                'sort_order' => $index + 1,
            ];

            // Produksi lama memiliki kolom wajib "name" di samping kolom "label".
            if (Schema::hasColumn('pmbm_document_requirements', 'name')) {
                $attributes['name'] = $label;
            }

            if ($existingRequirement) {
                $existingRequirement->update($attributes);
            } else {
                $period->documentRequirements()->create([
                    ...$attributes,
                    'is_required' => $required,
                    'is_active' => true,
                ]);
            }
        }
        foreach ([
            ['Pendaftaran', 75000, 'all'],
            ['SPP Juli', 125000, 'all'],
            ['Seragam Putra', 980000, 'male'],
            ['Seragam Putri', 1020000, 'female'],
            ['Asesmen Diagnostik', 125000, 'all'],
            ['SPI Tahunan', 300000, 'all'],
            ['Foto Almamater dan Map Rapor', 90000, 'all'],
        ] as $index => [$label, $amount, $gender]) {
            $period->feeItems()->firstOrCreate(['label' => $label, 'applies_to' => $gender], [
                'amount' => $amount, 'is_active' => true, 'sort_order' => $index + 1,
            ]);
        }
        foreach ([
            ['parent', 'Apa alasan memilih madrasah ini?'],
            ['parent', 'Siapa yang mendampingi anak belajar di rumah?'],
            ['child', 'Bagaimana anak berinteraksi dengan teman sebaya?'],
        ] as $index => [$audience, $question]) {
            $period->interviewQuestions()->firstOrCreate(['audience' => $audience, 'question' => $question], ['is_active' => true, 'sort_order' => $index + 1]);
        }
    }
}

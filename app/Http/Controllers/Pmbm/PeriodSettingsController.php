<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pmbm;

use App\Http\Controllers\Controller;
use App\Models\PmbmPeriod;
use App\Models\AcademicYear;
use Database\Seeders\PmbmSeeder;
use Illuminate\Http\Request;

class PeriodSettingsController extends Controller
{
    public function edit()
    {
        $period = PmbmPeriod::query()->with('academicYear', 'feeItems', 'documentRequirements', 'interviewQuestions')->latest()->first();
        if (! $period) return redirect()->route('pmbm.admin.settings.create');
        return view('pmbm.admin.settings', compact('period'));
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
            'minimum_initial_payment_percent' => str_replace(',', '.', (string) $request->input('minimum_initial_payment_percent')),
            'initial_payment_percent' => str_replace(',', '.', (string) $request->input('initial_payment_percent')),
        ]);
        $data = $request->validate([
            'number_prefix' => ['required', 'regex:/^[A-Z0-9-]+$/', 'max:30'],
            'quota' => ['nullable', 'integer', 'min:1'],
            'opens_at' => ['nullable', 'date'],
            'closes_at' => ['nullable', 'date', 'after_or_equal:opens_at'],
            'minimum_initial_payment_percent' => ['required', 'numeric', 'between:1,100', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'initial_payment_percent' => ['nullable', 'numeric', 'between:1,100', 'regex:/^\d+(?:\.\d{1,2})?$/'],
            'requirements' => ['nullable', 'string', 'max:5000'],
            'contact' => ['nullable', 'string', 'max:2000'],
            'payment_instructions' => ['nullable', 'string', 'max:3000'],
            'is_open' => ['sometimes', 'boolean'],
        ]);
        $period = PmbmPeriod::query()->latest()->firstOrFail();
        $period->update([...$data, 'is_open' => $request->boolean('is_open')]);
        activity('pmbm')->causedBy($request->user())->performedOn($period)->log('Pengaturan periode PMBM diperbarui.');
        return back()->with('success', 'Pengaturan PMBM disimpan.');
    }

    public function saveFees(Request $request)
    {
        $data = $request->validate(['items' => ['required', 'array'], 'items.*.amount' => ['required', 'integer', 'min:0'], 'items.*.is_active' => ['nullable', 'boolean']]);
        $period = PmbmPeriod::query()->latest()->firstOrFail();
        foreach ($data['items'] as $id => $item) {
            $period->feeItems()->whereKey($id)->update(['amount' => $item['amount'], 'is_active' => (bool) ($item['is_active'] ?? false)]);
        }
        activity('pmbm')->causedBy($request->user())->performedOn($period)->log('Biaya PMBM diperbarui.');
        return back()->with('success', 'Biaya PMBM disimpan.');
    }

    public function saveRequirements(Request $request)
    {
        $data = $request->validate(['items' => ['required', 'array'], 'items.*.is_required' => ['nullable', 'boolean'], 'items.*.is_active' => ['nullable', 'boolean']]);
        $period = PmbmPeriod::query()->latest()->firstOrFail();
        foreach ($data['items'] as $id => $item) {
            $period->documentRequirements()->whereKey($id)->update(['is_required' => (bool) ($item['is_required'] ?? false), 'is_active' => (bool) ($item['is_active'] ?? false)]);
        }
        activity('pmbm')->causedBy($request->user())->performedOn($period)->log('Persyaratan dokumen PMBM diperbarui.');
        return back()->with('success', 'Persyaratan dokumen disimpan.');
    }

    public function addRequirement(Request $request)
    {
        $data = $request->validate(['code' => ['required', 'alpha_dash', 'max:60'], 'label' => ['required', 'string', 'max:150'], 'is_required' => ['nullable', 'boolean']]);
        $period = PmbmPeriod::query()->latest()->firstOrFail();
        $period->documentRequirements()->firstOrCreate(['code' => $data['code']], ['label' => $data['label'], 'is_required' => (bool) ($data['is_required'] ?? false), 'is_active' => true]);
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

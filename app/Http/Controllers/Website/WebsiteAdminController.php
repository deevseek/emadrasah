<?php

namespace App\Http\Controllers\Website;

use App\Http\Controllers\Controller;
use App\Http\Requests\Website\UpdateSettingsRequest;
use App\Models\LandingPageSetting;
use App\Services\Website\WebsiteSettingsService;

class WebsiteAdminController extends Controller
{
    public function index()
    {
        return view('website.admin.index', [
            'settings' => LandingPageSetting::values(),
            'counts' => [
                'program' => \App\Models\LandingProgram::count(),
                'facility' => \App\Models\LandingFacility::count(),
                'achievement' => \App\Models\LandingAchievement::count(),
                'published' => \App\Models\LandingNews::published()->count(),
                'draft' => \App\Models\LandingNews::where('status', 'draft')->count(),
                'testimonial' => \App\Models\LandingTestimonial::active()->count(),
            ],
        ]);
    }

    public function settings()
    {
        return view('website.admin.settings', ['settings' => LandingPageSetting::values(), 'group' => request('group', 'hero')]);
    }

    public function update(UpdateSettingsRequest $request, WebsiteSettingsService $service)
    {
        $service->update($request);

        return back()->with('status', 'Pengaturan website berhasil disimpan.');
    }
}
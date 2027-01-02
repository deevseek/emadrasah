<?php

declare(strict_types=1);

namespace App\Services\Website;

use App\Http\Requests\Website\UpdateSettingsRequest;
use App\Models\LandingPageSetting;
use App\Services\Website\MediaService;
use Illuminate\Support\Facades\DB;

class WebsiteSettingsService
{
    private const IMAGE_KEYS = ['hero_image', 'about_image', 'ppdb_image', 'og_image'];

    public function __construct(private MediaService $media) {}

    public function groups(): array
    {
        return [
            'hero' => ['label' => 'Halaman depan', 'description' => 'Judul dan ajakan utama'],
            'about' => ['label' => 'Tentang madrasah', 'description' => 'Profil singkat madrasah'],
            'ppdb' => ['label' => 'Informasi PPDB', 'description' => 'Ajakan pendaftaran siswa'],
            'contact' => ['label' => 'Kontak', 'description' => 'Kontak, media sosial, dan peta'],
            'publication' => ['label' => 'Publikasi', 'description' => 'Aktifkan website publik'],
            'pmbm' => ['label' => 'Section SPMB', 'description' => 'Tampilkan ajakan SPMB di halaman depan'],
            'seo' => ['label' => 'Pengaturan pencarian', 'description' => 'Informasi untuk mesin pencari'],
        ];
    }

    public function values(): array
    {
        return LandingPageSetting::values();
    }

    public function update(UpdateSettingsRequest $request): array
    {
        $group = $request->string('group')->toString();

        DB::transaction(function () use ($request, $group): void {
            foreach ($request->input('values', []) as $key => $value) {
                LandingPageSetting::updateOrCreate(
                    ['key' => $key],
                    ['value' => $value, 'group' => $group],
                );
            }

            foreach (self::IMAGE_KEYS as $key) {
                if (! $request->hasFile($key)) {
                    continue;
                }

                $old = LandingPageSetting::where('key', $key)->value('value');
                LandingPageSetting::updateOrCreate(
                    ['key' => $key],
                    [
                        'value' => $this->media->replace($request->file($key), $old, $group),
                        'type' => 'image',
                        'group' => $group,
                    ],
                );
            }
        });

        return $this->values();
    }
}
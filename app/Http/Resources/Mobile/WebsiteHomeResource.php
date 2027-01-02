<?php

namespace App\Http\Resources\Mobile;

use Illuminate\Http\Resources\Json\JsonResource;

class WebsiteHomeResource extends JsonResource
{
    public function toArray($request): array
        {
            $school = $this['school'] ?? null;
            $pmbm = $this['pmbm'] ?? null;

            return [
                'school' => $school ? [
                    'id' => $school->id,
                    'name' => $school->name,
                    'short_name' => $school->short_name,
                    'education_level' => $school->education_level,
                    'address' => $school->display_address,
                    'phone' => $school->phone,
                    'email' => $school->email,
                    'website' => $school->website,
                    'head_name' => $school->head_name,
                    'logo_url' => $school->logo_url,
                ] : null,
                'statistics' => LandingStatisticResource::collection($this['statistics'] ?? collect()),
                'highlights' => LandingHighlightResource::collection($this['highlights'] ?? collect()),
                'programs' => LandingCardResource::collection($this['programs'] ?? collect()),
                'facilities' => LandingCardResource::collection($this['facilities'] ?? collect()),
                'achievements' => LandingCardResource::collection($this['achievements'] ?? collect()),
                'testimonials' => LandingCardResource::collection($this['testimonials'] ?? collect()),
                'news' => LandingNewsSummaryResource::collection($this['news'] ?? collect()),
                'settings' => $this['settings'] ?? [],
                'pmbm' => $pmbm ? [
                    'id' => $pmbm->id,
                    'enabled' => (bool) $pmbm->enabled,
                    'online_registration_enabled' => (bool) $pmbm->online_registration_enabled,
                    'registration_open_at' => $pmbm->registration_open_at?->toIso8601String(),
                    'registration_close_at' => $pmbm->registration_close_at?->toIso8601String(),
                    'academic_year' => $pmbm->academic_year?->name,
                ] : null,
                'pmbm_state' => $this['pmbmState'] ?? null,
                'pmbm_status_label' => $this['pmbmStatusLabel'] ?? null,
            ];
        }
}
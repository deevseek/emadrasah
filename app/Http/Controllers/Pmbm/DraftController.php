<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pmbm;

use App\Enums\PmbmStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Pmbm\SubmitApplicantRequest;
use App\Models\PmbmApplicant;
use App\Models\PmbmPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class DraftController extends Controller
{
    public function save(Request $request)
    {
        $offline = $request->routeIs('pmbm.admin.draft.save');
        $key = $offline ? 'pmbm_offline_draft' : 'pmbm_online_draft';
        $period = PmbmPeriod::query()->where('is_open', true)->latest()->firstOrFail();
        $rules = (new SubmitApplicantRequest())->rules();
        unset($rules['documents'], $rules['documents.*'], $rules['consent']);
        foreach ($rules as &$rule) {
            $rule = array_values(array_diff($rule, ['required', 'accepted']));
            if (! in_array('nullable', $rule, true)) {
                array_unshift($rule, 'nullable');
            }
        }
        unset($rule);
        $data = $request->validate($rules);
        $draft = PmbmApplicant::query()->whereKey($request->session()->get($key))->where('pmbm_period_id', $period->id)->where('created_by', $offline ? $request->user()->id : null)->where('status', PmbmStatus::Draft->value)->first();
        if (! $draft) {
            $draft = PmbmApplicant::query()->create([
                'pmbm_period_id' => $period->id,
                'registration_source' => $offline ? 'offline' : 'online',
                'status' => PmbmStatus::Draft,
                'status_token_hash' => hash('sha256', Str::random(48)),
                'created_by' => $offline ? $request->user()->id : null,
            ]);
            $request->session()->put($key, $draft->id);
        }
        $draft->update(['draft_data' => array_replace_recursive($draft->draft_data ?? [], $data)]);
        return response()->json(['saved' => true]);
    }
}
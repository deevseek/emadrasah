<?php

declare(strict_types=1);

namespace App\Http\Controllers\Pmbm;

use App\Http\Controllers\Controller;
use App\Models\PmbmApplicant;
use App\Models\PmbmPeriod;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request)
    {
        abort_unless($request->user()?->can('pmbm.dashboard.view'), 403);
        $periods = PmbmPeriod::query()->with('academicYear')->latest()->get();
        $periodId = $request->integer('period') ?: $periods->first()?->id;
        $base = PmbmApplicant::query()->whereNotNull('submitted_at')->when($periodId, fn ($q) => $q->where('pmbm_period_id', $periodId));
        $counts = ['total' => (clone $base)->count(), 'online' => (clone $base)->where('registration_source', 'online')->count(), 'offline' => (clone $base)->where('registration_source', 'offline')->count()];
        foreach (['waiting_payment', 'payment_verification', 'payment_confirmed', 'waiting_fitting', 'waiting_document_verification', 'waiting_interview', 'waiting_decision', 'accepted', 'rejected', 'enrolled'] as $status) $counts[$status] = (clone $base)->where('status', $status)->count();
        $recent = (clone $base)->latest()->limit(10)->get();
        return view('pmbm.admin.dashboard', compact('periods', 'periodId', 'counts', 'recent'));
    }
}

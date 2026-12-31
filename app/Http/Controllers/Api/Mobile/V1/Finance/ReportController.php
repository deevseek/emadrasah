<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1\Finance;

use App\Services\Finance\FinanceReportService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

final class ReportController
{
    public function index(Request $request, FinanceReportService $service): JsonResponse
    {
        return response()->json([
            'data' => $service->summary($request),
            'message' => 'Ringkasan keuangan siswa dimuat.',
        ]);
    }

    public function export(Request $request, FinanceReportService $service): Response
    {
        $csv = $service->exportCsv($request);

        return response(
            $csv,
            200,
            [
                'Content-Type' => 'text/csv; charset=UTF-8',
                'Content-Disposition' => 'attachment; filename="laporan-keuangan-siswa-'.now()->format('Ymd-His').'.csv"',
                'Cache-Control' => 'no-store',
            ],
        );
    }
}
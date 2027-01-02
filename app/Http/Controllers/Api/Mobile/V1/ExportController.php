<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\Personnel\ExportPersonnelRequest;
use App\Http\Requests\Students\ExportStudentsRequest;
use App\Http\Controllers\Personnel\PersonnelController;
use App\Http\Controllers\Students\StudentController;
use App\Services\Personnel\PersonnelExportService;
use App\Services\Students\StudentExportFilenameService;
use App\Services\Students\StudentExportService;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class ExportController extends Controller
{
    public function students(
        ExportStudentsRequest $request,
        StudentExportService $service,
        StudentExportFilenameService $filenameService,
    ): BinaryFileResponse {
        $query = StudentController::filtered($request);
        $filename = $filenameService->make('data-siswa', $request->validated('classroom_label'));

        return response()
            ->download($service->export($query, $request->user()), $filename)
            ->deleteFileAfterSend();
    }

    public function personnel(ExportPersonnelRequest $request, PersonnelExportService $service): BinaryFileResponse
    {
        $path = $service->export(PersonnelController::filtered($request), $request->user());

        return response()
            ->download($path, 'data-personalia-'.now()->format('Y-m-d-Hi').'.xlsx')
            ->deleteFileAfterSend();
    }
}
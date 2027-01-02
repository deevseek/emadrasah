<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\Mobile\V1\Concerns\ApiResponse;
use App\Http\Controllers\Api\Mobile\V1\Concerns\Paginates;
use App\Http\Requests\EmailService\StoreMobileOutgoingEmailRequest;
use App\Http\Resources\Mobile\OutgoingEmailResource;
use App\Models\OutgoingEmail;
use App\Services\EmailService\EmailAttachmentService;
use App\Services\EmailService\OutgoingEmailService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EmailController extends Controller
{
    use ApiResponse;
    use Paginates;

    public function index(Request $request): JsonResponse
    {
        $query = OutgoingEmail::query()->where('user_id', $request->user()->id);

        if ($search = trim((string) $request->query('q', ''))) {
            $query->where(fn ($inner) => $inner
                ->where('subject', 'like', '%'.$search.'%')
                ->orWhere('to_addresses', 'like', '%'.$search.'%'));
        }

        if ($status = $request->query('status')) {
            $query->where('status', $status);
        }

        if ($request->filled('date_from')) {
            $query->where('created_at', '>=', $request->date('date_from'));
        }
        if ($request->filled('date_to')) {
            $query->where('created_at', '<=', $request->date('date_to')->endOfDay());
        }

        $sort = (string) $request->query('sort', 'latest');
        $query->when($sort === 'oldest', fn ($q) => $q->orderBy('created_at'), fn ($q) => $q->orderByDesc('created_at'));

        $result = $this->paginated($query, $request, OutgoingEmailResource::class, 50);

        return response()->json($this->ok($result['data'], 'Riwayat email berhasil diambil.', $result['meta']), 200);
    }

    public function show(Request $request, OutgoingEmail $outgoingEmail): JsonResponse
    {
        $email = $this->owned($request, $outgoingEmail);

        return response()->json($this->ok([
            'email' => new OutgoingEmailResource($email->fresh()),
        ], 'Email berhasil diambil.'), 200);
    }

    public function store(StoreMobileOutgoingEmailRequest $request): JsonResponse
    {
        [$email, $replayed] = app(OutgoingEmailService::class)->createWithIdempotency(
            $request->user(),
            $request->validated(),
            $request->file('attachments') ?? [],
            $request->input('idempotency_key'),
        );

        return response()->json($this->ok([
            'email' => new OutgoingEmailResource($email->fresh()),
            'replayed' => $replayed,
        ], $replayed ? 'Email sudah ada; permintaan tidak diulang.' : 'Email berhasil dibuat.'), $replayed ? 200 : 201);
    }

    public function send(Request $request, OutgoingEmail $outgoingEmail): JsonResponse
    {
        $email = $this->owned($request, $outgoingEmail);
        $updated = app(OutgoingEmailService::class)->sendDraft($request->user(), $email);

        return response()->json($this->ok([
            'email' => new OutgoingEmailResource($updated->fresh()),
        ], 'Draft email dikirim.'), 200);
    }

    public function resend(Request $request, OutgoingEmail $outgoingEmail): JsonResponse
    {
        $email = $this->owned($request, $outgoingEmail);
        $updated = app(OutgoingEmailService::class)->resend($request->user(), $email);

        return response()->json($this->ok([
            'email' => new OutgoingEmailResource($updated->fresh()),
        ], 'Email dikirim ulang.'), 200);
    }

    public function attachment(Request $request, OutgoingEmail $outgoingEmail, int $attachment): Response
    {
        $email = $this->owned($request, $outgoingEmail);

        return app(EmailAttachmentService::class)->download($email, $attachment);
    }

    private function owned(Request $request, OutgoingEmail $email): OutgoingEmail
    {
        if ($email->user_id !== $request->user()->id) {
            abort(404);
        }

        return $email;
    }
}
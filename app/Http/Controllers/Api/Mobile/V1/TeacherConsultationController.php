<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Mobile\V1;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Api\Mobile\V1\Concerns\ApiResponse;
use App\Http\Controllers\Api\Mobile\V1\Concerns\Paginates;
use App\Http\Requests\Consultation\SendConsultationMessageRequest;
use App\Http\Resources\Mobile\TeacherConsultationMessageResource;
use App\Http\Resources\Mobile\TeacherConsultationResource;
use App\Models\TeacherConsultation;
use App\Services\Consultation\ConsultationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TeacherConsultationController extends Controller
{
    use ApiResponse;
    use Paginates;

    public function index(Request $request): JsonResponse
    {
        $query = TeacherConsultation::query()
            ->where('teacher_user_id', $request->user()->id)
            ->with(['student', 'classroom', 'teacher'])
            ->withCount(['messages'])
            ->withCount(['messages as unread_count' => fn ($query) => $query
                ->where('sender_user_id', '!=', $request->user()->id)
                ->whereNull('read_at')])
            ->orderByDesc('last_message_at');

        $result = $this->paginated($query, $request, TeacherConsultationResource::class, 20);

        return response()->json($this->ok($result['data'], 'Daftar konsultasi guru berhasil diambil.', $result['meta']), 200);
    }

    public function show(Request $request, string $consultation): JsonResponse
    {
        $model = TeacherConsultation::query()
            ->with(['student', 'classroom', 'teacher', 'messages.sender'])
            ->where('teacher_user_id', $request->user()->id)
            ->findOrFail($consultation);

        app(ConsultationService::class)->markMessagesRead($model, $request->user());
        $model->load('messages.sender');

        return response()->json($this->ok([
            'consultation' => new TeacherConsultationResource($model->loadCount('messages')),
            'messages' => TeacherConsultationMessageResource::collection($model->messages->sortBy('id')),
        ], 'Detail konsultasi berhasil diambil.'), 200);
    }

    public function store(SendConsultationMessageRequest $request, string $consultation): JsonResponse
    {
        $model = TeacherConsultation::query()
            ->with(['student', 'classroom', 'teacher'])
            ->where('teacher_user_id', $request->user()->id)
            ->findOrFail($consultation);

        $this->authorize('reply', $model);
        $body = trim($request->validated('message'));
        $last = $model->messages()->where('sender_user_id', $request->user()->id)->latest('id')->first();

        if ($last !== null && $last->body === $body && $last->created_at->gte(now()->subMinutes(2))) {
            $model->load('student', 'classroom', 'teacher');

            return response()->json($this->ok([
                'message' => new TeacherConsultationMessageResource($last),
                'consultation' => new TeacherConsultationResource($model),
                'duplicated' => true,
            ], 'Pesan telah terkirim.', [], 200), 200);
        }

        $message = app(ConsultationService::class)->send($model, $request->user(), $body);
        $model->load('student', 'classroom', 'teacher');

        return response()->json($this->ok([
            'message' => new TeacherConsultationMessageResource($message->load('sender')),
            'consultation' => new TeacherConsultationResource($model->loadCount('messages')),
            'duplicated' => false,
        ], 'Jawaban telah dikirim kepada orang tua/wali.', [], 201), 201);
    }

    public function messages(Request $request, string $consultation): JsonResponse
    {
        $model = TeacherConsultation::query()
            ->with(['student', 'classroom', 'teacher'])
            ->where('teacher_user_id', $request->user()->id)
            ->findOrFail($consultation);

        $this->authorize('view', $model);
        app(ConsultationService::class)->markMessagesRead($model, $request->user());

        $after = max(0, (int) $request->query('after', 0));
        $messages = $model->messages()
            ->with('sender')
            ->where('id', '>', $after)
            ->orderBy('id')
            ->limit(100)
            ->get();

        return response()->json($this->ok([
            'messages' => TeacherConsultationMessageResource::collection($messages),
            'after' => $after,
        ], 'Pesan konsultasi berhasil diambil.'), 200);
    }
}
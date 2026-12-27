<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Enums\ContactMessageStatus;
use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * «رسائل التواصل» في برنامج الإدارة — ما وصل من «تواصل معنا» في الموقع، خلف `institutes.manage`.
 *
 * كطلبات التسجيل: جدولٌ لا يُزامَن ولا يخصّ معهداً، فيُقرأ من الشبكة.
 */
class ContactMessageAdminController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $status = ContactMessageStatus::tryFrom((string) $request->query('status'));

        $page = ContactMessage::query()
            ->with('handler:id,first_name,last_name')
            ->when($status, fn ($query, ContactMessageStatus $status) => $query->where('status', $status->value))
            ->latest()
            ->latest('id')
            ->paginate(50);

        return response()->json([
            'data' => array_map(self::payload(...), $page->items()),
            'meta' => ['current_page' => $page->currentPage(), 'last_page' => $page->lastPage(), 'total' => $page->total()],
        ]);
    }

    /**
     * العودةُ إلى «جديدة» تمحو من تعامل معها ووقتَه، كما في اللوحة.
     */
    public function update(Request $request, ContactMessage $message): JsonResponse
    {
        $status = ContactMessageStatus::from($request->validate([
            'status' => ['required', Rule::enum(ContactMessageStatus::class)],
        ])['status']);

        $isNew = $status === ContactMessageStatus::New;

        $message->update([
            'status' => $status,
            'handled_by' => $isNew ? null : $request->user()->id,
            'handled_at' => $isNew ? null : now(),
        ]);

        return response()->json(['data' => self::payload($message->load('handler:id,first_name,last_name'))]);
    }

    public function destroy(ContactMessage $message): JsonResponse
    {
        $message->delete();

        return response()->json(status: 204);
    }

    /**
     * @return array<string, mixed>
     */
    private static function payload(ContactMessage $message): array
    {
        return [
            'id' => $message->id,
            'name' => $message->name,
            'phone' => $message->phone,
            'email' => $message->email,
            'subject_label' => $message->subject->label(),
            'message' => $message->message,
            'status' => $message->status->value,
            'status_label' => $message->status->label(),
            'handler' => $message->handler?->name,
            'created_at' => $message->created_at?->toIso8601String(),
        ];
    }
}

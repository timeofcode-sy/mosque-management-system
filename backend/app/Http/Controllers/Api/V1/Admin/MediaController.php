<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\ReplaceStoredImage;
use App\Http\Controllers\Controller;
use App\Models\Announcement;
use App\Models\Institute;
use App\Models\Student;
use App\Models\Teacher;
use App\Support\ApiScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * الصورُ من برنامج الإدارة: صورةُ الطالب، وصورةُ الأستاذ، وشعارُ المعهد العامل — رفعاً واستبدالاً وحذفاً.
 *
 * **لماذا REST لا نوعُ عمليةٍ في `sync/push`؟** لأن الملفَّ لا يُحمل في دفعة JSON: صورٌ عدّة في
 * دفعةٍ واحدة تتجاوز سقفَ الطلب على الخادم، وترميزُها base64 يزيدها الثلث. فالجهازُ يصفّها في
 * طابوره كأيّ عملية — بترتيبها بعد `student.save` الذي أنشأ الطالب — ثم يرسل كلَّ صورةٍ في طلبٍ
 * multipart مستقلّ بعد الدفعة ([SYNC-PROTOCOL.md §3.4]). والتكرارُ آمنٌ بـ`upload_uuid`
 * ([ReplaceStoredImage])، والأثرُ يعود إلى بقية الأجهزة في `sync/pull` لأن الجداولَ الثلاثة تُزامَن.
 *
 * والحرّاسُ حرّاسُ استمارة كلٍّ منها: `students.manage` و`teachers.manage` و`settings.manage`.
 */
class MediaController extends Controller
{
    public function storeStudentPhoto(Request $request, string $uuid, ReplaceStoredImage $images): JsonResponse
    {
        $student = $this->student($request, $uuid);
        $validated = $request->validate(ReplaceStoredImage::rules(), attributes: ['image' => 'الصورة']);

        $path = $images->store($student, 'photo_path', 'students', $request->file('image'), $validated['upload_uuid'] ?? null);

        return response()->json(['data' => ['photo_path' => $path]]);
    }

    public function destroyStudentPhoto(Request $request, string $uuid, ReplaceStoredImage $images): JsonResponse
    {
        $images->remove($this->student($request, $uuid), 'photo_path');

        return response()->json(['data' => ['photo_path' => null]]);
    }

    public function storeTeacherPhoto(Request $request, string $uuid, ReplaceStoredImage $images): JsonResponse
    {
        $teacher = $this->teacher($request, $uuid);
        $validated = $request->validate(ReplaceStoredImage::rules(), attributes: ['image' => 'الصورة']);

        $path = $images->store($teacher, 'photo_path', 'teachers', $request->file('image'), $validated['upload_uuid'] ?? null);

        return response()->json(['data' => ['photo_path' => $path]]);
    }

    public function destroyTeacherPhoto(Request $request, string $uuid, ReplaceStoredImage $images): JsonResponse
    {
        $images->remove($this->teacher($request, $uuid), 'photo_path');

        return response()->json(['data' => ['photo_path' => null]]);
    }

    /**
     * شعارُ **المعهد العامل** — في مجلّد `institutes` الذي ترفع إليه اللوحة (InstituteForm).
     */
    public function storeLogo(Request $request, ReplaceStoredImage $images): JsonResponse
    {
        $institute = $this->institute($request);
        $validated = $request->validate(ReplaceStoredImage::rules(), attributes: ['image' => 'الشعار']);

        $path = $images->store($institute, 'logo_path', 'institutes', $request->file('image'), $validated['upload_uuid'] ?? null);

        return response()->json(['data' => ['logo_path' => $path]]);
    }

    public function destroyLogo(Request $request, ReplaceStoredImage $images): JsonResponse
    {
        $images->remove($this->institute($request), 'logo_path');

        return response()->json(['data' => ['logo_path' => null]]);
    }

    private function institute(Request $request): Institute
    {
        return ApiScope::for($request->user())->institute();
    }

    /** محصورٌ بالمعهد العامل: معرّفُ طالبٍ من معهدٍ آخر 404 كأنه لا وجود له. */
    private function student(Request $request, string $uuid): Student
    {
        return Student::query()->where('institute_id', $this->institute($request)->id)->where('uuid', $uuid)->firstOrFail();
    }

    /**
     * 🔄 1.1.0 — صورةُ الإعلان: تُرفع بعد حفظه (الإعلاناتُ متّصلة)، وتستبدل ما قبلها.
     */
    public function storeAnnouncementImage(Request $request, string $uuid, ReplaceStoredImage $images): JsonResponse
    {
        $announcement = $this->announcement($request, $uuid);
        $validated = $request->validate(ReplaceStoredImage::rules(), attributes: ['image' => 'الصورة']);

        $path = $images->store($announcement, 'image_path', 'announcements', $request->file('image'), $validated['upload_uuid'] ?? null);

        return response()->json(['data' => ['image_path' => $path]]);
    }

    public function destroyAnnouncementImage(Request $request, string $uuid, ReplaceStoredImage $images): JsonResponse
    {
        $images->remove($this->announcement($request, $uuid), 'image_path');

        return response()->json(['data' => ['image_path' => null]]);
    }

    private function announcement(Request $request, string $uuid): Announcement
    {
        return Announcement::query()->where('institute_id', $this->institute($request)->id)->where('uuid', $uuid)->firstOrFail();
    }

    private function teacher(Request $request, string $uuid): Teacher
    {
        return Teacher::query()->where('institute_id', $this->institute($request)->id)->where('uuid', $uuid)->firstOrFail();
    }
}

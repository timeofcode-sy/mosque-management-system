<?php

namespace App\Http\Controllers\Api\V1\Admin;

use App\Actions\ImportIntoOwnInstitute;
use App\Http\Controllers\Controller;
use App\Http\Controllers\InstituteWorkbookController as PanelWorkbook;
use App\Queries\InstituteWorkbookQuery;
use App\Support\ApiScope;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * ✅ م.11.8b — مصنّفُ المعهد العامل من التطبيق: النموذجُ الفارغ، وتصديرُ المعهد، والإضافةُ إليه من Excel.
 *
 * الملفُّ نفسُه الذي تُنزّله اللوحة (InstituteWorkbookController)، والاستيرادُ نفسُه (ImportIntoOwnInstitute):
 * `dry_run=1` يتحقّق ويعدّ بلا كتابة، وبلا العلامة يكتب. والمصنّفُ المرفوض تقريرٌ لا فشل: 200 بأخطائه (`imported: false`)،
 * و422 للرفع نفسه وحده (ليس xlsx، أو أكبر من الحدّ).
 */
class InstituteWorkbookController extends Controller
{
    public function template(PanelWorkbook $workbook): BinaryFileResponse
    {
        return $workbook->template();
    }

    public function export(Request $request, PanelWorkbook $workbook, InstituteWorkbookQuery $query): BinaryFileResponse
    {
        return $workbook->export(ApiScope::for($request->user())->institute(), $query);
    }

    public function import(Request $request, ImportIntoOwnInstitute $import): JsonResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'file', 'max:'.ImportIntoOwnInstitute::MAX_KILOBYTES, 'mimes:xlsx'],
            'dry_run' => ['sometimes', 'boolean'],
        ], attributes: ['file' => 'الملف']);

        $result = $import->handle(
            $request->user(),
            ApiScope::for($request->user())->institute(),
            $validated['file']->getRealPath(),
            $request->boolean('dry_run'),
        );

        return response()->json(['data' => $result]);
    }
}

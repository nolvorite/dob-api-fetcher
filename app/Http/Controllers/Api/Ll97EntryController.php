<?php

namespace App\Http\Controllers\Api;

use App\Actions\Ll97\ImportLl97Spreadsheet;
use App\Http\Controllers\Controller;
use App\Models\Ll97Entry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class Ll97EntryController extends Controller
{
    /**
     * GET /api/ll97-entries — every entry from the last import, in spreadsheet order.
     */
    public function index(): JsonResponse
    {
        $entries = Ll97Entry::query()->orderBy('id')->get();

        return response()->json([
            'count' => $entries->count(),
            'imported_at' => $entries->first()?->created_at?->toIso8601String(),
            'data' => $entries,
        ]);
    }

    /**
     * POST /api/ll97-entries/import — multipart upload, field "file" (.xlsx).
     * Truncates ll97_entries and refills it from the spreadsheet.
     */
    public function import(Request $request, ImportLl97Spreadsheet $importer): JsonResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'max:10240'],
        ]);

        $file = $request->file('file');
        if (strtolower($file->getClientOriginalExtension()) !== 'xlsx') {
            throw ValidationException::withMessages(['file' => 'The file must be an .xlsx spreadsheet.']);
        }

        $imported = $importer->handle($file->getRealPath());

        $entries = Ll97Entry::query()->orderBy('id')->get();

        $message = "Imported {$imported} entr".($imported === 1 ? 'y' : 'ies').'.';
        foreach ($importer->skipped as $skipped) {
            $message .= " Last row ({$skipped['row']}) skipped: not valid data.";
        }

        return response()->json([
            'message' => $message,
            // The last row, when it wasn't valid data (usually the template's notes row), with why
            'skipped' => $importer->skipped,
            'count' => $entries->count(),
            'imported_at' => $entries->first()?->created_at?->toIso8601String(),
            'data' => $entries,
        ], 201);
    }

    /**
     * PUT /api/ll97-entries/{ll97Entry}/payment-object — JSON body { "data": localLaw97PaymentObject }.
     * Saves the DOB NOW application created for this entry.
     */
    public function savePaymentObject(Request $request, Ll97Entry $ll97Entry): JsonResponse
    {
        $request->validate([
            'data' => ['required', 'array'],
            'data.LocalLaw97PaymentId' => ['required', 'uuid'],
        ]);

        $ll97Entry->update(['ll97_payment_object_data' => $request->input('data')]);

        return response()->json(['data' => $ll97Entry]);
    }
}

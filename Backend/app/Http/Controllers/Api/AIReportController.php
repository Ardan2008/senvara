<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\AI\AIReportExportService;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class AIReportController extends Controller
{
    public function export(
        Request $request,
        int $conversation,
        int $message,
        string $format,
        AIReportExportService $exports
    ) {
        if (! in_array($format, ['pdf', 'xlsx'], true)) {
            return response()->json(['status' => 'error', 'message' => 'Unsupported report format.'], 422);
        }

        /** @var User $owner */
        $owner = $request->user();
        $assistantMessage = $owner->aiConversations()
            ->whereKey($conversation)
            ->firstOrFail()
            ->messages()
            ->whereKey($message)
            ->where('role', 'assistant')
            ->firstOrFail();

        try {
            $document = $exports->documentFor($assistantMessage, $owner);
        } catch (RuntimeException) {
            return response()->json([
                'status' => 'error',
                'message' => 'This response does not contain a complete supported report snapshot.',
            ], 422);
        } catch (Throwable) {
            return response()->json([
                'status' => 'error',
                'message' => 'The report could not be generated. Please try again.',
            ], 500);
        }

        try {
            $contents = $format === 'pdf' ? $exports->pdf($document) : $exports->xlsx($document);
        } catch (Throwable) {
            return response()->json([
                'status' => 'error',
                'message' => 'The report could not be generated. Please try again.',
            ], 500);
        }

        $extension = $format === 'pdf' ? 'pdf' : 'xlsx';
        $filename = 'senvara-'.Str::slug($document['title']).'-message-'.$assistantMessage->id.'.'.$extension;
        $mime = $format === 'pdf'
            ? 'application/pdf'
            : 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet';

        return response($contents, 200, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}

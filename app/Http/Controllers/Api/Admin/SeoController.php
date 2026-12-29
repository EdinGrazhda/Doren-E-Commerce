<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Jobs\RunSeoAudit;
use App\Models\SeoAuditRun;
use App\Services\StorefrontActivity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Throwable;

class SeoController extends Controller
{
    public function index(): JsonResponse
    {
        // A check takes seconds. One that stopped halfway must not block the button forever.
        SeoAuditRun::query()
            ->whereIn('status', ['queued', 'running'])
            ->where('created_at', '<', now()->subMinutes(10))
            ->update([
                'status' => 'failed',
                'failure_message' => 'The check stopped before it finished. Run it again.',
                'completed_at' => now(),
            ]);

        return response()->json([
            'data' => [
                'runs' => SeoAuditRun::query()
                    ->latest('id')
                    ->limit(max(1, min(50, (int) config('seo.audit.history_limit', 20))))
                    ->get(),
                'automation_enabled' => (bool) config('seo.audit.enabled', false),
                'scope' => 'Checks products, collections and settings, and opens the main public pages the way a search engine does. Google rankings and AI answers are not measured.',
                'external_data_available' => false,
            ],
        ]);
    }

    public function activity(Request $request, StorefrontActivity $activity): JsonResponse
    {
        $validated = $request->validate(['days' => ['sometimes', 'integer', 'in:7,30,90']]);

        return response()->json(['data' => $activity->report((int) ($validated['days'] ?? 30))]);
    }

    public function store(Request $request): JsonResponse
    {
        $run = SeoAuditRun::create([
            'source' => 'admin',
            'triggered_by' => $request->user()->id,
        ]);

        try {
            // The live server has no permanent queue worker.
            RunSeoAudit::dispatchAfterResponse($run->id);
        } catch (Throwable $exception) {
            (new RunSeoAudit($run->id))->failed($exception);
            report($exception);

            return response()->json(['message' => 'The audit could not be started. Please try again later.'], 503);
        }

        return response()->json(['data' => ['run' => $run->refresh()]], 202);
    }
}

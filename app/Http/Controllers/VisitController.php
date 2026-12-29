<?php

namespace App\Http\Controllers;

use App\Http\Requests\StoreVisitRequest;
use App\Services\StorefrontActivity;
use Illuminate\Http\Response;

class VisitController extends Controller
{
    public function __invoke(StoreVisitRequest $request, StorefrontActivity $activity): Response
    {
        $activity->recordVisit(
            $request->string('path')->value(),
            $request->boolean('entry'),
            $request->input('referrer'),
            (string) $request->ip(),
            (string) $request->userAgent(),
            $request->getHost(),
        );

        return response()->noContent();
    }
}

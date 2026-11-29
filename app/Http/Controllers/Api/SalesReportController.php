<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\SalesReportRequest;
use App\Services\SalesReportService;
use Illuminate\Http\JsonResponse;

class SalesReportController extends Controller
{
    public function __invoke(SalesReportRequest $request, SalesReportService $service): JsonResponse
    {
        return response()->json([
            'data' => $service->topProducts(
                $request->validated('start_date'),
                $request->validated('end_date'),
            ),
        ]);
    }
}

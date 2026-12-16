<?php

namespace App\Http\Controllers\Api\Backoffice;

use App\Http\Controllers\Controller;
use App\Http\Resources\BaseApiResource;
use App\Services\Contracts\DashboardServiceInterface;
use Illuminate\Http\JsonResponse;

class DashboardController extends Controller
{
    public function __construct(
        private readonly DashboardServiceInterface $dashboardService,
    ) {}

    public function summary(): JsonResponse
    {
        return BaseApiResource::messageResponse(
            'Dashboard summary retrieved successfully.',
            $this->dashboardService->getSummary(),
        );
    }
}

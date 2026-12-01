<?php

declare(strict_types=1);

namespace App\Http\Controllers\Api\Analytics;

use App\Http\Controllers\Controller;
use App\Support\Sales\Tv\Board;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

final class TvBoardController extends Controller
{
    public function __invoke(Request $request, Board $board): JsonResponse
    {
        abort_unless(Gate::any(['analytics.view', 'analytics.tv.view']), 403);
        $input = $request->validate(['period' => ['nullable', 'date_format:Y-m']]);
        $month = isset($input['period']) ? CarbonImmutable::createFromFormat('!Y-m', $input['period'], 'Europe/Moscow') : CarbonImmutable::now('Europe/Moscow')->startOfMonth();
        abort_if($month->greaterThan(CarbonImmutable::now('Europe/Moscow')->endOfMonth()), 422, 'Будущий месяц пока недоступен.');

        return response()->json(['data' => $board->forMonth($month)])->header('Cache-Control', 'private, no-store');
    }
}

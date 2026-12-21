<?php

namespace App\Http\Controllers\Admin;

use App\Calling\Admin\CallAnalysis;
use App\Http\Controllers\Controller;
use App\Models\Team;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;

/** The platform's calls as trends, for the admin. */
class AnalysisController extends Controller
{
    public function index(Request $request, CallAnalysis $analysis): Response
    {
        $filters = $request->validate([
            'workspace' => ['nullable', 'integer'],
            'days' => ['nullable', Rule::in([7, 30, 90])],
            'tests' => ['nullable', 'boolean'],
        ]);
        $days = (int) ($filters['days'] ?? 30);
        $teamId = isset($filters['workspace']) ? (int) $filters['workspace'] : null;
        $withTests = (bool) ($filters['tests'] ?? false);

        return Inertia::render('admin/Analysis', [
            'filters' => ['workspace' => $teamId, 'days' => $days, 'tests' => $withTests],
            'workspaces' => Team::query()->orderBy('name')->limit(300)->get(['id', 'name']),
            'report' => $analysis->report($teamId, $days, $withTests),
        ]);
    }
}

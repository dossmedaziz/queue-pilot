<?php

namespace Dossmedaziz\QueuePilot\Http\Controllers;

use Dossmedaziz\QueuePilot\Repositories\JobRepository;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Options for the searchable "job class" filter.
 */
class JobClassesController
{
    public function __invoke(Request $request, JobRepository $jobs): JsonResponse
    {
        $search = $request->query('search');

        return new JsonResponse([
            'data' => $jobs->jobClasses(is_string($search) ? trim($search) : null, 50),
        ]);
    }
}

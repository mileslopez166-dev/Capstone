<?php

namespace App\Http\Controllers;

use App\Support\DeploymentReadiness;

class HealthController extends Controller
{
    public function __invoke(DeploymentReadiness $readiness)
    {
        $ready = $readiness->schemaIsCurrent();

        return response()->json(['status' => $ready ? 'ok' : 'unavailable'], $ready ? 200 : 503)
            ->header('Cache-Control', 'no-store');
    }
}

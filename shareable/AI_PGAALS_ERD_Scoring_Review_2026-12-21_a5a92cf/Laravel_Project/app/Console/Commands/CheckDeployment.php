<?php

namespace App\Console\Commands;

use App\Support\DeploymentReadiness;
use Illuminate\Console\Command;

class CheckDeployment extends Command
{
    protected $signature = 'deployment:check {--schema : Require every migration to be applied} {--services : Authenticate with the ML service}';

    protected $description = 'Check release configuration without printing credentials or learner information';

    public function handle(DeploymentReadiness $readiness): int
    {
        $checks = $readiness->checks((bool) $this->option('schema'), (bool) $this->option('services'));
        foreach ($checks as $label => $passed) {
            $this->line(($passed ? 'PASS: ' : 'FAIL: ').$label);
        }

        return in_array(false, $checks, true) ? self::FAILURE : self::SUCCESS;
    }
}

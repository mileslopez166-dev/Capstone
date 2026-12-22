<?php

namespace App\Console\Commands;

use App\Support\DatabaseSnapshot;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Throwable;

class PrepareDeployment extends Command
{
    protected $signature = 'deployment:prepare';

    protected $description = 'Validate, enter maintenance, back up MySQL and apply the release migrations';

    public function handle(DatabaseSnapshot $snapshot): int
    {
        if ($this->call('deployment:check', ['--services' => true]) !== self::SUCCESS) {
            return self::FAILURE;
        }
        if (DB::connection()->getDriverName() !== 'mysql') {
            $this->error('Release preparation requires the configured MySQL database.');

            return self::FAILURE;
        }
        $lock = 'pgaals-release-'.substr(hash('sha256', DB::connection()->getDatabaseName()), 0, 24);
        if ((int) DB::selectOne('SELECT GET_LOCK(?, 120) AS acquired', [$lock])->acquired !== 1) {
            $this->error('Another release is using this database.');

            return self::FAILURE;
        }
        try {
            if ($this->call('down', ['--retry' => 30]) !== self::SUCCESS) {
                return self::FAILURE;
            }
            $snapshot->create();
            $this->info('Private database backup completed. Existing application key retained.');
            if ($this->call('migrate', ['--force' => true, '--no-interaction' => true]) !== self::SUCCESS) {
                return self::FAILURE;
            }
            if ($this->call('deployment:check', ['--schema' => true, '--services' => true]) !== self::SUCCESS) {
                return self::FAILURE;
            }
            $this->info('Release prepared. The web container resumes traffic after its final checks.');

            return self::SUCCESS;
        } catch (Throwable $exception) {
            report($exception);
            $this->error('Release preparation failed. Maintenance stays enabled; review the private server logs.');

            return self::FAILURE;
        } finally {
            DB::selectOne('SELECT RELEASE_LOCK(?) AS released', [$lock]);
        }
    }
}

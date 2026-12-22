<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;
use RuntimeException;
use Symfony\Component\Process\Process;
use Throwable;

class DatabaseSnapshot
{
    public function create(): string
    {
        $connection = DB::connection();
        if ($connection->getDriverName() !== 'mysql') {
            throw new RuntimeException('Release backups require MySQL.');
        }
        $config = $connection->getConfig();
        $directory = storage_path('app/private/deployment-backups');
        if (! is_dir($directory) && ! mkdir($directory, 0700, true) && ! is_dir($directory)) {
            throw new RuntimeException('Unable to create private backup directory.');
        }
        $path = $directory.'/'.gmdate('Ymd-His').'-'.bin2hex(random_bytes(6)).'.sql';
        $file = fopen($path, 'xb');
        if ($file === false) {
            throw new RuntimeException('Unable to create private backup file.');
        }
        chmod($path, 0600);
        try {
            $process = new Process([(string) config('deployment.dump_binary', 'mariadb-dump'), '--single-transaction', '--skip-lock-tables', '--no-tablespaces',
                '--hex-blob', '--protocol=TCP', '--host='.$config['host'], '--port='.($config['port'] ?? 3306),
                '--user='.$config['username'], '--', $config['database']], base_path(),
                ['MYSQL_PWD' => (string) ($config['password'] ?? '')]);
            $process->setTimeout(300)->run(function (string $type, string $data) use ($file, $process): void {
                if ($type === Process::OUT && fwrite($file, $data) !== strlen($data)) {
                    throw new RuntimeException('Unable to finish writing database backup.');
                }
                $process->clearOutput();
            });
            if (! $process->isSuccessful() || ftell($file) === 0) {
                throw new RuntimeException('Database backup failed; migrations were not started.');
            }
        } catch (Throwable $exception) {
            fclose($file);
            unlink($path);
            throw $exception;
        }
        fclose($file);

        return $path;
    }
}

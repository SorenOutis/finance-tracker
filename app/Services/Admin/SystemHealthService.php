<?php

namespace App\Services\Admin;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * Read-only health checks. No credentials, keys or secrets are ever returned.
 */
class SystemHealthService
{
    /**
     * @return array<string, array{label:string,status:string,detail:string}>
     */
    public function checks(): array
    {
        return [
            'application' => $this->application(),
            'database' => $this->database(),
            'queue' => $this->queue(),
            'scheduler' => $this->scheduler(),
            'storage' => $this->storage(),
        ];
    }

    /** @return array{label:string,status:string,detail:string} */
    private function application(): array
    {
        $down = app()->isDownForMaintenance();

        return [
            'label' => 'Application',
            'status' => $down ? 'warning' : 'ok',
            'detail' => $down
                ? 'Running in maintenance mode.'
                : 'Running normally · '.config('app.env').' · v'.config('app.version', 'dev'),
        ];
    }

    /** @return array{label:string,status:string,detail:string} */
    private function database(): array
    {
        try {
            DB::select('select 1');

            return [
                'label' => 'Database',
                'status' => 'ok',
                'detail' => 'Connected ('.DB::connection()->getDriverName().').',
            ];
        } catch (Throwable) {
            return [
                'label' => 'Database',
                'status' => 'error',
                'detail' => 'Connection failed.',
            ];
        }
    }

    /** @return array{label:string,status:string,detail:string} */
    private function queue(): array
    {
        $connection = (string) config('queue.default');
        $failed = 0;
        if (Schema::hasTable('failed_jobs')) {
            $failed = DB::table('failed_jobs')->count();
        }

        return [
            'label' => 'Queue',
            'status' => $failed > 0 ? 'warning' : 'ok',
            'detail' => "Connection: {$connection} · failed jobs: {$failed}.",
        ];
    }

    /** @return array{label:string,status:string,detail:string} */
    private function scheduler(): array
    {
        $heartbeat = Cache::get('scheduler:heartbeat');

        if (! $heartbeat) {
            return [
                'label' => 'Scheduler',
                'status' => 'warning',
                'detail' => 'No heartbeat yet. Run the scheduler (php artisan schedule:work or cron).',
            ];
        }

        return [
            'label' => 'Scheduler',
            'status' => 'ok',
            'detail' => 'Last heartbeat '.$heartbeat->diffForHumans().'.',
        ];
    }

    /** @return array{label:string,status:string,detail:string} */
    private function storage(): array
    {
        $path = storage_path();
        $writable = is_writable($path);
        $free = @disk_free_space($path);
        $freeLabel = $free !== false ? number_format($free / 1073741824, 1).' GB free' : 'free space unknown';

        return [
            'label' => 'Storage',
            'status' => $writable ? 'ok' : 'error',
            'detail' => ($writable ? 'Writable' : 'Not writable').' · '.$freeLabel.'.',
        ];
    }
}

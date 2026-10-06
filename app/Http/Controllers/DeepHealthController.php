<?php

namespace App\Http\Controllers;

use App\Support\Ops\OpsProbes;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * GET /health/deep — fuller readiness probe (DB, cache/Redis, queue depth,
 * failed jobs). Throttled; reports only ok/fail per check, never config or
 * exception messages. /up and /up/health are untouched.
 */
class DeepHealthController extends Controller
{
    private const MAX_QUEUE_DEPTH = 10_000;

    private const MAX_FAILED_JOBS = 100;

    public function __invoke(): JsonResponse
    {
        $checks = [
            'database' => $this->run(fn () => DB::connection()->getPdo() !== null),
            'cache' => $this->run(function (): bool {
                $token = Str::random(16);
                Cache::put('health:deep', $token, 5);

                return (string) Cache::get('health:deep') === $token;
            }),
            'queue_depth' => $this->run(fn () => OpsProbes::queueSize() < self::MAX_QUEUE_DEPTH),
            'failed_jobs' => $this->run(fn () => ! Schema::hasTable('failed_jobs')
                || DB::table('failed_jobs')->count() < self::MAX_FAILED_JOBS),
        ];

        $ok = ! in_array('fail', $checks, true);

        return response()->json([
            'status' => $ok ? 'ok' : 'degraded',
            'checks' => $checks,
        ], $ok ? 200 : 503);
    }

    private function run(callable $check): string
    {
        try {
            return $check() ? 'ok' : 'fail';
        } catch (\Throwable) {
            return 'fail';
        }
    }
}

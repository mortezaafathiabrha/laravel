<?php

use App\Models\Visit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Redis;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;

Route::get('/', function (Request $request) {
    // 1. Database connection & Visit model check
    $dbStatus = 'error';
    $dbMessage = '';
    $dbDriver = config('database.default');
    $dbName = config("database.connections.{$dbDriver}.database");
    $visitCount = 0;
    $recentVisits = [];

    try {
        DB::connection()->getPdo();

        if (! Schema::hasTable('visits')) {
            $dbStatus = 'connected (table missing)';
            $dbMessage = 'Connected to database, but "visits" table is not migrated yet. Run: php artisan migrate';
        } else {
            Visit::create([
                'path' => $request->getPathInfo(),
                'ip_address' => $request->ip(),
                'user_agent' => substr((string) $request->userAgent(), 0, 255),
                'message' => 'PaaS health & DB test visit',
            ]);

            $visitCount = Visit::count();
            $recentVisits = Visit::latest()->limit(5)->get();
            $dbStatus = 'connected';
            $dbMessage = "Connected ({$dbDriver}: {$dbName})";
        }
    } catch (\Throwable $e) {
        $dbStatus = 'error';
        $dbMessage = $e->getMessage();
    }

    // 2. Redis cache connection check
    $redisStatus = 'error';
    $redisMessage = '';
    $cacheViews = null;
    $lastCachedAt = null;
    $redisHost = config('database.redis.default.host');
    $redisPort = config('database.redis.default.port');

    try {
        Redis::connection()->ping();

        $cache = Cache::store('redis');
        $cacheViews = $cache->increment('paas_test_views');
        $lastCachedAt = $cache->remember('paas_test_cached_at', 60, fn () => now()->toDateTimeString());

        $redisStatus = 'connected';
        $redisMessage = "Connected ({$redisHost}:{$redisPort})";
    } catch (\Throwable $e) {
        $redisStatus = 'error';
        $redisMessage = $e->getMessage();
    }

    $dbBadgeColor = $dbStatus === 'connected' ? '#16a34a' : '#dc2626';
    $redisBadgeColor = $redisStatus === 'connected' ? '#16a34a' : '#dc2626';

    $visitsRows = '';
    foreach ($recentVisits as $visit) {
        $id = e((string) $visit->id);
        $ip = e((string) ($visit->ip_address ?? '-'));
        $msg = e((string) ($visit->message ?? '-'));
        $createdAt = e((string) $visit->created_at);
        $visitsRows .= "<tr><td>#{$id}</td><td>{$ip}</td><td>{$msg}</td><td>{$createdAt}</td></tr>";
    }

    if ($visitsRows === '') {
        $visitsRows = '<tr><td colspan="4" style="text-align:center;color:#64748b;">No visits recorded yet</td></tr>';
    }

    $dbStatusEsc = e($dbStatus);
    $dbMessageEsc = e($dbMessage);
    $redisStatusEsc = e($redisStatus);
    $redisMessageEsc = e($redisMessage);
    $cacheViewsEsc = e((string) ($cacheViews ?? 'N/A'));
    $lastCachedAtEsc = e((string) ($lastCachedAt ?? 'N/A'));

    return response(<<<HTML
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laravel PaaS Test - DB & Redis</title>
    <style>
        body { font-family: system-ui, -apple-system, sans-serif; background: #0f172a; color: #e2e8f0; margin: 0; padding: 32px 16px; }
        .container { max-width: 820px; margin: 0 auto; }
        h1 { margin: 0 0 8px; color: #fff; }
        .subtitle { color: #94a3b8; margin: 0 0 24px; }
        .grid { display: grid; grid-template-columns: repeat(auto-fit, minmax(300px, 1fr)); gap: 16px; margin-bottom: 24px; }
        .card { background: #1e293b; border: 1px solid #334155; border-radius: 12px; padding: 20px; }
        .card h2 { margin: 0 0 12px; font-size: 1.1rem; display: flex; justify-content: space-between; align-items: center; }
        .badge { padding: 4px 10px; border-radius: 999px; font-size: 0.75rem; font-weight: 600; color: #fff; text-transform: uppercase; }
        .meta { font-size: 0.9rem; color: #cbd5e1; word-break: break-word; margin: 6px 0; }
        table { width: 100%; border-collapse: collapse; font-size: 0.9rem; }
        th, td { text-align: left; padding: 10px 8px; border-bottom: 1px solid #334155; }
        th { color: #94a3b8; font-weight: 600; }
    </style>
</head>
<body>
    <div class="container">
        <h1>Laravel PaaS Test</h1>
        <p class="subtitle">Database (Eloquent Model) &amp; Redis Cache connectivity check</p>

        <div class="grid">
            <div class="card">
                <h2>
                    Database
                    <span class="badge" style="background: {$dbBadgeColor};">{$dbStatusEsc}</span>
                </h2>
                <p class="meta"><strong>Info:</strong> {$dbMessageEsc}</p>
                <p class="meta"><strong>Total Visits (Visit Model):</strong> {$visitCount}</p>
            </div>

            <div class="card">
                <h2>
                    Redis Cache
                    <span class="badge" style="background: {$redisBadgeColor};">{$redisStatusEsc}</span>
                </h2>
                <p class="meta"><strong>Info:</strong> {$redisMessageEsc}</p>
                <p class="meta"><strong>Cached Page Views:</strong> {$cacheViewsEsc}</p>
                <p class="meta"><strong>Cached Timestamp (60s TTL):</strong> {$lastCachedAtEsc}</p>
            </div>
        </div>

        <div class="card">
            <h2>Recent Visits (from Database)</h2>
            <table>
                <thead>
                    <tr>
                        <th>ID</th>
                        <th>IP</th>
                        <th>Message</th>
                        <th>Created At</th>
                    </tr>
                </thead>
                <tbody>
                    {$visitsRows}
                </tbody>
            </table>
        </div>
    </div>
</body>
</html>
HTML);
});

Route::get('/health', function () {
    $dbOk = false;
    $redisOk = false;

    try {
        DB::connection()->getPdo();
        $dbOk = true;
    } catch (\Throwable) {
    }

    try {
        Redis::connection()->ping();
        $redisOk = true;
    } catch (\Throwable) {
    }

    return response()->json([
        'status' => ($dbOk && $redisOk) ? 'ok' : 'degraded',
        'database' => $dbOk,
        'redis' => $redisOk,
    ], ($dbOk && $redisOk) ? 200 : 503);
});

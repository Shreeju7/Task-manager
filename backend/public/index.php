<?php
declare(strict_types=1);

require __DIR__ . '/../src/autoload.php';

use App\{ApiException, Env, Http};
use App\Controllers\{AdminController, AuthController, TaskController};

Env::load(__DIR__ . '/../.env');

header('X-Content-Type-Options: nosniff');
header('Cache-Control: no-store');

// Optional CORS (only if the SPA is served from a different origin than the API).
$origin = $_SERVER['HTTP_ORIGIN'] ?? '';
$allowed = Env::get('CORS_ORIGIN', '');
if ($allowed !== '' && $origin === $allowed) {
    header("Access-Control-Allow-Origin: $origin");
    header('Access-Control-Allow-Credentials: true');
    header('Access-Control-Allow-Headers: Content-Type, Authorization');
    header('Access-Control-Allow-Methods: GET, POST, PUT, PATCH, DELETE, OPTIONS');
    header('Vary: Origin');
}
$method = $_SERVER['REQUEST_METHOD'];
if ($method === 'OPTIONS') Http::noContent();

// [method, path regex, handler]
$routes = [
    ['POST',   '#^/auth/register$#',   [AuthController::class, 'register']],
    ['POST',   '#^/auth/login$#',      [AuthController::class, 'login']],
    ['POST',   '#^/auth/refresh$#',    [AuthController::class, 'refresh']],
    ['POST',   '#^/auth/logout$#',     [AuthController::class, 'logout']],
    ['GET',    '#^/auth/me$#',         [AuthController::class, 'me']],
    ['GET',    '#^/tasks$#',           [TaskController::class, 'index']],
    ['POST',   '#^/tasks$#',           [TaskController::class, 'create']],
    ['GET',    '#^/tasks/(\d+)$#',     [TaskController::class, 'show']],
    ['PUT',    '#^/tasks/(\d+)$#',     [TaskController::class, 'update']],
    ['PATCH',  '#^/tasks/(\d+)$#',     [TaskController::class, 'update']],
    ['DELETE', '#^/tasks/(\d+)$#',     [TaskController::class, 'destroy']],
    ['GET',    '#^/users$#',           [AdminController::class, 'users']],
    ['GET',    '#^/admin/stats$#',     [AdminController::class, 'stats']],
    ['GET',    '#^/admin/audit-logs$#', [AdminController::class, 'auditLogs']],
];

try {
    $path = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH) ?: '/';
    $path = '/' . trim(preg_replace('#^/api#', '', $path), '/');
    $pathMatched = false;
    foreach ($routes as [$m, $regex, $handler]) {
        if (!preg_match($regex, $path, $matches)) continue;
        $pathMatched = true;
        if ($m !== $method) continue;
        $handler(...array_slice($matches, 1));
    }
    throw $pathMatched ? new ApiException(405, 'Method not allowed') : new ApiException(404, 'Route not found');
} catch (ApiException $e) {
    Http::json(['error' => ['message' => $e->getMessage(), 'details' => (object) $e->details]], $e->status);
} catch (\Throwable $e) {
    error_log((string) $e);
    // Http::json(['error' => ['message' => 'Internal server error']], 500);   // never leak internals
    Http::json(['error' => ['message' => 'DEBUG: ' . $e->getMessage()]], 500);
}

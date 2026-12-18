<?php

declare(strict_types=1);

namespace Devixa\License;

use Devixa\License\Admin\AdminController;
use Devixa\License\Api\ApiController;
use Devixa\License\Http\Request;
use Devixa\License\Http\Response;

final class App
{
    /** [method, pattern, handler] — {id} matches digits, {version} a version string. */
    private const ROUTES = [
        ['GET', '/up', [ApiController::class, 'up']],
        ['GET', '/api/v1/public-key', [ApiController::class, 'publicKey']],
        ['POST', '/api/v1/activate', [ApiController::class, 'activate']],
        ['POST', '/api/v1/refresh', [ApiController::class, 'refresh']],
        ['POST', '/api/v1/deactivate', [ApiController::class, 'deactivate']],
        ['GET', '/api/pos/latest', [ApiController::class, 'latest']],
        ['GET', '/api/pos/download/{version}', [ApiController::class, 'download']],
        ['GET', '/api/agent/latest', [ApiController::class, 'agentLatest']],
        ['GET', '/api/agent/download/{version}', [ApiController::class, 'agentDownload']],
        ['GET', '/api/runtime/latest', [ApiController::class, 'runtimeLatest']],
        ['GET', '/api/runtime/download/{version}', [ApiController::class, 'runtimeDownload']],
        ['POST', '/api/v1/releases', [ApiController::class, 'releaseUpload']],

        ['GET', '/', [AdminController::class, 'home']],
        ['GET', '/admin/login', [AdminController::class, 'loginForm']],
        ['POST', '/admin/login', [AdminController::class, 'login']],
        ['POST', '/admin/logout', [AdminController::class, 'logout']],
        ['GET', '/admin', [AdminController::class, 'dashboard']],
        ['GET', '/admin/customers', [AdminController::class, 'customers']],
        ['GET', '/admin/customers/new', [AdminController::class, 'customerForm']],
        ['POST', '/admin/customers', [AdminController::class, 'customerSave']],
        ['GET', '/admin/customers/{id}', [AdminController::class, 'customer']],
        ['GET', '/admin/customers/{id}/edit', [AdminController::class, 'customerForm']],
        ['POST', '/admin/customers/{id}', [AdminController::class, 'customerSave']],
        ['GET', '/admin/licenses', [AdminController::class, 'licenses']],
        ['GET', '/admin/licenses/new', [AdminController::class, 'licenseForm']],
        ['POST', '/admin/licenses', [AdminController::class, 'licenseSave']],
        ['GET', '/admin/licenses/{id}', [AdminController::class, 'license']],
        ['GET', '/admin/licenses/{id}/edit', [AdminController::class, 'licenseForm']],
        ['POST', '/admin/licenses/{id}', [AdminController::class, 'licenseSave']],
        ['POST', '/admin/licenses/{id}/extend', [AdminController::class, 'licenseExtend']],
        ['POST', '/admin/licenses/{id}/status', [AdminController::class, 'licenseStatus']],
        ['POST', '/admin/licenses/{id}/code', [AdminController::class, 'licenseCode']],
        ['POST', '/admin/licenses/{id}/offline-key', [AdminController::class, 'licenseOfflineKey']],
        ['POST', '/admin/installations/{id}/release', [AdminController::class, 'installationRelease']],
        ['GET', '/admin/releases', [AdminController::class, 'releases']],
        ['POST', '/admin/releases', [AdminController::class, 'releaseUpload']],
        ['POST', '/admin/releases/{id}/publish', [AdminController::class, 'releasePublish']],
        ['POST', '/admin/releases/{id}/urgent', [AdminController::class, 'releaseUrgent']],
        ['POST', '/admin/releases/{id}/delete', [AdminController::class, 'releaseDelete']],
        ['GET', '/admin/settings', [AdminController::class, 'settings']],
        ['POST', '/admin/settings/password', [AdminController::class, 'password']],
    ];

    public function handle(Request $request): Response
    {
        try {
            $allowed = [];
            foreach (self::ROUTES as [$method, $pattern, $handler]) {
                $regex = '#^'.strtr($pattern, ['{id}' => '(?P<id>\d+)', '{version}' => '(?P<version>[0-9A-Za-z.\-+]+)']).'$#';
                if (! preg_match($regex, $request->path, $m)) {
                    continue;
                }
                if ($method !== $request->method) {
                    $allowed[] = $method;

                    continue;
                }
                $request->params = array_filter($m, 'is_string', ARRAY_FILTER_USE_KEY);
                [$class, $action] = $handler;

                return (new $class())->$action($request);
            }
            if ($allowed !== []) {
                return $this->error($request, 405, 'Методът не е разрешен.');
            }

            return $this->error($request, 404, 'Няма такава страница.');
        } catch (ApiError $e) {
            return Response::json(['ok' => false, 'error' => $e->reason, 'message' => $e->getMessage()], $e->status);
        } catch (\Throwable $e) {
            error_log('[devixa-license] '.$e::class.': '.$e->getMessage().' @ '.$e->getFile().':'.$e->getLine());
            $debug = Env::get('APP_DEBUG') === 'true';

            return $this->error($request, 500, $debug ? $e->getMessage() : 'Вътрешна грешка на сървъра.');
        }
    }

    private function error(Request $request, int $status, string $message): Response
    {
        if (str_starts_with($request->path, '/api') || str_contains($request->header('accept'), 'json')) {
            return Response::json(['ok' => false, 'error' => 'http_'.$status, 'message' => $message], $status);
        }

        return Response::html('<!doctype html><meta charset="utf-8"><title>'.$status.'</title><p style="font:16px system-ui;padding:40px">'.e($message).'</p>', $status);
    }
}

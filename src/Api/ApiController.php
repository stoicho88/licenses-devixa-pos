<?php

declare(strict_types=1);

namespace Devixa\License\Api;

use Devixa\License\ApiError;
use Devixa\License\Db;
use Devixa\License\Env;
use Devixa\License\Events;
use Devixa\License\Licenses;
use Devixa\License\RateLimiter;
use Devixa\License\Releases;
use Devixa\License\Signer;
use Devixa\License\Http\Request;
use Devixa\License\Http\Response;

/**
 * What Devixa POS and the Windows agent call. Every refusal is JSON {ok:false, error, message}
 * with a Bulgarian message to show as it is.
 */
final class ApiController
{
    public function up(Request $r): Response
    {
        Db::value('SELECT 1');

        return Response::json(['ok' => true, 'signer' => Signer::configured()]);
    }

    public function publicKey(Request $r): Response
    {
        return Response::json(['ok' => true, 'public_key' => Signer::publicKey(), 'algorithm' => 'Ed25519']);
    }

    private function limit(Request $r, string $name, int $max, int $seconds): void
    {
        if (! RateLimiter::hit($name.':'.$r->ip(), $max, $seconds)) {
            throw new ApiError(429, 'Твърде много опити. Опитайте отново след малко.', 'rate_limited');
        }
    }

    private function keyResponse(array $issued): Response
    {
        return Response::json([
            'ok' => true,
            'key' => $issued['key'],
            'license' => $issued['payload'],
            'refresh_after_hours' => (int) Env::get('REFRESH_AFTER_HOURS', '24'),
        ]);
    }

    /** POST {code, install_id, site_name?, pos_version?} */
    public function activate(Request $r): Response
    {
        $this->limit($r, 'activate', 10, 600);
        $code = $r->str('code');
        if ($code === '') {
            throw new ApiError(422, 'Въведете кода за активиране.', 'code_required');
        }

        return $this->keyResponse(Licenses::activate($code, $r->str('install_id'), $r->str('site_name'), $r->str('pos_version'), $r->ip()));
    }

    /** POST {install_id, pos_version?, site_name?}, Authorization: Bearer <current key> */
    public function refresh(Request $r): Response
    {
        $this->limit($r, 'refresh', 120, 3600);

        return $this->keyResponse(Licenses::refresh($this->key($r), $r->str('install_id'), $r->str('pos_version'), $r->str('site_name'), $r->ip()));
    }

    /** POST {install_id}, Authorization: Bearer <key> */
    public function deactivate(Request $r): Response
    {
        $this->limit($r, 'refresh', 120, 3600);
        Licenses::deactivate($this->key($r), $r->str('install_id'), $r->ip());

        return Response::json(['ok' => true]);
    }

    /** GET, Authorization: Bearer <key>, X-Install-Id → {version, url, sha256, notes, size} (the agent's pos_update.check) */
    public function latest(Request $r): Response
    {
        $this->limit($r, 'update', 120, 3600);
        [$license, $installation] = Licenses::authorizeUpdate($this->key($r), $this->installId($r), $r->ip());
        $release = Releases::latest();
        if ($release === null) {
            throw new ApiError(404, 'Още няма публикувана версия на POS.', 'no_release');
        }
        Events::log('update_check', (int) $license['id'], (int) $installation['id'], ['latest' => $release['version'], 'current' => $installation['pos_version']], $r->ip());

        return $this->manifest($release, 'pos');
    }

    private function manifest(array $release, string $product): Response
    {
        return Response::json([
            'ok' => true,
            'product' => $product,
            'version' => $release['version'],
            'url' => rtrim((string) Env::get('APP_URL', ''), '/').'/api/'.$product.'/download/'.rawurlencode($release['version']),
            'sha256' => $release['sha256'],
            'size' => (int) $release['size'],
            'notes' => (string) $release['notes'],
            // спешна: агентът я инсталира веднага, не чака нощния прозорец
            'urgent' => (bool) ($release['urgent'] ?? false),
            'published_at' => gmdate('Y-m-d\TH:i:s\Z', strtotime($release['created_at'].' UTC')),
        ]);
    }

    /** GET, Authorization: Bearer <key>, X-Install-Id, X-Agent-Version → the agent installer (any valid installation) */
    public function agentLatest(Request $r): Response
    {
        $this->limit($r, 'update', 120, 3600);
        [$license, $installation] = Licenses::authorizeAgent($this->key($r), $this->installId($r), $r->header('x-agent-version'), $r->ip());
        $release = Releases::latest('agent');
        if ($release === null) {
            throw new ApiError(404, 'Още няма публикувана версия на агента.', 'no_release');
        }

        return $this->manifest($release, 'agent');
    }

    public function agentDownload(Request $r): Response
    {
        $this->limit($r, 'download', 20, 3600);
        [$license, $installation] = Licenses::authorizeAgent($this->key($r), $this->installId($r), '', $r->ip());
        $release = Releases::find($r->params['version'], 'agent');
        if ($release === null || ! is_file(Releases::path($release))) {
            throw new ApiError(404, 'Няма такава версия.', 'no_release');
        }
        Events::log('update_download', (int) $license['id'], (int) $installation['id'], ['product' => 'agent', 'version' => $release['version']], $r->ip());

        return Response::download(Releases::path($release), $release['filename']);
    }

    /**
     * GET, Authorization: Bearer <key>, X-Install-Id → средата на POS (FrankenPHP + PHP). Както агента – за всяка валидна
     * инсталация, не само с „updates“: това е застраховка за работата на касата, не нова функционалност.
     */
    public function runtimeLatest(Request $r): Response
    {
        $this->limit($r, 'update', 120, 3600);
        Licenses::authorizeAgent($this->key($r), $this->installId($r), '', $r->ip());
        $release = Releases::latest('runtime');
        if ($release === null) {
            throw new ApiError(404, 'Още няма публикувана среда на POS.', 'no_release');
        }

        return $this->manifest($release, 'runtime');
    }

    public function runtimeDownload(Request $r): Response
    {
        $this->limit($r, 'download', 20, 3600);
        [$license, $installation] = Licenses::authorizeAgent($this->key($r), $this->installId($r), '', $r->ip());
        $release = Releases::find($r->params['version'], 'runtime');
        if ($release === null || ! is_file(Releases::path($release))) {
            throw new ApiError(404, 'Няма такава версия.', 'no_release');
        }
        Events::log('update_download', (int) $license['id'], (int) $installation['id'], ['product' => 'runtime', 'version' => $release['version']], $r->ip());

        return Response::download(Releases::path($release), $release['filename']);
    }

    /**
     * POST multipart {product, version, notes?, publish?, urgent?, file}, Authorization: Bearer RELEASE_TOKEN (.env) –
     * publish-release.sh от restaurant-pos след сглобяване, без админ панела.
     */
    public function releaseUpload(Request $r): Response
    {
        $this->limit($r, 'release', 60, 3600);
        $token = (string) Env::get('RELEASE_TOKEN', '');
        if (strlen($token) < 32 || ! hash_equals($token, $r->bearer())) {
            throw new ApiError(401, 'Грешен ключ за публикуване (RELEASE_TOKEN).', 'bad_release_token');
        }
        $file = $r->files['file'] ?? null;
        if (! is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new ApiError(422, 'Файлът не е качен (upload_max_filesize / post_max_size?).', 'no_file');
        }
        try {
            $id = Releases::add($file['tmp_name'], $r->str('version'), $r->str('notes'), $r->str('publish') === '1', true,
                $r->str('product', 'pos'), $r->str('urgent') === '1');
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            throw new ApiError(422, $e->getMessage(), 'bad_release');
        }
        $release = Db::one('SELECT * FROM releases WHERE id = ?', [$id]);
        Events::log('release_uploaded', null, null, ['product' => $release['product'], 'version' => $release['version'],
            'published' => (int) $release['published'], 'urgent' => (int) $release['urgent']], $r->ip());

        return Response::json(['ok' => true, 'id' => $id, 'product' => $release['product'], 'version' => $release['version'],
            'sha256' => $release['sha256'], 'published' => (bool) $release['published'], 'urgent' => (bool) $release['urgent']]);
    }

    public function download(Request $r): Response
    {
        $this->limit($r, 'download', 20, 3600);
        [$license, $installation] = Licenses::authorizeUpdate($this->key($r), $this->installId($r), $r->ip());
        $release = Releases::find($r->params['version']);
        if ($release === null || ! is_file(Releases::path($release))) {
            throw new ApiError(404, 'Няма такава версия.', 'no_release');
        }
        Events::log('update_download', (int) $license['id'], (int) $installation['id'], ['version' => $release['version']], $r->ip());

        return Response::download(Releases::path($release), $release['filename']);
    }

    private function key(Request $r): string
    {
        $key = $r->bearer() ?: $r->str('key');
        if ($key === '') {
            throw new ApiError(401, 'Липсва лицензен ключ.', 'key_required');
        }

        return $key;
    }

    private function installId(Request $r): string
    {
        return $r->header('x-install-id') ?: (string) ($r->query['install_id'] ?? '');
    }
}

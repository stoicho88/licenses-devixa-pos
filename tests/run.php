<?php

declare(strict_types=1);

/*
 * Tests without PHPUnit: php tests/run.php
 * In-process requests against a temporary SQLite database.
 */

$tmp = sys_get_temp_dir().'/dvx-license-test-'.getmypid();
@mkdir($tmp.'/releases', 0777, true);
putenv('LICENSE_ENV_FILE='.$tmp.'/.env');
putenv('DB_DSN=sqlite:'.$tmp.'/test.sqlite');
putenv('RELEASES_DIR='.$tmp.'/releases');
putenv('APP_URL=https://license.devixa.de');

require dirname(__DIR__).'/src/bootstrap.php';

use Devixa\License\App;
use Devixa\License\Db;
use Devixa\License\Env;
use Devixa\License\Licenses;
use Devixa\License\Releases;
use Devixa\License\Signer;
use Devixa\License\Http\Request;
use Devixa\License\Http\Session;

$pair = Signer::generate();
Env::set('LICENSE_PRIVATE_KEY', $pair['private']);
Db::migrate();
Session::$fake = [];

$passed = 0;
$failed = 0;
function test(string $name, callable $fn): void
{
    global $passed, $failed;
    try {
        $fn();
        $passed++;
        echo "  ✓ $name\n";
    } catch (Throwable $e) {
        $failed++;
        echo "  ✗ $name\n    ".$e->getMessage().' ('.basename($e->getFile()).':'.$e->getLine().")\n";
    }
}
function check(bool $cond, string $msg = 'assertion failed'): void
{
    if (! $cond) {
        throw new RuntimeException($msg);
    }
}
function api(string $method, string $path, array $json = [], array $headers = [], string $ip = '10.0.0.1'): array
{
    $h = ['content-type' => 'application/json'] + array_change_key_case($headers);
    $res = (new App())->handle(new Request($method, $path, [], [], $h, json_encode($json), [], $ip));

    return [$res->status, json_decode($res->body, true) ?? [], $res];
}
function web(string $method, string $path, array $post = [], array $query = []): Devixa\License\Http\Response
{
    if ($method === 'POST') {
        $post += ['_token' => Session::csrf()];
    }

    return (new App())->handle(new Request($method, $path, $query, $post, [], '', [], '10.9.9.9'));
}

/** Exactly what restaurant-pos does: App\Domain\License\License::verify (without Laravel). */
function pos_verify(string $key, string $install, string $publicB64): array
{
    $public = base64_decode($publicB64, true);
    $b64 = function (string $value): ?string {
        $decoded = base64_decode(strtr($value, '-_', '+/').str_repeat('=', (4 - strlen($value) % 4) % 4), true);

        return $decoded === false ? null : $decoded;
    };
    $parts = explode('.', $key);
    $payloadRaw = $b64($parts[0] ?? '');
    $signature = $b64($parts[1] ?? '');
    if (count($parts) !== 2 || $payloadRaw === null || $signature === null || strlen($signature) !== SODIUM_CRYPTO_SIGN_BYTES
        || ! sodium_crypto_sign_verify_detached($signature, $payloadRaw, $public)) {
        throw new RuntimeException('Лицензният ключ е невалиден.');
    }
    $payload = json_decode($payloadRaw, true);
    if (! is_array($payload) || empty($payload['expires_at'])) {
        throw new RuntimeException('Лицензният ключ е невалиден.');
    }
    if (! empty($payload['install_id']) && $payload['install_id'] !== $install) {
        throw new RuntimeException('Лицензът е за друга инсталация.');
    }

    return $payload;
}

$customerId = Db::insert('customers', ['name' => 'Ресторант Пирин', 'company' => 'Пирин ЕООД', 'eik' => '123456789',
    'email' => 'a@b.bg', 'phone' => '', 'notes' => '', 'created_at' => Db::now(), 'updated_at' => Db::now()]);
$lid = Licenses::create($customerId, 'standard', ['table_calls', 'qr_orders', 'backups', 'updates', 'bogus'], 1, gmdate('Y-m-d', strtotime('+12 months')));
$license = Licenses::find($lid);
$install = 'b3f1c0de-1111-4222-8333-444455556666';
$install2 = 'c4a2d1ef-2222-4333-8444-555566667777';
$key = '';

echo "API\n";

test('unknown features are dropped', function () use ($license) {
    check(Licenses::features($license) === ['table_calls', 'qr_orders', 'backups', 'updates']);
});

test('activation code is normalised', function () use ($license) {
    $code = strtolower(str_replace('-', ' ', $license['activation_code']));
    check(Licenses::normalizeCode($code) === $license['activation_code']);
});

test('activate returns a key the POS accepts', function () use ($license, $install, $pair, &$key) {
    [$status, $body] = api('POST', '/api/v1/activate', ['code' => $license['activation_code'], 'install_id' => $install, 'site_name' => 'Зала 1', 'pos_version' => '1.0.0']);
    check($status === 200, "status $status ".json_encode($body, JSON_UNESCAPED_UNICODE));
    $key = $body['key'];
    $payload = pos_verify($key, $install, $pair['public']);
    check($payload['customer'] === 'Пирин ЕООД');
    check($payload['plan'] === 'Стандарт');
    check($payload['features'] === ['table_calls', 'qr_orders', 'backups', 'updates']);
    check(strtotime($payload['expires_at']) <= time() + 31 * 86400 + 5, 'online key capped at 31 days');
    check(strtotime($payload['subscription_until']) > time() + 300 * 86400, 'subscription_until is the real end');
    check($body['refresh_after_hours'] === 24);
});

test('the POS rejects a tampered key', function () use ($install, $pair, &$key) {
    [$p, $s] = explode('.', $key);
    $payload = json_decode(Signer::b64urlDecode($p), true);
    $payload['expires_at'] = '2099-01-01T00:00:00Z';
    $forged = Signer::b64url(json_encode($payload)).'.'.$s;
    try {
        pos_verify($forged, $install, $pair['public']);
        check(false, 'forged key accepted');
    } catch (RuntimeException $e) {
        check(str_contains($e->getMessage(), 'невалиден'));
    }
});

test('the POS rejects a key for another installation', function () use ($install2, $pair, &$key) {
    try {
        pos_verify($key, $install2, $pair['public']);
        check(false);
    } catch (RuntimeException $e) {
        check(str_contains($e->getMessage(), 'друга инсталация'));
    }
});

test('activating the same installation again does not take another seat', function () use ($license, $install, $lid) {
    [$status] = api('POST', '/api/v1/activate', ['code' => $license['activation_code'], 'install_id' => $install]);
    check($status === 200);
    check(count(Licenses::activeInstallations($lid)) === 1);
});

test('second installation is refused when seats are full', function () use ($license, $install2) {
    [$status, $body] = api('POST', '/api/v1/activate', ['code' => $license['activation_code'], 'install_id' => $install2]);
    check($status === 409 && $body['error'] === 'seats_full', "status $status");
    check(str_contains($body['message'], 'места'));
});

test('unknown code → 404', function () use ($install) {
    [$status, $body] = api('POST', '/api/v1/activate', ['code' => 'DVX-AAAA-BBBB-CCCC', 'install_id' => $install], [], '10.0.0.2');
    check($status === 404 && $body['error'] === 'unknown_code');
});

test('bad install_id → 422', function () use ($license) {
    [$status] = api('POST', '/api/v1/activate', ['code' => $license['activation_code'], 'install_id' => 'x;drop'], [], '10.0.0.3');
    check($status === 422);
});

test('refresh returns a fresh key with current features', function () use ($lid, $install, $pair, &$key) {
    Db::update('licenses', $lid, ['features' => json_encode(['table_calls'])]);
    [$status, $body] = api('POST', '/api/v1/refresh', ['install_id' => $install, 'pos_version' => '1.0.1'], ['Authorization' => 'Bearer '.$key]);
    check($status === 200, "status $status");
    $payload = pos_verify($body['key'], $install, $pair['public']);
    check($payload['features'] === ['table_calls']);
    check(Db::value('SELECT pos_version FROM installations WHERE install_id = ?', [$install]) === '1.0.1');
    Db::update('licenses', $lid, ['features' => json_encode(['table_calls', 'qr_orders', 'backups', 'updates'])]);
    $key = $body['key'];
});

test('refresh without a valid key → 401', function () use ($install) {
    [$status] = api('POST', '/api/v1/refresh', ['install_id' => $install], ['Authorization' => 'Bearer abc.def']);
    check($status === 401);
    [$status] = api('POST', '/api/v1/refresh', ['install_id' => $install]);
    check($status === 401);
});

test('a key signed by another server is refused', function () use ($install) {
    $other = sodium_crypto_sign_keypair();
    $raw = json_encode(['lid' => 1, 'install_id' => $install, 'expires_at' => '2099-01-01T00:00:00Z']);
    $fake = Signer::b64url($raw).'.'.Signer::b64url(sodium_crypto_sign_detached($raw, sodium_crypto_sign_secretkey($other)));
    [$status] = api('POST', '/api/v1/refresh', ['install_id' => $install], ['Authorization' => 'Bearer '.$fake]);
    check($status === 401);
});

test('extension reaches the POS on refresh', function () use ($lid, $install, $pair, &$key) {
    $new = Licenses::extend($lid, 12, null, '480', 'EUR', 'INV-1');
    [, $body] = api('POST', '/api/v1/refresh', ['install_id' => $install], ['Authorization' => 'Bearer '.$key]);
    $payload = pos_verify($body['key'], $install, $pair['public']);
    check(substr($payload['subscription_until'], 0, 10) === substr($new, 0, 10));
    check((int) Db::value('SELECT COUNT(*) FROM extensions WHERE license_id = ?', [$lid]) === 1);
});

test('expired subscription: refresh still answers with the old end date, activation refused', function () use ($lid, $install, $install2, $pair, $license, &$key) {
    Db::update('licenses', $lid, ['expires_at' => gmdate('Y-m-d H:i:s', time() - 86400)]);
    [$status, $body] = api('POST', '/api/v1/refresh', ['install_id' => $install], ['Authorization' => 'Bearer '.$key]);
    check($status === 200);
    $payload = pos_verify($body['key'], $install, $pair['public']);
    check(strtotime($payload['expires_at']) < time(), 'key expired → POS goes to grace');
    [$status, $body] = api('POST', '/api/v1/activate', ['code' => $license['activation_code'], 'install_id' => $install2], [], '10.0.0.4');
    check($status === 402 && $body['error'] === 'expired', "status $status");
    Db::update('licenses', $lid, ['expires_at' => gmdate('Y-m-d H:i:s', time() + 365 * 86400)]);
});

test('revoked → 403 on refresh', function () use ($lid, $install, &$key) {
    Db::update('licenses', $lid, ['status' => 'revoked']);
    [$status, $body] = api('POST', '/api/v1/refresh', ['install_id' => $install], ['Authorization' => 'Bearer '.$key]);
    check($status === 403 && $body['error'] === 'revoked');
    Db::update('licenses', $lid, ['status' => 'active']);
});

echo "\nUpdates (agent)\n";

$zip = $tmp.'/devixa-pos-1.2.0.zip';
$z = new ZipArchive();
$z->open($zip, ZipArchive::CREATE);
$z->addFromString('VERSION', '1.2.0');
$z->addFromString('artisan', '<?php');
$z->close();
$rtZip = $tmp.'/runtime-src.zip';
$z = new ZipArchive();
$z->open($rtZip, ZipArchive::CREATE);
foreach (['frankenphp.exe', 'php.exe', 'DEVIXA_RUNTIME.json'] as $f) {
    $z->addFromString($f, 'x');
}
$z->close();
$badZip = $tmp.'/devixa-pos-setup-in-zip.zip';
$z = new ZipArchive();
$z->open($badZip, ZipArchive::CREATE);
$z->addFromString('DevixaPOS-Setup-1.118.0.exe', 'MZ');
$z->close();

test('a zipped installer is refused as a POS release (it has no artisan)', function () use ($badZip) {
    try {
        Releases::add($badZip, '1.118.0', '', true);
        check(false, 'accepted');
    } catch (InvalidArgumentException $e) {
        check(str_contains($e->getMessage(), 'artisan') && str_contains($e->getMessage(), 'инсталаторът'), $e->getMessage());
    }
});

test('no release yet → 404', function () use ($install, &$key) {
    [$status, $body] = api('GET', '/api/pos/latest', [], ['Authorization' => 'Bearer '.$key, 'X-Install-Id' => $install]);
    check($status === 404 && $body['error'] === 'no_release', "status $status");
});

test('latest returns the manifest the agent expects', function () use ($zip, $install, &$key) {
    Releases::add($zip, '1.2.0', 'Първа', true);
    $z2 = dirname($zip).'/devixa-pos-1.10.0.zip';
    copy($zip, $z2);
    Releases::add($z2, '1.10.0', 'Скрита', false);
    [$status, $body] = api('GET', '/api/pos/latest', [], ['Authorization' => 'Bearer '.$key, 'X-Install-Id' => $install]);
    check($status === 200, "status $status");
    check($body['version'] === '1.2.0', 'hidden 1.10.0 is not offered');
    check($body['url'] === 'https://license.devixa.de/api/pos/download/1.2.0');
    check($body['sha256'] === hash_file('sha256', $zip));
    Db::run("UPDATE releases SET published = 1 WHERE version = '1.10.0'");
    [, $body] = api('GET', '/api/pos/latest', [], ['Authorization' => 'Bearer '.$key, 'X-Install-Id' => $install]);
    check($body['version'] === '1.10.0', '1.10.0 > 1.2.0');
});

test('download streams the zip', function () use ($install, &$key) {
    [$status, , $res] = api('GET', '/api/pos/download/1.2.0', [], ['Authorization' => 'Bearer '.$key, 'X-Install-Id' => $install]);
    check($status === 200 && $res->file !== null && is_file($res->file));
});

test('without the updates feature → 402', function () use ($lid, $install, &$key) {
    Db::update('licenses', $lid, ['features' => json_encode(['table_calls'])]);
    [$status, $body] = api('GET', '/api/pos/latest', [], ['Authorization' => 'Bearer '.$key, 'X-Install-Id' => $install]);
    check($status === 402 && $body['error'] === 'feature_missing');
    [$status] = api('GET', '/api/pos/download/1.2.0', [], ['Authorization' => 'Bearer '.$key, 'X-Install-Id' => $install]);
    check($status === 402);
    Db::update('licenses', $lid, ['features' => json_encode(['table_calls', 'qr_orders', 'backups', 'updates'])]);
});

test('duplicate release version is refused', function () use ($zip) {
    try {
        Releases::add($zip, '1.2.0');
        check(false);
    } catch (InvalidArgumentException $e) {
        check(str_contains($e->getMessage(), 'вече'));
    }
});

test('agent releases: separate from POS, any valid installation, urgent flag, version recorded', function () use ($tmp, $lid, $install, &$key) {
    $exe = $tmp.'/ErpNetFiscalAgent-Setup-1.5.0.exe';
    file_put_contents($exe, "MZ\x90\x00fake installer");
    $h = ['Authorization' => 'Bearer '.$key, 'X-Install-Id' => $install, 'X-Agent-Version' => '1.4.0'];
    [$status] = api('GET', '/api/agent/latest', [], $h);
    check($status === 404, 'no agent release yet');
    try {
        Releases::add($tmp.'/devixa-pos-1.2.0.zip', '9.9.9', '', true, false, 'agent');
        check(false, 'a zip is not an agent installer');
    } catch (InvalidArgumentException $e) {
        check(str_contains($e->getMessage(), '.exe'));
    }
    Releases::add($exe, '1.5.0', 'Агент', true, false, 'agent', true);
    // без „updates“ в абонамента агентът пак се обновява (поправките стигат до всички обекти)
    Db::update('licenses', $lid, ['features' => json_encode(['table_calls'])]);
    [$status, $body] = api('GET', '/api/agent/latest', [], $h);
    check($status === 200 && $body['version'] === '1.5.0' && $body['product'] === 'agent' && $body['urgent'] === true, "status $status");
    check($body['url'] === 'https://license.devixa.de/api/agent/download/1.5.0');
    check(Db::value('SELECT agent_version FROM installations WHERE install_id = ?', [$install]) === '1.4.0');
    [$status, , $res] = api('GET', '/api/agent/download/1.5.0', [], $h);
    check($status === 200 && $res->file !== null);
    [, $body] = api('GET', '/api/pos/latest', [], $h);
    check(($body['error'] ?? '') === 'feature_missing', 'POS updates still need the subscription');
    Db::update('licenses', $lid, ['features' => json_encode(['table_calls', 'qr_orders', 'backups', 'updates'])]);
    [, $body] = api('GET', '/api/pos/latest', [], $h);
    check($body['version'] === '1.10.0' && $body['urgent'] === false, 'the POS manifest is not the agent one');
});

test('runtime releases: zip only, any valid installation, own manifest and download', function () use ($tmp, $lid, $install, &$key) {
    $h = ['Authorization' => 'Bearer '.$key, 'X-Install-Id' => $install];
    [$status] = api('GET', '/api/runtime/latest', [], $h);
    check($status === 404, 'no runtime yet');
    try {
        Releases::add($tmp.'/ErpNetFiscalAgent-Setup-1.5.0.exe', '1.13.0', '', true, false, 'runtime');
        check(false, 'an exe is not a runtime');
    } catch (InvalidArgumentException $e) {
        check(str_contains($e->getMessage(), 'zip'));
    }
    $zip = $tmp.'/devixa-runtime-1.13.0.zip';
    copy($tmp.'/runtime-src.zip', $zip);
    try {
        Releases::add($tmp.'/devixa-pos-1.2.0.zip', '1.12.0', '', true, false, 'runtime');
        check(false, 'a POS zip is not a runtime');
    } catch (InvalidArgumentException $e) {
        check(str_contains($e->getMessage(), 'frankenphp.exe'));
    }
    Releases::add($zip, '1.13.0', 'PHP 8.5', true, false, 'runtime');
    Db::update('licenses', $lid, ['features' => json_encode(['table_calls'])]);   // и без „updates“
    [$status, $body] = api('GET', '/api/runtime/latest', [], $h);
    check($status === 200 && $body['product'] === 'runtime' && $body['version'] === '1.13.0', "status $status");
    check($body['url'] === 'https://license.devixa.de/api/runtime/download/1.13.0');
    [$status, , $res] = api('GET', '/api/runtime/download/1.13.0', [], $h);
    check($status === 200 && $res->file !== null && str_ends_with($res->file, 'devixa-runtime-1.13.0.zip'));
    [$status] = api('GET', '/api/runtime/download/1.13.0', [], ['Authorization' => 'Bearer nope', 'X-Install-Id' => $install]);
    check($status >= 400, 'a bad key gets nothing');
    Db::update('licenses', $lid, ['features' => json_encode(['table_calls', 'qr_orders', 'backups', 'updates'])]);
    [, $body] = api('GET', '/api/pos/latest', [], $h);
    check($body['product'] === 'pos', 'POS manifest unchanged');
});

test('publish API: RELEASE_TOKEN, product, publish + urgent', function () use ($tmp) {
    $upload = function (string $token, array $post) use ($tmp) {
        $file = $tmp.'/up-'.uniqid().'.zip';
        copy($tmp.'/devixa-pos-1.2.0.zip', $file);
        $res = (new App())->handle(new Request('POST', '/api/v1/releases', [], $post, ['authorization' => 'Bearer '.$token], '',
            ['file' => ['tmp_name' => $file, 'name' => 'devixa-pos.zip', 'error' => UPLOAD_ERR_OK, 'size' => filesize($file)]], '10.0.0.5'));

        return [$res->status, json_decode($res->body, true)];
    };
    [$status] = $upload('anything', ['product' => 'pos', 'version' => '1.20.0']);
    check($status === 401, 'no RELEASE_TOKEN on the server → refused');
    Env::set('RELEASE_TOKEN', str_repeat('r', 40));
    [$status] = $upload('wrong-token-wrong-token-wrong-token-xx', ['product' => 'pos', 'version' => '1.20.0']);
    check($status === 401);
    [$status, $body] = $upload(str_repeat('r', 40), ['product' => 'pos', 'version' => '1.20.0', 'notes' => 'от CI', 'publish' => '1', 'urgent' => '1']);
    check($status === 200 && $body['published'] === true && $body['urgent'] === true && $body['product'] === 'pos', "status $status");
    check(Releases::latest('pos')['version'] === '1.20.0');
    [$status, $body] = $upload(str_repeat('r', 40), ['product' => 'pos', 'version' => '1.20.0']);
    check($status === 422 && str_contains($body['message'] ?? '', 'вече'), 'duplicate');
});

test('deactivate frees the seat; old key then gets 410', function () use ($license, $install, $install2, $lid, &$key) {
    [$status] = api('POST', '/api/v1/deactivate', ['install_id' => $install], ['Authorization' => 'Bearer '.$key]);
    check($status === 200);
    [$status] = api('POST', '/api/v1/refresh', ['install_id' => $install], ['Authorization' => 'Bearer '.$key]);
    check($status === 410);
    [$status] = api('POST', '/api/v1/activate', ['code' => $license['activation_code'], 'install_id' => $install2], [], '10.0.0.5');
    check($status === 200, 'the freed seat can be used by the new computer');
    check(count(Licenses::activeInstallations($lid)) === 1);
});

test('activation is rate limited', function () {
    $last = 0;
    for ($i = 0; $i < 12; $i++) {
        [$last] = api('POST', '/api/v1/activate', ['code' => 'DVX-ZZZZ-ZZZZ-ZZZZ', 'install_id' => 'aaaaaaaa-0000'], [], '10.1.1.1');
    }
    check($last === 429, "got $last");
});

echo "\nAdmin\n";

Db::insert('admins', ['email' => 'admin@devixa.de', 'name' => '', 'password_hash' => password_hash('correct-horse-1', PASSWORD_DEFAULT), 'created_at' => Db::now()]);

test('admin pages need login', function () {
    $res = web('GET', '/admin/licenses');
    check($res->status === 303 && $res->headers['Location'] === '/admin/login');
});

test('wrong password is refused, right one logs in', function () {
    web('POST', '/admin/login', ['email' => 'admin@devixa.de', 'password' => 'nope']);
    check(! Session::get('admin_id'));
    $res = web('POST', '/admin/login', ['email' => 'admin@devixa.de', 'password' => 'correct-horse-1']);
    check($res->headers['Location'] === '/admin' && Session::get('admin_id') > 0);
});

test('POST without CSRF token is refused', function () {
    $res = (new App())->handle(new Request('POST', '/admin/customers', [], ['name' => 'X'], [], '', [], '10.9.9.9'));
    check($res->status === 303);
    check((int) Db::value("SELECT COUNT(*) FROM customers WHERE name = 'X'") === 0);
});

test('create customer and license from the panel', function () {
    $res = web('POST', '/admin/customers', ['name' => 'Механа Струма', 'company' => '', 'eik' => '', 'email' => '', 'phone' => '']);
    $cid = (int) basename($res->headers['Location']);
    check($cid > 0);
    $res = web('POST', '/admin/licenses', ['customer_id' => $cid, 'plan' => 'calls', 'features' => ['table_calls', 'updates'], 'seats' => 2, 'months' => 1]);
    $id = (int) basename($res->headers['Location']);
    $l = Licenses::find($id);
    check($l !== null && $l['seats'] == 2 && Licenses::features($l) === ['table_calls', 'updates']);
    check(days_left($l['expires_at']) >= 27);
});

test('every admin page renders', function () use ($lid) {
    foreach (['/admin', '/admin/customers', '/admin/customers/1', '/admin/customers/1/edit', '/admin/customers/new',
        '/admin/licenses', '/admin/licenses?filter=expired', '/admin/licenses/new', "/admin/licenses/$lid", "/admin/licenses/$lid/edit",
        '/admin/releases', '/admin/settings'] as $url) {
        [$path, $q] = array_pad(explode('?', $url, 2), 2, '');
        parse_str($q, $query);
        $res = web('GET', $path, [], $query);
        check($res->status === 200, "$url → {$res->status}");
        check(str_contains($res->body, '</html>'), "$url not complete");
    }
});

test('extend from the panel', function () use ($lid) {
    $before = Licenses::find($lid)['expires_at'];
    web('POST', "/admin/licenses/$lid/extend", ['months' => 1, 'amount' => '40', 'currency' => 'EUR']);
    check(Licenses::find($lid)['expires_at'] > $before);
});

test('offline key from the panel binds a seat and is valid for the whole term', function () use ($lid, $pair, $install2) {
    Db::update('licenses', $lid, ['seats' => 2]);
    $offline = 'd5b3e2f0-3333-4444-8555-666677778888';
    web('POST', "/admin/licenses/$lid/offline-key", ['install_id' => $offline]);
    $k = Session::get('offline_key_'.$lid);
    check(is_string($k), 'key in session');
    $payload = pos_verify($k, $offline, $pair['public']);
    check($payload['offline'] === true && $payload['expires_at'] === $payload['subscription_until']);
    check(count(Licenses::activeInstallations($lid)) === 2);
    $page = web('GET', "/admin/licenses/$lid");
    check(str_contains($page->body, e($k)), 'shown once on the page');
});

test('release an installation from the panel', function () use ($lid) {
    $inst = Licenses::activeInstallations($lid)[0];
    web('POST', '/admin/installations/'.$inst['id'].'/release');
    check(Db::value('SELECT released_at FROM installations WHERE id = ?', [$inst['id']]) !== null);
});

test('revoke from the panel', function () use ($lid) {
    web('POST', "/admin/licenses/$lid/status", ['status' => 'revoked']);
    check(Licenses::find($lid)['status'] === 'revoked');
    web('POST', "/admin/licenses/$lid/status", ['status' => 'active']);
    check(Licenses::find($lid)['status'] === 'active');
});

test('HTML is escaped', function () {
    $res = web('POST', '/admin/customers', ['name' => '<script>alert(1)</script>']);
    $page = web('GET', $res->headers['Location']);
    check(! str_contains($page->body, '<script>alert(1)</script>') && str_contains($page->body, '&lt;script&gt;'));
});

// cleanup
foreach (glob($tmp.'/releases/*') as $f) {
    unlink($f);
}
Db::reset();
array_map('unlink', glob($tmp.'/*.*'));

echo "\n$passed passed, $failed failed\n";
exit($failed > 0 ? 1 : 0);

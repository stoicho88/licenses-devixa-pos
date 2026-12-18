<?php

declare(strict_types=1);

namespace Devixa\License\Admin;

use Devixa\License\Db;
use Devixa\License\Events;
use Devixa\License\Licenses;
use Devixa\License\Plans;
use Devixa\License\RateLimiter;
use Devixa\License\Releases;
use Devixa\License\Signer;
use Devixa\License\Http\Request;
use Devixa\License\Http\Response;
use Devixa\License\Http\Session;
use Devixa\License\Http\View;

/** Admin panel of Devixa: customers, subscriptions, installations, POS releases. */
final class AdminController
{
    private ?array $admin = null;

    private function auth(Request $r): ?Response
    {
        $id = Session::get('admin_id');
        $this->admin = $id ? Db::one('SELECT id, email, name FROM admins WHERE id = ?', [$id]) : null;
        if ($this->admin === null) {
            return Response::redirect('/admin/login');
        }
        if ($r->method === 'POST' && ! hash_equals(Session::csrf(), (string) ($r->post['_token'] ?? ''))) {
            Session::flash('Сесията изтече. Опитайте пак.', 'error');

            return Response::redirect($r->path);
        }

        return null;
    }

    private function view(string $name, array $vars = []): Response
    {
        return Response::html(View::render('admin/'.$name, $vars + ['admin' => $this->admin, 'flash' => Session::flash()]));
    }

    private function back(string $to, string $message, string $type = 'ok'): Response
    {
        Session::flash($message, $type);

        return Response::redirect($to);
    }

    private function id(Request $r): int
    {
        return (int) ($r->params['id'] ?? 0);
    }

    // ── login ──────────────────────────────────────────────────────────

    public function home(Request $r): Response
    {
        return Response::redirect('/admin');
    }

    public function loginForm(Request $r): Response
    {
        $noAdmins = ! Db::value('SELECT 1 FROM admins');

        return Response::html(View::render('admin/login', ['flash' => Session::flash(), 'noAdmins' => $noAdmins], null));
    }

    public function login(Request $r): Response
    {
        if (! hash_equals(Session::csrf(), (string) ($r->post['_token'] ?? ''))) {
            return $this->back('/admin/login', 'Сесията изтече. Опитайте пак.', 'error');
        }
        $email = strtolower(trim((string) ($r->post['email'] ?? '')));
        if (! RateLimiter::hit('login:'.$r->ip(), 8, 900)) {
            return $this->back('/admin/login', 'Твърде много опити. Изчакайте 15 минути.', 'error');
        }
        $admin = Db::one('SELECT * FROM admins WHERE email = ?', [$email]);
        if ($admin === null || ! password_verify((string) ($r->post['password'] ?? ''), $admin['password_hash'])) {
            return $this->back('/admin/login', 'Грешен имейл или парола.', 'error');
        }
        RateLimiter::clear('login:'.$r->ip());
        Session::regenerate();
        Session::put('admin_id', (int) $admin['id']);
        Db::update('admins', (int) $admin['id'], ['last_login_at' => Db::now()]);

        return Response::redirect('/admin');
    }

    public function logout(Request $r): Response
    {
        Session::destroy();

        return Response::redirect('/admin/login');
    }

    // ── dashboard ──────────────────────────────────────────────────────

    public function dashboard(Request $r): Response
    {
        if ($res = $this->auth($r)) {
            return $res;
        }
        $now = Db::now();
        $soon = gmdate('Y-m-d H:i:s', time() + 30 * 86400);
        $stats = [
            'customers' => (int) Db::value('SELECT COUNT(*) FROM customers'),
            'active' => (int) Db::value("SELECT COUNT(*) FROM licenses WHERE status = 'active' AND expires_at > ?", [$now]),
            'installations' => (int) Db::value('SELECT COUNT(*) FROM installations WHERE released_at IS NULL'),
            'expired' => (int) Db::value("SELECT COUNT(*) FROM licenses WHERE status = 'active' AND expires_at <= ?", [$now]),
        ];
        $expiring = Db::all("SELECT l.*, c.name AS customer_name, c.company FROM licenses l JOIN customers c ON c.id = l.customer_id
            WHERE l.status = 'active' AND l.expires_at <= ? ORDER BY l.expires_at LIMIT 20", [$soon]);
        $silent = Db::all('SELECT i.*, l.id AS lid, c.name AS customer_name, c.company FROM installations i JOIN licenses l ON l.id = i.license_id
            JOIN customers c ON c.id = l.customer_id WHERE i.released_at IS NULL AND i.last_seen_at < ? ORDER BY i.last_seen_at LIMIT 20',
            [gmdate('Y-m-d H:i:s', time() - 3 * 86400)]);
        $events = Db::all('SELECT e.*, c.name AS customer_name, c.company FROM events e LEFT JOIN licenses l ON l.id = e.license_id
            LEFT JOIN customers c ON c.id = l.customer_id ORDER BY e.id DESC LIMIT 25');

        return $this->view('dashboard', compact('stats', 'expiring', 'silent', 'events') + ['signer' => Signer::configured()]);
    }

    // ── customers ──────────────────────────────────────────────────────

    public function customers(Request $r): Response
    {
        if ($res = $this->auth($r)) {
            return $res;
        }
        $q = trim((string) ($r->query['q'] ?? ''));
        $like = '%'.$q.'%';
        $rows = Db::all("SELECT c.*, (SELECT COUNT(*) FROM licenses l WHERE l.customer_id = c.id) AS licenses,
            (SELECT MAX(l.expires_at) FROM licenses l WHERE l.customer_id = c.id AND l.status = 'active') AS until
            FROM customers c WHERE ? = '' OR c.name LIKE ? OR c.company LIKE ? OR c.email LIKE ? OR c.eik LIKE ? ORDER BY c.name",
            [$q, $like, $like, $like, $like]);

        return $this->view('customers', ['rows' => $rows, 'q' => $q]);
    }

    public function customer(Request $r): Response
    {
        if ($res = $this->auth($r)) {
            return $res;
        }
        $customer = Db::one('SELECT * FROM customers WHERE id = ?', [$this->id($r)]);
        if ($customer === null) {
            return $this->back('/admin/customers', 'Няма такъв клиент.', 'error');
        }
        $licenses = Db::all('SELECT l.*, (SELECT COUNT(*) FROM installations i WHERE i.license_id = l.id AND i.released_at IS NULL) AS used
            FROM licenses l WHERE l.customer_id = ? ORDER BY l.id DESC', [$customer['id']]);

        return $this->view('customer', compact('customer', 'licenses'));
    }

    public function customerForm(Request $r): Response
    {
        if ($res = $this->auth($r)) {
            return $res;
        }
        $customer = $this->id($r) ? Db::one('SELECT * FROM customers WHERE id = ?', [$this->id($r)]) : null;

        return $this->view('customer_form', ['customer' => $customer ?? ['name' => '', 'company' => '', 'eik' => '', 'email' => '', 'phone' => '', 'notes' => '']]);
    }

    public function customerSave(Request $r): Response
    {
        if ($res = $this->auth($r)) {
            return $res;
        }
        $row = [];
        foreach (['name' => 190, 'company' => 190, 'eik' => 32, 'email' => 190, 'phone' => 64] as $f => $max) {
            $row[$f] = mb_substr(trim((string) ($r->post[$f] ?? '')), 0, $max);
        }
        $row['notes'] = trim((string) ($r->post['notes'] ?? ''));
        if ($row['name'] === '') {
            return $this->back($r->path === '/admin/customers' ? '/admin/customers/new' : '/admin/customers/'.$this->id($r).'/edit', 'Името е задължително.', 'error');
        }
        $row['updated_at'] = Db::now();
        if ($id = $this->id($r)) {
            Db::update('customers', $id, $row);
        } else {
            $id = Db::insert('customers', $row + ['created_at' => Db::now()]);
        }

        return $this->back('/admin/customers/'.$id, 'Клиентът е записан.');
    }

    // ── licenses ───────────────────────────────────────────────────────

    public function licenses(Request $r): Response
    {
        if ($res = $this->auth($r)) {
            return $res;
        }
        $filter = (string) ($r->query['filter'] ?? 'all');
        $now = Db::now();
        $where = match ($filter) {
            'active' => "l.status = 'active' AND l.expires_at > '$now'",
            'expired' => "l.status = 'active' AND l.expires_at <= '$now'",
            'revoked' => "l.status = 'revoked'",
            default => '1 = 1',
        };
        $rows = Db::all("SELECT l.*, c.name AS customer_name, c.company,
            (SELECT COUNT(*) FROM installations i WHERE i.license_id = l.id AND i.released_at IS NULL) AS used,
            (SELECT MAX(i.last_seen_at) FROM installations i WHERE i.license_id = l.id AND i.released_at IS NULL) AS last_seen
            FROM licenses l JOIN customers c ON c.id = l.customer_id WHERE $where ORDER BY l.expires_at");

        return $this->view('licenses', compact('rows', 'filter'));
    }

    public function license(Request $r): Response
    {
        if ($res = $this->auth($r)) {
            return $res;
        }
        $license = Licenses::find($this->id($r));
        if ($license === null) {
            return $this->back('/admin/licenses', 'Няма такъв абонамент.', 'error');
        }
        $customer = Db::one('SELECT * FROM customers WHERE id = ?', [$license['customer_id']]);
        $installations = Db::all('SELECT * FROM installations WHERE license_id = ? ORDER BY released_at IS NOT NULL, last_seen_at DESC', [$license['id']]);
        $extensions = Db::all('SELECT x.*, a.email AS admin_email FROM extensions x LEFT JOIN admins a ON a.id = x.admin_id WHERE x.license_id = ? ORDER BY x.id DESC', [$license['id']]);
        $events = Db::all('SELECT * FROM events WHERE license_id = ? ORDER BY id DESC LIMIT 50', [$license['id']]);
        $offlineKey = Session::get('offline_key_'.$license['id']);
        Session::forget('offline_key_'.$license['id']);

        return $this->view('license', compact('license', 'customer', 'installations', 'extensions', 'events', 'offlineKey'));
    }

    public function licenseForm(Request $r): Response
    {
        if ($res = $this->auth($r)) {
            return $res;
        }
        $license = $this->id($r) ? Licenses::find($this->id($r)) : null;
        $customerId = (int) ($license['customer_id'] ?? $r->query['customer'] ?? 0);
        $customers = Db::all('SELECT id, name, company FROM customers ORDER BY name');
        if ($customers === []) {
            return $this->back('/admin/customers/new', 'Първо добавете клиент.', 'error');
        }

        return $this->view('license_form', compact('license', 'customerId', 'customers'));
    }

    public function licenseSave(Request $r): Response
    {
        if ($res = $this->auth($r)) {
            return $res;
        }
        $id = $this->id($r);
        $plan = (string) ($r->post['plan'] ?? 'standard');
        if (! isset(Plans::PLANS[$plan])) {
            $plan = 'custom';
        }
        $features = Plans::clean($r->post['features'] ?? []);
        $seats = max(1, min(999, (int) ($r->post['seats'] ?? 1)));
        $notes = trim((string) ($r->post['notes'] ?? ''));
        if ($id) {
            $license = Licenses::find($id);
            if ($license === null) {
                return $this->back('/admin/licenses', 'Няма такъв абонамент.', 'error');
            }
            Db::update('licenses', $id, ['plan' => $plan, 'features' => json_encode($features), 'seats' => $seats, 'notes' => $notes, 'updated_at' => Db::now()]);
            Events::log('edited', $id, null, ['plan' => $plan, 'features' => $features, 'seats' => $seats, 'admin' => $this->admin['id']]);

            return $this->back('/admin/licenses/'.$id, 'Абонаментът е записан. POS ще получи промяната при следващото опресняване (до 24 ч.).');
        }
        $customerId = (int) ($r->post['customer_id'] ?? 0);
        if (! Db::value('SELECT 1 FROM customers WHERE id = ?', [$customerId])) {
            return $this->back('/admin/licenses/new', 'Изберете клиент.', 'error');
        }
        $expires = trim((string) ($r->post['expires_at'] ?? ''));
        if ($expires === '') {
            $months = max(1, (int) ($r->post['months'] ?? 1));
            $expires = gmdate('Y-m-d', strtotime('+'.$months.' months'));
        }
        try {
            $id = Licenses::create($customerId, $plan, $features, $seats, $expires, $notes, (int) $this->admin['id']);
        } catch (\InvalidArgumentException $e) {
            return $this->back('/admin/licenses/new?customer='.$customerId, $e->getMessage(), 'error');
        }

        return $this->back('/admin/licenses/'.$id, 'Абонаментът е създаден. Дайте кода за активиране на клиента.');
    }

    public function licenseExtend(Request $r): Response
    {
        if ($res = $this->auth($r)) {
            return $res;
        }
        $id = $this->id($r);
        try {
            $new = Licenses::extend($id, (int) ($r->post['months'] ?? 0) ?: null, trim((string) ($r->post['to_date'] ?? '')) ?: null,
                trim((string) ($r->post['amount'] ?? '')), trim((string) ($r->post['currency'] ?? 'EUR')),
                trim((string) ($r->post['reference'] ?? '')), trim((string) ($r->post['note'] ?? '')), (int) $this->admin['id']);
        } catch (\InvalidArgumentException $e) {
            return $this->back('/admin/licenses/'.$id, $e->getMessage(), 'error');
        }

        return $this->back('/admin/licenses/'.$id, 'Удължен до '.bg_date($new).'. POS ще го научи при следващото опресняване.');
    }

    public function licenseStatus(Request $r): Response
    {
        if ($res = $this->auth($r)) {
            return $res;
        }
        $id = $this->id($r);
        $status = ($r->post['status'] ?? '') === 'revoked' ? 'revoked' : 'active';
        Db::update('licenses', $id, ['status' => $status, 'updated_at' => Db::now()]);
        Events::log($status === 'revoked' ? 'revoked' : 'restored', $id, null, ['admin' => $this->admin['id']]);

        return $this->back('/admin/licenses/'.$id, $status === 'revoked'
            ? 'Абонаментът е спрян. Ключовете вече не се опресняват; издаденият спира най-късно при изтичането си.'
            : 'Абонаментът е възстановен.');
    }

    public function licenseCode(Request $r): Response
    {
        if ($res = $this->auth($r)) {
            return $res;
        }
        $id = $this->id($r);
        Db::update('licenses', $id, ['activation_code' => Licenses::newCode(), 'updated_at' => Db::now()]);
        Events::log('code_regenerated', $id, null, ['admin' => $this->admin['id']]);

        return $this->back('/admin/licenses/'.$id, 'Нов код за активиране. Старият вече не работи (активните инсталации не се засягат).');
    }

    public function licenseOfflineKey(Request $r): Response
    {
        if ($res = $this->auth($r)) {
            return $res;
        }
        $license = Licenses::find($this->id($r));
        $installId = strtolower(trim((string) ($r->post['install_id'] ?? '')));
        if ($license === null || ! preg_match('/^[a-z0-9\-]{8,64}$/', $installId)) {
            return $this->back('/admin/licenses/'.$this->id($r), 'Въведете идентификатора на инсталацията от POS → Администрация → Абонамент.', 'error');
        }
        $lid = (int) $license['id'];
        $bound = Db::one('SELECT * FROM installations WHERE license_id = ? AND install_id = ? AND released_at IS NULL', [$lid, $installId]);
        if ($bound === null) {
            if (count(Licenses::activeInstallations($lid)) >= (int) $license['seats']) {
                return $this->back('/admin/licenses/'.$lid, 'Всички места са заети. Освободете инсталация или увеличете местата.', 'error');
            }
            $now = Db::now();
            Db::run('UPDATE installations SET released_at = ? WHERE install_id = ? AND released_at IS NULL', [$now, $installId]);
            $instId = Db::insert('installations', ['license_id' => $lid, 'install_id' => $installId, 'site_name' => 'офлайн',
                'first_seen_at' => $now, 'last_seen_at' => $now]);
        } else {
            $instId = (int) $bound['id'];
        }
        $issued = Licenses::issueKey($license, $installId, true);
        Events::log('offline_key', $lid, $instId, ['install_id' => $installId, 'until' => $issued['payload']['expires_at'], 'admin' => $this->admin['id']]);
        Session::put('offline_key_'.$lid, $issued['key']);

        return $this->back('/admin/licenses/'.$lid, 'Офлайн ключът е готов – копирайте го в POS.');
    }

    public function installationRelease(Request $r): Response
    {
        if ($res = $this->auth($r)) {
            return $res;
        }
        $inst = Db::one('SELECT * FROM installations WHERE id = ?', [$this->id($r)]);
        if ($inst === null) {
            return $this->back('/admin/licenses', 'Няма такава инсталация.', 'error');
        }
        Db::update('installations', (int) $inst['id'], ['released_at' => Db::now()]);
        Events::log('released', (int) $inst['license_id'], (int) $inst['id'], ['install_id' => $inst['install_id'], 'admin' => $this->admin['id']]);

        return $this->back('/admin/licenses/'.$inst['license_id'], 'Мястото е освободено. Тази инсталация вече не получава нов ключ.');
    }

    // ── releases ───────────────────────────────────────────────────────

    public function releases(Request $r): Response
    {
        if ($res = $this->auth($r)) {
            return $res;
        }
        $rows = Db::all("SELECT r.*, (SELECT COUNT(*) FROM installations i WHERE i.released_at IS NULL
                AND ((r.product = 'pos' AND i.pos_version = r.version) OR (r.product = 'agent' AND i.agent_version = r.version))) AS installs
            FROM releases r");
        usort($rows, fn ($a, $b) => strcmp($b['product'], $a['product']) ?: Releases::compare($b['version'], $a['version']));

        return $this->view('releases', ['rows' => $rows, 'maxUpload' => ini_get('upload_max_filesize')]);
    }

    public function releaseUpload(Request $r): Response
    {
        if ($res = $this->auth($r)) {
            return $res;
        }
        $file = $r->files['zip'] ?? null;
        if (! is_array($file) || ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            return $this->back('/admin/releases', 'Файлът не е качен (проверете upload_max_filesize / post_max_size).', 'error');
        }
        $version = (string) ($r->post['version'] ?? '');
        if ($version === '' && preg_match('/(\d+\.\d+\.\d+[0-9A-Za-z.\-+]*)\.(zip|exe)$/', (string) $file['name'], $m)) {
            $version = $m[1];
        }
        try {
            Releases::add($file['tmp_name'], $version, trim((string) ($r->post['notes'] ?? '')), ! empty($r->post['publish']), true,
                (string) ($r->post['product'] ?? 'pos'), ! empty($r->post['urgent']));
        } catch (\InvalidArgumentException|\RuntimeException $e) {
            return $this->back('/admin/releases', $e->getMessage(), 'error');
        }

        return $this->back('/admin/releases', 'Версията е качена.');
    }

    public function releasePublish(Request $r): Response
    {
        if ($res = $this->auth($r)) {
            return $res;
        }
        Db::update('releases', $this->id($r), ['published' => ! empty($r->post['published']) ? 1 : 0]);

        return $this->back('/admin/releases', ! empty($r->post['published']) ? 'Публикувана – агентите ще я видят.' : 'Скрита от агентите.');
    }

    public function releaseUrgent(Request $r): Response
    {
        if ($res = $this->auth($r)) {
            return $res;
        }
        Db::update('releases', $this->id($r), ['urgent' => ! empty($r->post['urgent']) ? 1 : 0]);

        return $this->back('/admin/releases', ! empty($r->post['urgent'])
            ? 'Спешна – агентите я инсталират при следващата проверка (до час), не нощем.'
            : 'Обикновена – агентите я инсталират в нощния прозорец.');
    }

    public function releaseDelete(Request $r): Response
    {
        if ($res = $this->auth($r)) {
            return $res;
        }
        Releases::delete($this->id($r));

        return $this->back('/admin/releases', 'Версията е изтрита.');
    }

    // ── settings ───────────────────────────────────────────────────────

    public function settings(Request $r): Response
    {
        if ($res = $this->auth($r)) {
            return $res;
        }

        return $this->view('settings', ['publicKey' => Signer::configured() ? Signer::publicKey() : null]);
    }

    public function password(Request $r): Response
    {
        if ($res = $this->auth($r)) {
            return $res;
        }
        $row = Db::one('SELECT * FROM admins WHERE id = ?', [$this->admin['id']]);
        $new = (string) ($r->post['new'] ?? '');
        if (! password_verify((string) ($r->post['current'] ?? ''), $row['password_hash'])) {
            return $this->back('/admin/settings', 'Текущата парола е грешна.', 'error');
        }
        if (strlen($new) < 10) {
            return $this->back('/admin/settings', 'Новата парола трябва да е поне 10 знака.', 'error');
        }
        Db::update('admins', (int) $row['id'], ['password_hash' => password_hash($new, PASSWORD_DEFAULT)]);

        return $this->back('/admin/settings', 'Паролата е сменена.');
    }
}

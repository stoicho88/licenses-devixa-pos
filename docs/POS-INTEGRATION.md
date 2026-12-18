# Връзка с Devixa POS (restaurant-pos)

POS вече може да проверява ключа (`App\Domain\License\License`). Това остава за добавяне в POS, за да работи активирането автоматично.

## 1. `.env` / config

```env
LICENSE_PUBLIC_KEY=…            # php bin/console public-key на лицензния сървър
LICENSE_SERVER_URL=https://license.devixa.de
```

```php
// config/license.php
'server_url' => env('LICENSE_SERVER_URL', 'https://license.devixa.de'),
```

## 2. `app/Domain/License/LicenseServer.php`

```php
<?php

namespace App\Domain\License;

use App\Domain\DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

/** Talks to license.devixa.de: activate with a code, refresh the key daily. */
final class LicenseServer
{
    private static function post(string $path, array $data, ?string $key = null): array
    {
        $http = Http::timeout(15)->acceptJson();
        if ($key) {
            $http = $http->withToken($key);
        }
        $res = $http->post(rtrim(config('license.server_url'), '/').$path, $data);
        $json = $res->json() ?? [];
        if (! $res->successful()) {
            throw new DomainException($json['message'] ?? 'Лицензният сървър не отговаря (HTTP '.$res->status().').', $res->status());
        }

        return $json;
    }

    private static function context(): array
    {
        return [
            'install_id' => License::state()['install_id'],
            'pos_version' => trim((string) @file_get_contents(base_path('VERSION'))),
            'site_name' => (string) config('app.name'),
        ];
    }

    /** Администрация → Абонамент → „Активирай“ с кода от Devixa. */
    public static function activate(string $code): array
    {
        $res = self::post('/api/v1/activate', ['code' => $code] + self::context());

        return License::install($res['key']);
    }

    /** Daily (scheduler). Keeps the current key on errors: it expires on its own. */
    public static function refresh(): ?string
    {
        $key = (string) DB::table('pos_settings')->where('key', 'license_key')->value('value');
        if ($key === '') {
            return null;                                   // trial or never activated
        }
        try {
            $res = self::post('/api/v1/refresh', self::context(), $key);
            License::install($res['key']);
            self::note(null);

            return null;
        } catch (DomainException $e) {
            self::note($e->getMessage());                  // shown in Администрация → Абонамент

            return $e->getMessage();
        } catch (\Throwable $e) {
            return null;                                   // offline: try again tomorrow
        }
    }

    private static function note(?string $message): void
    {
        DB::table('pos_settings')->updateOrInsert(['key' => 'license_server_message'],
            ['value' => $message, 'updated_at' => now(), 'created_at' => now()]);
    }
}
```

## 3. Route, команда, scheduler

```php
// routes/web.php (в групата на администрацията, до /license)
Route::post('/license/activate', fn (Request $r) => ['license' => LicenseServer::activate(
    $r->validate(['code' => 'required|string|max:40'])['code'])]);

// routes/console.php
Artisan::command('license:refresh', fn () => $this->info(LicenseServer::refresh() ?? 'ok'));
Schedule::command('license:refresh')->dailyAt('04:'.str_pad((string) random_int(0, 59), 2, '0', STR_PAD_LEFT));
```

Локалният инсталатор вече пуска scheduler-а (`schedule:run` всяка минута). Ако не го прави, сложете го като Windows Task или cron.

## 4. Малки промени в `License`

- `state()`: върнете и `subscription_until` от payload-а. Екранът „Абонамент“ трябва да показва тази дата, не `expires_at` (онлайн ключът е за най-много 31 дни и се подновява всеки ден).
- `forget()`: сега само чисти кеша. Ако искате бутон „Премахни лиценза“, трябва да трие и `license_key` и по желание да вика `POST /api/v1/deactivate`, за да освободи мястото.

## 5. Агентът (обновяване на POS)

`windows-agent/app/pos_update.py` праща `Authorization: Bearer <license.key>` и `X-Install-Id: <license.install_id>`. Затова `AgentController::hello` трябва да връща в `license` и `key` (стойността на `license_key`), и `install_id`. Сега `array_intersect_key` ги изрязва. Агентът е на машината на ресторанта и ключът не е тайна за този клиент: той е подписан и вързан за тази инсталация.

URL-ът в агента вече е правилен: `https://license.devixa.de/api/pos/latest`.


## Автоматични обновявания (Windows агентът)

Агентът на всеки обект (Windows услуга) проверява на всеки час:

- `GET /api/pos/latest` – Devixa POS (само с „updates“ в абонамента);
- `GET /api/agent/latest` – самият агент (всяка валидна инсталация; заглавие `X-Agent-Version` → колона „агент“ в инсталациите).

Отговор: `{product, version, url, sha256, size, notes, urgent, published_at}`. Обикновените версии се инсталират в нощния
прозорец на агента (по подразбиране 03:00–05:00), спешните (`urgent`) – веднага. POS при грешка се връща на старата версия.

Публикуване от сглобяването: `POST /api/v1/releases` (multipart: `product`=pos|agent, `version`, `notes`, `publish`=1,
`urgent`=1, `file`), `Authorization: Bearer RELEASE_TOKEN`. В restaurant-pos: `./build-windows.sh windows --publish`.

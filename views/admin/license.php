<?php
use Devixa\License\Events;
use Devixa\License\Licenses;
use Devixa\License\Plans;

$features = Licenses::features($license);
$active = array_filter($installations, fn ($i) => $i['released_at'] === null);
?>
<div class="head">
  <h1>Абонамент #<?= $license['id'] ?> <?= license_badge($license) ?></h1>
  <a class="btn" href="/admin/licenses/<?= $license['id'] ?>/edit">Редактирай</a>
</div>

<div class="grid2">
  <section class="card">
    <dl class="props">
      <dt>Клиент</dt><dd><a href="/admin/customers/<?= $customer['id'] ?>"><?= e($customer['company'] ?: $customer['name']) ?></a></dd>
      <dt>План</dt><dd><?= e(Plans::label($license['plan'])) ?></dd>
      <dt>Валиден до</dt><dd><b><?= bg_date($license['expires_at']) ?></b> <span class="muted">(<?= days_left($license['expires_at']) >= 0 ? 'още '.days_left($license['expires_at']).' дни' : 'изтекъл' ?>)</span></dd>
      <dt>Места</dt><dd><?= count($active) ?> / <?= (int) $license['seats'] ?></dd>
      <dt>Функции</dt><dd><?php foreach (Plans::FEATURES as $k => $label): ?><div class="<?= in_array($k, $features, true) ? '' : 'off' ?>"><?= in_array($k, $features, true) ? '✓' : '✗' ?> <?= e($label) ?></div><?php endforeach ?></dd>
      <?php if ($license['notes']): ?><dt>Бележки</dt><dd class="pre"><?= e($license['notes']) ?></dd><?php endif ?>
    </dl>
  </section>

  <section class="card">
    <h2>Код за активиране</h2>
    <div class="code-box"><code id="code"><?= e($license['activation_code']) ?></code><button class="btn small" data-copy="code" type="button">Копирай</button></div>
    <p class="muted small">Клиентът го въвежда в POS → Администрация → Абонамент. POS се свързва сам и после опреснява ключа всеки ден.</p>
    <div class="row-actions">
      <form method="post" action="/admin/licenses/<?= $license['id'] ?>/code" data-confirm="Да се генерира нов код? Старият спира да работи за нови активирания."><?= csrf_field() ?><button class="btn small">Нов код</button></form>
      <?php if ($license['status'] === 'active'): ?>
        <form method="post" action="/admin/licenses/<?= $license['id'] ?>/status" data-confirm="Да се спре абонаментът? POS спира да получава нов ключ."><?= csrf_field() ?><input type="hidden" name="status" value="revoked"><button class="btn small danger">Спри абонамента</button></form>
      <?php else: ?>
        <form method="post" action="/admin/licenses/<?= $license['id'] ?>/status"><?= csrf_field() ?><input type="hidden" name="status" value="active"><button class="btn small">Възстанови</button></form>
      <?php endif ?>
    </div>
  </section>
</div>

<section class="card">
  <h2>Удължи / плащане</h2>
  <form method="post" action="/admin/licenses/<?= $license['id'] ?>/extend" class="inline-form">
    <?= csrf_field() ?>
    <label>С
      <select name="months"><option value="1">1 месец</option><option value="3">3 месеца</option><option value="6">6 месеца</option><option value="12" selected>12 месеца</option><option value="0">— до дата —</option></select>
    </label>
    <label>или до<input type="date" name="to_date"></label>
    <label>Сума<input name="amount" size="7" placeholder="0.00"></label>
    <label>Валута<select name="currency"><option>EUR</option><option>BGN</option></select></label>
    <label>Фактура / референция<input name="reference" size="12"></label>
    <label class="grow">Бележка<input name="note"></label>
    <button class="primary">Удължи</button>
  </form>
  <p class="muted small">Удължава се от по-късната дата: сегашния край или днес. Дата в полето „до“ има предимство.</p>
  <?php if ($extensions): ?>
  <table>
    <thead><tr><th>Кога</th><th>От</th><th>До</th><th>Сума</th><th>Референция</th><th>Бележка</th><th>Кой</th></tr></thead>
    <?php foreach ($extensions as $x): ?>
    <tr>
      <td class="small"><?= bg_date($x['created_at'], true) ?></td>
      <td><?= bg_date($x['previous_expires_at']) ?></td>
      <td><b><?= bg_date($x['new_expires_at']) ?></b></td>
      <td><?= $x['amount'] !== '' ? e($x['amount'].' '.$x['currency']) : '—' ?></td>
      <td><?= e($x['reference']) ?></td>
      <td class="small"><?= e($x['note']) ?></td>
      <td class="small muted"><?= e($x['admin_email']) ?></td>
    </tr>
    <?php endforeach ?>
  </table>
  <?php endif ?>
</section>

<section class="card">
  <h2>Инсталации на POS</h2>
  <?php if (! $installations): ?><p class="muted">Още няма активирана инсталация.</p><?php else: ?>
  <table>
    <thead><tr><th>Обект</th><th>Install ID</th><th>Версия</th><th>Първо / последно</th><th>IP</th><th></th></tr></thead>
    <?php foreach ($installations as $i): ?>
    <tr class="<?= $i['released_at'] ? 'released' : '' ?>">
      <td><?= e($i['site_name'] ?: '—') ?></td>
      <td class="mono small"><?= e($i['install_id']) ?></td>
      <td><?= e($i['pos_version'] ?: '—') ?></td>
      <td class="small"><?= bg_date($i['first_seen_at']) ?> / <b><?= bg_date($i['last_seen_at'], true) ?></b></td>
      <td class="small muted"><?= e($i['ip']) ?></td>
      <td>
        <?php if ($i['released_at']): ?><span class="muted small">освободена <?= bg_date($i['released_at']) ?></span>
        <?php else: ?>
        <form method="post" action="/admin/installations/<?= $i['id'] ?>/release" data-confirm="Да се освободи мястото? Тази инсталация няма да получава нов ключ."><?= csrf_field() ?><button class="btn small">Освободи</button></form>
        <?php endif ?>
      </td>
    </tr>
    <?php endforeach ?>
  </table>
  <?php endif ?>

  <details class="offline" <?= $offlineKey ? 'open' : '' ?>>
    <summary>Офлайн ключ (POS без интернет)</summary>
    <?php if ($offlineKey): ?>
      <textarea id="offkey" rows="4" readonly class="mono"><?= e($offlineKey) ?></textarea>
      <button class="btn small" type="button" data-copy="offkey">Копирай ключа</button>
      <p class="muted small">Показва се само сега. Валиден е до края на абонамента; при удължаване трябва нов.</p>
    <?php endif ?>
    <form method="post" action="/admin/licenses/<?= $license['id'] ?>/offline-key" class="inline-form">
      <?= csrf_field() ?>
      <label class="grow">Install ID (от POS → Администрация → Абонамент)<input name="install_id" required pattern="[A-Za-z0-9\-]{8,64}"></label>
      <button class="btn">Издай офлайн ключ</button>
    </form>
  </details>
</section>

<section class="card">
  <h2>Събития</h2>
  <table>
    <?php foreach ($events as $ev): ?>
    <tr>
      <td class="nowrap small"><?= bg_date($ev['created_at'], true) ?></td>
      <td><span class="ev ev-<?= e($ev['type']) ?>"><?= e(Events::LABELS[$ev['type']] ?? $ev['type']) ?></span></td>
      <td class="small muted mono"><?= e(mb_strimwidth((string) $ev['detail'], 0, 120, '…')) ?></td>
      <td class="small muted"><?= e($ev['ip']) ?></td>
    </tr>
    <?php endforeach ?>
  </table>
</section>

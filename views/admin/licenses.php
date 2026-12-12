<?php use Devixa\License\Plans; ?>
<div class="head">
  <h1>Абонаменти</h1>
  <div class="tabs">
    <?php foreach (['all' => 'Всички', 'active' => 'Активни', 'expired' => 'Изтекли', 'revoked' => 'Спрени'] as $k => $label): ?>
      <a href="?filter=<?= $k ?>" class="<?= $filter === $k ? 'on' : '' ?>"><?= $label ?></a>
    <?php endforeach ?>
  </div>
  <a class="btn primary" href="/admin/licenses/new">+ Нов абонамент</a>
</div>
<section class="card">
<?php if (! $rows): ?><p class="muted">Няма.</p><?php else: ?>
<table>
  <thead><tr><th>#</th><th>Клиент</th><th>План</th><th>Места</th><th>Валиден до</th><th>Последна връзка</th><th>Състояние</th></tr></thead>
  <?php foreach ($rows as $l): ?>
  <tr>
    <td><a href="/admin/licenses/<?= $l['id'] ?>">#<?= $l['id'] ?></a></td>
    <td><a href="/admin/licenses/<?= $l['id'] ?>"><?= e($l['company'] ?: $l['customer_name']) ?></a></td>
    <td><?= e(Plans::label($l['plan'])) ?></td>
    <td><?= (int) $l['used'] ?> / <?= (int) $l['seats'] ?></td>
    <td><?= bg_date($l['expires_at']) ?></td>
    <td class="small"><?= bg_date($l['last_seen'], true) ?></td>
    <td><?= license_badge($l) ?></td>
  </tr>
  <?php endforeach ?>
</table>
<?php endif ?>
</section>

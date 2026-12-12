<?php use Devixa\License\Plans; ?>
<div class="head">
  <h1><?= e($customer['company'] ?: $customer['name']) ?></h1>
  <a class="btn" href="/admin/customers/<?= $customer['id'] ?>/edit">Редактирай</a>
  <a class="btn primary" href="/admin/licenses/new?customer=<?= $customer['id'] ?>">+ Нов абонамент</a>
</div>
<section class="card">
  <dl class="props">
    <dt>Лице за контакт</dt><dd><?= e($customer['name']) ?></dd>
    <dt>Фирма</dt><dd><?= e($customer['company']) ?: '—' ?></dd>
    <dt>ЕИК</dt><dd><?= e($customer['eik']) ?: '—' ?></dd>
    <dt>Имейл</dt><dd><?= $customer['email'] ? '<a href="mailto:'.e($customer['email']).'">'.e($customer['email']).'</a>' : '—' ?></dd>
    <dt>Телефон</dt><dd><?= e($customer['phone']) ?: '—' ?></dd>
    <dt>Бележки</dt><dd class="pre"><?= e($customer['notes']) ?: '—' ?></dd>
  </dl>
</section>
<section class="card">
  <h2>Абонаменти</h2>
  <?php if (! $licenses): ?><p class="muted">Още няма. <a href="/admin/licenses/new?customer=<?= $customer['id'] ?>">Създайте абонамент</a>.</p><?php else: ?>
  <table>
    <thead><tr><th>#</th><th>План</th><th>Места</th><th>Валиден до</th><th>Състояние</th></tr></thead>
    <?php foreach ($licenses as $l): ?>
    <tr>
      <td><a href="/admin/licenses/<?= $l['id'] ?>">#<?= $l['id'] ?></a></td>
      <td><?= e(Plans::label($l['plan'])) ?></td>
      <td><?= (int) $l['used'] ?> / <?= (int) $l['seats'] ?></td>
      <td><?= bg_date($l['expires_at']) ?></td>
      <td><?= license_badge($l) ?></td>
    </tr>
    <?php endforeach ?>
  </table>
  <?php endif ?>
</section>

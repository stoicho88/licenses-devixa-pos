<div class="head">
  <h1>Клиенти</h1>
  <form method="get" class="search"><input name="q" value="<?= e($q) ?>" placeholder="Търсене: име, фирма, ЕИК, имейл"></form>
  <a class="btn primary" href="/admin/customers/new">+ Нов клиент</a>
</div>
<section class="card">
<?php if (! $rows): ?><p class="muted">Няма клиенти.</p><?php else: ?>
<table>
  <thead><tr><th>Клиент</th><th>ЕИК</th><th>Контакт</th><th>Абонаменти</th><th>Платено до</th></tr></thead>
  <?php foreach ($rows as $c): ?>
  <tr>
    <td><a href="/admin/customers/<?= $c['id'] ?>"><b><?= e($c['company'] ?: $c['name']) ?></b></a><?php if ($c['company']): ?><div class="muted small"><?= e($c['name']) ?></div><?php endif ?></td>
    <td><?= e($c['eik']) ?></td>
    <td class="small"><?= e($c['email']) ?><br><?= e($c['phone']) ?></td>
    <td><?= (int) $c['licenses'] ?></td>
    <td><?= bg_date($c['until']) ?></td>
  </tr>
  <?php endforeach ?>
</table>
<?php endif ?>
</section>

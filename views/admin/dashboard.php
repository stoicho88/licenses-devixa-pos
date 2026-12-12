<?php use Devixa\License\Events; ?>
<h1>Табло</h1>
<?php if (! $signer): ?>
  <div class="flash error">Няма ключ за подписване. На сървъра: <code>php bin/console keygen</code></div>
<?php endif ?>
<div class="stats">
  <a class="stat" href="/admin/customers"><b><?= $stats['customers'] ?></b><span>клиенти</span></a>
  <a class="stat" href="/admin/licenses?filter=active"><b><?= $stats['active'] ?></b><span>активни абонамента</span></a>
  <div class="stat"><b><?= $stats['installations'] ?></b><span>свързани POS</span></div>
  <a class="stat <?= $stats['expired'] ? 'warn' : '' ?>" href="/admin/licenses?filter=expired"><b><?= $stats['expired'] ?></b><span>изтекли</span></a>
</div>

<div class="grid2">
  <section class="card">
    <h2>Изтичат до 30 дни</h2>
    <?php if (! $expiring): ?><p class="muted">Няма.</p><?php else: ?>
    <table>
      <?php foreach ($expiring as $l): ?>
      <tr>
        <td><a href="/admin/licenses/<?= $l['id'] ?>"><?= e($l['company'] ?: $l['customer_name']) ?></a></td>
        <td><?= bg_date($l['expires_at']) ?></td>
        <td><?= license_badge($l) ?></td>
      </tr>
      <?php endforeach ?>
    </table>
    <?php endif ?>
  </section>
  <section class="card">
    <h2>POS без връзка над 3 дни</h2>
    <?php if (! $silent): ?><p class="muted">Всички се обаждат.</p><?php else: ?>
    <table>
      <?php foreach ($silent as $i): ?>
      <tr>
        <td><a href="/admin/licenses/<?= $i['lid'] ?>"><?= e($i['company'] ?: $i['customer_name']) ?></a><div class="muted small"><?= e($i['site_name']) ?></div></td>
        <td><?= bg_date($i['last_seen_at'], true) ?></td>
      </tr>
      <?php endforeach ?>
    </table>
    <?php endif ?>
  </section>
</div>

<section class="card">
  <h2>Последни събития</h2>
  <table>
    <?php foreach ($events as $ev): ?>
    <tr>
      <td class="nowrap small"><?= bg_date($ev['created_at'], true) ?></td>
      <td><?php if ($ev['license_id']): ?><a href="/admin/licenses/<?= $ev['license_id'] ?>"><?= e($ev['company'] ?: $ev['customer_name']) ?></a><?php else: ?><span class="muted">—</span><?php endif ?></td>
      <td><span class="ev ev-<?= e($ev['type']) ?>"><?= e(Events::LABELS[$ev['type']] ?? $ev['type']) ?></span></td>
      <td class="small muted mono"><?= e(mb_strimwidth((string) $ev['detail'], 0, 90, '…')) ?></td>
      <td class="small muted"><?= e($ev['ip']) ?></td>
    </tr>
    <?php endforeach ?>
  </table>
</section>

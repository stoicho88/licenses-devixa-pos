<h1>Версии на POS</h1>
<section class="card">
  <h2>Качи нова версия</h2>
  <form method="post" action="/admin/releases" enctype="multipart/form-data" class="inline-form">
    <?= csrf_field() ?>
    <label>Zip от <code>deploy/build-release.sh</code><input type="file" name="zip" accept=".zip" required></label>
    <label>Версия<input name="version" placeholder="от името на файла" size="12"></label>
    <label class="grow">Какво ново<input name="notes"></label>
    <label class="check"><input type="checkbox" name="publish" value="1"> Публикувай веднага</label>
    <button class="primary">Качи</button>
  </form>
  <p class="muted small">Лимит за качване на сървъра: <?= e($maxUpload) ?>. За големи файлове: <code>php bin/console release:add път/до/devixa-pos-1.2.3.zip</code></p>
</section>
<section class="card">
  <?php if (! $rows): ?><p class="muted">Няма качени версии.</p><?php else: ?>
  <table>
    <thead><tr><th>Версия</th><th>Качена</th><th>Размер</th><th>SHA256</th><th>Инсталации</th><th>Какво ново</th><th></th></tr></thead>
    <?php foreach ($rows as $r): ?>
    <tr>
      <td><b><?= e($r['version']) ?></b> <?= $r['published'] ? '<span class="badge green">публикувана</span>' : '<span class="badge">скрита</span>' ?></td>
      <td class="small"><?= bg_date($r['created_at'], true) ?></td>
      <td class="small"><?= human_size((int) $r['size']) ?></td>
      <td class="mono small" title="<?= e($r['sha256']) ?>"><?= e(substr($r['sha256'], 0, 12)) ?>…</td>
      <td><?= (int) $r['installs'] ?></td>
      <td class="small"><?= e($r['notes']) ?></td>
      <td class="row-actions">
        <form method="post" action="/admin/releases/<?= $r['id'] ?>/publish"><?= csrf_field() ?><input type="hidden" name="published" value="<?= $r['published'] ? '' : '1' ?>"><button class="btn small"><?= $r['published'] ? 'Скрий' : 'Публикувай' ?></button></form>
        <form method="post" action="/admin/releases/<?= $r['id'] ?>/delete" data-confirm="Да се изтрие версия <?= e($r['version']) ?>?"><?= csrf_field() ?><button class="btn small danger">Изтрий</button></form>
      </td>
    </tr>
    <?php endforeach ?>
  </table>
  <?php endif ?>
</section>

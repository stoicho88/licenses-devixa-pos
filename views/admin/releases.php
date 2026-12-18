<h1>Версии: POS, среда (PHP) и Windows агент</h1>
<section class="card">
  <h2>Качи нова версия</h2>
  <form method="post" action="/admin/releases" enctype="multipart/form-data" class="inline-form">
    <?= csrf_field() ?>
    <label>Продукт<select name="product"><?php foreach (\Devixa\License\Releases::PRODUCTS as $key => $label): ?><option value="<?= e($key) ?>"><?= e($label) ?></option><?php endforeach ?></select></label>
    <label>Файл (POS: <code>devixa-pos-*.zip</code>, среда: <code>devixa-runtime-*.zip</code>, агент: <code>ErpNetFiscalAgent-Setup-*.exe</code>)<input type="file" name="zip" accept=".zip,.exe" required></label>
    <label>Версия<input name="version" placeholder="от името на файла" size="12"></label>
    <label class="grow">Какво ново<input name="notes"></label>
    <label class="check"><input type="checkbox" name="publish" value="1"> Публикувай веднага</label>
    <label class="check"><input type="checkbox" name="urgent" value="1"> Спешна (не чака нощта)</label>
    <button class="primary">Качи</button>
  </form>
  <p class="muted small">Агентите на обектите проверяват на всеки час и инсталират новата версия сами – нощем (03:00–05:00),
    а спешните веднага. При грешка POS се връща на старата версия. Средата (FrankenPHP + PHP) се сменя само ако инсталираният POS я поддържа. Лимит за качване: <?= e($maxUpload) ?>.
    От сглобяването: <code>./build-windows.sh windows --publish</code> (restaurant-pos) или
    <code>php bin/console release:add файл [версия] [бележки] --product=agent --publish --urgent</code></p>
</section>
<section class="card">
  <?php if (! $rows): ?><p class="muted">Няма качени версии.</p><?php else: ?>
  <table>
    <thead><tr><th>Продукт</th><th>Версия</th><th>Качена</th><th>Размер</th><th>SHA256</th><th>Инсталации</th><th>Какво ново</th><th></th></tr></thead>
    <?php foreach ($rows as $r): ?>
    <tr>
      <td><?= e(\Devixa\License\Releases::PRODUCTS[$r['product']] ?? $r['product']) ?></td>
      <td><b><?= e($r['version']) ?></b> <?= $r['published'] ? '<span class="badge green">публикувана</span>' : '<span class="badge">скрита</span>' ?>
        <?= ! empty($r['urgent']) ? '<span class="badge red">спешна</span>' : '' ?></td>
      <td class="small"><?= bg_date($r['created_at'], true) ?></td>
      <td class="small"><?= human_size((int) $r['size']) ?></td>
      <td class="mono small" title="<?= e($r['sha256']) ?>"><?= e(substr($r['sha256'], 0, 12)) ?>…</td>
      <td><?= (int) $r['installs'] ?></td>
      <td class="small"><?= e($r['notes']) ?></td>
      <td class="row-actions">
        <form method="post" action="/admin/releases/<?= $r['id'] ?>/publish"><?= csrf_field() ?><input type="hidden" name="published" value="<?= $r['published'] ? '' : '1' ?>"><button class="btn small"><?= $r['published'] ? 'Скрий' : 'Публикувай' ?></button></form>
        <form method="post" action="/admin/releases/<?= $r['id'] ?>/urgent"><?= csrf_field() ?><input type="hidden" name="urgent" value="<?= ! empty($r['urgent']) ? '' : '1' ?>"><button class="btn small"><?= ! empty($r['urgent']) ? 'Не е спешна' : 'Спешна' ?></button></form>
        <form method="post" action="/admin/releases/<?= $r['id'] ?>/delete" data-confirm="Да се изтрие версия <?= e($r['version']) ?>?"><?= csrf_field() ?><button class="btn small danger">Изтрий</button></form>
      </td>
    </tr>
    <?php endforeach ?>
  </table>
  <?php endif ?>
</section>

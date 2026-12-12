<?php
use Devixa\License\Licenses;
use Devixa\License\Plans;

$editing = $license !== null;
$plan = $license['plan'] ?? 'standard';
$features = $editing ? Licenses::features($license) : Plans::PLANS['standard']['features'];
$seats = $license['seats'] ?? Plans::PLANS['standard']['seats'];
?>
<h1><?= $editing ? 'Абонамент #'.$license['id'] : 'Нов абонамент' ?></h1>
<form class="card form" method="post" action="<?= $editing ? '/admin/licenses/'.$license['id'] : '/admin/licenses' ?>">
  <?= csrf_field() ?>
  <?php if (! $editing): ?>
  <label>Клиент *
    <select name="customer_id" required>
      <option value="">— изберете —</option>
      <?php foreach ($customers as $c): ?>
        <option value="<?= $c['id'] ?>" <?= $c['id'] == $customerId ? 'selected' : '' ?>><?= e($c['company'] ?: $c['name']) ?><?= $c['company'] ? ' – '.e($c['name']) : '' ?></option>
      <?php endforeach ?>
    </select>
  </label>
  <?php endif ?>
  <div class="row2">
    <label>План
      <select name="plan" id="plan">
        <?php foreach (Plans::PLANS as $k => $p): ?>
          <option value="<?= $k ?>" <?= $k === $plan ? 'selected' : '' ?> data-features="<?= e(implode(',', $p['features'])) ?>" data-seats="<?= $p['seats'] ?>"><?= e($p['label']) ?></option>
        <?php endforeach ?>
      </select>
    </label>
    <label>Места (инсталации на POS)<input type="number" name="seats" id="seats" min="1" max="999" value="<?= (int) $seats ?>"></label>
  </div>
  <fieldset>
    <legend>Функции</legend>
    <?php foreach (Plans::FEATURES as $k => $label): ?>
      <label class="check"><input type="checkbox" name="features[]" value="<?= $k ?>" <?= in_array($k, $features, true) ? 'checked' : '' ?>> <?= e($label) ?> <code><?= $k ?></code></label>
    <?php endforeach ?>
    <p class="muted small">Продажбите, сметките, касовите бонове и Z отчетът работят винаги, с или без абонамент.</p>
  </fieldset>
  <?php if (! $editing): ?>
  <div class="row2">
    <label>Срок
      <select name="months">
        <option value="1">1 месец</option><option value="3">3 месеца</option><option value="6">6 месеца</option><option value="12" selected>12 месеца</option>
      </select>
    </label>
    <label>…или валиден до (дата)<input type="date" name="expires_at"></label>
  </div>
  <?php else: ?>
  <p class="muted">Срокът се променя с „Удължи“ на страницата на абонамента.</p>
  <?php endif ?>
  <label>Бележки<textarea name="notes" rows="2"><?= e($license['notes'] ?? '') ?></textarea></label>
  <div class="actions">
    <button class="primary"><?= $editing ? 'Запиши' : 'Създай абонамент' ?></button>
    <a class="btn" href="<?= $editing ? '/admin/licenses/'.$license['id'] : '/admin/licenses' ?>">Отказ</a>
  </div>
</form>
<script>
document.getElementById('plan').addEventListener('change', e => {
  const o = e.target.selectedOptions[0];
  if (e.target.value === 'custom') return;
  const f = o.dataset.features.split(',');
  document.querySelectorAll('input[name="features[]"]').forEach(c => c.checked = f.includes(c.value));
  document.getElementById('seats').value = o.dataset.seats;
});
</script>

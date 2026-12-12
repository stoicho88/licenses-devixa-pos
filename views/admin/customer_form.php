<?php $editing = ! empty($customer['id']); ?>
<h1><?= $editing ? 'Редакция на клиент' : 'Нов клиент' ?></h1>
<form class="card form" method="post" action="<?= $editing ? '/admin/customers/'.$customer['id'] : '/admin/customers' ?>">
  <?= csrf_field() ?>
  <div class="row2">
    <label>Име на обекта / лице за контакт *<input name="name" value="<?= e($customer['name']) ?>" required></label>
    <label>Фирма<input name="company" value="<?= e($customer['company']) ?>"></label>
  </div>
  <div class="row3">
    <label>ЕИК<input name="eik" value="<?= e($customer['eik']) ?>"></label>
    <label>Имейл<input type="email" name="email" value="<?= e($customer['email']) ?>"></label>
    <label>Телефон<input name="phone" value="<?= e($customer['phone']) ?>"></label>
  </div>
  <label>Бележки<textarea name="notes" rows="3"><?= e($customer['notes']) ?></textarea></label>
  <div class="actions">
    <button class="primary">Запиши</button>
    <a class="btn" href="<?= $editing ? '/admin/customers/'.$customer['id'] : '/admin/customers' ?>">Отказ</a>
  </div>
</form>

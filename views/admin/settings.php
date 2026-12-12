<h1>Настройки</h1>
<section class="card">
  <h2>Публичен ключ за POS</h2>
  <?php if ($publicKey): ?>
    <p>Сложете го в <code>.env</code> на всеки Devixa POS (и в инсталатора):</p>
    <div class="code-box"><code id="pk">LICENSE_PUBLIC_KEY=<?= e($publicKey) ?></code><button class="btn small" type="button" data-copy="pk">Копирай</button></div>
    <p class="muted small">Частният ключ е само в <code>.env</code> на този сървър. Пазете копие на сигурно място: ако се загуби, всички POS трябва да получат нов публичен ключ.</p>
  <?php else: ?>
    <div class="flash error">Няма ключ. На сървъра: <code>php bin/console keygen</code></div>
  <?php endif ?>
</section>
<section class="card">
  <h2>Смяна на паролата</h2>
  <form method="post" action="/admin/settings/password" class="inline-form">
    <?= csrf_field() ?>
    <label>Текуща<input type="password" name="current" required autocomplete="current-password"></label>
    <label>Нова (поне 10 знака)<input type="password" name="new" required minlength="10" autocomplete="new-password"></label>
    <button class="primary">Смени</button>
  </form>
</section>

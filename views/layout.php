<!doctype html>
<html lang="bg">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Devixa Лицензи</title>
<link rel="stylesheet" href="/assets/admin.css">
</head>
<body>
<header class="top">
  <a class="brand" href="/admin"><span class="dot"></span>Devixa <b>Лицензи</b></a>
  <nav>
    <a href="/admin">Табло</a>
    <a href="/admin/customers">Клиенти</a>
    <a href="/admin/licenses">Абонаменти</a>
    <a href="/admin/releases">Версии на POS</a>
    <a href="/admin/settings">Настройки</a>
  </nav>
  <form method="post" action="/admin/logout" class="logout"><?= csrf_field() ?><span><?= e($admin['email'] ?? '') ?></span><button class="link">Изход</button></form>
</header>
<main>
<?php if (! empty($flash)): ?>
  <div class="flash <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div>
<?php endif ?>
<?= $content ?>
</main>
<script>
document.addEventListener('click', e => {
  const b = e.target.closest('[data-copy]');
  if (!b) return;
  const el = document.getElementById(b.dataset.copy);
  navigator.clipboard.writeText(el.value ?? el.textContent).then(() => { const t = b.textContent; b.textContent = 'Копирано ✓'; setTimeout(() => b.textContent = t, 1500); });
});
document.addEventListener('submit', e => { const m = e.target.dataset.confirm; if (m && !confirm(m)) e.preventDefault(); });
</script>
</body>
</html>

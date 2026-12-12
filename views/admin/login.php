<!doctype html>
<html lang="bg">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="robots" content="noindex">
<title>Вход – Devixa Лицензи</title>
<link rel="stylesheet" href="/assets/admin.css">
</head>
<body class="center">
<form class="card login" method="post" action="/admin/login">
  <div class="brand"><span class="dot"></span>Devixa <b>Лицензи</b></div>
  <?php if (! empty($flash)): ?><div class="flash <?= e($flash['type']) ?>"><?= e($flash['message']) ?></div><?php endif ?>
  <?php if ($noAdmins): ?>
    <div class="flash error">Още няма администратор. На сървъра пуснете:<br><code>php bin/console admin:create you@devixa.de</code></div>
  <?php endif ?>
  <?= csrf_field() ?>
  <label>Имейл<input type="email" name="email" required autofocus autocomplete="username"></label>
  <label>Парола<input type="password" name="password" required autocomplete="current-password"></label>
  <button class="primary">Вход</button>
</form>
</body>
</html>

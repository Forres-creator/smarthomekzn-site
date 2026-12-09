<?php
declare(strict_types=1);

header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header("Content-Security-Policy: default-src 'none'; style-src 'self'; form-action 'self'; frame-ancestors 'none'");
$hash = getenv('SMARTHOME_ADMIN_HASH') ?: '';
$dir = getenv('SMARTHOME_DATA_DIR') ?: '';
$secure = !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off';
$configured = $secure && is_dir($dir) && password_get_info($hash)['algoName'] !== 'unknown';
$authorized = false;
$error = '';
if ($configured) {
    ini_set('session.use_strict_mode', '1');
    session_name('sh_admin');
    session_set_cookie_params(['secure' => true, 'httponly' => true, 'samesite' => 'Strict']);
    session_start();
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    $authorized = ($_SESSION['until'] ?? 0) > time();
    if ($_SERVER['REQUEST_METHOD'] === 'POST' &&
            hash_equals($_SESSION['csrf'], (string)($_POST['csrf'] ?? ''))) {
        if (isset($_POST['logout'])) {
            $_SESSION = [];
            session_destroy();
        } elseif (!$authorized && password_verify((string)($_POST['password'] ?? ''), $hash)) {
            session_regenerate_id(true);
            $_SESSION['until'] = time() + 1800;
        } else {
            $error = 'Пароль не подошёл.';
        }
        if ($error === '') {
            header('Location: admin.php', true, 303);
            exit;
        }
    }
}

$type = ($_GET['type'] ?? '') === 'lead' ? 'lead' : 'order';
$records = [];
if ($authorized && is_file($dir . '/orders.jsonl')) {
    $file = fopen($dir . '/orders.jsonl', 'rb');
    if ($file && flock($file, LOCK_SH)) {
        while (($line = fgets($file)) !== false) {
            $row = json_decode($line, true);
            if (is_array($row) && ($row['type'] ?? '') === $type) $records[] = $row;
        }
        flock($file, LOCK_UN);
    }
    if ($file) fclose($file);
}
function h($value): string {
    return htmlspecialchars((string)$value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}
?>
<!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>Заявки — Smart Home Казань</title>
<link rel="stylesheet" href="admin.css">
</head>
<body><main>
<header><strong>SMART HOME / КАЗАНЬ</strong>
<?php if ($authorized): ?>
<form method="post"><input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>"><button name="logout">Выйти</button></form>
<?php endif; ?></header>
<h1>Заявки</h1>
<?php if (!$configured): ?>
<p>Для доступа настройте HTTPS, пароль и папку хранения заявок на сервере.</p>
<?php elseif (!$authorized): ?>
<form method="post" class="card">
<input type="hidden" name="csrf" value="<?= h($_SESSION['csrf']) ?>">
<label for="password">Пароль администратора</label>
<input id="password" name="password" type="password" autocomplete="current-password" required>
<?php if ($error): ?><p role="alert"><?= h($error) ?></p><?php endif; ?>
<button class="primary">Войти</button>
</form>
<?php else: ?>
<nav aria-label="Тип заявки">
<a href="?type=order" <?= $type === 'order' ? 'aria-current="page"' : '' ?>>Корзина</a>
<a href="?type=lead" <?= $type === 'lead' ? 'aria-current="page"' : '' ?>>Консультации</a>
</nav>
<?php if (!$records): ?><p>В этом разделе пока нет заявок.</p><?php endif; ?>
<?php foreach (array_reverse($records) as $row): ?>
<article class="card">
<small>№ <?= h($row['id']) ?> · <?= h(str_replace('T', ' ', substr($row['time'], 0, 16))) ?></small>
<h2><?= h($row['name']) ?></h2>
<a href="tel:<?= h(preg_replace('/[^+0-9]/', '', $row['phone'])) ?>"><?= h($row['phone']) ?></a>
<?php if ($type === 'order'): ?>
<ul><?php foreach ($row['items'] as $item): ?>
<li><?= h($item['name']) ?> × <?= h($item['qty']) ?></li>
<?php endforeach; ?></ul>
<p>Ориентировочная сумма <?= h(number_format($row['total'], 0, ',', ' ')) ?> ₽</p>
<?php else: ?>
<p><?= h($row['extra']['object'] ?? '') ?></p>
<p><?= h(implode(', ', $row['extra']['systems'] ?? [])) ?></p>
<?php endif; ?>
<?php if (!empty($row['comment'])): ?><p><?= h($row['comment']) ?></p><?php endif; ?>
</article>
<?php endforeach; ?>
<?php endif; ?>
</main></body></html>

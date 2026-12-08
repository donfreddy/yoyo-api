<?php

/*
 * Required first by public/index.php. A fresh download has no Composer packages (vendor/) or built admin assets
 * (public/build); until they exist this page lists the commands that add them, since the framework can't load yet.
 */
$steps = array_keys(array_filter([
    'composer install --no-dev --optimize-autoloader' => ! is_file(__DIR__.'/../vendor/autoload.php'),
    'npm ci && npm run build' => ! is_file(__DIR__.'/../public/build/manifest.json') && ! is_file(__DIR__.'/../public/hot'),
]));

if ($steps === []) {
    return;
}

http_response_code(503);
header('Content-Type: text/html; charset=utf-8');
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>One more step before installing</title>
    <style>
        :root { color-scheme: light dark; }
        body { margin: 0; padding: 48px 16px; font: 16px/1.6 system-ui, sans-serif; background: #f8fafc; color: #0f172a; }
        main { max-width: 640px; margin: 0 auto; }
        pre { padding: 16px; border-radius: 8px; background: #0f172a; color: #f8fafc; overflow-x: auto; }
        @media (prefers-color-scheme: dark) { body { background: #020617; color: #e2e8f0; } pre { background: #1e293b; } }
    </style>
</head>
<body>
<main>
    <h1>One more step before installing</h1>
    <p>This copy doesn't have its Composer packages or its built admin panel files yet. In the backend folder (the one with the <code>artisan</code> file), run:</p>
    <pre><?= htmlspecialchars(implode("\n", $steps)) ?></pre>
    <p>No terminal on your hosting? Run the commands on your computer, then upload the backend folder again, including <code>vendor/</code> and <code>public/build/</code>. Then reload this page to open the installer.</p>
    <p>The documentation's Backend and Deployment sections describe every step.</p>
</main>
</body>
</html>
<?php
exit;

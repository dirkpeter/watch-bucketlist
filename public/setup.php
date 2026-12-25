<?php

declare(strict_types=1);

/*
 * One-time setup: asks for the database access, the TMDB token and the first
 * user, creates the tables, the user and the first list, and writes config.php.
 * Locked as soon as config.php exists.
 */

use Flimmer\Installer;
use Flimmer\Paths;

require dirname(__DIR__) . '/app/bootstrap.php';

header('Content-Type: text/html; charset=utf-8');
header('Cache-Control: no-store');
header('X-Robots-Tag: noindex, nofollow');
header('X-Frame-Options: DENY');
header('X-Content-Type-Options: nosniff');
header("Content-Security-Policy: default-src 'none'; style-src 'unsafe-inline'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'");
header('Referrer-Policy: no-referrer');

$paths = Paths::detect();
$installer = new Installer($paths);

function e(?string $text): string
{
    return htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** @param array<string, string> $errors */
function field(string $name, string $label, string $type, array $values, array $errors, string $hint = '', string $autocomplete = 'off'): string
{
    $value = $type === 'password' ? '' : ($values[$name] ?? '');
    $error = isset($errors[$name]) ? '<p class="error" id="' . e($name) . '-error">' . e($errors[$name]) . '</p>' : '';
    $described = isset($errors[$name]) ? ' aria-describedby="' . e($name) . '-error" aria-invalid="true"' : '';

    return '<label for="' . e($name) . '">' . e($label) . '</label>'
        . ($hint !== '' ? '<p class="hint">' . e($hint) . '</p>' : '')
        . '<input type="' . e($type) . '" id="' . e($name) . '" name="' . e($name) . '" value="' . e($value) . '"'
        . ' autocomplete="' . e($autocomplete) . '"' . $described . '>'
        . $error;
}

function page(string $title, string $body, int $status = 200): never
{
    http_response_code($status);
    echo '<!doctype html><html lang="de"><head><meta charset="utf-8">'
        . '<meta name="viewport" content="width=device-width, initial-scale=1">'
        . '<meta name="robots" content="noindex, nofollow">'
        . '<title>' . e($title) . ' · Flimmer</title><style>'
        . ':root{color-scheme:light dark;--bg:#f2f0ec;--fg:#1f1d1a;--muted:#6b665e;--card:#fff;--line:#d9d4cc;--accent:#8a5a2b;--error:#b3261e;--ok:#2e6b30}'
        . '@media (prefers-color-scheme:dark){:root{--bg:#1b1a18;--fg:#f0ece6;--muted:#a8a197;--card:#262421;--line:#3d3a35;--accent:#d9a066;--error:#f2b8b5;--ok:#9ad49c}}'
        . '*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--fg);font:16px/1.5 system-ui,-apple-system,sans-serif}'
        . 'main{max-width:34rem;margin:0 auto;padding:2rem 1rem 4rem}h1{font-size:1.6rem;margin:0 0 1rem}h2{font-size:1.1rem;margin:2rem 0 .5rem}'
        . '.card{background:var(--card);border:1px solid var(--line);border-radius:12px;padding:1rem 1.25rem;margin:1rem 0}'
        . 'label{display:block;font-weight:600;margin-top:1rem}input{width:100%;font:inherit;padding:.6rem .7rem;margin-top:.25rem;border:1px solid var(--line);border-radius:8px;background:var(--bg);color:var(--fg)}'
        . 'input:focus{outline:2px solid var(--accent);outline-offset:1px}button{margin-top:1.5rem;font:inherit;font-weight:600;padding:.7rem 1.2rem;border:0;border-radius:8px;background:var(--accent);color:var(--card);cursor:pointer}'
        . '.hint{color:var(--muted);font-size:.9rem;margin:.1rem 0 0}.error{color:var(--error);font-size:.9rem;margin:.25rem 0 0}.ok{color:var(--ok)}'
        . 'code{font-size:.9em;background:var(--bg);padding:.1em .3em;border-radius:4px;word-break:break-all}ul{padding-left:1.2rem}'
        . '</style></head><body><main><h1>' . e($title) . '</h1>' . $body . '</main></body></html>';
    exit;
}

if ($installer->isInstalled()) {
    page(
        'Bereits eingerichtet',
        '<div class="card"><p>Flimmer ist schon eingerichtet. Die Einrichtung lässt sich nicht noch einmal ausführen.</p>'
        . '<p class="hint">Für eine neue Einrichtung muss zuerst <code>config.php</code> auf dem Server entfernt werden.</p></div>',
        403,
    );
}

$problems = $installer->requirementProblems();
if ($problems !== []) {
    page('Einrichtung nicht möglich', '<div class="card"><ul><li>' . implode('</li><li>', array_map('e', $problems)) . '</li></ul></div>', 500);
}

try {
    $tokenPath = $installer->ensureToken();
} catch (Throwable $e) {
    page('Einrichtung nicht möglich', '<div class="card"><p class="error">' . e($e->getMessage()) . '</p></div>', 500);
}
$tokenLocation = basename(dirname($tokenPath)) . '/' . basename($tokenPath);
if (str_contains($tokenPath, '/' . Paths::PRIVATE_FALLBACK . '/')) {
    $tokenLocation = basename($paths->root) . '/' . basename($paths->docroot) . '/' . Paths::PRIVATE_FALLBACK . '/' . basename($tokenPath);
}

$values = [];
$errors = [];
$generalError = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    foreach (['token', 'db_host', 'db_port', 'db_name', 'db_user', 'db_pass', 'tmdb_token', 'username', 'password', 'password_repeat'] as $key) {
        $values[$key] = is_string($_POST[$key] ?? null) ? $_POST[$key] : '';
    }

    if (!$installer->checkToken($values['token'])) {
        sleep(1);
        $errors['token'] = 'Der Einrichtungscode stimmt nicht.';
    } else {
        $errors = Installer::validate($values);
    }

    if ($errors === []) {
        $https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https';
        $host = preg_replace('/[^A-Za-z0-9.:\-\[\]]/', '', (string) ($_SERVER['HTTP_HOST'] ?? 'localhost'));
        $appUrl = ($https ? 'https://' : 'http://') . $host;

        try {
            $result = $installer->install($values, $appUrl);
        } catch (PDOException $e) {
            $generalError = 'Datenbankfehler: ' . $e->getMessage();
        } catch (Throwable $e) {
            $generalError = $e->getMessage();
        }

        if ($generalError === '') {
            $body = '<div class="card"><p class="ok"><strong>Flimmer ist eingerichtet.</strong></p><ul>';
            $body .= '<li>Tabellen angelegt: ' . ($result['applied'] === [] ? 'keine neuen (Schema war aktuell)' : e(implode(', ', $result['applied']))) . '</li>';
            $body .= '<li>' . ($result['user_created']
                ? 'Benutzer „' . e(trim($values['username'])) . '“ angelegt.'
                : 'Es gab schon Benutzer, deshalb wurde kein neuer angelegt.') . '</li>';
            $body .= '<li>' . ($result['user_created'] ? 'Liste „' . e(Installer::FIRST_LIST_NAME) . '“ angelegt.' : 'Keine neue Liste angelegt.') . '</li>';
            $body .= '<li>' . ($result['tmdb']
                ? 'TMDB-Token geprüft und gespeichert.'
                : 'Kein TMDB-Token: Die Suche funktioniert erst, wenn er in <code>config.php</code> steht (<code>tmdb.token</code>).') . '</li>';
            $body .= '<li>Konfiguration gespeichert. Diese Seite ist ab jetzt gesperrt.</li>';
            $body .= '</ul></div>';
            if ($result['fallback']) {
                $body .= '<div class="card"><p class="error"><strong>Hinweis:</strong> Der Ordner oberhalb des Docroots war nicht beschreibbar. '
                    . 'Die Konfiguration liegt deshalb im geschützten Ordner <code>' . e(Paths::PRIVATE_FALLBACK) . '/</code> im Docroot. '
                    . 'Besser ist der Ordner darüber: Rechte prüfen und die Einrichtung wiederholen.</p></div>';
            }
            page('Fertig', $body);
        }
    }
}

$body = '';
if ($generalError !== '') {
    $body .= '<div class="card"><p class="error" role="alert">' . e($generalError) . '</p></div>';
}
$body .= '<form method="post" class="card" novalidate>'
    . '<h2>Einrichtungscode</h2>'
    . field('token', 'Code', 'text', $values, $errors, "Steht in der Datei {$tokenLocation} auf dem Server (z. B. im Dateimanager von Plesk).")
    . '<h2>Datenbank</h2>'
    . field('db_host', 'Datenbankserver', 'text', $values, $errors, 'Wie in Plesk angezeigt, z. B. 10.35.232.140:3306')
    . field('db_port', 'Port (optional)', 'text', $values, $errors, 'Leer lassen, wenn er beim Server steht oder 3306 ist.')
    . field('db_name', 'Datenbank', 'text', $values, $errors)
    . field('db_user', 'Datenbankbenutzer', 'text', $values, $errors)
    . field('db_pass', 'Passwort der Datenbank', 'password', $values, $errors)
    . '<h2>TMDB</h2>'
    . field('tmdb_token', 'API Read Access Token (optional)', 'password', $values, $errors, 'Aus deinem TMDB-Konto unter Einstellungen → API. Ohne Token läuft alles außer der Suche.')
    . '<h2>Erster Benutzer</h2>'
    . field('username', 'Benutzername', 'text', $values, $errors, '', 'username')
    . field('password', 'Passwort', 'password', $values, $errors, 'Mindestens ' . Installer::MIN_PASSWORD_LENGTH . ' Zeichen.', 'new-password')
    . field('password_repeat', 'Passwort wiederholen', 'password', $values, $errors, '', 'new-password')
    . '<p class="hint">Dieser Benutzer wird Admin und Besitzer der ersten Liste „' . e(Installer::FIRST_LIST_NAME) . '“.</p>'
    . '<button type="submit">Einrichten</button>'
    . '</form>';

page('Flimmer einrichten', $body, $errors !== [] ? 422 : 200);

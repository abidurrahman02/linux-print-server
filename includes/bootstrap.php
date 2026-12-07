<?php
/** Loaded at the top of every page. */

declare(strict_types=1);

$config = require __DIR__ . '/../config.php';
date_default_timezone_set($config['timezone']);

require_once __DIR__ . '/cups.php';

if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_NONE) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

$backend = make_backend($config);

function h($value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8');
}

/** URL relative to the app root, so it works in any web folder. */
function url(string $path = ''): string
{
    static $base = null;
    if ($base === null) {
        $root = str_replace('\\', '/', (string) realpath(__DIR__ . '/..'));
        $file = str_replace('\\', '/', (string) realpath($_SERVER['SCRIPT_FILENAME'] ?? ''));
        $script = str_replace('\\', '/', $_SERVER['SCRIPT_NAME'] ?? '');
        $relative = ($file !== '' && str_starts_with($file, $root)) ? substr($file, strlen($root)) : '';
        $base = ($relative !== '' && str_ends_with($script, $relative))
            ? substr($script, 0, strlen($script) - strlen($relative)) : '';
    }
    return $base . '/' . ltrim($path, '/');
}

function redirect(string $path): void
{
    header('Location: ' . url($path));
    exit;
}

function flash(string $type, string $message): void
{
    $_SESSION['flash'][] = [$type, $message];
}

function take_flashes(): array
{
    $messages = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return $messages;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

function current_user(): ?string
{
    return $_SESSION['user'] ?? null;
}

function is_admin(): bool
{
    return ($_SESSION['role'] ?? '') === 'admin';
}

function require_login(): string
{
    if (!current_user()) {
        redirect('login.php');
    }
    return current_user();
}

function csrf_field(): string
{
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
    return '<input type="hidden" name="csrf" value="' . h($_SESSION['csrf']) . '">';
}

function check_csrf(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', $_POST['csrf'] ?? '')) {
        http_response_code(400);
        exit('Invalid form token. Please reload the page and try again.');
    }
}

/** Run a backend call; on failure show the error and return $default. */
function safely(callable $call, $default = null)
{
    try {
        return $call();
    } catch (PrintError $e) {
        flash('error', $e->getMessage());
        return $default;
    }
}

function kb(int $bytes): string
{
    return number_format($bytes / 1024, 1) . ' KB';
}

<?php
declare(strict_types=1);

// The URL selects a cookie name. Only the HttpOnly cookie contains the session ID.
function openSession(string $tab): void {
    session_name('Folio'.$tab);
    session_start([
        'cookie_httponly'=>true,
        'cookie_samesite'=>'Lax',
        'use_strict_mode'=>true,
        'use_only_cookies'=>true,
        'cookie_secure'=>!empty($_SERVER['HTTPS']),
    ]);
    $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}

function tabQuery(): string {
    return isset($_SESSION['tab']) ? '&tab='.$_SESSION['tab'] : '';
}

function tabInput(): void {
    if (isset($_SESSION['tab'])) {
        echo '<input type="hidden" name="tab" value="'.h($_SESSION['tab']).'">';
    }
}

function startLoginSession(): void {
    session_write_close();
    session_id('');
    $tab = bin2hex(random_bytes(12));
    openSession($tab);
    $_SESSION['tab'] = $tab;
}

function endLoginSession(): void {
    $_SESSION = [];
    $cookie = session_get_cookie_params();
    setcookie(session_name(), '', time()-3600, $cookie['path'], $cookie['domain'],
        $cookie['secure'], $cookie['httponly']);
    session_destroy();
}

$selector = $_GET['tab'] ?? '';
if (!is_string($selector) || !preg_match('/^[a-f0-9]{24}$/D',$selector)
    || !isset($_COOKIE['Folio'.$selector])) {
    $selector = '';
}
openSession($selector);
header('Referrer-Policy: same-origin');

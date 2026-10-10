<?php
// Session bootstrap and login checks shared by every admin page and action.

function start_admin_session(): void
{
    if (session_status() === PHP_SESSION_ACTIVE) {
        return;
    }

    session_set_cookie_params([
        'httponly' => true,
        'samesite' => 'Strict', // blocks cross-site requests from riding the session
        'secure'   => !empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
    ]);
    session_start();
}

function is_logged_in(): bool
{
    return isset($_SESSION['id']);
}

// For pages: send visitors who are not logged in back to the login form.
function require_login_page(): void
{
    start_admin_session();

    if (!is_logged_in()) {
        header('Location: index.php');
        exit;
    }
}

// For AJAX actions: reject the request with 401 instead of redirecting.
function require_login_action(): void
{
    start_admin_session();

    if (!is_logged_in()) {
        http_response_code(401);
        header('Content-Type: application/json');
        echo json_encode(['error' => 'Unauthorized']);
        exit;
    }
}

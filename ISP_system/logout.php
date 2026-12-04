<?php
session_start();

// 1. Determine current user role before destroying the session
$redirect_target = 'login.php'; // Default fallback (Client login)

if (isset($_SESSION['user_role']) && $_SESSION['user_role'] === 'admin') {
    $redirect_target = 'admin_login.php';
}

// 2. Unset all session variables
$_SESSION = array();

// 3. Destroy the session cookie in the browser
if (ini_get("session.use_cookies")) {
    $params = session_get_cookie_params();
    setcookie(
        session_name(), 
        '', 
        time() - 42000,
        $params["path"], 
        $params["domain"],
        $params["secure"], 
        $params["httponly"]
    );
}

// 4. Destroy session data on the server
session_destroy();

// 5. Redirect based on role
header("Location: " . $redirect_target);
exit;
?>
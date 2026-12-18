<?php
require_once __DIR__ . '/inc/session.php';

//$_SESSION["userid"] = '';
//$_SESSION["name"] = '';

//$_SESSION = [];
//session_destroy();

unset($_SESSION["admin"]);

header("Location:login.php");

setcookie(session_name(), '', time() - 3600, session_get_cookie_params()['path']);
?>
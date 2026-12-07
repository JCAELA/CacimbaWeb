<?php
	include 'init.php';
	so_post();
	$_SESSION = [];
	if (ini_get('session.use_cookies')) {
		$p = session_get_cookie_params();
		setcookie(session_name(), '', time() - 3600, $p['path'], '', $p['secure'], $p['httponly']);
	}
	session_destroy();
	json_out(['ok'=>true]);
?>

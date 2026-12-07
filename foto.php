<?php
	// Serve as fotos pelo nome (32 caracteres aleatórios). Não aceita caminhos.
	$f = $_GET['f'] ?? '';
	if (!is_string($f) || !preg_match('/^[0-9a-f]{32}\.jpg$/', $f)) { http_response_code(404); exit; }
	$dir = rtrim(getenv('UPLOAD_DIR') ?: '/var/www/uploads', '/');
	$p = $dir.'/'.$f;
	if (!is_file($p)) { http_response_code(404); exit; }
	header('Content-Type: image/jpeg');
	header('X-Content-Type-Options: nosniff');
	header('Cache-Control: public, max-age=604800, immutable');
	header('Content-Length: '.filesize($p));
	readfile($p);
?>

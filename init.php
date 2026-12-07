<?php
	ob_start();

	// Never print PHP errors as HTML (it breaks the JSON); log them instead
	ini_set('display_errors', '0');
	ini_set('log_errors', '1');
	ini_set('memory_limit', '512M');
	set_time_limit(60);
	date_default_timezone_set('Africa/Luanda');

	// If PHP dies with a fatal error, return it as plain text starting with ERROR
	register_shutdown_function(function(){
		$e = error_get_last();
		if ($e && in_array($e['type'], [E_ERROR, E_CORE_ERROR, E_COMPILE_ERROR, E_PARSE])) {
			while (ob_get_level()) { ob_end_clean(); }
			echo "ERROR fatal: ".$e['message'];
		}
	});

	header('X-Content-Type-Options: nosniff');

	// ---- Sessão: cookie só HTTP, SameSite=Lax, "secure" quando o pedido veio por HTTPS (a Railway termina o HTTPS)
	$https = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
		|| (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');
	$dur = 60 * 60 * 24 * 30;
	ini_set('session.gc_maxlifetime', (string)$dur);
	$sessdir = getenv('SESSION_DIR');
	if ($sessdir && is_dir($sessdir) && is_writable($sessdir)) { session_save_path($sessdir); }
	session_set_cookie_params(['lifetime'=>$dur, 'path'=>'/', 'secure'=>$https, 'httponly'=>true, 'samesite'=>'Lax']);
	session_start();

	// Credentials come from environment variables (set them in Railway -> Variables)
	$host = getenv('DB_HOST');
	$port = getenv('DB_PORT') ?: '5432';
	$name = getenv('DB_NAME');
	$user = getenv('DB_USER');
	$pass = getenv('DB_PASS') ?: getenv('DB_PASSWORD');
	$sslmode = getenv('DB_SSLMODE') ?: 'require';

	try{
		$dsn = "pgsql:host={$host};port={$port};dbname={$name};sslmode={$sslmode}";
		$opt = [
			PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
			PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
			PDO::ATTR_EMULATE_PREPARES   => false
		];
		$pdo = new PDO($dsn, $user, $pass, $opt);
	} catch (PDOException $e){
		error_log("DB connection failed: ".$e->getMessage());
		die("ERROR: database connection failed");
	}

	// Tables and columns the app is allowed to query
	const ALLOWED_TABLES = ['nascentes_02','waterlines','polygons'];
	const ALLOWED_FIELDS = ['nome'];

	// Onde ficam as fotos. Em produção, aponte para um volume (ex.: /data/uploads).
	define('UPLOAD_DIR', rtrim(getenv('UPLOAD_DIR') ?: '/var/www/uploads', '/'));
	const MAX_FOTO_BYTES = 8 * 1024 * 1024;

	// ------------------------------------------------------------------ respostas

	// Resposta de erro em texto simples que começa por "ERROR" (a interface já trata assim).
	function responder_erro($codigo, $msg){
		while (ob_get_level()) { ob_end_clean(); }
		http_response_code($codigo);
		header('Content-Type: text/plain; charset=utf-8');
		echo "ERROR: ".$msg;
		exit;
	}

	function json_out($dados, $codigo = 200){
		while (ob_get_level()) { ob_end_clean(); }
		http_response_code($codigo);
		header('Content-Type: application/json; charset=utf-8');
		header('Cache-Control: no-store');
		echo json_encode($dados);
		exit;
	}

	function log_erro_bd(PDOException $e){
		error_log('DB error: '.$e->getMessage());
		responder_erro(500, 'Não foi possível guardar. Tente de novo; se continuar, avise o administrador.');
	}

	// ------------------------------------------------------------------ autenticação

	function utilizador_atual(){
		if (empty($_SESSION['uid'])) { return null; }
		return ['id'=>(int)$_SESSION['uid'], 'nome'=>$_SESSION['nome'] ?? '', 'papel'=>$_SESSION['papel'] ?? ''];
	}

	function so_post(){
		if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') { responder_erro(405, 'Método não permitido.'); }
	}

	function csrf_exigir(){
		$t = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? '';
		if (empty($_SESSION['csrf']) || !is_string($t) || !hash_equals($_SESSION['csrf'], $t)) {
			responder_erro(403, 'Pedido inválido. Atualize a página e tente de novo.');
		}
	}

	// Exige sessão, um dos papéis indicados e o token anti-CSRF (para pedidos que alteram dados).
	function exigir_papel(array $papeis, $com_csrf = true){
		$u = utilizador_atual();
		if (!$u) { responder_erro(401, 'Inicie sessão para continuar.'); }
		if (!in_array($u['papel'], $papeis, true)) { responder_erro(403, 'Não tem permissão para esta ação.'); }
		if ($com_csrf) { csrf_exigir(); }
		return $u;
	}

	// ------------------------------------------------------------------ validação

	// Texto do formulário: aparado, com limite e escapado como sempre foi nesta app.
	function texto($k, $max = 200){
		$v = $_POST[$k] ?? '';
		if (!is_string($v)) { return ''; }
		$v = trim($v);
		if (mb_strlen($v) > $max) { $v = mb_substr($v, 0, $max); }
		return htmlspecialchars($v, ENT_QUOTES);
	}

	function numero_ou_null($k){
		$v = $_POST[$k] ?? '';
		if (!is_string($v)) { return null; }
		$v = str_replace(',', '.', trim($v));
		if ($v === '' || $v === 'null' || $v === 'undefined') { return null; }
		if (!is_numeric($v)) { responder_erro(400, 'Valor numérico inválido.'); }
		return $v;
	}

	// Para colunas inteiras (vazão, fluxo): aceita "120,5" e arredonda; vazio devolve null.
	function inteiro_ou_null($k){
		$v = numero_ou_null($k);
		if ($v === null) { return null; }
		if ($v < 0 || $v > 100000000) { responder_erro(400, 'Valor numérico fora do intervalo.'); }
		return (string)(int)round((float)$v);
	}

	// Data AAAA-MM-DD, sem datas muito no futuro. Vazio devolve null.
	function data_ou_null($v){
		if (!is_string($v) || trim($v) === '') { return null; }
		$d = DateTime::createFromFormat('!Y-m-d', trim($v));
		if (!$d || $d->format('Y-m-d') !== trim($v)) { responder_erro(400, 'Data inválida.'); }
		if ($d > new DateTime('tomorrow')) { responder_erro(400, 'A data da visita não pode estar no futuro.'); }
		if ($d < new DateTime('2000-01-01')) { responder_erro(400, 'Data inválida.'); }
		return $d->format('Y-m-d');
	}

	function coordenadas_validas($c, $nivel = 0, &$nos = 0){
		if ($nivel > 5 || ++$nos > 50000 || !is_array($c) || count($c) === 0) { return false; }
		if (is_numeric($c[0] ?? null)) {
			if (count($c) < 2 || count($c) > 3) { return false; }
			foreach ($c as $n) { if (!is_int($n) && !is_float($n)) { return false; } }
			return $c[0] >= -180 && $c[0] <= 180 && $c[1] >= -90 && $c[1] <= 90;
		}
		foreach ($c as $f) { if (!coordenadas_validas($f, $nivel + 1, $nos)) { return false; } }
		return true;
	}

	// Devolve o GeoJSON limpo (só type e coordinates) ou termina com erro.
	function geometria_valida($txt, array $tipos){
		$g = is_string($txt) ? json_decode($txt, true) : null;
		if (!is_array($g) || !isset($g['type'], $g['coordinates']) || !in_array($g['type'], $tipos, true)
			|| !coordenadas_validas($g['coordinates'])) {
			responder_erro(400, 'Geometria inválida.');
		}
		return json_encode(['type'=>$g['type'], 'coordinates'=>$g['coordinates']]);
	}

	function dentro_de_angola($lat, $lon){
		return $lat >= -19 && $lat <= -4 && $lon >= 11 && $lon <= 25;
	}

	// ------------------------------------------------------------------ fotos

	// Valida e guarda a foto do campo $campo. Devolve o nome do ficheiro, ou null se não veio nenhum.
	// A imagem é decodificada e gravada de novo em JPEG: isto apaga a localização escondida (EXIF)
	// e qualquer conteúdo que não seja uma imagem verdadeira.
	function guardar_foto($campo){
		if (empty($_FILES[$campo]) || ($_FILES[$campo]['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) { return null; }
		$f = $_FILES[$campo];
		if ($f['error'] !== UPLOAD_ERR_OK) { responder_erro(400, 'Não foi possível receber a foto. Tente com uma foto mais pequena.'); }
		if ($f['size'] > MAX_FOTO_BYTES || $f['size'] < 100) { responder_erro(400, 'A foto tem de ter no máximo 8 MB.'); }
		if (!is_uploaded_file($f['tmp_name'])) { responder_erro(400, 'Foto inválida.'); }

		$info = @getimagesize($f['tmp_name']);
		$tipos = [IMAGETYPE_JPEG=>'imagecreatefromjpeg', IMAGETYPE_PNG=>'imagecreatefrompng', IMAGETYPE_WEBP=>'imagecreatefromwebp'];
		if (!$info || !isset($tipos[$info[2]]) || !function_exists($tipos[$info[2]])) { responder_erro(400, 'Use fotos JPG, PNG ou WEBP.'); }
		if ($info[0] * $info[1] > 40000000) { responder_erro(400, 'A foto tem demasiados pixels.'); }

		$img = @($tipos[$info[2]])($f['tmp_name']);
		if (!$img) { responder_erro(400, 'Foto inválida.'); }
		if ($info[2] === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
			$ex = @exif_read_data($f['tmp_name']);
			$rot = [3=>180, 6=>-90, 8=>90][$ex['Orientation'] ?? 0] ?? 0;
			if ($rot) { $r = imagerotate($img, $rot, 0); if ($r) { $img = $r; } }
		}
		$w = imagesx($img); $h = imagesy($img); $max = 1600;
		if (max($w, $h) > $max) {
			$k = $max / max($w, $h);
			$novo = imagescale($img, (int)round($w * $k), (int)round($h * $k));
			if ($novo) { $img = $novo; }
		}
		if (!is_dir(UPLOAD_DIR) && !@mkdir(UPLOAD_DIR, 0755, true)) {
			error_log('UPLOAD_DIR não existe e não foi possível criá-la: '.UPLOAD_DIR);
			responder_erro(500, 'Não foi possível guardar a foto.');
		}
		$nome = bin2hex(random_bytes(16)).'.jpg';
		if (!imagejpeg($img, UPLOAD_DIR.'/'.$nome, 82)) { responder_erro(500, 'Não foi possível guardar a foto.'); }
		return $nome;
	}

	function nome_foto_valido($n){
		return is_string($n) && preg_match('/^[0-9a-f]{32}\.jpg$/', $n) === 1;
	}
?>

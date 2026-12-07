<?php
	// Recebe um registo da app de campo (nova nascente ou visita a uma existente).
	// Fica "pendente" até um responsável o aprovar; só depois entra no mapa.
	include 'init.php';
	so_post();
	$u = exigir_papel(['tecnico','editor','admin']);

	function raw($k, $max = 200){
		$v = $_POST[$k] ?? '';
		if (!is_string($v)) { return ''; }
		$v = trim($v);
		return mb_strlen($v) > $max ? mb_substr($v, 0, $max) : $v;
	}

	$cid = raw('client_id', 64);
	if (!preg_match('/^[0-9a-fA-F-]{16,64}$/', $cid)) { responder_erro(400, 'Identificador do registo inválido.'); }
	$tipo = raw('tipo', 10);
	if (!in_array($tipo, ['nova','visita'], true)) { responder_erro(400, 'Tipo de registo inválido.'); }

	try{
		// Reenvio do mesmo registo (por exemplo, a rede caiu a meio): devolve o que já existe.
		$st = $pdo->prepare("SELECT id FROM campo_submissoes WHERE client_id = :c");
		$st->execute([':c'=>$cid]);
		if ($ja = $st->fetchColumn()) { json_out(['ok'=>true, 'id'=>(int)$ja, 'duplicado'=>true]); }

		$lat = is_numeric($_POST['lat'] ?? null) ? (float)$_POST['lat'] : null;
		$lon = is_numeric($_POST['lon'] ?? null) ? (float)$_POST['lon'] : null;
		$prec = is_numeric($_POST['precisao'] ?? null) ? (float)$_POST['precisao'] : null;
		if ($prec !== null && ($prec < 0 || $prec > 100000)) { $prec = null; }
		$visita = data_ou_null($_POST['data_visita'] ?? '') ?? date('Y-m-d');

		$estado = raw('estado', 60);
		if ($estado === '') { responder_erro(400, 'Indique o estado da nascente.'); }
		$vaz = $_POST['vazao'] ?? '';
		$vaz = is_string($vaz) ? str_replace(',', '.', trim($vaz)) : '';
		if ($vaz !== '' && (!is_numeric($vaz) || $vaz < 0 || $vaz > 10000000)) { responder_erro(400, 'Vazão inválida.'); }

		$dados = ['estado'=>$estado, 'tipo_nascente'=>raw('tipo_nascente', 60), 'qual_agua'=>raw('qual_agua', 60),
			'uso'=>raw('uso', 60), 'vazao'=>$vaz === '' ? null : $vaz, 'obs'=>raw('obs', 400), 'municipio'=>raw('municipio', 100)];

		$nascente_id = null;
		if ($tipo === 'nova') {
			$nome = raw('nome', 100);
			if (mb_strlen($nome) < 2) { responder_erro(400, 'Indique o nome da nascente.'); }
			if ($lat === null || $lon === null || !dentro_de_angola($lat, $lon)) { responder_erro(400, 'Posição inválida ou fora de Angola. Capture a posição outra vez.'); }
			$e = htmlspecialchars($nome, ENT_QUOTES);
			$c = $pdo->prepare("SELECT 1 FROM nascentes_02 WHERE nome = :n UNION ALL SELECT 1 FROM campo_submissoes WHERE estado='pendente' AND tipo='nova' AND dados->>'nome' = :r");
			$c->execute([':n'=>$e, ':r'=>$nome]);
			if ($c->fetchColumn()) { responder_erro(409, 'Já existe uma nascente (ou um registo pendente) com este nome.'); }
			$dados['nome'] = $nome;
		} else {
			$id = $_POST['nascente_id'] ?? '';
			if (!is_string($id) || !preg_match('/^[0-9]{1,18}$/', $id)) { responder_erro(400, 'Escolha a nascente visitada.'); }
			$c = $pdo->prepare("SELECT 1 FROM nascentes_02 WHERE udemy_id::text = :i");
			$c->execute([':i'=>$id]);
			if (!$c->fetchColumn()) { responder_erro(404, 'Essa nascente já não existe.'); }
			$nascente_id = $id;
			if ($lat !== null && $lon !== null && !dentro_de_angola($lat, $lon)) { $lat = $lon = null; }
		}

		$foto = guardar_foto('foto');
		if (!$foto) { responder_erro(400, 'A foto do estado da nascente é obrigatória.'); }

		$ins = $pdo->prepare("INSERT INTO campo_submissoes(client_id, tipo, nascente_id, dados, foto, lat, lon, precisao, data_visita, utilizador_id)
			VALUES (:c,:t,:n,:d,:f,:la,:lo,:p,:v,:u) ON CONFLICT (client_id) DO NOTHING RETURNING id");
		$ins->execute([':c'=>$cid, ':t'=>$tipo, ':n'=>$nascente_id, ':d'=>json_encode($dados), ':f'=>$foto,
			':la'=>$lat, ':lo'=>$lon, ':p'=>$prec, ':v'=>$visita, ':u'=>$u['id']]);
		$novo = $ins->fetchColumn();
		if (!$novo) { // outro pedido igual chegou ao mesmo tempo
			$st->execute([':c'=>$cid]);
			json_out(['ok'=>true, 'id'=>(int)$st->fetchColumn(), 'duplicado'=>true]);
		}
		json_out(['ok'=>true, 'id'=>(int)$novo]);
	} catch (PDOException $e) { log_erro_bd($e); }
?>

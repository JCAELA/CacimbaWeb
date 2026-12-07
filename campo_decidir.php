<?php
	// Aprova ou rejeita um registo da app de campo. Aprovar aplica-o à tabela das nascentes.
	include 'init.php';
	so_post();
	$u = exigir_papel(['admin','editor']);

	$id = $_POST['id'] ?? '';
	$acao = $_POST['acao'] ?? '';
	if (!is_string($id) || !preg_match('/^[0-9]{1,18}$/', $id) || !in_array($acao, ['aprovar','rejeitar'], true)) {
		responder_erro(400, 'Pedido inválido.');
	}
	$motivo = is_string($_POST['motivo'] ?? null) ? mb_substr(trim($_POST['motivo']), 0, 300) : '';
	if ($acao === 'rejeitar' && $motivo === '') { responder_erro(400, 'Indique o motivo da rejeição.'); }

	$e = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES);   // a app guarda os textos já escapados

	try{
		$pdo->beginTransaction();
		$st = $pdo->prepare("SELECT * FROM campo_submissoes WHERE id = :i FOR UPDATE");
		$st->execute([':i'=>$id]);
		$s = $st->fetch();
		if (!$s || $s['estado'] !== 'pendente') { $pdo->rollBack(); responder_erro(409, 'Este registo já foi tratado.'); }
		$d = json_decode($s['dados'], true) ?: [];

		if ($acao === 'rejeitar') {
			$pdo->prepare("UPDATE campo_submissoes SET estado='rejeitado', motivo=:m, decidido_por=:u, decidido_em=now() WHERE id=:i")
				->execute([':m'=>$motivo, ':u'=>$u['id'], ':i'=>$id]);
		} else {
			if ($s['tipo'] === 'nova') {
				$c = $pdo->prepare("SELECT 1 FROM nascentes_02 WHERE nome = :n");
				$c->execute([':n'=>$e($d['nome'] ?? '')]);
				if ($c->fetchColumn()) { $pdo->rollBack(); responder_erro(409, 'Já existe uma nascente com este nome. Rejeite o registo e peça ao técnico para o corrigir.'); }
				$pdo->prepare("INSERT INTO nascentes_02(nome, municipio, tipo, est_conserv, qual_agua, uso, vaz_med, data_ultima_visita, foto_estado, geom)
					VALUES (:nome,:mun,:tipo,:estado,:qual,:uso,:vaz,:visita,:foto,ST_SetSRID(ST_MakePoint(:lon,:lat),4326))")
					->execute([':nome'=>$e($d['nome']), ':mun'=>$e($d['municipio'] ?? ''), ':tipo'=>$e($d['tipo_nascente'] ?? ''),
						':estado'=>$e($d['estado'] ?? ''), ':qual'=>$e($d['qual_agua'] ?? ''), ':uso'=>$e($d['uso'] ?? ''),
						':vaz'=>(isset($d['vazao']) && $d['vazao'] !== '') ? (int)round((float)$d['vazao']) : null, ':visita'=>$s['data_visita'], ':foto'=>$s['foto'], ':lon'=>$s['lon'], ':lat'=>$s['lat']]);
			} else {
				$r = $pdo->prepare("UPDATE nascentes_02 SET est_conserv = :estado,
						qual_agua = COALESCE(NULLIF(:qual,''), qual_agua), uso = COALESCE(NULLIF(:uso,''), uso),
						vaz_med = COALESCE(:vaz, vaz_med), data_ultima_visita = :visita, foto_estado = :foto
					WHERE udemy_id::text = :id");
				$r->execute([':estado'=>$e($d['estado'] ?? ''), ':qual'=>$e($d['qual_agua'] ?? ''), ':uso'=>$e($d['uso'] ?? ''),
					':vaz'=>(isset($d['vazao']) && $d['vazao'] !== '') ? (int)round((float)$d['vazao']) : null, ':visita'=>$s['data_visita'], ':foto'=>$s['foto'], ':id'=>$s['nascente_id']]);
				if ($r->rowCount() === 0) { $pdo->rollBack(); responder_erro(404, 'A nascente já não existe.'); }
			}
			$pdo->prepare("UPDATE campo_submissoes SET estado='aprovado', decidido_por=:u, decidido_em=now() WHERE id=:i")
				->execute([':u'=>$u['id'], ':i'=>$id]);
		}
		$pdo->commit();
		json_out(['ok'=>true]);
	} catch (PDOException $ex) { if ($pdo->inTransaction()) { $pdo->rollBack(); } log_erro_bd($ex); }
?>

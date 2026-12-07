<?php
	// Últimos registos enviados pelo próprio utilizador e o que aconteceu a cada um.
	include 'init.php';
	$u = exigir_papel(['tecnico','editor','admin'], false);
	try{
		$st = $pdo->prepare("SELECT id, tipo, dados->>'nome' AS nome, nascente_id, estado, motivo, data_visita, criado_em
			FROM campo_submissoes WHERE utilizador_id = :u ORDER BY id DESC LIMIT 30");
		$st->execute([':u'=>$u['id']]);
		json_out(['ok'=>true, 'registos'=>$st->fetchAll()]);
	} catch (PDOException $e) { log_erro_bd($e); }
?>

<?php
	include 'init.php';
	so_post();
	exigir_papel(['admin']);

	$map = ['lagos'=>['polygons','lago_database_id'], 'rios'=>['waterlines','rio_database_id'], 'nascentes'=>['nascentes_02','nascente_database_id']];
	$request = $_POST['request'] ?? '';
	if (!is_string($request) || !isset($map[$request])) { responder_erro(400, 'Pedido inválido.'); }
	[$tabela, $campo] = $map[$request];
	$id = $_POST[$campo] ?? '';
	if (!is_string($id) || !preg_match('/^[0-9]{1,18}$/', $id)) { responder_erro(400, 'Registo inválido.'); }

	try{
		// $tabela vem do mapa acima, nunca do utilizador
		$st = $pdo->prepare("DELETE FROM {$tabela} WHERE udemy_id::text = :id");
		$st->execute([':id'=>$id]);
		if ($st->rowCount() === 0) { echo "ERROR: Registo não encontrado."; }
	} catch (PDOException $e) { log_erro_bd($e); }
?>

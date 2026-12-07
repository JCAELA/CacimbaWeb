<?php
	include 'init.php';
	so_post();
	exigir_papel(['admin','editor']);

	$request = $_POST['request'] ?? '';

	function id_valido($k){
		$v = $_POST[$k] ?? '';
		if (!is_string($v) || !preg_match('/^[0-9]{1,18}$/', $v)) { responder_erro(400, 'Registo inválido.'); }
		return $v;
	}

	// Se o nome mudou, não pode coincidir com o de outro registo.
	function nome_de_outro($pdo, $tabela, $nome, $id){
		$st = $pdo->prepare("SELECT 1 FROM {$tabela} WHERE nome = :n AND udemy_id::text <> :i");
		$st->execute([':n'=>$nome, ':i'=>$id]);
		return (bool)$st->fetchColumn();
	}

	function fim($st, $q){
		if ($st->rowCount() === 0) { echo "ERROR: Registo não encontrado."; }
	}

	try{
		if ($request === 'lagos'){
			$id = id_valido('lago_database_id');
			$nome = texto('nome_lago', 100);
			if (mb_strlen($nome) < 2) { responder_erro(400, 'Indique o nome do lago.'); }
			if (nome_de_outro($pdo, 'polygons', $nome, $id)) {
				echo "ERROR: O nome já existe para outro lago. Por favor escolha um nome novo!";
			} else {
				$st = $pdo->prepare("UPDATE polygons SET nome=:nome, origem=:origem, tipo=:tipo, est_conserv=:estado, qual_agua=:qual, uso=:uso WHERE udemy_id::text = :id");
				$st->execute([':nome'=>$nome, ':origem'=>texto('origem_lago',60), ':tipo'=>texto('tipo_lago',60),
					':estado'=>texto('estado_lago',60), ':qual'=>texto('qual_agua_lago',60), ':uso'=>texto('uso_lago',60), ':id'=>$id]);
				fim($st, $request);
			}
		}

		elseif ($request === 'rios'){
			$id = id_valido('rio_database_id');
			$nome = texto('nome_rio', 100);
			if (mb_strlen($nome) < 2) { responder_erro(400, 'Indique o nome do rio.'); }
			if (nome_de_outro($pdo, 'waterlines', $nome, $id)) {
				echo "ERROR: O nome já existe para outro rio. Por favor escolha um nome novo!";
			} else {
				$st = $pdo->prepare("UPDATE waterlines SET nome=:nome, fluxo_med=:fluxo, tipo=:tipo, est_conserv=:estado, qual_agua=:qual, uso=:uso WHERE udemy_id::text = :id");
				$st->execute([':nome'=>$nome, ':fluxo'=>inteiro_ou_null('fluxo_rio'), ':tipo'=>texto('tipo_rio',60),
					':estado'=>texto('estado_rio',60), ':qual'=>texto('qual_agua_rio',60), ':uso'=>texto('uso_rio',60), ':id'=>$id]);
				fim($st, $request);
			}
		}

		elseif ($request === 'nascentes'){
			$id = id_valido('nascente_database_id');
			$nome = texto('nome_nascente', 100);
			if (mb_strlen($nome) < 2) { responder_erro(400, 'Indique o nome da nascente.'); }
			$visita = data_ou_null($_POST['data_ultima_visita'] ?? '');
			$foto = guardar_foto('foto_estado');
			if (nome_de_outro($pdo, 'nascentes_02', $nome, $id)) {
				echo "ERROR: O nome já existe para outra nascente. Por favor escolha um nome novo!";
			} else {
				// Sem data ou foto nova no pedido, ficam as que já existiam (COALESCE)
				$st = $pdo->prepare("UPDATE nascentes_02 SET nome=:nome, municipio=:mun, vaz_med=:vaz, tipo=:tipo, est_conserv=:estado, qual_agua=:qual, uso=:uso,
					data_ultima_visita = COALESCE(:visita::date, data_ultima_visita), foto_estado = COALESCE(:foto, foto_estado) WHERE udemy_id::text = :id");
				$st->execute([':nome'=>$nome, ':mun'=>texto('municipio_nascente',100), ':vaz'=>inteiro_ou_null('vazao_nascente'),
					':tipo'=>texto('tipo_nascente',60), ':estado'=>texto('estado_nascente',60), ':qual'=>texto('qual_agua_nascente',60),
					':uso'=>texto('uso_nascente',60), ':visita'=>$visita, ':foto'=>$foto, ':id'=>$id]);
				fim($st, $request);
			}
		}
		else { responder_erro(400, 'Pedido inválido.'); }
	} catch (PDOException $e) { log_erro_bd($e); }
?>

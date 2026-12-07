<?php
	include 'init.php';
	so_post();
	exigir_papel(['admin','editor']);

	$request = $_POST['request'] ?? '';

	function nome_existe($pdo, $tabela, $nome, $excluir_id = null){
		// $tabela vem sempre de um valor fixo deste ficheiro
		$sql = "SELECT 1 FROM {$tabela} WHERE nome = :n";
		$p = [':n'=>$nome];
		if ($excluir_id !== null) { $sql .= " AND udemy_id::text <> :i"; $p[':i'] = (string)$excluir_id; }
		$st = $pdo->prepare($sql);
		$st->execute($p);
		return (bool)$st->fetchColumn();
	}

	try{
		if ($request === 'nascentes'){
			$nome = texto('nome_nova_nascente', 100);
			if (mb_strlen($nome) < 2) { responder_erro(400, 'Indique o nome da nascente.'); }
			$geom = geometria_valida($_POST['nascente_geometry'] ?? '', ['Point']);
			$visita = data_ou_null($_POST['data_ultima_visita'] ?? '');
			$foto = guardar_foto('foto_estado');

			if (nome_existe($pdo, 'nascentes_02', $nome)){
				echo "ERROR: O nome já existe.<br> Por favor escolha um novo nome";
			} else{
				$st = $pdo->prepare("INSERT INTO nascentes_02(nome,tipo,est_conserv,qual_agua,uso,data_ultima_visita,foto_estado,geom)
					VALUES (:nome,:tipo,:estado,:qual,:uso,:visita,:foto,ST_SetSRID(ST_GeomFromGeoJSON(:g),4326))");
				$st->execute([':nome'=>$nome, ':tipo'=>texto('tipo_nascente',60), ':estado'=>texto('estado_nascente',60),
					':qual'=>texto('qual_agua',60), ':uso'=>texto('uso',60), ':visita'=>$visita, ':foto'=>$foto, ':g'=>$geom]);
			}
		}

		elseif ($request === 'rios'){
			$nome = texto('nome_novo_rio', 100);
			if (mb_strlen($nome) < 2) { responder_erro(400, 'Indique o nome do rio.'); }
			$geom = geometria_valida($_POST['rio_geometry'] ?? '', ['LineString','MultiLineString']);
			if (nome_existe($pdo, 'waterlines', $nome)){
				echo "ERROR: O nome já existe.<br> Por favor escolha um novo nome";
			} else{
				$st = $pdo->prepare("INSERT INTO waterlines(nome,tipo,est_conserv,qual_agua,uso,geom)
					VALUES (:nome,:tipo,:estado,:qual,:uso,ST_Multi(ST_SetSRID(ST_GeomFromGeoJSON(:g),4326)))");
				$st->execute([':nome'=>$nome, ':tipo'=>texto('tipo_rio',60), ':estado'=>texto('estado_rio',60),
					':qual'=>texto('qual_agua_rio',60), ':uso'=>texto('uso_rio',60), ':g'=>$geom]);
			}
		}

		elseif ($request === 'lagos'){
			$nome = texto('nome_novo_lago', 100);
			if (mb_strlen($nome) < 2) { responder_erro(400, 'Indique o nome do lago.'); }
			$geom = geometria_valida($_POST['lago_geometry'] ?? '', ['Polygon','MultiPolygon']);
			if (nome_existe($pdo, 'polygons', $nome)){
				echo "ERROR: O nome já existe.<br> Por favor escolha um novo nome";
			} else{
				$st = $pdo->prepare("INSERT INTO polygons(nome,origem,tipo,est_conserv,qual_agua,uso,geom)
					VALUES (:nome,:origem,:tipo,:estado,:qual,:uso,ST_Multi(ST_SetSRID(ST_GeomFromGeoJSON(:g),4326)))");
				$st->execute([':nome'=>$nome, ':origem'=>texto('origem_novo_lago',60), ':tipo'=>texto('tipo_lago',60),
					':estado'=>texto('estado_lago',60), ':qual'=>texto('qual_agua_lago',60), ':uso'=>texto('uso_lago',60), ':g'=>$geom]);
			}
		}
		else { responder_erro(400, 'Pedido inválido.'); }
	} catch (PDOException $e) { log_erro_bd($e); }
?>

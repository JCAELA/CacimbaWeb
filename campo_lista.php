<?php
	// Lista de nascentes para a app de campo escolher a que visitou (e funcionar sem rede).
	include 'init.php';
	exigir_papel(['tecnico','editor','admin'], false);
	try{
		$linhas = $pdo->query("SELECT udemy_id AS id, nome, ST_Y(geom) AS lat, ST_X(geom) AS lon, est_conserv, data_ultima_visita
			FROM nascentes_02 WHERE geom IS NOT NULL ORDER BY nome LIMIT 5000")->fetchAll();
		foreach ($linhas as &$l) { $l['id'] = (int)$l['id']; $l['lat'] = (float)$l['lat']; $l['lon'] = (float)$l['lon']; }
		json_out(['ok'=>true, 'nascentes'=>$linhas]);
	} catch (PDOException $e) { log_erro_bd($e); }
?>

<?php
	include 'init.php';

	$table = $_POST['table'] ?? '';
	if (!is_string($table) || !in_array($table, ALLOWED_TABLES, true)) {
		responder_erro(400, 'Tabela não permitida.');
	}

	try{
		// $table vem da lista ALLOWED_TABLES, por isso é seguro usá-la como nome de tabela
		$result = $pdo -> query("SELECT *, ST_AsGeoJSON(geom) as geojson from {$table}");
		$features = [];
		foreach($result as $row) {
			unset($row['geom']);
			$geometry = json_decode($row ['geojson']);
			unset($row['geojson']);
			$features[] = ["type" => "Feature", "geometry"=>$geometry, "properties"=>$row];
		}
		echo json_encode(["type" => "FeatureCollection", "features"=>$features]);
	} catch(PDOException $e) {
		log_erro_bd($e);
	}
?>

<?php
	include 'init.php';

	$table = $_POST['table'] ?? '';
	$field = $_POST['field'] ?? '';
	$value = $_POST['value'] ?? '';
	if (!is_string($table) || !in_array($table, ALLOWED_TABLES, true)
		|| !is_string($field) || !in_array($field, ALLOWED_FIELDS, true) || !is_string($value)) {
		responder_erro(400, 'Pesquisa não permitida.');
	}
	$value = htmlspecialchars(mb_substr(trim($value), 0, 200), ENT_QUOTES);

	try{
		// $table e $field vêm das listas ALLOWED_*; o valor segue como parâmetro
		$st = $pdo -> prepare("SELECT *, ST_AsGeoJSON(geom) as geojson from {$table} where {$field} = :v");
		$st -> execute([':v'=>$value]);
		$features = [];
		foreach($st as $row) {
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

<?php
	include 'init.php';

	$request = htmlspecialchars($_POST['request'],ENT_QUOTES);

	if ($request =='nascentes'){
		$nome_nova_nascente=htmlspecialchars($_POST['nome_nova_nascente'],ENT_QUOTES);
		$tipo_nascente=htmlspecialchars($_POST['tipo_nascente'],ENT_QUOTES);
		$estado_nascente=htmlspecialchars($_POST['estado_nascente'],ENT_QUOTES);
		$qual_agua=htmlspecialchars($_POST['qual_agua'],ENT_QUOTES);
		$uso=htmlspecialchars($_POST['uso'],ENT_QUOTES);
		$nascente_geometry= $_POST['nascente_geometry'];

		$result = $pdo -> query("SELECT *from nascentes_02 where nome ='$nome_nova_nascente'");

		if ($result -> rowCount()>0){
			echo "ERROR: O nome já existe.<br> Por favor escolha um novo nome";
		} else{
			$pdo -> query("INSERT INTO nascentes_02(nome,tipo,est_conserv,qual_agua,uso,geom) values ('$nome_nova_nascente','$tipo_nascente','$estado_nascente','$qual_agua','$uso',ST_SetSRID(ST_GeomFromGeoJSON('$nascente_geometry'),4326))");
		}

	}


	if ($request == 'rios'){
		$nome_novo_rio=htmlspecialchars($_POST['nome_novo_rio'],ENT_QUOTES);
		$tipo_rio=htmlspecialchars($_POST['tipo_rio'],ENT_QUOTES);
		$estado_rio=htmlspecialchars($_POST['estado_rio'],ENT_QUOTES);
		$qual_agua_rio=htmlspecialchars($_POST['qual_agua_rio'],ENT_QUOTES);
		$uso_rio=htmlspecialchars($_POST['uso_rio'],ENT_QUOTES);
		$rio_geometry=$_POST['rio_geometry'];
		$result = $pdo -> query("SELECT *from waterlines where nome ='$nome_novo_rio'");

		if ($result -> rowCount()>0){
			echo "ERROR: O nome já existe.<br> Por favor escolha um novo nome";
		} else{
			$pdo -> query("INSERT INTO waterlines(nome,tipo,est_conserv,qual_agua,uso,geom) values ('$nome_novo_rio','$tipo_rio','$estado_rio','$qual_agua_rio','$uso_rio',ST_SetSRID(ST_GeomFromGeoJSON('$rio_geometry'),4326))");
			

		}

	}


	if ($request == 'lagos'){
		$nome_novo_lago=htmlspecialchars($_POST['nome_novo_lago'],ENT_QUOTES);
		$origem_novo_lago=htmlspecialchars($_POST['origem_novo_lago'],ENT_QUOTES);
		$tipo_lago=htmlspecialchars($_POST['tipo_lago'],ENT_QUOTES);
		$estado_lago=htmlspecialchars($_POST['estado_lago'],ENT_QUOTES);
		$qual_agua_lago=htmlspecialchars($_POST['qual_agua_lago'],ENT_QUOTES);
		$uso_lago=htmlspecialchars($_POST['uso_lago'],ENT_QUOTES);
		$lago_geometry=$_POST['lago_geometry'];

		$result = $pdo -> query("SELECT *from polygons where nome ='$nome_novo_lago'");

		if ($result -> rowCount()>0){
			echo "ERROR: O nome já existe.<br> Por favor escolha um novo nome";
		} else{
			$pdo -> query("INSERT INTO polygons(nome,origem,tipo,est_conserv,qual_agua,uso,geom) values ('$nome_novo_lago','$origem_novo_lago','$tipo_lago','$estado_lago','$qual_agua_lago','$uso_lago',ST_SetSRID(ST_GeomFromGeoJSON('$lago_geometry'),4326))");
			

		}

	}





?>	
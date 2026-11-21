<?php
	include 'init.php';

	$request = htmlspecialchars($_POST['request'],ENT_QUOTES);

	
	if ($request == 'lagos'){
		
		$lago_database_id=htmlspecialchars($_POST['lago_database_id'],ENT_QUOTES);
		$nome_lago_old=htmlspecialchars($_POST['nome_lago_old'],ENT_QUOTES);
		$nome_lago=htmlspecialchars($_POST['nome_lago'],ENT_QUOTES);
		$nome_lago_old=htmlspecialchars($_POST['nome_lago_old'],ENT_QUOTES);
		$origem_lago=htmlspecialchars($_POST['origem_lago'],ENT_QUOTES);
		$tipo_lago=htmlspecialchars($_POST['tipo_lago'],ENT_QUOTES);
		$estado_lago=htmlspecialchars($_POST['estado_lago'],ENT_QUOTES);
		$qual_agua_lago=htmlspecialchars($_POST['qual_agua_lago'],ENT_QUOTES);
		$uso_lago=htmlspecialchars($_POST['uso_lago'],ENT_QUOTES);

		try{

			if ($nome_lago_old != $nome_lago){
				$result = $pdo -> query("SELECT *from polygons where nome='$nome_lago' ");
			
				if ($result -> rowCount()>0){
					echo "ERROR: O nome já existe para outro lago. Por favor escolha um nome novo!";
				} else{
					$pdo -> query("UPDATE polygons set nome ='$nome_lago', origem ='$origem_lago', tipo ='$tipo_lago', est_conserv ='$estado_lago', qual_agua ='$qual_agua_lago', uso ='$uso_lago' where udemy_id= '$lago_database_id'");

				}

			} else {
				$pdo -> query("UPDATE polygons set nome ='$nome_lago', origem ='$origem_lago', tipo ='$tipo_lago', est_conserv ='$estado_lago', qual_agua ='$qual_agua_lago', uso ='$uso_lago' where udemy_id= '$lago_database_id'");
			}
			
		} catch(PDOException $e) {
			echo "ERROR ".$e -> getMessage();
		}
		
	}

	if ($request == 'rios'){
		
		$rio_database_id=htmlspecialchars($_POST['rio_database_id'],ENT_QUOTES);
		$nome_rio_old=htmlspecialchars($_POST['nome_rio_old'],ENT_QUOTES);
		$nome_rio=htmlspecialchars($_POST['nome_rio'],ENT_QUOTES);
		$nome_rio_old=htmlspecialchars($_POST['nome_rio_old'],ENT_QUOTES);
		$fluxo_rio=htmlspecialchars($_POST['fluxo_rio'],ENT_QUOTES);
		$tipo_rio=htmlspecialchars($_POST['tipo_rio'],ENT_QUOTES);
		$estado_rio=htmlspecialchars($_POST['estado_rio'],ENT_QUOTES);
		$qual_agua_rio=htmlspecialchars($_POST['qual_agua_rio'],ENT_QUOTES);
		$uso_rio=htmlspecialchars($_POST['uso_rio'],ENT_QUOTES);

		try{

			if ($nome_rio_old != $nome_rio){
				$result = $pdo -> query("SELECT *from waterlines where nome='$nome_rio' ");
			
				if ($result -> rowCount()>0){
					echo "ERROR: O nome já existe para outro rio. Por favor escolha um nome novo!";
				} else{
					$pdo -> query("UPDATE waterlines set nome ='$nome_rio', fluxo_med ='$fluxo_rio', tipo ='$tipo_rio', est_conserv ='$estado_rio', qual_agua ='$qual_agua_rio', uso ='$uso_rio' where udemy_id= '$rio_database_id'");

				}

			} else {
				$pdo -> query("UPDATE waterlines set nome ='$nome_rio', fluxo_med ='$fluxo_rio', tipo ='$tipo_rio', est_conserv ='$estado_rio', qual_agua ='$qual_agua_rio', uso ='$uso_rio' where udemy_id= '$rio_database_id'");
			}
			
		} catch(PDOException $e) {
			echo "ERROR ".$e -> getMessage();
		}
		
	}

	if ($request == 'nascentes'){
		
		$nascente_database_id=htmlspecialchars($_POST['nascente_database_id'],ENT_QUOTES);
		$nome_nascente_old=htmlspecialchars($_POST['nome_nascente_old'],ENT_QUOTES);
		$nome_nascente=htmlspecialchars($_POST['nome_nascente'],ENT_QUOTES);
		$nome_nascente_old=htmlspecialchars($_POST['nome_nascente_old'],ENT_QUOTES);
		$vazao_nascente=htmlspecialchars($_POST['vazao_nascente'],ENT_QUOTES);
		$municipio_nascente=htmlspecialchars($_POST['municipio_nascente'],ENT_QUOTES);
		$tipo_nascente=htmlspecialchars($_POST['tipo_nascente'],ENT_QUOTES);
		$estado_nascente=htmlspecialchars($_POST['estado_nascente'],ENT_QUOTES);
		$qual_agua_nascente=htmlspecialchars($_POST['qual_agua_nascente'],ENT_QUOTES);
		$uso_nascente=htmlspecialchars($_POST['uso_nascente'],ENT_QUOTES);

		try{

			if ($nome_nascente_old != $nome_nascente){
				$result = $pdo -> query("SELECT *from nascentes_02 where nome='$nome_nascente' ");
			
				if ($result -> rowCount()>0){
					echo "ERROR: O nome já existe para outra nascente. Por favor escolha um nome novo!";
				} else{
					$pdo -> query("UPDATE nascentes_02 set nome ='$nome_nascente', vaz_med ='$vazao_nascente', tipo ='$tipo_nascente', est_conserv ='$estado_nascente', qual_agua ='$qual_agua_nascente', uso ='$uso_nascente' where udemy_id= '$nascente_database_id'");

				}

			} else {
				$pdo -> query("UPDATE nascentes_02 set nome ='$nome_nascente', vaz_med ='$vazao_nascente', tipo ='$tipo_nascente', est_conserv ='$estado_nascente', qual_agua ='$qual_agua_nascente', uso ='$uso_nascente' where udemy_id= '$nascente_database_id'");
			}
			
		} catch(PDOException $e) {
			echo "ERROR ".$e -> getMessage();
		}
		
	}







?>	
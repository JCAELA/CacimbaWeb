<?php
	include 'init.php';

	$request = htmlspecialchars($_POST['request'],ENT_QUOTES);

	
	if ($request == 'lagos'){
		
		$lago_database_id=htmlspecialchars($_POST['lago_database_id'],ENT_QUOTES);

		try{

			$pdo -> query("DELETE from polygons where udemy_id = '$lago_database_id' ");

			
		} catch(PDOException $e) {
			echo "ERROR ".$e -> getMessage();
		}
		
	}

	if ($request == 'rios'){
		
		$rio_database_id=htmlspecialchars($_POST['rio_database_id'],ENT_QUOTES);

		try{

			$pdo -> query("DELETE from waterlines where udemy_id = '$rio_database_id' ");

			
		} catch(PDOException $e) {
			echo "ERROR ".$e -> getMessage();
		}
		
	}

	if ($request == 'nascentes'){
		
		$nascente_database_id=htmlspecialchars($_POST['nascente_database_id'],ENT_QUOTES);

		try{

			$pdo -> query("DELETE from nascentes_02 where udemy_id = '$nascente_database_id' ");

			
		} catch(PDOException $e) {
			echo "ERROR ".$e -> getMessage();
		}
		
	}






?>	
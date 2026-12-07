<?php
	include 'init.php';
	$u = utilizador_atual();
	if (!$u) { json_out(['logado'=>false]); }
	$pend = null;
	if (in_array($u['papel'], ['admin','editor'], true)) {
		try { $pend = (int)$pdo->query("SELECT COUNT(*) FROM campo_submissoes WHERE estado='pendente'")->fetchColumn(); }
		catch (PDOException $e) { $pend = null; }
	}
	json_out(['logado'=>true, 'nome'=>$u['nome'], 'papel'=>$u['papel'], 'csrf'=>$_SESSION['csrf'] ?? '', 'pendentes'=>$pend]);
?>

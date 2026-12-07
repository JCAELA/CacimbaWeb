<?php
	// Uso (no terminal do servidor):  php criar_utilizador.php "Nome" login senha papel
	// papel: admin | editor | tecnico
	if (php_sapi_name() !== 'cli') { http_response_code(403); exit; }
	if ($argc !== 5) { fwrite(STDERR, "Uso: php criar_utilizador.php \"Nome\" login senha papel\n"); exit(1); }
	include 'init.php';
	[, $nome, $login, $senha, $papel] = $argv;
	if (!in_array($papel, ['admin','editor','tecnico'], true)) { fwrite(STDERR, "Papel inválido.\n"); exit(1); }
	if (strlen($senha) < 8) { fwrite(STDERR, "A palavra-passe precisa de pelo menos 8 caracteres.\n"); exit(1); }
	try {
		$pdo->prepare("INSERT INTO cacimba_utilizadores(nome, login, senha_hash, papel) VALUES (:n, :l, :h, :p)")
			->execute([':n'=>$nome, ':l'=>strtolower($login), ':h'=>password_hash($senha, PASSWORD_DEFAULT), ':p'=>$papel]);
		echo "Utilizador criado.\n";
	} catch (PDOException $e) { fwrite(STDERR, "Erro: ".$e->getMessage()."\n"); exit(1); }
?>

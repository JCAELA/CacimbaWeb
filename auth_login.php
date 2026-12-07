<?php
	include 'init.php';
	so_post();

	$login = strtolower(trim((string)($_POST['login'] ?? '')));
	$senha = (string)($_POST['senha'] ?? '');

	try {
		// Primeiro arranque: cria o administrador a partir das variáveis ADMIN_USER e ADMIN_PASSWORD.
		$n = (int)$pdo->query("SELECT COUNT(*) FROM cacimba_utilizadores")->fetchColumn();
		if ($n === 0 && getenv('ADMIN_USER') && getenv('ADMIN_PASSWORD')) {
			$pdo->prepare("INSERT INTO cacimba_utilizadores(nome, login, senha_hash, papel) VALUES ('Administrador', :l, :h, 'admin')")
				->execute([':l'=>strtolower(getenv('ADMIN_USER')), ':h'=>password_hash(getenv('ADMIN_PASSWORD'), PASSWORD_DEFAULT)]);
		}

		$st = $pdo->prepare("SELECT * FROM cacimba_utilizadores WHERE lower(login) = :l AND activo");
		$st->execute([':l'=>$login]);
		$u = $st->fetch();

		if ($u && $u['bloqueado_ate'] && strtotime($u['bloqueado_ate']) > time()) {
			responder_erro(429, 'Demasiadas tentativas. Tente daqui a 10 minutos.');
		}
		// Sem utilizador, gasta-se o mesmo tempo a calcular um hash, para não revelar se o login existe.
		$ok = $u ? password_verify($senha, $u['senha_hash']) : (password_hash($senha, PASSWORD_DEFAULT) === 'nunca');
		if (!$u || !$ok) {
			if ($u) {
				$t = (int)$u['tentativas'] + 1;
				if ($t >= 5) {
					$pdo->prepare("UPDATE cacimba_utilizadores SET tentativas = 0, bloqueado_ate = now() + interval '10 minutes' WHERE id = :i")->execute([':i'=>$u['id']]);
				} else {
					$pdo->prepare("UPDATE cacimba_utilizadores SET tentativas = :t WHERE id = :i")->execute([':t'=>$t, ':i'=>$u['id']]);
				}
			}
			usleep(400000);
			responder_erro(401, 'Utilizador ou palavra-passe incorretos.');
		}
		$pdo->prepare("UPDATE cacimba_utilizadores SET tentativas = 0, bloqueado_ate = NULL WHERE id = :i")->execute([':i'=>$u['id']]);
	} catch (PDOException $e) { log_erro_bd($e); }

	session_regenerate_id(true);
	$_SESSION['uid'] = (int)$u['id'];
	$_SESSION['nome'] = $u['nome'];
	$_SESSION['papel'] = $u['papel'];
	$_SESSION['csrf'] = bin2hex(random_bytes(32));
	json_out(['ok'=>true, 'nome'=>$u['nome'], 'papel'=>$u['papel'], 'csrf'=>$_SESSION['csrf']]);
?>

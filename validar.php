<?php
	// Página para aprovar ou rejeitar os registos enviados pela app de campo.
	include 'init.php';
	$u = utilizador_atual();
	$pode = $u && in_array($u['papel'], ['admin','editor'], true);
	$h = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');
	$linhas = [];
	if ($pode) {
		try {
			$linhas = $pdo->query("SELECT s.*, u.nome AS tecnico, n.nome AS nascente_nome
				FROM campo_submissoes s JOIN cacimba_utilizadores u ON u.id = s.utilizador_id
				LEFT JOIN nascentes_02 n ON n.udemy_id::text = s.nascente_id
				WHERE s.estado = 'pendente' ORDER BY s.id")->fetchAll();
		} catch (PDOException $e) { log_erro_bd($e); }
	}
?><!DOCTYPE html>
<html lang="pt">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<?php if ($pode) { ?><meta name="csrf" content="<?= $h($_SESSION['csrf'] ?? '') ?>"><?php } ?>
<title>Validar registos de campo - Cacimba</title>
<style>
	body{font-family:system-ui,Segoe UI,Roboto,sans-serif;margin:0;background:#f3f6f8;color:#16202a}
	main{max-width:720px;margin:0 auto;padding:16px}
	h1{font-size:20px;margin:0 0 4px}
	.muted{color:#5b6b79;font-size:13px}
	.card{background:#fff;border:1px solid #dbe3e9;border-radius:12px;padding:14px;margin:12px 0}
	.card img{width:100%;max-height:320px;object-fit:cover;border-radius:8px;margin:8px 0}
	dl{display:grid;grid-template-columns:150px 1fr;gap:4px 10px;margin:8px 0;font-size:14px}
	dt{color:#5b6b79} dd{margin:0}
	button{font:inherit;min-height:44px;padding:0 16px;border-radius:10px;border:0;cursor:pointer}
	.ok{background:#1b7f4b;color:#fff} .no{background:#fff;color:#a12a2a;border:1px solid #a12a2a}
	input{font:inherit;min-height:44px;padding:0 10px;border:1px solid #c5d0d8;border-radius:10px;width:100%;box-sizing:border-box;margin:6px 0}
	.acoes{display:flex;gap:8px;margin-top:8px} .acoes button{flex:1}
	.msg{color:#a12a2a;font-size:14px;min-height:20px}
	.tag{display:inline-block;background:#e1f0e9;color:#1b6b43;border-radius:8px;padding:2px 8px;font-size:12px;font-weight:600}
</style>
</head>
<body><main>
<h1>Registos de campo por validar</h1>
<p class="muted"><a href="index.php">Voltar ao mapa</a></p>

<?php if (!$u) { ?>
	<div class="card">
		<p>Entre com a sua conta de responsável.</p>
		<form id="entrar">
			<input name="login" placeholder="Utilizador" autocomplete="username" required>
			<input name="senha" type="password" placeholder="Palavra-passe" autocomplete="current-password" required>
			<button class="ok" type="submit" style="width:100%">Entrar</button>
			<p class="msg" id="erro"></p>
		</form>
	</div>
	<script>
	document.getElementById('entrar').addEventListener('submit', function(e){
		e.preventDefault();
		fetch('auth_login.php', {method:'POST', body:new FormData(e.target), credentials:'same-origin'})
			.then(function(r){ return r.ok ? location.reload() : r.text().then(function(t){ document.getElementById('erro').textContent = t.replace(/^ERROR:\s*/,''); }); });
	});
	</script>
<?php } elseif (!$pode) { ?>
	<div class="card">Esta página é só para responsáveis (administrador ou editor).</div>
<?php } elseif (!$linhas) { ?>
	<div class="card">Não há registos por validar.</div>
<?php } else { foreach ($linhas as $s) {
	$d = json_decode($s['dados'], true) ?: [];
	$nome = $s['tipo'] === 'nova' ? ($d['nome'] ?? '') : html_entity_decode((string)$s['nascente_nome'], ENT_QUOTES);
?>
	<div class="card" id="r<?= (int)$s['id'] ?>">
		<div><span class="tag"><?= $s['tipo'] === 'nova' ? 'Nova nascente' : 'Visita' ?></span> <strong><?= $h($nome) ?></strong></div>
		<div class="muted">Enviado por <?= $h($s['tecnico']) ?> em <?= $h(substr($s['criado_em'], 0, 16)) ?></div>
		<img src="foto.php?f=<?= $h($s['foto']) ?>" alt="Foto do estado da nascente" loading="lazy">
		<dl>
			<dt>Data da visita</dt><dd><?= $h($s['data_visita']) ?></dd>
			<dt>Estado</dt><dd><?= $h($d['estado'] ?? '') ?></dd>
			<?php if (($d['tipo_nascente'] ?? '') !== '') { ?><dt>Tipo</dt><dd><?= $h($d['tipo_nascente']) ?></dd><?php } ?>
			<?php if (($d['qual_agua'] ?? '') !== '') { ?><dt>Qualidade da água</dt><dd><?= $h($d['qual_agua']) ?></dd><?php } ?>
			<?php if (($d['uso'] ?? '') !== '') { ?><dt>Uso</dt><dd><?= $h($d['uso']) ?></dd><?php } ?>
			<?php if (($d['vazao'] ?? null) !== null) { ?><dt>Vazão</dt><dd><?= $h($d['vazao']) ?> l/hora</dd><?php } ?>
			<?php if (($d['municipio'] ?? '') !== '') { ?><dt>Município</dt><dd><?= $h($d['municipio']) ?></dd><?php } ?>
			<?php if (($d['obs'] ?? '') !== '') { ?><dt>Observações</dt><dd><?= $h($d['obs']) ?></dd><?php } ?>
			<?php if ($s['lat'] !== null) { ?><dt>Posição</dt><dd>
				<a target="_blank" rel="noopener" href="https://www.openstreetmap.org/?mlat=<?= $h($s['lat']) ?>&amp;mlon=<?= $h($s['lon']) ?>#map=17/<?= $h($s['lat']) ?>/<?= $h($s['lon']) ?>"><?= $h(round($s['lat'], 5)) ?>, <?= $h(round($s['lon'], 5)) ?></a>
				<?php if ($s['precisao'] !== null) { ?><span class="muted">(precisão <?= $h(round($s['precisao'])) ?> m)</span><?php } ?></dd><?php } ?>
		</dl>
		<input placeholder="Motivo (obrigatório para rejeitar)" class="motivo">
		<div class="acoes">
			<button class="ok" data-id="<?= (int)$s['id'] ?>" data-acao="aprovar">Aprovar</button>
			<button class="no" data-id="<?= (int)$s['id'] ?>" data-acao="rejeitar">Rejeitar</button>
		</div>
		<p class="msg"></p>
	</div>
<?php } ?>
	<script>
	var csrf = document.querySelector('meta[name=csrf]').content;
	document.addEventListener('click', function(e){
		var b = e.target.closest('button[data-acao]');
		if (!b) return;
		var card = b.closest('.card'), msg = card.querySelector('.msg');
		var fd = new FormData();
		fd.append('id', b.dataset.id); fd.append('acao', b.dataset.acao); fd.append('motivo', card.querySelector('.motivo').value);
		b.disabled = true;
		fetch('campo_decidir.php', {method:'POST', body:fd, credentials:'same-origin', headers:{'X-CSRF-Token': csrf}})
			.then(function(r){ return r.text().then(function(t){ return {ok:r.ok, t:t}; }); })
			.then(function(r){
				if (r.ok) { card.remove(); }
				else { msg.textContent = r.t.replace(/^ERROR:\s*/,''); b.disabled = false; }
			}).catch(function(){ msg.textContent = 'Sem ligação. Tente de novo.'; b.disabled = false; });
	});
	</script>
<?php } ?>
</main></body></html>

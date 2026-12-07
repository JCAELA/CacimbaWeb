/* Início de sessão, permissões na interface e ajudas para a foto e a data da última visita.
   Carregar DEPOIS do jQuery e do SweetAlert2 e ANTES do script principal do mapa. */
var CAC = { logado: false, papel: null, nome: null, csrf: null, pendentes: null };

// Todos os pedidos POST seguem com o token anti-CSRF da sessão
$.ajaxPrefilter(function (opts, orig, jq) {
    if (CAC.csrf && opts.type && opts.type.toUpperCase() === 'POST') {
        jq.setRequestHeader('X-CSRF-Token', CAC.csrf);
    }
});

// Sessão terminada ou sem permissão: avisa em vez de falhar em silêncio
$(document).ajaxError(function (e, xhr, settings) {
    if (xhr.status === 401) {
        aplicarSessao({ logado: false });
        Swal.fire({ icon: 'warning', title: 'Sessão terminada', text: 'Entre outra vez para continuar.' }).then(abrirLogin);
    } else if (xhr.status === 403) {
        Swal.fire({ icon: 'error', title: 'Sem permissão', text: limparErro(xhr.responseText) || 'Não tem permissão para esta ação.' });
    } else if (settings && String(settings.type).toUpperCase() === 'POST') {
        var m = limparErro(xhr.responseText);
        if (!m || m.charAt(0) === '<') {
            m = xhr.status === 413 ? 'A foto é demasiado grande para o servidor.' :
                xhr.status === 0 ? 'Sem ligação ao servidor.' : 'O servidor respondeu com erro (' + xhr.status + '). Veja o registo (logs) na Railway.';
        }
        Swal.fire({ icon: 'error', title: 'Não foi possível guardar', text: m });
    }
});

function limparErro(t) { return String(t || '').replace(/^ERROR:\s*/, '').trim(); }

// Devolve false (e mostra a mensagem) se o servidor respondeu com um erro
function respostaOk(response) {
    if (typeof response === 'string' && response.trim().substr(0, 5) === 'ERROR') {
        Swal.fire({ icon: 'error', title: 'Não foi possível guardar', html: $('<div>').text(limparErro(response)).html() });
        return false;
    }
    return true;
}

// Valores que podem vir vazios (a base de dados devolve null)
function v(x) { return (x === null || x === undefined) ? '' : String(x).replace(/'/g, '&#039;'); }

function fotoValida(n) { return typeof n === 'string' && /^[0-9a-f]{32}\.jpg$/.test(n); }

function dataPt(d) {
    var m = /^(\d{4})-(\d{2})-(\d{2})/.exec(d || '');
    return m ? m[3] + '/' + m[2] + '/' + m[1] : '';
}

function visitaTooltip(d) { return dataPt(d) ? '<br>Última visita: ' + dataPt(d) : ''; }

function fotoHtml(n) {
    if (!fotoValida(n)) return '';
    return '<a href="foto.php?f=' + n + '" target="_blank" rel="noopener"><img class="popup-foto" alt="Foto do estado da nascente" src="foto.php?f=' + n + '"></a>';
}

function aplicarSessao(s) {
    CAC.logado = !!s.logado;
    CAC.papel = s.logado ? s.papel : null;
    CAC.nome = s.logado ? s.nome : null;
    CAC.csrf = s.logado ? s.csrf : null;
    CAC.pendentes = s.logado ? s.pendentes : null;
    document.body.classList.toggle('pode-editar', CAC.papel === 'admin' || CAC.papel === 'editor');
    document.body.classList.toggle('eh-admin', CAC.papel === 'admin');
    var badge = document.getElementById('cac-badge');
    if (badge) {
        badge.textContent = CAC.logado ? (CAC.pendentes ? CAC.pendentes : '') : '';
        badge.style.display = (CAC.logado && CAC.pendentes) ? 'inline-block' : 'none';
    }
    if (window.CAC_BOTAO) {
        window.CAC_BOTAO.state(CAC.logado ? 'logado' : 'visitante');
    }
}

function carregarSessao() {
    return $.getJSON('auth_sessao.php').done(aplicarSessao);
}

function abrirLogin() {
    Swal.fire({
        title: 'Entrar',
        html: '<input id="sw-login" class="swal2-input" placeholder="Utilizador" autocomplete="username">' +
              '<input id="sw-senha" type="password" class="swal2-input" placeholder="Palavra-passe" autocomplete="current-password">',
        showCancelButton: true, confirmButtonText: 'Entrar', cancelButtonText: 'Cancelar', focusConfirm: false,
        preConfirm: function () {
            var fd = new FormData();
            fd.append('login', document.getElementById('sw-login').value);
            fd.append('senha', document.getElementById('sw-senha').value);
            return fetch('auth_login.php', { method: 'POST', body: fd, credentials: 'same-origin' })
                .then(function (r) {
                    return r.text().then(function (t) {
                        if (!r.ok) { Swal.showValidationMessage(limparErro(t)); return false; }
                        return JSON.parse(t);
                    });
                })
                .catch(function () { Swal.showValidationMessage('Sem ligação ao servidor.'); return false; });
        }
    }).then(function (res) {
        if (res.isConfirmed && res.value) {
            carregarSessao().always(function () {
                if (typeof refresh_nascentes === 'function') refresh_nascentes();
            });
        }
    });
}

function abrirMenuUtilizador() {
    var papel = { admin: 'administrador', editor: 'editor', tecnico: 'técnico de campo' }[CAC.papel] || CAC.papel;
    var responsavel = CAC.papel === 'admin' || CAC.papel === 'editor';
    Swal.fire({
        title: $('<div>').text(CAC.nome).html(),
        html: 'Sessão iniciada como ' + papel + '.<br><br><a href="campo/" target="_blank">Abrir a app de campo</a>',
        showDenyButton: responsavel, denyButtonText: 'Validar registos' + (CAC.pendentes ? ' (' + CAC.pendentes + ')' : ''),
        showCancelButton: true, cancelButtonText: 'Fechar', confirmButtonText: 'Sair'
    }).then(function (res) {
        if (res.isDenied) { window.open('validar.php', '_blank'); }
        else if (res.isConfirmed) {
            $.post('auth_logout.php').always(function () {
                aplicarSessao({ logado: false });
                if (typeof refresh_nascentes === 'function') refresh_nascentes();
            });
        }
    });
}

function iniciarAutenticacao(mapa) {
    window.CAC_BOTAO = L.easyButton({
        position: 'topright',
        states: [
            { stateName: 'visitante', icon: 'fa-user', title: 'Entrar', onClick: abrirLogin },
            { stateName: 'logado', icon: 'fa-user-check', title: 'Conta', onClick: abrirMenuUtilizador }
        ]
    }).addTo(mapa);
    carregarSessao();
}

// Formulário de atualização de uma nascente (inclui a foto, que não cabe num objeto simples)
function formDataNascente() {
    var fd = new FormData();
    $('.updateNascente').each(function () { fd.append(this.name, this.value); });
    fd.append('request', 'nascentes');
    var f = document.getElementById('popup_foto');
    if (f && f.files && f.files[0]) fd.append('foto_estado', f.files[0]);
    return fd;
}

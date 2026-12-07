"""Testes dos ficheiros PHP contra um PostgreSQL com PostGIS verdadeiro.

Variáveis (com valores por omissão para um servidor local):
  TEST_PG_HOST=/tmp/pgtest  TEST_PG_PORT=5544  TEST_PG_USER=postgres
Correr:  python3 -m pytest -q tests
"""
import io
import json
import os
import re
import socket
import subprocess
import time
import uuid
from pathlib import Path

import pytest
import requests
from PIL import Image

RAIZ = Path(__file__).resolve().parent.parent
PG = dict(host=os.environ.get("TEST_PG_HOST", "/tmp/pgtest"), port=os.environ.get("TEST_PG_PORT", "5544"),
          user=os.environ.get("TEST_PG_USER", "postgres"))
BD = "cacimba_teste"


def psql(*args, db="postgres", entrada=None):
    cmd = ["psql", "-h", PG["host"], "-p", PG["port"], "-U", PG["user"], "-d", db, "-v", "ON_ERROR_STOP=1", "-q", "-At", *args]
    r = subprocess.run(cmd, input=entrada, capture_output=True, text=True)
    assert r.returncode == 0, r.stderr
    return r.stdout.strip()


def consulta(sql):
    return psql("-c", sql, db=BD)


@pytest.fixture(scope="session")
def servidor(tmp_path_factory):
    try:
        psql("-c", "select 1")
    except Exception:
        pytest.skip("Sem PostgreSQL de teste (veja TEST_PG_*)")
    psql("-c", f"DROP DATABASE IF EXISTS {BD}")
    psql("-c", f"CREATE DATABASE {BD}")
    psql("-c", "CREATE EXTENSION postgis", db=BD)
    for f in ("tests/schema_teste.sql", "migrations/001_seguranca_campos_e_campo.sql"):
        psql("-f", str(RAIZ / f), db=BD)
    # corre a migração uma segunda vez: tem de ser repetível
    psql("-f", str(RAIZ / "migrations/001_seguranca_campos_e_campo.sql"), db=BD)

    s = socket.socket(); s.bind(("127.0.0.1", 0)); porta = s.getsockname()[1]; s.close()
    uploads = tmp_path_factory.mktemp("uploads")
    env = dict(os.environ, DB_HOST=PG["host"], DB_PORT=PG["port"], DB_NAME=BD, DB_USER=PG["user"], DB_PASSWORD="",
               DB_SSLMODE="disable", UPLOAD_DIR=str(uploads), ADMIN_USER="chefe", ADMIN_PASSWORD="palavra-passe-longa")
    ini = tmp_path_factory.mktemp("ini") / "php.ini"
    ini.write_text("upload_max_filesize=10M\npost_max_size=12M\n")
    proc = subprocess.Popen(["php", "-c", str(ini), "-S", f"127.0.0.1:{porta}", "-t", str(RAIZ)], env=env,
                            stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL)
    base = f"http://127.0.0.1:{porta}"
    for _ in range(50):
        try:
            requests.get(base + "/auth_sessao.php", timeout=1)
            break
        except Exception:
            time.sleep(0.1)
    yield {"base": base, "uploads": uploads}
    proc.terminate()


class Cli:
    """Cliente com cookies e token CSRF."""
    def __init__(self, base):
        self.base, self.s, self.csrf = base, requests.Session(), None

    def post(self, caminho, dados=None, ficheiros=None, csrf=True):
        h = {"X-CSRF-Token": self.csrf} if (self.csrf and csrf) else {}
        return self.s.post(self.base + "/" + caminho, data=dados or {}, files=ficheiros, headers=h)

    def get(self, caminho, **kw):
        return self.s.get(self.base + "/" + caminho, **kw)

    def entrar(self, login, senha):
        r = self.post("auth_login.php", {"login": login, "senha": senha}, csrf=False)
        if r.status_code == 200:
            self.csrf = r.json()["csrf"]
        return r


def jpeg(cor="green", tamanho=(800, 600), exif_gps=False):
    img = Image.new("RGB", tamanho, cor)
    buf = io.BytesIO()
    if exif_gps:
        ex = img.getexif()
        ex[0x010F] = "MarcaTeste"           # Make
        ex[0x0112] = 6                       # rodar
        ex.get_ifd(0x8825)[1] = "S"          # GPS
        img.save(buf, "JPEG", exif=ex)
    else:
        img.save(buf, "JPEG")
    return buf.getvalue()


@pytest.fixture(scope="session")
def pessoas(servidor):
    base = servidor["base"]
    admin = Cli(base)
    assert admin.entrar("chefe", "palavra-passe-longa").status_code == 200   # criado a partir das variáveis de ambiente
    for nome, login, papel in [("Ed Editor", "editor", "editor"), ("Teresa Técnica", "tecnica", "tecnico")]:
        consulta(f"INSERT INTO cacimba_utilizadores(nome,login,senha_hash,papel) VALUES ('{nome}','{login}',"
                 f"'{php_hash('senha-de-teste')}','{papel}')")
    editor, tecnica = Cli(base), Cli(base)
    assert editor.entrar("editor", "senha-de-teste").status_code == 200
    assert tecnica.entrar("tecnica", "senha-de-teste").status_code == 200
    return {"admin": admin, "editor": editor, "tecnica": tecnica, "anon": Cli(base)}


def php_hash(senha):
    return subprocess.run(["php", "-r", "echo password_hash($argv[1], PASSWORD_DEFAULT);", senha],
                          capture_output=True, text=True).stdout


GEOM = json.dumps({"type": "Point", "coordinates": [15.74, -12.78]})


def nova_nascente(cli, nome, **extra):
    dados = {"request": "nascentes", "nome_nova_nascente": nome, "tipo_nascente": "Permanente", "estado_nascente": "Conservado",
             "qual_agua": "Boa", "uso": "Domestico", "nascente_geometry": GEOM, **extra}
    return cli.post("insert_data.php", dados, ficheiros={"foto_estado": ("f.jpg", jpeg(), "image/jpeg")})


# ------------------------------------------------------------------ leitura pública e consultas seguras

def test_leitura_publica_e_tabelas_permitidas(servidor, pessoas):
    anon = pessoas["anon"]
    r = anon.post("load_data.php", {"table": "nascentes_02"}, csrf=False)
    d = r.json()
    assert d["type"] == "FeatureCollection" and d["features"][0]["properties"]["nome"] == "Nascente Existente"
    assert "data_ultima_visita" in d["features"][0]["properties"] and "geom" not in d["features"][0]["properties"]
    for mau in ["cacimba_utilizadores", "nascentes_02; select 1", "nascentes_02 where 1=1 --", "(select 1) x"]:
        assert anon.post("load_data.php", {"table": mau}, csrf=False).status_code == 400


def test_pesquisa_por_nome_usa_parametros(servidor, pessoas):
    anon = pessoas["anon"]
    ok = anon.post("find_data.php", {"table": "nascentes_02", "field": "nome", "value": "Nascente Existente"}, csrf=False).json()
    assert len(ok["features"]) == 1
    inj = anon.post("find_data.php", {"table": "nascentes_02", "field": "nome", "value": "x' OR '1'='1"}, csrf=False).json()
    assert inj["features"] == []
    assert anon.post("find_data.php", {"table": "nascentes_02", "field": "uso; drop table x", "value": "a"}, csrf=False).status_code == 400
    assert anon.post("find_data.php", {"table": "cacimba_utilizadores", "field": "nome", "value": "a"}, csrf=False).status_code == 400


def test_sem_login_nao_se_altera_nada(servidor, pessoas):
    anon = pessoas["anon"]
    for url, dados in [("insert_data.php", {"request": "nascentes", "nome_nova_nascente": "X", "nascente_geometry": GEOM}),
                       ("update_data.php", {"request": "nascentes", "nascente_database_id": "1", "nome_nascente": "Hack"}),
                       ("delete_data.php", {"request": "nascentes", "nascente_database_id": "1"}),
                       ("campo_submeter.php", {"client_id": "a" * 20, "tipo": "nova"}),
                       ("campo_decidir.php", {"id": "1", "acao": "aprovar"})]:
        assert anon.post(url, dados, csrf=False).status_code == 401, url
    assert consulta("select count(*) from nascentes_02") == "1"
    assert anon.get("campo_lista.php").status_code == 401


# ------------------------------------------------------------------ login

def test_login_sessao_e_csrf(servidor, pessoas):
    c = Cli(servidor["base"])
    assert c.get("auth_sessao.php").json() == {"logado": False}
    assert c.entrar("chefe", "errada").status_code == 401
    assert c.entrar("nao-existe", "qualquer").status_code == 401
    assert c.entrar("CHEFE", "palavra-passe-longa").status_code == 200        # o login não distingue maiúsculas
    sessao = c.get("auth_sessao.php").json()
    assert sessao["logado"] and sessao["papel"] == "admin" and sessao["csrf"] == c.csrf
    # sem token CSRF ou com token errado, nada se altera
    dados = {"request": "nascentes", "nome_nova_nascente": "Sem token", "nascente_geometry": GEOM}
    assert c.post("insert_data.php", dados, csrf=False).status_code == 403
    c.csrf = "token-errado"
    assert c.post("insert_data.php", dados).status_code == 403
    c.csrf = sessao["csrf"]
    c.post("auth_logout.php")
    assert c.get("auth_sessao.php").json() == {"logado": False}


def test_bloqueio_depois_de_5_falhas(servidor, pessoas):
    consulta(f"INSERT INTO cacimba_utilizadores(nome,login,senha_hash,papel) VALUES ('Bloq','bloq','{php_hash('certa-certa')}','editor')")
    c = Cli(servidor["base"])
    for _ in range(5):
        assert c.entrar("bloq", "errada").status_code == 401
    assert c.entrar("bloq", "certa-certa").status_code == 429       # já bloqueado, mesmo com a palavra-passe certa
    consulta("UPDATE cacimba_utilizadores SET bloqueado_ate = now() - interval '1 minute' WHERE login='bloq'")
    assert c.entrar("bloq", "certa-certa").status_code == 200


# ------------------------------------------------------------------ inserir, alterar e apagar

def test_inserir_nascente_com_foto_e_data(servidor, pessoas):
    ed = pessoas["editor"]
    r = nova_nascente(ed, "Nascente da Foto", data_ultima_visita="2026-11-20")
    assert r.status_code == 200 and not r.text.startswith("ERROR"), r.text
    linha = consulta("select data_ultima_visita, foto_estado, ST_AsText(geom) from nascentes_02 where nome='Nascente da Foto'").split("|")
    assert linha[0] == "2026-11-20" and re.fullmatch(r"[0-9a-f]{32}\.jpg", linha[1]) and linha[2] == "POINT(15.74 -12.78)"
    assert (servidor["uploads"] / linha[1]).is_file()
    # a foto é servida e a interface recebe-a nas propriedades
    f = ed.get("foto.php?f=" + linha[1])
    assert f.status_code == 200 and f.headers["content-type"] == "image/jpeg"
    props = ed.post("load_data.php", {"table": "nascentes_02"}, csrf=False).json()["features"]
    assert any(p["properties"]["foto_estado"] == linha[1] for p in props)
    # nome repetido
    assert "O nome já existe" in nova_nascente(ed, "Nascente da Foto").text


def test_texto_perigoso_fica_guardado_como_texto(servidor, pessoas):
    ed = pessoas["editor"]
    nome = "Fonte d'Água'); DROP TABLE nascentes_02;-- <b>x</b>"
    r = nova_nascente(ed, nome)
    assert not r.text.startswith("ERROR"), r.text
    assert consulta("select count(*) from nascentes_02") != "0"
    guardado = consulta("select nome from nascentes_02 where nome like 'Fonte d%'")
    assert "&lt;b&gt;" in guardado and "&#039;" in guardado


def test_validacao_de_geometria_data_e_foto(servidor, pessoas):
    ed = pessoas["editor"]
    mau = [json.dumps({"type": "LineString", "coordinates": [[1, 2], [3, 4]]}),
           json.dumps({"type": "Point", "coordinates": [999, 0]}),
           json.dumps({"type": "Point", "coordinates": ["a", "b"]}),
           "isto não é json", "{\"type\":\"Point\"}"]
    for g in mau:
        assert nova_nascente(ed, "Geo " + str(abs(hash(g))), nascente_geometry=g).status_code == 400
    assert nova_nascente(ed, "Data má", data_ultima_visita="31/12/2026").status_code == 400
    assert nova_nascente(ed, "Data futura", data_ultima_visita="2099-01-01").status_code == 400
    r = ed.post("insert_data.php", {"request": "nascentes", "nome_nova_nascente": "Falso", "nascente_geometry": GEOM},
                ficheiros={"foto_estado": ("x.jpg", b"<?php echo 'hack'; ?>" * 50, "image/jpeg")})
    assert r.status_code == 400
    assert consulta("select count(*) from nascentes_02 where nome in ('Falso','Data má','Data futura')") == "0"


def test_foto_perde_a_localizacao_escondida(servidor, pessoas):
    ed = pessoas["editor"]
    r = ed.post("insert_data.php", {"request": "nascentes", "nome_nova_nascente": "Com Exif", "nascente_geometry": GEOM},
                ficheiros={"foto_estado": ("f.jpg", jpeg(exif_gps=True, tamanho=(3000, 2000)), "image/jpeg")})
    assert not r.text.startswith("ERROR"), r.text
    nome = consulta("select foto_estado from nascentes_02 where nome='Com Exif'")
    img = Image.open(servidor["uploads"] / nome)
    assert not img.getexif() and max(img.size) <= 1600
    assert img.size == (1067, 1600) or img.size == (1600, 1067)    # 3000x2000, rodada pela orientação, reduzida


def test_foto_so_por_nome_seguro(servidor, pessoas):
    anon = pessoas["anon"]
    for f in ["../init.php", "..%2finit.php", "abc.jpg", "a" * 32 + ".php", ""]:
        assert anon.get("foto.php?f=" + f).status_code == 404


def test_alterar_mantem_foto_e_data_quando_nao_vem_nova(servidor, pessoas):
    ed = pessoas["editor"]
    nova_nascente(ed, "Para Alterar", data_ultima_visita="2026-10-01")
    nid, foto = consulta("select udemy_id, foto_estado from nascentes_02 where nome='Para Alterar'").split("|")
    r = ed.post("update_data.php", {"request": "nascentes", "nascente_database_id": nid, "nome_nascente": "Para Alterar",
                                    "municipio_nascente": "Bié", "vazao_nascente": "55,5", "tipo_nascente": "Permanente",
                                    "estado_nascente": "Degradado", "qual_agua_nascente": "Média", "uso_nascente": "Pesca"})
    assert r.status_code == 200 and not r.text.startswith("ERROR"), r.text
    assert consulta(f"select est_conserv, vaz_med, data_ultima_visita, foto_estado from nascentes_02 where udemy_id={nid}") == f"Degradado|56|2026-10-01|{foto}"
    # nova data e nova foto
    ed.post("update_data.php", {"request": "nascentes", "nascente_database_id": nid, "nome_nascente": "Para Alterar",
                                "vazao_nascente": "", "data_ultima_visita": "2026-11-25"},
            ficheiros={"foto_estado": ("n.jpg", jpeg("blue"), "image/jpeg")})
    nova = consulta(f"select data_ultima_visita, foto_estado, vaz_med is null from nascentes_02 where udemy_id={nid}").split("|")
    assert nova[0] == "2026-11-25" and nova[1] != foto and nova[2] == "t"
    # nome de outra nascente e registo inexistente
    assert "já existe" in ed.post("update_data.php", {"request": "nascentes", "nascente_database_id": nid, "nome_nascente": "Nascente Existente"}).text
    assert "não encontrado" in ed.post("update_data.php", {"request": "nascentes", "nascente_database_id": "99999", "nome_nascente": "Qualquer"}).text
    assert ed.post("update_data.php", {"request": "nascentes", "nascente_database_id": "1; drop table x", "nome_nascente": "Qualquer"}).status_code == 400


def test_rios_e_lagos_com_login(servidor, pessoas):
    ed = pessoas["editor"]
    rio = {"type": "LineString", "coordinates": [[15.7, -12.7], [15.71, -12.71]]}
    lago = {"type": "MultiPolygon", "coordinates": [[[[15.7, -12.7], [15.71, -12.7], [15.71, -12.71], [15.7, -12.7]]]]}
    assert not ed.post("insert_data.php", {"request": "rios", "nome_novo_rio": "Rio Novo", "rio_geometry": json.dumps(rio)}).text.startswith("ERROR")
    assert not ed.post("insert_data.php", {"request": "lagos", "nome_novo_lago": "Lago Novo", "lago_geometry": json.dumps(lago)}).text.startswith("ERROR")
    rid = consulta("select udemy_id from waterlines where nome='Rio Novo'")
    assert not ed.post("update_data.php", {"request": "rios", "rio_database_id": rid, "nome_rio": "Rio Novo 2", "fluxo_rio": "3,2"}).text.startswith("ERROR")
    assert consulta(f"select nome, fluxo_med from waterlines where udemy_id={rid}") == "Rio Novo 2|3"
    lid = consulta("select udemy_id from polygons where nome='Lago Novo'")
    assert not ed.post("update_data.php", {"request": "lagos", "lago_database_id": lid, "nome_lago": "Lago Novo 2"}).text.startswith("ERROR")
    # polígono não serve para um rio
    assert ed.post("insert_data.php", {"request": "rios", "nome_novo_rio": "Mau", "rio_geometry": json.dumps(lago)}).status_code == 400


def test_so_administrador_apaga(servidor, pessoas):
    pessoas["editor"].post("insert_data.php", {"request": "nascentes", "nome_nova_nascente": "Apagar", "nascente_geometry": GEOM})
    nid = consulta("select udemy_id from nascentes_02 where nome='Apagar'")
    assert pessoas["editor"].post("delete_data.php", {"request": "nascentes", "nascente_database_id": nid}).status_code == 403
    assert pessoas["tecnica"].post("delete_data.php", {"request": "nascentes", "nascente_database_id": nid}).status_code == 403
    assert not pessoas["admin"].post("delete_data.php", {"request": "nascentes", "nascente_database_id": nid}).text.startswith("ERROR")
    assert consulta(f"select count(*) from nascentes_02 where udemy_id={nid}") == "0"
    assert "não encontrado" in pessoas["admin"].post("delete_data.php", {"request": "nascentes", "nascente_database_id": nid}).text


def test_tecnico_nao_edita_o_mapa_diretamente(servidor, pessoas):
    t = pessoas["tecnica"]
    assert t.post("insert_data.php", {"request": "nascentes", "nome_nova_nascente": "Direta", "nascente_geometry": GEOM}).status_code == 403
    assert t.post("update_data.php", {"request": "nascentes", "nascente_database_id": "1", "nome_nascente": "X"}).status_code == 403
    assert t.post("campo_decidir.php", {"id": "1", "acao": "aprovar"}).status_code == 403


# ------------------------------------------------------------------ app de campo

def registo_campo(cli, nome="Nascente do Campo", cid=None, tipo="nova", **extra):
    dados = {"client_id": cid or str(uuid.uuid4()), "tipo": tipo, "nome": nome, "lat": "-12.80", "lon": "15.75", "precisao": "8.5",
             "estado": "Conservado", "qual_agua": "Boa", "uso": "Domestico", "vazao": "30,5", "data_visita": "2026-11-28",
             "tipo_nascente": "Permanente", "municipio": "Huambo", "obs": "Água clara", **extra}
    return cli.post("campo_submeter.php", dados, ficheiros={"foto": ("c.jpg", jpeg("red"), "image/jpeg")})


def test_registo_de_campo_fica_pendente_e_e_idempotente(servidor, pessoas):
    t = pessoas["tecnica"]
    cid = str(uuid.uuid4())
    r = registo_campo(t, "Pendente Um", cid)
    assert r.status_code == 200 and r.json()["ok"] and "duplicado" not in r.json()
    r2 = registo_campo(t, "Pendente Um", cid)               # o telemóvel reenviou (a rede caiu)
    assert r2.json()["duplicado"] is True and r2.json()["id"] == r.json()["id"]
    assert consulta(f"select count(*) from campo_submissoes where client_id='{cid}'") == "1"
    assert consulta("select count(*) from nascentes_02 where nome='Pendente Um'") == "0"     # ainda não está no mapa
    assert len(list(servidor["uploads"].glob("*.jpg"))) >= 1
    # nome já pedido por outro registo pendente
    assert registo_campo(t, "Pendente Um").status_code == 409
    minhas = t.get("campo_minhas.php").json()["registos"]
    assert minhas[0]["nome"] == "Pendente Um" and minhas[0]["estado"] == "pendente"


def test_registo_de_campo_validacoes(servidor, pessoas):
    t = pessoas["tecnica"]
    assert registo_campo(t, "Fora", lat="40.0", lon="-3.0").status_code == 400            # fora de Angola
    assert registo_campo(t, "Trocado", lat="15.75", lon="-12.8").status_code == 400
    assert registo_campo(t, "Sem estado", estado="").status_code == 400
    assert registo_campo(t, "Data futura", data_visita="2099-01-01").status_code == 400
    assert registo_campo(t, "Vazão má", vazao="abc").status_code == 400
    assert registo_campo(t, "X").status_code == 400                                           # nome curto
    assert registo_campo(t, "Id mau", cid="../x").status_code == 400
    sem_foto = t.post("campo_submeter.php", {"client_id": str(uuid.uuid4()), "tipo": "nova", "nome": "Sem foto", "lat": "-12.8", "lon": "15.7", "estado": "Conservado"})
    assert sem_foto.status_code == 400 and "foto" in sem_foto.text
    assert registo_campo(t, "Nascente Existente").status_code == 409                          # já está no mapa
    assert registo_campo(t, tipo="visita", nascente_id="99999").status_code == 404
    assert pessoas["anon"].post("campo_submeter.php", {}, csrf=False).status_code == 401


def test_aprovar_publica_no_mapa_e_rejeitar_exige_motivo(servidor, pessoas):
    t, ed = pessoas["tecnica"], pessoas["editor"]
    sid = registo_campo(t, "Para Aprovar").json()["id"]
    foto = consulta(f"select foto from campo_submissoes where id={sid}")
    assert ed.post("campo_decidir.php", {"id": str(sid), "acao": "aprovar"}).json()["ok"]
    linha = consulta("select est_conserv, qual_agua, vaz_med, data_ultima_visita, foto_estado, municipio, ST_AsText(geom) from nascentes_02 where nome='Para Aprovar'")
    assert linha == f"Conservado|Boa|31|2026-11-28|{foto}|Huambo|POINT(15.75 -12.8)"
    assert "já foi tratado" in ed.post("campo_decidir.php", {"id": str(sid), "acao": "aprovar"}).text
    assert t.get("campo_minhas.php").json()["registos"][0]["estado"] in ("aprovado", "pendente")
    sid2 = registo_campo(t, "Para Rejeitar").json()["id"]
    assert ed.post("campo_decidir.php", {"id": str(sid2), "acao": "rejeitar"}).status_code == 400
    assert ed.post("campo_decidir.php", {"id": str(sid2), "acao": "rejeitar", "motivo": "Foto desfocada"}).json()["ok"]
    assert consulta("select count(*) from nascentes_02 where nome='Para Rejeitar'") == "0"
    assert consulta(f"select estado, motivo from campo_submissoes where id={sid2}") == "rejeitado|Foto desfocada"


def test_visita_atualiza_a_nascente_existente(servidor, pessoas):
    t, ed = pessoas["tecnica"], pessoas["editor"]
    nid = consulta("select udemy_id from nascentes_02 where nome='Nascente Existente'")
    lista = t.get("campo_lista.php").json()["nascentes"]
    alvo = [n for n in lista if str(n["id"]) == nid][0]
    assert abs(alvo["lat"] - -12.776) < 1e-6 and abs(alvo["lon"] - 15.734) < 1e-6
    sid = registo_campo(t, tipo="visita", nascente_id=nid, estado="Degradado", qual_agua="", uso="", vazao="", data_visita="2026-11-29", nome="").json()["id"]
    assert consulta(f"select est_conserv from nascentes_02 where udemy_id={nid}") == "Conservado"      # nada muda antes de aprovar
    assert ed.post("campo_decidir.php", {"id": str(sid), "acao": "aprovar"}).json()["ok"]
    antes_foto = consulta(f"select foto from campo_submissoes where id={sid}")
    assert consulta(f"select est_conserv, qual_agua, vaz_med, data_ultima_visita, foto_estado from nascentes_02 where udemy_id={nid}") \
        == f"Degradado|Boa|120|2026-11-29|{antes_foto}"       # o que veio vazio fica como estava


def test_nome_repetido_na_aprovacao_nao_corrompe(servidor, pessoas):
    t, ed = pessoas["tecnica"], pessoas["editor"]
    sid = registo_campo(t, "Corrida de Nomes").json()["id"]
    nova_nascente(ed, "Corrida de Nomes")                   # alguém cria o mesmo nome diretamente antes da aprovação
    r = ed.post("campo_decidir.php", {"id": str(sid), "acao": "aprovar"})
    assert r.status_code == 409
    assert consulta(f"select estado from campo_submissoes where id={sid}") == "pendente"
    assert consulta("select count(*) from nascentes_02 where nome='Corrida de Nomes'") == "1"


def test_validar_php_so_para_responsaveis(servidor, pessoas):
    assert "Entrar" in pessoas["anon"].get("validar.php").text
    assert "Para Rejeitar" not in pessoas["tecnica"].get("validar.php").text
    sid = registo_campo(pessoas["tecnica"], "Visível na Validação").json()["id"]
    pagina = pessoas["editor"].get("validar.php").text
    assert "Visível na Validação" in pagina and f"foto.php?f=" in pagina and pessoas["editor"].csrf in pagina
    assert pessoas["admin"].get("auth_sessao.php").json()["pendentes"] >= 1


def test_criar_utilizador_so_na_linha_de_comandos(servidor):
    assert requests.get(servidor["base"] + "/criar_utilizador.php").status_code == 403

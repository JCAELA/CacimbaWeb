-- Cacimba: novos campos, utilizadores e registos da app de campo.
-- Pode correr-se mais de uma vez sem estragar nada. Não apaga nem altera dados existentes.

ALTER TABLE nascentes_02 ADD COLUMN IF NOT EXISTS data_ultima_visita date;
ALTER TABLE nascentes_02 ADD COLUMN IF NOT EXISTS foto_estado varchar(64);

CREATE TABLE IF NOT EXISTS cacimba_utilizadores (
	id            serial PRIMARY KEY,
	nome          varchar(100) NOT NULL,
	login         varchar(50)  NOT NULL,
	senha_hash    text         NOT NULL,
	papel         varchar(10)  NOT NULL CHECK (papel IN ('admin','editor','tecnico')),
	activo        boolean      NOT NULL DEFAULT true,
	tentativas    integer      NOT NULL DEFAULT 0,
	bloqueado_ate timestamptz,
	criado_em     timestamptz  NOT NULL DEFAULT now()
);
CREATE UNIQUE INDEX IF NOT EXISTS cacimba_utilizadores_login_uq ON cacimba_utilizadores (lower(login));

CREATE TABLE IF NOT EXISTS campo_submissoes (
	id            serial PRIMARY KEY,
	client_id     varchar(64) NOT NULL UNIQUE,           -- evita duplicados quando o telemóvel reenvia
	tipo          varchar(10) NOT NULL CHECK (tipo IN ('nova','visita')),
	nascente_id   varchar(30),                            -- udemy_id da nascente visitada
	dados         jsonb       NOT NULL,
	foto          varchar(64) NOT NULL,
	lat           double precision,
	lon           double precision,
	precisao      double precision,
	data_visita   date        NOT NULL,
	utilizador_id integer     NOT NULL REFERENCES cacimba_utilizadores(id),
	estado        varchar(10) NOT NULL DEFAULT 'pendente' CHECK (estado IN ('pendente','aprovado','rejeitado')),
	motivo        text,
	decidido_por  integer REFERENCES cacimba_utilizadores(id),
	decidido_em   timestamptz,
	criado_em     timestamptz NOT NULL DEFAULT now()
);
CREATE INDEX IF NOT EXISTS campo_submissoes_estado_idx ON campo_submissoes (estado, id);

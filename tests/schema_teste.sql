-- Esquema de teste, deduzido do código do Cacimba (os nomes das colunas vêm dos ficheiros PHP).
-- Na base real, confirme que estas colunas existem com estes nomes.
CREATE TABLE nascentes_02 (udemy_id serial PRIMARY KEY, nome varchar(100), municipio varchar(100), tipo varchar(60),
	nascente_id integer, x integer, y integer, vaz_med integer, est_conserv varchar(60), qual_agua varchar(60), uso varchar(60), geom geometry);
CREATE TABLE waterlines (udemy_id serial PRIMARY KEY, nome varchar(100), fluxo_med integer, tipo varchar(60),
	est_conserv varchar(60), qual_agua varchar(60), uso varchar(60), geom geometry(MultiLineString,4326));
CREATE TABLE polygons (udemy_id serial PRIMARY KEY, nome varchar(100), origem varchar(60), tipo varchar(60),
	est_conserv varchar(60), qual_agua varchar(60), uso varchar(60), geom geometry(MultiPolygon,4326));
INSERT INTO nascentes_02(nome,municipio,tipo,vaz_med,est_conserv,qual_agua,uso,geom)
	VALUES ('Nascente Existente','Huambo','Permanente',120,'Conservado','Boa','Domestico',ST_SetSRID(ST_MakePoint(15.734,-12.776),4326));
INSERT INTO waterlines(nome,tipo,geom) VALUES ('Rio Teste','Permanente',ST_Multi(ST_SetSRID(ST_GeomFromText('LINESTRING(15.7 -12.7, 15.8 -12.8)'),4326)));

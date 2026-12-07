# Cacimba – foto, data da última visita, login e app de campo

## O que mudou
- **Mapa**: cada nascente tem agora *foto do estado* e *data da última visita* (formulário, popup, pesquisa).
- **Segurança**: antes qualquer pessoa podia inserir/alterar/apagar. Agora **ver o mapa continua público**, mas editar exige login (admin/editor); apagar só admin. Consultas à base passaram a ser parametrizadas.
- **App de campo** (`/campo/`): PWA instalável no Android. Técnicos registam nascente nova ou visita com foto e GPS, mesmo sem internet. Os registos ficam **pendentes** até um admin/editor aprovar em `/validar.php`.

## Instalar (Railway)
1. **Backup** da base. Depois corra `migrations/001_seguranca_campos_e_campo.sql` na base do Cacimba (pode repetir sem problema). Adiciona colunas `data_ultima_visita`, `foto_estado` e as tabelas de utilizadores e submissões.
2. **Variáveis** do serviço: `DB_HOST DB_PORT DB_NAME DB_USER DB_PASSWORD` (já existentes), `UPLOAD_DIR=/data/uploads`, `ADMIN_USER` e `ADMIN_PASSWORD` (cria o primeiro admin quando a tabela de utilizadores está vazia; **defina antes de criar outros utilizadores**). Opcional: `SESSION_DIR=/data/sessions` (senão, cada novo deploy termina as sessões), `DB_SSLMODE` (por omissão `require`).
3. **Volume** montado em `/data` (senão as fotos desaparecem a cada deploy).
4. Faça deploy. Crie técnicos na consola do serviço: `php criar_utilizador.php "Nome" login senha tecnico` (papéis: admin, editor, tecnico).
5. No Android, abra `https://SEU-SITE/campo/` no Chrome → menu → **Instalar aplicação**. (Para ficheiro APK: PWABuilder.com com este endereço.)

## Uso
Técnico: entra, escolhe *Nova nascente* ou *Visita*, espera GPS com precisão boa, tira a foto, guarda. Sem rede, fica guardado no telemóvel e envia sozinho depois. Admin/editor: `/validar.php` aprova (vai para o mapa) ou rejeita com motivo.

## Testado / não testado
- Testado: 21 testes automáticos da API contra PostGIS real; mapa e app de campo num Chrome simulado (login, inserir, atualizar, foto, offline→online, aprovação).
- **Não testado**: GPS e câmara reais em Android; o seu servidor Railway; a base real. O esquema de teste foi ajustado às colunas reais de `nascentes_02`, `waterlines` e `polygons` (vazão e fluxo são inteiros: valores decimais são arredondados). Falta confirmar que `udemy_id` tem valor automático e que a geometria está em SRID 4326.
- Limites: fotos antigas não são apagadas ao substituir; a lista de nascentes offline é a da última vez que a app teve rede; o ecrã de login do mapa fica no canto superior direito (a barra lateral cobre o canto esquerdo).

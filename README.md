# Analytics Framelink

Analytics próprio para landing pages. O site manda os eventos para a API, e o cliente entra num
painel com as visitas, as fontes de tráfego, os cliques no WhatsApp e no checkout e o funil.

É feito em PHP 8.2 com MySQL e não usa framework. O login do painel é separado do CRM: usa as
tabelas `analytics_*` do banco `center` e não toca em `usuarios`.

## Como funciona

| Parte | Onde | O que faz |
| --- | --- | --- |
| Coleta | `POST /api/track` | Recebe os eventos do site. Sempre responde `204`, mesmo com dado inválido, para nunca quebrar a página. |
| Login | `/api/analytics/login`, `me`, `logout` e `change-password` | Sessão com Bearer token de 30 dias. No primeiro acesso, pede uma senha nova. |
| Painel | `public/` | Busca `overview`, `timeseries`, `sources`, `funnel` e `breakdown` de `/api/analytics`, com período de 7, 30 ou 90 dias. |

### Eventos aceitos

O site envia um JSON com `site_key` e `tipo`, e de preferência um `visitor_id` estável por
navegador. Sem ele, o visitante conta como `anon`. Também pode enviar `label`, `path`, `referrer`,
`utm_source`, `utm_medium`, `utm_campaign`, `device` (`mobile` ou `desktop`) e `meta`.

| `tipo` | Uso no painel |
| --- | --- |
| `pageview` | Visitas, visitantes únicos, dispositivo e fontes. |
| `whatsapp_click` | Cliques no WhatsApp; o `label` diz em que lugar da página foi o clique. |
| `checkout_click` | Cliques no checkout. |
| `video_play` | Reproduções do vídeo, por `label`. |
| `scroll` | Com `label: "price"`, conta quem chegou ao preço, a segunda etapa do funil. |
| `page_time` | Tempo na página, em `meta.seconds`. |

O funil conta visitantes únicos em cada etapa: visitaram, chegaram ao preço, clicaram no WhatsApp e
clicaram no checkout.

## Instalar

1. Crie as tabelas com o `schema.sql`, que pode rodar mais de uma vez sem estragar nada.
2. Cadastre o site e anote a `site_key`:

   ```sql
   INSERT INTO analytics_sites (nome, site_key, dominio)
   VALUES ('Nome do site', REPLACE(UUID(), '-', ''), 'dominio.com.br');
   SELECT id, site_key FROM analytics_sites;
   ```

   No banco atual, criado antes do `schema.sql`, `analytics_sites.cliente_id` ainda é obrigatório.
   Nele, inclua no `INSERT` o `id` de uma conta existente.

3. No site, configure o script de rastreamento com a `site_key` e a URL pública da API.
4. Suba o app no EasyPanel pelo Dockerfile, com as variáveis `DB_HOST`, `DB_PORT`, `DB_NAME`,
   `DB_USER` e `DB_PASS`. Veja o `.env.example`.
5. Crie as contas de acesso pelo Console do app:

   ```bash
   php api/add-user.php pessoa@exemplo.com "Nome" [site_id]
   ```

   O comando mostra uma senha provisória uma única vez. Rodar de novo para o mesmo e-mail reseta a
   senha e encerra as sessões abertas. Sem `site_id`, ele usa o primeiro site. Esse arquivo não
   responde pela web.

## Segurança

- O banco guarda só o SHA-256 dos tokens de sessão. Quem ler a tabela não consegue usar as sessões.
- O login bloqueia por 15 minutos depois de 5 falhas do mesmo e-mail e IP, 20 do mesmo e-mail ou 30
  do mesmo IP. Se o banco não permitir criar a tabela `analytics_login_falhas`, o login continua
  funcionando, mas sem o limite.
- Todas as consultas usam prepared statements, e as senhas são guardadas com bcrypt.

## Rodar localmente

Com um `.env` apontando para um MySQL:

```bash
php -S 127.0.0.1:8080 -t public router.php   # painel em http://127.0.0.1:8080, API em /api
php tests/run.php                   # testes, sem banco
```

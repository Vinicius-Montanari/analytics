# Analytics Framelink

App PHP com três partes: a API que recebe os eventos do site, o login do cliente e o painel com
os números. Usa o banco `center`.

## Deploy (EasyPanel, Dockerfile)

1. Crie o app pelo Dockerfile deste repositório.
2. Defina as variáveis `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER` e `DB_PASS`.
3. O site acompanhado precisa existir em `analytics_sites`. A `site_key` dele e a URL pública da
   API vão no `assets/track.js` do site.
4. Crie as contas de acesso pelo Console do app:

   ```bash
   php api/add-user.php pessoa@exemplo.com "Nome" [site_id]
   ```

   O comando mostra uma senha provisória uma única vez, e o painel pede uma senha nova no primeiro
   acesso. Rodar de novo para o mesmo e-mail reseta a senha e encerra as sessões abertas. Esse
   arquivo não responde pela web.

## Segurança

- O banco guarda só o SHA-256 dos tokens de sessão. Quem ler a tabela não consegue usar as
  sessões.
- O login bloqueia por 15 minutos depois de 5 falhas do mesmo e-mail e IP, 20 do mesmo e-mail ou
  30 do mesmo IP. As falhas ficam em `analytics_login_falhas`, criada sozinha no primeiro login.

## Local

```bash
php -S 127.0.0.1:8080 -t public router.php
php tests/run.php
```

# Analytics Framelink

App PHP (API de coleta + login do cliente + dashboard) que usa o banco `center`.

## Deploy (Easypanel, Dockerfile)
1. Subir este diretório como repositório no GitHub.
2. Easypanel: App por Dockerfile.
3. Variáveis de ambiente: `DB_HOST DB_PORT DB_NAME DB_USER DB_PASS ADMIN_SEED_PASSWORD`.
4. Acessar `/api/setup.php` uma vez, copiar o `SITE_KEY`, depois **apagar** `api/setup.php`.
5. No site da Daniela: colar `SITE_KEY` e a URL pública em `assets/track.js`.

## Local
`php -S 127.0.0.1:8080 -t public router.php` (ou build do Dockerfile).

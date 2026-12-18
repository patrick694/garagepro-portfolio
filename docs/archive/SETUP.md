# GARAGEPRO — Setup & Installatiegids

> **Server & omgevingsdocumentatie** — Installatie, configuratie en troubleshooting.
> **LET OP:** De productie-applicatie draait als WordPress plugin (`garage-system`).
> Plugin: `/var/www/wordpress/wp-content/plugins/garage-system/`
> Legacy backend: `/var/www/garagepro/` (alleen cron jobs)
> Database: `ERD.md` + `database/migration_v*.sql`

---

## Recent Docs Updates

| Datum (UTC) | Commit | Samenvatting |
|---|---|---|
| 2026-02-27 | `61bef73` | Release note toegevoegd in `COPILOT_MEMO.md` voor docs-publicatie (`b245d64`). |
| 2026-02-27 | `b245d64` | Documentatie-alignment: runbook, masterplans, references, UI schema, training/handleiding docs. |

---

## OMGEVING SPECIFICATIES

| Onderdeel | Versie/Detail |
|---|---|
| OS | Zorin OS 18 (Ubuntu 22.04 basis) |
| Webserver | Apache2 |
| PHP | 8.3.6 met OPcache |
| Database | MySQL/MariaDB |
| CMS | WordPress 6.9.1 |
| **Plugin (PRIMAIR)** | garage-system v1.3.4 (`/var/www/wordpress/wp-content/plugins/garage-system/`) |
| Legacy API | Custom PHP MVC (`/var/www/garagepro/`) — alleen cron jobs |
| Frontend build | Vite 5 (React + TypeScript, in plugin `admin/`) |
| Composer | 2.x |

### Paden

| Wat | Pad |
|---|---|
| **WordPress Plugin (PRIMAIR)** | `/var/www/wordpress/wp-content/plugins/garage-system/` |
| WordPress | `/var/www/wordpress/` |
| Legacy GaragePro | `/var/www/garagepro/` (alleen cron jobs) |
| Productie URL | https://garagepro.local/wordpress/ |
| Plugin REST API | `https://garagepro.local/wordpress/wp-json/garage/v1/` |
| MySQL database | `garagepro` (gedeeld door WP plugin + legacy cron) |

---

## 1. PRODUCTIE SERVER SETUP (huidige configuratie)

### Locatie
- Root: `/var/www/garagepro/`
- Web root (Apache DocumentRoot): `/var/www/garagepro/public/`
- Productie URL: https://garagepro.local

### Bestandseigenaarschap
```bash
# Bestanden zijn eigendom van www-data (webserver)
# Let op: /var/www/garagepro is NIET volledig schrijfbaar voor normale gebruiker
# Enkel tools/ directory is writable (chmod 777)

# Als je iets moet schrijven in /var/www/garagepro:
sudo chown -R www-data:www-data /var/www/garagepro
# Of tijdelijk voor jou:
sudo chown -R $USER:$USER /var/www/garagepro
```

---

## 2. NIEUWE INSTALLATIE (verse server)

### 2.1 Systeem packages
```bash
sudo apt update && sudo apt upgrade -y
sudo apt install -y apache2

# Apache modules activeren
sudo a2enmod rewrite headers deflate expires
sudo systemctl restart apache2
```

### 2.2 PHP 8.x
```bash
sudo apt install -y php8.2-fpm php8.2-cli php8.2-common
sudo apt install -y php8.2-mysql php8.2-pdo php8.2-curl
sudo apt install -y php8.2-json php8.2-xml php8.2-mbstring
sudo apt install -y libapache2-mod-php8.2
sudo a2enmod php8.2
sudo systemctl restart apache2
```

### 2.3 MariaDB
```bash
sudo apt install -y mariadb-server mariadb-client
sudo mysql_secure_installation
sudo systemctl enable mariadb
```

### 2.4 Database aanmaken
```bash
sudo mysql -u root -e "
CREATE DATABASE garagepro CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'garagepro_user'@'localhost' IDENTIFIED BY 'STERK_WACHTWOORD';
GRANT ALL PRIVILEGES ON garagepro.* TO 'garagepro_user'@'localhost';
FLUSH PRIVILEGES;
"
```

### 2.5 Schema importeren (in volgorde!)
```bash
cd /var/www/garagepro

# Basis schema
mysql -u garagepro_user -p garagepro < database/schema_v2.sql

# Dan alle migraties IN VOLGORDE
mysql -u garagepro_user -p garagepro < database/migration_v3.sql
mysql -u garagepro_user -p garagepro < database/migration_v4_google_calendar.sql
mysql -u garagepro_user -p garagepro < database/migration_v10_data_integrity.sql
mysql -u garagepro_user -p garagepro < database/migration_v11_company_settings.sql
mysql -u garagepro_user -p garagepro < database/migration_v12_gdpr_columns.sql
mysql -u garagepro_user -p garagepro < database/migration_v13_customer_portal.sql
mysql -u garagepro_user -p garagepro < database/migration_v14_coda_bank_import.sql
mysql -u garagepro_user -p garagepro < database/migration_v15_foreign_keys.sql
mysql -u garagepro_user -p garagepro < database/migration_v16_notifications_email.sql
mysql -u garagepro_user -p garagepro < database/migration_v17_bidirectional_workflow.sql
mysql -u garagepro_user -p garagepro < database/migration_v18_job_queue.sql
mysql -u garagepro_user -p garagepro < database/migration_v19_rate_limits.sql
mysql -u garagepro_user -p garagepro < database/migration_v19_workorder_indexes.sql

# Admin gebruiker aanmaken
mysql -u garagepro_user -p garagepro < database/seed_admin.sql
```

### 2.6 Composer
```bash
cd /var/www/garagepro
composer install --no-dev --optimize-autoloader
```

### 2.7 .env bestand
```bash
cp /var/www/garagepro/.env.example /var/www/garagepro/.env
# Bewerk met je credentials
nano /var/www/garagepro/.env
```

### 2.8 Apache VirtualHost
```bash
sudo cp /var/www/garagepro/config/garagepro.conf /etc/apache2/sites-available/
sudo a2ensite garagepro.conf
sudo apache2ctl configtest   # moet "Syntax OK" zeggen
sudo systemctl restart apache2
```

---

## 3. DOCKER SETUP (alternatief)

```bash
# docker-compose.yml staat in root
cd /var/www/garagepro
docker-compose up -d

# Database initialiseren in container
docker exec -i garagepro-db mysql -u root -proot garagepro < database/docker_init.sql
```

---

## 3.1 TEST vs PROD run-config (verplicht onderscheid)

Gebruik expliciet twee runprofielen:

- **TEST (Docker/local):** `config/run-env/test.env`
- **PROD (template):** `config/run-env/prod.env.template`

Veilige smoke-runner: `tools/smoke-env-guard.sh`

Het script blokkeert automatisch:
- PROD zonder expliciete bevestiging (`CONFIRM_PROD=I_UNDERSTAND_PROD`)
- PROD met foutieve `BASE_URL`
- PROD mutaties zonder extra bevestiging (`MUTATION_CONFIRM=I_ACCEPT_PROD_MUTATIONS`)

### TEST run (read-only)

```bash
cd /var/www/garagepro
set -a
source config/run-env/test.env
set +a

AUTH_EMAIL="<test-email>" AUTH_PASSWORD="<test-password>" \
ENVIRONMENT=test EXECUTE_MUTATIONS=0 \
./tools/smoke-env-guard.sh
```

### PROD run (read-only)

```bash
cd /var/www/garagepro
set -a
source config/run-env/prod.env.template
set +a

AUTH_EMAIL="<prod-email>" AUTH_PASSWORD="<prod-password>" \
ENVIRONMENT=prod \
BASE_URL="https://garagepro.local" \
CONFIRM_PROD="I_UNDERSTAND_PROD" \
EXECUTE_MUTATIONS=0 \
./tools/smoke-env-guard.sh
```

### PROD mutatie-run (alleen gecontroleerd)

```bash
cd /var/www/garagepro
AUTH_EMAIL="<prod-email>" AUTH_PASSWORD="<prod-password>" \
ENVIRONMENT=prod \
BASE_URL="https://garagepro.local" \
CONFIRM_PROD="I_UNDERSTAND_PROD" \
EXECUTE_MUTATIONS=1 \
MUTATION_CONFIRM="I_ACCEPT_PROD_MUTATIONS" \
WORKORDER_ID="<id>" \
./tools/smoke-env-guard.sh
```

---

## 4. VERIFICATIE INSTALLATIE

### API health check
```bash
# Plugin health check (PRIMAIR)
curl -sk https://garagepro.local/wordpress/wp-json/garage/v1/health
# Verwacht: {"status":"ok","version":"1.3.4","database":{"connected":true,"tables":70}}

# Legacy API (alleen voor cron)
curl -s http://localhost/api/v1/health
```

### Database check
```bash
mysql -u garagepro_user -p garagepro -e "SHOW TABLES;" | wc -l
# Verwacht: 63 tabellen + 7 views
```

### PHP check
```bash
php -m | grep -E "pdo|mysql|json|curl|mbstring|xml"
```

---

## 5. DIAGRAMMEN GENEREREN (Mermaid / mmdc)

### Installatie mmdc (snap)
```bash
sudo snap install mermaid-js
# of als het niet werkt:
sudo snap install node --channel=18/stable
npm install -g @mermaid-js/mermaid-cli
```

### KRITIEKE BEPERKING: Snap kan niet lezen van /var/www
mmdc is geinstalleerd via snap en heeft GEEN toegang tot `/var/www/` door snap sandbox.

**Werkwijze:**
```bash
# 1. Schrijf .mmd bestand naar home directory (of /tmp)
cp /var/www/garagepro/tools/mijndiagram.mmd ~/mijndiagram.mmd
# OF schrijf direct naar ~/

# 2. Genereer PNG vanuit home directory
mmdc -i ~/mijndiagram.mmd -o ~/mijndiagram.png -w 5120 -H 3840 --backgroundColor white

# 3. Resultaat staat in ~/
ls ~/mijndiagram.png
```

### PNG naar PDF converteren (LibreOffice methode)
```bash
# mmdc heeft een bug met PDF (eerste pagina leeg)
# Gebruik LibreOffice als oplossing:
libreoffice --headless --convert-to pdf ~/mijndiagram.png --outdir ~/
# Resultaat: ~/mijndiagram.pdf
```

### tools/ directory als schrijflocatie
```bash
# tools/ heeft chmod 777 — schrijf hier als je iets wil bewaren in het project
ls -la /var/www/garagepro/tools/
# drwxrwxrwx — volledig schrijfbaar
```

---

## 6. PHP CONFIGURATIE

### Aanpassen (productie)
```bash
sudo cp /var/www/garagepro/config/php.ini /etc/php/8.2/apache2/php.ini
sudo systemctl restart apache2
```

### Belangrijke PHP settings (productie)
```ini
display_errors = Off
log_errors = On
error_log = /var/www/garagepro/logs/php-errors.log
memory_limit = 256M
max_execution_time = 60
upload_max_filesize = 20M
post_max_size = 25M
```

---

## 7. LOGGING EN MONITORING

```bash
# Applicatielog
tail -f /var/www/garagepro/logs/app.log

# Apache error log
tail -f /var/log/apache2/error.log

# Apache access log
tail -f /var/log/apache2/access.log

# MySQL slow queries
tail -f /var/log/mysql/slow-query.log
```

---

## 8. BACKUP EN HERSTEL

### Database backup
```bash
# Volledige backup
mysqldump -u garagepro_user -p garagepro > ~/garagepro_backup_$(date +%Y%m%d).sql

# Alleen structuur (geen data)
mysqldump -u garagepro_user -p --no-data garagepro > ~/garagepro_schema.sql
```

### Database herstel
```bash
mysql -u garagepro_user -p garagepro < ~/garagepro_backup_20260216.sql
```

### Uploads backup
```bash
tar -czf ~/uploads_backup_$(date +%Y%m%d).tar.gz /var/www/garagepro/uploads/
```

---

## 9. PRODUCTIE CHECKLIST

- [ ] `.env` bestand bestaat en is correct geconfigureerd
- [ ] `JWT_SECRET` is random gegenereerd (32+ tekens)
- [ ] Database user heeft sterk wachtwoord
- [ ] HTTPS/SSL is actief (Let's Encrypt of eigen certificaat)
- [ ] CORS is geconfigureerd voor juiste frontend domain
- [ ] Email (SMTP) is geconfigureerd en getest
- [ ] Google OAuth credentials zijn ingesteld (Calendar + Gmail)
- [ ] Sepay credentials zijn ingesteld
- [ ] CarPass API key is ingesteld
- [ ] Peppol credentials zijn ingesteld
- [ ] Logs directory is schrijfbaar door www-data
- [ ] Uploads directory is schrijfbaar door www-data
- [ ] Alle migraties zijn uitgevoerd (v3 t/m v19)
- [ ] Admin gebruiker is aangemaakt (seed_admin.sql)
- [ ] Apache mod_rewrite is actief

---

## 10. WORDPRESS PLUGIN (PRIMAIR)

De GaragePro plugin draait als `garage-system` v1.3.4 in WordPress.

```
/var/www/wordpress/wp-content/plugins/garage-system/
├── garage-system.php          (plugin bootstrap, defines, autoloader)
├── includes/
│   ├── class-gs-database.php  (PDO wrapper, eigen DB connectie)
│   ├── class-gs-rest-router.php (REST routes + helpers)
│   ├── class-gs-meta-fields.php (schema/validatie 21 entiteiten)
│   ├── class-gs-admin.php     (WP Admin menu + assets)
│   ├── class-gs-capabilities.php (RBAC)
│   ├── Controllers/           (35 REST controllers)
│   └── Services/              (15 business services)
├── admin/
│   ├── src/                   (React + TypeScript broncode)
│   ├── dist/                  (gebouwde output)
│   └── vite.config.js
└── vendor/                    (Composer autoload)
```

De plugin verbindt met de **bestaande** `garagepro` MySQL database via PDO.
DB credentials staan in `wp-config.php` als `GARAGE_DB_*` constanten.

### Frontend opnieuw bouwen
```bash
cd /var/www/wordpress/wp-content/plugins/garage-system/admin
npm run build
```

---

## 10. TROUBLESHOOTING

### 404 op API calls
```bash
sudo a2enmod rewrite
sudo systemctl restart apache2
# Check: is AllowOverride All ingesteld in VirtualHost?
```

### Database connectie mislukt
```bash
sudo systemctl status mysql
sudo netstat -an | grep 3306
# Check .env: DB_HOST, DB_NAME, DB_USER, DB_PASSWORD
```

### Permission denied
```bash
sudo chown -R www-data:www-data /var/www/garagepro/logs
sudo chown -R www-data:www-data /var/www/garagepro/uploads
chmod 755 /var/www/garagepro/logs
chmod 755 /var/www/garagepro/uploads
```

### PHP extensie ontbreekt
```bash
php -m | grep -E "pdo|mysql|json|curl"
sudo apt install -y php8.2-mysql php8.2-curl
sudo systemctl restart apache2
```

### mmdc werkt niet op /var/www bestanden
```bash
# Snap sandbox-beperking! Kopieer naar ~/ eerst:
cp /var/www/garagepro/tools/bestand.mmd ~/bestand.mmd
mmdc -i ~/bestand.mmd -o ~/bestand.png
```

### Composer autoload verouderd
```bash
cd /var/www/garagepro
composer dump-autoload --optimize
```

---

**Setup Guide — Februari 2026 · WordPress Plugin = Primair**

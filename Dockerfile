# Digest-gepind (Dependabot docker-ecosystem stelt updates voor):
# een bewegende tag mag de productie-image niet stil wijzigen.
FROM php:8.4-apache@sha256:db8dc42d99cf6e968d1c0279d5d06f3aa505841e0b20eca41ef91965d90dc60c

# Install extensions. apt-get upgrade: Debian-securityfixes die
# nog niet in de gepinde base-digest zitten (Trivy-gate in CI
# faalt op fixable HIGH/CRITICAL); Dependabot bumpt de digest.
RUN apt-get update && apt-get upgrade -y \
    && apt-get install -y --no-install-recommends libzip-dev unzip default-mysql-client curl cron poppler-utils \
    && docker-php-ext-install pdo pdo_mysql zip \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

# Apache config: route all to public/index.php + pass env vars
COPY docker/000-default.conf /etc/apache2/sites-available/000-default.conf
# zz- prefix: Debian security.conf (ServerTokens OS) laadt
# alfabetisch en zou onze Prod anders overschrijven.
COPY docker/apache-security.conf /etc/apache2/conf-available/zz-garagepro-security.conf
RUN a2enconf zz-garagepro-security


# Copy app
COPY --chown=www-data:www-data . /var/www/html/
# Deze dirs worden in compose named volumes; de image-inhoud
# (incl. eigenaar www-data) initialiseert een vers volume.
RUN mkdir -p /var/www/html/logs /var/www/html/backups \
        /var/www/html/uploads/invoices /var/www/html/uploads/inspections \
    && chown -R www-data:www-data /var/www/html/logs /var/www/html/backups /var/www/html/uploads \
    && chmod 750 /var/www/html/backups

# Composer dependencies
COPY --from=composer:2@sha256:d301f89c4b4af25be5c735b80cac42e3caaa06c638006b10fa81ab39c4d92646 /usr/bin/composer /usr/bin/composer
RUN composer install --no-dev --no-interaction --prefer-dist --no-progress --optimize-autoloader \
    && rm -f /usr/bin/composer \
    # google/apiclient-services bevat alle Google API's (~210MB); alleen
    # Gmail en Calendar worden gebruikt (GmailService/GoogleCalendarService).
    && find vendor/google/apiclient-services/src -mindepth 1 -maxdepth 1 \
         ! -name 'Gmail*' ! -name 'Calendar*' -exec rm -rf {} +

# PHP-hardening (expose_php uit, disable_functions, open_basedir,
# upload-limieten op app-maat). Zonder deze COPY draaide de container
# op PHP-defaults: X-Powered-By zichtbaar en upload_max_filesize=2M,
# terwijl de import-endpoints tot 20 MB accepteren. Bewust NA de
# composer-install: die heeft parse_ini_file/allow_url_fopen nodig,
# de hardening zet ze uit voor runtime.
COPY docker/garagepro.ini /usr/local/etc/php/conf.d/garagepro.ini

WORKDIR /var/www/html
EXPOSE 80

# Entrypoint zet de cron-omgeving + crontab klaar en start daarna
# Apache (CMD). Zonder deze regels was docker-entrypoint.sh dode code
# en draaiden automation/reminders/job-queue nooit in de container.
RUN chmod +x /var/www/html/docker-entrypoint.sh \
        /var/www/html/cron-reminders.sh \
        /var/www/html/cron-automation.sh \
        /var/www/html/cron-jobs.sh
ENTRYPOINT ["/var/www/html/docker-entrypoint.sh"]
CMD ["apache2-foreground"]

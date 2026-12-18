FROM php:8.4-apache

# Install extensions
RUN apt-get update && apt-get install -y --no-install-recommends libzip-dev unzip default-mysql-client curl \
    && docker-php-ext-install pdo pdo_mysql zip \
    && a2enmod rewrite headers \
    && rm -rf /var/lib/apt/lists/*

# Apache config: route all to public/index.php + pass env vars
COPY docker/000-default.conf /etc/apache2/sites-available/000-default.conf

# Copy app
COPY --chown=www-data:www-data . /var/www/html/
RUN mkdir -p /var/www/html/logs /var/www/html/uploads/invoices && chown -R www-data:www-data /var/www/html/logs /var/www/html/uploads

# Composer dependencies
COPY --from=composer:2 /usr/bin/composer /usr/bin/composer
RUN composer install --no-dev --no-interaction --prefer-dist --no-progress --optimize-autoloader \
    && rm -f /usr/bin/composer \
    # google/apiclient-services bevat alle Google API's (~210MB); alleen
    # Gmail en Calendar worden gebruikt (GmailService/GoogleCalendarService).
    && find vendor/google/apiclient-services/src -mindepth 1 -maxdepth 1 \
         ! -name 'Gmail*' ! -name 'Calendar*' -exec rm -rf {} +

WORKDIR /var/www/html
EXPOSE 80

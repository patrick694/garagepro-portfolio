FROM php:8.3-apache

# Install extensions
RUN apt-get update && apt-get install -y libzip-dev unzip default-mysql-client \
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
RUN composer install --no-dev --no-interaction --prefer-dist --no-progress

WORKDIR /var/www/html
EXPOSE 80

FROM composer:2 AS vendor
WORKDIR /app
COPY composer.json composer.lock ./
RUN composer install --no-dev --no-interaction --no-progress --prefer-dist --optimize-autoloader --no-scripts

FROM php:8.3-apache
RUN docker-php-ext-install pdo_mysql \
    && a2enmod rewrite headers \
    && sed -ri 's#/var/www/html#/var/www/html/public#g' /etc/apache2/sites-available/000-default.conf \
    && printf '<Directory /var/www/html/public>\n    AllowOverride All\n</Directory>\n' > /etc/apache2/conf-enabled/vigilante.conf \
    && echo 'expose_php = Off' > /usr/local/etc/php/conf.d/vigilante.ini

WORKDIR /var/www/html
COPY --from=vendor /app/vendor ./vendor
COPY . .
RUN mkdir -p var && chown -R www-data:www-data var

COPY docker/entrypoint.sh /usr/local/bin/vigilante-entrypoint
RUN chmod +x /usr/local/bin/vigilante-entrypoint
ENTRYPOINT ["vigilante-entrypoint"]
CMD ["apache2-foreground"]

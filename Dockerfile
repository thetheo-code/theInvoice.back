FROM dunglas/frankenphp:1-php8.4
RUN install-php-extensions intl zip @composer
WORKDIR /app
COPY . .
RUN composer install --no-dev --no-interaction --optimize-autoloader
ENV SERVER_NAME=:8000
EXPOSE 8000
CMD ["sh", "-c", "touch \"$DB_DATABASE\" && php artisan migrate --force && exec frankenphp run --config /etc/frankenphp/Caddyfile"]

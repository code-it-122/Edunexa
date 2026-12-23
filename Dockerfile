FROM dunglas/frankenphp:1-php8.3-alpine

RUN install-php-extensions pdo_mysql gd zip intl opcache

WORKDIR /app

COPY Caddyfile /etc/caddy/Caddyfile
COPY . /app

# config/config.php is git-ignored (local XAMPP credentials). On Vercel it is
# absent, so fall back to the environment-variable driven config.
RUN if [ ! -f config/config.php ]; then cp config/config.env.php config/config.php; fi \
 && mkdir -p /app/assets/uploads /tmp/sessions \
 && chown -R www-data:www-data /app/assets/uploads /tmp/sessions

ENV PORT=80
EXPOSE 80

CMD ["frankenphp", "run", "--config", "/etc/caddy/Caddyfile"]

FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends ca-certificates libonig-dev \
    && docker-php-ext-install -j"$(nproc)" pdo_mysql mbstring fileinfo \
    && a2enmod rewrite \
    && sed -i 's/^Listen 80$/Listen 10000/' /etc/apache2/ports.conf \
    && sed -i 's/<VirtualHost \*:80>/<VirtualHost *:10000>/' /etc/apache2/sites-available/000-default.conf \
    && printf '\n<Directory /var/www/html>\n    AllowOverride All\n    Require all granted\n</Directory>\n' >> /etc/apache2/apache2.conf \
    && rm -rf /var/lib/apt/lists/*

WORKDIR /var/www/html
COPY --chown=www-data:www-data . /var/www/html

RUN mkdir -p /var/www/html/uploads /var/www/html/private_uploads \
    && printf 'Options -Indexes\nRequire all denied\n' > /var/www/html/private_uploads/.htaccess \
    && chown -R www-data:www-data /var/www/html/uploads /var/www/html/private_uploads \
    && chmod 775 /var/www/html/uploads /var/www/html/private_uploads

EXPOSE 10000

CMD ["apache2-foreground"]
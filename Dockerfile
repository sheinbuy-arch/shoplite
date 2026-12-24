# ShopLite local demo image (PHP + Apache).
# For production, a small VPS / shared hosting with MySQL is recommended.
FROM php:8.2-apache

RUN apt-get update \
 && apt-get install -y --no-install-recommends libpng-dev libjpeg-dev libfreetype6-dev libzip-dev unzip \
 && docker-php-ext-configure gd --with-freetype --with-jpeg \
 && docker-php-ext-install pdo_mysql gd zip \
 && a2enmod rewrite \
 && rm -rf /var/lib/apt/lists/*

COPY . /var/www/html/
RUN chown -R www-data:www-data /var/www/html/uploads \
 && chmod -R 775 /var/www/html/uploads

EXPOSE 80

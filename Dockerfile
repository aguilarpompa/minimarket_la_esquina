FROM php:8.2-apache

RUN docker-php-ext-install mysqli pdo pdo_mysql \
    && a2enmod rewrite

WORKDIR /var/www/html
COPY Minimercado3.0/ /var/www/html/

RUN mkdir -p /var/www/minimarket_fotos \
    && chown -R www-data:www-data /var/www/html /var/www/minimarket_fotos

ENV PORT=80
EXPOSE 80

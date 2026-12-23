FROM php:8.3-apache

RUN docker-php-ext-install pdo_mysql mysqli \
    && a2enmod rewrite headers

COPY . /var/www/html/tailor-shop
COPY docker/apache.conf /etc/apache2/sites-available/000-default.conf
COPY entrypoint.sh /usr/local/bin/tailor-entrypoint

RUN chown -R www-data:www-data /var/www/html/tailor-shop \
    && chmod 0755 /usr/local/bin/tailor-entrypoint

WORKDIR /var/www/html/tailor-shop

EXPOSE 80
ENTRYPOINT ["/usr/local/bin/tailor-entrypoint"]

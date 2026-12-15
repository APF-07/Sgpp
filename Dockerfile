FROM php:8.3-apache

RUN docker-php-ext-install pdo_mysql mysqli
RUN a2enmod rewrite

COPY . /var/www/html/
COPY docker/start.sh /usr/local/bin/sgpp-start
RUN chmod +x /usr/local/bin/sgpp-start

CMD ["sgpp-start"]

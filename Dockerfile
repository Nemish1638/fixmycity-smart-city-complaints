FROM php:8.3-apache

RUN docker-php-ext-install mysqli \
    && a2enmod rewrite

WORKDIR /var/www/html
COPY . /var/www/html/

RUN chmod +x /var/www/html/docker-entrypoint.sh \
    && mkdir -p /var/www/html/uploads/complaints /var/www/html/uploads/resolutions \
    && chown -R www-data:www-data /var/www/html/uploads

ENV PORT=3000
EXPOSE 3000
ENTRYPOINT ["/var/www/html/docker-entrypoint.sh"]
CMD ["apache2-foreground"]

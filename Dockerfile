FROM php:8.3-apache

RUN docker-php-ext-install mysqli \
    && a2enmod rewrite

WORKDIR /var/www/html
COPY . /var/www/html/
COPY docker-entrypoint.sh /usr/local/bin/fixmycity-entrypoint

RUN chmod +x /usr/local/bin/fixmycity-entrypoint \
    && mkdir -p /var/www/html/uploads/complaints /var/www/html/uploads/resolutions \
    && chown -R www-data:www-data /var/www/html/uploads

ENV PORT=3000
EXPOSE 3000
ENTRYPOINT ["fixmycity-entrypoint"]
CMD ["apache2-foreground"]

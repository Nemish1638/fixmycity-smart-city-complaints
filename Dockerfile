FROM php:8.3-apache

RUN apt-get update \
    && apt-get install -y --no-install-recommends python3 python3-dev python3-pip libglib2.0-0 libgl1 \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install mysqli \
    && a2enmod rewrite

WORKDIR /var/www/html
COPY . /var/www/html/

RUN python3 -m pip install --no-cache-dir --break-system-packages -r /var/www/html/ai_service/requirements.txt \
    && chmod +x /var/www/html/docker-entrypoint.sh \
    && mkdir -p /var/www/html/uploads/complaints /var/www/html/uploads/resolutions \
    && chown -R www-data:www-data /var/www/html/uploads

ENV PORT=3000
ENV AI_SERVICE_URL=http://127.0.0.1:5000
EXPOSE 3000
ENTRYPOINT ["/var/www/html/docker-entrypoint.sh"]
CMD ["apache2-foreground"]

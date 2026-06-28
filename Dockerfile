FROM php:8.2-apache
RUN docker-php-ext-install pdo_mysql && a2enmod rewrite headers
COPY . /var/www/html/
# DocumentRoot do vhost padrão precisa apontar para public/ (senão o vhost
# 000-default.conf, com DocumentRoot /var/www/html, sobrepõe o do conf-available).
RUN sed -ri 's!DocumentRoot /var/www/html!DocumentRoot /var/www/html/public!' /etc/apache2/sites-available/000-default.conf \
 && printf '<Directory /var/www/html/public>\n  AllowOverride All\n  Require all granted\n</Directory>\n\
Alias /api /var/www/html/api\n\
<Directory /var/www/html/api>\n  AllowOverride All\n  Require all granted\n</Directory>\n' > /etc/apache2/conf-available/analytics.conf \
 && a2enconf analytics
EXPOSE 80

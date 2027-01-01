FROM php:8.4-apache

# Install system dependencies
RUN apt-get update && apt-get install -y git zip unzip libpng-dev libfreetype6-dev fonts-dejavu-core
RUN curl -L https://deb.nodesource.com/nsolid_setup_deb.sh | bash -s -- 22 && apt-get install nodejs -y

# Install PHP extensions (bcmath required by google/cloud-tasks; gd and the font above draw a dashboard board for its automatic check)
RUN docker-php-ext-configure gd --with-freetype && docker-php-ext-install pdo_mysql bcmath opcache gd

# Compiled PHP kept in memory between requests. The code never changes inside a deployed container, so files
# aren't re-checked. 64M is plenty for the code and keeps prod's memory headroom (it has hit its 2 GiB limit)
RUN echo "opcache.enable=1" > /usr/local/etc/php/conf.d/opcache-custom.ini \
    && echo "opcache.memory_consumption=64" >> /usr/local/etc/php/conf.d/opcache-custom.ini \
    && echo "opcache.interned_strings_buffer=16" >> /usr/local/etc/php/conf.d/opcache-custom.ini \
    && echo "opcache.max_accelerated_files=20000" >> /usr/local/etc/php/conf.d/opcache-custom.ini \
    && echo "opcache.validate_timestamps=0" >> /usr/local/etc/php/conf.d/opcache-custom.ini

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /var/www

# Copy existing application directory
COPY . .

COPY public/.htaccess /var/www/html/.htaccess

# Install Laravel dependencies
RUN composer install --no-dev

# Every Blade view compiled now, so a new instance doesn't compile them on its first page views
RUN php artisan view:cache

# Change ownership of storage and cache (after view:cache, so Apache owns the compiled views)
RUN chown -R www-data:www-data /var/www/storage /var/www/bootstrap/cache

# Install Vite
RUN npm install --global vite 

# Install Vue 3 project dependencies
RUN npm install

# Build the Vue 3 project
RUN npm run build

# Copy public folder to Apache directory
RUN cp -R public/* /var/www/html/

# Copy Apache configuration files
COPY 000-default.conf /etc/apache2/sites-available/000-default.conf
COPY ports.conf /etc/apache2/ports.conf

# Add ServerName directive to Apache configuration
RUN echo "ServerName localhost" >> /etc/apache2/apache2.conf

# Enable site and Apache modules
RUN a2ensite 000-default && a2enmod rewrite headers

# Cloud Run already logs every request; Apache's copy on stdout only doubles the bill.
RUN a2disconf other-vhosts-access-log

# PHP's production settings as the base; the conf.d files load after it, so ours below win
RUN cp "$PHP_INI_DIR/php.ini-production" "$PHP_INI_DIR/php.ini"

# PHP defaults to a 2M upload cap, well under the 10M the uploader advertises.
# Over that, the file never reaches PHP and the request looks like it carried none.
# The 128M default runs out on whole-career player queries in the async worker.
# variables_order keeps $_ENV filled, as before php.ini-production (which empties it)
RUN echo "upload_max_filesize=10M" > /usr/local/etc/php/conf.d/custom.ini \
    && echo "post_max_size=12M" >> /usr/local/etc/php/conf.d/custom.ini \
    && echo "memory_limit=512M" >> /usr/local/etc/php/conf.d/custom.ini \
    && echo "expose_php=Off" >> /usr/local/etc/php/conf.d/custom.ini \
    && echo "display_errors=Off" >> /usr/local/etc/php/conf.d/custom.ini \
    && echo "variables_order=EGPCS" >> /usr/local/etc/php/conf.d/custom.ini

RUN echo "LimitRequestFieldSize 16384" >> /etc/apache2/apache2.conf

# Open port 8000
EXPOSE 8000

RUN a2enmod rewrite

# Caches the config, then starts Apache (see docker-entrypoint.sh)
CMD ["sh", "/var/www/docker-entrypoint.sh"]


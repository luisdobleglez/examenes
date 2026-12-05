FROM php:8.2-apache

# GD (con JPEG y WebP) para procesar las fotos de perfil; EXIF para enderezar las fotos del móvil
RUN apt-get update \
    && apt-get install -y --no-install-recommends libpng-dev libjpeg62-turbo-dev libwebp-dev \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install mysqli pdo_mysql gd exif \
    && rm -rf /var/lib/apt/lists/*

RUN a2enmod rewrite

# Que Apache respete los .htaccess, como en el hosting (protegen src/vendor y src/uploads)
RUN sed -i '/<Directory \/var\/www\/>/,/<\/Directory>/ s/AllowOverride None/AllowOverride All/' /etc/apache2/apache2.conf
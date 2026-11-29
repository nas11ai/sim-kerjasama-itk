# Runner migrasi data v1 -> v2 (desain §6.1). Hanya untuk migrasi: image produksi dan staging tidak diubah.
# Ekstensi sama dengan docker/staging/Dockerfile, ditambah pdo_mysql untuk membaca MariaDB v1.
FROM php:8.4-cli

RUN apt-get update && apt-get install -y --no-install-recommends \
        git \
        unzip \
        libpng-dev \
        libjpeg62-turbo-dev \
        libfreetype6-dev \
        libzip-dev \
        libonig-dev \
        libxml2-dev \
        libpq-dev \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# -j2: batasi paralelisme kompilasi supaya memori VM tidak habis.
RUN docker-php-ext-configure gd --with-jpeg --with-freetype \
    && docker-php-ext-install -j2 pdo pdo_mysql pdo_pgsql mbstring exif pcntl bcmath gd zip

# Bawaan CLI 128M tidak cukup untuk profil data v1 (tabel dimuat utuh ke memori).
RUN echo "memory_limit=512M" > /usr/local/etc/php/conf.d/legacy-migration.ini

COPY --from=composer:2 /usr/bin/composer /usr/bin/composer

WORKDIR /app

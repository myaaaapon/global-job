FROM php:8.3.38-cli-trixie

# unzip と git は composer がパッケージを取得するのに使う
RUN apt-get update \
    && apt-get install -y --no-install-recommends git unzip \
    && rm -rf /var/lib/apt/lists/* \
    && docker-php-ext-install bcmath pdo_mysql

COPY --from=composer:2.11 /usr/bin/composer /usr/local/bin/composer

WORKDIR /var/www/html

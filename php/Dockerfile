FROM php:8.3-apache

ENV BOOTSTRAP_VERSION=5.3.3

# Herramientas para descargar Bootstrap dentro del contenedor (sin CDN en runtime)
RUN apt-get update \
    && apt-get install -y --no-install-recommends ca-certificates curl unzip \
    && rm -rf /var/lib/apt/lists/*

# Bootstrap guardado localmente en el contenedor
RUN mkdir -p /var/www/html/assets/bootstrap \
    && curl -fsSL "https://github.com/twbs/bootstrap/releases/download/v${BOOTSTRAP_VERSION}/bootstrap-${BOOTSTRAP_VERSION}-dist.zip" -o /tmp/bootstrap.zip \
    && unzip -q /tmp/bootstrap.zip -d /tmp \
    && cp -r "/tmp/bootstrap-${BOOTSTRAP_VERSION}-dist/css" /var/www/html/assets/bootstrap/css \
    && cp -r "/tmp/bootstrap-${BOOTSTRAP_VERSION}-dist/js" /var/www/html/assets/bootstrap/js \
    && rm -rf /tmp/bootstrap.zip "/tmp/bootstrap-${BOOTSTRAP_VERSION}-dist"

COPY src/ /var/www/html/

ARG PHP_IMAGE=sgr_base_php:latest
FROM ${PHP_IMAGE}
RUN sed -i 's|http://deb.debian.org|https://deb.debian.org|g' /etc/apt/sources.list.d/debian.sources && apt-get update && apt-get install -y --no-install-recommends python3 python3-requests python3-reportlab python3-waitress poppler-utils tesseract-ocr tesseract-ocr-spa && rm -rf /var/lib/apt/lists/*
WORKDIR /var/www/html
RUN mkdir -p storage/correo-ai storage/logs && chown -R www-data:www-data storage
CMD ["python3","-u","agent/main.py"]

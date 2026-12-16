FROM php:8.3-cli
COPY index.php /app/capture.php
CMD ["sh", "-c", "exec php -S 0.0.0.0:${PORT:-10000} /app/capture.php"]

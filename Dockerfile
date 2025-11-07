FROM php:8.1-apache

# Install required extensions
RUN docker-php-ext-install mysqli pdo pdo_mysql

# Enable Apache mod_rewrite
RUN a2enmod rewrite

# Set working directory
WORKDIR /var/www/html

# Copy application files
COPY . .

# Create and set permissions for data files
RUN mkdir -p /var/www/html/data && \
    touch /var/www/html/data/users.json && \
    chmod 755 /var/www/html/data && \
    chmod 666 /var/www/html/data/users.json && \
    chown -R www-data:www-data /var/www/html

# Copy custom Apache configuration
COPY .htaccess /var/www/html/.htaccess

# Expose port
EXPOSE 80
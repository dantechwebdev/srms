# SRMS Deployment Guide

Target: Ubuntu 22.04 LTS · Nginx · PHP 8.3-FPM · MySQL 8 · Node 20

---

## 1. Server Preparation

```bash
# Update system
sudo apt update && sudo apt upgrade -y

# Install dependencies
sudo apt install -y nginx mysql-server php8.3-fpm php8.3-cli \
  php8.3-mysql php8.3-mbstring php8.3-xml php8.3-curl \
  php8.3-zip php8.3-bcmath php8.3-gd php8.3-intl \
  php8.3-redis unzip git curl

# Install Node 20
curl -fsSL https://deb.nodesource.com/setup_20.x | sudo -E bash -
sudo apt install -y nodejs

# Install Composer
curl -sS https://getcomposer.org/installer | php
sudo mv composer.phar /usr/local/bin/composer
```

---

## 2. MySQL Setup

```bash
sudo mysql_secure_installation

sudo mysql -u root -p << 'SQL'
CREATE DATABASE srms CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
CREATE USER 'srms'@'localhost' IDENTIFIED BY 'CHANGE_THIS_PASSWORD';
GRANT ALL PRIVILEGES ON srms.* TO 'srms'@'localhost';
FLUSH PRIVILEGES;
SQL
```

---

## 3. Application Deployment

```bash
# Create app directory
sudo mkdir -p /var/www/srms
sudo chown -R $USER:www-data /var/www/srms

# Clone or copy project
cd /var/www/srms
git clone https://your-repo-url.git .    # OR extract your tar.gz
# tar -xzf srms.tar.gz --strip-components=1

# Install PHP dependencies
composer install --no-dev --optimize-autoloader

# Install Node dependencies and build assets
npm ci
npm run build

# Copy and configure environment
cp .env.example .env
php artisan key:generate
```

---

## 4. Environment Configuration

Edit `/var/www/srms/.env`:

```env
APP_NAME="School Management System"
APP_VERSION=2.0.0
APP_ENV=production
APP_DEBUG=false
APP_URL=https://your-domain.edu.ng
APP_TIMEZONE=Africa/Lagos

# Database
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=srms
DB_USERNAME=srms
DB_PASSWORD=CHANGE_THIS_PASSWORD

# Initial administrator (required before the first production seed)
SRMS_ADMIN_EMAIL=admin@your-domain.edu.ng
SRMS_ADMIN_PASSWORD=USE_A_LONG_UNIQUE_PASSWORD

# Cache & Sessions
CACHE_STORE=redis
SESSION_DRIVER=redis
SESSION_SECURE_COOKIE=true
QUEUE_CONNECTION=redis

# Redis
REDIS_HOST=127.0.0.1
REDIS_PASSWORD=null
REDIS_PORT=6379

# Mail (update for your mail provider)
MAIL_MAILER=smtp
MAIL_HOST=smtp.yourprovider.com
MAIL_PORT=587
MAIL_USERNAME=noreply@yourschool.edu.ng
MAIL_PASSWORD=your-mail-password
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=noreply@yourschool.edu.ng
MAIL_FROM_NAME="${APP_NAME}"
```

**Provider integration** (see `PROVIDER_INTEGRATION.md`) ships switched off by default — `installation.provider_integration_enabled` starts `false`, and no credentials exist until an admin issues one from `/admin/provider`. No `.env` configuration is required to keep it off; there is nothing to disable.

---

## 5. Database Migration and Seeding

```bash
cd /var/www/srms

php artisan migrate --force

# Set SRMS_ADMIN_EMAIL and SRMS_ADMIN_PASSWORD in .env before seeding.
# The production seeder refuses to create the first admin without a password.
php artisan db:seed --force

# Verify the configured administrator account exists
php artisan tinker --execute="echo App\Models\User::where('email', env('SRMS_ADMIN_EMAIL'))->count();"
```

---

## 6. File Permissions

```bash
sudo chown -R www-data:www-data /var/www/srms/storage
sudo chown -R www-data:www-data /var/www/srms/bootstrap/cache
sudo chmod -R 775 /var/www/srms/storage
sudo chmod -R 775 /var/www/srms/bootstrap/cache
```

---

## 7. Nginx Configuration

Create `/etc/nginx/sites-available/srms`:

```nginx
server {
    listen 80;
    server_name your-domain.edu.ng www.your-domain.edu.ng;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl http2;
    server_name your-domain.edu.ng www.your-domain.edu.ng;

    root /var/www/srms/public;
    index index.php;

    # SSL (certbot will update these)
    ssl_certificate     /etc/letsencrypt/live/your-domain.edu.ng/fullchain.pem;
    ssl_certificate_key /etc/letsencrypt/live/your-domain.edu.ng/privkey.pem;
    ssl_protocols       TLSv1.2 TLSv1.3;
    ssl_ciphers         HIGH:!aNULL:!MD5;

    # Security headers
    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";
    add_header Referrer-Policy "strict-origin-when-cross-origin";
    add_header Permissions-Policy "camera=(), microphone=(), geolocation=()";

    # Gzip
    gzip on;
    gzip_types text/plain text/css application/json application/javascript text/xml application/xml;

    # Client max upload (for bulk imports)
    client_max_body_size 20M;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    # Block access to hidden files
    location ~ /\. { deny all; }

    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.3-fpm.sock;
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
        fastcgi_read_timeout 300;
    }

    # Cache static assets
    location ~* \.(js|css|png|jpg|jpeg|gif|ico|svg|woff|woff2|ttf|eot)$ {
        expires 1y;
        add_header Cache-Control "public, immutable";
    }
}
```

```bash
sudo ln -s /etc/nginx/sites-available/srms /etc/nginx/sites-enabled/
sudo nginx -t
sudo systemctl reload nginx
```

---

## 8. SSL Certificate (Let's Encrypt)

```bash
sudo apt install -y certbot python3-certbot-nginx
sudo certbot --nginx -d your-domain.edu.ng -d www.your-domain.edu.ng
# Auto-renewal is configured by certbot
```

---

## 9. PHP-FPM Tuning

Edit `/etc/php/8.3/fpm/pool.d/www.conf`:

```ini
pm = dynamic
pm.max_children = 20
pm.start_servers = 5
pm.min_spare_servers = 3
pm.max_spare_servers = 8
pm.max_requests = 500
```

```bash
sudo systemctl restart php8.3-fpm
```

---

## 10. Redis Installation

```bash
sudo apt install -y redis-server
sudo systemctl enable redis-server
sudo systemctl start redis-server

# Verify
redis-cli ping   # should return PONG
```

---

## 11. Laravel Optimisation (run after every deploy)

```bash
cd /var/www/srms

php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan event:cache
php artisan optimize
```

---

## 12. Queue Worker (optional — for background jobs)

Create `/etc/systemd/system/srms-worker.service`:

```ini
[Unit]
Description=SRMS Queue Worker
After=network.target

[Service]
User=www-data
Group=www-data
WorkingDirectory=/var/www/srms
ExecStart=/usr/bin/php artisan queue:work redis --sleep=3 --tries=3 --max-time=3600
Restart=on-failure
RestartSec=5

[Install]
WantedBy=multi-user.target
```

```bash
sudo systemctl daemon-reload
sudo systemctl enable srms-worker
sudo systemctl start srms-worker
```

---

## 13. Scheduled Tasks (Artisan Scheduler)

Add to crontab (`sudo crontab -e -u www-data`):

```cron
* * * * * cd /var/www/srms && php artisan schedule:run >> /dev/null 2>&1
```

---

## 14. Log Rotation

Create `/etc/logrotate.d/srms`:

```
/var/www/srms/storage/logs/*.log {
    daily
    missingok
    rotate 30
    compress
    delaycompress
    notifempty
    create 0664 www-data www-data
}
```

---

## 15. Post-Deployment Checklist

```bash
# Verify the application is running
curl -I https://your-domain.edu.ng

# Check Laravel logs
tail -f /var/www/srms/storage/logs/laravel.log

# Test database connection
php artisan tinker --execute="DB::select('SELECT 1');"

# Verify admin login at https://your-domain.edu.ng/login
# Use the SRMS_ADMIN_EMAIL and SRMS_ADMIN_PASSWORD values set in .env.
# You will be prompted to change the password on first login.
```

---

## 16. Deploy Script (for future updates)

Save as `/var/www/srms/deploy.sh`:

```bash
#!/usr/bin/env bash
set -e

cd /var/www/srms

echo "→ Pulling latest code..."
git pull origin main

echo "→ Installing PHP dependencies..."
composer install --no-dev --optimize-autoloader

echo "→ Installing Node dependencies and building..."
npm ci
npm run build

echo "→ Running migrations..."
php artisan migrate --force

echo "→ Clearing and rebuilding caches..."
php artisan optimize:clear
php artisan optimize

echo "→ Restarting queue workers..."
php artisan queue:restart

echo "✓ Deploy complete."
```

```bash
chmod +x /var/www/srms/deploy.sh
```

---

## Initial Administrator

Set \`SRMS_ADMIN_EMAIL\` and \`SRMS_ADMIN_PASSWORD\` in the production \`.env\` file before running the initial seed. Use a unique, strong password and keep it out of source control and deployment logs. The seeder refuses to create the first production administrator if the password is missing.

The administrator is required to change the password on first login.

---

## Troubleshooting

**500 errors:** Check `storage/logs/laravel.log` and ensure permissions are correct.

**Blank page:** Run `php artisan optimize:clear` and verify `.env` APP_KEY is set.

**Database connection refused:** Confirm MySQL is running — `sudo systemctl status mysql`.

**Assets not loading:** Run `npm run build` and ensure `public/build` exists.

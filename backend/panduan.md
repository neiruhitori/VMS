Node.js 20.19+ atau 22.12+
Laragon dengan PHP 8.3 atau lebih baru dan MySQL.


==========================
Backend:

composer install
php artisan key:generate
php artisan migrate

Desktop:

npm install
(opsional for installer .exe) npm run package:win

===========================
env:

APP_NAME="Village Management System"
APP_ENV=local
APP_KEY=base64:lvx5kDG0TaL3xTQOad/+6d5DRlXMxr1O38/1qw6kEuo=
APP_DEBUG=true
APP_URL=http://127.0.0.1:8000
FRONTEND_URL=http://127.0.0.1:5173

MAIL_MAILER=smtp
MAIL_HOST=smtp.gmail.com
MAIL_PORT=587
MAIL_USERNAME=nailulmaksudi@gmail.com
MAIL_PASSWORD=pcnibuneqfyhjxkb
MAIL_ENCRYPTION=tls
MAIL_FROM_ADDRESS=nailulmaksudi@gmail.com
MAIL_FROM_NAME="${APP_NAME}"

============================
npm run dev
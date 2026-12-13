# RescueMind

AI-assisted disaster management and emergency response platform for Nepal.

## Technology

- PHP 8+
- MariaDB/MySQL
- Bootstrap 5
- Leaflet.js and OpenStreetMap
- Chart.js
- Google Gemini API

## Phase 1 setup

1. Start Apache and MySQL in XAMPP.
2. Copy this `rescuemind` folder into `htdocs`.
3. Open `phpMyAdmin` and import `database/rescuemind.sql`.
4. Open `http://localhost/rescuemind/index.php`.

The database connection defaults to `127.0.0.1:3306`, database `rescuemind`, user `root`, and an empty password. Override these values with environment variables if needed:

- `DB_HOST`
- `DB_PORT`
- `DB_NAME`
- `DB_USER`
- `DB_PASSWORD`

## Security

Do not place the Gemini API key in JavaScript or public HTML. The later AI phase will read it from `GEMINI_API_KEY` or the protected `config/gemini.key` file.

## Phase 2

- Registration creates citizen accounts.
- Login accepts email or username where the database supports it.
- Passwords use `password_hash()` and `password_verify()`.
- Sessions regenerate after login and are protected with HTTP-only, SameSite cookies.
- All forms use CSRF tokens.
- Dashboards enforce role authorization for Citizen, Coordinator, Rescue Team and Admin roles.

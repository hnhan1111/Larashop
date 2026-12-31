@echo off
cd /d "%~dp0"
if not exist .env (
  echo Preview .env is not configured. See docs\MENSWEAR_PREVIEW.md.
  pause
  exit /b 1
)
if not exist database\database.sqlite (
  echo Preview SQLite database missing. See docs\MENSWEAR_PREVIEW.md.
  pause
  exit /b 1
)
if not exist public\build\manifest.json (
  echo Build missing. Run npm run build first.
  pause
  exit /b 1
)
php artisan serve --host=127.0.0.1 --port=8792
pause
